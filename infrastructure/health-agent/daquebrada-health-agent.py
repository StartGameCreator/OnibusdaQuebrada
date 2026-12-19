#!/usr/bin/env python3
"""
Agente da "Saúde do Sistema" da Daquebrada.

Roda na VPS (como root, pelo systemd, a cada minuto), coleta métricas do servidor, dos
serviços, do Supervisor e dos containers Docker e envia para a API em
POST /api/v1/internal/health/agent com o token HEALTH_AGENT_TOKEN.

Só lê informações; não reinicia nada (o vigia do AzuraCast continua sendo o watchdog.sh).
Usa só a biblioteca padrão do Python 3. Teste sem enviar:  sudo ./daquebrada-health-agent.py --print
"""
import json, os, platform, re, socket, ssl, subprocess, sys, time, urllib.request
from datetime import datetime, timezone

VERSION = "1.0.0"
CONFIG_FILE = os.environ.get("HEALTH_AGENT_CONFIG", "/etc/daquebrada/health-agent.env")


def load_config():
    cfg = {
        "API_URL": "https://api.daquebrada.app.br/api/v1/internal/health/agent",
        "TOKEN": "",
        "SERVICES": "nginx,postgresql,redis-server,supervisor,docker,cron",
        "TIMERS": "azuracast-watchdog,azuracast-backup",
        "DOMAINS": "api.daquebrada.app.br,onibus.daquebrada.app.br,radio.daquebrada.app.br,noticias.daquebrada.app.br,azuracast.daquebrada.app.br",
        "CONTAINER_LOGS": "problems",   # problems | all | none
        "IGNORE_MOUNTS": "/boot,/boot/efi,/snap",
    }
    if os.path.exists(CONFIG_FILE):
        for line in open(CONFIG_FILE, encoding="utf-8"):
            line = line.strip()
            if line and not line.startswith("#") and "=" in line:
                k, v = line.split("=", 1)
                cfg[k.strip()] = v.strip().strip('"').strip("'")
    return cfg


def run(cmd, timeout=15):
    try:
        r = subprocess.run(cmd, capture_output=True, text=True, timeout=timeout)
        return r.returncode, r.stdout, r.stderr
    except (OSError, subprocess.TimeoutExpired):
        return 127, "", ""


def read(path):
    try:
        with open(path, encoding="utf-8") as f:
            return f.read()
    except OSError:
        return ""


def cpu_times():
    parts = read("/proc/stat").splitlines()[0].split()[1:]
    vals = list(map(int, parts))
    idle = vals[3] + (vals[4] if len(vals) > 4 else 0)
    return sum(vals), idle


def net_bytes():
    rx = tx = 0
    for line in read("/proc/net/dev").splitlines()[2:]:
        name, data = line.split(":", 1)
        name = name.strip()
        if name == "lo" or name.startswith(("veth", "docker", "br-")):
            continue
        f = data.split()
        rx += int(f[0]); tx += int(f[8])
    return rx, tx


def meminfo():
    m = {}
    for line in read("/proc/meminfo").splitlines():
        k, v = line.split(":", 1)
        m[k] = int(v.split()[0]) * 1024
    total, avail = m.get("MemTotal", 0), m.get("MemAvailable", 0)
    st, sf = m.get("SwapTotal", 0), m.get("SwapFree", 0)
    return (
        {"total": total, "used": total - avail, "available": avail, "percent": round((total - avail) / total * 100, 1) if total else None},
        {"total": st, "used": st - sf, "percent": round((st - sf) / st * 100, 1) if st else 0},
    )


def disks(ignore):
    real = ("ext2", "ext3", "ext4", "xfs", "btrfs", "zfs", "f2fs")
    out, seen = [], set()
    for line in read("/proc/mounts").splitlines():
        dev, mount, fs = line.split()[:3]
        if fs not in real or mount in ignore or any(mount.startswith(i + "/") for i in ignore) or dev in seen:
            continue
        seen.add(dev)
        try:
            s = os.statvfs(mount)
        except OSError:
            continue
        total = s.f_blocks * s.f_frsize
        used = total - s.f_bavail * s.f_frsize
        ino = round((s.f_files - s.f_favail) / s.f_files * 100, 1) if s.f_files else None
        out.append({"mount": mount, "fs": fs, "total": total, "used": used, "percent": round(used / total * 100, 1) if total else None, "inodes_percent": ino})
    return out


def services(names):
    rc, out, _ = run(["systemctl", "list-units", "--type=service", "--all", "--no-legend", "--plain", "php*-fpm*"])
    names = list(names) + [l.split()[0].removesuffix(".service") for l in out.splitlines() if l.strip()]
    result = []
    for n in dict.fromkeys(n for n in names if n):
        rc, load, _ = run(["systemctl", "show", n, "-p", "LoadState", "--value"])
        if load.strip() in ("not-found", ""):
            continue   # serviço não existe nesta máquina (ex.: postgresql numa máquina só de frontend)
        _, active, _ = run(["systemctl", "show", n, "-p", "ActiveState", "--value"])
        _, since, _ = run(["systemctl", "show", n, "-p", "ActiveEnterTimestamp", "--value"])
        result.append({"name": n, "active": active.strip() or "unknown", "since": since.strip() or None})
    return result


def programs():
    rc, out, _ = run(["supervisorctl", "status"])
    res = []
    for line in out.splitlines():
        m = re.match(r"^(\S+)\s+(\w+)\s*(.*)$", line)
        if m:
            res.append({"name": m.group(1), "state": m.group(2), "detail": m.group(3)[:160]})
    return res


def timers(names):
    res = []
    for n in names:
        _, load, _ = run(["systemctl", "show", f"{n}.timer", "-p", "LoadState", "--value"])
        if load.strip() in ("not-found", ""):
            continue
        _, last, _ = run(["systemctl", "show", f"{n}.timer", "-p", "LastTriggerUSec", "--value"])
        _, result, _ = run(["systemctl", "show", f"{n}.service", "-p", "Result", "--value"])
        last = last.strip()
        res.append({"name": n, "last_trigger": None if last in ("", "n/a", "0") else last, "result": result.strip() or None})
    return res


def containers(log_mode):
    rc, out, _ = run(["docker", "ps", "-a", "--format", "{{json .}}"])
    if rc != 0:
        return []
    items = [json.loads(l) for l in out.splitlines() if l.strip()]
    stats = {}
    rc, sout, _ = run(["docker", "stats", "--no-stream", "--format", "{{json .}}"], timeout=30)
    for l in sout.splitlines():
        try:
            s = json.loads(l); stats[s.get("Name")] = s
        except ValueError:
            pass
    res = []
    for c in items:
        name = c.get("Names", "")
        _, info, _ = run(["docker", "inspect", "--format", "{{.RestartCount}}|{{if .State.Health}}{{.State.Health.Status}}{{end}}|{{.State.StartedAt}}", name])
        restart, health, started = (info.strip().split("|") + ["", "", ""])[:3]
        st = stats.get(name, {})
        pct = lambda v: float(v.rstrip("%")) if v and v.rstrip("%").replace(".", "", 1).isdigit() else None
        item = {
            "name": name, "image": c.get("Image"), "state": c.get("State"), "status": c.get("Status"),
            "health": health or None, "restart_count": int(restart) if restart.isdigit() else 0,
            "cpu_percent": pct(st.get("CPUPerc")), "mem_percent": pct(st.get("MemPerc")), "mem_usage": st.get("MemUsage"),
            "started_at": started or None,
        }
        problem = item["state"] != "running" or health == "unhealthy" or item["restart_count"] > 3
        if log_mode == "all" or (log_mode == "problems" and problem):
            _, lo, le = run(["docker", "logs", "--tail", "40", name], timeout=10)
            item["logs"] = (lo + le).splitlines()[-40:]
        res.append(item)
    return res


def certificates(domains):
    res = []
    for d in domains:
        try:
            ctx = ssl.create_default_context()
            with socket.create_connection((d, 443), timeout=6) as sock:
                with ctx.wrap_socket(sock, server_hostname=d) as s:
                    exp = datetime.strptime(s.getpeercert()["notAfter"], "%b %d %H:%M:%S %Y %Z").replace(tzinfo=timezone.utc)
            res.append({"domain": d, "days_left": (exp - datetime.now(timezone.utc)).days, "expires_at": exp.strftime("%d/%m/%Y")})
        except Exception as e:  # noqa: BLE001 — qualquer falha vira "erro" no painel
            res.append({"domain": d, "days_left": None, "expires_at": None, "error": f"{type(e).__name__}: {str(e)[:150]}"})
    return res


def updates():
    if not os.path.exists("/usr/lib/update-notifier/apt-check"):
        return {"pending": None, "security": None}
    _, out, err = run(["/usr/lib/update-notifier/apt-check"], timeout=60)
    m = re.match(r"(\d+);(\d+)", (err or out).strip())
    return {"pending": int(m.group(1)), "security": int(m.group(2))} if m else {"pending": None, "security": None}


def collect(cfg):
    split = lambda k: [x.strip() for x in cfg.get(k, "").split(",") if x.strip()]
    t1, i1 = cpu_times(); r1, x1 = net_bytes(); time.sleep(1); t2, i2 = cpu_times(); r2, x2 = net_bytes()
    mem, swap = meminfo()
    model = next((l.split(":", 1)[1].strip() for l in read("/proc/cpuinfo").splitlines() if l.startswith("model name")), None)
    os_name = next((l.split("=", 1)[1].strip('"') for l in read("/etc/os-release").splitlines() if l.startswith("PRETTY_NAME=")), platform.system())
    return {
        "agent_version": VERSION,
        "hostname": socket.gethostname(),
        "os": os_name,
        "kernel": platform.release(),
        "uptime_seconds": float(read("/proc/uptime").split()[0] or 0),
        "collected_at": datetime.now(timezone.utc).isoformat(),
        "cpu": {"percent": round((1 - (i2 - i1) / (t2 - t1)) * 100, 1) if t2 > t1 else None, "cores": os.cpu_count(), "model": model},
        "load": list(os.getloadavg()),
        "memory": mem, "swap": swap,
        "disks": disks(split("IGNORE_MOUNTS")),
        "network": {"rx_bps": max(0, r2 - r1), "tx_bps": max(0, x2 - x1)},
        "services": services(split("SERVICES")),
        "programs": programs(),
        "timers": timers(split("TIMERS")),
        "containers": containers(cfg.get("CONTAINER_LOGS", "problems")),
        "certificates": certificates(split("DOMAINS")),
        "updates": updates(),
        "reboot_required": os.path.exists("/var/run/reboot-required"),
    }


def main():
    cfg = load_config()
    data = collect(cfg)
    if "--print" in sys.argv:
        print(json.dumps(data, indent=2, ensure_ascii=False))
        return 0
    if not cfg.get("TOKEN"):
        print("TOKEN vazio em " + CONFIG_FILE + ": nada enviado.", file=sys.stderr)
        return 2
    req = urllib.request.Request(cfg["API_URL"], data=json.dumps(data).encode(), method="POST", headers={
        "Content-Type": "application/json", "Accept": "application/json", "Authorization": "Bearer " + cfg["TOKEN"],
        "User-Agent": "daquebrada-health-agent/" + VERSION,
    })
    try:
        with urllib.request.urlopen(req, timeout=15) as r:
            return 0 if r.status < 300 else 1
    except Exception as e:  # noqa: BLE001
        print(f"Falha ao enviar: {e}", file=sys.stderr)
        return 1


if __name__ == "__main__":
    sys.exit(main())

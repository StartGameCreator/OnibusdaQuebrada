#!/usr/bin/env python3
"""
Agente da "Saúde do Sistema" da Daquebrada.

Dois jeitos de rodar:
  * na VPS, como root, pelo systemd (timer a cada minuto);
  * como container (serviço "health-agent" do docker-compose, `--loop 60`), o que também funciona
    no Docker Desktop do Windows/macOS. Ali ele vê a máquina virtual do Docker (CPU, memória e
    disco onde os containers rodam) e fala com o Docker pelo socket, só leitura.

Coleta métricas do servidor, dos serviços, do Supervisor, dos containers Docker (estado,
health, CPU, memória, reinícios e as últimas linhas do log de cada um), o uso de disco do
Docker e o journal do sistema (avisos e erros), e envia para POST /api/v1/internal/health/agent
com o token HEALTH_AGENT_TOKEN.

Só lê informações; não reinicia nada (o vigia do AzuraCast continua sendo o watchdog.sh).
Usa só a biblioteca padrão do Python 3. Teste sem enviar:  sudo ./daquebrada-health-agent.py --print
"""
import http.client, json, os, platform, re, socket, ssl, subprocess, sys, time, urllib.parse, urllib.request
from concurrent.futures import ThreadPoolExecutor
from datetime import datetime, timezone

VERSION = "1.1.0"
CONFIG_FILE = os.environ.get("HEALTH_AGENT_CONFIG", "/etc/daquebrada/health-agent.env")


def load_config():
    cfg = {
        "API_URL": "https://api.daquebrada.app.br/api/v1/internal/health/agent",
        "TOKEN": "",
        "SERVICES": "nginx,postgresql,redis-server,supervisor,docker,cron",
        "TIMERS": "azuracast-watchdog,azuracast-backup",
        "DOMAINS": "api.daquebrada.app.br,onibus.daquebrada.app.br,radio.daquebrada.app.br,noticias.daquebrada.app.br,azuracast.daquebrada.app.br",
        "CONTAINER_LOGS": "problems",   # problems | all | none
        "LOG_LINES": "60",              # linhas de log por container
        "IGNORE_MOUNTS": "/boot,/boot/efi,/snap",
        "DISK_PATHS": "",               # se preenchido, mede só esses caminhos (modo container: "/")
        "DOCKER_SOCKET": "/var/run/docker.sock",   # ou tcp://docker-proxy:2375 (proxy só leitura)
        "JOURNAL": "1",                 # journal do systemd (avisos e erros da última hora)
        "VERIFY_TLS": "1",
    }
    if os.path.exists(CONFIG_FILE):
        for line in open(CONFIG_FILE, encoding="utf-8"):
            line = line.strip()
            if line and not line.startswith("#") and "=" in line:
                k, v = line.split("=", 1)
                cfg[k.strip()] = v.strip().strip('"').strip("'")
    # Variáveis de ambiente HEALTH_AGENT_<CHAVE> têm prioridade (modo container)
    for k in list(cfg) + ["TOKEN"]:
        if "HEALTH_AGENT_" + k in os.environ:
            cfg[k] = os.environ["HEALTH_AGENT_" + k]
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


def disks_at(paths):
    out = []
    for mount in paths:
        try:
            s = os.statvfs(mount)
        except OSError:
            continue
        total = s.f_blocks * s.f_frsize
        used = total - s.f_bavail * s.f_frsize
        ino = round((s.f_files - s.f_favail) / s.f_files * 100, 1) if s.f_files else None
        out.append({"mount": mount, "fs": "docker" if os.path.exists("/.dockerenv") else "", "total": total, "used": used, "percent": round(used / total * 100, 1) if total else None, "inodes_percent": ino})
    return out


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


class _UnixHTTP(http.client.HTTPConnection):
    def __init__(self, path, timeout=20):
        super().__init__("localhost", timeout=timeout)
        self._path = path

    def connect(self):
        self.sock = socket.socket(socket.AF_UNIX, socket.SOCK_STREAM)
        self.sock.settimeout(self.timeout)
        self.sock.connect(self._path)


def docker_api(sock, path, raw=False, timeout=20):
    """GET na API do Docker (só leitura): socket unix ou tcp://host:porta (proxy do socket).
    Devolve None se não der."""
    try:
        if sock.startswith("tcp://"):
            u = urllib.parse.urlsplit(sock)
            c = http.client.HTTPConnection(u.hostname, u.port or 2375, timeout=timeout)
        else:
            c = _UnixHTTP(sock, timeout)
        c.request("GET", path)
        r = c.getresponse()
        body = r.read()
        c.close()
        if r.status >= 300:
            return None
        return body if raw else json.loads(body or b"null")
    except (OSError, ValueError, http.client.HTTPException):
        return None


def demux(body):
    """Separa o fluxo multiplexado de `docker logs` (cabeçalho de 8 bytes) quando não há TTY."""
    if len(body) >= 8 and body[0] in (0, 1, 2) and body[1:4] == b"\x00\x00\x00":
        out, i = [], 0
        while i + 8 <= len(body):
            size = int.from_bytes(body[i + 4:i + 8], "big")
            out.append(body[i + 8:i + 8 + size])
            i += 8 + size
        body = b"".join(out)
    return body.decode("utf-8", "replace")


def _cpu_pct(st):
    try:
        cpu, pre = st["cpu_stats"], st["precpu_stats"]
        d_cpu = cpu["cpu_usage"]["total_usage"] - pre["cpu_usage"]["total_usage"]
        d_sys = cpu.get("system_cpu_usage", 0) - pre.get("system_cpu_usage", 0)
        n = cpu.get("online_cpus") or len(cpu["cpu_usage"].get("percpu_usage") or []) or 1
        return round(d_cpu / d_sys * n * 100, 1) if d_sys > 0 and d_cpu >= 0 else 0.0
    except (KeyError, TypeError):
        return None


def _mem(st):
    try:
        m = st["memory_stats"]
        cache = (m.get("stats") or {}).get("inactive_file", (m.get("stats") or {}).get("cache", 0))
        used, limit = m["usage"] - cache, m["limit"]
        fmt = lambda b: f"{b / 1048576:.1f}MiB" if b < 1073741824 else f"{b / 1073741824:.2f}GiB"
        return round(used / limit * 100, 1) if limit else None, f"{fmt(used)} / {fmt(limit)}"
    except (KeyError, TypeError):
        return None, None


def containers_socket(sock, log_mode, lines):
    items = docker_api(sock, "/containers/json?all=1")
    if items is None:
        return None

    def one(c):
        cid = c["Id"]
        name = (c.get("Names") or ["/" + cid[:12]])[0].lstrip("/")
        info = docker_api(sock, f"/containers/{cid}/json") or {}
        state = info.get("State") or {}
        health = (state.get("Health") or {}).get("Status")
        item = {
            "name": name, "image": c.get("Image"), "state": c.get("State"), "status": c.get("Status"),
            "health": health or None, "restart_count": int(info.get("RestartCount") or 0),
            "cpu_percent": None, "mem_percent": None, "mem_usage": None,
            "started_at": state.get("StartedAt"), "exit_code": state.get("ExitCode"),
            "compose_service": (c.get("Labels") or {}).get("com.docker.compose.service"),
            "compose_project": (c.get("Labels") or {}).get("com.docker.compose.project"),
        }
        if c.get("State") == "running":
            st = docker_api(sock, f"/containers/{cid}/stats?stream=false", timeout=15)
            if st:
                item["cpu_percent"] = _cpu_pct(st)
                item["mem_percent"], item["mem_usage"] = _mem(st)
        problem = item["state"] != "running" or health == "unhealthy" or item["restart_count"] > 3
        if log_mode == "all" or (log_mode == "problems" and problem):
            body = docker_api(sock, f"/containers/{cid}/logs?stdout=1&stderr=1&timestamps=1&tail={lines}", raw=True, timeout=10)
            item["logs"] = [l[:500] for l in demux(body).splitlines()[-lines:]] if body else []
        return item

    with ThreadPoolExecutor(max_workers=8) as ex:
        return list(ex.map(one, items))


_DF = {"at": 0.0, "value": None}


def docker_disk(sock):
    """Quanto o Docker ocupa: imagens, containers, volumes e cache de build.
    Medir volumes é lento, então no modo --loop o resultado vale por 10 minutos."""
    if _DF["value"] is not None and time.time() - _DF["at"] < 600:
        return _DF["value"]
    df = docker_api(sock, "/system/df", timeout=60)
    if not df:
        return None
    imgs = df.get("Images") or []
    vols = df.get("Volumes") or []
    cons = df.get("Containers") or []
    cache = df.get("BuildCache") or []
    vsize = lambda v: max(0, (v.get("UsageData") or {}).get("Size") or 0)
    out = {
        "images": {"count": len(imgs), "size": sum(i.get("Size") or 0 for i in imgs), "reclaimable": sum(i.get("Size") or 0 for i in imgs if not i.get("Containers"))},
        "containers": {"count": len(cons), "size": sum(c.get("SizeRw") or 0 for c in cons)},
        "volumes": {"count": len(vols), "size": sum(vsize(v) for v in vols), "items": sorted(({"name": v.get("Name", "")[:120], "size": vsize(v)} for v in vols), key=lambda x: -x["size"])[:15]},
        "build_cache": {"count": len(cache), "size": sum(b.get("Size") or 0 for b in cache), "reclaimable": sum(b.get("Size") or 0 for b in cache if not b.get("InUse"))},
    }
    _DF.update(at=time.time(), value=out)
    return out


def containers_cli(log_mode, lines):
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
            _, lo, le = run(["docker", "logs", "--timestamps", "--tail", str(lines), name], timeout=10)
            item["logs"] = (lo + le).splitlines()[-lines:]
        res.append(item)
    return res


def journal():
    """Avisos e erros do journal do systemd na última hora (só na VPS; no container não existe)."""
    rc, out, _ = run(["journalctl", "-p", "warning", "--since", "-1h", "-n", "300", "-o", "json", "--no-pager"], timeout=20)
    if rc != 0:
        return []
    prio = {0: "emergency", 1: "alert", 2: "critical", 3: "error", 4: "warning", 5: "notice", 6: "info", 7: "debug"}
    res = []
    for l in out.splitlines():
        try:
            e = json.loads(l)
        except ValueError:
            continue
        msg = e.get("MESSAGE")
        if isinstance(msg, list):
            msg = bytes(msg).decode("utf-8", "replace")
        ts = e.get("__REALTIME_TIMESTAMP")
        res.append({
            "time": datetime.fromtimestamp(int(ts) / 1e6, timezone.utc).isoformat() if ts else None,
            "unit": e.get("_SYSTEMD_UNIT") or e.get("SYSLOG_IDENTIFIER") or "kernel",
            "level": prio.get(int(e.get("PRIORITY", 6)), "info"),
            "message": str(msg or "")[:500],
        })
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
    sock, lines = cfg.get("DOCKER_SOCKET", ""), max(10, min(200, int(cfg.get("LOG_LINES") or 60)))
    use_sock = bool(sock) and (sock.startswith("tcp://") or os.path.exists(sock))
    cont = containers_socket(sock, cfg.get("CONTAINER_LOGS", "problems"), lines) if use_sock else None
    if cont is None:
        cont = containers_cli(cfg.get("CONTAINER_LOGS", "problems"), lines)
    model = next((l.split(":", 1)[1].strip() for l in read("/proc/cpuinfo").splitlines() if l.startswith("model name")), None)
    os_name = next((l.split("=", 1)[1].strip('"') for l in read("/etc/os-release").splitlines() if l.startswith("PRETTY_NAME=")), platform.system())
    return {
        "agent_version": VERSION,
        "hostname": cfg.get("HOSTNAME") or socket.gethostname(),
        "os": os_name,
        "kernel": platform.release(),
        "uptime_seconds": float(read("/proc/uptime").split()[0] or 0),
        "collected_at": datetime.now(timezone.utc).isoformat(),
        "cpu": {"percent": round((1 - (i2 - i1) / (t2 - t1)) * 100, 1) if t2 > t1 else None, "cores": os.cpu_count(), "model": model},
        "load": list(os.getloadavg()),
        "memory": mem, "swap": swap,
        "disks": disks_at(split("DISK_PATHS")) if split("DISK_PATHS") else disks(split("IGNORE_MOUNTS")),
        "network": {"rx_bps": max(0, r2 - r1), "tx_bps": max(0, x2 - x1)},
        "services": services(split("SERVICES")),
        "programs": programs(),
        "timers": timers(split("TIMERS")),
        "containers": cont,
        "docker_disk": docker_disk(sock) if use_sock else None,
        "system_logs": journal() if cfg.get("JOURNAL") == "1" else [],
        "certificates": certificates(split("DOMAINS")),
        "updates": updates(),
        "reboot_required": os.path.exists("/var/run/reboot-required"),
    }


def send(cfg, data):
    req = urllib.request.Request(cfg["API_URL"], data=json.dumps(data).encode(), method="POST", headers={
        "Content-Type": "application/json", "Accept": "application/json", "Authorization": "Bearer " + cfg["TOKEN"],
        "User-Agent": "daquebrada-health-agent/" + VERSION,
    })
    ctx = None if cfg.get("VERIFY_TLS", "1") == "1" else ssl._create_unverified_context()  # noqa: S323 — só para HTTPS local com certificado próprio
    try:
        with urllib.request.urlopen(req, timeout=20, context=ctx) as r:
            return 0 if r.status < 300 else 1
    except Exception as e:  # noqa: BLE001
        print(f"Falha ao enviar: {e}", file=sys.stderr)
        return 1


def main():
    cfg = load_config()
    if "--print" in sys.argv:
        print(json.dumps(collect(cfg), indent=2, ensure_ascii=False))
        return 0
    loop = "--loop" in sys.argv
    if not cfg.get("TOKEN"):
        print("TOKEN vazio (" + CONFIG_FILE + " ou HEALTH_AGENT_TOKEN): nada enviado.", file=sys.stderr)
        if loop:   # no container, espera em vez de reiniciar sem parar
            time.sleep(3600)
        return 2
    if loop:
        i = sys.argv.index("--loop")
        every = int(sys.argv[i + 1]) if len(sys.argv) > i + 1 and sys.argv[i + 1].isdigit() else 60
        while True:
            t0 = time.time()
            try:
                send(cfg, collect(cfg))
            except Exception as e:  # noqa: BLE001 — o laço não pode morrer
                print(f"Falha na coleta: {e}", file=sys.stderr)
            sys.stdout.flush()
            time.sleep(max(5, every - (time.time() - t0)))
    return send(cfg, collect(cfg))


if __name__ == "__main__":
    sys.exit(main())

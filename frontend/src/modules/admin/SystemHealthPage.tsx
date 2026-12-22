import { useMemo, useState, type ReactNode } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Activity, AlertOctagon, CheckCircle2, ChevronDown, CircleHelp, Container, Cpu, Database, Play, FileText, HardDrive, Info, ListChecks, MemoryStick, RefreshCw, RotateCcw, Search, Server, Trash2, TriangleAlert } from 'lucide-react'
import { api } from '@/services/api'
import { ErrorState, Loading, PageHeader } from '@/components/States'
import { useTab } from '@/modules/admin/useTab'

type St = 'ok' | 'warning' | 'critical' | 'unknown' | 'info'
interface Check { key: string; group: 'server' | 'services' | 'containers' | 'app' | 'radio' | 'integrations'; label: string; status: St; value: string; detail: string }
interface ContainerInfo { name: string; image: string | null; state: string | null; status: string | null; health: string | null; restart_count: number; cpu_percent: number | null; mem_percent: number | null; mem_usage: string | null; started_at: string | null; exit_code?: number | null; compose_service?: string | null; logs: string[] }
interface DockerDisk {
  images: { count?: number; size?: number; reclaimable?: number }; containers: { count?: number; size?: number }
  volumes: { count?: number; size?: number; items: { name: string; size: number | null }[] }; build_cache: { count?: number; size?: number; reclaimable?: number }
}
interface Host {
  received_at: string; agent_version: string | null; hostname: string | null; os: string | null; kernel: string | null; uptime_seconds: number | null
  cpu: { percent: number | null; cores: number | null; model: string | null }; load: (number | null)[]
  memory: { total?: number; used?: number; percent?: number }; disks: { mount: string; total: number; used: number; percent: number }[]
  network: { rx_bps: number | null; tx_bps: number | null }; containers: ContainerInfo[]; docker_disk?: DockerDisk | null
}
interface Overview {
  status: St; generated_at: string; checks: Check[]; host: Host | null
  agent: { configured: boolean; age_seconds: number | null; stale_after: number }
  app: Record<string, string | boolean | null>
}
interface Point { t: string; status: St; cpu: number | null; memory: number | null; disk: number | null; load1: number | null; db_ms: number | null; queue: number | null; rx_bps: number | null; tx_bps: number | null; containers_down: number | null }
interface LogEntry { id: string; time: string | null; channel: string; level: string; message: string; context: string; trace: string }
interface LogFile { id: string; name: string; size: number; modified_at: string | null; readable: boolean; source?: 'laravel' | 'file' | 'container' | 'system' }
interface FailedJob { uuid: string; queue: string; job: string; error: string; trace: string; failed_at: string }
interface DbCheck { key: string; label: string; status: St; value: string; detail: string; items: string[]; items_total: number }
interface DbAudit { status: St; ran_at: string; duration_ms: number; driver: string; version: string; summary: { critical: number; warning: number; ok: number }; checks: DbCheck[] }
interface HealthEvent { id: number; check_key: string; from_status: St | null; to_status: St; message: string; created_at: string }

// Cores de estado reservadas (sempre com ícone e texto; nunca só a cor)
const STATUS: Record<St, { label: string; color: string; icon: typeof CheckCircle2 }> = {
  ok: { label: 'Saudável', color: '#0aac23', icon: CheckCircle2 },
  warning: { label: 'Atenção', color: '#fbb315', icon: TriangleAlert },
  critical: { label: 'Crítico', color: '#dc3c3d', icon: AlertOctagon },
  unknown: { label: 'Sem dados', color: '#8a8a8a', icon: CircleHelp },
  info: { label: 'Informação', color: '#5b6b7f', icon: Info },
}
const GROUPS: { key: Check['group']; label: string; icon: typeof Server }[] = [
  { key: 'server', label: 'Servidor (VPS)', icon: Server },
  { key: 'services', label: 'Serviços', icon: ListChecks },
  { key: 'containers', label: 'Containers', icon: Container },
  { key: 'app', label: 'Aplicação', icon: Activity },
  { key: 'radio', label: 'Rádio', icon: Activity },
  { key: 'integrations', label: 'Integrações', icon: Info },
]
const TABS = ['Visão geral', 'Servidor', 'Containers', 'Banco de dados', 'Logs', 'Fila', 'Eventos'] as const
type Tab = (typeof TABS)[number]

const fmtBytes = (b?: number | null) => {
  if (b == null) return '—'
  const u = ['B', 'KB', 'MB', 'GB', 'TB']
  let i = 0
  while (b >= 1024 && i < 4) { b /= 1024; i++ }
  return `${b.toLocaleString('pt-BR', { maximumFractionDigits: i ? 1 : 0 })} ${u[i]}`
}
const fmtUptime = (s?: number | null) => {
  if (!s) return '—'
  const d = Math.floor(s / 86400), h = Math.floor((s % 86400) / 3600), m = Math.floor((s % 3600) / 60)
  return d ? `${d} d ${h} h` : h ? `${h} h ${m} min` : `${m} min`
}
const fmtTime = (iso: string) => new Date(iso).toLocaleString('pt-BR', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' })

export function StatusBadge({ s, big = false }: { s: St; big?: boolean }) {
  const { label, color, icon: Icon } = STATUS[s]
  return (
    <span className={`inline-flex items-center gap-1.5 rounded-full font-semibold ${big ? 'px-3 py-1 text-sm' : 'px-2 py-0.5 text-xs'}`} style={{ background: `${color}22`, boxShadow: `inset 0 0 0 1px ${color}66` }}>
      <Icon size={big ? 16 : 13} style={{ color }} aria-hidden="true" /> {label}
    </span>
  )
}

/** Saúde do Sistema: VPS, serviços, containers, disco, memória, CPU, aplicação, logs (Laravel, containers e sistema), fila e eventos (superadmin). */
export function SystemHealthPage() {
  const [tab, setTab] = useTab<Tab>('Visão geral', TABS)
  const [logFile, setLogFile] = useState('')
  const q = useQuery({ queryKey: ['system-health'], queryFn: () => api<{ data: Overview }>('/admin/system-health'), refetchInterval: 20_000 })
  const o = q.data?.data
  const counts = useMemo(() => {
    const c = { critical: 0, warning: 0 }
    o?.checks.forEach((x) => { if (x.status === 'critical') c.critical++; if (x.status === 'warning') c.warning++ })
    return c
  }, [o])

  return (
    <div className="space-y-5">
      <PageHeader title="Saúde do Sistema" subtitle="Servidor, serviços, containers, aplicação e logs. Atualiza a cada 20 s."
        action={<button className="btn-ghost" onClick={() => void q.refetch()} disabled={q.isFetching}><RefreshCw size={16} className={q.isFetching ? 'animate-spin' : ''} /> Atualizar</button>} />

      {o && (
        <section className="flex flex-wrap items-center gap-4 rounded-2xl p-4" style={{ background: `${STATUS[o.status].color}14`, boxShadow: `inset 0 0 0 1px ${STATUS[o.status].color}55` }} aria-live="polite">
          <StatusBadge s={o.status} big />
          <p className="text-sm">
            {o.status === 'ok' ? 'Tudo funcionando.' : `${counts.critical} crítico(s) e ${counts.warning} em atenção.`}
            {o.host?.hostname && <> · Servidor <b>{o.host.hostname}</b></>}
            {o.app.env && <> · ambiente <b>{String(o.app.env)}</b></>}
          </p>
          <span className="ml-auto text-xs text-neutral-500">Gerado {fmtTime(o.generated_at)}</span>
        </section>
      )}

      <div role="tablist" aria-label="Seções" className="flex gap-1 overflow-x-auto border-b border-black/10 dark:border-white/10">
        {TABS.map((t) => (
          <button key={t} role="tab" aria-selected={tab === t} onClick={() => setTab(t)}
            className={`whitespace-nowrap border-b-2 px-3 py-2 text-sm font-semibold ${tab === t ? 'border-brand' : 'border-transparent text-neutral-500 hover:text-ink dark:hover:text-paper'}`}>{t}</button>
        ))}
      </div>

      {q.isLoading ? <Loading /> : q.error ? <ErrorState error={q.error} /> : o && (
        <>
          {tab === 'Visão geral' && <OverviewTab o={o} />}
          {tab === 'Servidor' && <ServerTab o={o} />}
          {tab === 'Containers' && <ContainersTab o={o} onLogs={(id) => { setLogFile(id); setTab('Logs') }} />}
          {tab === 'Banco de dados' && <DatabaseTab />}
          {tab === 'Logs' && <LogsTab file={logFile} setFile={setLogFile} />}
          {tab === 'Fila' && <QueueTab o={o} />}
          {tab === 'Eventos' && <EventsTab />}
        </>
      )}
    </div>
  )
}

function CheckList({ checks }: { checks: Check[] }) {
  const order: St[] = ['critical', 'warning', 'unknown', 'ok', 'info']
  const sorted = [...checks].sort((a, b) => order.indexOf(a.status) - order.indexOf(b.status))
  return (
    <ul className="divide-y divide-black/5 dark:divide-white/10">
      {sorted.map((c) => (
        <li key={c.key} className="flex flex-wrap items-start gap-x-3 gap-y-1 py-2.5">
          <span className="w-28 shrink-0"><StatusBadge s={c.status} /></span>
          <span className="min-w-0 flex-1">
            <span className="block font-medium">{c.label}</span>
            {c.detail && <span className="block text-sm text-neutral-500">{c.detail}</span>}
          </span>
          <span className="font-semibold tabular-nums">{c.value}</span>
        </li>
      ))}
    </ul>
  )
}

function OverviewTab({ o }: { o: Overview }) {
  const h = o.host
  return (
    <div className="space-y-5">
      {h && (
        <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
          <Gauge icon={Cpu} label="CPU" value={h.cpu.percent} sub={`${h.cpu.cores ?? '—'} núcleos · carga ${h.load[0]?.toFixed(2) ?? '—'}`} limits={[80, 95]} />
          <Gauge icon={MemoryStick} label="Memória" value={h.memory.percent ?? null} sub={`${fmtBytes(h.memory.used)} de ${fmtBytes(h.memory.total)}`} limits={[85, 95]} />
          <Gauge icon={HardDrive} label="Disco mais cheio" value={Math.max(0, ...h.disks.map((d) => d.percent ?? 0))} sub={h.disks.slice().sort((a, b) => b.percent - a.percent)[0]?.mount ?? '—'} limits={[80, 90]} />
          <Gauge icon={Container} label="Containers rodando" value={null} text={`${h.containers.filter((c) => c.state === 'running').length} de ${h.containers.length}`} sub={`Ligado há ${fmtUptime(h.uptime_seconds)}`} />
        </div>
      )}
      {!o.agent.configured && (
        <p className="surface p-4 text-sm">O agente do servidor não está configurado: CPU, memória, disco, serviços e containers aparecem depois de instalar <code>infrastructure/health-agent</code> e definir <code>HEALTH_AGENT_TOKEN</code>.</p>
      )}
      <div className="grid gap-4 xl:grid-cols-2">
        {GROUPS.map((g) => {
          const checks = o.checks.filter((c) => c.group === g.key)
          if (checks.length === 0) return null
          const worst = checks.reduce<St>((w, c) => (['critical', 'warning', 'unknown', 'ok'].indexOf(c.status) < ['critical', 'warning', 'unknown', 'ok'].indexOf(w) ? c.status : w), 'ok')
          return (
            <section key={g.key} className="surface p-4" aria-labelledby={`g-${g.key}`}>
              <h2 id={`g-${g.key}`} className="mb-1 flex items-center gap-2 font-bold"><g.icon size={18} /> {g.label} <span className="ml-auto">{g.key !== 'integrations' && <StatusBadge s={worst} />}</span></h2>
              <CheckList checks={checks} />
            </section>
          )
        })}
      </div>
      <AppInfo app={o.app} />
    </div>
  )
}

function Gauge({ icon: Icon, label, value, sub, limits, text }: { icon: typeof Cpu; label: string; value: number | null; sub: string; limits?: [number, number]; text?: string }) {
  const st: St = value == null || !limits ? 'info' : value >= limits[1] ? 'critical' : value >= limits[0] ? 'warning' : 'ok'
  return (
    <div className="surface p-4">
      <p className="flex items-center gap-2 text-sm text-neutral-500"><Icon size={16} /> {label}</p>
      <p className="mt-1 text-3xl font-extrabold tabular-nums">{text ?? (value == null ? '—' : `${value.toLocaleString('pt-BR', { maximumFractionDigits: 1 })}%`)}</p>
      {value != null && limits && (
        <div className="mt-2 h-2 rounded-full bg-black/5 dark:bg-white/10" role="meter" aria-valuenow={value} aria-valuemin={0} aria-valuemax={100} aria-label={label}>
          <div className="h-2 rounded-full" style={{ width: `${Math.min(100, value)}%`, background: STATUS[st].color }} />
        </div>
      )}
      <p className="mt-2 truncate text-xs text-neutral-500">{sub}</p>
    </div>
  )
}

function AppInfo({ app }: { app: Overview['app'] }) {
  const rows: [string, ReactNode][] = [
    ['Ambiente', String(app.env)], ['Versão', app.version ? String(app.version) : 'não informada (APP_VERSION)'],
    ['PHP', String(app.php)], ['Laravel', String(app.laravel)], ['Fila', String(app.queue)], ['Cache', String(app.cache)],
    ['Fuso', String(app.timezone)], ['Config em cache', app.config_cached ? 'sim' : 'não'], ['Rotas em cache', app.routes_cached ? 'sim' : 'não'],
    ['memory_limit', String(app.memory_limit)], ['upload_max_filesize', String(app.upload_max)], ['Depuração', app.debug ? 'ligada' : 'desligada'],
  ]
  return (
    <section className="surface p-4" aria-labelledby="app-h">
      <h2 id="app-h" className="mb-2 font-bold">Aplicação</h2>
      <dl className="grid grid-cols-2 gap-x-6 gap-y-1 text-sm md:grid-cols-3">
        {rows.map(([k, v]) => <div key={k} className="flex justify-between gap-2 border-b border-black/5 py-1 dark:border-white/10"><dt className="text-neutral-500">{k}</dt><dd className="text-right font-medium">{v}</dd></div>)}
      </dl>
    </section>
  )
}

// ------------------------------------------------------------------ Servidor

function ServerTab({ o }: { o: Overview }) {
  const [hours, setHours] = useState(24)
  const hist = useQuery({ queryKey: ['system-health-history', hours], queryFn: () => api<{ data: Point[] }>(`/admin/system-health/history?hours=${hours}`), refetchInterval: 60_000 })
  const pts = hist.data?.data ?? []
  const h = o.host
  return (
    <div className="space-y-5">
      {h ? (
        <section className="surface p-4">
          <h2 className="mb-2 font-bold">{h.hostname}</h2>
          <dl className="grid grid-cols-1 gap-x-6 gap-y-1 text-sm sm:grid-cols-2 lg:grid-cols-3">
            {[['Sistema', h.os], ['Kernel', h.kernel], ['Processador', h.cpu.model], ['Ligado há', fmtUptime(h.uptime_seconds)], ['Rede (entrada/saída)', `${fmtBytes(h.network.rx_bps)}/s · ${fmtBytes(h.network.tx_bps)}/s`], ['Último relatório', `${fmtTime(h.received_at)} (agente ${h.agent_version ?? '?'})`]].map(([k, v]) => (
              <div key={k} className="flex justify-between gap-2 border-b border-black/5 py-1 dark:border-white/10"><dt className="text-neutral-500">{k}</dt><dd className="truncate text-right font-medium">{v ?? '—'}</dd></div>
            ))}
          </dl>
          <h3 className="mb-1 mt-4 text-sm font-semibold">Discos</h3>
          <ul className="space-y-2">
            {h.disks.map((d) => (
              <li key={d.mount} className="text-sm">
                <div className="flex justify-between"><span className="font-mono">{d.mount}</span><span className="tabular-nums">{d.percent}% · {fmtBytes(d.used)} de {fmtBytes(d.total)}</span></div>
                <div className="mt-1 h-2 rounded-full bg-black/5 dark:bg-white/10"><div className="h-2 rounded-full" style={{ width: `${d.percent}%`, background: STATUS[d.percent >= 90 ? 'critical' : d.percent >= 80 ? 'warning' : 'ok'].color }} /></div>
              </li>
            ))}
          </ul>
        </section>
      ) : <p className="surface p-4 text-sm text-neutral-500">Sem dados do servidor: o agente ainda não enviou relatórios.</p>}

      <section className="surface p-4">
        <div className="mb-3 flex flex-wrap items-center gap-2">
          <h2 className="font-bold">Histórico</h2>
          <div className="ml-auto flex gap-1" role="group" aria-label="Período">
            {[[6, '6 h'], [24, '24 h'], [72, '3 dias'], [168, '7 dias']].map(([v, l]) => <button key={v} onClick={() => setHours(Number(v))} className={`chip ${hours === v ? 'chip-active' : ''}`}>{l}</button>)}
          </div>
        </div>
        {hist.isLoading ? <Loading /> : pts.length === 0 ? <p className="text-sm text-neutral-500">Ainda sem histórico. Ele é gravado a cada minuto pelo agendador.</p> : (
          <div className="grid gap-5 md:grid-cols-2 xl:grid-cols-3">
            <LineChart title="CPU (%)" points={pts} field="cpu" max={100} unit="%" warn={80} />
            <LineChart title="Memória (%)" points={pts} field="memory" max={100} unit="%" warn={85} />
            <LineChart title="Disco mais cheio (%)" points={pts} field="disk" max={100} unit="%" warn={80} />
            <LineChart title="Carga (1 min)" points={pts} field="load1" />
            <LineChart title="Latência do banco (ms)" points={pts} field="db_ms" unit=" ms" />
            <LineChart title="Tarefas na fila" points={pts} field="queue" />
          </div>
        )}
      </section>

      <section className="surface p-4"><h2 className="mb-1 font-bold">Serviços do servidor</h2><CheckList checks={o.checks.filter((c) => c.group === 'services')} /></section>
    </div>
  )
}

/** Gráfico de linha simples (uma série, sem legenda) com cruz e dica ao passar o mouse. */
function LineChart({ title, points, field, max, unit = '', warn }: { title: string; points: Point[]; field: keyof Point; max?: number; unit?: string; warn?: number }) {
  const [hover, setHover] = useState<number | null>(null)
  const W = 320, H = 120, P = 4
  const vals = points.map((p) => (p[field] as number | null))
  const top = max ?? Math.max(1, ...vals.filter((v): v is number => v != null)) * 1.15
  const x = (i: number) => P + (i / Math.max(1, points.length - 1)) * (W - 2 * P)
  const y = (v: number) => H - P - (v / top) * (H - 2 * P)
  let d = ''
  vals.forEach((v, i) => { if (v == null) return; d += `${d && vals[i - 1] != null ? 'L' : 'M'}${x(i).toFixed(1)},${y(v).toFixed(1)}` })
  const last = [...vals].reverse().find((v) => v != null)
  const hv = hover != null ? vals[hover] : null
  const fmt = (v: number | null) => (v == null ? 'sem dado' : `${v.toLocaleString('pt-BR', { maximumFractionDigits: 1 })}${unit}`)
  return (
    <figure>
      <figcaption className="flex justify-between text-sm"><span className="font-semibold">{title}</span><span className="tabular-nums text-neutral-500">{hover != null ? `${fmtTime(points[hover].t)}: ${fmt(hv ?? null)}` : `agora: ${fmt(last ?? null)}`}</span></figcaption>
      <svg viewBox={`0 0 ${W} ${H}`} className="mt-1 h-32 w-full overflow-visible" role="img" aria-label={`${title}: valor atual ${fmt(last ?? null)}`}
        onMouseLeave={() => setHover(null)}
        onMouseMove={(e) => { const r = e.currentTarget.getBoundingClientRect(); setHover(Math.max(0, Math.min(points.length - 1, Math.round(((e.clientX - r.left) / r.width * W - P) / (W - 2 * P) * (points.length - 1))))) }}>
        <line x1={P} x2={W - P} y1={H - P} y2={H - P} stroke="currentColor" strokeOpacity={0.15} />
        {warn != null && warn < top && <line x1={P} x2={W - P} y1={y(warn)} y2={y(warn)} stroke={STATUS.warning.color} strokeDasharray="4 4" strokeWidth={1} />}
        <path d={d} fill="none" stroke="#257de0" strokeWidth={2} strokeLinejoin="round" strokeLinecap="round" vectorEffect="non-scaling-stroke" />
        {hover != null && <line x1={x(hover)} x2={x(hover)} y1={P} y2={H - P} stroke="currentColor" strokeOpacity={0.35} />}
        {hover != null && hv != null && <circle cx={x(hover)} cy={y(hv)} r={4} fill="#257de0" stroke="var(--color-paper, #fff)" strokeWidth={2} />}
      </svg>
      <div className="flex justify-between text-[11px] text-neutral-500"><span>{fmtTime(points[0].t)}</span><span>{fmtTime(points[points.length - 1].t)}</span></div>
    </figure>
  )
}

// ------------------------------------------------------------------ Containers

const containerStatus = (c: ContainerInfo): St => c.state !== 'running' || c.health === 'unhealthy' ? 'critical' : c.health === 'starting' || c.restart_count > 3 ? 'warning' : 'ok'

function Bar({ value, limits }: { value: number | null; limits: [number, number] }) {
  if (value == null) return null
  const st: St = value >= limits[1] ? 'critical' : value >= limits[0] ? 'warning' : 'ok'
  return <div className="mt-1 h-1.5 w-24 rounded-full bg-black/5 dark:bg-white/10"><div className="h-1.5 rounded-full" style={{ width: `${Math.min(100, value)}%`, background: STATUS[st].color }} /></div>
}

function ContainersTab({ o, onLogs }: { o: Overview; onLogs: (fileId: string) => void }) {
  const [filter, setFilter] = useState<'all' | 'problems'>('all')
  const files = useQuery({ queryKey: ['health-log-files'], queryFn: () => api<{ data: LogFile[] }>('/admin/system-health/logs/files') })
  const list = o.host?.containers ?? []
  if (!o.host) return <p className="surface p-4 text-sm text-neutral-500">Sem dados: o agente do servidor ainda não enviou relatórios. No Docker local, defina <code>HEALTH_AGENT_TOKEN</code> e suba o serviço <code>health-agent</code> do docker-compose.</p>
  if (list.length === 0) return <p className="surface p-4 text-sm text-neutral-500">Nenhum container encontrado (o Docker está instalado e o agente consegue ler o socket?).</p>
  const order: St[] = ['critical', 'warning', 'unknown', 'ok', 'info']
  const sorted = [...list].sort((a, b) => order.indexOf(containerStatus(a)) - order.indexOf(containerStatus(b)) || a.name.localeCompare(b.name))
  const shown = filter === 'problems' ? sorted.filter((c) => containerStatus(c) !== 'ok') : sorted
  const running = list.filter((c) => c.state === 'running').length
  const problems = list.filter((c) => containerStatus(c) !== 'ok').length
  const cpu = list.reduce((t, c) => t + (c.cpu_percent ?? 0), 0)
  const logId = (name: string) => files.data?.data.find((f) => f.name === `container/${name}`)?.id
  const dd = o.host.docker_disk
  return (
    <div className="space-y-4">
      <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
        <div className="surface p-4"><p className="text-sm text-neutral-500">Rodando</p><p className="text-3xl font-extrabold tabular-nums">{running} <span className="text-base font-semibold text-neutral-500">de {list.length}</span></p></div>
        <div className="surface p-4"><p className="text-sm text-neutral-500">Com problema</p><p className="text-3xl font-extrabold tabular-nums">{problems}</p>{problems > 0 && <StatusBadge s="critical" />}</div>
        <div className="surface p-4"><p className="text-sm text-neutral-500">CPU somada</p><p className="text-3xl font-extrabold tabular-nums">{cpu.toLocaleString('pt-BR', { maximumFractionDigits: 1 })}%</p><p className="text-xs text-neutral-500">100% = 1 núcleo inteiro</p></div>
        <div className="surface p-4"><p className="text-sm text-neutral-500">Disco do Docker</p><p className="text-3xl font-extrabold tabular-nums">{dd ? fmtBytes((dd.images.size ?? 0) + (dd.containers.size ?? 0) + (dd.volumes.size ?? 0) + (dd.build_cache.size ?? 0)) : '—'}</p><p className="text-xs text-neutral-500">imagens, containers, volumes e cache</p></div>
      </div>

      <div className="flex gap-1" role="group" aria-label="Filtro">
        <button className={`chip ${filter === 'all' ? 'chip-active' : ''}`} onClick={() => setFilter('all')}>Todos ({list.length})</button>
        <button className={`chip ${filter === 'problems' ? 'chip-active' : ''}`} onClick={() => setFilter('problems')}>Só com problema ({problems})</button>
      </div>

      <div className="surface overflow-x-auto">
        <table className="w-full min-w-[760px] text-sm">
          <thead className="bg-mist text-left dark:bg-neutral-800"><tr>{['Estado', 'Container', 'Situação', 'CPU', 'Memória', 'Reinícios', 'Log'].map((h) => <th key={h} className="px-3 py-2 font-semibold">{h}</th>)}</tr></thead>
          <tbody>
            {shown.length === 0 && <tr><td colSpan={7} className="px-3 py-4 text-neutral-500">Nenhum container com problema.</td></tr>}
            {shown.map((c) => {
              const id = logId(c.name)
              const errs = (c.logs ?? []).filter((l) => /\b(fatal|panic|error|exception|failed|critical)\b/i.test(l)).length
              return (
                <tr key={c.name} className="border-t border-black/5 align-top dark:border-white/10">
                  <td className="px-3 py-2"><StatusBadge s={containerStatus(c)} /></td>
                  <td className="px-3 py-2"><b>{c.name}</b>{c.compose_service && <span className="ml-1 text-xs text-neutral-500">({c.compose_service})</span>}<span className="block max-w-xs truncate text-xs text-neutral-500">{c.image}</span></td>
                  <td className="px-3 py-2">{c.status}{c.health && <span className="block text-xs text-neutral-500">health: {c.health}</span>}{c.state !== 'running' && c.exit_code != null && <span className="block text-xs text-neutral-500">código de saída {c.exit_code}</span>}</td>
                  <td className="px-3 py-2 tabular-nums">{c.cpu_percent != null ? `${c.cpu_percent.toLocaleString('pt-BR')}%` : '—'}<Bar value={c.cpu_percent} limits={[80, 95]} /></td>
                  <td className="px-3 py-2 tabular-nums">{c.mem_percent != null ? `${c.mem_percent.toLocaleString('pt-BR')}%` : '—'}<Bar value={c.mem_percent} limits={[85, 95]} /><span className="block text-xs text-neutral-500">{c.mem_usage}</span></td>
                  <td className="px-3 py-2 tabular-nums">{c.restart_count}</td>
                  <td className="px-3 py-2">
                    {id ? <button className="btn-ghost !px-2 !py-1 text-xs" onClick={() => onLogs(id)}><FileText size={14} /> Ver log{errs > 0 && <span className="ml-1 rounded-full px-1.5 text-[11px] font-bold" style={{ background: `${STATUS.critical.color}22` }}>{errs} erro(s)</span>}</button> : <span className="text-xs text-neutral-500">—</span>}
                  </td>
                </tr>
              )
            })}
          </tbody>
        </table>
      </div>

      {dd && (
        <section className="surface p-4" aria-labelledby="dd-h">
          <h2 id="dd-h" className="mb-2 flex items-center gap-2 font-bold"><HardDrive size={18} /> Uso de disco do Docker</h2>
          <dl className="grid grid-cols-1 gap-x-6 gap-y-1 text-sm sm:grid-cols-2 lg:grid-cols-4">
            {[
              ['Imagens', `${fmtBytes(dd.images.size)} (${dd.images.count ?? 0})`, dd.images.reclaimable ? `${fmtBytes(dd.images.reclaimable)} sem uso` : ''],
              ['Containers', `${fmtBytes(dd.containers.size)} (${dd.containers.count ?? 0})`, 'camada gravável'],
              ['Volumes', `${fmtBytes(dd.volumes.size)} (${dd.volumes.count ?? 0})`, 'dados (banco, uploads…)'],
              ['Cache de build', `${fmtBytes(dd.build_cache.size)}`, dd.build_cache.reclaimable ? `${fmtBytes(dd.build_cache.reclaimable)} liberável` : ''],
            ].map(([k, v, sub]) => <div key={k} className="border-b border-black/5 py-1 dark:border-white/10"><dt className="text-neutral-500">{k}</dt><dd className="font-semibold tabular-nums">{v}</dd>{sub && <dd className="text-xs text-neutral-500">{sub}</dd>}</div>)}
          </dl>
          {dd.volumes.items.length > 0 && (
            <>
              <h3 className="mb-1 mt-4 text-sm font-semibold">Maiores volumes</h3>
              <ul className="space-y-1 text-sm">
                {dd.volumes.items.map((v) => <li key={v.name} className="flex justify-between gap-2"><span className="truncate font-mono text-xs">{v.name}</span><span className="tabular-nums">{fmtBytes(v.size)}</span></li>)}
              </ul>
            </>
          )}
          <p className="mt-3 text-xs text-neutral-500">Para liberar espaço de imagens sem uso e cache: <code>docker system prune</code> (o painel só lê, não apaga nada).</p>
        </section>
      )}
    </div>
  )
}

// ------------------------------------------------------------------ Logs

const LEVEL_COLOR: Record<string, St> = { debug: 'info', info: 'info', notice: 'info', warning: 'warning', error: 'critical', critical: 'critical', alert: 'critical', emergency: 'critical' }

const SOURCES: { key: NonNullable<LogFile['source']>; label: string }[] = [
  { key: 'laravel', label: 'Aplicação (Laravel)' },
  { key: 'file', label: 'Arquivos do servidor' },
  { key: 'container', label: 'Containers' },
  { key: 'system', label: 'Sistema operacional' },
]

function LogsTab({ file, setFile }: { file: string; setFile: (id: string) => void }) {
  const files = useQuery({ queryKey: ['health-log-files'], queryFn: () => api<{ data: LogFile[] }>('/admin/system-health/logs/files') })
  const [level, setLevel] = useState(file ? 'info' : 'warning')
  const [q, setQ] = useState('')
  const [term, setTerm] = useState('')
  const [live, setLive] = useState(false)
  const current = file || files.data?.data[0]?.id || ''
  const logs = useQuery({
    queryKey: ['health-logs', current, level, term],
    queryFn: () => api<{ data: { entries: LogEntry[]; counts: Record<string, number>; truncated: boolean } }>(`/admin/system-health/logs?${new URLSearchParams({ file: current, level, ...(term ? { q: term } : {}) })}`),
    enabled: !!current,
    refetchInterval: live ? 15_000 : false,
  })
  const pick = (id: string) => {
    const src = files.data?.data.find((f) => f.id === id)?.source
    if (src === 'container' || src === 'system') setLevel('info')
    setFile(id)
  }
  const d = logs.data?.data
  return (
    <div className="space-y-3">
      <form className="flex flex-wrap items-end gap-2" onSubmit={(e) => { e.preventDefault(); setTerm(q.trim()) }}>
        <label className="text-sm"><span className="label">Arquivo</span>
          <select className="field" value={current} onChange={(e) => pick(e.target.value)}>
            {SOURCES.map((g) => {
              const items = files.data?.data.filter((f) => (f.source ?? 'laravel') === g.key) ?? []
              return items.length === 0 ? null : (
                <optgroup key={g.key} label={g.label}>
                  {items.map((f) => <option key={f.id} value={f.id} disabled={!f.readable}>{f.name} ({fmtBytes(f.size)}){f.readable ? '' : ' — sem permissão'}</option>)}
                </optgroup>
              )
            })}
          </select>
        </label>
        <label className="text-sm"><span className="label">Nível mínimo</span>
          <select className="field" value={level} onChange={(e) => setLevel(e.target.value)}>
            {['debug', 'info', 'notice', 'warning', 'error', 'critical'].map((l) => <option key={l} value={l}>{l}</option>)}
          </select>
        </label>
        <label className="min-w-48 flex-1 text-sm"><span className="label">Buscar</span>
          <span className="relative block"><Search size={16} className="absolute left-3 top-3 text-neutral-400" /><input className="field pl-9" value={q} onChange={(e) => setQ(e.target.value)} placeholder="texto, classe, rota…" /></span>
        </label>
        <button className="btn-primary">Filtrar</button>
        <button type="button" className="btn-ghost" onClick={() => void logs.refetch()} aria-label="Recarregar"><RefreshCw size={16} className={logs.isFetching ? 'animate-spin' : ''} /></button>
        <label className="flex items-center gap-2 pb-2 text-sm"><input type="checkbox" checked={live} onChange={(e) => setLive(e.target.checked)} /> Ao vivo (15 s)</label>
      </form>
      {files.data && !files.data.data.some((f) => f.source === 'container') && (
        <p className="text-xs text-neutral-500">Os logs dos containers e do sistema aparecem aqui quando o agente do servidor está ligado (serviço <code>health-agent</code> no Docker ou <code>infrastructure/health-agent</code> na VPS).</p>
      )}
      {d && (
        <p className="flex flex-wrap gap-2 text-xs text-neutral-500">
          {Object.entries(d.counts).map(([k, v]) => <span key={k} className="rounded-full bg-black/5 px-2 py-0.5 dark:bg-white/10">{k}: {v}</span>)}
          {d.truncated && <span>Mostrando só o fim do arquivo (últimos 2 MB).</span>}
          <span>Segredos, e-mails, CPFs e IPs aparecem mascarados. Cada consulta fica registrada na auditoria.</span>
        </p>
      )}
      {logs.isLoading ? <Loading /> : logs.error ? <ErrorState error={logs.error} /> : (
        <ul className="surface divide-y divide-black/5 dark:divide-white/10">
          {d?.entries.length === 0 && <li className="p-4 text-sm text-neutral-500">Nada encontrado com esses filtros.</li>}
          {d?.entries.map((e) => (
            <li key={e.id + (e.time ?? '')} className="p-3">
              <details>
                <summary className="flex cursor-pointer list-none flex-wrap items-start gap-x-3 gap-y-1">
                  <span className="w-24 shrink-0"><span className="inline-flex items-center gap-1 rounded px-1.5 py-0.5 text-[11px] font-bold uppercase" style={{ background: `${STATUS[LEVEL_COLOR[e.level] ?? 'info'].color}22` }}>{e.level}</span></span>
                  <span className="w-32 shrink-0 font-mono text-xs text-neutral-500">{e.time ?? '—'}</span>
                  <span className="min-w-0 flex-1 break-words font-mono text-[13px]">{e.message}</span>
                  {(e.context || e.trace) && <ChevronDown size={16} className="shrink-0 text-neutral-400" />}
                </summary>
                {e.context && <pre className="mt-2 max-h-60 overflow-auto rounded-lg bg-black/5 p-2 text-[11px] dark:bg-white/5">{e.context}</pre>}
                {e.trace && <pre className="mt-2 max-h-80 overflow-auto rounded-lg bg-ink p-2 text-[11px] text-paper">{e.trace}</pre>}
              </details>
            </li>
          ))}
        </ul>
      )}
    </div>
  )
}

// ------------------------------------------------------------------ Fila

function QueueTab({ o }: { o: Overview }) {
  const qc = useQueryClient()
  const jobs = useQuery({ queryKey: ['health-failed-jobs'], queryFn: () => api<{ data: FailedJob[] }>('/admin/system-health/failed-jobs') })
  const retry = useMutation({ mutationFn: (uuid: string) => api(`/admin/system-health/failed-jobs/${uuid}/retry`, { method: 'POST' }), onSuccess: () => void qc.invalidateQueries({ queryKey: ['health-failed-jobs'] }) })
  const forget = useMutation({ mutationFn: (uuid: string) => api(`/admin/system-health/failed-jobs/${uuid}`, { method: 'DELETE' }), onSuccess: () => void qc.invalidateQueries({ queryKey: ['health-failed-jobs'] }) })
  return (
    <div className="space-y-4">
      <section className="surface p-4"><CheckList checks={o.checks.filter((c) => ['queue', 'failed_jobs', 'horizon', 'scheduler'].includes(c.key))} /></section>
      <section className="surface p-4">
        <h2 className="mb-2 font-bold">Tarefas com falha</h2>
        {jobs.isLoading ? <Loading /> : (jobs.data?.data.length ?? 0) === 0 ? <p className="text-sm text-neutral-500">Nenhuma tarefa com falha.</p> : (
          <ul className="divide-y divide-black/5 dark:divide-white/10">
            {jobs.data?.data.map((j) => (
              <li key={j.uuid} className="py-3">
                <div className="flex flex-wrap items-start gap-2">
                  <span className="min-w-0 flex-1"><b>{j.job}</b> <span className="text-xs text-neutral-500">fila {j.queue} · {fmtTime(j.failed_at)}</span><span className="block break-words text-sm text-red-700 dark:text-red-300">{j.error}</span></span>
                  <button className="btn-ghost" onClick={() => retry.mutate(j.uuid)} disabled={retry.isPending}><RotateCcw size={16} /> Reenviar</button>
                  <button className="btn-ghost" onClick={() => { if (confirm('Apagar o registro desta falha?')) forget.mutate(j.uuid) }}><Trash2 size={16} /> Apagar</button>
                </div>
                <details className="mt-1"><summary className="cursor-pointer text-xs font-semibold">Detalhes</summary><pre className="mt-1 max-h-72 overflow-auto rounded-lg bg-ink p-2 text-[11px] text-paper">{j.trace}</pre></details>
              </li>
            ))}
          </ul>
        )}
      </section>
    </div>
  )
}

// ------------------------------------------------------------------ Eventos

function EventsTab() {
  const ev = useQuery({ queryKey: ['health-events'], queryFn: () => api<{ data: HealthEvent[] }>('/admin/system-health/events'), refetchInterval: 60_000 })
  if (ev.isLoading) return <Loading />
  const list = ev.data?.data ?? []
  return (
    <section className="surface p-4">
      <h2 className="mb-1 flex items-center gap-2 font-bold"><FileText size={18} /> Mudanças de estado</h2>
      <p className="mb-2 text-sm text-neutral-500">Cada vez que uma verificação muda (por exemplo, de saudável para crítico). Guardado por 90 dias.</p>
      {list.length === 0 ? <p className="text-sm text-neutral-500">Nenhuma mudança registrada.</p> : (
        <ol className="divide-y divide-black/5 dark:divide-white/10">
          {list.map((e) => (
            <li key={e.id} className="flex flex-wrap items-start gap-x-3 gap-y-1 py-2 text-sm">
              <span className="w-28 shrink-0 font-mono text-xs text-neutral-500">{fmtTime(e.created_at)}</span>
              <span className="flex shrink-0 items-center gap-1">{e.from_status && <StatusBadge s={e.from_status} />}<span aria-hidden="true">→</span><span className="sr-only">para</span><StatusBadge s={e.to_status} /></span>
              <span className="min-w-0 flex-1">{e.message}</span>
            </li>
          ))}
        </ol>
      )}
    </section>
  )
}

// ------------------------------------------------------------------ Banco de dados

function DbCheckRow({ c }: { c: DbCheck }) {
  const [open, setOpen] = useState(c.status === 'critical')
  const has = c.items.length > 0
  return (
    <li className="py-2.5">
      <div className="flex flex-wrap items-start gap-x-3 gap-y-1">
        <span className="w-28 shrink-0"><StatusBadge s={c.status} /></span>
        <span className="min-w-0 flex-1">
          <span className="block font-medium">{c.label}</span>
          {c.detail && <span className="block text-sm text-neutral-500">{c.detail}</span>}
        </span>
        <span className="font-semibold tabular-nums">{c.value}</span>
        {has && (
          <button onClick={() => setOpen(!open)} aria-expanded={open} className="inline-flex items-center gap-1 rounded-lg px-2 py-1 text-xs font-semibold hover:bg-black/5 dark:hover:bg-white/10">
            {open ? 'Esconder' : `Ver ${c.items_total > c.items.length ? `${c.items.length} de ${c.items_total}` : c.items_total}`}
            <ChevronDown size={14} className={open ? 'rotate-180' : ''} aria-hidden="true" />
          </button>
        )}
      </div>
      {has && open && (
        <ul className="ml-0 mt-2 max-h-72 space-y-1 overflow-y-auto rounded-lg bg-black/[0.03] p-3 font-mono text-xs sm:ml-[7.75rem] dark:bg-white/5">
          {c.items.map((i) => <li key={i} className="break-words">{i}</li>)}
        </ul>
      )}
    </li>
  )
}

function DatabaseTab() {
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['health-db-audit'], queryFn: () => api<{ data: DbAudit | null }>('/admin/system-health/database') })
  const run = useMutation({
    mutationFn: () => api<{ data: DbAudit }>('/admin/system-health/database/run', { method: 'POST' }),
    onSuccess: (r) => { qc.setQueryData(['health-db-audit'], r); void qc.invalidateQueries({ queryKey: ['system-health'] }) },
  })
  if (q.isLoading) return <Loading />
  if (q.isError) return <ErrorState error={q.error} />
  const a = q.data?.data
  const order: St[] = ['critical', 'warning', 'unknown', 'ok', 'info']
  const checks = a ? [...a.checks].sort((x, y) => order.indexOf(x.status) - order.indexOf(y.status)) : []
  return (
    <div className="space-y-4">
      <section className="surface flex flex-wrap items-center gap-4 p-4">
        <Database size={28} aria-hidden="true" />
        <div className="min-w-0 flex-1">
          <h2 className="font-bold">Auditoria do banco</h2>
          <p className="text-sm text-neutral-500">
            Confere o banco de verdade contra o código: padrão PostgreSQL, migrações, models e colunas, tipos, índices, conexões, consultas presas e limpeza.
            Roda sozinha todo dia às 04:45; o resultado também vai para a aba Logs.
          </p>
          {a && <p className="mt-1 text-sm"><StatusBadge s={a.status} /> <span className="ml-2 text-neutral-500">{a.driver} {a.version} · última em {fmtTime(a.ran_at)} · {a.duration_ms} ms</span></p>}
        </div>
        <button onClick={() => run.mutate()} disabled={run.isPending} className="inline-flex items-center gap-2 rounded-xl bg-ink px-4 py-2 text-sm font-bold text-paper disabled:opacity-50 dark:bg-paper dark:text-ink">
          {run.isPending ? <RefreshCw size={16} className="animate-spin" aria-hidden="true" /> : <Play size={16} aria-hidden="true" />} Rodar agora
        </button>
      </section>
      {run.isError && <ErrorState error={run.error} />}
      {!a ? (
        <section className="surface p-6 text-center text-sm text-neutral-500">A auditoria ainda não rodou. Clique em “Rodar agora” ou aguarde a execução diária.</section>
      ) : (
        <>
          <div className="grid grid-cols-3 gap-3">
            {([['critical', a.summary.critical], ['warning', a.summary.warning], ['ok', a.summary.ok]] as [St, number][]).map(([st, n]) => (
              <div key={st} className="surface p-3"><StatusBadge s={st} /><p className="mt-1 text-2xl font-extrabold tabular-nums">{n}</p></div>
            ))}
          </div>
          <section className="surface p-4">
            <ul className="divide-y divide-black/5 dark:divide-white/10">{checks.map((c) => <DbCheckRow key={c.key} c={c} />)}</ul>
          </section>
        </>
      )}
    </div>
  )
}


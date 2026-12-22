import { useEffect, useState, type FormEvent } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Copy, Eraser, FolderPlus, ListOrdered, Pause, Pencil, Play, RotateCw, Shuffle, SkipForward, Trash2, Upload } from 'lucide-react'
import { api, apiUpload, ApiError } from '@/services/api'
import { Loading } from '@/components/States'
import { RadioStationPicker } from './RadioStationPicker'
import { withStation } from './radioStation'
import { useTab } from '@/modules/admin/useTab'

interface Engine { base_url: string | null; station: string | null; has_api_key: boolean; auto_recover: boolean; public_site_url: string | null; health_status: string; health_checked_at: string | null; offline_since: string | null; last_recovery_at: string | null; events: { event: string; detail: string | null; created_at: string }[] }
interface ScheduleItem { start_time: number; end_time: number; days: number[]; loop_once?: boolean }
interface Playlist { id: number; name: string; description?: string | null; type: string; order: string; is_enabled: boolean; is_jingle?: boolean; weight?: number; play_per_songs?: number; play_per_minutes?: number; include_in_requests?: boolean; schedule_items?: ScheduleItem[]; num_songs?: number }
interface Streamer { id: number; streamer_username: string; display_name: string | null; comments: string | null; is_active: boolean; enforce_schedule: boolean; schedule_items?: ScheduleItem[] }
interface Room { id: number; slug: string; name: string; description: string | null; emoji: string | null; is_active: boolean; is_locked: boolean; slow_mode_seconds: number; sort: number }

const btn = 'btn min-h-10 bg-mist px-3 text-sm dark:bg-neutral-700'
const DAYS = ['Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb', 'Dom'] // ISO 1..7 (padrão do AzuraCast)
const HEALTH: Record<string, [string, string]> = { online: ['No ar', 'bg-live'], offline: ['Fora do ar', 'bg-alert'], unreachable: ['AzuraCast sem resposta', 'bg-alert'], unknown: ['Ainda não verificado', 'bg-stale'] }
const EVENT: Record<string, string> = { online: 'Voltou ao ar', offline: 'Saiu do ar', unreachable: 'AzuraCast sem resposta', recovery_requested: 'Reinício automático solicitado', recovery_failed: 'Falha no reinício automático', manual_action: 'Ação manual' }
const hhmm = (n: number) => `${String(Math.floor(n / 100)).padStart(2, '0')}:${String(n % 100).padStart(2, '0')}`
const toHHMM = (t: string) => Number(t.replace(':', ''))
const err = (e: unknown) => (e ? <p role="alert" className="text-sm text-alert">{(e as ApiError).message}</p> : null)

/** Motor da rádio (AzuraCast): conexão e saúde, programação, locutores, músicas e salas de bate-papo. */
export function RadioEnginePage() {
  const [tab, setTab] = useTab<'motor' | 'playlists' | 'locutores' | 'musicas' | 'fila' | 'saidas' | 'salas'>('motor', ['motor', 'playlists', 'locutores', 'musicas', 'fila', 'saidas', 'salas'])
  return (
    <div className="space-y-4">
      <h1 className="text-2xl font-extrabold">Rádio da Quebrada — motor e site</h1>
      <RadioStationPicker />
      <nav className="flex gap-2 overflow-x-auto" aria-label="Seções da rádio">
        {(['motor', 'playlists', 'locutores', 'musicas', 'fila', 'saidas', 'salas'] as const).map((t) => (
          <button key={t} onClick={() => setTab(t)} className={`chip ${tab === t ? 'chip-active' : ''}`}>
            {{ motor: 'AzuraCast e saúde', playlists: 'Playlists e agenda', locutores: 'Locutores ao vivo', musicas: 'Músicas', fila: 'Fila', saidas: 'Saídas de áudio', salas: 'Salas de bate-papo' }[t]}
          </button>
        ))}
      </nav>
      {tab === 'motor' && <><EngineTab /><StationProfile /></>}
      {tab === 'playlists' && <PlaylistsTab />}
      {tab === 'locutores' && <StreamersTab />}
      {tab === 'musicas' && <FilesTab />}
      {tab === 'fila' && <QueueTab />}
      {tab === 'saidas' && <OutputsTab />}
      {tab === 'salas' && <RoomsTab />}
    </div>
  )
}

function EngineTab() {
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['radio', 'engine'], queryFn: () => api<{ data: Engine }>(withStation('/admin/radio/azuracast')), refetchInterval: 30_000, retry: false })
  const ov = useQuery({ queryKey: ['radio', 'overview'], queryFn: () => api<{ data: { now_playing: { now_playing?: { song?: { text?: string } }; listeners?: { current?: number }; live?: { is_live?: boolean; streamer_name?: string } }; queue: { song?: { text?: string } }[] } }>(withStation('/admin/radio/azuracast/overview')), enabled: !!q.data?.data.base_url, refetchInterval: 20_000, retry: false })
  const [f, setF] = useState({ base_url: '', station: '', api_key: '', auto_recover: true, public_site_url: '' })
  useEffect(() => { const d = q.data?.data; if (d) setF({ base_url: d.base_url ?? '', station: d.station ?? '', api_key: '', auto_recover: d.auto_recover, public_site_url: d.public_site_url ?? '' }) }, [q.data])
  const save = useMutation({
    mutationFn: () => api<{ data: { test: { public: boolean; admin: boolean | null; message: string | null } } }>(withStation('/admin/radio/azuracast'), { method: 'PUT', body: { ...f, api_key: f.api_key || null, public_site_url: f.public_site_url || null } }),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['radio'] }),
  })
  const control = useMutation({ mutationFn: (action: string) => api(withStation('/admin/radio/azuracast/control'), { method: 'POST', body: { action } }), onSuccess: () => qc.invalidateQueries({ queryKey: ['radio'] }) })
  if (q.isLoading) return <Loading />
  if (q.error) return <p className="surface p-4 text-sm">{(q.error as ApiError).message} Cadastre a estação em <b>Rádio web</b> primeiro.</p>
  const d = q.data!.data
  const [label, color] = HEALTH[d.health_status] ?? HEALTH.unknown
  const test = save.data?.data.test

  return (
    <div className="grid gap-4 lg:grid-cols-2">
      <section className="surface space-y-3 p-4">
        <div className="flex items-center justify-between">
          <h2 className="font-bold">Situação</h2>
          <span className={`rounded-full px-3 py-1 text-xs font-bold text-white ${color}`}>{label}</span>
        </div>
        {d.health_checked_at && <p className="text-xs text-neutral-500">Verificado {new Date(d.health_checked_at).toLocaleTimeString('pt-BR')}{d.offline_since && ` · fora do ar desde ${new Date(d.offline_since).toLocaleTimeString('pt-BR')}`}</p>}
        {ov.data && (
          <div className="rounded-xl bg-ink p-3 text-sm text-paper">
            <p className="text-xs text-neutral-400">{ov.data.data.now_playing.live?.is_live ? `AO VIVO · ${ov.data.data.now_playing.live.streamer_name}` : 'Tocando agora'}</p>
            <p className="font-bold">{ov.data.data.now_playing.now_playing?.song?.text ?? '—'}</p>
            <p className="text-xs text-neutral-400">{ov.data.data.now_playing.listeners?.current ?? 0} ouvintes · fila: {ov.data.data.queue.slice(0, 3).map((x) => x.song?.text).filter(Boolean).join(' · ') || 'vazia'}</p>
          </div>
        )}
        <div className="flex flex-wrap gap-2">
          <button className={btn} disabled={control.isPending} onClick={() => control.mutate('skip')}><SkipForward size={14} /> Pular música</button>
          <button className={btn} disabled={control.isPending} onClick={() => control.mutate('start')}><Play size={14} /> Iniciar</button>
          <button className={btn} disabled={control.isPending} onClick={() => control.mutate('stop')}><Pause size={14} /> Parar</button>
          <button className={btn} disabled={control.isPending} onClick={() => control.mutate('disconnect')}>Derrubar locutor</button>
          <button className="btn min-h-10 bg-alert px-3 text-sm text-white" disabled={control.isPending} onClick={() => control.mutate('restart')}><RotateCw size={14} /> Reiniciar estação</button>
        </div>
        {err(control.error)}
        <h3 className="pt-2 text-sm font-bold">Eventos recentes</h3>
        <ul className="max-h-60 space-y-1 overflow-y-auto text-xs">
          {d.events.length === 0 && <li className="text-neutral-500">Nenhum evento.</li>}
          {d.events.map((e, i) => <li key={i}><span className="tabular-nums text-neutral-500">{new Date(e.created_at).toLocaleString('pt-BR')}</span> · {EVENT[e.event] ?? e.event}{e.detail && ` — ${e.detail}`}</li>)}
        </ul>
      </section>

      <form onSubmit={(e: FormEvent) => { e.preventDefault(); save.mutate() }} className="surface space-y-3 p-4">
        <h2 className="font-bold">Conexão com o AzuraCast</h2>
        <label className="label">Endereço do painel AzuraCast<input className="field" type="url" required placeholder="https://azuracast.daquebrada.app.br" value={f.base_url} onChange={(e) => setF({ ...f, base_url: e.target.value })} /></label>
        <label className="label">Estação (ID ou nome curto)<input className="field" required placeholder="radiodaquebrada" value={f.station} onChange={(e) => setF({ ...f, station: e.target.value })} /></label>
        <label className="label">Chave de API<input className="field" type="password" autoComplete="off" placeholder={d.has_api_key ? 'Chave salva — deixe em branco para manter' : 'Gere em AzuraCast → Minha conta → Chaves de API'} value={f.api_key} onChange={(e) => setF({ ...f, api_key: e.target.value })} /></label>
        <label className="label">Site público da rádio<input className="field" type="url" placeholder="https://radio.daquebrada.app.br" value={f.public_site_url} onChange={(e) => setF({ ...f, public_site_url: e.target.value })} /></label>
        <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={f.auto_recover} onChange={(e) => setF({ ...f, auto_recover: e.target.checked })} /> Reiniciar a estação automaticamente se ficar fora do ar</label>
        <button className="btn-primary w-full" disabled={save.isPending}>Salvar e testar</button>
        {test && (
          <p className={`rounded-xl p-2 text-sm ${test.public && test.admin !== false ? 'bg-live/15' : 'bg-alert/15'}`}>
            Dados públicos: {test.public ? 'ok' : 'falhou'} · Acesso administrativo: {test.admin === null ? 'sem chave' : test.admin ? 'ok' : 'falhou'}{test.message && ` — ${test.message}`}
          </p>
        )}
        {err(save.error)}
        <p className="text-xs text-neutral-500">A chave fica criptografada no banco e nunca volta ao navegador. Os containers do AzuraCast são vigiados pelo servidor (ver infrastructure/azuracast).</p>
      </form>
    </div>
  )
}

interface ServiceStatus { frontend_running: boolean; backend_running: boolean; has_started: boolean; needs_restart: boolean }
interface Profile { name?: string; short_name?: string; description?: string | null; genre?: string | null; url?: string | null; timezone?: string; enable_requests?: boolean; request_delay?: number | null; request_threshold?: number | null; enable_public_page?: boolean; enable_on_demand?: boolean; enable_on_demand_download?: boolean; enable_streamers?: boolean; disconnect_deactivate_streamer?: number | null; enable_hls?: boolean; api_history_items?: number }
const TZ = 'America/Sao_Paulo'
const BR_TZ = [TZ, 'America/Manaus', 'America/Cuiaba', 'America/Porto_Velho', 'America/Rio_Branco', 'America/Belem', 'America/Fortaleza', 'America/Recife', 'America/Bahia', 'America/Noronha']

/** Serviços da estação (Icecast/Liquidsoap) e perfil no AzuraCast: fuso, pedidos, página pública, locutores, HLS. */
function StationProfile() {
  const qc = useQueryClient()
  const status = useQuery({ queryKey: ['radio', 'status'], queryFn: () => api<{ data: ServiceStatus }>(withStation('/admin/radio/azuracast/status')), refetchInterval: 20_000, retry: false })
  const prof = useQuery({ queryKey: ['radio', 'profile'], queryFn: () => api<{ data: Profile }>(withStation('/admin/radio/azuracast/profile')), retry: false })
  const [f, setF] = useState<Profile>({})
  useEffect(() => { if (prof.data) setF(prof.data.data) }, [prof.data])
  const save = useMutation({
    mutationFn: (body: Profile) => api<{ data: Profile }>(withStation('/admin/radio/azuracast/profile'), { method: 'PUT', body }),
    onSuccess: (r) => { qc.setQueryData(['radio', 'profile'], r); qc.invalidateQueries({ queryKey: ['radio', 'status'] }) },
  })
  const restart = useMutation({ mutationFn: () => api(withStation('/admin/radio/azuracast/control'), { method: 'POST', body: { action: 'restart' } }), onSuccess: () => qc.invalidateQueries({ queryKey: ['radio'] }) })
  const front = useMutation({ mutationFn: (action: string) => api(withStation('/admin/radio/azuracast/frontend'), { method: 'POST', body: { action } }), onSuccess: () => qc.invalidateQueries({ queryKey: ['radio', 'status'] }) })
  if (status.error && prof.error) return <p className="surface p-4 text-sm">Perfil e serviços: {(prof.error as ApiError).message}</p>
  const s = status.data?.data
  const box = (k: keyof Profile, label: string) => (
    <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={!!f[k]} onChange={(e) => setF({ ...f, [k]: e.target.checked })} /> {label}</label>
  )

  return (
    <div className="grid gap-4 lg:grid-cols-2">
      <section className="surface space-y-3 p-4">
        <h2 className="font-bold">Serviços da estação</h2>
        {s ? (
          <ul className="space-y-1 text-sm">
            <li>Servidor de transmissão (Icecast): <b className={s.frontend_running ? 'text-live' : 'text-alert'}>{s.frontend_running ? 'rodando' : 'parado'}</b></li>
            <li>Programação automática (Liquidsoap): <b className={s.backend_running ? 'text-live' : 'text-alert'}>{s.backend_running ? 'rodando' : 'parado'}</b></li>
            {!s.has_started && <li className="rounded-xl bg-alert/15 p-2">A estação ainda não foi iniciada. Envie músicas, crie uma playlist e toque em <b>Iniciar a estação</b>.</li>}
            {s.has_started && s.needs_restart && <li className="rounded-xl bg-stale/20 p-2">Há mudanças que só valem depois de reiniciar a estação.</li>}
          </ul>
        ) : status.error ? err(status.error) : <Loading />}
        <div className="flex flex-wrap gap-2">
          {s && (!s.has_started || s.needs_restart) && <button className="btn min-h-10 bg-brand px-3 text-sm text-white" disabled={restart.isPending} onClick={() => restart.mutate()}><Play size={14} /> {s.has_started ? 'Reiniciar para aplicar' : 'Iniciar a estação'}</button>}
          <button className={btn} disabled={front.isPending} onClick={() => front.mutate('restart')}><RotateCw size={14} /> Reiniciar transmissão</button>
          <button className={btn} disabled={front.isPending} onClick={() => front.mutate('start')}><Play size={14} /> Ligar transmissão</button>
          <button className={btn} disabled={front.isPending} onClick={() => { if (confirm('Parar a transmissão derruba todos os ouvintes. Continuar?')) front.mutate('stop') }}><Pause size={14} /> Parar transmissão</button>
        </div>
        {err(restart.error ?? front.error)}
      </section>

      <form onSubmit={(e: FormEvent) => { e.preventDefault(); save.mutate(f) }} className="surface space-y-3 p-4">
        <h2 className="font-bold">Perfil da estação no AzuraCast{f.short_name ? ` (${f.short_name})` : ''}</h2>
        {prof.error ? err(prof.error) : !prof.data ? <Loading /> : (
          <>
            {f.timezone && f.timezone !== TZ && (
              <p className="rounded-xl bg-alert/15 p-2 text-sm">Fuso da estação: <b>{f.timezone}</b>. A agenda do painel é em horário de Brasília. <button type="button" className="underline" onClick={() => save.mutate({ timezone: TZ })}>Corrigir para São Paulo</button></p>
            )}
            <label className="label">Nome<input className="field" maxLength={100} value={f.name ?? ''} onChange={(e) => setF({ ...f, name: e.target.value })} /></label>
            <label className="label">Descrição<input className="field" maxLength={500} value={f.description ?? ''} onChange={(e) => setF({ ...f, description: e.target.value })} /></label>
            <label className="label">Gênero<input className="field" maxLength={100} value={f.genre ?? ''} onChange={(e) => setF({ ...f, genre: e.target.value })} /></label>
            <label className="label">Fuso horário<select className="field" value={f.timezone ?? TZ} onChange={(e) => setF({ ...f, timezone: e.target.value })}>
              {[...BR_TZ, ...(f.timezone && !BR_TZ.includes(f.timezone) ? [f.timezone] : [])].map((z) => <option key={z} value={z}>{z}</option>)}
            </select></label>
            {box('enable_requests', 'Ouvintes podem pedir música (página "Peça sua música")')}
            {f.enable_requests && (
              <div className="grid grid-cols-2 gap-2">
                <label className="label">Espera entre pedidos (min)<input className="field" type="number" min={0} max={1440} value={f.request_delay ?? 0} onChange={(e) => setF({ ...f, request_delay: Number(e.target.value) })} /></label>
                <label className="label">Não repetir música pedida (min)<input className="field" type="number" min={0} max={1440} value={f.request_threshold ?? 0} onChange={(e) => setF({ ...f, request_threshold: Number(e.target.value) })} /></label>
              </div>
            )}
            {box('enable_streamers', 'Permitir locutores ao vivo')}
            {f.enable_streamers && <label className="label">Bloquear locutor por (min) depois de derrubado<input className="field" type="number" min={0} max={1440} value={f.disconnect_deactivate_streamer ?? 0} onChange={(e) => setF({ ...f, disconnect_deactivate_streamer: Number(e.target.value) })} /></label>}
            {box('enable_public_page', 'Página pública do AzuraCast')}
            {box('enable_on_demand', 'Ouvir sob demanda')}
            {f.enable_on_demand && box('enable_on_demand_download', 'Permitir baixar no sob demanda')}
            {box('enable_hls', 'Transmissão HLS (melhor no celular com sinal fraco)')}
            <label className="label">Músicas no histórico da API<input className="field" type="number" min={0} max={30} value={f.api_history_items ?? 5} onChange={(e) => setF({ ...f, api_history_items: Number(e.target.value) })} /></label>
            {err(save.error)}
            {save.isSuccess && <p role="status" className="text-sm text-live">Perfil salvo no AzuraCast. Algumas mudanças pedem reiniciar a estação.</p>}
            <button className="btn-primary w-full" disabled={save.isPending}>Salvar perfil</button>
          </>
        )}
      </form>
    </div>
  )
}

function ScheduleEditor({ items, onChange }: { items: ScheduleItem[]; onChange: (v: ScheduleItem[]) => void }) {
  const [start, setStart] = useState('18:00')
  const [end, setEnd] = useState('20:00')
  const [days, setDays] = useState<number[]>([1, 2, 3, 4, 5])
  return (
    <fieldset className="space-y-2 text-sm">
      <legend className="font-semibold">Agenda (horário de Brasília conforme a estação)</legend>
      <ul className="space-y-1">
        {items.map((it, i) => (
          <li key={i} className="flex items-center justify-between rounded-lg border border-black/10 px-2 py-1">
            <span>{(it.days?.length ? it.days : [1, 2, 3, 4, 5, 6, 7]).map((d) => DAYS[d - 1]).join(', ')} · {hhmm(it.start_time)}–{hhmm(it.end_time)}</span>
            <button type="button" aria-label="Remover horário" onClick={() => onChange(items.filter((_, k) => k !== i))}><Trash2 size={14} /></button>
          </li>
        ))}
      </ul>
      <div className="flex flex-wrap gap-1">
        {DAYS.map((d, i) => (
          <button type="button" key={d} onClick={() => setDays(days.includes(i + 1) ? days.filter((x) => x !== i + 1) : [...days, i + 1].sort())} className={`chip ${days.includes(i + 1) ? 'chip-active' : ''}`}>{d}</button>
        ))}
      </div>
      <div className="flex items-center gap-2">
        <input className="field min-h-10" type="time" value={start} onChange={(e) => setStart(e.target.value)} aria-label="Início" />
        <input className="field min-h-10" type="time" value={end} onChange={(e) => setEnd(e.target.value)} aria-label="Fim" />
        <button type="button" className={btn} onClick={() => onChange([...items, { start_time: toHHMM(start), end_time: toHHMM(end), days }])}>Adicionar</button>
      </div>
    </fieldset>
  )
}

const emptyPlaylist = { name: '', description: '', type: 'default', order: 'shuffle', is_enabled: true, is_jingle: false, weight: 3, play_per_songs: 0, play_per_minutes: 0, include_in_requests: true, schedule_items: [] as ScheduleItem[] }

function PlaylistsTab() {
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['radio', 'playlists'], queryFn: () => api<{ data: Playlist[] }>(withStation('/admin/radio/azuracast/playlists')), retry: false })
  const [editing, setEditing] = useState<number | null>(null)
  const [f, setF] = useState(emptyPlaylist)
  const refresh = () => qc.invalidateQueries({ queryKey: ['radio', 'playlists'] })
  const save = useMutation({
    mutationFn: () => editing ? api(withStation(`/admin/radio/azuracast/playlists/${editing}`), { method: 'PUT', body: f }) : api(withStation('/admin/radio/azuracast/playlists'), { method: 'POST', body: f }),
    onSuccess: () => { setEditing(null); setF(emptyPlaylist); refresh() },
  })
  const toggle = useMutation({ mutationFn: (id: number) => api(withStation(`/admin/radio/azuracast/playlists/${id}/toggle`), { method: 'PUT' }), onSuccess: refresh })
  const remove = useMutation({ mutationFn: (id: number) => api(withStation(`/admin/radio/azuracast/playlists/${id}`), { method: 'DELETE' }), onSuccess: refresh })
  if (q.isLoading) return <Loading />
  if (q.error) return <p className="surface p-4 text-sm">{(q.error as ApiError).message}</p>

  return (
    <div className="grid gap-4 lg:grid-cols-2">
      <ul className="space-y-2">
        {q.data?.data.map((p) => (
          <li key={p.id} className="surface p-3 text-sm">
            <div className="flex items-start justify-between gap-2">
              <span><b>{p.name}</b> {p.is_jingle && <span className="chip">vinheta</span>} <span className="text-xs text-neutral-500">{p.type} · {p.order}{p.num_songs != null && ` · ${p.num_songs} músicas`}</span></span>
              <span className={`text-xs font-bold ${p.is_enabled ? 'text-live' : 'text-stale'}`}>{p.is_enabled ? 'ativa' : 'desativada'}</span>
            </div>
            {!!p.schedule_items?.length && <p className="text-xs">{p.schedule_items.map((s) => `${(s.days?.length ? s.days : [1, 2, 3, 4, 5, 6, 7]).map((d) => DAYS[d - 1]).join('/')} ${hhmm(s.start_time)}–${hhmm(s.end_time)}`).join(' · ')}</p>}
            <div className="mt-2 flex gap-2">
              <button className={btn} onClick={() => { setEditing(p.id); setF({ ...emptyPlaylist, ...p, description: p.description ?? '', schedule_items: p.schedule_items ?? [] } as typeof emptyPlaylist) }}>Editar</button>
              <button className={btn} onClick={() => toggle.mutate(p.id)}>{p.is_enabled ? 'Desativar' : 'Ativar'}</button>
              <button className={btn} onClick={() => { if (confirmDelete(p.name)) remove.mutate(p.id) }}><Trash2 size={14} /></button>
            </div>
            <PlaylistTools p={p} onDone={refresh} />
          </li>
        ))}
      </ul>
      <form onSubmit={(e: FormEvent) => { e.preventDefault(); save.mutate() }} className="surface space-y-3 p-4">
        <h2 className="font-bold">{editing ? 'Editar playlist' : 'Nova playlist'}</h2>
        <input className="field" required maxLength={100} placeholder="Nome (ex.: Rap Nacional, Vinhetas)" value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} />
        <div className="grid grid-cols-2 gap-2">
          <label className="label">Tipo<select className="field" value={f.type} onChange={(e) => setF({ ...f, type: e.target.value })}>
            <option value="default">Rotação geral</option><option value="once_per_x_songs">1 a cada X músicas</option><option value="once_per_x_minutes">1 a cada X minutos</option><option value="once_per_hour">1 vez por hora</option>
          </select></label>
          <label className="label">Ordem<select className="field" value={f.order} onChange={(e) => setF({ ...f, order: e.target.value })}>
            <option value="shuffle">Embaralhada</option><option value="random">Aleatória</option><option value="sequential">Sequencial</option>
          </select></label>
          {f.type === 'default' && <label className="label">Peso (1–25)<input className="field" type="number" min={1} max={25} value={f.weight} onChange={(e) => setF({ ...f, weight: Number(e.target.value) })} /></label>}
          {f.type === 'once_per_x_songs' && <label className="label">A cada X músicas<input className="field" type="number" min={1} value={f.play_per_songs} onChange={(e) => setF({ ...f, play_per_songs: Number(e.target.value) })} /></label>}
          {f.type === 'once_per_x_minutes' && <label className="label">A cada X minutos<input className="field" type="number" min={1} value={f.play_per_minutes} onChange={(e) => setF({ ...f, play_per_minutes: Number(e.target.value) })} /></label>}
        </div>
        <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={f.is_jingle} onChange={(e) => setF({ ...f, is_jingle: e.target.checked })} /> Vinheta (não aparece como música tocando)</label>
        <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={f.include_in_requests} onChange={(e) => setF({ ...f, include_in_requests: e.target.checked })} /> Músicas podem ser pedidas no site</label>
        <ScheduleEditor items={f.schedule_items} onChange={(schedule_items) => setF({ ...f, schedule_items })} />
        <p className="text-xs text-neutral-500">Sem agenda, a playlist toca o dia todo na rotação. Com agenda, só nos horários marcados. As músicas são vinculadas às playlists no painel do AzuraCast ou na aba Músicas.</p>
        {err(save.error)}
        <div className="flex gap-2">
          <button className="btn-primary flex-1" disabled={save.isPending}>Salvar playlist</button>
          {editing && <button type="button" className={btn} onClick={() => { setEditing(null); setF(emptyPlaylist) }}>Cancelar</button>}
        </div>
      </form>
    </div>
  )
}

/** Clonar, embaralhar de novo, esvaziar e ver as próximas músicas da playlist. */
function PlaylistTools({ p, onDone }: { p: Playlist; onDone: () => void }) {
  const [showNext, setShowNext] = useState(false)
  const base = `/admin/radio/azuracast/playlists/${p.id}`
  const next = useQuery({ queryKey: ['radio', 'playlist-queue', p.id], queryFn: () => api<{ data: { song?: { text?: string }; text?: string }[] }>(withStation(`${base}/queue`)), enabled: showNext, retry: false })
  const act = useMutation({
    mutationFn: ({ path, method, body }: { path: string; method: 'POST' | 'PUT' | 'DELETE'; body?: object }) => api(withStation(`${base}${path}`), { method, body }),
    onSuccess: onDone,
  })
  return (
    <div className="mt-2 space-y-2">
      <div className="flex flex-wrap gap-2">
        <button className={btn} disabled={act.isPending} onClick={() => { const name = prompt('Nome da cópia:', `${p.name} (cópia)`); if (name) act.mutate({ path: '/clone', method: 'POST', body: { name, clone: ['schedule', 'media'] } }) }}><Copy size={14} /> Clonar</button>
        <button className={btn} disabled={act.isPending} onClick={() => act.mutate({ path: '/reshuffle', method: 'PUT' })}><Shuffle size={14} /> {p.order === 'sequential' ? 'Voltar ao começo' : 'Embaralhar de novo'}</button>
        <button className={btn} disabled={act.isPending} onClick={() => { if (confirm(`Tirar todas as músicas de "${p.name}"? Os arquivos continuam na biblioteca.`)) act.mutate({ path: '/empty', method: 'DELETE' }) }}><Eraser size={14} /> Esvaziar</button>
        <button className={btn} onClick={() => setShowNext(!showNext)}><ListOrdered size={14} /> Próximas</button>
      </div>
      {act.isSuccess && <p role="status" className="text-xs text-live">Feito.</p>}
      {err(act.error)}
      {showNext && (next.isLoading ? <Loading /> : next.error ? err(next.error) : (
        <ol className="list-decimal pl-5 text-xs">
          {(next.data?.data ?? []).slice(0, 15).map((x, i) => <li key={i}>{x.song?.text ?? x.text ?? '—'}</li>)}
          {next.data?.data.length === 0 && <li className="list-none text-neutral-500">Sem próximas (playlist vazia ou não é embaralhada/sequencial).</li>}
        </ol>
      ))}
    </div>
  )
}

function confirmDelete(name: string) {
  return window.confirm(`Excluir "${name}" no AzuraCast? Esta ação não pode ser desfeita.`)
}

const emptyStreamer = { streamer_username: '', streamer_password: '', display_name: '', comments: '', is_active: true, enforce_schedule: false, schedule_items: [] as ScheduleItem[] }

function StreamersTab() {
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['radio', 'streamers'], queryFn: () => api<{ data: Streamer[] }>(withStation('/admin/radio/azuracast/streamers')), retry: false })
  const [editing, setEditing] = useState<number | null>(null)
  const [f, setF] = useState(emptyStreamer)
  const refresh = () => qc.invalidateQueries({ queryKey: ['radio', 'streamers'] })
  const save = useMutation({
    mutationFn: () => {
      const body = { ...f, streamer_password: f.streamer_password || null, display_name: f.display_name || null, comments: f.comments || null }
      return editing ? api(withStation(`/admin/radio/azuracast/streamers/${editing}`), { method: 'PUT', body }) : api(withStation('/admin/radio/azuracast/streamers'), { method: 'POST', body })
    },
    onSuccess: () => { setEditing(null); setF(emptyStreamer); refresh() },
  })
  const remove = useMutation({ mutationFn: (id: number) => api(withStation(`/admin/radio/azuracast/streamers/${id}`), { method: 'DELETE' }), onSuccess: refresh })
  if (q.isLoading) return <Loading />
  if (q.error) return <p className="surface p-4 text-sm">{(q.error as ApiError).message}</p>

  return (
    <div className="grid gap-4 lg:grid-cols-2">
      <ul className="space-y-2">
        {q.data?.data.length === 0 && <li className="surface p-4 text-sm">Nenhum locutor cadastrado.</li>}
        {q.data?.data.map((s) => (
          <li key={s.id} className="surface flex items-start justify-between gap-2 p-3 text-sm">
            <span><b>{s.display_name || s.streamer_username}</b> <span className="font-mono text-xs">@{s.streamer_username}</span>{!s.is_active && <span className="text-xs text-alert"> · inativo</span>}
              {!!s.schedule_items?.length && <span className="block text-xs">{s.schedule_items.map((i) => `${(i.days ?? []).map((d) => DAYS[d - 1]).join('/')} ${hhmm(i.start_time)}–${hhmm(i.end_time)}`).join(' · ')}{s.enforce_schedule && ' (só nesse horário)'}</span>}</span>
            <span className="flex gap-1">
              <button className={btn} onClick={() => { setEditing(s.id); setF({ ...emptyStreamer, streamer_username: s.streamer_username, display_name: s.display_name ?? '', comments: s.comments ?? '', is_active: s.is_active, enforce_schedule: s.enforce_schedule, schedule_items: s.schedule_items ?? [] }) }}>Editar</button>
              <button className={btn} aria-label="Excluir locutor" onClick={() => { if (confirmDelete(s.streamer_username)) remove.mutate(s.id) }}><Trash2 size={14} /></button>
            </span>
          </li>
        ))}
      </ul>
      <form onSubmit={(e: FormEvent) => { e.preventDefault(); save.mutate() }} className="surface space-y-3 p-4">
        <h2 className="font-bold">{editing ? 'Editar locutor' : 'Novo locutor (DJ ao vivo)'}</h2>
        <input className="field" required placeholder="Usuário para o software de transmissão" value={f.streamer_username} onChange={(e) => setF({ ...f, streamer_username: e.target.value })} />
        <input className="field" type="password" autoComplete="new-password" required={!editing} minLength={10} placeholder={editing ? 'Nova senha (deixe em branco para manter)' : 'Senha (mínimo 10 caracteres)'} value={f.streamer_password} onChange={(e) => setF({ ...f, streamer_password: e.target.value })} />
        <input className="field" placeholder="Nome no ar (ex.: DJ Quebrada)" value={f.display_name} onChange={(e) => setF({ ...f, display_name: e.target.value })} />
        <input className="field" placeholder="Observações internas" value={f.comments} onChange={(e) => setF({ ...f, comments: e.target.value })} />
        <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={f.is_active} onChange={(e) => setF({ ...f, is_active: e.target.checked })} /> Ativo</label>
        <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={f.enforce_schedule} onChange={(e) => setF({ ...f, enforce_schedule: e.target.checked })} /> Só pode entrar no ar nos horários da agenda</label>
        <ScheduleEditor items={f.schedule_items} onChange={(schedule_items) => setF({ ...f, schedule_items })} />
        <p className="text-xs text-neutral-500">O locutor transmite com BUTT, Mixxx ou OBS usando o servidor e a porta de DJ mostrados no AzuraCast. A senha nunca é exibida de novo.</p>
        {err(save.error)}
        <button className="btn-primary w-full" disabled={save.isPending}>Salvar locutor</button>
      </form>
    </div>
  )
}

/** Linha de GET /station/{id}/files/list (Api_FileList do AzuraCast 0.24): pasta é type === 'directory'. */
interface MediaRow { path: string; path_short?: string; text?: string; type?: 'directory' | 'media' | 'cover_art' | 'unprocessable_file' | 'other'; media?: { id?: number; title?: string; artist?: string; length_text?: string; playlists?: { id: number; name: string }[] } }
interface MediaDetail { id: number; path: string; title: string | null; artist: string | null; album: string | null; genre: string | null; isrc: string | null; lyrics: string | null; length_text?: string; playlists?: { id: number; name: string }[] }

const BATCH: [string, string][] = [['playlist', 'Pôr nas playlists'], ['move', 'Mover para pasta'], ['queue', 'Pôr na fila'], ['immediate', 'Tocar agora'], ['reprocess', 'Reler dados do arquivo'], ['delete', 'Apagar']]

function FilesTab() {
  const qc = useQueryClient()
  const [search, setSearch] = useState('')
  const [directory, setDirectory] = useState('')
  const [file, setFile] = useState<File | null>(null)
  const [sel, setSel] = useState<string[]>([])
  const [editing, setEditing] = useState<number | null>(null)
  const refresh = () => { setSel([]); qc.invalidateQueries({ queryKey: ['radio', 'files'] }) }
  const q = useQuery({
    queryKey: ['radio', 'files', directory, search],
    queryFn: () => api<{ data: MediaRow[] | { rows?: MediaRow[] } }>(withStation(`/admin/radio/azuracast/files?${new URLSearchParams({ ...(directory ? { directory } : {}), ...(search ? { search } : {}) })}`)),
    retry: false,
  })
  const playlists = useQuery({ queryKey: ['radio', 'playlists'], queryFn: () => api<{ data: Playlist[] }>(withStation('/admin/radio/azuracast/playlists')), retry: false })
  const upload = useMutation({
    mutationFn: () => { const form = new FormData(); form.append('file', file!); if (directory) form.append('directory', directory); return apiUpload(withStation('/admin/radio/azuracast/files'), form) },
    onSuccess: () => { setFile(null); refresh() },
  })
  const mkdir = useMutation({ mutationFn: (name: string) => api(withStation('/admin/radio/azuracast/folders'), { method: 'POST', body: { name, current_directory: directory } }), onSuccess: refresh })
  const rename = useMutation({ mutationFn: (v: { file: string; new_path: string }) => api(withStation('/admin/radio/azuracast/files-rename'), { method: 'PUT', body: v }), onSuccess: refresh })
  const batch = useMutation({ mutationFn: (body: object) => api<{ data: { errors?: string[] } }>(withStation('/admin/radio/azuracast/files-batch'), { method: 'PUT', body }), onSuccess: refresh })
  const [doAct, setDoAct] = useState('playlist')
  const [target, setTarget] = useState('')
  const [pls, setPls] = useState<number[]>([])

  const raw = q.data?.data
  const rows: MediaRow[] = Array.isArray(raw) ? raw : raw?.rows ?? []
  const parent = directory.includes('/') ? directory.slice(0, directory.lastIndexOf('/')) : ''
  const runBatch = () => {
    const files = rows.filter((r) => sel.includes(r.path) && r.type !== 'directory').map((r) => r.path)
    const dirs = rows.filter((r) => sel.includes(r.path) && r.type === 'directory').map((r) => r.path)
    if (doAct === 'delete' && !confirm(`Apagar ${sel.length} item(ns) do AzuraCast? Pastas vão com tudo dentro. Não dá para desfazer.`)) return
    batch.mutate({ do: doAct, files, dirs, current_directory: directory, ...(doAct === 'move' ? { directory: target } : {}), ...(doAct === 'playlist' ? { playlists: pls } : {}) })
  }

  return (
    <div className="space-y-3">
      <form onSubmit={(e: FormEvent) => { e.preventDefault(); if (file) upload.mutate() }} className="surface flex flex-wrap items-end gap-2 p-3">
        <label className="label flex-1">Enviar música para {directory ? `“${directory}”` : 'a pasta principal'} (MP3, AAC, OGG, FLAC, WAV — até 50 MB)<input className="mt-1 block" type="file" accept="audio/*" onChange={(e) => setFile(e.target.files?.[0] ?? null)} /></label>
        <button className="btn-primary min-h-10" disabled={!file || upload.isPending}><Upload size={16} /> {upload.isPending ? 'Enviando…' : 'Enviar'}</button>
        <p className="w-full text-xs text-neutral-500">Envie só músicas com direito de execução (licença ECAD ou autorização do artista). Para lotes grandes, use o SFTP do AzuraCast.</p>
        {err(upload.error)}
      </form>
      <div className="flex flex-wrap items-center gap-2">
        <span className="text-sm">📁 /{directory}</span>
        {directory && <button className={btn} onClick={() => { setDirectory(parent); setSel([]) }}>⬑ Voltar</button>}
        <button className={btn} onClick={() => { const n = prompt('Nome da nova pasta:'); if (n) mkdir.mutate(n) }}><FolderPlus size={14} /> Nova pasta</button>
        <input className="field min-h-10 flex-1" placeholder="Buscar título ou artista" value={search} onChange={(e) => setSearch(e.target.value)} />
      </div>
      {err(mkdir.error ?? rename.error)}

      {sel.length > 0 && (
        <div className="surface space-y-2 p-3 text-sm">
          <p><b>{sel.length}</b> selecionado(s)</p>
          <div className="flex flex-wrap gap-2">
            <select className="field min-h-10 w-auto" value={doAct} onChange={(e) => setDoAct(e.target.value)}>{BATCH.map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select>
            {doAct === 'move' && <input className="field min-h-10 flex-1" placeholder="Pasta de destino (vazio = principal)" value={target} onChange={(e) => setTarget(e.target.value)} />}
            <button className={doAct === 'delete' ? 'btn min-h-10 bg-alert px-3 text-white' : 'btn-primary min-h-10'} disabled={batch.isPending || (doAct === 'playlist' && pls.length === 0)} onClick={runBatch}>Aplicar</button>
            <button className={btn} onClick={() => setSel([])}>Limpar seleção</button>
          </div>
          {doAct === 'playlist' && (
            <div className="flex flex-wrap gap-1">
              {playlists.data?.data.map((p) => <button key={p.id} type="button" onClick={() => setPls(pls.includes(p.id) ? pls.filter((x) => x !== p.id) : [...pls, p.id])} className={`chip ${pls.includes(p.id) ? 'chip-active' : ''}`}>{p.name}</button>)}
              <p className="w-full text-xs text-neutral-500">As músicas ficam só nas playlists marcadas (as desmarcadas saem).</p>
            </div>
          )}
          {err(batch.error)}
          {batch.data?.data.errors?.length ? <p className="text-xs text-alert">{batch.data.data.errors.join(' · ')}</p> : batch.isSuccess && <p className="text-xs text-live">Feito.</p>}
        </div>
      )}

      {q.isLoading ? <Loading /> : q.error ? <p className="text-sm">{(q.error as ApiError).message}</p> : (
        <ul className="divide-y divide-black/5 text-sm dark:divide-white/10">
          {rows.length === 0 && <li className="py-2 text-neutral-500">Nada nesta pasta.</li>}
          {rows.map((r) => (
            <li key={r.path} className="py-2">
              <div className="flex items-center gap-2">
                <input type="checkbox" aria-label="Selecionar" checked={sel.includes(r.path)} onChange={(e) => setSel(e.target.checked ? [...sel, r.path] : sel.filter((x) => x !== r.path))} />
                {r.type === 'directory' ? <button className="flex-1 text-left font-semibold underline" onClick={() => { setDirectory(r.path); setSel([]) }}>📁 {r.path_short ?? r.path}</button> : (
                  <span className="min-w-0 flex-1"><b>{r.media?.title ?? r.text ?? r.path_short ?? r.path}</b> <span className="text-xs text-neutral-500">{r.media?.artist} {r.media?.length_text && `· ${r.media.length_text}`}</span>
                    {!!r.media?.playlists?.length && <span className="block text-xs">{r.media.playlists.map((p) => p.name).join(', ')}</span>}</span>
                )}
                <button className="btn-ghost min-h-9 px-2" aria-label="Renomear" onClick={() => { const n = prompt('Novo caminho (pasta/nome):', r.path); if (n && n !== r.path) rename.mutate({ file: r.path, new_path: n }) }}><Pencil size={14} /></button>
                {r.media?.id && <button className={btn} onClick={() => setEditing(editing === r.media!.id! ? null : r.media!.id!)}>Dados</button>}
              </div>
              {editing && r.media?.id === editing && <MediaEditor id={editing} playlists={playlists.data?.data ?? []} onDone={() => { setEditing(null); refresh() }} />}
            </li>
          ))}
        </ul>
      )}
    </div>
  )
}

/** Título, artista, álbum, gênero, ISRC, letra e playlists de uma música. */
function MediaEditor({ id, playlists, onDone }: { id: number; playlists: Playlist[]; onDone: () => void }) {
  const q = useQuery({ queryKey: ['radio', 'file', id], queryFn: () => api<{ data: MediaDetail }>(withStation(`/admin/radio/azuracast/files/${id}`)), retry: false })
  const [f, setF] = useState<MediaDetail | null>(null)
  useEffect(() => { if (q.data) setF(q.data.data) }, [q.data])
  const save = useMutation({
    mutationFn: () => api(withStation(`/admin/radio/azuracast/files/${id}`), { method: 'PUT', body: { title: f!.title, artist: f!.artist, album: f!.album, genre: f!.genre, isrc: f!.isrc, lyrics: f!.lyrics, playlists: (f!.playlists ?? []).map((p) => p.id) } }),
    onSuccess: onDone,
  })
  const remove = useMutation({ mutationFn: () => api(withStation(`/admin/radio/azuracast/files/${id}`), { method: 'DELETE' }), onSuccess: onDone })
  if (q.error) return err(q.error)
  if (!f) return <Loading />
  const ids = (f.playlists ?? []).map((p) => p.id)
  const txt = (k: 'title' | 'artist' | 'album' | 'genre' | 'isrc', label: string) => <label className="label">{label}<input className="field" value={f[k] ?? ''} onChange={(e) => setF({ ...f, [k]: e.target.value })} /></label>
  return (
    <form onSubmit={(e: FormEvent) => { e.preventDefault(); save.mutate() }} className="mt-2 space-y-2 rounded-xl border border-black/10 p-3 dark:border-white/15">
      <div className="grid gap-2 sm:grid-cols-2">{txt('title', 'Título')}{txt('artist', 'Artista')}{txt('album', 'Álbum')}{txt('genre', 'Gênero')}{txt('isrc', 'ISRC')}</div>
      <label className="label">Letra<textarea className="field min-h-24 py-2" value={f.lyrics ?? ''} onChange={(e) => setF({ ...f, lyrics: e.target.value })} /></label>
      <div className="flex flex-wrap gap-1">
        {playlists.map((p) => <button key={p.id} type="button" onClick={() => setF({ ...f, playlists: ids.includes(p.id) ? (f.playlists ?? []).filter((x) => x.id !== p.id) : [...(f.playlists ?? []), { id: p.id, name: p.name }] })} className={`chip ${ids.includes(p.id) ? 'chip-active' : ''}`}>{p.name}</button>)}
      </div>
      {err(save.error ?? remove.error)}
      <div className="flex gap-2">
        <button className="btn-primary flex-1" disabled={save.isPending}>Salvar dados</button>
        <button type="button" className="btn min-h-10 bg-alert px-3 text-white" disabled={remove.isPending} onClick={() => { if (confirmDelete(f.title || f.path)) remove.mutate() }}><Trash2 size={14} /></button>
      </div>
    </form>
  )
}

/** Fila de reprodução: próximas músicas que o AutoDJ já escolheu. */
function QueueTab() {
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['radio', 'queue'], queryFn: () => api<{ data: { id: number; song?: { text?: string }; playlist?: string | null; is_request?: boolean; played_at?: number; cued_at?: number }[] }>(withStation('/admin/radio/azuracast/queue')), refetchInterval: 20_000, retry: false })
  const remove = useMutation({ mutationFn: (id: number) => api(withStation(`/admin/radio/azuracast/queue/${id}`), { method: 'DELETE' }), onSuccess: () => qc.invalidateQueries({ queryKey: ['radio', 'queue'] }) })
  if (q.isLoading) return <Loading />
  if (q.error) return <p className="surface p-4 text-sm">{(q.error as ApiError).message}</p>
  return (
    <section className="surface space-y-2 p-4">
      <h2 className="font-bold">Próximas a tocar</h2>
      <p className="text-xs text-neutral-500">Para pôr uma música na fila ou tocar agora, selecione na aba Músicas.</p>
      <ol className="divide-y divide-black/5 text-sm dark:divide-white/10">
        {q.data?.data.length === 0 && <li className="py-2 text-neutral-500">Fila vazia.</li>}
        {q.data?.data.map((x, i) => (
          <li key={x.id} className="flex items-center justify-between gap-2 py-2">
            <span>{i + 1}. <b>{x.song?.text ?? '—'}</b> <span className="text-xs text-neutral-500">{x.is_request ? 'pedido' : x.playlist ?? ''}{x.played_at ? ` · ${new Date(x.played_at * 1000).toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' })}` : ''}</span></span>
            <button className="btn-ghost min-h-9 px-2 text-alert" aria-label="Tirar da fila" disabled={remove.isPending} onClick={() => remove.mutate(x.id)}><Trash2 size={14} /></button>
          </li>
        ))}
      </ol>
      {err(remove.error)}
    </section>
  )
}

type OutKind = 'mounts' | 'remotes' | 'hls'
interface OutRow { id: number; name?: string; display_name?: string | null; type?: string; url?: string; mount?: string | null; format?: string; bitrate?: number; autodj_format?: string | null; autodj_bitrate?: number | null; is_default?: boolean; is_public?: boolean; enable_autodj?: boolean; has_password?: boolean; listeners_total?: number; source_port?: number | null; source_mount?: string | null; source_username?: string | null; fallback_mount?: string | null; is_visible_on_public_pages?: boolean }
const OUT_INFO: Record<OutKind, [string, string]> = {
  mounts: ['Pontos de transmissão', 'Endereços de áudio do Icecast desta rádio (ex.: /radio.mp3 em 128 kbps e /movel.aac em 48 kbps para celular).'],
  remotes: ['Retransmissões', 'Envia a programação para outro servidor (Icecast/Shoutcast) ou puxa de lá. Senhas ficam só no AzuraCast e nunca voltam para esta tela.'],
  hls: ['Qualidades HLS', 'Qualidades do áudio em HLS (precisa ligar HLS no perfil da estação). Bom para celular com sinal fraco.'],
}
const EMPTY_OUT: Record<OutKind, Record<string, string | number | boolean>> = {
  mounts: { name: '/movel.aac', display_name: '', is_default: false, is_public: true, enable_autodj: true, autodj_format: 'aac', autodj_bitrate: 64, fallback_mount: '', is_visible_on_public_pages: true },
  remotes: { display_name: '', type: 'icecast', url: '', mount: '', enable_autodj: true, autodj_format: 'mp3', autodj_bitrate: 128, source_port: '', source_mount: '', source_username: '', source_password: '', admin_password: '', is_visible_on_public_pages: false },
  hls: { name: 'baixa', format: 'aac_he_v2', bitrate: 48 },
}

/** Pontos de transmissão (mounts), retransmissões (remotes) e qualidades HLS. */
function OutputsTab() {
  const [kind, setKind] = useState<OutKind>('mounts')
  return (
    <div className="space-y-3">
      <nav className="flex gap-2" aria-label="Saídas de áudio">
        {(Object.keys(OUT_INFO) as OutKind[]).map((k) => <button key={k} onClick={() => setKind(k)} className={`chip ${kind === k ? 'chip-active' : ''}`}>{OUT_INFO[k][0]}</button>)}
      </nav>
      <OutputList key={kind} kind={kind} />
    </div>
  )
}

function OutputList({ kind }: { kind: OutKind }) {
  const qc = useQueryClient()
  const path = `/admin/radio/azuracast/outputs/${kind}`
  const q = useQuery({ queryKey: ['radio', 'outputs', kind], queryFn: () => api<{ data: OutRow[] }>(withStation(path)), retry: false })
  const [editing, setEditing] = useState<number | null>(null)
  const [f, setF] = useState(EMPTY_OUT[kind])
  const refresh = () => qc.invalidateQueries({ queryKey: ['radio', 'outputs', kind] })
  const save = useMutation({
    mutationFn: () => {
      const body = Object.fromEntries(Object.entries(f).map(([k, v]) => [k, v === '' ? null : v]))
      return editing ? api(withStation(`${path}/${editing}`), { method: 'PUT', body }) : api(withStation(path), { method: 'POST', body })
    },
    onSuccess: () => { setEditing(null); setF(EMPTY_OUT[kind]); refresh() },
  })
  const remove = useMutation({ mutationFn: (id: number) => api(withStation(`${path}/${id}`), { method: 'DELETE' }), onSuccess: refresh })
  if (q.isLoading) return <Loading />
  if (q.error) return <p className="surface p-4 text-sm">{(q.error as ApiError).message}</p>

  const input = (k: string, label: string, type = 'text') => (
    <label className="label">{label}<input className="field" type={type} value={String(f[k] ?? '')} onChange={(e) => setF({ ...f, [k]: type === 'number' ? (e.target.value === '' ? '' : Number(e.target.value)) : e.target.value })} /></label>
  )
  const check = (k: string, label: string) => <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={!!f[k]} onChange={(e) => setF({ ...f, [k]: e.target.checked })} /> {label}</label>
  const select = (k: string, label: string, opts: (string | number)[]) => (
    <label className="label">{label}<select className="field" value={String(f[k] ?? '')} onChange={(e) => setF({ ...f, [k]: typeof opts[0] === 'number' ? Number(e.target.value) : e.target.value })}>{opts.map((o) => <option key={o} value={o}>{o}</option>)}</select></label>
  )

  return (
    <div className="grid gap-4 lg:grid-cols-2">
      <ul className="space-y-2">
        <li className="text-xs text-neutral-500">{OUT_INFO[kind][1]}</li>
        {q.data?.data.length === 0 && <li className="surface p-4 text-sm">Nenhum cadastrado.</li>}
        {q.data?.data.map((r) => (
          <li key={r.id} className="surface flex items-start justify-between gap-2 p-3 text-sm">
            <span>
              <b>{r.display_name || r.name || r.url}</b>
              <span className="block text-xs text-neutral-500">
                {kind === 'hls' ? `${r.format} · ${r.bitrate} kbps` : `${r.type ?? ''} ${r.url ?? r.name ?? ''} ${r.enable_autodj ? `· ${r.autodj_format} ${r.autodj_bitrate} kbps` : ''}`}
                {r.is_default && ' · padrão'}{r.listeners_total != null && ` · ${r.listeners_total} ouvintes`}{r.has_password && ' · senha salva'}
              </span>
            </span>
            <span className="flex gap-1">
              <button className={btn} onClick={() => { setEditing(r.id); setF({ ...EMPTY_OUT[kind], ...Object.fromEntries(Object.entries(r).filter(([k, v]) => k in EMPTY_OUT[kind] && v !== null)), ...(kind === 'remotes' ? { source_password: '', admin_password: '' } : {}) }) }}>Editar</button>
              <button className={btn} aria-label="Excluir" onClick={() => { if (confirmDelete(r.display_name || r.name || String(r.id))) remove.mutate(r.id) }}><Trash2 size={14} /></button>
            </span>
          </li>
        ))}
      </ul>
      <form onSubmit={(e: FormEvent) => { e.preventDefault(); save.mutate() }} className="surface space-y-3 p-4">
        <h2 className="font-bold">{editing ? 'Editar' : 'Novo'}: {OUT_INFO[kind][0].toLowerCase()}</h2>
        {kind === 'mounts' && <>
          {input('name', 'Endereço (começa com /)')}{input('display_name', 'Nome de exibição')}
          {check('enable_autodj', 'Tocar a programação automática aqui')}
          <div className="grid grid-cols-2 gap-2">{select('autodj_format', 'Formato', ['mp3', 'aac', 'ogg', 'opus', 'flac'])}{select('autodj_bitrate', 'Qualidade (kbps)', [32, 48, 64, 96, 128, 160, 192, 256, 320])}</div>
          {input('fallback_mount', 'Ponto reserva (opcional, ex.: /radio.mp3)')}
          {check('is_default', 'Ponto padrão (usado no player)')}{check('is_public', 'Listar em diretórios públicos de rádio')}{check('is_visible_on_public_pages', 'Mostrar na página pública do AzuraCast')}
        </>}
        {kind === 'remotes' && <>
          {input('display_name', 'Nome')}{select('type', 'Tipo de servidor', ['icecast', 'shoutcast2', 'shoutcast1', 'azurarelay'])}
          {input('url', 'Endereço do servidor (https://…)', 'url')}{input('mount', 'Ponto de escuta no servidor remoto (ex.: /radio.mp3)')}
          {check('enable_autodj', 'Enviar a programação para lá')}
          {f.enable_autodj && <>
            <div className="grid grid-cols-2 gap-2">{select('autodj_format', 'Formato', ['mp3', 'aac', 'ogg', 'opus', 'flac'])}{select('autodj_bitrate', 'Qualidade (kbps)', [32, 48, 64, 96, 128, 160, 192, 256, 320])}</div>
            <div className="grid grid-cols-2 gap-2">{input('source_port', 'Porta de envio', 'number')}{input('source_mount', 'Ponto de envio')}</div>
            {input('source_username', 'Usuário de envio')}
            <label className="label">Senha de envio<input className="field" type="password" autoComplete="new-password" placeholder={editing ? 'Deixe em branco para manter' : ''} value={String(f.source_password ?? '')} onChange={(e) => setF({ ...f, source_password: e.target.value })} /></label>
          </>}
          <label className="label">Senha de administrador do servidor remoto (opcional, para contar ouvintes)<input className="field" type="password" autoComplete="new-password" placeholder={editing ? 'Deixe em branco para manter' : ''} value={String(f.admin_password ?? '')} onChange={(e) => setF({ ...f, admin_password: e.target.value })} /></label>
          {check('is_visible_on_public_pages', 'Mostrar na página pública do AzuraCast')}
        </>}
        {kind === 'hls' && <>
          {input('name', 'Nome (letras, números, - e _)')}
          <div className="grid grid-cols-2 gap-2">{select('format', 'Formato', ['aac', 'aac_he', 'aac_he_v2'])}{select('bitrate', 'Qualidade (kbps)', [32, 48, 64, 96, 128, 192, 256])}</div>
        </>}
        <p className="text-xs text-neutral-500">Mudanças aqui valem depois de reiniciar a estação (aba AzuraCast e saúde).</p>
        {err(save.error ?? remove.error)}
        <div className="flex gap-2">
          <button className="btn-primary flex-1" disabled={save.isPending}>Salvar</button>
          {editing && <button type="button" className={btn} onClick={() => { setEditing(null); setF(EMPTY_OUT[kind]) }}>Cancelar</button>}
        </div>
      </form>
    </div>
  )
}

const emptyRoom = { slug: '', name: '', description: '', emoji: '', is_active: true, is_locked: false, slow_mode_seconds: 5, sort: 0 }

function RoomsTab() {
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['radio', 'rooms'], queryFn: () => api<{ data: Room[] }>('/admin/radio/chat-rooms') })
  const [editing, setEditing] = useState<string | null>(null)
  const [f, setF] = useState(emptyRoom)
  const save = useMutation({
    mutationFn: () => {
      const body = { ...f, description: f.description || null, emoji: f.emoji || null }
      return editing ? api(`/admin/radio/chat-rooms/${editing}`, { method: 'PUT', body }) : api('/admin/radio/chat-rooms', { method: 'POST', body })
    },
    onSuccess: () => { setEditing(null); setF(emptyRoom); qc.invalidateQueries({ queryKey: ['radio', 'rooms'] }) },
  })
  if (q.isLoading) return <Loading />
  return (
    <div className="grid gap-4 lg:grid-cols-2">
      <ul className="space-y-2">
        {q.data?.data.map((r) => (
          <li key={r.id} className="surface flex items-start justify-between gap-2 p-3 text-sm">
            <span>{r.emoji} <b>{r.name}</b> <span className="font-mono text-xs">/{r.slug}</span>
              <span className="block text-xs text-neutral-500">{r.is_active ? 'ativa' : 'desativada'}{r.is_locked && ' · fechada'} · modo lento {r.slow_mode_seconds}s</span></span>
            <button className={btn} onClick={() => { setEditing(r.slug); setF({ ...r, description: r.description ?? '', emoji: r.emoji ?? '' }) }}>Editar</button>
          </li>
        ))}
      </ul>
      <form onSubmit={(e: FormEvent) => { e.preventDefault(); save.mutate() }} className="surface space-y-3 p-4">
        <h2 className="font-bold">{editing ? 'Editar sala' : 'Nova sala'}</h2>
        <div className="grid grid-cols-[5rem_1fr] gap-2">
          <input className="field" maxLength={16} placeholder="🎧" value={f.emoji} onChange={(e) => setF({ ...f, emoji: e.target.value })} aria-label="Emoji" />
          <input className="field" required maxLength={80} placeholder="Nome da sala" value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} />
        </div>
        <input className="field" required pattern="[A-Za-z0-9_\-]+" placeholder="endereco-da-sala" value={f.slug} onChange={(e) => setF({ ...f, slug: e.target.value })} />
        <input className="field" maxLength={255} placeholder="Descrição" value={f.description} onChange={(e) => setF({ ...f, description: e.target.value })} />
        <div className="grid grid-cols-2 gap-2">
          <label className="label">Modo lento (s)<input className="field" type="number" min={0} max={300} value={f.slow_mode_seconds} onChange={(e) => setF({ ...f, slow_mode_seconds: Number(e.target.value) })} /></label>
          <label className="label">Ordem<input className="field" type="number" min={0} value={f.sort} onChange={(e) => setF({ ...f, sort: Number(e.target.value) })} /></label>
        </div>
        <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={f.is_active} onChange={(e) => setF({ ...f, is_active: e.target.checked })} /> Ativa</label>
        <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={f.is_locked} onChange={(e) => setF({ ...f, is_locked: e.target.checked })} /> Fechada (só moderadores escrevem)</label>
        {err(save.error)}
        <button className="btn-primary w-full" disabled={save.isPending}>Salvar sala</button>
        <p className="text-xs text-neutral-500">Moderação das mensagens: no próprio site da rádio, em /moderacao (perfis Moderador e Administrador da rádio).</p>
      </form>
    </div>
  )
}

import { useEffect, useState, type FormEvent } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Pause, Play, RotateCw, SkipForward, Trash2, Upload } from 'lucide-react'
import { api, apiUpload, ApiError } from '@/services/api'
import { Loading } from '@/components/States'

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
  const [tab, setTab] = useState<'motor' | 'playlists' | 'locutores' | 'musicas' | 'salas'>('motor')
  return (
    <div className="space-y-4">
      <h1 className="text-2xl font-extrabold">Rádio da Quebrada — motor e site</h1>
      <nav className="flex gap-2 overflow-x-auto" aria-label="Seções da rádio">
        {(['motor', 'playlists', 'locutores', 'musicas', 'salas'] as const).map((t) => (
          <button key={t} onClick={() => setTab(t)} className={`chip ${tab === t ? 'chip-active' : ''}`}>
            {{ motor: 'AzuraCast e saúde', playlists: 'Playlists e agenda', locutores: 'Locutores ao vivo', musicas: 'Músicas', salas: 'Salas de bate-papo' }[t]}
          </button>
        ))}
      </nav>
      {tab === 'motor' && <EngineTab />}
      {tab === 'playlists' && <PlaylistsTab />}
      {tab === 'locutores' && <StreamersTab />}
      {tab === 'musicas' && <FilesTab />}
      {tab === 'salas' && <RoomsTab />}
    </div>
  )
}

function EngineTab() {
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['radio', 'engine'], queryFn: () => api<{ data: Engine }>('/admin/radio/azuracast'), refetchInterval: 30_000, retry: false })
  const ov = useQuery({ queryKey: ['radio', 'overview'], queryFn: () => api<{ data: { now_playing: { now_playing?: { song?: { text?: string } }; listeners?: { current?: number }; live?: { is_live?: boolean; streamer_name?: string } }; queue: { song?: { text?: string } }[] } }>('/admin/radio/azuracast/overview'), enabled: !!q.data?.data.base_url, refetchInterval: 20_000, retry: false })
  const [f, setF] = useState({ base_url: '', station: '', api_key: '', auto_recover: true, public_site_url: '' })
  useEffect(() => { const d = q.data?.data; if (d) setF({ base_url: d.base_url ?? '', station: d.station ?? '', api_key: '', auto_recover: d.auto_recover, public_site_url: d.public_site_url ?? '' }) }, [q.data])
  const save = useMutation({
    mutationFn: () => api<{ data: { test: { public: boolean; admin: boolean | null; message: string | null } } }>('/admin/radio/azuracast', { method: 'PUT', body: { ...f, api_key: f.api_key || null, public_site_url: f.public_site_url || null } }),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['radio'] }),
  })
  const control = useMutation({ mutationFn: (action: string) => api('/admin/radio/azuracast/control', { method: 'POST', body: { action } }), onSuccess: () => qc.invalidateQueries({ queryKey: ['radio'] }) })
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
  const q = useQuery({ queryKey: ['radio', 'playlists'], queryFn: () => api<{ data: Playlist[] }>('/admin/radio/azuracast/playlists'), retry: false })
  const [editing, setEditing] = useState<number | null>(null)
  const [f, setF] = useState(emptyPlaylist)
  const refresh = () => qc.invalidateQueries({ queryKey: ['radio', 'playlists'] })
  const save = useMutation({
    mutationFn: () => editing ? api(`/admin/radio/azuracast/playlists/${editing}`, { method: 'PUT', body: f }) : api('/admin/radio/azuracast/playlists', { method: 'POST', body: f }),
    onSuccess: () => { setEditing(null); setF(emptyPlaylist); refresh() },
  })
  const toggle = useMutation({ mutationFn: (id: number) => api(`/admin/radio/azuracast/playlists/${id}/toggle`, { method: 'PUT' }), onSuccess: refresh })
  const remove = useMutation({ mutationFn: (id: number) => api(`/admin/radio/azuracast/playlists/${id}`, { method: 'DELETE' }), onSuccess: refresh })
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

function confirmDelete(name: string) {
  return window.confirm(`Excluir "${name}" no AzuraCast? Esta ação não pode ser desfeita.`)
}

const emptyStreamer = { streamer_username: '', streamer_password: '', display_name: '', comments: '', is_active: true, enforce_schedule: false, schedule_items: [] as ScheduleItem[] }

function StreamersTab() {
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['radio', 'streamers'], queryFn: () => api<{ data: Streamer[] }>('/admin/radio/azuracast/streamers'), retry: false })
  const [editing, setEditing] = useState<number | null>(null)
  const [f, setF] = useState(emptyStreamer)
  const refresh = () => qc.invalidateQueries({ queryKey: ['radio', 'streamers'] })
  const save = useMutation({
    mutationFn: () => {
      const body = { ...f, streamer_password: f.streamer_password || null, display_name: f.display_name || null, comments: f.comments || null }
      return editing ? api(`/admin/radio/azuracast/streamers/${editing}`, { method: 'PUT', body }) : api('/admin/radio/azuracast/streamers', { method: 'POST', body })
    },
    onSuccess: () => { setEditing(null); setF(emptyStreamer); refresh() },
  })
  const remove = useMutation({ mutationFn: (id: number) => api(`/admin/radio/azuracast/streamers/${id}`, { method: 'DELETE' }), onSuccess: refresh })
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
interface MediaRow { path: string; path_short?: string; text?: string; type?: 'directory' | 'media' | 'cover_art' | 'unprocessable_file' | 'other'; media?: { title?: string; artist?: string; length_text?: string; playlists?: { name: string }[] } }

function FilesTab() {
  const qc = useQueryClient()
  const [search, setSearch] = useState('')
  const [directory, setDirectory] = useState('')
  const [file, setFile] = useState<File | null>(null)
  const q = useQuery({
    queryKey: ['radio', 'files', directory, search],
    queryFn: () => api<{ data: MediaRow[] | { rows?: MediaRow[] } }>(`/admin/radio/azuracast/files?${new URLSearchParams({ ...(directory ? { directory } : {}), ...(search ? { search } : {}) })}`),
    retry: false,
  })
  const upload = useMutation({
    mutationFn: () => { const form = new FormData(); form.append('file', file!); if (directory) form.append('directory', directory); return apiUpload('/admin/radio/azuracast/files', form) },
    onSuccess: () => { setFile(null); qc.invalidateQueries({ queryKey: ['radio', 'files'] }) },
  })
  const raw = q.data?.data
  const rows: MediaRow[] = Array.isArray(raw) ? raw : raw?.rows ?? []

  return (
    <div className="space-y-3">
      <form onSubmit={(e: FormEvent) => { e.preventDefault(); if (file) upload.mutate() }} className="surface flex flex-wrap items-end gap-2 p-3">
        <label className="label flex-1">Enviar música (MP3, AAC, OGG, FLAC, WAV — até 50 MB)<input className="mt-1 block" type="file" accept="audio/*" onChange={(e) => setFile(e.target.files?.[0] ?? null)} /></label>
        <button className="btn-primary min-h-10" disabled={!file || upload.isPending}><Upload size={16} /> {upload.isPending ? 'Enviando…' : 'Enviar'}</button>
        <p className="w-full text-xs text-neutral-500">Envie só músicas com direito de execução (licença ECAD ou autorização do artista). Para lotes grandes, use o SFTP do AzuraCast.</p>
        {err(upload.error)}
      </form>
      <div className="flex gap-2">
        <input className="field" placeholder="Pasta (ex.: rap-nacional)" value={directory} onChange={(e) => setDirectory(e.target.value)} />
        <input className="field" placeholder="Buscar título ou artista" value={search} onChange={(e) => setSearch(e.target.value)} />
      </div>
      {q.isLoading ? <Loading /> : q.error ? <p className="text-sm">{(q.error as ApiError).message}</p> : (
        <ul className="divide-y divide-black/5 text-sm">
          {rows.length === 0 && <li className="py-2 text-neutral-500">Nada nesta pasta.</li>}
          {rows.map((r) => (
            <li key={r.path} className="flex items-center justify-between gap-2 py-2">
              {r.type === 'directory' ? <button className="font-semibold underline" onClick={() => setDirectory(r.path)}>📁 {r.path_short ?? r.path}</button> : (
                <span><b>{r.media?.title ?? r.text ?? r.path_short ?? r.path}</b> <span className="text-xs text-neutral-500">{r.media?.artist} {r.media?.length_text && `· ${r.media.length_text}`}</span>
                  {!!r.media?.playlists?.length && <span className="block text-xs">{r.media.playlists.map((p) => p.name).join(', ')}</span>}</span>
              )}
            </li>
          ))}
        </ul>
      )}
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

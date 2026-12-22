import { useState, type FormEvent } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Download, Send, Trash2 } from 'lucide-react'
import { api, ApiError, API_URL } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { Loading } from '@/components/States'
import { RadioStationPicker } from './RadioStationPicker'
import { withStation } from './radioStation'
import { useTab } from '@/modules/admin/useTab'

const P = '/admin/radio/azuracast'
const btn = 'btn min-h-10 bg-mist px-3 text-sm dark:bg-neutral-700'
const err = (e: unknown) => (e ? <p role="alert" className="text-sm text-alert">{(e as ApiError).message}</p> : null)
const when = (unix?: number | null) => (unix ? new Date(unix * 1000).toLocaleString('pt-BR', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' }) : '—')
const day = (d: Date) => d.toLocaleDateString('sv-SE') // AAAA-MM-DD

type Tab = 'ouvintes' | 'historico' | 'pedidos' | 'gravacoes' | 'webhooks' | 'podcasts' | 'sftp' | 'logs'
const TABS: Record<Tab, string> = { ouvintes: 'Ouvintes agora', historico: 'Tocou', pedidos: 'Pedidos', gravacoes: 'Gravações', webhooks: 'Avisos automáticos', podcasts: 'Podcasts', sftp: 'Acesso SFTP', logs: 'Logs' }

/** Fase 3 do painel da rádio: relatórios, gravações dos locutores, webhooks, podcasts, SFTP e logs (por estação). */
export function RadioServicesPage() {
  const [tab, setTab] = useTab<Tab>('ouvintes', Object.keys(TABS) as Tab[])
  return (
    <div className="space-y-4">
      <h1 className="text-2xl font-extrabold">Rádio — relatórios e serviços</h1>
      <RadioStationPicker />
      <nav className="flex gap-2 overflow-x-auto" aria-label="Seções">
        {(Object.keys(TABS) as Tab[]).map((t) => <button key={t} onClick={() => setTab(t)} className={`chip shrink-0 ${tab === t ? 'chip-active' : ''}`}>{TABS[t]}</button>)}
      </nav>
      {tab === 'ouvintes' && <Listeners />}
      {tab === 'historico' && <History />}
      {tab === 'pedidos' && <Requests />}
      {tab === 'gravacoes' && <Broadcasts />}
      {tab === 'webhooks' && <Webhooks />}
      {tab === 'podcasts' && <Podcasts />}
      {tab === 'sftp' && <Sftp />}
      {tab === 'logs' && <Logs />}
    </div>
  )
}

function Counts({ title, data }: { title: string; data: Record<string, number> }) {
  const total = Object.values(data).reduce((a, b) => a + b, 0) || 1
  return (
    <section className="surface space-y-2 p-4 text-sm">
      <h2 className="font-bold">{title}</h2>
      {Object.keys(data).length === 0 && <p className="text-neutral-500">Ninguém agora.</p>}
      {Object.entries(data).map(([k, v]) => (
        <div key={k}><div className="flex justify-between"><span>{k}</span><b>{v}</b></div><div className="h-1.5 rounded bg-black/5 dark:bg-white/10"><div className="h-full rounded bg-brand" style={{ width: `${(v / total) * 100}%` }} /></div></div>
      ))}
    </section>
  )
}

function Listeners() {
  const q = useQuery({ queryKey: ['radio', 'listeners'], queryFn: () => api<{ data: { total: number; by_mount: Record<string, number>; by_country: Record<string, number>; by_device: Record<string, number>; avg_minutes: number } }>(withStation(`${P}/reports/listeners`)), refetchInterval: 30_000, retry: false })
  if (q.isLoading) return <Loading />
  if (q.error) return err(q.error)
  const d = q.data!.data
  return (
    <div className="space-y-3">
      <p className="surface p-4"><b className="text-3xl">{d.total}</b> ouvindo agora · tempo médio {d.avg_minutes} min</p>
      <p className="text-xs text-neutral-500">Só números: o painel não mostra IP, aparelho exato nem qualquer dado que identifique o ouvinte.</p>
      <div className="grid gap-3 md:grid-cols-3"><Counts title="Por endereço de áudio" data={d.by_mount} /><Counts title="Por país" data={d.by_country} /><Counts title="Por aparelho" data={d.by_device} /></div>
    </div>
  )
}

interface Played { played_at: number; title: string; artist: string; text: string; playlist: string | null; streamer: string | null; is_request: boolean; listeners_start: number | null; delta_total: number | null }

function History() {
  const today = new Date()
  const [range, setRange] = useState({ start: day(new Date(today.getTime() - 86_400_000)), end: day(today) })
  const q = useQuery({ queryKey: ['radio', 'history', range], queryFn: () => api<{ data: Played[] }>(withStation(`${P}/reports/history?${new URLSearchParams(range)}`)), retry: false })
  const csv = () => {
    const rows = [['Tocou em', 'Artista', 'Título', 'Playlist', 'Locutor', 'Pedido', 'Ouvintes'], ...(q.data?.data ?? []).map((r) => [when(r.played_at), r.artist, r.title, r.playlist ?? '', r.streamer ?? '', r.is_request ? 'sim' : '', String(r.listeners_start ?? '')])]
    const blob = new Blob(['\uFEFF' + rows.map((r) => r.map((c) => `"${c.replace(/"/g, '""')}"`).join(';')).join('\n')], { type: 'text/csv;charset=utf-8' })
    const a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = `tocou-${range.start}-a-${range.end}.csv`; a.click(); URL.revokeObjectURL(a.href)
  }
  return (
    <section className="surface space-y-3 p-4">
      <div className="flex flex-wrap items-end gap-2">
        <label className="label">De<input className="field" type="date" value={range.start} onChange={(e) => setRange({ ...range, start: e.target.value })} /></label>
        <label className="label">Até<input className="field" type="date" value={range.end} onChange={(e) => setRange({ ...range, end: e.target.value })} /></label>
        <button className={btn} disabled={!q.data?.data.length} onClick={csv}><Download size={14} /> Planilha (CSV)</button>
      </div>
      <p className="text-xs text-neutral-500">Até 31 dias. Útil para o relatório de execução (ECAD).</p>
      {q.isLoading ? <Loading /> : q.error ? err(q.error) : (
        <ul className="max-h-[60vh] divide-y divide-black/5 overflow-y-auto text-sm dark:divide-white/10">
          {q.data!.data.length === 0 && <li className="py-2 text-neutral-500">Nada tocou nesse período.</li>}
          {q.data!.data.map((r, i) => (
            <li key={i} className="flex justify-between gap-2 py-1.5">
              <span><span className="tabular-nums text-neutral-500">{when(r.played_at)}</span> · <b>{r.text || `${r.artist} - ${r.title}`}</b> <span className="text-xs text-neutral-500">{r.streamer ? `ao vivo: ${r.streamer}` : r.playlist}{r.is_request && ' · pedido'}</span></span>
              <span className="text-xs tabular-nums">{r.listeners_start ?? '–'}{r.delta_total ? ` (${r.delta_total > 0 ? '+' : ''}${r.delta_total})` : ''}</span>
            </li>
          ))}
        </ul>
      )}
    </section>
  )
}

function Requests() {
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['radio', 'requests-report'], queryFn: () => api<{ data: { request_id: number; timestamp: number | null; played_at: number | null; song: string }[] }>(withStation(`${P}/reports/requests`)), retry: false })
  const refresh = () => qc.invalidateQueries({ queryKey: ['radio', 'requests-report'] })
  const remove = useMutation({ mutationFn: (id: number) => api(withStation(`${P}/reports/requests/${id}`), { method: 'DELETE' }), onSuccess: refresh })
  const clear = useMutation({ mutationFn: () => api(withStation(`${P}/reports/requests/clear`), { method: 'POST' }), onSuccess: refresh })
  if (q.isLoading) return <Loading />
  if (q.error) return err(q.error)
  return (
    <section className="surface space-y-2 p-4">
      <div className="flex items-center justify-between"><h2 className="font-bold">Pedidos dos ouvintes</h2>
        <button className={btn} disabled={clear.isPending} onClick={() => { if (confirm('Cancelar todos os pedidos que ainda não tocaram?')) clear.mutate() }}>Limpar pendentes</button></div>
      <ul className="divide-y divide-black/5 text-sm dark:divide-white/10">
        {q.data!.data.length === 0 && <li className="py-2 text-neutral-500">Nenhum pedido.</li>}
        {q.data!.data.map((r) => (
          <li key={r.request_id} className="flex items-center justify-between gap-2 py-2">
            <span><b>{r.song}</b> <span className="text-xs text-neutral-500">pedido {when(r.timestamp)} · {r.played_at ? `tocou ${when(r.played_at)}` : 'aguardando'}</span></span>
            {!r.played_at && <button className="btn-ghost min-h-9 px-2 text-alert" aria-label="Cancelar pedido" onClick={() => remove.mutate(r.request_id)}><Trash2 size={14} /></button>}
          </li>
        ))}
      </ul>
      {err(remove.error ?? clear.error)}
    </section>
  )
}

function Broadcasts() {
  const qc = useQueryClient()
  const token = useAuthStore((s) => s.token)
  const q = useQuery({ queryKey: ['radio', 'broadcasts'], queryFn: () => api<{ data: { id: number; streamer_id: number; streamer: string; start: string | null; end: string | null; has_recording: boolean; size: number | null }[] }>(withStation(`${P}/broadcasts`)), retry: false })
  const remove = useMutation({ mutationFn: (b: { s: number; id: number }) => api(withStation(`${P}/broadcasts/${b.s}/${b.id}`), { method: 'DELETE' }), onSuccess: () => qc.invalidateQueries({ queryKey: ['radio', 'broadcasts'] }) })
  const [dl, setDl] = useState<string | null>(null)
  const download = async (s: number, id: number) => {
    setDl(null)
    const res = await fetch(`${API_URL}${withStation(`${P}/broadcasts/${s}/${id}/download`)}`, { headers: { Authorization: `Bearer ${token}`, Accept: 'audio/mpeg' } })
    if (!res.ok) { setDl('Não foi possível baixar a gravação.'); return }
    const a = document.createElement('a'); a.href = URL.createObjectURL(await res.blob()); a.download = `gravacao-${id}.mp3`; a.click(); URL.revokeObjectURL(a.href)
  }
  if (q.isLoading) return <Loading />
  if (q.error) return err(q.error)
  return (
    <section className="surface space-y-2 p-4">
      <h2 className="font-bold">Gravações dos locutores ao vivo</h2>
      <p className="text-xs text-neutral-500">Para gravar, ligue "Gravar transmissões" no locutor, no AzuraCast. O arquivo passa pelo nosso servidor (a chave do AzuraCast nunca vai para o navegador).</p>
      <ul className="divide-y divide-black/5 text-sm dark:divide-white/10">
        {q.data!.data.length === 0 && <li className="py-2 text-neutral-500">Nenhuma transmissão ao vivo ainda.</li>}
        {q.data!.data.map((b) => (
          <li key={b.id} className="flex items-center justify-between gap-2 py-2">
            <span><b>{b.streamer}</b> <span className="text-xs text-neutral-500">{b.start ? new Date(b.start).toLocaleString('pt-BR') : '—'}{b.end && ` até ${new Date(b.end).toLocaleTimeString('pt-BR')}`}{b.size ? ` · ${(b.size / 1048576).toFixed(1)} MB` : ''}</span></span>
            <span className="flex gap-1">
              {b.has_recording && <button className={btn} onClick={() => void download(b.streamer_id, b.id)}><Download size={14} /> Baixar</button>}
              <button className="btn-ghost min-h-9 px-2 text-alert" aria-label="Apagar" onClick={() => { if (confirm('Apagar esta transmissão e a gravação?')) remove.mutate({ s: b.streamer_id, id: b.id }) }}><Trash2 size={14} /></button>
            </span>
          </li>
        ))}
      </ul>
      {dl && <p className="text-sm text-alert">{dl}</p>}
      {err(remove.error)}
    </section>
  )
}

interface Hook { id: number; name: string; type: string; is_enabled: boolean; triggers: string[]; config: Record<string, string>; secrets_saved: string[] }
const HOOK_TYPES: Record<string, [string, [string, string, boolean?][]]> = {
  discord: ['Discord', [['webhook_url', 'Endereço do webhook do canal', true], ['content', 'Mensagem (pode usar {{ now_playing.song.text }})']]],
  telegram: ['Telegram', [['bot_token', 'Token do robô', true], ['chat_id', 'ID do chat ou canal'], ['text', 'Mensagem']]],
  generic: ['Endereço próprio (POST JSON)', [['webhook_url', 'Endereço https', true], ['basic_auth_username', 'Usuário (opcional)'], ['basic_auth_password', 'Senha (opcional)', true], ['timeout', 'Tempo limite (s)']]],
  email: ['E-mail (usa o servidor de e-mail do AzuraCast)', [['to', 'Para'], ['subject', 'Assunto'], ['message', 'Mensagem']]],
  mastodon: ['Mastodon', [['instance_url', 'Endereço da instância'], ['access_token', 'Token de acesso', true], ['message', 'Mensagem']]],
  bluesky: ['Bluesky', [['handle', 'Usuário (@…)'], ['app_password', 'Senha de app', true], ['message', 'Mensagem']]],
  groupme: ['GroupMe', [['bot_id', 'ID do robô'], ['text', 'Mensagem']]],
  tunein: ['TuneIn', [['station_id', 'ID da estação'], ['partner_id', 'ID de parceiro'], ['partner_key', 'Chave de parceiro', true]]],
  radiode: ['radio.de', [['broadcastsubdomain', 'Subdomínio'], ['apikey', 'Chave', true]]],
  radioreg: ['RadioReg', [['webhookurl', 'Endereço', true], ['apikey', 'Chave', true]]],
  getmeradio: ['GetMeRadio', [['token', 'Token', true], ['station_id', 'ID da estação']]],
}
const TRIGGERS: Record<string, string> = { song_changed: 'Música mudou', song_changed_live: 'Música mudou (ao vivo)', listener_gained: 'Ouvinte entrou', listener_lost: 'Ouvinte saiu', live_connect: 'Locutor entrou no ar', live_disconnect: 'Locutor saiu do ar', station_offline: 'Rádio saiu do ar', station_online: 'Rádio voltou ao ar' }

function Webhooks() {
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['radio', 'webhooks'], queryFn: () => api<{ data: Hook[] }>(withStation(`${P}/webhooks`)), retry: false })
  const empty = { name: '', type: 'discord', is_enabled: true, triggers: ['song_changed'] as string[], config: {} as Record<string, string> }
  const [f, setF] = useState(empty)
  const [editing, setEditing] = useState<Hook | null>(null)
  const refresh = () => qc.invalidateQueries({ queryKey: ['radio', 'webhooks'] })
  const save = useMutation({ mutationFn: () => api(withStation(editing ? `${P}/webhooks/${editing.id}` : `${P}/webhooks`), { method: editing ? 'PUT' : 'POST', body: f }), onSuccess: () => { setEditing(null); setF(empty); refresh() } })
  const act = useMutation({ mutationFn: (v: { id: number; a: 'toggle' | 'test' }) => api<{ data: { message?: string } }>(withStation(`${P}/webhooks/${v.id}/${v.a}`), { method: 'PUT' }), onSuccess: refresh })
  const remove = useMutation({ mutationFn: (id: number) => api(withStation(`${P}/webhooks/${id}`), { method: 'DELETE' }), onSuccess: refresh })
  if (q.isLoading) return <Loading />
  if (q.error) return err(q.error)
  const fields = HOOK_TYPES[f.type]?.[1] ?? []
  return (
    <div className="grid gap-4 lg:grid-cols-2">
      <ul className="space-y-2">
        {q.data!.data.length === 0 && <li className="surface p-4 text-sm">Nenhum aviso automático.</li>}
        {q.data!.data.map((h) => (
          <li key={h.id} className="surface space-y-2 p-3 text-sm">
            <div className="flex justify-between"><span><b>{h.name}</b> <span className="text-xs text-neutral-500">{HOOK_TYPES[h.type]?.[0] ?? h.type} · {h.triggers.map((t) => TRIGGERS[t] ?? t).join(', ')}</span></span><span className={`text-xs font-bold ${h.is_enabled ? 'text-live' : 'text-stale'}`}>{h.is_enabled ? 'ligado' : 'desligado'}</span></div>
            <div className="flex flex-wrap gap-2">
              <button className={btn} onClick={() => { setEditing(h); setF({ name: h.name, type: h.type, is_enabled: h.is_enabled, triggers: h.triggers, config: h.config }) }}>Editar</button>
              <button className={btn} onClick={() => act.mutate({ id: h.id, a: 'toggle' })}>{h.is_enabled ? 'Desligar' : 'Ligar'}</button>
              <button className={btn} onClick={() => act.mutate({ id: h.id, a: 'test' })}><Send size={14} /> Testar</button>
              <button className={btn} aria-label="Excluir" onClick={() => { if (confirm(`Excluir "${h.name}"?`)) remove.mutate(h.id) }}><Trash2 size={14} /></button>
            </div>
          </li>
        ))}
        {act.data?.data.message && <li className="text-xs">{act.data.data.message}</li>}
        {err(act.error ?? remove.error)}
      </ul>
      <form onSubmit={(e: FormEvent) => { e.preventDefault(); save.mutate() }} className="surface space-y-3 p-4">
        <h2 className="font-bold">{editing ? 'Editar aviso' : 'Novo aviso automático'}</h2>
        <input className="field" required maxLength={100} placeholder="Nome" value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} />
        <select className="field" value={f.type} disabled={!!editing} onChange={(e) => setF({ ...f, type: e.target.value, config: {} })}>{Object.entries(HOOK_TYPES).map(([k, [l]]) => <option key={k} value={k}>{l}</option>)}</select>
        {fields.map(([k, label, secret]) => (
          <label key={k} className="label">{label}
            <input className="field" type={secret ? 'password' : 'text'} autoComplete="off" placeholder={secret && editing?.secrets_saved.includes(k) ? 'Salvo — deixe em branco para manter' : ''} value={f.config[k] ?? ''} onChange={(e) => setF({ ...f, config: { ...f.config, [k]: e.target.value } })} />
          </label>
        ))}
        <fieldset className="flex flex-wrap gap-1"><legend className="mb-1 text-sm font-semibold">Quando avisar</legend>
          {Object.entries(TRIGGERS).map(([k, l]) => <button key={k} type="button" onClick={() => setF({ ...f, triggers: f.triggers.includes(k) ? f.triggers.filter((x) => x !== k) : [...f.triggers, k] })} className={`chip ${f.triggers.includes(k) ? 'chip-active' : ''}`}>{l}</button>)}
        </fieldset>
        <p className="text-xs text-neutral-500">Tokens e senhas ficam só no AzuraCast e nunca voltam para esta tela. Medição (Google Analytics, Matomo) não fica aqui: ela só pode rodar com o consentimento do ouvinte no site.</p>
        {err(save.error)}
        <div className="flex gap-2"><button className="btn-primary flex-1" disabled={save.isPending}>Salvar</button>{editing && <button type="button" className={btn} onClick={() => { setEditing(null); setF(empty) }}>Cancelar</button>}</div>
      </form>
    </div>
  )
}

interface Podcast { id: string; title: string; description: string; author?: string | null; language: string; link?: string | null; explicit: boolean; is_enabled: boolean; source: 'manual' | 'playlist'; playlist_id?: number | null; playlist_auto_publish?: boolean; episodes?: number; is_published?: boolean }

function Podcasts() {
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['radio', 'podcasts'], queryFn: () => api<{ data: Podcast[] }>(withStation(`${P}/podcasts`)), retry: false })
  const pls = useQuery({ queryKey: ['radio', 'playlists'], queryFn: () => api<{ data: { id: number; name: string }[] }>(withStation(`${P}/playlists`)), retry: false })
  const empty = { title: '', description: '', author: '', language: 'pt-br', link: '', explicit: false, is_enabled: true, source: 'playlist' as 'manual' | 'playlist', playlist_id: 0, playlist_auto_publish: true }
  const [f, setF] = useState(empty)
  const [editing, setEditing] = useState<string | null>(null)
  const [open, setOpen] = useState<string | null>(null)
  const refresh = () => qc.invalidateQueries({ queryKey: ['radio', 'podcasts'] })
  const save = useMutation({
    mutationFn: () => api(withStation(editing ? `${P}/podcasts/${editing}` : `${P}/podcasts`), { method: editing ? 'PUT' : 'POST', body: { ...f, author: f.author || null, link: f.link || null, playlist_id: f.source === 'playlist' ? f.playlist_id || null : null } }),
    onSuccess: () => { setEditing(null); setF(empty); refresh() },
  })
  const remove = useMutation({ mutationFn: (id: string) => api(withStation(`${P}/podcasts/${id}`), { method: 'DELETE' }), onSuccess: refresh })
  if (q.isLoading) return <Loading />
  if (q.error) return err(q.error)
  return (
    <div className="grid gap-4 lg:grid-cols-2">
      <ul className="space-y-2">
        {q.data!.data.length === 0 && <li className="surface p-4 text-sm">Nenhum podcast.</li>}
        {q.data!.data.map((p) => (
          <li key={p.id} className="surface space-y-2 p-3 text-sm">
            <div className="flex justify-between"><b>{p.title}</b><span className="text-xs text-neutral-500">{p.episodes ?? 0} episódios · {p.source === 'playlist' ? 'da playlist' : 'manual'}{!p.is_enabled && ' · desligado'}</span></div>
            <div className="flex flex-wrap gap-2">
              <button className={btn} onClick={() => { setEditing(p.id); setF({ ...empty, ...p, author: p.author ?? '', link: p.link ?? '', playlist_id: p.playlist_id ?? 0, playlist_auto_publish: p.playlist_auto_publish ?? true }) }}>Editar</button>
              <button className={btn} onClick={() => setOpen(open === p.id ? null : p.id)}>Episódios</button>
              <button className={btn} aria-label="Excluir" onClick={() => { if (confirm(`Excluir o podcast "${p.title}" e os episódios?`)) remove.mutate(p.id) }}><Trash2 size={14} /></button>
            </div>
            {open === p.id && <Episodes id={p.id} />}
          </li>
        ))}
        {err(remove.error)}
      </ul>
      <form onSubmit={(e: FormEvent) => { e.preventDefault(); save.mutate() }} className="surface space-y-3 p-4">
        <h2 className="font-bold">{editing ? 'Editar podcast' : 'Novo podcast'}</h2>
        <input className="field" required maxLength={255} placeholder="Título" value={f.title} onChange={(e) => setF({ ...f, title: e.target.value })} />
        <textarea className="field min-h-20 py-2" required maxLength={4000} placeholder="Descrição" value={f.description} onChange={(e) => setF({ ...f, description: e.target.value })} />
        <input className="field" maxLength={255} placeholder="Autor (opcional)" value={f.author} onChange={(e) => setF({ ...f, author: e.target.value })} />
        <input className="field" type="url" placeholder="Site (https, opcional)" value={f.link} onChange={(e) => setF({ ...f, link: e.target.value })} />
        <label className="label">Episódios vêm de<select className="field" value={f.source} onChange={(e) => setF({ ...f, source: e.target.value as 'manual' | 'playlist' })}><option value="playlist">Uma playlist (cada música vira episódio)</option><option value="manual">Envio manual (no AzuraCast)</option></select></label>
        {f.source === 'playlist' && <>
          <select className="field" required value={f.playlist_id || ''} onChange={(e) => setF({ ...f, playlist_id: Number(e.target.value) })}><option value="">Escolha a playlist</option>{pls.data?.data.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}</select>
          <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={f.playlist_auto_publish} onChange={(e) => setF({ ...f, playlist_auto_publish: e.target.checked })} /> Publicar sozinho o que entrar na playlist</label>
        </>}
        <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={f.explicit} onChange={(e) => setF({ ...f, explicit: e.target.checked })} /> Conteúdo explícito</label>
        <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={f.is_enabled} onChange={(e) => setF({ ...f, is_enabled: e.target.checked })} /> Ligado</label>
        <p className="text-xs text-neutral-500">Capa e episódios enviados à mão ficam no painel do AzuraCast.</p>
        {err(save.error)}
        <div className="flex gap-2"><button className="btn-primary flex-1" disabled={save.isPending}>Salvar</button>{editing && <button type="button" className={btn} onClick={() => { setEditing(null); setF(empty) }}>Cancelar</button>}</div>
      </form>
    </div>
  )
}

function Episodes({ id }: { id: string }) {
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['radio', 'episodes', id], queryFn: () => api<{ data: { id: string; title: string; publish_at?: number | null; created_at?: number; is_published?: boolean }[] }>(withStation(`${P}/podcasts/${id}/episodes`)), retry: false })
  const remove = useMutation({ mutationFn: (e: string) => api(withStation(`${P}/podcasts/${id}/episodes/${e}`), { method: 'DELETE' }), onSuccess: () => qc.invalidateQueries({ queryKey: ['radio', 'episodes', id] }) })
  if (q.isLoading) return <Loading />
  if (q.error) return err(q.error)
  return (
    <ul className="divide-y divide-black/5 text-xs dark:divide-white/10">
      {q.data!.data.length === 0 && <li className="py-1 text-neutral-500">Sem episódios.</li>}
      {q.data!.data.map((e) => (
        <li key={e.id} className="flex items-center justify-between py-1"><span>{e.title} <span className="text-neutral-500">{when(e.publish_at ?? e.created_at)}{e.is_published === false && ' · agendado'}</span></span>
          <button className="text-alert" aria-label="Apagar episódio" onClick={() => { if (confirm(`Apagar "${e.title}"?`)) remove.mutate(e.id) }}><Trash2 size={12} /></button></li>
      ))}
    </ul>
  )
}

function Sftp() {
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['radio', 'sftp'], queryFn: () => api<{ data: { id: number; username: string; has_keys: boolean }[] }>(withStation(`${P}/sftp-users`)), retry: false })
  const empty = { username: '', password: '', publicKeys: '' }
  const [f, setF] = useState(empty)
  const [editing, setEditing] = useState<number | null>(null)
  const refresh = () => qc.invalidateQueries({ queryKey: ['radio', 'sftp'] })
  const save = useMutation({ mutationFn: () => api(withStation(editing ? `${P}/sftp-users/${editing}` : `${P}/sftp-users`), { method: editing ? 'PUT' : 'POST', body: { ...f, password: f.password || null, publicKeys: f.publicKeys || null } }), onSuccess: () => { setEditing(null); setF(empty); refresh() } })
  const remove = useMutation({ mutationFn: (id: number) => api(withStation(`${P}/sftp-users/${id}`), { method: 'DELETE' }), onSuccess: refresh })
  if (q.isLoading) return <Loading />
  if (q.error) return err(q.error)
  return (
    <div className="grid gap-4 lg:grid-cols-2">
      <section className="surface space-y-2 p-4 text-sm">
        <h2 className="font-bold">Acessos SFTP</h2>
        <p className="text-xs text-neutral-500">Para enviar muitas músicas de uma vez com FileZilla ou WinSCP: servidor azuracast.daquebrada.app.br, porta 2022, protocolo SFTP. Cada acesso vale só para esta rádio.</p>
        <ul className="divide-y divide-black/5 dark:divide-white/10">
          {q.data!.data.length === 0 && <li className="py-2 text-neutral-500">Nenhum acesso.</li>}
          {q.data!.data.map((u) => (
            <li key={u.id} className="flex items-center justify-between py-2"><span className="font-mono">{u.username}{u.has_keys && <span className="ml-1 font-sans text-xs text-neutral-500">· com chave SSH</span>}</span>
              <span className="flex gap-1"><button className={btn} onClick={() => { setEditing(u.id); setF({ ...empty, username: u.username }) }}>Editar</button>
                <button className={btn} aria-label="Excluir" onClick={() => { if (confirm(`Excluir o acesso ${u.username}?`)) remove.mutate(u.id) }}><Trash2 size={14} /></button></span></li>
          ))}
        </ul>
        {err(remove.error)}
      </section>
      <form onSubmit={(e: FormEvent) => { e.preventDefault(); save.mutate() }} className="surface space-y-3 p-4">
        <h2 className="font-bold">{editing ? 'Editar acesso' : 'Novo acesso SFTP'}</h2>
        <input className="field" required pattern="[a-z0-9_.\-]{3,32}" placeholder="Usuário (minúsculas, números, . _ -)" value={f.username} onChange={(e) => setF({ ...f, username: e.target.value })} />
        <input className="field" type="password" autoComplete="new-password" minLength={12} required={!editing} placeholder={editing ? 'Nova senha (em branco mantém)' : 'Senha (mínimo 12 caracteres)'} value={f.password} onChange={(e) => setF({ ...f, password: e.target.value })} />
        <textarea className="field min-h-20 py-2 font-mono text-xs" placeholder="Chaves SSH públicas (opcional, uma por linha)" value={f.publicKeys} onChange={(e) => setF({ ...f, publicKeys: e.target.value })} />
        <p className="text-xs text-neutral-500">A senha nunca é mostrada de novo.</p>
        {err(save.error)}
        <div className="flex gap-2"><button className="btn-primary flex-1" disabled={save.isPending}>Salvar</button>{editing && <button type="button" className={btn} onClick={() => { setEditing(null); setF(empty) }}>Cancelar</button>}</div>
      </form>
    </div>
  )
}

function Logs() {
  const [key, setKey] = useState<string | null>(null)
  const q = useQuery({ queryKey: ['radio', 'logs'], queryFn: () => api<{ data: { key: string; name: string }[] }>(withStation(`${P}/logs`)), retry: false })
  const log = useQuery({ queryKey: ['radio', 'log', key], queryFn: () => api<{ data: { contents: string } }>(withStation(`${P}/logs/${key}`)), enabled: !!key, retry: false })
  if (q.isLoading) return <Loading />
  if (q.error) return <p className="surface p-4 text-sm">{(q.error as ApiError).status === 403 ? 'Os logs ficam só com o superadministrador.' : (q.error as ApiError).message}</p>
  return (
    <section className="surface space-y-3 p-4">
      <div className="flex flex-wrap gap-2">{q.data!.data.map((l) => <button key={l.key} onClick={() => setKey(l.key)} className={`chip ${key === l.key ? 'chip-active' : ''}`}>{l.name}</button>)}</div>
      <p className="text-xs text-neutral-500">Mostra o fim do arquivo. IPs aparecem mascarados e cada leitura fica registrada na auditoria.</p>
      {key && (log.isLoading ? <Loading /> : log.error ? err(log.error) : <pre className="max-h-[60vh] overflow-auto rounded-xl bg-ink p-3 text-xs text-paper">{log.data?.data.contents || '(vazio)'}</pre>)}
    </section>
  )
}

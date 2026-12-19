import { useEffect, useMemo, useRef, useState, type FormEvent } from 'react'
import { Link, useNavigate, useParams } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { CalendarPlus, CheckSquare, Copy, ExternalLink, Plus, Sparkles, Square, Trash2, Users, Video, X } from 'lucide-react'
import { api, ApiError } from '@/services/api'
import { Loading } from '@/components/States'
import { Markdown } from '@/modules/news/Markdown'

interface Card { id: number; title: string; status: string; is_instant: boolean; starts_at: string; ends_at: string; phase: 'upcoming' | 'live' | 'ended' | 'canceled'; organizer: { id: number; name: string } | null; is_organizer: boolean; my_response: string | null; participants_count: number | null; has_meet: boolean }
interface Task { id: number; text: string; done: boolean; due_on: string | null; assignee: { id: number; name: string } | null }
interface Detail extends Card {
  agenda: string | null; meet_url: string | null; meet_code: string | null; google_event_link: string | null; article: { id: number; slug: string; title: string } | null
  participants: { user: { id: number; name: string } | null; response: string; joined: boolean }[]
  notes: string | null; notes_version: number; notes_updated_at: string | null; summary: string | null; tasks: Task[]; can_edit: boolean
}
interface Person { id: number; name: string }

const btn = 'btn min-h-10 bg-mist px-3 text-sm dark:bg-neutral-700'
const RESP: Record<string, string> = { pending: 'Sem resposta', yes: 'Vai', no: 'Não vai', maybe: 'Talvez' }
const PHASE: Record<string, [string, string]> = { live: ['Agora', 'bg-live'], upcoming: ['Agendada', 'bg-blue-600'], ended: ['Encerrada', 'bg-stale'], canceled: ['Cancelada', 'bg-alert'] }
const when = (a: string, b: string) => {
  const s = new Date(a), e = new Date(b)
  return `${s.toLocaleDateString('pt-BR', { weekday: 'short', day: '2-digit', month: 'short' })} · ${s.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' })}–${e.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' })}`
}

/**
 * Abre o Google Meet numa janela ao lado do painel. O Google não permite o Meet dentro de um
 * iframe de outro site, então a ata e as tarefas continuam abertas aqui enquanto a reunião acontece.
 * A janela é aberta já no clique (antes da resposta da API) para não ser barrada pelo bloqueador de pop-ups.
 */
function meetWindowFeatures() {
  const w = Math.min(1100, Math.round(window.screen.availWidth * 0.62))
  const h = Math.round(window.screen.availHeight * 0.9)
  return `popup=yes,width=${w},height=${h},left=${window.screen.availWidth - w},top=0`
}

export function openMeetWindow(url: string, win?: Window | null) {
  if (win && !win.closed) { win.location.href = url; win.focus(); return }
  const w = window.open(url, 'odq-meet', meetWindowFeatures())
  if (!w) window.location.href = url
}

/** Entrar: abre a janela no clique e só depois busca o link (que também registra a entrada). */
function useJoin(onDone?: () => void) {
  const m = useMutation({
    mutationFn: ({ id }: { id: number; win: Window | null }) => api<{ data: { meet_url: string } }>(`/admin/meetings/${id}/join`, { method: 'POST' }),
    onSuccess: (r, v) => { openMeetWindow(r.data.meet_url, v.win); onDone?.() },
    onError: (_e, v) => v.win?.close(),
  })
  return { ...m, join: (id: number) => m.mutate({ id, win: window.open('', 'odq-meet', meetWindowFeatures()) }) }
}

export function MeetingsPage() {
  const { id } = useParams()
  return id ? <MeetingDetail id={Number(id)} /> : <MeetingList />
}

function GoogleConnect() {
  const qc = useQueryClient()
  const g = useQuery({ queryKey: ['meet-google'], queryFn: () => api<{ data: { connected: boolean; email: string | null; available: boolean } }>('/admin/meetings/google') })
  const connect = useMutation({ mutationFn: () => api<{ data: { url: string } }>('/admin/meetings/google/connect', { method: 'POST' }), onSuccess: (r) => { window.location.href = r.data.url } })
  const disconnect = useMutation({ mutationFn: () => api('/admin/meetings/google', { method: 'DELETE' }), onSuccess: () => qc.invalidateQueries({ queryKey: ['meet-google'] }) })
  const d = g.data?.data
  if (!d) return null
  return d.connected ? (
    <p className="text-xs text-neutral-500">Google Agenda conectado: {d.email} · <button className="underline" onClick={() => { if (window.confirm('Desconectar sua conta Google das reuniões?')) disconnect.mutate() }}>desconectar</button></p>
  ) : (
    <div className="surface flex flex-wrap items-center justify-between gap-3 p-4 text-sm">
      <span>Para <b>criar</b> reuniões, conecte o Google Agenda da mesma conta Google do seu login. Para participar, não precisa.</span>
      {d.available && <button className="btn-primary min-h-10" disabled={connect.isPending} onClick={() => connect.mutate()}>Conectar Google Agenda</button>}
      {connect.error && <p className="w-full text-alert">{(connect.error as ApiError).message}</p>}
    </div>
  )
}

const GOOGLE_MSG: Record<string, [string, boolean]> = {
  conectado: ['Google Agenda conectado. Agora você pode criar reuniões com Google Meet.', true],
  conta_diferente: ['Use a mesma conta Google com que você entrou no painel.', false],
  escopo_negado: ['Marque a permissão do Google Agenda na tela do Google para criar reuniões.', false],
  cancelado: ['Conexão cancelada.', false], expirado: ['O pedido expirou. Tente de novo.', false],
  sem_permissao_offline: ['O Google não liberou o acesso contínuo. Remova o app em myaccount.google.com/permissions e conecte de novo.', false],
  erro: ['Não foi possível concluir a conexão com o Google.', false],
}

function MeetingList() {
  const [scope, setScope] = useState<'upcoming' | 'past'>('upcoming')
  const [creating, setCreating] = useState<null | 'scheduled' | 'instant'>(null)
  const [msg] = useState(() => new URLSearchParams(window.location.search).get('google'))
  useEffect(() => { if (msg) window.history.replaceState(null, '', window.location.pathname) }, [msg])
  const q = useQuery({ queryKey: ['meetings', scope], queryFn: () => api<{ data: Card[] }>(`/admin/meetings?scope=${scope}`), refetchInterval: 60_000 })

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h1 className="text-2xl font-extrabold">Reuniões da redação</h1>
        <div className="flex gap-2">
          <button className="btn-dark min-h-10" onClick={() => setCreating('instant')}><Video size={16} /> Reunião agora</button>
          <button className="btn-primary min-h-10" onClick={() => setCreating('scheduled')}><CalendarPlus size={16} /> Agendar</button>
        </div>
      </div>
      {msg && GOOGLE_MSG[msg] && <p role="status" className={`rounded-xl p-3 text-sm ${GOOGLE_MSG[msg][1] ? 'bg-live/15' : 'bg-alert/15'}`}>{GOOGLE_MSG[msg][0]}</p>}
      <GoogleConnect />
      {creating && <MeetingForm instant={creating === 'instant'} onClose={() => setCreating(null)} />}
      <nav className="flex gap-2" aria-label="Período">
        <button className={`chip ${scope === 'upcoming' ? 'chip-active' : ''}`} onClick={() => setScope('upcoming')}>Próximas</button>
        <button className={`chip ${scope === 'past' ? 'chip-active' : ''}`} onClick={() => setScope('past')}>Anteriores</button>
      </nav>
      {q.isLoading ? <Loading /> : q.error ? <p className="text-alert">{(q.error as ApiError).message}</p> : (
        <ul className="space-y-2">
          {q.data?.data.length === 0 && <li className="surface p-4 text-sm">{scope === 'upcoming' ? 'Nenhuma reunião marcada.' : 'Nenhuma reunião anterior.'}</li>}
          {q.data?.data.map((m) => <MeetingRow key={m.id} m={m} />)}
        </ul>
      )}
      <p className="text-xs text-neutral-500">As reuniões acontecem no Google Meet, que abre numa janela ao lado do painel (o Google não permite o Meet dentro de outro site). Pauta, ata e tarefas ficam aqui. Os convites chegam ao Google Agenda de cada participante.</p>
    </div>
  )
}

function MeetingRow({ m }: { m: Card }) {
  const join = useJoin()
  const [label, color] = PHASE[m.phase]
  return (
    <li className="surface flex flex-wrap items-center gap-3 p-3 text-sm">
      <span className={`rounded-full px-2 py-0.5 text-xs font-bold text-white ${color}`}>{label}</span>
      <Link to={`/admin/reunioes/${m.id}`} className="min-w-0 flex-1">
        <span className="block truncate font-bold">{m.title}</span>
        <span className="block text-xs text-neutral-500">{when(m.starts_at, m.ends_at)} · {m.organizer?.name}{m.participants_count != null && ` · ${m.participants_count + 1} pessoas`}{m.my_response && ` · você: ${RESP[m.my_response]}`}</span>
      </Link>
      {m.phase === 'live' && m.has_meet && <button className="btn-primary min-h-10" onClick={() => join.join(m.id)}><Video size={16} /> Entrar</button>}
    </li>
  )
}

function MeetingForm({ instant, edit, onClose }: { instant: boolean; edit?: Detail; onClose: () => void }) {
  const qc = useQueryClient()
  const navigate = useNavigate()
  const people = useQuery({ queryKey: ['meet-people'], queryFn: () => api<{ data: Person[] }>('/admin/meetings/people') })
  const tomorrow9 = useMemo(() => { const d = new Date(); d.setDate(d.getDate() + 1); d.setHours(9, 0, 0, 0); return d }, [])
  const local = (d: Date) => new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 16)
  const [f, setF] = useState({
    title: edit?.title ?? (instant ? 'Reunião rápida da redação' : ''),
    agenda: edit?.agenda ?? '',
    starts_at: edit ? local(new Date(edit.starts_at)) : local(tomorrow9),
    duration_min: edit ? Math.round((new Date(edit.ends_at).getTime() - new Date(edit.starts_at).getTime()) / 60000) : instant ? 30 : 45,
    participant_ids: edit ? edit.participants.map((p) => p.user?.id).filter((x): x is number => !!x) : [] as number[],
  })
  const [filter, setFilter] = useState('')
  const pre = useRef<Window | null>(null)
  const save = useMutation({
    mutationFn: () => {
      const body = { title: f.title, agenda: f.agenda || null, duration_min: f.duration_min, participant_ids: f.participant_ids, ...(instant ? { instant: true } : { starts_at: new Date(f.starts_at).toISOString() }) }
      return edit ? api<{ data: Detail }>(`/admin/meetings/${edit.id}`, { method: 'PUT', body }) : api<{ data: Detail }>('/admin/meetings', { method: 'POST', body })
    },
    onError: () => pre.current?.close(),
    onSuccess: (r) => {
      qc.invalidateQueries({ queryKey: ['meetings'] })
      qc.invalidateQueries({ queryKey: ['meeting', r.data.id] })
      onClose()
      if (!edit) {
        navigate(`/admin/reunioes/${r.data.id}`)
        if (instant && r.data.meet_url) openMeetWindow(r.data.meet_url, pre.current)
      }
    },
  })
  const list = (people.data?.data ?? []).filter((p) => p.name.toLowerCase().includes(filter.toLowerCase()))

  return (
    <form onSubmit={(e: FormEvent) => { e.preventDefault(); if (instant && !edit) pre.current = window.open('', 'odq-meet', meetWindowFeatures()); save.mutate() }} className="surface space-y-3 p-4">
      <div className="flex items-center justify-between"><h2 className="font-bold">{edit ? 'Editar reunião' : instant ? 'Reunião agora' : 'Agendar reunião'}</h2><button type="button" aria-label="Fechar" onClick={onClose}><X /></button></div>
      <input className="field" required minLength={3} maxLength={160} placeholder="Título (ex.: Reunião de pauta da manhã)" value={f.title} onChange={(e) => setF({ ...f, title: e.target.value })} />
      <textarea className="field min-h-24 py-2" maxLength={5000} placeholder={'Pauta (uma linha por item)\n- Mobilidade: mudança na linha 0.130\n- Cultura: festival no fim de semana'} value={f.agenda} onChange={(e) => setF({ ...f, agenda: e.target.value })} />
      <div className="grid gap-2 sm:grid-cols-2">
        {!instant && <label className="label">Início<input className="field" type="datetime-local" required value={f.starts_at} onChange={(e) => setF({ ...f, starts_at: e.target.value })} /></label>}
        <label className="label">Duração<select className="field" value={f.duration_min} onChange={(e) => setF({ ...f, duration_min: Number(e.target.value) })}>
          {[15, 30, 45, 60, 90, 120].map((m) => <option key={m} value={m}>{m < 60 ? `${m} min` : `${m / 60} h${m % 60 ? ' 30' : ''}`}</option>)}
        </select></label>
      </div>
      <fieldset className="space-y-2">
        <legend className="label flex items-center gap-1"><Users size={14} /> Convidar ({f.participant_ids.length})</legend>
        <input className="field min-h-10" placeholder="Buscar pessoa da redação" value={filter} onChange={(e) => setFilter(e.target.value)} />
        <div className="max-h-44 space-y-1 overflow-y-auto">
          {list.map((p) => (
            <label key={p.id} className="flex items-center gap-2 text-sm">
              <input type="checkbox" checked={f.participant_ids.includes(p.id)} onChange={(e) => setF({ ...f, participant_ids: e.target.checked ? [...f.participant_ids, p.id] : f.participant_ids.filter((x) => x !== p.id) })} /> {p.name}
            </label>
          ))}
          {people.data && list.length === 0 && <p className="text-xs text-neutral-500">Ninguém encontrado.</p>}
        </div>
      </fieldset>
      <p className="text-xs text-neutral-500">O convite com o link do Google Meet vai para o Google Agenda de cada convidado (e-mail da conta da pessoa).</p>
      {save.error && <p role="alert" className="text-sm text-alert">{(save.error as ApiError).message}</p>}
      <button className="btn-primary w-full" disabled={save.isPending}>{save.isPending ? 'Criando no Google…' : edit ? 'Salvar e avisar convidados' : instant ? 'Criar e entrar' : 'Agendar e convidar'}</button>
    </form>
  )
}

function MeetingDetail({ id }: { id: number }) {
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['meeting', id], queryFn: () => api<{ data: Detail }>(`/admin/meetings/${id}`), refetchInterval: 30_000 })
  const people = useQuery({ queryKey: ['meet-people'], queryFn: () => api<{ data: Person[] }>('/admin/meetings/people') })
  const refresh = () => qc.invalidateQueries({ queryKey: ['meeting', id] })
  const [editing, setEditing] = useState(false)
  const join = useJoin(() => refresh())
  const respond = useMutation({ mutationFn: (r: string) => api(`/admin/meetings/${id}/respond`, { method: 'POST', body: { response: r } }), onSuccess: refresh })
  const cancel = useMutation({ mutationFn: () => api(`/admin/meetings/${id}/cancel`, { method: 'POST' }), onSuccess: () => { refresh(); qc.invalidateQueries({ queryKey: ['meetings'] }) } })
  const m = q.data?.data
  if (q.isLoading) return <Loading />
  if (q.error) return <p className="text-alert">{(q.error as ApiError).message} <Link to="/admin/reunioes" className="underline">Voltar</Link></p>
  if (!m) return null
  const [label, color] = PHASE[m.phase]
  const err = (join.error ?? respond.error ?? cancel.error) as ApiError | null
  const everyone: Person[] = [...(m.organizer ? [m.organizer] : []), ...m.participants.map((p) => p.user).filter((u): u is Person => !!u)]

  return (
    <div className="space-y-4">
      <Link to="/admin/reunioes" className="text-sm underline">← Reuniões</Link>
      <header className="surface space-y-3 p-4">
        <div className="flex flex-wrap items-start justify-between gap-3">
          <div>
            <span className={`rounded-full px-2 py-0.5 text-xs font-bold text-white ${color}`}>{label}</span>
            <h1 className="mt-1 text-2xl font-extrabold">{m.title}</h1>
            <p className="text-sm text-neutral-500">{when(m.starts_at, m.ends_at)} · organização: {m.organizer?.name}</p>
            {m.article && <p className="text-sm">Matéria: <b>{m.article.title}</b></p>}
          </div>
          <div className="flex flex-wrap gap-2">
            {m.meet_url && m.phase !== 'ended' && <button className="btn-primary" onClick={() => join.join(m.id)}><Video size={18} /> {m.phase === 'live' ? 'Entrar no Google Meet' : 'Abrir sala do Meet'}</button>}
            {m.meet_url && <button className={btn} onClick={() => void navigator.clipboard?.writeText(m.meet_url!)}><Copy size={14} /> Copiar link</button>}
            {m.google_event_link && <a className={btn} href={m.google_event_link} target="_blank" rel="noopener noreferrer"><ExternalLink size={14} /> Google Agenda</a>}
            {m.can_edit && <button className={btn} onClick={() => setEditing(!editing)}>Editar</button>}
            {m.can_edit && <button className={btn} onClick={() => { if (window.confirm('Cancelar a reunião? Os convidados recebem o aviso pelo Google Agenda.')) cancel.mutate() }}>Cancelar</button>}
          </div>
        </div>
        {m.my_response && m.status !== 'canceled' && (
          <div className="flex flex-wrap items-center gap-2 text-sm">
            <span>Você vai?</span>
            {(['yes', 'maybe', 'no'] as const).map((r) => <button key={r} className={`chip ${m.my_response === r ? 'chip-active' : ''}`} onClick={() => respond.mutate(r)}>{RESP[r]}</button>)}
          </div>
        )}
        {err && <p role="alert" className="text-sm text-alert">{err.message}</p>}
      </header>
      {editing && <MeetingForm instant={false} edit={m} onClose={() => setEditing(false)} />}

      <div className="grid gap-4 xl:grid-cols-[1fr_320px]">
        <div className="space-y-4">
          {m.agenda && <section className="surface p-4"><h2 className="mb-2 font-bold">Pauta</h2><Markdown source={m.agenda} className="text-base" /></section>}
          <Notes m={m} onSaved={refresh} />
          <Tasks m={m} people={people.data?.data ?? []} everyone={everyone} onChange={refresh} />
        </div>
        <aside className="surface space-y-2 p-4 text-sm">
          <h2 className="font-bold">Participantes ({m.participants.length + 1})</h2>
          <ul className="space-y-1">
            <li><b>{m.organizer?.name}</b> <span className="text-xs text-neutral-500">· organização</span></li>
            {m.participants.map((p, i) => (
              <li key={i} className="flex justify-between gap-2"><span>{p.user?.name}{p.joined && <span title="Entrou pelo painel"> ✓</span>}</span><span className="text-xs text-neutral-500">{RESP[p.response]}</span></li>
            ))}
          </ul>
          {m.meet_code && <p className="pt-2 text-xs text-neutral-500">Código do Meet: <span className="font-mono">{m.meet_code}</span></p>}
        </aside>
      </div>
    </div>
  )
}

/** Ata com salvamento automático e controle de versão (avisa se outra pessoa salvou antes). */
function Notes({ m, onSaved }: { m: Detail; onSaved: () => void }) {
  const [text, setText] = useState(m.notes ?? '')
  const [version, setVersion] = useState(m.notes_version)
  const [dirty, setDirty] = useState(false)
  const [status, setStatus] = useState<string | null>(null)
  const [preview, setPreview] = useState(false)
  const timer = useRef<ReturnType<typeof setTimeout> | null>(null)
  useEffect(() => { if (!dirty) { setText(m.notes ?? ''); setVersion(m.notes_version) } }, [m.notes, m.notes_version, dirty])

  const save = useMutation({
    mutationFn: (t: string) => api<{ data: { notes_version: number } }>(`/admin/meetings/${m.id}/notes`, { method: 'PUT', body: { notes: t, version } }),
    onSuccess: (r) => { setVersion(r.data.notes_version); setDirty(false); setStatus(`Salvo às ${new Date().toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' })}`); onSaved() },
    onError: (e: ApiError) => setStatus(e.message),
  })
  const change = (t: string) => {
    setText(t); setDirty(true); setStatus('Editando…')
    if (timer.current) clearTimeout(timer.current)
    timer.current = setTimeout(() => save.mutate(t), 2500)
  }
  const summary = useMutation({ mutationFn: () => api<{ data: { summary: string; decisions: string[]; tasks: { text: string; owner: string; due: string | null }[] } }>(`/admin/meetings/${m.id}/summary`, { method: 'POST' }), onSuccess: onSaved })

  return (
    <section className="surface space-y-2 p-4">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h2 className="font-bold">Ata</h2>
        <div className="flex items-center gap-2 text-xs text-neutral-500">
          <span>{status}</span>
          <button className={btn} onClick={() => setPreview(!preview)}>{preview ? 'Editar' : 'Ver formatada'}</button>
          <button className={btn} disabled={text.trim().length < 40 || dirty || summary.isPending} onClick={() => summary.mutate()} title="Usa o seu assistente Gemini"><Sparkles size={14} /> {summary.isPending ? 'Resumindo…' : 'Resumir com Gemini'}</button>
        </div>
      </div>
      {preview
        ? <div className="min-h-48 rounded-xl border border-black/10 p-3 dark:border-white/10"><Markdown source={text || '_Ata vazia._'} className="text-base" /></div>
        : <textarea className="field min-h-64 py-2 font-mono text-sm" placeholder={'Anote decisões, responsáveis e prazos.\n- Decidido: …\n- Fulana apura a nota da Secretaria até sexta'} value={text} onChange={(e) => change(e.target.value)} onBlur={() => dirty && save.mutate(text)} />}
      {summary.error && <p role="alert" className="text-sm text-alert">{(summary.error as ApiError).message}</p>}
      {(summary.data || m.summary) && (
        <div className="rounded-xl bg-mist p-3 text-sm dark:bg-neutral-800">
          <p className="mb-1 flex items-center gap-1 font-semibold"><Sparkles size={14} /> Resumo (revise antes de compartilhar)</p>
          <Markdown source={summary.data ? `${summary.data.data.summary}\n\n${summary.data.data.decisions.map((d) => `- ${d}`).join('\n')}` : (m.summary ?? '')} className="text-sm" />
          {summary.data && summary.data.data.tasks.length > 0 && <SuggestedTasks meetingId={m.id} tasks={summary.data.data.tasks} onAdded={onSaved} />}
        </div>
      )}
    </section>
  )
}

function SuggestedTasks({ meetingId, tasks, onAdded }: { meetingId: number; tasks: { text: string; owner: string; due: string | null }[]; onAdded: () => void }) {
  const [added, setAdded] = useState<number[]>([])
  const add = useMutation({
    mutationFn: ({ i }: { i: number }) => api(`/admin/meetings/${meetingId}/tasks`, { method: 'POST', body: { text: tasks[i].owner ? `${tasks[i].text} (${tasks[i].owner})` : tasks[i].text, due_on: tasks[i].due } }),
    onSuccess: (_r, v) => { setAdded((a) => [...a, v.i]); onAdded() },
  })
  return (
    <div className="mt-2 space-y-1">
      <p className="font-semibold">Tarefas sugeridas</p>
      {tasks.map((t, i) => (
        <div key={i} className="flex items-center justify-between gap-2">
          <span>{t.text}{t.owner && <span className="text-neutral-500"> · {t.owner}</span>}{t.due && <span className="text-neutral-500"> · até {new Date(t.due + 'T12:00').toLocaleDateString('pt-BR')}</span>}</span>
          <button className={btn} disabled={added.includes(i)} onClick={() => add.mutate({ i })}>{added.includes(i) ? 'Adicionada' : 'Adicionar'}</button>
        </div>
      ))}
    </div>
  )
}

function Tasks({ m, people, everyone, onChange }: { m: Detail; people: Person[]; everyone: Person[]; onChange: () => void }) {
  const [f, setF] = useState({ text: '', assignee_id: '' as number | '', due_on: '' })
  const add = useMutation({ mutationFn: () => api(`/admin/meetings/${m.id}/tasks`, { method: 'POST', body: { text: f.text, assignee_id: f.assignee_id || null, due_on: f.due_on || null } }), onSuccess: () => { setF({ text: '', assignee_id: '', due_on: '' }); onChange() } })
  const toggle = useMutation({ mutationFn: (t: Task) => api(`/admin/meetings/tasks/${t.id}`, { method: 'PATCH', body: { done: !t.done } }), onSuccess: onChange })
  const remove = useMutation({ mutationFn: (t: Task) => api(`/admin/meetings/tasks/${t.id}`, { method: 'DELETE' }), onSuccess: onChange })
  const options = [...new Map([...everyone, ...people].map((p) => [p.id, p])).values()]

  return (
    <section className="surface space-y-2 p-4 text-sm">
      <h2 className="font-bold">Tarefas</h2>
      <ul className="space-y-1">
        {m.tasks.length === 0 && <li className="text-neutral-500">Nenhuma tarefa ainda.</li>}
        {m.tasks.map((t) => (
          <li key={t.id} className="flex items-center gap-2">
            <button aria-label={t.done ? 'Marcar como pendente' : 'Marcar como feita'} onClick={() => toggle.mutate(t)}>{t.done ? <CheckSquare size={18} className="text-live" /> : <Square size={18} />}</button>
            <span className={`flex-1 ${t.done ? 'text-neutral-400 line-through' : ''}`}>{t.text}{t.assignee && <b> · {t.assignee.name}</b>}{t.due_on && <span className="text-neutral-500"> · até {new Date(t.due_on + 'T12:00').toLocaleDateString('pt-BR')}</span>}</span>
            <button aria-label="Excluir tarefa" onClick={() => remove.mutate(t)}><Trash2 size={14} /></button>
          </li>
        ))}
      </ul>
      <form onSubmit={(e: FormEvent) => { e.preventDefault(); add.mutate() }} className="grid gap-2 sm:grid-cols-[1fr_160px_150px_auto]">
        <input className="field min-h-10" required maxLength={300} placeholder="Nova tarefa" value={f.text} onChange={(e) => setF({ ...f, text: e.target.value })} />
        <select className="field min-h-10" value={f.assignee_id} onChange={(e) => setF({ ...f, assignee_id: e.target.value ? Number(e.target.value) : '' })} aria-label="Responsável">
          <option value="">Responsável</option>{options.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
        </select>
        <input className="field min-h-10" type="date" value={f.due_on} onChange={(e) => setF({ ...f, due_on: e.target.value })} aria-label="Prazo" />
        <button className="btn-primary min-h-10 px-3" disabled={add.isPending} aria-label="Adicionar tarefa"><Plus size={16} /></button>
      </form>
    </section>
  )
}

/** Aviso fixo no topo do painel quando uma reunião da pessoa está começando ou em andamento. */
export function MeetingBanner() {
  const q = useQuery({ queryKey: ['meetings-soon'], queryFn: () => api<{ data: Card[] }>('/admin/meetings/soon'), refetchInterval: 60_000, retry: false })
  const [hidden, setHidden] = useState<number[]>([])
  const m = q.data?.data.find((x) => !hidden.includes(x.id))
  const join = useJoin()
  if (!m) return null
  const mins = Math.round((new Date(m.starts_at).getTime() - Date.now()) / 60000)
  return (
    <div role="status" className="mb-4 flex flex-wrap items-center gap-3 rounded-xl bg-ink p-3 text-sm text-paper">
      <Video className="text-brand" size={18} />
      <span className="flex-1"><b>{m.title}</b> · {mins > 0 ? `começa em ${mins} min` : 'acontecendo agora'}</span>
      <Link to={`/admin/reunioes/${m.id}`} className="underline">Pauta e ata</Link>
      {m.has_meet && <button className="btn-primary min-h-9 px-3" onClick={() => join.join(m.id)}>Entrar</button>}
      <button aria-label="Fechar aviso" onClick={() => setHidden((h) => [...h, m.id])}><X size={16} /></button>
    </div>
  )
}

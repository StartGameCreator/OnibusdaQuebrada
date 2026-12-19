import { useEffect, useMemo, useState, type FormEvent, type ReactNode } from 'react'
import { Link, useNavigate, useParams, useSearchParams } from 'react-router'
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Ban, Bell, CalendarPlus, Car, Check, ChevronRight, ExternalLink, Flag, MapPin, Megaphone, Newspaper, Pencil, Plus, Share2, Ticket, Trash2, TriangleAlert, Users } from 'lucide-react'
import { api, API_URL } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { Gallery } from '@/components/Gallery'
import { LocationMap } from '@/components/LocationMap'
import { PinPicker } from '@/components/PinPicker'
import { PhotoUploader } from '@/components/PhotoUploader'
import { EventCard, fullDate, tz } from '@/components/EventCard'
import { ago, useCatalog } from '@/lib'
import { LoginPage } from './InfoPages'
import type { EventCard as E, EventDetail, FeedItem, MyEvent } from '@/types'

const UPDATE_LABEL: Record<string, string> = { info: 'Novidade', changed: 'Mudança', cancelled: 'Cancelado' }
const STATUS_LABEL: Record<string, [string, string]> = { pending: ['Em análise', 'bg-amber-200'], published: ['Publicado', 'bg-[#0aac23] text-white'], rejected: ['Recusado', 'bg-red-200'], cancelled: ['Cancelado', 'bg-neutral-300'] }

function Hero({ children }: { children?: ReactNode }) {
  return (
    <section className="bg-ink text-paper">
      <div className="mx-auto flex max-w-7xl flex-wrap items-end gap-4 px-3 py-8 sm:px-4">
        <div className="mr-auto">
          <p className="text-xs font-extrabold uppercase tracking-[0.2em] text-brand">Carangos da Quebrada</p>
          <h1 className="text-4xl font-black tracking-tight sm:text-5xl">Agenda dos Antigos</h1>
          <p className="mt-1 max-w-xl text-neutral-300">Encontros, exposições, passeios e feiras de carros e motos antigos no DF e Entorno. Marque “Vou” e receba as novidades do organizador.</p>
        </div>
        {children}
      </div>
    </section>
  )
}

/** /antigos — agenda por data e aba de novidades (feed). */
export function AgendaPage() {
  const c = useCatalog()
  const [params, setParams] = useSearchParams()
  const tab = params.get('aba') === 'novidades' ? 'feed' : 'agenda'
  const when = params.get('when') ?? 'upcoming'
  const qs = useMemo(() => { const p = new URLSearchParams(params); p.delete('aba'); if (!p.get('when')) p.set('when', 'upcoming'); return p.toString() }, [params])
  const agenda = useQuery({ queryKey: ['events', qs], queryFn: () => api<{ data: E[]; meta: { page: number; last_page: number; total: number } }>(`/carangos/events?${qs}`), placeholderData: keepPreviousData, enabled: tab === 'agenda' })
  const feed = useQuery({ queryKey: ['events-feed'], queryFn: () => api<{ data: FeedItem[] }>('/carangos/events/feed'), enabled: tab === 'feed' })
  useEffect(() => { document.title = 'Agenda dos Antigos: encontros de carros antigos no DF | Carangos da Quebrada' }, [])
  const set = (k: string, v: string | null) => { const p = new URLSearchParams(params); if (v) p.set(k, v); else p.delete(k); p.delete('page'); setParams(p) }
  // Agrupa por mês ("dezembro de 2026")
  const groups = useMemo(() => {
    const m = new Map<string, E[]>()
    for (const e of agenda.data?.data ?? []) {
      const k = new Date(e.starts_at).toLocaleDateString('pt-BR', { month: 'long', year: 'numeric', timeZone: tz })
      m.set(k, [...(m.get(k) ?? []), e])
    }
    return [...m.entries()]
  }, [agenda.data])
  const tabCls = (on: boolean) => `inline-flex min-h-11 items-center gap-2 rounded-t-xl px-4 font-extrabold ${on ? 'bg-mist text-ink' : 'text-paper hover:bg-white/10'}`

  return (
    <div>
      <Hero><Link to="/antigos/divulgar" className="btn-primary"><Megaphone size={18} /> Divulgar evento</Link></Hero>
      <div className="bg-ink"><div className="mx-auto flex max-w-7xl gap-1 px-3 sm:px-4">
        <button onClick={() => set('aba', null)} aria-pressed={tab === 'agenda'} className={tabCls(tab === 'agenda')}><CalendarPlus size={18} /> Agenda</button>
        <button onClick={() => set('aba', 'novidades')} aria-pressed={tab === 'feed'} className={tabCls(tab === 'feed')}><Newspaper size={18} /> Novidades</button>
      </div></div>

      <div className="mx-auto max-w-7xl px-3 py-5 sm:px-4">
        {tab === 'agenda' ? (
          <>
            <div className="mb-4 flex flex-wrap items-center gap-2">
              {c && Object.entries(c.event_when).map(([k, v]) => <button key={k} onClick={() => set('when', k === 'upcoming' ? null : k)} aria-pressed={when === k} className={`chip ${when === k ? 'chip-active' : ''}`}>{v}</button>)}
              <select value={params.get('municipality_id') ?? ''} onChange={(e) => set('municipality_id', e.target.value || null)} className="field min-h-9 w-auto py-0 text-sm" aria-label="Cidade"><option value="">DF e Entorno</option>{c?.municipalities.map((m) => <option key={m.id} value={m.id}>{m.name} - {m.uf}</option>)}</select>
              <select value={params.get('theme') ?? ''} onChange={(e) => set('theme', e.target.value || null)} className="field min-h-9 w-auto py-0 text-sm" aria-label="Tema"><option value="">Todos os temas</option>{c && Object.entries(c.event_themes).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select>
              <select value={params.get('kind') ?? ''} onChange={(e) => set('kind', e.target.value || null)} className="field min-h-9 w-auto py-0 text-sm" aria-label="Tipo"><option value="">Todos os tipos</option>{c && Object.entries(c.event_kinds).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select>
              <label className="flex items-center gap-2 text-sm"><input type="checkbox" className="size-4 accent-ink" checked={params.get('free') === '1'} onChange={(e) => set('free', e.target.checked ? '1' : null)} /> Só grátis</label>
            </div>
            {agenda.isLoading && <p className="text-neutral-500">Carregando…</p>}
            {!agenda.isLoading && groups.length === 0 && <div className="rounded-3xl bg-white p-10 text-center"><p className="text-lg font-bold">Nenhum evento por aqui ainda.</p><p className="text-neutral-600">Organiza encontro de antigos? Divulgue de graça.</p><Link to="/antigos/divulgar" className="btn-dark mt-4"><Plus size={18} /> Divulgar evento</Link></div>}
            <div className={`space-y-8 ${agenda.isFetching && !agenda.isLoading ? 'opacity-60' : ''}`}>
              {groups.map(([month, list]) => (
                <section key={month}>
                  <h2 className="mb-3 text-xl font-black capitalize">{month}</h2>
                  <div className="grid gap-3 lg:grid-cols-2">{list.map((e) => <EventCard key={e.id} e={e} />)}</div>
                </section>
              ))}
            </div>
            {agenda.data && agenda.data.meta.last_page > agenda.data.meta.page && <div className="mt-6 text-center"><button onClick={() => set('page', String(agenda.data!.meta.page + 1))} className="btn-ghost border border-neutral-300 bg-white">Mais eventos</button></div>}
          </>
        ) : (
          <ol className="mx-auto max-w-2xl space-y-4" aria-label="Novidades da agenda">
            {feed.isLoading && <p className="text-neutral-500">Carregando…</p>}
            {feed.data?.data.length === 0 && <p className="rounded-2xl bg-white p-6">Sem novidades por enquanto.</p>}
            {feed.data?.data.map((it) => (
              <li key={`${it.type}-${it.update?.id ?? it.event.id}`} className="space-y-2">
                <p className="flex items-center gap-2 text-xs font-bold text-neutral-500">
                  {it.type === 'event' ? <><Megaphone size={14} /> Evento novo na agenda</> : <><Bell size={14} /> {UPDATE_LABEL[it.update!.kind]} de {it.event.organizer}</>} · {ago(it.at)}
                </p>
                {it.update && <p className={`rounded-2xl p-3 text-sm ${it.update.kind === 'cancelled' ? 'bg-red-50 text-red-900' : it.update.kind === 'changed' ? 'bg-amber-50 text-amber-950' : 'bg-white'}`}>{it.update.body}</p>}
                <EventCard e={it.event} />
              </li>
            ))}
          </ol>
        )}
      </div>
    </div>
  )
}

/** /antigos/evento/:slugId */
export function EventPage() {
  const { slugId = '' } = useParams()
  const id = Number(slugId.split('-').pop())
  const token = useAuthStore((s) => s.token)
  const navigate = useNavigate()
  const c = useCatalog()
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['event', id, !!token], queryFn: () => api<{ data: EventDetail }>(`/carangos/events/${id}`), enabled: id > 0, retry: false })
  const e = q.data?.data
  const [exhibit, setExhibit] = useState(false)
  useEffect(() => { if (e) { setExhibit(e.exhibiting); document.title = `${e.title} | Agenda dos Antigos` } }, [e])
  const rsvp = useMutation({ mutationFn: (going: boolean) => api(`/carangos/me/events/${id}/rsvp`, { method: 'POST', body: { going, exhibiting: exhibit } }), onSuccess: () => { void qc.invalidateQueries({ queryKey: ['event', id] }); void qc.invalidateQueries({ queryKey: ['going'] }) } })
  const [reporting, setReporting] = useState(false)
  const [reason, setReason] = useState('fake')
  const report = useMutation({ mutationFn: () => api(`/carangos/events/${id}/report`, { method: 'POST', body: { reason } }) })

  if (q.isLoading) return <div className="mx-auto max-w-5xl animate-pulse px-4 py-6"><div className="h-80 rounded-2xl bg-white" /></div>
  if (q.error || !e) return <div className="py-16 text-center"><h1 className="text-3xl font-black">Evento não encontrado</h1><Link to="/antigos" className="btn-dark mt-6">Ver a agenda</Link></div>
  const off = e.status === 'cancelled'
  const going = () => { if (!token) { navigate('/entrar?volta=' + encodeURIComponent(location.pathname)); return } rsvp.mutate(!e.going) }
  const share = () => { if (navigator.share) void navigator.share({ title: e.title, url: location.href }).catch(() => {}); else void navigator.clipboard?.writeText(location.href) }
  const maps = e.lat !== null && e.lng !== null ? `https://www.google.com/maps/search/?api=1&query=${e.lat},${e.lng}` : `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(`${e.venue}, ${e.address ?? ''}, ${e.municipality}`)}`

  return (
    <div className="mx-auto max-w-6xl px-3 py-4 sm:px-4 sm:py-6">
      <nav aria-label="Caminho" className="mb-3 flex items-center gap-1 text-sm text-neutral-500"><Link to="/antigos" className="hover:underline">Agenda dos Antigos</Link><ChevronRight size={14} /><span>{e.kind_label}</span></nav>
      {e.mine && <p className="mb-3 flex flex-wrap items-center justify-between gap-2 rounded-xl bg-ink p-3 text-paper">Você divulgou este evento{e.status === 'pending' && ' (em análise: só você vê)'}. <Link to={`/antigos/divulgar/${e.id}`} className="inline-flex items-center gap-1 font-bold text-brand underline"><Pencil size={14} /> Gerenciar</Link></p>}
      {off && <p role="alert" className="mb-3 flex items-start gap-2 rounded-xl bg-[#dc3c3d] p-4 font-bold text-white"><Ban className="shrink-0" /> Evento cancelado. {e.cancel_reason}</p>}
      <div className="grid gap-6 lg:grid-cols-[1fr_360px]">
        <div className="min-w-0 space-y-6">
          {e.photos.length > 0 && <Gallery photos={e.photos} title={e.title} />}
          <header>
            <p className="text-xs font-extrabold uppercase tracking-widest text-neutral-500">{e.kind_label}</p>
            <h1 className={`text-3xl font-black leading-tight sm:text-4xl ${off ? 'line-through' : ''}`}>{e.title}</h1>
            <p className="mt-2 text-lg text-neutral-700">{e.summary}</p>
            {e.themes.length > 0 && <p className="mt-3 flex flex-wrap gap-1.5">{e.themes.map((t) => <Link key={t.key} to={`/antigos?theme=${t.key}`} className="chip">{t.label}</Link>)}</p>}
          </header>
          {e.updates.length > 0 && (
            <section className="rounded-2xl bg-white p-5 ring-1 ring-black/5">
              <h2 className="mb-3 flex items-center gap-2 text-lg font-black"><Bell size={18} /> Novidades do organizador</h2>
              <ol className="space-y-3 border-l-2 border-brand pl-4">{e.updates.map((u) => <li key={u.id}><p className="text-xs font-bold text-neutral-500">{UPDATE_LABEL[u.kind]} · {new Date(u.created_at).toLocaleString('pt-BR', { timeZone: tz })}</p><p className={u.kind === 'cancelled' ? 'font-bold text-red-800' : ''}>{u.body}</p></li>)}</ol>
            </section>
          )}
          <section className="rounded-2xl bg-white p-5 ring-1 ring-black/5">
            <h2 className="mb-2 text-lg font-black">Sobre o evento</h2>
            <p className="whitespace-pre-line leading-relaxed">{e.body}</p>
          </section>
          {e.lat !== null && e.lng !== null && (
            <section className="rounded-2xl bg-white p-5 ring-1 ring-black/5">
              <h2 className="mb-1 flex items-center gap-2 text-lg font-black"><MapPin /> Onde</h2>
              <p className="mb-3 text-sm text-neutral-600">{e.venue}{e.address && `, ${e.address}`} · {e.region || e.municipality}</p>
              <LocationMap point={{ lat: e.lat, lng: e.lng, exact: true }} />
            </section>
          )}
        </div>

        <aside className="space-y-4 lg:sticky lg:top-32 lg:self-start">
          <div className="space-y-3 rounded-2xl bg-white p-5 ring-1 ring-black/5">
            <p className="text-sm font-bold capitalize">{fullDate(e.starts_at)}</p>
            {e.ends_at && <p className="-mt-2 text-sm text-neutral-600">até {new Date(e.ends_at).toLocaleString('pt-BR', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit', timeZone: tz })}</p>}
            <p className="flex items-start gap-2 text-sm"><MapPin size={16} className="mt-0.5 shrink-0" /><span><b>{e.venue}</b>{e.address && <><br />{e.address}</>}<br />{e.region ? `${e.region}, ` : ''}{e.municipality} - {e.uf}</span></p>
            <p className="flex items-start gap-2 text-sm"><Ticket size={16} className="mt-0.5 shrink-0" />{e.free ? 'Entrada grátis' : 'Entrada paga'}{e.entry_info && ` · ${e.entry_info}`}</p>
            {e.exhibitors_welcome && <p className="flex items-start gap-2 text-sm"><Car size={16} className="mt-0.5 shrink-0" />Aceita expositores: leve seu antigo</p>}
            <p className="flex items-center gap-2 text-sm"><Users size={16} />{e.going_count} pessoa(s) vão</p>
            {!off && !e.past && (
              <>
                {e.exhibitors_welcome && <label className="flex items-center gap-2 text-sm"><input type="checkbox" className="size-4 accent-ink" checked={exhibit} onChange={(x) => setExhibit(x.target.checked)} /> Vou levar meu antigo para expor</label>}
                <button onClick={going} disabled={rsvp.isPending} aria-pressed={e.going} className={`w-full ${e.going ? 'btn-dark' : 'btn-primary'}`}>{e.going ? <><Check size={18} /> Eu vou (toque para desmarcar)</> : 'Vou!'}</button>
                {e.going && exhibit !== e.exhibiting && <button onClick={() => rsvp.mutate(true)} className="w-full text-sm font-bold underline">Atualizar: {exhibit ? 'vou expor' : 'não vou expor'}</button>}
                <p className="text-xs text-neutral-500">Quem marca “Vou” recebe aviso se mudar data, local ou se cancelar.</p>
                {rsvp.error && <p role="alert" className="text-sm text-red-700">{(rsvp.error as Error).message}</p>}
              </>
            )}
            <div className="grid grid-cols-2 gap-2">
              <a href={`${API_URL}/carangos/events/${e.id}/ics`} className="btn-ghost min-h-10 border border-neutral-300 px-2 text-sm"><CalendarPlus size={16} /> Salvar na agenda</a>
              <a href={maps} target="_blank" rel="noopener noreferrer" className="btn-ghost min-h-10 border border-neutral-300 px-2 text-sm"><MapPin size={16} /> Como chegar</a>
              <button onClick={share} className="btn-ghost col-span-2 min-h-10 border border-neutral-300 px-2 text-sm"><Share2 size={16} /> Compartilhar</button>
            </div>
          </div>
          <div className="rounded-2xl bg-white p-5 text-sm ring-1 ring-black/5">
            <p className="text-xs font-bold uppercase tracking-widest text-neutral-500">Organização</p>
            <p className="text-lg font-black">{e.organizer}</p>
            {e.organizer_url && <a href={e.organizer_url} target="_blank" rel="noopener noreferrer nofollow" className="mt-1 inline-flex items-center gap-1 font-bold underline">Site ou perfil oficial <ExternalLink size={14} /></a>}
            <p className="mt-2 text-xs text-neutral-500">Informações do organizador. Confira no perfil oficial antes de sair de casa.</p>
          </div>
          <div className="rounded-2xl bg-ink p-4 text-sm text-paper"><p className="flex items-center gap-2 font-black text-brand"><TriangleAlert size={16} /> Encontro é na paz</p><p className="mt-1 text-neutral-300">Racha, "pega" e manobra na rua são crime e não são divulgados aqui. Se vir isso, denuncie.</p></div>
          <div className="text-center">
            {!reporting ? <button onClick={() => setReporting(true)} className="inline-flex items-center gap-1 text-sm text-neutral-500 underline"><Flag size={14} /> Denunciar evento</button> : report.isSuccess ? <p className="text-sm">Obrigado. A moderação vai analisar.</p> : (
              <form onSubmit={(x) => { x.preventDefault(); report.mutate() }} className="space-y-2 rounded-2xl bg-white p-4 text-left ring-1 ring-black/5">
                <select value={reason} onChange={(x) => setReason(x.target.value)} className="field" aria-label="Motivo">{c && Object.entries(c.event_report_reasons).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select>
                <button className="btn-danger w-full" disabled={report.isPending}>Enviar denúncia</button>
              </form>
            )}
          </div>
        </aside>
      </div>
      {e.more.length > 0 && <section className="mt-10"><h2 className="mb-3 text-2xl font-black">Próximos na agenda</h2><div className="grid gap-3 lg:grid-cols-2">{e.more.map((x) => <EventCard key={x.id} e={x} />)}</div></section>}
    </div>
  )
}

/** Datas no formato do <input type="datetime-local"> no fuso de Brasília. */
const toLocalInput = (iso: string | null) => {
  if (!iso) return ''
  const p = new Intl.DateTimeFormat('sv-SE', { timeZone: tz, year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit' }).format(new Date(iso))
  return p.replace(' ', 'T')
}

/** /antigos/divulgar e /antigos/divulgar/:id — divulgar e gerenciar evento (atualizações, cancelamento). */
export function EventEditorPage() {
  const { id } = useParams()
  const eid = id ? Number(id) : null
  const token = useAuthStore((s) => s.token)
  const navigate = useNavigate()
  const qc = useQueryClient()
  const c = useCatalog()
  const q = useQuery({ queryKey: ['myevent', eid], queryFn: () => api<{ data: MyEvent }>(`/carangos/me/events/${eid}`), enabled: !!eid && !!token, refetchInterval: (x) => (x.state.data?.data.photos.some((p) => p.status === 'processing') ? 2000 : false) })
  const m = q.data?.data
  const [f, setF] = useState({ kind: 'meetup', title: '', summary: '', body: '', themes: [] as string[], starts: '', ends: '', venue: '', address: '', municipality_id: '', region: '', free: true, entry_info: '', exhibitors_welcome: true, organizer: '', organizer_url: '', accept: false })
  const [pin, setPin] = useState<{ lat: number; lng: number } | null>(null)
  const [news, setNews] = useState('')
  const [cancelWhy, setCancelWhy] = useState('')
  useEffect(() => {
    if (!m) return
    setF({ kind: m.kind, title: m.title, summary: m.summary, body: m.body, themes: m.themes, starts: toLocalInput(m.starts_at), ends: toLocalInput(m.ends_at), venue: m.venue, address: m.address ?? '', municipality_id: String(m.municipality_id), region: m.administrative_region_id ? String(m.administrative_region_id) : '', free: m.free, entry_info: m.entry_info ?? '', exhibitors_welcome: m.exhibitors_welcome, organizer: m.organizer, organizer_url: m.organizer_url ?? '', accept: true })
    setPin(m.lat !== null && m.lng !== null ? { lat: m.lat, lng: m.lng } : null)
  }, [m?.id]) // eslint-disable-line react-hooks/exhaustive-deps
  const regions = useMemo(() => c?.regions.filter((r) => String(r.municipality_id) === f.municipality_id) ?? [], [c, f.municipality_id])
  const muni = c?.municipalities.find((x) => String(x.id) === f.municipality_id)
  const refresh = () => { void qc.invalidateQueries({ queryKey: ['myevent'] }); void qc.invalidateQueries({ queryKey: ['myevents'] }) }
  // datetime-local é hora de Brasília: envia com o fuso explícito
  const withTz = (v: string) => (v ? `${v}:00-03:00` : null)
  const body = () => ({ kind: f.kind, title: f.title, summary: f.summary, body: f.body, themes: f.themes, starts_at: withTz(f.starts), ends_at: withTz(f.ends), venue: f.venue, address: f.address || null, municipality_id: Number(f.municipality_id), administrative_region_id: f.region ? Number(f.region) : null, lat: pin?.lat ?? null, lng: pin?.lng ?? null, free: f.free, entry_info: f.entry_info || null, exhibitors_welcome: f.exhibitors_welcome, organizer: f.organizer, organizer_url: f.organizer_url || null, accept_terms: f.accept })
  const save = useMutation({ mutationFn: () => (eid ? api<{ data: MyEvent }>(`/carangos/me/events/${eid}`, { method: 'PATCH', body: body() }) : api<{ data: MyEvent }>('/carangos/me/events', { method: 'POST', body: body() })), onSuccess: (r) => { refresh(); if (!eid) navigate(`/antigos/divulgar/${r.data.id}#fotos`, { replace: true }) } })
  const post = useMutation({ mutationFn: () => api(`/carangos/me/events/${eid}/updates`, { method: 'POST', body: { body: news } }), onSuccess: () => { setNews(''); refresh() } })
  const cancel = useMutation({ mutationFn: () => api(`/carangos/me/events/${eid}/cancel`, { method: 'POST', body: { reason: cancelWhy } }), onSuccess: refresh })
  useEffect(() => { document.title = `${eid ? 'Gerenciar' : 'Divulgar'} evento | Agenda dos Antigos` }, [eid])
  if (!token) return <LoginPage />
  const box = 'space-y-4 rounded-3xl bg-white p-5 ring-1 ring-black/5'
  const locked = m?.status === 'cancelled'

  return (
    <div className="mx-auto max-w-3xl space-y-5 px-3 py-6 sm:px-4">
      <h1 className="text-3xl font-black">{eid ? 'Gerenciar evento' : 'Divulgar evento de antigos'}</h1>
      {m && <p className="flex flex-wrap items-center gap-2 text-sm"><span className={`rounded px-2 py-0.5 text-xs font-bold ${STATUS_LABEL[m.status][1]}`}>{STATUS_LABEL[m.status][0]}</span>{m.status !== 'rejected' && <Link to={m.url_path} className="underline">ver página</Link>}<span>{m.going_count} vão · {m.exhibitors_count} vão expor · {m.views} visualizações</span></p>}
      {m?.status === 'rejected' && m.rejection_reason && <p className="rounded-xl bg-red-50 p-3 text-sm text-red-800">Recusado: {m.rejection_reason}. Corrija e salve para mandar de novo.</p>}
      {!eid && <p className="text-neutral-600">É de graça. A moderação confere antes de publicar. Depois, você posta novidades e quem marcou “Vou” recebe o aviso.</p>}

      {m?.status === 'published' && (
        <section className={box}>
          <h2 className="text-lg font-black">Postar novidade</h2>
          <textarea maxLength={1000} rows={3} value={news} onChange={(x) => setNews(x.target.value)} placeholder="Ex.: Confirmado food truck e sorteio de miniaturas! Expositores, cheguem até as 8h." className="field min-h-20 py-2" aria-label="Novidade" />
          <button onClick={() => post.mutate()} disabled={news.trim().length < 5 || post.isPending} className="btn-dark"><Bell size={18} /> Publicar e avisar quem vai</button>
          {post.error && <p role="alert" className="text-sm text-red-700">{(post.error as Error).message}</p>}
          {m.updates.length > 0 && <ol className="space-y-1 text-sm">{m.updates.map((u) => <li key={u.id} className="rounded-lg bg-mist p-2"><b>{UPDATE_LABEL[u.kind]}</b> · {ago(u.created_at)}: {u.body}</li>)}</ol>}
        </section>
      )}

      <form onSubmit={(x: FormEvent) => { x.preventDefault(); save.mutate() }} className="space-y-5">
        <fieldset disabled={locked} className="space-y-5">
          <section className={box}>
            <h2 className="text-lg font-black">O evento</h2>
            <div className="flex flex-wrap gap-1.5">{c && Object.entries(c.event_kinds).map(([k, v]) => <button type="button" key={k} onClick={() => setF({ ...f, kind: k })} aria-pressed={f.kind === k} className={`chip ${f.kind === k ? 'chip-active' : ''}`}>{v}</button>)}</div>
            <label className="block text-sm font-semibold">Nome do evento<input required minLength={8} maxLength={120} value={f.title} onChange={(x) => setF({ ...f, title: x.target.value })} placeholder="Ex.: 5º Encontro de Fuscas da Ceilândia" className="field mt-1" /></label>
            <label className="block text-sm font-semibold">Chamada (aparece no feed)<input required minLength={20} maxLength={280} value={f.summary} onChange={(x) => setF({ ...f, summary: x.target.value })} className="field mt-1" /></label>
            <label className="block text-sm font-semibold">Detalhes<textarea required minLength={20} maxLength={5000} rows={6} value={f.body} onChange={(x) => setF({ ...f, body: x.target.value })} placeholder="Programação, regras para expositores, estacionamento, comida, atrações…" className="field mt-1 min-h-32 py-2" /></label>
            {c && <fieldset><legend className="mb-1 text-sm font-semibold">Temas</legend><div className="flex flex-wrap gap-1.5">{Object.entries(c.event_themes).map(([k, v]) => <button type="button" key={k} onClick={() => setF({ ...f, themes: f.themes.includes(k) ? f.themes.filter((t) => t !== k) : [...f.themes, k] })} aria-pressed={f.themes.includes(k)} className={`chip ${f.themes.includes(k) ? 'chip-active' : ''}`}>{v}</button>)}</div></fieldset>}
          </section>
          <section className={box}>
            <h2 className="text-lg font-black">Quando e onde</h2>
            <div className="grid gap-3 sm:grid-cols-2">
              <label className="text-sm font-semibold">Começa<input required type="datetime-local" value={f.starts} onChange={(x) => setF({ ...f, starts: x.target.value })} className="field mt-1" /></label>
              <label className="text-sm font-semibold">Termina (opcional)<input type="datetime-local" value={f.ends} onChange={(x) => setF({ ...f, ends: x.target.value })} className="field mt-1" /></label>
              <label className="text-sm font-semibold">Lugar<input required minLength={3} maxLength={120} value={f.venue} onChange={(x) => setF({ ...f, venue: x.target.value })} placeholder="Ex.: Estacionamento do Taguaparque" className="field mt-1" /></label>
              <label className="text-sm font-semibold">Endereço<input maxLength={160} value={f.address} onChange={(x) => setF({ ...f, address: x.target.value })} className="field mt-1" /></label>
              <label className="text-sm font-semibold">Cidade<select required value={f.municipality_id} onChange={(x) => setF({ ...f, municipality_id: x.target.value, region: '' })} className="field mt-1"><option value="">Escolha</option>{c?.municipalities.map((x) => <option key={x.id} value={x.id}>{x.name} - {x.uf}</option>)}</select></label>
              {regions.length > 0 && <label className="text-sm font-semibold">Região<select value={f.region} onChange={(x) => setF({ ...f, region: x.target.value })} className="field mt-1"><option value="">Escolha</option>{regions.map((r) => <option key={r.id} value={r.id}>{r.name}</option>)}</select></label>}
            </div>
            <p className="text-sm text-neutral-600">Marque o ponto no mapa (o lugar do evento é público e aparece exato). Mudar data ou local depois vira aviso automático para quem marcou “Vou”.</p>
            <PinPicker value={pin} center={muni?.center_lat ? [Number(muni.center_lng), Number(muni.center_lat)] : null} onChange={setPin} />
          </section>
          <section className={box}>
            <h2 className="text-lg font-black">Entrada e organização</h2>
            <div className="flex flex-wrap gap-4 text-sm">
              <label className="flex items-center gap-2"><input type="checkbox" className="size-4 accent-ink" checked={f.free} onChange={(x) => setF({ ...f, free: x.target.checked })} /> Entrada grátis para o público</label>
              <label className="flex items-center gap-2"><input type="checkbox" className="size-4 accent-ink" checked={f.exhibitors_welcome} onChange={(x) => setF({ ...f, exhibitors_welcome: x.target.checked })} /> Aceita expositores</label>
            </div>
            <label className="block text-sm font-semibold">Valores e observações da entrada (opcional)<input maxLength={120} value={f.entry_info} onChange={(x) => setF({ ...f, entry_info: x.target.value })} placeholder="Ex.: 1 kg de alimento; expositor não paga" className="field mt-1" /></label>
            <div className="grid gap-3 sm:grid-cols-2">
              <label className="text-sm font-semibold">Organizador<input required minLength={2} maxLength={80} value={f.organizer} onChange={(x) => setF({ ...f, organizer: x.target.value })} placeholder="Ex.: Clube do Fusca DF" className="field mt-1" /></label>
              <label className="text-sm font-semibold">Site ou perfil oficial (https://)<input type="url" maxLength={255} value={f.organizer_url} onChange={(x) => setF({ ...f, organizer_url: x.target.value })} placeholder="https://instagram.com/…" className="field mt-1" /></label>
            </div>
            {!eid && <label className="flex items-start gap-2 text-sm"><input type="checkbox" required checked={f.accept} onChange={(x) => setF({ ...f, accept: x.target.checked })} className="mt-0.5 size-4 accent-ink" /> O evento é real, legal (sem racha ou manobra em via pública) e eu posso divulgá-lo.</label>}
          </section>
        </fieldset>
        {save.error && <p role="alert" className="rounded-xl bg-red-50 p-3 text-sm text-red-800">{(save.error as Error).message}</p>}
        {save.isSuccess && eid && <p className="rounded bg-[#0aac23]/10 p-3 text-sm font-semibold">Salvo.{save.data?.data.status === 'pending' && ' O texto mudou: o evento volta para a conferência da moderação.'}</p>}
        {!locked && <button className="btn-dark" disabled={save.isPending}>{eid ? 'Salvar alterações' : 'Enviar para a agenda'}</button>}
      </form>

      {eid && m && !locked && (
        <section id="fotos" className={box}>
          <h2 className="text-lg font-black">Cartaz e fotos</h2>
          <PhotoUploader base={`/carangos/me/events/${eid}`} queryKey={['myevent', eid]} photos={m.photos} hint="Até 8 imagens (JPG, PNG ou WebP, mínimo 400 px no menor lado). A primeira é a capa: use o cartaz ou uma foto de uma edição anterior." />
        </section>
      )}
      {eid && m && ['pending', 'published'].includes(m.status) && (
        <section className="space-y-3 rounded-3xl border-2 border-red-200 bg-white p-5">
          <h2 className="text-lg font-black text-red-800">Cancelar evento</h2>
          <p className="text-sm">O evento continua na agenda com o aviso de cancelado, e quem marcou “Vou” recebe o aviso.</p>
          <input maxLength={255} value={cancelWhy} onChange={(x) => setCancelWhy(x.target.value)} placeholder="Motivo (ex.: previsão de chuva forte)" className="field" aria-label="Motivo do cancelamento" />
          <button onClick={() => { if (confirm('Cancelar o evento? Isso não pode ser desfeito.')) cancel.mutate() }} disabled={cancelWhy.trim().length < 5 || cancel.isPending} className="btn-danger"><Ban size={18} /> Cancelar evento</button>
          {cancel.error && <p role="alert" className="text-sm text-red-700">{(cancel.error as Error).message}</p>}
        </section>
      )}
    </div>
  )
}

/** /painel/eventos — eventos que divulguei e eventos em que marquei "Vou". */
export function MyEventsPage() {
  const token = useAuthStore((s) => s.token)
  const qc = useQueryClient()
  const mine = useQuery({ queryKey: ['myevents'], queryFn: () => api<{ data: MyEvent[] }>('/carangos/me/events'), enabled: !!token })
  const going = useQuery({ queryKey: ['going'], queryFn: () => api<{ data: E[] }>('/carangos/me/events/going'), enabled: !!token })
  const del = useMutation({ mutationFn: (id: number) => api(`/carangos/me/events/${id}`, { method: 'DELETE' }), onSuccess: () => void qc.invalidateQueries({ queryKey: ['myevents'] }) })
  useEffect(() => { document.title = 'Meus eventos | Carangos da Quebrada' }, [])
  if (!token) return <LoginPage />
  return (
    <div className="mx-auto max-w-5xl space-y-8 px-3 py-6 sm:px-4">
      <div className="flex flex-wrap items-center gap-3"><h1 className="mr-auto text-3xl font-black">Meus eventos</h1><Link to="/antigos/divulgar" className="btn-primary"><Plus size={18} /> Divulgar evento</Link></div>
      <section>
        <h2 className="mb-3 text-xl font-black">Eu vou</h2>
        {going.data?.data.length === 0 && <p className="text-neutral-600">Você ainda não marcou “Vou” em nenhum evento. <Link to="/antigos" className="font-bold underline">Ver a agenda</Link></p>}
        <div className="grid gap-3 lg:grid-cols-2">{going.data?.data.map((e) => <EventCard key={e.id} e={e} compact />)}</div>
      </section>
      <section>
        <h2 className="mb-3 text-xl font-black">Que eu divulguei</h2>
        {del.error && <p role="alert" className="mb-2 rounded bg-red-50 p-2 text-sm text-red-800">{(del.error as Error).message}</p>}
        {mine.data?.data.length === 0 && <p className="text-neutral-600">Nenhum evento divulgado.</p>}
        <ul className="space-y-3">
          {mine.data?.data.map((e) => (
            <li key={e.id} className="flex flex-wrap items-center gap-3 rounded-2xl bg-white p-3 ring-1 ring-black/5">
              <div className="min-w-0 flex-1">
                <p className="flex flex-wrap items-center gap-2"><span className={`rounded px-2 py-0.5 text-xs font-bold ${STATUS_LABEL[e.status][1]}`}>{STATUS_LABEL[e.status][0]}</span><b className="truncate">{e.title}</b></p>
                <p className="text-sm capitalize text-neutral-600">{fullDate(e.starts_at)} · {e.venue}</p>
                <p className="text-xs text-neutral-500">{e.going_count} vão · {e.exhibitors_count} vão expor{e.rejection_reason && e.status === 'rejected' && <span className="text-red-700"> · Recusado: {e.rejection_reason}</span>}</p>
              </div>
              <Link to={`/antigos/divulgar/${e.id}`} className="btn-ghost min-h-10 border border-neutral-300 px-3 text-sm"><Pencil size={16} /> Gerenciar</Link>
              {['pending', 'rejected'].includes(e.status) && <button onClick={() => { if (confirm('Apagar este evento?')) del.mutate(e.id) }} className="btn-ghost min-h-10 px-3 text-sm text-red-700" aria-label="Apagar"><Trash2 size={16} /></button>}
            </li>
          ))}
        </ul>
      </section>
    </div>
  )
}

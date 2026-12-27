import { useEffect, useRef, useState, type FormEvent, type ReactNode } from 'react'
import { Link, useNavigate, useParams } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowLeft, BadgeCheck, CalendarClock, Check, CheckCircle2, ClipboardList, ImagePlus, Loader2, MapPin, MessagesSquare, Send, Star, ThumbsUp, X } from 'lucide-react'
import { api } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { Avatar, Empty, ErrorNote, LicenseBadge, LoginHint, ReportButton, Stars, VerifiedBadge } from '@/components/Bits'
import { Photo } from '@/components/Photo'
import { ProCard } from '@/components/ProCard'
import { UploadButton } from '@/components/Upload'
import { ago, brl, responseTime, useCatalog, useMe, when } from '@/lib'
import type { Lead, Message, Order, ProCard as P, Quote, ThreadItem } from '@/types'

const STATUS: Record<string, [string, string]> = {
  open: ['Recebendo propostas', 'bg-brand'], closed: ['Fechado', 'bg-neutral-200'], hired: ['Contratado', 'bg-[#e6f4ea] text-ok'], expired: ['Expirado', 'bg-neutral-200'], cancelled: ['Cancelado', 'bg-neutral-200'], removed: ['Removido pela moderação', 'bg-red-100 text-red-800'],
}

function Gate({ children, text }: { children: ReactNode; text: string }) {
  const token = useAuthStore((s) => s.token)
  return token ? <>{children}</> : <div className="px-4 py-16"><LoginHint text={text} /></div>
}

export function MyRequestsPage() {
  const q = useQuery({ queryKey: ['my-requests'], queryFn: () => api<{ data: Lead[] }>('/profissionais/requests'), refetchInterval: 30_000 })
  useEffect(() => { document.title = 'Meus pedidos | Profissionais da Quebrada' }, [])
  return (
    <Gate text="Entre para ver seus pedidos e propostas.">
      <div className="mx-auto max-w-4xl px-4 py-8">
        <div className="mb-5 flex flex-wrap items-center justify-between gap-3"><h1 className="text-3xl font-black tracking-tight">Meus pedidos</h1><Link to="/pedir" className="btn-primary"><Send size={18} /> Novo pedido</Link></div>
        <nav className="mb-4 flex flex-wrap gap-2 text-sm font-bold"><span className="chip chip-active">Pedidos de orçamento</span><Link to="/meus-servicos" className="chip">Serviços contratados</Link><Link to="/favoritos" className="chip">Favoritos</Link></nav>
        {q.data?.data.length === 0 && <Empty title="Você ainda não pediu orçamento."><Link to="/pedir" className="btn-dark mt-3">Pedir orçamento grátis</Link></Empty>}
        <ul className="space-y-3">{q.data?.data.map((r) => (
          <li key={r.id}><Link to={`/meus-pedidos/${r.id}`} className="block rounded-3xl bg-white p-4 shadow-[var(--shadow-fluent)] hover:-translate-y-0.5">
            <div className="flex flex-wrap items-center gap-2"><span className={`rounded-full px-2 py-0.5 text-xs font-bold ${STATUS[r.status]?.[1] ?? ''}`}>{STATUS[r.status]?.[0] ?? r.status}</span><span className="text-xs text-neutral-500">{r.category} · {ago(r.created_at)}</span>{(r.new_quotes ?? 0) > 0 && <span className="rounded-full bg-[#dc3c3d] px-2 py-0.5 text-xs font-bold text-white">{r.new_quotes} nova{r.new_quotes === 1 ? '' : 's'}</span>}</div>
            <p className="mt-1 text-lg font-black">{r.title}</p>
            <p className="text-sm text-neutral-600">{r.quotes_count} de {r.max_quotes} proposta{r.max_quotes === 1 ? '' : 's'}{r.notified ? ` · ${r.notified} profissiona${r.notified === 1 ? 'l avisado' : 'is avisados'}` : ''}</p>
          </Link></li>
        ))}</ul>
      </div>
    </Gate>
  )
}

type QuoteRow = Quote & { pro: P; thread_id: number | null }

function AcceptDialog({ q, onClose }: { q: QuoteRow; onClose: () => void }) {
  const navigate = useNavigate()
  const [address, setAddress] = useState('')
  const accept = useMutation({ mutationFn: () => api(`/profissionais/quotes/${q.id}/accept`, { method: 'POST', body: { address: address || null } }), onSuccess: () => navigate(q.thread_id ? `/mensagens/${q.thread_id}` : '/meus-servicos') })
  return (
    <div role="dialog" aria-modal="true" aria-label="Contratar" className="fixed inset-0 z-[70] grid place-items-center bg-black/50 p-4" onClick={onClose}>
      <div className="w-full max-w-md rounded-3xl bg-white p-5" onClick={(e) => e.stopPropagation()}>
        <h2 className="text-xl font-black">Contratar {q.pro.name}?</h2>
        <p className="mt-1 text-sm text-neutral-600">O pedido fecha para novas propostas e as outras são recusadas. Vocês combinam dia, hora e pagamento pela conversa.</p>
        <label className="mt-3 block"><span className="label">Endereço do serviço (opcional)</span><input value={address} onChange={(e) => setAddress(e.target.value)} maxLength={300} className="field" placeholder="Só o profissional contratado vê" /></label>
        <ErrorNote error={accept.error} />
        <div className="mt-4 flex gap-2"><button onClick={onClose} className="btn-ghost flex-1 border border-black/10">Voltar</button><button onClick={() => accept.mutate()} disabled={accept.isPending} className="btn-dark flex-1"><Check size={18} /> Contratar</button></div>
      </div>
    </div>
  )
}

export function RequestDetailPage() {
  const { id } = useParams()
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['request', id], queryFn: () => api<{ data: Lead & { quotes: QuoteRow[]; hired_quote_id: number | null; order_id: number | null } }>(`/profissionais/requests/${id}`), refetchInterval: 20_000 })
  const r = q.data?.data
  const [accepting, setAccepting] = useState<QuoteRow | null>(null)
  const close = useMutation({ mutationFn: (cancel: boolean) => api(`/profissionais/requests/${id}/close`, { method: 'POST', body: { cancel } }), onSuccess: () => qc.invalidateQueries({ queryKey: ['request', id] }) })
  const decline = useMutation({ mutationFn: (qid: number) => api(`/profissionais/quotes/${qid}/decline`, { method: 'POST' }), onSuccess: () => qc.invalidateQueries({ queryKey: ['request', id] }) })
  const [sort, setSort] = useState<'recent' | 'price' | 'rating'>('recent')
  const quotes = [...(r?.quotes ?? [])].sort((a, b) => sort === 'price' ? (a.price_cents ?? Infinity) - (b.price_cents ?? Infinity) : sort === 'rating' ? b.pro.rating - a.pro.rating : a.id - b.id)
  return (
    <Gate text="Entre para ver o pedido.">
      <div className="mx-auto max-w-5xl px-4 py-8">
        <Link to="/meus-pedidos" className="mb-3 inline-flex items-center gap-1 text-sm font-bold"><ArrowLeft size={16} /> Meus pedidos</Link>
        {!r ? <div className="h-40 animate-pulse rounded-3xl bg-white" /> : <>
          <section className="rounded-3xl bg-white p-5 shadow-[var(--shadow-fluent)]">
            <div className="flex flex-wrap items-center gap-2"><span className={`rounded-full px-2 py-0.5 text-xs font-bold ${STATUS[r.status]?.[1] ?? ''}`}>{STATUS[r.status]?.[0]}</span><span className="text-sm text-neutral-500">{r.category} · {r.urgency_label}</span></div>
            <h1 className="mt-1 text-2xl font-black">{r.title}</h1>
            <p className="mt-2 whitespace-pre-line text-neutral-700">{r.description}</p>
            {Object.keys(r.answers).length > 0 && <dl className="mt-2 flex flex-wrap gap-x-4 text-sm">{Object.entries(r.answers).map(([k, v]) => <div key={k}><dt className="inline text-neutral-500">{k}: </dt><dd className="inline font-semibold">{v}</dd></div>)}</dl>}
            <p className="mt-2 flex items-center gap-1 text-sm text-neutral-600"><MapPin size={14} /> {[r.neighborhood, r.region, r.municipality && `${r.municipality} - ${r.uf}`].filter(Boolean).join(', ')}</p>
            {r.photos.length > 0 && <div className="mt-3 flex gap-2 overflow-x-auto">{r.photos.map((ph) => <Photo key={ph.id} photo={ph} sizes="120px" className="size-28 shrink-0 rounded-xl" />)}</div>}
            <div className="mt-4 flex flex-wrap gap-2">
              {r.status === 'open' && <UploadButton url={`/profissionais/requests/${r.id}/photos`} multiple onDone={() => void qc.invalidateQueries({ queryKey: ['request', id] })}><ImagePlus size={16} /> Adicionar fotos</UploadButton>}
              {r.status === 'open' && <button onClick={() => close.mutate(false)} className="btn-ghost border border-black/10">Parar de receber propostas</button>}
              {r.status === 'open' && <button onClick={() => { if (confirm('Cancelar este pedido?')) close.mutate(true) }} className="btn-ghost text-alert">Cancelar pedido</button>}
              {r.order_id && <Link to="/meus-servicos" className="btn-dark">Ver serviço contratado</Link>}
            </div>
          </section>

          <section className="mt-6">
            <div className="mb-3 flex flex-wrap items-center justify-between gap-3">
              <h2 className="text-2xl font-black">Propostas ({r.quotes.length} de {r.max_quotes})</h2>
              {r.quotes.length > 1 && <label className="text-sm">Ordenar: <select value={sort} onChange={(e) => setSort(e.target.value as typeof sort)} className="ml-1 rounded-lg border border-black/10 px-2 py-1"><option value="recent">Chegada</option><option value="price">Menor preço</option><option value="rating">Melhor avaliado</option></select></label>}
            </div>
            {r.quotes.length === 0 && <Empty title={r.status === 'open' ? 'Esperando as primeiras propostas.' : 'Nenhuma proposta.'}>{r.status === 'open' && <p>Avisamos os profissionais da região. Você recebe um aviso aqui quando alguém responder.</p>}</Empty>}
            <div className="grid gap-3 md:grid-cols-2">{quotes.map((x) => (
              <article key={x.id} className={`flex flex-col rounded-3xl bg-white p-5 shadow-[var(--shadow-fluent)] ${x.status === 'accepted' ? 'ring-2 ring-ok' : x.status === 'declined' || x.status === 'withdrawn' ? 'opacity-60' : ''}`}>
                <Link to={x.pro.url_path} className="flex items-center gap-3"><Avatar photo={x.pro.avatar} name={x.pro.name} size={52} className="size-[52px]" /><span className="min-w-0"><span className="block truncate font-black hover:underline">{x.pro.name}</span><span className="flex flex-wrap items-center gap-2 text-sm">{x.pro.reviews > 0 ? <><Stars value={x.pro.rating} size="text-sm" /><span className="text-neutral-500">({x.pro.reviews})</span></> : <span className="text-xs text-neutral-500">Novo por aqui</span>}{x.pro.jobs_done > 0 && <span className="text-neutral-500">{x.pro.jobs_done} feitos</span>}</span></span></Link>
                <div className="mt-2 flex flex-wrap gap-1.5">{x.pro.verified && <VerifiedBadge compact />}{x.pro.licensed.map((c) => <LicenseBadge key={c} council={c} />)}</div>
                <p className="mt-3 text-2xl font-black">{x.price_cents ? brl(x.price_cents) : x.price_label}<span className="ml-1 text-sm font-semibold text-neutral-500">{x.price_cents ? x.price_label.toLowerCase() : ''}</span></p>
                <p className="text-xs text-neutral-500">{[x.available_from && `pode começar ${new Date(`${x.available_from}T12:00:00`).toLocaleDateString('pt-BR')}`, x.duration_days && `leva ~${x.duration_days} dia(s)`, x.response_minutes != null && `respondeu em ${responseTime(x.response_minutes)}`].filter(Boolean).join(' · ')}</p>
                <p className="mt-2 flex-1 whitespace-pre-line text-sm">{x.message}</p>
                <div className="mt-4 flex flex-wrap gap-2">
                  {x.status === 'accepted' ? <span className="inline-flex items-center gap-1 font-bold text-ok"><CheckCircle2 size={18} /> Contratado</span> : ['sent', 'viewed'].includes(x.status) && ['open', 'closed'].includes(r.status) ? <>
                    <button onClick={() => setAccepting(x)} className="btn-primary min-h-10 flex-1"><Check size={16} /> Contratar</button>
                    {x.thread_id && <Link to={`/mensagens/${x.thread_id}`} className="btn-dark min-h-10"><MessagesSquare size={16} /> Conversar</Link>}
                    <button onClick={() => decline.mutate(x.id)} className="btn-ghost min-h-10 border border-black/10" aria-label="Recusar proposta"><X size={16} /></button>
                  </> : <span className="text-sm text-neutral-500">{x.status === 'declined' ? 'Recusada' : x.status === 'withdrawn' ? 'Retirada pelo profissional' : ''}</span>}
                </div>
                <div className="mt-2"><ReportButton type="quote" id={x.id} small /></div>
              </article>
            ))}</div>
          </section>
          <p className="mt-6 rounded-2xl bg-[#fff8d6] p-4 text-sm"><b>Dica:</b> desconfie de quem pede pagamento, taxa ou "sinal" adiantado por Pix antes de começar. Combine o pagamento por etapa e peça recibo.</p>
        </>}
        {accepting && <AcceptDialog q={accepting} onClose={() => setAccepting(null)} />}
      </div>
    </Gate>
  )
}

function ReviewForm({ o, onDone }: { o: Order; onDone: () => void }) {
  const c = useCatalog()
  const [rating, setRating] = useState(0)
  const [crit, setCrit] = useState<Record<string, number>>({})
  const [comment, setComment] = useState('')
  const [again, setAgain] = useState(true)
  const send = useMutation({ mutationFn: () => api(`/profissionais/orders/${o.id}/review`, { method: 'POST', body: { rating, criteria: crit, comment: comment || null, would_hire_again: again } }), onSuccess: onDone })
  const StarPick = ({ v, on, size = 30, label }: { v: number; on: (n: number) => void; size?: number; label: string }) => (
    <span role="radiogroup" aria-label={label} className="inline-flex">{[1, 2, 3, 4, 5].map((n) => <button type="button" key={n} role="radio" aria-checked={v === n} aria-label={`${n} estrela${n > 1 ? 's' : ''}`} onClick={() => on(n)} style={{ fontSize: size }} className={`leading-none ${n <= v ? 'text-star' : 'text-neutral-300'}`}>★</button>)}</span>
  )
  return (
    <form onSubmit={(e: FormEvent) => { e.preventDefault(); send.mutate() }} className="mt-3 space-y-3 rounded-2xl bg-mist p-4">
      <p className="font-black">Como foi o serviço?</p>
      <StarPick v={rating} on={setRating} label="Nota geral" />
      {rating > 0 && c && <div className="grid gap-1 sm:grid-cols-2">{(Object.entries(c.criteria) as [string, string][]).map(([k, l]) => <div key={k} className="flex items-center justify-between gap-2 text-sm"><span>{l}</span><StarPick v={crit[k] ?? 0} on={(n) => setCrit({ ...crit, [k]: n })} size={20} label={l} /></div>)}</div>}
      <textarea value={comment} onChange={(e) => setComment(e.target.value)} maxLength={2000} rows={3} placeholder="Conte como foi: pontualidade, capricho, preço, limpeza…" className="field min-h-20 py-2" aria-label="Comentário" />
      <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={again} onChange={(e) => setAgain(e.target.checked)} className="size-4 accent-ink" /> <ThumbsUp size={14} /> Contrataria de novo</label>
      <ErrorNote error={send.error} />
      <button disabled={!rating || send.isPending} className="btn-dark"><Star size={16} /> Publicar avaliação</button>
    </form>
  )
}

export function MyOrdersPage() {
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['my-orders'], queryFn: () => api<{ data: Order[] }>('/profissionais/orders') })
  const act = useMutation({ mutationFn: ({ id, action, reason }: { id: number; action: string; reason?: string }) => api(`/profissionais/orders/${id}/${action}`, { method: 'POST', body: { reason } }), onSuccess: () => qc.invalidateQueries({ queryKey: ['my-orders'] }) })
  const [reviewing, setReviewing] = useState<number | null>(null)
  useEffect(() => { document.title = 'Serviços contratados | Profissionais da Quebrada' }, [])
  return (
    <Gate text="Entre para ver seus serviços contratados.">
      <div className="mx-auto max-w-4xl px-4 py-8">
        <h1 className="mb-5 text-3xl font-black tracking-tight">Serviços contratados</h1>
        <nav className="mb-4 flex flex-wrap gap-2 text-sm font-bold"><Link to="/meus-pedidos" className="chip">Pedidos de orçamento</Link><span className="chip chip-active">Serviços contratados</span><Link to="/favoritos" className="chip">Favoritos</Link></nav>
        <ErrorNote error={act.error} />
        {q.data?.data.length === 0 && <Empty title="Nenhum serviço contratado ainda."><Link to="/buscar" className="btn-dark mt-3">Encontrar profissionais</Link></Empty>}
        <ul className="space-y-3">{q.data?.data.map((o) => (
          <li key={o.id} className="rounded-3xl bg-white p-4 shadow-[var(--shadow-fluent)]">
            <div className="flex flex-wrap items-start gap-3">
              {o.pro && <Link to={o.pro.url_path}><Avatar photo={o.pro.avatar} name={o.pro.name} size={48} className="size-12" /></Link>}
              <div className="min-w-0 flex-1">
                <p className="text-xs font-bold uppercase tracking-wide text-neutral-500">{o.status_label}</p>
                <p className="text-lg font-black">{o.title}</p>
                <p className="text-sm text-neutral-600">{o.pro?.name}{o.price_cents ? ` · ${brl(o.price_cents)}` : ''}{o.starts_at ? ` · ${when(o.starts_at)}` : ''}</p>
                {o.pro_done && o.status === 'accepted' && <p className="mt-1 rounded-lg bg-[#fff8d6] p-2 text-sm">O profissional marcou como feito. Confirme se está tudo certo.</p>}
              </div>
              <div className="flex flex-wrap gap-2">
                {o.thread_id && <Link to={`/mensagens/${o.thread_id}`} className="btn-ghost min-h-10 border border-black/10"><MessagesSquare size={16} /> Conversa</Link>}
                {o.status === 'accepted' && <button onClick={() => act.mutate({ id: o.id, action: 'done' })} className="btn-primary min-h-10"><CheckCircle2 size={16} /> Serviço feito</button>}
                {['requested', 'accepted'].includes(o.status) && <button onClick={() => { const reason = prompt('Motivo do cancelamento (opcional)') ?? undefined; act.mutate({ id: o.id, action: 'cancel', reason }) }} className="btn-ghost min-h-10 text-alert">Cancelar</button>}
                {o.status === 'done' && !o.reviewed && reviewing !== o.id && <button onClick={() => setReviewing(o.id)} className="btn-dark min-h-10"><Star size={16} /> Avaliar</button>}
                {o.status === 'done' && o.reviewed && <span className="inline-flex items-center gap-1 text-sm font-bold text-ok"><BadgeCheck size={16} /> Avaliado</span>}
              </div>
            </div>
            {reviewing === o.id && <ReviewForm o={o} onDone={() => { setReviewing(null); void qc.invalidateQueries({ queryKey: ['my-orders'] }) }} />}
          </li>
        ))}</ul>
      </div>
    </Gate>
  )
}

export function FavoritesPage() {
  const q = useQuery({ queryKey: ['favorites'], queryFn: () => api<{ data: (P & { available: boolean })[] }>('/profissionais/favorites') })
  useEffect(() => { document.title = 'Favoritos | Profissionais da Quebrada' }, [])
  return (
    <Gate text="Entre para ver seus favoritos.">
      <div className="mx-auto max-w-5xl px-4 py-8">
        <h1 className="mb-5 text-3xl font-black tracking-tight">Favoritos</h1>
        {q.data?.data.length === 0 && <Empty title="Toque no coração de um perfil para guardar aqui." />}
        <div className="grid gap-3 md:grid-cols-2">{q.data?.data.map((p) => <div key={p.id} className={p.available ? '' : 'opacity-50'}><ProCard p={p} /></div>)}</div>
      </div>
    </Gate>
  )
}

/** Caixa de mensagens do marketplace (como cliente e como profissional). */
export function InboxPage() {
  const { id } = useParams()
  const qc = useQueryClient()
  const navigate = useNavigate()
  const me = useMe().data?.data
  const list = useQuery({ queryKey: ['threads'], queryFn: () => api<{ data: ThreadItem[] }>('/profissionais/threads'), refetchInterval: 20_000 })
  const t = useQuery({ queryKey: ['thread', id], queryFn: () => api<{ data: Message[]; meta: { id: number; side: 'client' | 'pro'; subject: string; pro_request_id: number | null; pro_order_id: number | null; with: { name: string; url_path: string | null; avatar: ThreadItem['with']['avatar'] } } }>(`/profissionais/threads/${id}`), enabled: !!id, refetchInterval: 8_000 })
  const [body, setBody] = useState('')
  const end = useRef<HTMLDivElement>(null)
  const send = useMutation({ mutationFn: () => api(`/profissionais/threads/${id}`, { method: 'POST', body: { body } }), onSuccess: () => { setBody(''); void qc.invalidateQueries({ queryKey: ['thread', id] }); void qc.invalidateQueries({ queryKey: ['threads'] }) } })
  useEffect(() => { end.current?.scrollIntoView({ block: 'end' }) }, [t.data?.data.length])
  useEffect(() => { if (t.data) void qc.invalidateQueries({ queryKey: ['pros-me'] }) }, [t.data, qc])
  useEffect(() => { document.title = 'Mensagens | Profissionais da Quebrada' }, [])
  const m = t.data?.meta
  return (
    <Gate text="Entre para ver suas mensagens.">
      <div className="mx-auto grid max-w-6xl gap-4 px-3 py-6 sm:px-4 md:grid-cols-[320px_1fr]">
        <aside className={`${id ? 'hidden md:block' : ''}`}>
          <h1 className="mb-3 text-2xl font-black">Mensagens</h1>
          {list.data?.data.length === 0 && <Empty title="Nenhuma conversa ainda."><p>As conversas começam quando você pede orçamento, contrata ou manda mensagem para um profissional.</p></Empty>}
          <ul className="space-y-1">{list.data?.data.map((x) => (
            <li key={x.id}><Link to={`/mensagens/${x.id}`} className={`flex items-center gap-3 rounded-2xl p-3 ${String(x.id) === id ? 'bg-brand' : 'bg-white hover:bg-white/70'}`}>
              <Avatar photo={x.with.avatar} name={x.with.name} size={44} className="size-11" />
              <span className="min-w-0 flex-1"><span className="flex items-center justify-between gap-2"><span className={`truncate ${x.unread ? 'font-black' : 'font-semibold'}`}>{x.with.name}</span><span className="shrink-0 text-xs text-neutral-500">{ago(x.last_at)}</span></span>
                <span className="block truncate text-xs text-neutral-500">{x.side === 'pro' ? 'Cliente · ' : ''}{x.subject}</span><span className={`block truncate text-sm ${x.unread ? 'font-bold' : 'text-neutral-600'}`}>{x.last}</span></span>
              {x.unread && <span className="size-2.5 shrink-0 rounded-full bg-[#dc3c3d]" aria-label="não lida" />}
            </Link></li>
          ))}</ul>
        </aside>
        {id ? (
          <section className="flex h-[calc(100dvh-11rem)] flex-col overflow-hidden rounded-3xl bg-white shadow-[var(--shadow-fluent)]">
            <header className="flex items-center gap-3 border-b border-black/5 p-3">
              <button onClick={() => navigate('/mensagens')} className="rounded-full p-1.5 hover:bg-black/5 md:hidden" aria-label="Voltar"><ArrowLeft size={20} /></button>
              {m && <><Avatar photo={m.with.avatar} name={m.with.name} size={40} className="size-10" /><span className="min-w-0 flex-1"><span className="block truncate font-black">{m.with.url_path ? <Link to={m.with.url_path} className="hover:underline">{m.with.name}</Link> : m.with.name}</span><span className="block truncate text-xs text-neutral-500">{m.subject}</span></span>
                {m.side === 'client' && m.pro_request_id && <Link to={`/meus-pedidos/${m.pro_request_id}`} className="btn-ghost min-h-9 border border-black/10 text-sm"><ClipboardList size={15} /> Pedido</Link>}
                {m.side === 'pro' && <Link to="/painel/servicos" className="btn-ghost min-h-9 border border-black/10 text-sm"><CalendarClock size={15} /> Serviços</Link>}</>}
            </header>
            <div className="flex-1 space-y-2 overflow-y-auto bg-mist p-3">
              {t.data?.data.map((x) => x.kind === 'system' ? (
                <p key={x.id} className="mx-auto max-w-md whitespace-pre-line rounded-xl bg-white/80 px-3 py-2 text-center text-xs text-neutral-600">{x.body}</p>
              ) : (
                <div key={x.id} className={`group flex ${x.mine ? 'justify-end' : 'justify-start'}`}>
                  <div className={`max-w-[80%] rounded-2xl px-3 py-2 text-[15px] ${x.mine ? 'rounded-br-sm bg-ink text-paper' : 'rounded-bl-sm bg-white'}`}>
                    <p className="whitespace-pre-line break-words">{x.body}</p>
                    <p className={`mt-0.5 text-right text-[10px] ${x.mine ? 'text-neutral-400' : 'text-neutral-500'}`}>{new Date(x.at).toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' })}</p>
                  </div>
                  {!x.mine && <span className="ml-1 self-center opacity-0 group-hover:opacity-100 focus-within:opacity-100"><ReportButton type="message" id={x.id} small /></span>}
                </div>
              ))}
              <div ref={end} />
            </div>
            <form onSubmit={(e: FormEvent) => { e.preventDefault(); if (body.trim()) send.mutate() }} className="border-t border-black/5 p-3">
              <ErrorNote error={send.error} />
              <div className="flex gap-2"><textarea value={body} onChange={(e) => setBody(e.target.value)} onKeyDown={(e) => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); if (body.trim()) send.mutate() } }} rows={1} maxLength={2000} placeholder="Escreva uma mensagem" aria-label="Mensagem" className="field min-h-11 flex-1 resize-none py-2.5" />
                <button disabled={!body.trim() || send.isPending} className="grid size-11 shrink-0 place-items-center rounded-xl bg-ink text-brand" aria-label="Enviar">{send.isPending ? <Loader2 size={18} className="animate-spin" /> : <Send size={18} />}</button></div>
              <p className="mt-1 text-[11px] text-neutral-500">Sem links. Nunca pague taxa ou sinal adiantado para quem você não conhece.{me?.profile && m?.side === 'pro' ? ' Lembre: o cliente avalia depois do serviço.' : ''}</p>
            </form>
          </section>
        ) : <div className="hidden place-items-center rounded-3xl bg-white/60 p-10 text-neutral-500 md:grid"><MessagesSquare size={40} /><p>Escolha uma conversa</p></div>}
      </div>
    </Gate>
  )
}

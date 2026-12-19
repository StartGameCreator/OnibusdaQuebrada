import { useState } from 'react'
import { Link, useParams } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Bell, Camera, MapPin, Star } from 'lucide-react'
import { api, googleLoginUrl } from '@/services/api'
import { ago, brl, longDay } from '@/services/format'
import { useMe } from '@/services/session'
import type { Appointment } from '@/services/types'
import { Empty, ErrorNote, Modal, Spinner } from '@/components/Ui'

export function NeedLogin({ what }: { what: string }) {
  return (
    <section className="mx-auto max-w-md px-4 py-20 text-center">
      <div className="mx-auto mb-5 h-1.5 w-16 pole" aria-hidden />
      <h1 className="display text-4xl font-bold">{what}</h1>
      <p className="mt-2 text-neutral-600">Entre com a sua conta Google da Daquebrada. É a mesma de todos os serviços.</p>
      <a href={googleLoginUrl()} className="btn-brass mt-6">Entrar com Google</a>
    </section>
  )
}

const TONE: Record<string, string> = { confirmed: 'bg-brand text-ink', pending_payment: 'bg-pole text-white', in_service: 'bg-ink text-cream', done: 'bg-neutral-200', cancelled: 'bg-neutral-100 text-neutral-500', no_show: 'bg-neutral-100 text-neutral-500' }

export function MyAppointmentsPage() {
  const { logged } = useMe()
  const qc = useQueryClient()
  const r = useQuery({ queryKey: ['bb-mine'], queryFn: () => api<{ data: Appointment[] }>('/barbeiros/meus-horarios'), enabled: logged })
  const cancel = useMutation({ mutationFn: (id: number) => api(`/barbeiros/meus-horarios/${id}/cancelar`, { method: 'POST' }), onSuccess: () => qc.invalidateQueries({ queryKey: ['bb-mine'] }) })
  const pay = useMutation({ mutationFn: (id: number) => api<{ data: { url: string } }>(`/barbeiros/meus-horarios/${id}/pagar`, { method: 'POST' }), onSuccess: (x) => window.location.assign(x.data.url) })
  const [review, setReview] = useState<Appointment | null>(null)
  if (!logged) return <NeedLogin what="Meus horários" />
  if (r.isLoading) return <Spinner />
  if (r.error) return <div className="mx-auto max-w-3xl px-4 py-10"><ErrorNote error={r.error} /></div>
  const now = new Date().toISOString().slice(0, 16).replace('T', ' ')
  const next = r.data!.data.filter((a) => a.start >= now && ['confirmed', 'pending_payment', 'in_service'].includes(a.status)).reverse()
  const past = r.data!.data.filter((a) => !next.includes(a))
  const Item = ({ a }: { a: Appointment }) => (
    <li className="card flex flex-col gap-3 p-4 sm:flex-row sm:items-center">
      <div className="w-28 shrink-0"><p className="display text-3xl font-bold leading-none">{a.start.slice(11)}</p><p className="text-xs uppercase text-neutral-500">{longDay(a.start.slice(0, 10))}</p></div>
      <div className="min-w-0 flex-1">
        <p className="font-semibold"><Link to={`/b/${a.shop?.slug}`} className="hover:underline">{a.shop?.name}</Link> · {a.barber}</p>
        <p className="text-sm text-neutral-600">{a.services.map((x) => x.name).join(' + ')} · {brl(a.total_cents)}{a.paid_cents > 0 && ` · sinal pago ${brl(a.paid_cents)}`}</p>
        {a.shop?.address && <p className="flex items-center gap-1 text-xs text-neutral-500"><MapPin className="h-3 w-3" />{a.shop.address}</p>}
      </div>
      <div className="flex flex-wrap items-center gap-2">
        <span className={`kicker px-2 py-1 text-[10px] ${TONE[a.status] ?? ''}`}>{a.status_label}</span>
        {a.status === 'pending_payment' && <button type="button" className="btn-brass btn-sm" onClick={() => pay.mutate(a.id)} disabled={pay.isPending}>Pagar sinal</button>}
        {a.can_cancel && <button type="button" className="btn-line btn-sm" onClick={() => { if (confirm('Cancelar este horário?')) cancel.mutate(a.id) }}>Cancelar</button>}
        {a.can_review && <button type="button" className="btn-ink btn-sm" onClick={() => setReview(a)}><Star className="h-3.5 w-3.5" />Avaliar</button>}
        {a.status === 'done' && <Link to={`/feed/novo?atendimento=${a.id}`} className="btn-line btn-sm"><Camera className="h-3.5 w-3.5" />Postar o corte</Link>}
      </div>
    </li>
  )
  return (
    <div className="mx-auto max-w-4xl px-4 py-10">
      <h1 className="display text-5xl font-bold">Meus horários</h1>
      {(cancel.error || pay.error) && <div className="mt-4"><ErrorNote error={cancel.error ?? pay.error} /></div>}
      <h2 className="kicker mt-8 text-neutral-500">Próximos</h2>
      {next.length ? <ul className="mt-3 space-y-2">{next.map((a) => <Item key={a.id} a={a} />)}</ul> : <div className="mt-3"><Empty title="Nenhum horário marcado"><Link to="/barbearias" className="font-semibold underline">Achar uma barbearia</Link></Empty></div>}
      {past.length > 0 && <><h2 className="kicker mt-10 text-neutral-500">Anteriores</h2><ul className="mt-3 space-y-2">{past.map((a) => <Item key={a.id} a={a} />)}</ul></>}
      <ReviewDialog a={review} onClose={() => setReview(null)} />
    </div>
  )
}

function ReviewDialog({ a, onClose }: { a: Appointment | null; onClose: () => void }) {
  const qc = useQueryClient()
  const [rating, setRating] = useState(5)
  const [comment, setComment] = useState('')
  const send = useMutation({ mutationFn: () => api(`/barbeiros/meus-horarios/${a!.id}/avaliar`, { method: 'POST', body: { rating, comment: comment || null } }),
    onSuccess: () => { void qc.invalidateQueries({ queryKey: ['bb-mine'] }); onClose() } })
  return (
    <Modal open={!!a} onClose={onClose} title={`Avaliar ${a?.shop?.name ?? ''}`}>
      <div className="flex justify-center gap-1">{[1, 2, 3, 4, 5].map((i) => <button key={i} type="button" onClick={() => setRating(i)} aria-label={`${i} estrelas`}><Star className={`h-9 w-9 ${i <= rating ? 'fill-brand text-brand' : 'text-neutral-300'}`} /></button>)}</div>
      <textarea value={comment} onChange={(e) => setComment(e.target.value)} rows={4} maxLength={800} placeholder="Como foi o corte e o atendimento?" className="field mt-4" aria-label="Comentário" />
      {send.error && <div className="mt-2"><ErrorNote error={send.error} /></div>}
      <button type="button" className="btn-brass mt-4 w-full" disabled={send.isPending} onClick={() => send.mutate()}>Enviar avaliação</button>
    </Modal>
  )
}

interface Notices { unread: number; data: { id: number; kind: string; title: string; body: string; link: string | null; read: boolean; at: string }[]; shops: { id: number; name: string; slug: string; logo: string | null; offers: boolean }[] }

export function NoticesPage() {
  const { logged } = useMe()
  const qc = useQueryClient()
  const r = useQuery({ queryKey: ['bb-notices'], queryFn: () => api<Notices>('/barbeiros/avisos'), enabled: logged })
  const read = useMutation({ mutationFn: () => api('/barbeiros/avisos/lidos', { method: 'POST', body: {} }), onSuccess: () => qc.invalidateQueries({ queryKey: ['bb-notices'] }) })
  const offers = useMutation({ mutationFn: ([slug, on]: [string, boolean]) => api(`/barbeiros/barbearias/${slug}/seguir`, { method: 'POST', body: { offers: on } }), onSuccess: () => qc.invalidateQueries({ queryKey: ['bb-notices'] }) })
  if (!logged) return <NeedLogin what="Avisos e ofertas" />
  if (r.isLoading) return <Spinner />
  if (r.error) return <div className="mx-auto max-w-3xl px-4 py-10"><ErrorNote error={r.error} /></div>
  const n = r.data!
  return (
    <div className="mx-auto grid max-w-6xl gap-8 px-4 py-10 lg:grid-cols-[1fr_20rem]">
      <div>
        <div className="flex items-end justify-between"><h1 className="display text-5xl font-bold">Avisos</h1>{n.unread > 0 && <button type="button" className="btn-line btn-sm" onClick={() => read.mutate()}>Marcar todos como lidos</button>}</div>
        {n.data.length ? <ul className="mt-6 space-y-2">{n.data.map((x) => (
          <li key={x.id} className={`card flex gap-3 p-4 ${x.read ? '' : 'border-l-4 border-l-brand'}`}>
            <Bell className="mt-0.5 h-4 w-4 shrink-0 text-neutral-400" />
            <div className="min-w-0 flex-1"><p className="font-semibold">{x.title}</p><p className="whitespace-pre-line text-sm text-neutral-700">{x.body}</p>
              <p className="mt-1 text-xs text-neutral-500">{ago(x.at)}{x.link && <> · <Link to={x.link} className="font-semibold text-ink underline">ver</Link></>}</p></div>
            {x.kind === 'offer' && <span className="kicker h-fit bg-brand px-2 py-0.5 text-[10px]">Oferta</span>}
          </li>))}</ul> : <div className="mt-6"><Empty title="Nenhum aviso ainda">Confirmações de horário, chamadas da fila e ofertas das barbearias que você segue aparecem aqui.</Empty></div>}
      </div>
      <aside>
        <h2 className="display text-2xl font-bold">Barbearias que sigo</h2>
        <p className="mt-1 text-sm text-neutral-600">Você escolhe de quem recebe ofertas. Ninguém manda mensagem no seu WhatsApp por aqui.</p>
        <ul className="mt-4 space-y-2">{n.shops.map((s) => (
          <li key={s.id} className="card flex items-center gap-3 p-3">
            {s.logo ? <img src={s.logo} alt="" className="h-10 w-10 object-cover" /> : <span className="h-10 w-10 bg-coal" />}
            <Link to={`/b/${s.slug}`} className="min-w-0 flex-1 truncate font-semibold hover:underline">{s.name}</Link>
            <label className="flex items-center gap-1 text-xs"><input type="checkbox" checked={s.offers} onChange={(e) => offers.mutate([s.slug, e.target.checked])} />Ofertas</label>
          </li>))}
          {!n.shops.length && <li className="text-sm text-neutral-500">Você ainda não segue nenhuma barbearia.</li>}
        </ul>
      </aside>
    </div>
  )
}

export function QueueStatusPage() {
  const { token } = useParams()
  const r = useQuery({ queryKey: ['bb-queue', token], queryFn: () => api<{ data: { shop: { name: string; slug: string }; number: number; status: string; ahead: number; eta_min: number | null; member: string | null } }>(`/barbeiros/fila/${token}`, { auth: false }),
    refetchInterval: 20_000 })
  const leave = useMutation({ mutationFn: () => api(`/barbeiros/fila/${token}/sair`, { method: 'POST', auth: false }), onSuccess: () => r.refetch() })
  if (r.isLoading) return <Spinner />
  if (r.error) return <div className="mx-auto max-w-md px-4 py-16"><ErrorNote error={r.error} /></div>
  const q = r.data!.data
  const msg: Record<string, string> = { waiting: q.ahead === 0 ? 'Você é o próximo!' : `${q.ahead} ${q.ahead === 1 ? 'pessoa' : 'pessoas'} na sua frente`, called: `Sua vez! ${q.member ?? 'O barbeiro'} está te chamando.`,
    in_service: 'Em atendimento. Bom corte!', done: 'Atendimento concluído. Valeu!', left: 'Você saiu da fila.' }
  return (
    <section className="grain min-h-[70dvh] bg-ink px-4 py-16 text-center text-cream">
      <p className="kicker text-brand">{q.shop.name}</p>
      <p className="display mt-6 text-[7rem] font-bold leading-none">{String(q.number).padStart(2, '0')}</p>
      <p className="kicker text-cream/60">sua senha</p>
      <p className={`display mx-auto mt-8 max-w-sm text-3xl font-semibold ${q.status === 'called' ? 'text-brand' : ''}`}>{msg[q.status] ?? q.status}</p>
      {q.status === 'waiting' && q.eta_min != null && <p className="mt-2 text-cream/70">Espera estimada: cerca de {q.eta_min} min</p>}
      <div className="mx-auto mt-8 h-24 w-3 pole-anim" aria-hidden />
      <p className="mt-6 text-xs text-cream/50">Esta página se atualiza sozinha. Deixe aberta ou volte pelo mesmo link.</p>
      {['waiting', 'called'].includes(q.status) && <button type="button" className="btn-line btn-sm mt-6 text-cream" onClick={() => { if (confirm('Sair da fila?')) leave.mutate() }}>Sair da fila</button>}
      <p className="mt-6"><Link to={`/b/${q.shop.slug}`} className="text-sm text-brand underline">Ver a barbearia</Link></p>
    </section>
  )
}

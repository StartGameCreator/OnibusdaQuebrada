import { useEffect, useState } from 'react'
import { Link } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ChevronRight } from 'lucide-react'
import { api } from '@/services/api'
import { longDay, when } from '@/services/format'
import { useMe } from '@/services/session'
import type { MyBooking, Notice, Review } from '@/services/types'
import { ReviewForm, ReviewItem } from '@/components/Reviews'
import { Empty, ErrorNote, Modal, NeedLogin, Spinner } from '@/components/Ui'
import { useSeo } from '@/components/useSeo'
import { StatusPill } from './TrackPage'

interface Account { bookings: MyBooking[]; reviews: Review[]; to_review: { name: string; slug: string }[] }
const path = (link: string | null) => { try { return link ? new URL(link, window.location.origin) : null } catch { return null } }

/** /meus-agendamentos — agendamentos, avisos e avaliações da pessoa. */
export function AccountPage() {
  const { logged } = useMe()
  const qc = useQueryClient()
  const r = useQuery({ queryKey: ['account'], queryFn: () => api<{ data: Account }>('/mecanicos/minha-conta'), enabled: logged })
  const n = useQuery({ queryKey: ['notices'], queryFn: () => api<{ data: Notice[]; meta: { unread: number } }>('/mecanicos/avisos'), enabled: logged })
  const read = useMutation({ mutationFn: () => api('/mecanicos/avisos/lidos', { method: 'POST' }), onSuccess: () => qc.invalidateQueries({ queryKey: ['notices-count'] }) })
  const [rate, setRate] = useState<{ name: string; slug: string; mine?: Review } | null>(null)
  const unread = n.data?.meta.unread ?? 0
  // Abriu a tela, leu os avisos; a marca de "novo" fica até a próxima visita
  useEffect(() => { if (unread) read.mutate() }, [unread])   // eslint-disable-line react-hooks/exhaustive-deps
  useSeo({ title: 'Meus agendamentos | Mecânicos da Quebrada', noindex: true })
  if (!logged) return <NeedLogin title="Meus agendamentos">Entre com a sua conta Google para ver os seus agendamentos e avisos. Se você agendou sem conta, use o link que recebeu ao fazer o pedido.</NeedLogin>
  if (r.isLoading) return <Spinner />
  if (r.error || !r.data) return <div className="wrap max-w-xl py-16"><ErrorNote error={r.error} /></div>
  const { bookings, reviews, to_review } = r.data.data
  const open = bookings.filter((b) => ['pending', 'confirmed', 'in_service'].includes(b.status)).reverse()
  const past = bookings.filter((b) => !open.includes(b))
  const list = (rows: MyBooking[]) => <ul className="mt-3 space-y-2">{rows.map((b) => <li key={b.id}><Link to={`/agendamento/${b.token}`} className="surface flex items-center gap-4 p-4 hover:shadow-lg"><span className="min-w-0 flex-1"><b className="block first-letter:uppercase">{longDay(b.date)}, {b.time}</b><span className="block truncate text-sm text-muted">{b.service} · {b.workshop.name}{b.vehicle && ` · ${b.vehicle}`}</span></span><StatusPill status={b.status} label={b.status_label} /><ChevronRight className="size-5 shrink-0 max-sm:hidden" aria-hidden /></Link></li>)}</ul>
  return (
    <div className="wrap max-w-3xl space-y-10 pb-16 pt-8">
      <h1 className="display text-4xl">Meus agendamentos</h1>
      {to_review.length > 0 && <section className="rounded-2xl bg-brand p-5"><h2 className="display text-xl">Como foi o serviço?</h2><ul className="mt-2 space-y-2">{to_review.map((w) => <li key={w.slug} className="flex flex-wrap items-center justify-between gap-2"><b>{w.name}</b><button type="button" onClick={() => setRate(w)} className="btn-dark btn-sm">Avaliar</button></li>)}</ul></section>}
      {!bookings.length ? <Empty title="Nenhum agendamento ainda"><Link to="/oficinas" className="btn-dark mt-3">Achar uma oficina</Link></Empty> : <>{open.length > 0 && <section><h2 className="display text-2xl">Próximos</h2>{list(open)}</section>}{past.length > 0 && <section><h2 className="display text-2xl">Anteriores</h2>{list(past)}</section>}</>}
      {!!n.data?.data.length && <section><h2 className="display text-2xl">Avisos</h2><ul className="surface mt-3 divide-y divide-line px-5">{n.data.data.map((x) => { const u = path(x.link); const body = <><span className="flex items-center gap-2 font-bold">{!x.read && <span className="size-2.5 rounded-full bg-alert" aria-label="Novo" />}{x.title}</span>{x.body && <span className="block text-sm">{x.body}</span>}<span className="text-xs text-muted">{when(x.at)}</span></>; return <li key={x.id} className="py-4">{u ? <Link to={u.pathname + u.search} className="block hover:underline">{body}</Link> : body}</li> })}</ul></section>}
      {reviews.length > 0 && <section><h2 className="display text-2xl">Minhas avaliações</h2><ul className="mt-1 divide-y divide-line">{reviews.map((x) => <ReviewItem key={x.id} r={{ ...x, author: x.workshop?.name ?? 'Oficina' }}>{x.hidden && <p className="mt-1 text-sm font-semibold text-alert">Fora do ar, em análise pela equipe.</p>}{x.workshop && <button type="button" onClick={() => setRate({ ...x.workshop!, mine: x })} className="mt-1 min-h-10 text-sm font-semibold underline">Editar</button>}</ReviewItem>)}</ul></section>}
      <Modal open={!!rate} onClose={() => setRate(null)} title={`Avaliar ${rate?.name ?? ''}`}>{rate && <ReviewForm slug={rate.slug} mine={rate.mine} onDone={() => setRate(null)} />}</Modal>
    </div>
  )
}

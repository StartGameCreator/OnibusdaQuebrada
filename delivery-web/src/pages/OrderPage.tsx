import { lazy, Suspense, useEffect, useRef, useState } from 'react'
import { Link, useNavigate, useParams, useSearchParams } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Check, Phone, Star } from 'lucide-react'
import { ApiError, api } from '@/services/api'
import { useCart, type CartItem } from '@/services/cart'
import { go, useCatalog } from '@/services/catalog'
import { brl, hour, one, phone, when } from '@/services/format'
import { useLive } from '@/services/live'
import { useMe } from '@/services/session'
import type { Order, Ticket } from '@/services/types'
import type { TrackPoint } from '@/components/Maps'
import { NotFound } from '@/components/NotFound'
import { StarInput } from '@/components/Stars'
import { ErrorNote, Field, Modal, NeedLogin, Spinner, Zap } from '@/components/Ui'
import { useSeo } from '@/components/useSeo'

const TrackMap = lazy(() => import('@/components/Maps').then((m) => ({ default: m.TrackMap })))
const END = ['delivered', 'cancelled', 'refunded']

export const tone = (s: string) => (['cancelled', 'refunded', 'refund_requested'].includes(s) ? 'bg-alert/10 text-alert' : s === 'delivered' ? 'bg-ok/10 text-ok' : 'bg-brand text-ink')

export function useRepeat() {
  const load = useCart((s) => s.load)
  const nav = useNavigate()
  return useMutation({
    mutationFn: (code: string) => api<{ data: { store: { slug: string; name: string }; live: boolean; items: Omit<CartItem, 'key'>[]; gone: string[] } }>(`/delivery/pedidos/${code}/repetir`),
    onSuccess: ({ data }) => { if (!data.live || !data.items.length) throw new Error(data.live ? 'Os itens deste pedido saíram do cardápio.' : 'Esta loja não está mais no ar.'); load(data.store, data.items.map((i) => ({ ...i, note: i.note ?? '' }))); void nav('/sacola') },
  })
}

/** /pedido/{código} — acompanhamento. Atualiza pelo WebSocket e, sem ele, sozinha a cada poucos segundos. */
export function OrderPage() {
  const { code = '' } = useParams()
  const { logged } = useMe()
  const [params, setParams] = useSearchParams()
  const qc = useQueryClient()
  const url = `/delivery/pedidos/${code}`
  const r = useQuery({ queryKey: ['order', code], enabled: logged, queryFn: () => api<{ data: Order }>(url), refetchInterval: (q) => { const s = q.state.data?.data.status; return !s ? 10_000 : END.includes(s) ? false : s === 'on_the_way' ? 8_000 : 12_000 }, refetchOnWindowFocus: true, retry: (n, e) => n < 1 && !(e instanceof ApiError) })
  useLive(['dl.order', 'dl.position'], (_, d) => { if (!d.code || d.code === code) void qc.invalidateQueries({ queryKey: ['order', code] }) })
  const act = useMutation({ mutationFn: (v: { path: string; body?: unknown }) => api<{ data: Order }>(`${url}/${v.path}`, { method: 'POST', body: v.body ?? {} }), onSuccess: (d) => { qc.setQueryData(['order', code], d); void qc.invalidateQueries({ queryKey: ['orders'] }) } })
  const pay = useMutation({ mutationFn: () => api<{ data: { url: string } }>(`${url}/pagar`, { method: 'POST' }), onSuccess: ({ data }) => window.location.assign(data.url) })
  // Voltou do checkout: o servidor pergunta ao Mercado Pago. O que veio no endereço é descartado
  const back = params.has('payment_id') || params.has('collection_id') || params.has('preference_id')
  const asked = useRef(false)
  useEffect(() => { if (back && logged && !asked.current) { asked.current = true; setParams({}, { replace: true }); act.mutate({ path: 'conferir' }) } }, [back, logged])   // eslint-disable-line react-hooks/exhaustive-deps
  const [open, setOpen] = useState<'cancel' | 'refund' | 'review' | 'help' | null>(null)
  const repeat = useRepeat()
  useSeo({ title: `Pedido ${code} | Delivery Food da Quebrada`, noindex: true })
  if (!logged) return <NeedLogin title="Acompanhar pedido">Entre com a mesma conta Google que fez o pedido.</NeedLogin>
  if (r.isLoading) return <Spinner />
  if (r.error instanceof ApiError && r.error.status === 404) return <NotFound />
  if (!r.data) return <div className="wrap max-w-xl py-16"><ErrorNote error={r.error} /></div>
  const o = r.data.data
  const p = o.delivery?.position
  const ended = END.includes(o.status) || o.status === 'refund_requested'
  const points: TrackPoint[] = [...(o.contact.lat != null ? [{ kind: 'store' as const, label: o.store.name, lat: o.contact.lat, lng: o.contact.lng! }] : []), ...(o.address?.lat != null ? [{ kind: 'home' as const, label: 'Sua entrega', lat: o.address.lat, lng: o.address.lng! }] : []), ...(p ? [{ kind: 'courier' as const, label: `${o.delivery?.courier?.name ?? 'Entregador'} às ${hour(p.recorded_at)}`, lat: p.lat, lng: p.lng }] : [])]
  return (
    <div className="wrap max-w-5xl pb-16 pt-8">
      <Link to="/pedidos" className="text-sm text-muted underline">Meus pedidos</Link>
      <div className="mt-1 flex flex-wrap items-center gap-3"><h1 className="display text-3xl sm:text-4xl">{o.status_label}</h1><span className="text-sm text-muted">{o.code} · {when(o.created_at)}</span></div>
      <div className="mt-5 grid gap-5 lg:grid-cols-[1.3fr_1fr] lg:items-start">
        <div className="space-y-5">
          {o.can.pay && <section className="rounded-2xl bg-brand p-5"><h2 className="display text-xl">Falta o pagamento</h2><p className="mt-1">O pedido só chega à loja depois que o Mercado Pago confirma.{o.expires_at && ` Pague até ${hour(o.expires_at)}.`}</p><div className="mt-4 flex flex-wrap gap-2"><button type="button" disabled={pay.isPending} onClick={() => pay.mutate()} className="btn-dark">{pay.isPending ? 'Abrindo…' : `Pagar ${brl(o.total_cents)}`}</button><button type="button" disabled={act.isPending} onClick={() => act.mutate({ path: 'conferir' })} className="btn-line">{act.isPending ? 'Conferindo…' : 'Já paguei, conferir'}</button></div>{pay.error && <div className="mt-3"><ErrorNote error={pay.error} /></div>}</section>}
          {o.confirm_code && <section className="flex flex-wrap items-center justify-between gap-4 rounded-2xl bg-ink p-5 text-paper"><div><h2 className="font-bold">Código do pedido</h2><p className="text-sm text-neutral-300">{o.kind === 'pickup' ? 'Mostre na loja ao retirar.' : 'Diga ao entregador só quando o pedido estiver na sua mão.'}</p></div><b className="text-4xl tracking-[0.2em] text-brand">{o.confirm_code}</b></section>}
          {ended && o.status !== 'delivered' ? <section className="surface p-5"><p><b>{o.status_label}.</b> {o.close_reason}</p>{o.pay_status === 'refunding' && <p className="mt-1 text-sm">A devolução foi pedida ao Mercado Pago. Aparece aqui quando ele confirmar.</p>}{o.status === 'refunded' && <p className="mt-1 text-sm">O Mercado Pago confirmou a devolução. O prazo para o valor aparecer depende do meio de pagamento.</p>}</section>
            : <section className="surface p-5"><h2 className="display text-xl">Andamento</h2>{o.expected_at && o.status !== 'delivered' && <p className="mt-1">Previsão: <b>{hour(o.expected_at)}</b></p>}
              <ol className="mt-4">{o.steps.map((s, i) => <li key={s.key} aria-current={s.current ? 'step' : undefined} className="relative flex gap-4 pb-5 last:pb-0">{i < o.steps.length - 1 && <span className={`absolute left-[13px] top-7 h-full w-0.5 ${o.steps[i + 1]!.done ? 'bg-ink' : 'bg-line'}`} aria-hidden />}<span className={`relative grid size-7 shrink-0 place-items-center rounded-full ${s.current ? 'bg-brand ring-4 ring-brand/40' : s.done ? 'bg-ink text-brand' : 'bg-line'}`}>{s.done && !s.current && <Check className="size-4" strokeWidth={3} aria-hidden />}</span><span className={s.done || s.current ? 'font-bold' : 'text-muted'}>{s.label}{s.at && <span className="ml-2 text-sm font-normal text-muted">{hour(s.at)}</span>}</span></li>)}</ol></section>}
          {o.delivery && !ended && <section className="surface p-5"><h2 className="display text-xl">Entrega</h2>
            <p className="mt-1 text-sm">{o.delivery.courier ? <><b>{o.delivery.courier.name}</b> · {o.delivery.courier.vehicle}{o.delivery.courier.rating != null && ` · nota ${one(o.delivery.courier.rating)}`}</> : o.delivery.operator ? <>Entrega por <b>{o.delivery.operator}</b></> : o.delivery.mode_label}</p>
            {o.delivery.tracking_url && <a href={o.delivery.tracking_url} target="_blank" rel="noopener noreferrer" className="btn-line btn-sm mt-3">Acompanhar em {o.delivery.operator}</a>}
            {o.status === 'on_the_way' && (p ? <div className="mt-3"><Suspense fallback={<Spinner />}><TrackMap points={points} /></Suspense><p className="mt-1 text-sm" role="status">{p.state === 'live' ? 'Posição de agora.' : `Última posição às ${hour(p.recorded_at)}; o sinal está atrasado.`}</p></div> : !o.delivery.tracking_url && <p className="mt-2 text-sm text-muted">Sem posição no mapa agora. A entrega continua; o mapa aparece quando o entregador tiver sinal.</p>)}</section>}
          {o.can.review && <section className="flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-brand p-5"><div><h2 className="display text-xl">Como foi?</h2><p className="text-sm">Sua nota ajuda o bairro a escolher.</p></div><button type="button" onClick={() => setOpen('review')} className="btn-dark"><Star className="size-5" aria-hidden />Avaliar</button></section>}
          {o.reviewed && <p className="text-sm text-muted">Você já avaliou este pedido. Obrigado!</p>}
        </div>
        <aside className="space-y-5">
          <section className="surface p-5"><h2 className="display text-xl"><Link to={`/loja/${o.store.slug}`} className="hover:underline">{o.store.name}</Link></h2><p className="mt-1 text-sm text-muted">{o.contact.address}</p><div className="mt-3 flex flex-wrap gap-2">{o.contact.has_whatsapp && o.store.live && <a href={go(o.store.slug, 'whatsapp', o.code)} target="_blank" rel="noopener" className="btn-zap btn-sm"><Zap />WhatsApp</a>}{o.contact.phone && <a href={`tel:+55${o.contact.phone}`} className="btn-line btn-sm"><Phone className="size-4" aria-hidden />{phone(o.contact.phone)}</a>}{o.kind === 'pickup' && o.store.live && <a href={go(o.store.slug, 'rota')} target="_blank" rel="noopener" className="btn-line btn-sm">Como chegar</a>}</div></section>
          <section className="surface p-5"><h2 className="display text-xl">Pedido</h2><ul className="mt-3 space-y-3 text-sm">{o.items_full.map((i, n) => <li key={n} className="flex justify-between gap-3"><span><b>{i.qty}× {i.name}</b>{!!i.options?.length && <span className="block text-muted">{i.options.map((x) => `${x.qty > 1 ? `${x.qty}× ` : ''}${x.name}`).join(', ')}</span>}{i.note && <span className="block">Obs.: {i.note}</span>}</span><span className="shrink-0">{brl(i.total_cents)}</span></li>)}</ul>
            <dl className="mt-4 space-y-1.5 border-t border-line pt-4 text-sm"><div className="flex justify-between"><dt>Produtos</dt><dd>{brl(o.subtotal_cents)}</dd></div>{o.kind === 'delivery' && <div className="flex justify-between"><dt>Entrega</dt><dd>{o.delivery_cents ? brl(o.delivery_cents) : 'Grátis'}</dd></div>}{o.discounts.map((d, i) => <div key={i} className="flex justify-between font-semibold text-ok"><dt>{d.label}</dt><dd>− {brl(d.cents)}</dd></div>)}<div className="flex justify-between pt-2 text-lg font-black"><dt>Total</dt><dd>{brl(o.total_cents)}</dd></div></dl>
            <p className="mt-3 text-sm">{o.pay_method_label} · <b>{o.pay_status_label}</b>{!!o.change_for_cents && ` · troco para ${brl(o.change_for_cents)}`}<span className="block text-muted">Recebe: {o.receiver}</span></p>
            {o.address && <p className="mt-3 text-sm"><b>Entrega em</b> {o.address.street}, {o.address.number}{o.address.complement && `, ${o.address.complement}`} · {o.address.neighborhood}, {o.address.city}/{o.address.uf}</p>}{o.note && <p className="mt-2 text-sm"><b>Recado:</b> {o.note}</p>}</section>
          <div className="flex flex-wrap gap-2">{ended && <button type="button" disabled={repeat.isPending} onClick={() => repeat.mutate(o.code)} className="btn-dark btn-sm">Pedir de novo</button>}{o.can.help && <button type="button" onClick={() => setOpen('help')} className="btn-line btn-sm">Preciso de ajuda</button>}{o.can.refund && <button type="button" onClick={() => setOpen('refund')} className="btn-line btn-sm">Pedir reembolso</button>}{o.can.cancel && <button type="button" onClick={() => setOpen('cancel')} className="btn-line btn-sm">Cancelar pedido</button>}</div>
          {!!(repeat.error ?? (open ? null : act.error)) && <ErrorNote error={repeat.error ?? act.error} />}
        </aside>
      </div>
      <Modal open={open === 'cancel' || open === 'refund'} onClose={() => setOpen(null)} title={open === 'refund' ? 'Pedir reembolso' : 'Cancelar pedido'}><Reason refund={open === 'refund'} paid={o.pay_status === 'approved'} busy={act.isPending} error={act.error} onSend={(reason) => act.mutate({ path: open === 'refund' ? 'reembolso' : 'cancelar', body: { reason } }, { onSuccess: () => setOpen(null) })} /></Modal>
      <Modal open={open === 'review'} onClose={() => setOpen(null)} title={`Avaliar ${o.store.name}`}><ReviewForm withCourier={!!o.delivery?.courier} busy={act.isPending} error={act.error} onSend={(body) => act.mutate({ path: 'avaliacao', body }, { onSuccess: () => setOpen(null) })} /></Modal>
      <Modal open={open === 'help'} onClose={() => setOpen(null)} title="Ajuda com o pedido"><Help code={o.code} /></Modal>
    </div>
  )
}

function Reason({ refund, paid, busy, error, onSend }: { refund: boolean; paid: boolean; busy: boolean; error: unknown; onSend: (r: string) => void }) {
  const [t, setT] = useState('')
  return <form onSubmit={(e) => { e.preventDefault(); onSend(t.trim()) }} className="space-y-4"><p className="text-sm">{refund ? 'A loja analisa o pedido e responde por aqui. Aprovado, o Mercado Pago devolve pelo mesmo meio do pagamento.' : paid ? 'O valor pago volta pelo mesmo meio do pagamento.' : 'Dá para cancelar enquanto a loja não aceitou.'}</p><Field label={refund ? 'O que aconteceu?' : 'Motivo (opcional)'}><textarea required={refund} minLength={refund ? 5 : undefined} value={t} onChange={(e) => setT(e.target.value)} maxLength={refund ? 300 : 200} rows={3} className="field" /></Field>{!!error && <ErrorNote error={error} />}<button disabled={busy} className="btn-dark w-full">{busy ? 'Enviando…' : refund ? 'Pedir reembolso' : 'Cancelar pedido'}</button></form>
}

function ReviewForm({ withCourier, busy, error, onSend }: { withCourier: boolean; busy: boolean; error: unknown; onSend: (b: unknown) => void }) {
  const cat = useCatalog()
  const [s, setS] = useState<Record<string, number>>({})
  const [c, setC] = useState<Record<string, number>>({})
  const [t, setT] = useState('')
  if (!cat) return <Spinner />
  const [store, courier] = [Object.entries(cat.store_criteria), Object.entries(cat.courier_criteria)]
  const ready = store.every(([k]) => s[k]) && (!Object.keys(c).length || courier.every(([k]) => c[k]))
  return <form onSubmit={(e) => { e.preventDefault(); onSend({ scores: s, courier: Object.keys(c).length ? c : null, comment: t.trim() || null }) }} className="space-y-3">{store.map(([k, l]) => <StarInput key={k} label={l} value={s[k] ?? 0} onChange={(n) => setS({ ...s, [k]: n })} />)}
    {withCourier && <div className="space-y-3 border-t border-line pt-4"><p className="font-bold">E a entrega? <span className="font-normal text-muted">(opcional)</span></p>{courier.map(([k, l]) => <StarInput key={k} label={l} value={c[k] ?? 0} onChange={(n) => setC({ ...c, [k]: n })} />)}</div>}
    <Field label="Comentário (opcional)" hint="Aparece com o seu primeiro nome. Não coloque telefone nem endereço."><textarea value={t} onChange={(e) => setT(e.target.value)} maxLength={1000} rows={3} className="field" /></Field>{!!error && <ErrorNote error={error} />}<button disabled={busy || !ready} className="btn-dark w-full">{ready ? 'Publicar avaliação' : 'Dê todas as notas'}</button></form>
}

export const AUTHOR = { customer: 'Cliente', store: 'Loja', staff: 'Equipe Delivery Food' }
export function Messages({ list, mine }: { list: Ticket['messages']; mine: 'customer' | 'store' | 'staff' }) {
  return <ul className="space-y-2">{list.map((m, i) => <li key={i} className={`max-w-[85%] rounded-2xl px-4 py-2.5 text-sm ${m.author === mine ? 'ml-auto bg-brand/40' : 'bg-mist'}`}><b className="block text-xs">{m.author === mine ? 'Você' : AUTHOR[m.author]} · {when(m.at)}</b><span className="whitespace-pre-line">{m.body}</span></li>)}</ul>
}

function Help({ code }: { code: string }) {
  const cat = useCatalog()
  const qc = useQueryClient()
  const [subject, setSubject] = useState('')
  const [body, setBody] = useState('')
  const r = useQuery({ queryKey: ['ticket', code], queryFn: () => api<{ data: Ticket[] }>(`/delivery/pedidos/${code}/ajuda`), refetchInterval: 20_000 })
  const live = r.data?.data.find((t) => t.status !== 'closed')
  const send = useMutation({ mutationFn: () => api<{ data: Ticket[] }>(`/delivery/pedidos/${code}/ajuda`, { method: 'POST', body: { subject: live?.subject ?? subject, body } }), onSuccess: (d) => { setBody(''); qc.setQueryData(['ticket', code], d) } })
  if (r.isLoading) return <Spinner />
  return <div className="space-y-4">{r.data?.data.slice().reverse().map((t) => <div key={t.id}><p className="mb-2 text-sm text-muted">{t.subject_label}{t.status === 'closed' && ' · encerrado'}</p><Messages list={t.messages} mine="customer" /></div>)}
    <form onSubmit={(e) => { e.preventDefault(); send.mutate() }} className="space-y-3 border-t border-line pt-4">{!live && <Field label="Assunto"><select required value={subject} onChange={(e) => setSubject(e.target.value)} className="field"><option value="">Escolha</option>{Object.entries(cat?.subjects ?? {}).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select></Field>}<Field label="Mensagem" hint="A loja recebe na hora. A equipe do Delivery Food também pode ajudar."><textarea required minLength={2} value={body} onChange={(e) => setBody(e.target.value)} maxLength={1500} rows={3} className="field" /></Field>{send.error && <ErrorNote error={send.error} />}<button disabled={send.isPending} className="btn-dark w-full">Enviar</button></form></div>
}

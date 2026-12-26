import { useEffect, useState, type FormEvent } from 'react'
import { Link, useNavigate } from 'react-router'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { MapPin } from 'lucide-react'
import { ApiError, api } from '@/services/api'
import { useAccount } from '@/services/account'
import { useActiveCart, useCart } from '@/services/cart'
import { brl, cents, eta, openText, phone as fmtPhone } from '@/services/format'
import { usePlace } from '@/services/place'
import { useQuote } from '@/services/quote'
import { useMe } from '@/services/session'
import type { Order, PayKey } from '@/services/types'
import { asPlace, useAddresses, usePlaceModal } from '@/components/PlaceModal'
import { Empty, ErrorNote, Field, NeedLogin, Spinner } from '@/components/Ui'
import { useSeo } from '@/components/useSeo'
import { Totals } from './CartPage'

const HINT: Record<PayKey, string> = { online: 'Você paga agora na página do Mercado Pago, direto na conta da loja.', cash: 'Pague em dinheiro ao receber.', card: 'A loja leva a maquininha.', pix: 'Pague com Pix à loja ao receber.' }

/** /finalizar — endereço, contato e pagamento. O pedido só é criado se o total mostrado ainda for o do servidor. */
export function CheckoutPage() {
  const { logged } = useMe()
  const cart = useActiveCart()
  const { clear, renew } = useCart()
  const place = usePlace((s) => s.place)
  const setPlace = usePlace((s) => s.set)
  const show = usePlaceModal((s) => s.show)
  const nav = useNavigate()
  const qc = useQueryClient()
  const acc = useAccount()
  const addrs = useAddresses(cart?.kind !== 'pickup')
  const { quote: q, body, error, refetch, isLoading } = useQuote(cart, place)
  const [pay, setPay] = useState<PayKey | null>(null)
  const [tel, setTel] = useState('')
  const [change, setChange] = useState('')
  const [note, setNote] = useState('')
  const [adult, setAdult] = useState(false)
  useEffect(() => { if (acc?.phone) setTel((t) => t || fmtPhone(acc.phone!)) }, [acc?.phone])
  useEffect(() => { if (q && (!pay || !q.methods.some((m) => m.key === pay))) setPay(q.methods[0]?.key ?? null) }, [q, pay])
  // Entrou com um ponto no mapa, sem endereço completo: usa o endereço principal, se houver
  useEffect(() => { const a = addrs.data?.data; if (cart?.kind === 'delivery' && a?.length && !a.some((x) => x.id === place?.address_id) && (!place || place.address_id)) setPlace(asPlace(a[0]!)) }, [addrs.data, cart?.kind, place, setPlace])
  useSeo({ title: 'Finalizar pedido | Delivery Food da Quebrada', noindex: true })
  const send = useMutation({
    mutationFn: async () => {
      const changeFor = pay === 'cash' ? cents(change) : null
      if (changeFor === undefined) throw new Error('Confira o valor do troco.')
      const { data } = await api<{ data: Order }>(`/delivery/lojas/${cart!.store.slug}/pedidos`, { method: 'POST', body: { ...body, request_key: cart!.request_key, pay_method: pay, phone: tel, expected_total_cents: q!.total_cents, change_for_cents: changeFor, note: note.trim() || null, adult } })
      if (!data.can.pay) return { code: data.code, url: null }
      // Pedido criado: se o Mercado Pago falhar agora, a pessoa paga pela tela do pedido
      const url = await api<{ data: { url: string } }>(`/delivery/pedidos/${data.code}/pagar`, { method: 'POST' }).then((r) => r.data.url).catch(() => null)
      return { code: data.code, url }
    },
    onSuccess: ({ code, url }) => { void qc.invalidateQueries({ queryKey: ['orders'] }); if (url) window.location.assign(url); else void nav(`/pedido/${code}`, { replace: true }); clear() },
    onError: (e) => { if (e instanceof ApiError && e.status < 500) { renew(); void refetch() } },
  })
  if (!logged) return <NeedLogin title="Finalizar pedido">Entre com a sua conta Google para fazer e acompanhar o pedido.</NeedLogin>
  if (send.isPending || send.isSuccess) return <Spinner label={send.data?.url ? 'Abrindo o Mercado Pago…' : 'Enviando o pedido…'} />
  if (!cart) return <div className="wrap max-w-xl py-16"><Empty title="Sua sacola está vazia"><Link to="/lojas" className="btn-dark mt-2">Ver lojas</Link></Empty></div>
  const kind = cart.kind ?? 'delivery'
  const address = kind === 'delivery' ? addrs.data?.data.find((a) => a.id === place?.address_id) : null
  const stop = !q ? null : !q.open.ok ? openText(q.open) : q.missing_cents ? `Faltam ${brl(q.missing_cents)} em produtos para o pedido mínimo.` : kind === 'delivery' && !address ? 'Escolha ou cadastre o endereço completo da entrega.' : kind === 'delivery' && q.delivery.fee == null ? q.delivery.error : !q.methods.length ? 'A loja ainda não ligou uma forma de pagamento.' : null
  const submit = (e: FormEvent) => { e.preventDefault(); if (!stop && q) send.mutate() }
  return (
    <form onSubmit={submit} className="wrap max-w-5xl pb-16 pt-8">
      <h1 className="display text-4xl">Finalizar pedido</h1><p className="mb-5 mt-1">{cart.store.name} · <Link to="/sacola" className="font-semibold underline">Mudar a sacola</Link></p>
      <div className="grid gap-5 lg:grid-cols-[1.5fr_1fr] lg:items-start">
        <div className="space-y-5">
          {kind === 'delivery' ? <section className="surface p-5"><h2 className="display text-xl">Entregar em</h2>{address ? <p className="mt-3 flex gap-2"><MapPin className="mt-0.5 size-5 shrink-0" aria-hidden /><span><b>{address.street}, {address.number}</b>{address.complement && `, ${address.complement}`}<span className="block text-sm text-muted">{address.neighborhood}, {address.city}/{address.uf}{address.reference && ` · ${address.reference}`}</span></span></p> : <p className="mt-2 text-sm text-muted">{place && !place.address_id ? 'Você marcou só o lugar no mapa. A loja precisa da rua e do número.' : 'Nenhum endereço escolhido.'}</p>}<button type="button" onClick={show} className="btn-line btn-sm mt-3">{address ? 'Trocar endereço' : 'Escolher endereço'}</button></section>
            : <section className="surface p-5"><h2 className="display text-xl">Retirar na loja</h2><p className="mt-2 text-sm text-muted">O endereço e o código de retirada aparecem na tela do pedido.</p></section>}
          <section className="surface grid gap-4 p-5"><h2 className="display text-xl">Contato</h2><Field label="Celular com DDD" hint="Só a loja e o entregador deste pedido veem."><input required type="tel" value={tel} onChange={(e) => setTel(e.target.value)} autoComplete="tel-national" maxLength={20} placeholder="(61) 99999-9999" className="field max-w-xs" /></Field><Field label="Recado para a loja (opcional)"><textarea value={note} onChange={(e) => setNote(e.target.value)} maxLength={400} rows={2} className="field" /></Field></section>
          <fieldset className="surface p-5"><legend className="sr-only">Forma de pagamento</legend><h2 className="display text-xl">Pagamento</h2>
            <div className="mt-3 space-y-2">{q?.methods.map((m) => <label key={m.key} className={`flex cursor-pointer items-start gap-3 rounded-xl border-2 p-4 ${pay === m.key ? 'border-ink' : 'border-black/10'}`}><input type="radio" name="pay" checked={pay === m.key} onChange={() => setPay(m.key)} className="mt-0.5 size-5 accent-ink" /><span><b className="block">{m.label}</b><span className="text-sm text-muted">{HINT[m.key]}</span></span></label>)}</div>
            {pay === 'cash' && <Field label="Troco para quanto? (opcional)" className="mt-4"><input value={change} onChange={(e) => setChange(e.target.value)} inputMode="decimal" placeholder="Ex.: 50,00" className="field max-w-40" /></Field>}
            <p className="mt-4 rounded-xl bg-mist p-3 text-sm">Quem recebe este pagamento: <b>{q?.receiver ?? cart.store.name}</b>. O Delivery Food não recebe nem guarda o dinheiro do pedido.</p></fieldset>
          {q?.adults_only && <label className="surface flex items-start gap-3 p-5 text-sm font-semibold"><input type="checkbox" required checked={adult} onChange={(e) => setAdult(e.target.checked)} className="size-5 shrink-0 accent-ink" />Este pedido tem bebida alcoólica ou outro item só para adultos. Tenho 18 anos ou mais e quem receber vai mostrar o documento.</label>}
        </div>
        <aside className="surface space-y-5 p-5 lg:sticky lg:top-24">
          <h2 className="display text-xl">Resumo</h2>
          {isLoading && <Spinner />}
          {q && <><ul className="space-y-1.5 text-sm">{q.lines.map((l, i) => <li key={i} className="flex justify-between gap-3"><span>{l.qty}× {l.name}</span><span className="shrink-0">{brl(l.total_cents)}</span></li>)}</ul><Totals q={q} kind={kind} /><p className="text-sm text-muted">Previsão: {eta(q.eta)}, depois que a loja aceitar.</p></>}
          {!!(send.error ?? error) && <ErrorNote error={send.error ?? error} />}
          {stop && <p role="alert" className="rounded-xl bg-ink px-4 py-3 text-sm font-semibold text-paper">{stop}</p>}
          <button disabled={!q || !!stop || !pay} className="btn-primary w-full">{pay === 'online' ? 'Ir para o pagamento' : 'Fazer pedido'}{q && ` · ${brl(q.total_cents)}`}</button>
        </aside>
      </div>
    </form>
  )
}

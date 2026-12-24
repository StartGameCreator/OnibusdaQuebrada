import { useEffect, useMemo, useRef, useState } from 'react'
import { Link, useNavigate } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowLeft, ArrowUpDown, Banknote, Check, ChevronRight, CreditCard, Crosshair, Loader2, LocateFixed, QrCode, Store, TriangleAlert } from 'lucide-react'
import { api } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { CAT_ICON, brl, decodePolyline, km, mins, readGps, rememberSpot, useCatalog, useUser } from '@/lib'
import { KM_STEP, kmLimitRange, withinKmLimit } from '@/kmPrice'
import { RideMap, type MapMarker, type MarkerKind } from '@/components/RideMap'
import { AddressSearch } from '@/components/AddressSearch'
import { Avatar, ErrorNote, LoginHint, Stars } from '@/components/Bits'
import { RideTracker } from '@/components/RideTracker'
import { useRideEvents } from '@/services/rideEvents'
import type { Category, PayMethod, Point, Quote, QuoteOption, Ride } from '@/types'

type Radar = { count: number; by_category: Record<Category, number>; points: { lat: number; lng: number; heading: number | null; kind: string; categories: Category[] }[] }
const PAY_ICON = { cash: Banknote, pix: QrCode, card: CreditCard }

/** Tela principal do passageiro: mapa com os motoristas disponíveis (radar), origem/destino, escolha do motorista e acompanhamento. */
export function HomePage() {
  const token = useAuthStore((s) => s.token)
  const c = useCatalog()
  const user = useUser()
  const qc = useQueryClient()
  const [me, setMe] = useState<{ lat: number; lng: number } | null>(null)
  const [gpsErr, setGpsErr] = useState<string | null>(null)
  const [origin, setOrigin] = useState<Point | null>(null)
  const [dest, setDest] = useState<Point | null>(null)
  const [cat, setCat] = useState<Category>('car')
  const [picking, setPicking] = useState<'origin' | 'dest' | null>(null)
  const [pickAt, setPickAt] = useState<{ lat: number; lng: number } | null>(null)
  const [step, setStep] = useState<'where' | 'options'>('where')
  const [chosen, setChosen] = useState<QuoteOption | null>(null)
  const [pay, setPay] = useState<PayMethod | null>(null)
  const [notes, setNotes] = useState('')
  const [what, setWhat] = useState('')
  const [receiver, setReceiver] = useState('')
  const [receiverPhone, setReceiverPhone] = useState('')
  const [size, setSize] = useState('small')
  const [helpers, setHelpers] = useState(0)
  const [kmLimit, setKmLimit] = useState<number | null>(null) // até quanto por km o passageiro aceita (null = sem limite)
  const [sort, setSort] = useState<'price' | 'eta' | 'rating'>('price')

  useEffect(() => { document.title = 'Motorista da Quebrada — peça sua corrida' }, [])

  // Corrida em andamento
  const current = useQuery({ queryKey: ['mdq-current'], queryFn: () => api<{ data: Ride | null }>('/motorista/corridas/atual'), enabled: !!token, refetchInterval: (q) => (q.state.data?.data ? 8_000 : false) })
  const live = useRideEvents(user?.id, () => { void qc.invalidateQueries({ queryKey: ['mdq-current'] }) })
  const ride = current.data?.data ?? null
  // Quando a corrida sai de "em andamento" (concluída, cancelada, sem resposta), abre o resumo
  const navigate = useNavigate()
  const last = useRef<number | null>(null)
  useEffect(() => {
    if (ride) last.current = ride.id
    else if (last.current && current.isFetched) { const id = last.current; last.current = null; navigate(`/corrida/${id}`) }
  }, [ride, current.isFetched, navigate])

  // GPS ao abrir (só com a tela aberta)
  const locate = () => {
    setGpsErr(null)
    readGps().then((p) => {
      setMe({ lat: p.lat, lng: p.lng })
      if (!origin) api<{ data: Point }>(`/motorista/geo/reverse?lat=${p.lat}&lng=${p.lng}`).then((r) => setOrigin(r.data)).catch(() => setOrigin({ lat: p.lat, lng: p.lng, address: 'Minha localização' }))
    }).catch((e: Error) => setGpsErr(e.message))
  }
  useEffect(locate, []) // eslint-disable-line react-hooks/exhaustive-deps

  // Radar: motoristas disponíveis perto (posição aproximada)
  const center = origin ?? me
  const radar = useQuery({
    queryKey: ['mdq-radar', center?.lat.toFixed(3), center?.lng.toFixed(3)],
    queryFn: () => api<{ data: Radar }>(`/motorista/radar?lat=${center!.lat}&lng=${center!.lng}`), enabled: !!center && !ride, refetchInterval: 10_000,
  }).data?.data

  // Cotação (cada motorista com o próprio preço)
  const quoteKey = origin && dest ? [origin.lat, origin.lng, dest.lat, dest.lng, cat, helpers] : null
  const quote = useQuery({
    queryKey: ['mdq-quote', quoteKey], enabled: !!token && step === 'options' && !!quoteKey, refetchInterval: 20_000,
    queryFn: () => api<{ data: Quote }>('/motorista/cotacao', { method: 'POST', body: { category: cat, origin_lat: origin!.lat, origin_lng: origin!.lng, dest_lat: dest!.lat, dest_lng: dest!.lng, helpers } }),
  })
  const q = quote.data?.data
  const options = useMemo(() => {
    const list = (q?.options ?? []).filter((o) => withinKmLimit(o.per_km_cents, kmLimit))
    if (sort === 'price') list.sort((a, b) => a.final_cents - b.final_cents || a.pickup_km - b.pickup_km)
    if (sort === 'eta') list.sort((a, b) => a.pickup_km - b.pickup_km)
    if (sort === 'rating') list.sort((a, b) => b.driver.rating - a.driver.rating)
    return list
  }, [q, sort, kmLimit])
  const kmRange = kmLimitRange((q?.options ?? []).flatMap((o) => o.per_km_cents ?? []), kmLimit)
  const cheapest = options.length > 1 ? Math.min(...options.map((o) => o.final_cents)) : null
  // O preço pode mudar entre uma atualização e outra: o escolhido acompanha a lista
  useEffect(() => { if (chosen && q) setChosen(options.find((o) => o.driver.id === chosen.driver.id) ?? null) }, [q, kmLimit]) // eslint-disable-line react-hooks/exhaustive-deps
  useEffect(() => { if (chosen && pay && !chosen.driver.payments.includes(pay)) setPay(null) }, [chosen]) // eslint-disable-line react-hooks/exhaustive-deps

  const request = useMutation({
    mutationFn: () => api<{ data: Ride }>('/motorista/corridas', { method: 'POST', body: {
      category: cat, driver_id: chosen!.driver.id, expected_cents: chosen!.final_cents, payment_method: pay, helpers,
      origin_lat: origin!.lat, origin_lng: origin!.lng, origin_address: origin!.address, dest_lat: dest!.lat, dest_lng: dest!.lng, dest_address: dest!.address,
      notes: notes || null, delivery: cat === 'delivery' || cat === 'freight' ? { what, receiver_name: receiver || null, receiver_phone: receiverPhone || null, size } : null,
    } }),
    onSuccess: (r) => { rememberSpot(origin!); rememberSpot(dest!); qc.setQueryData(['mdq-current'], { data: r.data }); setStep('where'); setChosen(null) },
    onError: () => { void quote.refetch() },
  })

  const confirmPick = async () => {
    if (!pickAt || !picking) return
    const r = await api<{ data: Point }>(`/motorista/geo/reverse?lat=${pickAt.lat}&lng=${pickAt.lng}`).catch(() => ({ data: { ...pickAt, address: 'Ponto no mapa' } }))
    if (picking === 'origin') setOrigin(r.data); else setDest(r.data)
    setPicking(null)
  }

  const route = useMemo(() => (q?.route.polyline ? decodePolyline(q.route.polyline) : origin && dest && step === 'options' ? [[origin.lng, origin.lat], [dest.lng, dest.lat]] as [number, number][] : null), [q, origin, dest, step])
  const markers: MapMarker[] = useMemo(() => {
    if (ride) return []
    const m: MapMarker[] = []
    if (me) m.push({ id: 'me', lat: me.lat, lng: me.lng, kind: 'me' })
    if (!picking && origin) m.push({ id: 'o', lat: origin.lat, lng: origin.lng, kind: 'origin', title: origin.address })
    if (!picking && dest) m.push({ id: 'd', lat: dest.lat, lng: dest.lng, kind: 'dest', title: dest.address })
    if (step === 'options' && q) options.forEach((o) => m.push({ id: `q${o.driver.id}`, lat: o.live.lat, lng: o.live.lng, kind: (o.vehicle.kind as MarkerKind) ?? 'car', title: o.driver.name }))
    else radar?.points.filter((p) => p.categories.includes(cat)).forEach((p, i) => m.push({ id: `r${i}`, lat: p.lat, lng: p.lng, kind: p.kind as MarkerKind, heading: p.heading }))
    return m
  }, [ride, me, origin, dest, picking, step, q, options, radar, cat])

  if (ride) return <RideTracker ride={ride} live={live} />

  const fit = step === 'options' && origin && dest ? [origin, dest] : null
  const catInfo = c?.categories.find((x) => x.key === cat)
  const needsDelivery = cat === 'delivery' || cat === 'freight'
  const canRequest = !!chosen && !!pay && (!needsDelivery || what.trim().length > 2)

  return (
    <div className="relative h-[calc(100dvh-56px)] overflow-hidden">
      <RideMap center={picking ? pickAt ?? center : center} markers={markers} route={route} fitTo={fit} pick={!!picking} onCenter={(lat, lng) => setPickAt({ lat, lng })} label="Mapa com motoristas disponíveis" />

      <button onClick={locate} aria-label="Usar minha localização" className="absolute right-3 top-3 z-10 grid size-11 place-items-center rounded-full bg-white shadow-lg"><LocateFixed size={20} /></button>
      {radar && !picking && step === 'where' && (
        <div className="absolute left-3 top-3 z-10 rounded-full bg-ink px-3 py-1.5 text-sm font-bold text-paper shadow-lg">
          <span className="mr-1.5 inline-block size-2 rounded-full bg-[#22c55e] align-middle" aria-hidden />{radar.by_category[cat] ?? 0} {catInfo?.name.toLowerCase() ?? 'motoristas'} disponíve{(radar.by_category[cat] ?? 0) === 1 ? 'l' : 'is'} por perto
        </div>
      )}

      {/* Escolher ponto no mapa */}
      {picking && (
        <div className="absolute inset-x-0 bottom-0 z-20 rounded-t-3xl bg-white p-4 shadow-2xl safe-bottom">
          <p className="font-black">{picking === 'origin' ? 'Onde você está?' : 'Para onde vai?'}</p>
          <p className="text-sm text-neutral-600">Arraste o mapa até o pino ficar no lugar certo.</p>
          <div className="mt-3 flex gap-2"><button onClick={() => setPicking(null)} className="btn-ghost border border-black/10">Voltar</button><button onClick={() => void confirmPick()} disabled={!pickAt} className="btn-dark flex-1"><Crosshair size={18} /> Confirmar ponto</button></div>
        </div>
      )}

      {/* Onde / para onde */}
      {!picking && step === 'where' && (
        <div className="absolute inset-x-0 bottom-0 z-20 max-h-[75%] overflow-y-auto rounded-t-3xl bg-white p-4 shadow-2xl safe-bottom">
          <div className="mx-auto max-w-xl">
            <div className="flex gap-2 overflow-x-auto pb-2" role="tablist" aria-label="Tipo de corrida">
              {c?.categories.map((k) => { const I = CAT_ICON[k.key]; return (
                <button key={k.key} role="tab" aria-selected={cat === k.key} onClick={() => { setCat(k.key); setKmLimit(null) }} className={`flex shrink-0 flex-col items-center gap-0.5 rounded-2xl border-2 px-3 py-2 text-xs font-bold ${cat === k.key ? 'border-ink bg-brand' : 'border-black/10'}`}>
                  <I size={22} />{k.name}{radar && <span className="font-normal text-neutral-600">{radar.by_category[k.key] ?? 0} perto</span>}
                </button>) })}
            </div>
            {catInfo && <p className="mb-2 text-xs text-neutral-500">{catInfo.description}</p>}
            <div className="relative space-y-2">
              <AddressSearch label="Local de embarque" value={origin} near={me} google={!!c?.google} onPick={setOrigin} onMapPick={() => { setPickAt(origin ?? me); setPicking('origin') }} />
              <AddressSearch label={needsDelivery ? 'Entregar onde?' : 'Para onde?'} value={dest} near={origin ?? me} google={!!c?.google} onPick={setDest} onMapPick={() => { setPickAt(dest ?? origin ?? me); setPicking('dest') }} autoFocus={!!origin && !dest} />
              {origin && dest && <button onClick={() => { setOrigin(dest); setDest(origin) }} aria-label="Inverter origem e destino" className="absolute right-12 top-[38px] z-10 grid size-8 place-items-center rounded-full border bg-white"><ArrowUpDown size={15} /></button>}
            </div>
            {gpsErr && <p className="mt-2 flex items-center gap-1.5 text-sm text-amber-800"><TriangleAlert size={15} /> {gpsErr}</p>}
            {!token ? <div className="mt-3"><LoginHint text="Entre para ver os preços dos motoristas e pedir sua corrida." /></div>
              : <button disabled={!origin || !dest} onClick={() => { setStep('options'); setChosen(null) }} className="btn-dark mt-3 w-full">Ver motoristas e preços <ChevronRight size={18} /></button>}
            <Link to="/promocoes" className="mt-3 flex items-center gap-2 rounded-2xl bg-mist p-3 text-sm font-semibold"><Store size={18} /> Promoções de lojistas da quebrada <ChevronRight size={16} className="ml-auto" /></Link>
          </div>
        </div>
      )}

      {/* Escolher motorista */}
      {!picking && step === 'options' && (
        <div className="absolute inset-x-0 bottom-0 z-20 max-h-[78%] overflow-y-auto rounded-t-3xl bg-white p-4 shadow-2xl safe-bottom">
          <div className="mx-auto max-w-xl">
            <div className="flex items-center gap-2">
              <button onClick={() => setStep('where')} aria-label="Voltar" className="rounded-full p-1.5 hover:bg-black/5"><ArrowLeft size={20} /></button>
              <div className="min-w-0 flex-1"><p className="truncate text-sm font-bold">{origin?.address} → {dest?.address}</p>
                {q && <p className="text-xs text-neutral-500">{km(q.route.distance_m)} · {mins(q.route.duration_s)} de viagem{q.route.source === 'estimate' && ' (estimativa)'}</p>}</div>
            </div>
            {cat === 'freight' && (
              <label className="mt-3 flex items-center justify-between gap-2 text-sm font-semibold">Ajudantes para carregar
                <select value={helpers} onChange={(e) => setHelpers(Number(e.target.value))} className="field w-24 min-h-10">{[0, 1, 2, 3].map((n) => <option key={n} value={n}>{n}</option>)}</select>
              </label>
            )}
            <div className="mt-3 flex gap-1.5" role="radiogroup" aria-label="Ordenar">
              {([['price', 'Menor preço'], ['eta', 'Mais perto'], ['rating', 'Melhor nota']] as const).map(([k, l]) => <button key={k} role="radio" aria-checked={sort === k} onClick={() => setSort(k)} className={`chip text-xs ${sort === k ? 'chip-active' : ''}`}>{l}</button>)}
            </div>
            {quote.isLoading && <p className="flex items-center gap-2 py-6 text-neutral-500"><Loader2 className="animate-spin" size={18} /> Procurando motoristas…</p>}
            <ErrorNote error={quote.error} />
            {q && !q.options.length && <p className="mt-3 rounded-2xl bg-mist p-4 text-sm">Nenhum motorista de {catInfo?.name.toLowerCase()} disponível perto agora. Tente outra categoria ou daqui a pouco.</p>}
            {kmRange && (
              <div className="mt-3 rounded-2xl border-2 border-black/10 px-3 pt-2">
                <div className="flex items-baseline justify-between gap-2"><label htmlFor="km-limit" className="text-sm font-bold">Aceito pagar até</label>
                  <output htmlFor="km-limit" className="font-black tabular-nums">{kmLimit == null ? 'Sem limite' : `${brl(kmLimit)} por km`}</output></div>
                <input id="km-limit" type="range" min={kmRange.min} max={kmRange.max} step={KM_STEP} value={kmLimit ?? kmRange.max} onChange={(e) => { const v = Number(e.target.value); setKmLimit(v >= kmRange.max ? null : v) }}
                  aria-valuetext={kmLimit == null ? 'Sem limite' : `${brl(kmLimit)} por km`} className="h-10 w-full cursor-pointer touch-pan-y accent-ink" />
              </div>
            )}
            {!!q?.options.length && !options.length && (
              <div className="mt-3 rounded-2xl bg-mist p-4 text-sm">Nenhum motorista até {brl(kmLimit ?? 0)} por km agora. <button onClick={() => setKmLimit(null)} className="font-bold underline">Ver todos</button></div>
            )}
            <ul className="mt-3 space-y-2" role="radiogroup" aria-label="Motoristas disponíveis">
              {options.map((o) => (
                <li key={o.driver.id}>
                  <button role="radio" aria-checked={chosen?.driver.id === o.driver.id} onClick={() => setChosen(o)} className={`flex w-full items-center gap-3 rounded-2xl border-2 p-3 text-left ${chosen?.driver.id === o.driver.id ? 'border-ink bg-brand/20' : 'border-black/10'}`}>
                    <Avatar url={o.driver.avatar} name={o.driver.name} size={46} />
                    <span className="min-w-0 flex-1">
                      <span className="flex items-center gap-2 font-bold">{o.driver.name} <Stars value={o.driver.rating} small /></span>
                      <span className="block truncate text-xs text-neutral-600">{o.vehicle.make} {o.vehicle.model} · {o.vehicle.color}{o.vehicle.cargo_note ? ` · ${o.vehicle.cargo_note}` : ''}</span>
                      <span className="block text-xs text-neutral-600">chega em ~{o.pickup_min} min ({o.pickup_km.toLocaleString('pt-BR')} km) · {o.driver.rides} corridas</span>
                      {o.final_cents === cheapest && <span className="mr-1 mt-0.5 inline-block rounded bg-ok px-1.5 text-[11px] font-bold text-white">Menor preço</span>}
                      {o.promo && <span className="mt-0.5 inline-block rounded bg-brand px-1.5 text-[11px] font-bold">Promoção: {o.promo.title}</span>}
                    </span>
                    <span className="text-right">
                      {o.discount_cents > 0 && <span className="block text-xs text-neutral-500 line-through">{brl(o.price_cents)}</span>}
                      <span className="block text-lg font-black tabular-nums">{brl(o.final_cents)}</span>
                      {o.per_km_cents != null && <span className="block whitespace-nowrap text-xs font-semibold text-neutral-700 tabular-nums">{brl(o.per_km_cents)} por km</span>}
                      <span className="flex justify-end gap-1 text-neutral-500">{o.driver.payments.map((p) => { const I = PAY_ICON[p]; return <I key={p} size={14} aria-label={c?.payments[p]} /> })}</span>
                    </span>
                  </button>
                </li>
              ))}
            </ul>
            {!!options.length && <p className="mt-2 text-xs text-neutral-500">O valor grande é o total da corrida: a taxa por km mais a bandeirada e o tempo de cada motorista, respeitando a corrida mínima.</p>}
            {chosen && (
              <div className="mt-4 space-y-3 border-t pt-4">
                <div>
                  <p className="label">Como você vai pagar {chosen.driver.name}?</p>
                  <div className="flex flex-wrap gap-2">
                    {chosen.driver.payments.map((p) => { const I = PAY_ICON[p]; return <button key={p} onClick={() => setPay(p)} aria-pressed={pay === p} className={`chip gap-1.5 ${pay === p ? 'chip-active' : ''}`}>{pay === p && <Check size={14} />}<I size={15} /> {c?.payments[p]}</button> })}
                  </div>
                  <p className="mt-1 text-xs text-neutral-500">O pagamento é feito direto ao motorista no fim da corrida. A Daquebrada não cobra nada pelo app.</p>
                </div>
                {needsDelivery && <>
                  <label className="block"><span className="label">O que vai ser levado? *</span><input value={what} onChange={(e) => setWhat(e.target.value)} maxLength={200} placeholder={cat === 'freight' ? 'Ex.: geladeira, fogão e 10 caixas' : 'Ex.: documento em envelope, marmita'} className="field" /></label>
                  <div className="grid grid-cols-2 gap-2">
                    <label className="block"><span className="label">Quem recebe</span><input value={receiver} onChange={(e) => setReceiver(e.target.value)} maxLength={80} className="field" /></label>
                    <label className="block"><span className="label">Celular de quem recebe</span><input value={receiverPhone} onChange={(e) => setReceiverPhone(e.target.value)} inputMode="tel" maxLength={20} className="field" /></label>
                  </div>
                  <label className="block"><span className="label">Tamanho</span><select value={size} onChange={(e) => setSize(e.target.value)} className="field"><option value="small">Pequeno (cabe na mochila)</option><option value="medium">Médio (caixa de sapato a caixa de micro-ondas)</option><option value="large">Grande (móvel pequeno, eletrodoméstico)</option><option value="moving">Mudança</option></select></label>
                </>}
                <label className="block"><span className="label">Recado para o motorista (opcional)</span><input value={notes} onChange={(e) => setNotes(e.target.value)} maxLength={300} placeholder="Ex.: portão azul, estou com criança de colo" className="field" /></label>
                <ErrorNote error={request.error} />
                <button disabled={!canRequest || request.isPending} onClick={() => request.mutate()} className="btn-primary w-full text-lg">{request.isPending ? <Loader2 className="animate-spin" /> : <>Pedir para {chosen.driver.name} · {brl(chosen.final_cents)}</>}</button>
              </div>
            )}
            {!!q?.promos.length && (
              <div className="mt-4 rounded-2xl bg-ink p-3 text-paper">
                <p className="text-xs font-bold uppercase tracking-widest text-brand">Lojistas da quebrada</p>
                {q.promos.filter((p) => p.kind === 'store_coupon').slice(0, 3).map((p) => <p key={p.id} className="mt-1 text-sm"><b>{p.merchant_name}:</b> {p.benefit} — cupom liberado ao terminar a corrida{p.radius_m ? ' perto da loja' : ''}.</p>)}
              </div>
            )}
          </div>
        </div>
      )}
    </div>
  )
}

import { useEffect, useMemo, useRef, useState } from 'react'
import { ActivityIndicator, Pressable, ScrollView, TextInput, View } from 'react-native'
import { router } from 'expo-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Ionicons } from '@expo/vector-icons'
import { api } from '@/api'
import { useAuth } from '@/stores'
import { CAT_ICON, brl, decodePolyline, km, mins, readGps, useCatalog } from '@/lib'
import { RideMap, type MapMarker, type MarkerKind } from '@/components/RideMap'
import { AddressField, rememberSpot } from '@/components/AddressSearch'
import { PassengerRide } from '@/components/PassengerRide'
import { Avatar, Btn, Chip, ErrorText, LoginBox, Row, Stars, T, s } from '@/components/ui'
import { C } from '@/theme'
import type { Category, PayMethod, Point, Quote, QuoteOption, Ride } from '@/types'

type Radar = { count: number; by_category: Record<Category, number>; points: { lat: number; lng: number; heading: number | null; kind: string; categories: Category[] }[] }
const PAY_ICON = { cash: 'cash-outline', pix: 'qr-code-outline', card: 'card-outline' } as const

/** Passageiro: radar, origem/destino, escolha do motorista e acompanhamento. */
export default function PassengerScreen() {
  const token = useAuth((st) => st.token)
  const c = useCatalog()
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
  const [helpers, setHelpers] = useState(0)
  const [sort, setSort] = useState<'eta' | 'price' | 'rating'>('eta')

  const current = useQuery({ queryKey: ['mdq-current'], queryFn: () => api<{ data: Ride | null }>('/motorista/corridas/atual'), enabled: !!token, refetchInterval: (q) => (q.state.data?.data ? 6_000 : false) })
  const ride = current.data?.data ?? null
  const last = useRef<number | null>(null)
  useEffect(() => {
    if (ride) last.current = ride.id
    else if (last.current && current.isFetched) { const id = last.current; last.current = null; router.push(`/corrida/${id}`) }
  }, [ride, current.isFetched])

  const locate = () => {
    setGpsErr(null)
    readGps().then((p) => {
      setMe({ lat: p.lat, lng: p.lng })
      if (!origin) api<{ data: Point }>(`/motorista/geo/reverse?lat=${p.lat}&lng=${p.lng}`).then((r) => setOrigin(r.data)).catch(() => setOrigin({ lat: p.lat, lng: p.lng, address: 'Minha localização' }))
    }).catch((e: Error) => setGpsErr(e.message))
  }
  useEffect(locate, []) // eslint-disable-line react-hooks/exhaustive-deps

  const center = origin ?? me
  const radar = useQuery({ queryKey: ['mdq-radar', center?.lat.toFixed(3), center?.lng.toFixed(3)], queryFn: () => api<{ data: Radar }>(`/motorista/radar?lat=${center!.lat}&lng=${center!.lng}`), enabled: !!center && !ride, refetchInterval: 10_000 }).data?.data

  const quoteKey = origin && dest ? [origin.lat, origin.lng, dest.lat, dest.lng, cat, helpers] : null
  const quote = useQuery({
    queryKey: ['mdq-quote', quoteKey], enabled: !!token && step === 'options' && !!quoteKey, refetchInterval: 20_000,
    queryFn: () => api<{ data: Quote }>('/motorista/cotacao', { method: 'POST', body: { category: cat, origin_lat: origin!.lat, origin_lng: origin!.lng, dest_lat: dest!.lat, dest_lng: dest!.lng, helpers } }),
  })
  const q = quote.data?.data
  const options = useMemo(() => {
    const l = [...(q?.options ?? [])]
    if (sort === 'price') l.sort((a, b) => a.final_cents - b.final_cents)
    if (sort === 'rating') l.sort((a, b) => b.driver.rating - a.driver.rating)
    return l
  }, [q, sort])

  const needsDelivery = cat === 'delivery' || cat === 'freight'
  const request = useMutation({
    mutationFn: () => api<{ data: Ride }>('/motorista/corridas', { method: 'POST', body: {
      category: cat, driver_id: chosen!.driver.id, payment_method: pay, helpers,
      origin_lat: origin!.lat, origin_lng: origin!.lng, origin_address: origin!.address, dest_lat: dest!.lat, dest_lng: dest!.lng, dest_address: dest!.address,
      notes: notes || null, delivery: needsDelivery ? { what, receiver_name: receiver || null, receiver_phone: receiverPhone || null } : null,
    } }),
    onSuccess: (r) => { rememberSpot(origin!); rememberSpot(dest!); qc.setQueryData(['mdq-current'], { data: r.data }); setStep('where'); setChosen(null) },
    onError: () => void quote.refetch(),
  })

  const confirmPick = async () => {
    if (!pickAt || !picking) return
    const r = await api<{ data: Point }>(`/motorista/geo/reverse?lat=${pickAt.lat}&lng=${pickAt.lng}`).catch(() => ({ data: { ...pickAt, address: 'Ponto no mapa' } }))
    if (picking === 'origin') setOrigin(r.data); else setDest(r.data)
    setPicking(null)
  }

  const route = useMemo(() => (q?.route.polyline ? decodePolyline(q.route.polyline) : null), [q])
  const markers = useMemo(() => {
    const m: MapMarker[] = []
    if (!picking && origin) m.push({ id: 'o', lat: origin.lat, lng: origin.lng, kind: 'origin' })
    if (!picking && dest) m.push({ id: 'd', lat: dest.lat, lng: dest.lng, kind: 'dest' })
    if (step === 'options' && q) q.options.forEach((o) => m.push({ id: `q${o.driver.id}`, lat: o.live.lat, lng: o.live.lng, kind: (o.vehicle.kind as MarkerKind) ?? 'car', title: o.driver.name }))
    else radar?.points.filter((p) => p.categories.includes(cat)).forEach((p, i) => m.push({ id: `r${i}`, lat: p.lat, lng: p.lng, kind: p.kind as MarkerKind, heading: p.heading }))
    return m
  }, [origin, dest, picking, step, q, radar, cat])

  if (ride) return <PassengerRide initial={ride} />
  const catInfo = c?.categories.find((x) => x.key === cat)
  const n = radar?.by_category[cat] ?? 0

  return (
    <View style={{ flex: 1 }}>
      <RideMap center={picking ? pickAt ?? center : center} markers={markers} route={route} fitTo={step === 'options' && origin && dest ? [origin, dest] : null} pick={!!picking} onCenter={(lat, lng) => setPickAt({ lat, lng })} bottomPad={step === 'options' ? 460 : 340} />
      <Pressable onPress={locate} accessibilityLabel="Usar minha localização" style={{ position: 'absolute', right: 14, top: 14, width: 46, height: 46, borderRadius: 23, backgroundColor: C.paper, alignItems: 'center', justifyContent: 'center', elevation: 4 }}><Ionicons name="locate" size={22} /></Pressable>
      {radar && !picking && step === 'where' && (
        <View style={{ position: 'absolute', left: 14, top: 14, backgroundColor: C.ink, borderRadius: 99, paddingHorizontal: 12, paddingVertical: 7, flexDirection: 'row', alignItems: 'center', gap: 6 }}>
          <View style={{ width: 8, height: 8, borderRadius: 4, backgroundColor: '#22c55e' }} /><T small b color={C.paper}>{n} disponíve{n === 1 ? 'l' : 'is'} por perto</T>
        </View>
      )}

      {picking && (
        <View style={s.sheet}>
          <T big>{picking === 'origin' ? 'Onde você está?' : 'Para onde vai?'}</T>
          <T small muted>Arraste o mapa até o pino ficar no lugar certo.</T>
          <Row style={{ marginTop: 12 }}><Btn kind="ghost" label="Voltar" onPress={() => setPicking(null)} /><Btn label="Confirmar ponto" icon="checkmark" onPress={() => void confirmPick()} disabled={!pickAt} style={{ flex: 1 }} /></Row>
        </View>
      )}

      {!picking && step === 'where' && (
        <View style={[s.sheet, { maxHeight: '62%' }]}>
          <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ gap: 10 }}>
            <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: 8 }}>
              {c?.categories.map((k) => (
                <Pressable key={k.key} onPress={() => setCat(k.key)} accessibilityState={{ selected: cat === k.key }} style={{ alignItems: 'center', paddingHorizontal: 12, paddingVertical: 8, borderRadius: 16, borderWidth: 2, borderColor: cat === k.key ? C.ink : C.line, backgroundColor: cat === k.key ? C.brand : C.paper, minWidth: 82 }}>
                  <Ionicons name={CAT_ICON[k.key]} size={24} /><T small b>{k.name}</T>{radar && <T small muted>{radar.by_category[k.key] ?? 0} perto</T>}
                </Pressable>
              ))}
            </ScrollView>
            {catInfo && <T small muted>{catInfo.description}</T>}
            <AddressField label="Local de embarque" value={origin} near={me} google={!!c?.google} onPick={setOrigin} onMapPick={() => { setPickAt(origin ?? me); setPicking('origin') }} />
            <AddressField label={needsDelivery ? 'Entregar onde?' : 'Para onde?'} value={dest} near={origin ?? me} google={!!c?.google} onPick={setDest} onMapPick={() => { setPickAt(dest ?? origin ?? me); setPicking('dest') }} />
            {gpsErr && <T small color="#92400E">{gpsErr}</T>}
            {!token ? <LoginBox text="Entre para ver os preços dos motoristas e pedir sua corrida." />
              : <Btn label="Ver motoristas e preços" icon="chevron-forward" disabled={!origin || !dest} onPress={() => { setStep('options'); setChosen(null) }} />}
            <Pressable onPress={() => router.push('/promocoes')} style={{ flexDirection: 'row', alignItems: 'center', gap: 8, backgroundColor: C.mist, borderRadius: 14, padding: 12 }}><Ionicons name="pricetags-outline" size={18} /><T b style={{ flex: 1 }}>Promoções de lojistas da quebrada</T><Ionicons name="chevron-forward" size={16} /></Pressable>
          </ScrollView>
        </View>
      )}

      {!picking && step === 'options' && (
        <View style={[s.sheet, { maxHeight: '72%' }]}>
          <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ gap: 10, paddingBottom: 10 }}>
            <Row>
              <Pressable onPress={() => setStep('where')} accessibilityLabel="Voltar" style={{ padding: 4 }}><Ionicons name="arrow-back" size={22} /></Pressable>
              <View style={{ flex: 1 }}><T small b>{origin?.address} → {dest?.address}</T>{q && <T small muted>{km(q.route.distance_m)} · {mins(q.route.duration_s)}{q.route.source === 'estimate' ? ' (estimativa)' : ''}</T>}</View>
            </Row>
            {cat === 'freight' && <Row><T b style={{ flex: 1 }}>Ajudantes</T>{[0, 1, 2, 3].map((h) => <Chip key={h} label={String(h)} on={helpers === h} onPress={() => setHelpers(h)} />)}</Row>}
            <Row>{([['eta', 'Mais perto'], ['price', 'Mais barato'], ['rating', 'Melhor nota']] as const).map(([k, l]) => <Chip key={k} label={l} on={sort === k} onPress={() => setSort(k)} />)}</Row>
            {quote.isLoading && <Row><ActivityIndicator /><T muted>Procurando motoristas…</T></Row>}
            <ErrorText error={quote.error} />
            {q && !q.options.length && <T muted>Nenhum motorista de {catInfo?.name.toLowerCase()} disponível agora. Tente outra categoria ou daqui a pouco.</T>}
            {options.map((o) => (
              <Pressable key={o.driver.id} onPress={() => { setChosen(o); if (pay && !o.driver.payments.includes(pay)) setPay(null) }} style={{ flexDirection: 'row', gap: 10, alignItems: 'center', padding: 10, borderRadius: 16, borderWidth: 2, borderColor: chosen?.driver.id === o.driver.id ? C.ink : C.line, backgroundColor: chosen?.driver.id === o.driver.id ? '#FFF6CC' : C.paper }}>
                <Avatar url={o.driver.avatar} name={o.driver.name} size={44} />
                <View style={{ flex: 1 }}>
                  <Row><T b>{o.driver.name}</T><Stars value={o.driver.rating} /></Row>
                  <T small muted>{o.vehicle.make} {o.vehicle.model} · {o.vehicle.color}</T>
                  <T small muted>chega em ~{o.pickup_min} min · {o.driver.rides} corridas</T>
                  {o.promo && <T small b>Promoção: {o.promo.title}</T>}
                </View>
                <View style={{ alignItems: 'flex-end' }}>
                  {o.discount_cents > 0 && <T small muted style={{ textDecorationLine: 'line-through' }}>{brl(o.price_cents)}</T>}
                  <T b style={{ fontSize: 18 }}>{brl(o.final_cents)}</T>
                  <Row style={{ gap: 3 }}>{o.driver.payments.map((p) => <Ionicons key={p} name={PAY_ICON[p]} size={14} color={C.grey} />)}</Row>
                </View>
              </Pressable>
            ))}
            {chosen && (
              <View style={{ gap: 8, borderTopWidth: 1, borderColor: C.line, paddingTop: 10 }}>
                <T b>Como você vai pagar {chosen.driver.name}?</T>
                <Row style={{ flexWrap: 'wrap' }}>{chosen.driver.payments.map((p) => <Chip key={p} icon={PAY_ICON[p]} label={c?.payments[p] ?? p} on={pay === p} onPress={() => setPay(p)} />)}</Row>
                <T small muted>Pagamento direto ao motorista no fim. O app não cobra nada.</T>
                {needsDelivery && <>
                  <TextInput value={what} onChangeText={setWhat} maxLength={200} placeholder="O que vai ser levado? *" style={s.input} placeholderTextColor="#9ca3af" />
                  <Row><TextInput value={receiver} onChangeText={setReceiver} maxLength={80} placeholder="Quem recebe" style={[s.input, { flex: 1 }]} placeholderTextColor="#9ca3af" /><TextInput value={receiverPhone} onChangeText={setReceiverPhone} keyboardType="phone-pad" maxLength={20} placeholder="Celular" style={[s.input, { flex: 1 }]} placeholderTextColor="#9ca3af" /></Row>
                </>}
                <TextInput value={notes} onChangeText={setNotes} maxLength={300} placeholder="Recado para o motorista (opcional)" style={s.input} placeholderTextColor="#9ca3af" />
                <ErrorText error={request.error} />
                <Btn kind="primary" label={`Pedir para ${chosen.driver.name} · ${brl(chosen.final_cents)}`} busy={request.isPending} disabled={!pay || (needsDelivery && what.trim().length < 3)} onPress={() => request.mutate()} />
              </View>
            )}
          </ScrollView>
        </View>
      )}
    </View>
  )
}

import { useEffect, useMemo, useRef, useState } from 'react'
import { AppState, Linking, Pressable, ScrollView, TextInput, Vibration, View } from 'react-native'
import { router } from 'expo-router'
import { useMutation, useQuery, useQueryClient, type UseMutationResult } from '@tanstack/react-query'
import { Ionicons } from '@expo/vector-icons'
import * as Location from 'expo-location'
import { activateKeepAwakeAsync, deactivateKeepAwake } from 'expo-keep-awake'
import { api } from '@/api'
import { useAuth } from '@/stores'
import { CAT_ICON, STATUS_LABEL, brl, decodePolyline, km, mins, moneyInput, parseMoney, useCatalog, useDriver, useUser } from '@/lib'
import { useRideEvents } from '@/realtime'
import { RideMap, type MapMarker, type MarkerKind } from '@/components/RideMap'
import { Avatar, Btn, Chip, ErrorText, LoginBox, Note, Row, Screen, StatusPill, T, s } from '@/components/ui'
import { RateBox, RideChat, useCountdown } from '@/components/RideBits'
import { C } from '@/theme'
import type { Driver, Ride } from '@/types'

const CHECK: Record<string, [string, string]> = {
  profile: ['Dados pessoais', '/motorista/cadastro'], vehicle: ['Veículo', '/motorista/cadastro'], cnh: ['CNH com EAR', '/motorista/documentos'], crlv: ['CRLV de cada veículo', '/motorista/documentos'],
  criminal: ['Antecedentes criminais', '/motorista/documentos'], selfie: ['Selfie com a CNH', '/motorista/documentos'], tariff: ['Tabela de preços', '/motorista/precos'], payment: ['Formas de pagamento', '/motorista/pagamentos'],
}

export default function DriverTab() {
  const token = useAuth((st) => st.token)
  const dq = useDriver()
  const d = dq.data?.data
  if (!token) return <Screen title="Dirigir"><LoginBox text="Entre com sua conta Google para dirigir." /></Screen>
  if (dq.isLoading) return <Screen><T muted center>Carregando…</T></Screen>
  if (!d) return (
    <Screen title="Seja motorista da quebrada">
      <T>Você define seu preço, escolhe quando trabalhar e recebe direto do passageiro: dinheiro, Pix ou sua maquininha.</T>
      <Note>Vai precisar de: CNH com EAR, CRLV de cada veículo, certidão de antecedentes (últimos 90 dias) e uma selfie segurando a CNH.</Note>
      <Btn kind="primary" label="Começar meu cadastro" onPress={() => router.push('/motorista/cadastro')} />
    </Screen>
  )
  if (d.status !== 'approved') return <Onboarding d={d} />
  return <Console d={d} />
}

function Onboarding({ d }: { d: Driver }) {
  const qc = useQueryClient()
  const submit = useMutation({ mutationFn: () => api('/motorista/painel/enviar', { method: 'POST' }), onSuccess: () => void qc.invalidateQueries({ queryKey: ['mdq-driver'] }) })
  const entries = Object.entries(d.checklist)
  const done = entries.filter(([, ok]) => ok).length
  return (
    <Screen title={`Olá, ${d.display_name.split(' ')[0]}`}>
      <Row><T>Cadastro:</T><StatusPill status={d.status} /></Row>
      {d.review_note && <Note tone="bad">{`Recado da equipe: ${d.review_note}`}</Note>}
      {d.status === 'pending' && <Note tone="warn">A equipe está conferindo seus documentos. Você recebe um aviso quando for aprovado.</Note>}
      <View style={[s.card, { gap: 4 }]}>
        <Row style={{ justifyContent: 'space-between' }}><T b>O que falta</T><T muted>{done}/{entries.length}</T></Row>
        <View style={{ height: 8, borderRadius: 4, backgroundColor: C.mist, overflow: 'hidden', marginVertical: 6 }}><View style={{ height: 8, width: `${(done / entries.length) * 100}%`, backgroundColor: C.ok }} /></View>
        {entries.map(([k, ok]) => (
          <Pressable key={k} onPress={() => router.push(CHECK[k][1] as never)} style={{ flexDirection: 'row', alignItems: 'center', gap: 10, paddingVertical: 10 }}>
            <Ionicons name={ok ? 'checkmark-circle' : 'ellipse-outline'} size={22} color={ok ? C.ok : C.grey} /><T style={{ flex: 1 }}>{CHECK[k][0]}</T><Ionicons name="chevron-forward" size={16} color={C.grey} />
          </Pressable>
        ))}
        {['draft', 'rejected'].includes(d.status) && <><ErrorText error={submit.error} /><Btn label="Enviar para a equipe conferir" disabled={done < entries.length} busy={submit.isPending} onPress={() => submit.mutate()} /></>}
      </View>
    </Screen>
  )
}

type Act = UseMutationResult<{ data: Ride | null }, Error, { action: string; body?: Record<string, unknown> }>

function Console({ d }: { d: Driver }) {
  const qc = useQueryClient()
  const c = useCatalog()
  const user = useUser()
  const [pos, setPos] = useState<{ lat: number; lng: number; heading: number | null; accuracy: number } | null>(null)
  const [gpsErr, setGpsErr] = useState<string | null>(null)
  const [vehicleId, setVehicleId] = useState<number | null>(d.online_vehicle_id ?? d.vehicles.find((v) => v.status === 'approved')?.id ?? null)
  const [ride, setRide] = useState<Ride | null>(null)
  const [finished, setFinished] = useState<Ride | null>(null)
  const [active, setActive] = useState(AppState.currentState === 'active')
  const posRef = useRef(pos)
  posRef.current = pos

  // Só em primeiro plano: ao ir para segundo plano, para o GPS e o envio de posição (regra 6)
  useEffect(() => { const sub = AppState.addEventListener('change', (st) => setActive(st === 'active')); return () => sub.remove() }, [])
  useEffect(() => {
    if (!active) return
    let sub: Location.LocationSubscription | null = null
    let dead = false
    void (async () => {
      const p = await Location.requestForegroundPermissionsAsync()
      if (p.status !== 'granted') { setGpsErr('Permita a localização "durante o uso" para ficar disponível.'); return }
      if (dead) return
      sub = await Location.watchPositionAsync({ accuracy: Location.Accuracy.High, timeInterval: 4000, distanceInterval: 10 }, (l) => {
        setGpsErr(null)
        setPos({ lat: l.coords.latitude, lng: l.coords.longitude, heading: l.coords.heading != null && l.coords.heading >= 0 ? Math.round(l.coords.heading) % 360 : null, accuracy: Math.round(l.coords.accuracy ?? 0) })
      })
    })()
    return () => { dead = true; sub?.remove() }
  }, [active])

  useEffect(() => {
    if (!d.is_online || !active) return
    void activateKeepAwakeAsync('mdq-online').catch(() => {})
    return () => { deactivateKeepAwake('mdq-online') }
  }, [d.is_online, active])

  const ping = async () => {
    const p = posRef.current
    if (!p) return
    try {
      const r = await api<{ data: { ride: Ride | null } }>('/motorista/painel/posicao', { method: 'POST', body: { lat: p.lat, lng: p.lng, heading: p.heading, accuracy: p.accuracy } })
      const nr = r.data.ride
      setRide((old) => {
        if (nr && nr.status === 'requested' && old?.id !== nr.id) Vibration.vibrate([0, 400, 150, 400, 150, 400])
        return nr ? { ...nr, messages: old?.id === nr.id ? old.messages : nr.messages } : null
      })
    } catch { /* sem rede: tenta no próximo ciclo */ }
  }
  useEffect(() => {
    if (!d.is_online || !active) return
    void ping()
    const t = setInterval(() => void ping(), (c?.ping_seconds ?? 10) * 1000)
    return () => clearInterval(t)
  }, [d.is_online, active, c?.ping_seconds]) // eslint-disable-line react-hooks/exhaustive-deps

  const detail = useQuery({ queryKey: ['mdq-drv-ride', ride?.id], queryFn: () => api<{ data: Ride }>(`/motorista/painel/corridas/${ride!.id}`), enabled: !!ride && ride.status !== 'requested', refetchInterval: 8_000 })
  useEffect(() => { const x = detail.data?.data; if (x) setRide((r) => (r && r.id === x.id ? x : r)) }, [detail.data])

  useRideEvents(user?.id, (name, e) => {
    const r = e.ride as Ride | undefined
    if (name === 'ride.requested' && r) { setRide(r); Vibration.vibrate([0, 400, 150, 400, 150, 400]) }
    if (r && ['ride.cancelled', 'ride.expired'].includes(name)) { setRide(null); setFinished(r) }
    if (name === 'ride.message') void detail.refetch()
    if (name === 'ride.driver_status') void qc.invalidateQueries({ queryKey: ['mdq-driver'] })
  })

  const online = useMutation({
    mutationFn: (on: boolean) => (on ? api('/motorista/painel/online', { method: 'POST', body: { vehicle_id: vehicleId, lat: pos!.lat, lng: pos!.lng } }) : api('/motorista/painel/offline', { method: 'POST' })),
    onSuccess: () => void qc.invalidateQueries({ queryKey: ['mdq-driver'] }),
  })
  const act: Act = useMutation({
    mutationFn: ({ action, body }: { action: string; body?: Record<string, unknown> }) => api<{ data: Ride | null }>(`/motorista/painel/corridas/${ride!.id}/${action}`, { method: 'POST', body: body ?? {} }),
    onSuccess: (r, v) => {
      if (['recusar', 'cancelar', 'concluir'].includes(v.action)) { setRide(null); if (r.data) setFinished(r.data) }
      else if (r.data) setRide((old) => ({ ...r.data!, messages: old?.messages }))
      void qc.invalidateQueries({ queryKey: ['mdq-driver'] })
    },
  })

  const vehicle = d.vehicles.find((x) => x.id === (d.online_vehicle_id ?? vehicleId))
  const markers = useMemo(() => {
    const m: MapMarker[] = []
    if (pos && d.is_online) m.push({ id: 'me', lat: pos.lat, lng: pos.lng, kind: (vehicle?.kind as MarkerKind) ?? 'car', heading: pos.heading })
    if (ride) { m.push({ id: 'o', lat: ride.origin.lat, lng: ride.origin.lng, kind: 'origin' }); m.push({ id: 'd', lat: ride.dest.lat, lng: ride.dest.lng, kind: 'dest' }) }
    return m
  }, [pos, ride, d.is_online, vehicle])
  const route = useMemo(() => (ride?.polyline ? decodePolyline(ride.polyline) : null), [ride?.polyline])
  const fit = ride && pos ? (ride.status === 'in_progress' ? [pos, ride.dest] : [pos, ride.origin]) : null
  const approved = d.vehicles.filter((v) => v.status === 'approved')

  return (
    <View style={{ flex: 1 }}>
      <RideMap center={!ride ? pos : null} markers={markers} route={route} fitTo={fit} showsUser={!d.is_online} bottomPad={ride ? 460 : 320} />
      <View style={[s.sheet, { maxHeight: '72%' }]}>
        <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ gap: 10, paddingBottom: 10 }}>
          {gpsErr && <Note tone="warn">{gpsErr}</Note>}
          {ride ? <ActiveRide ride={ride} act={act} pos={pos} onRefresh={() => void detail.refetch()} reasons={c?.cancel_reasons.driver ?? []} timeout={c?.request_timeout_seconds ?? 40} />
            : finished ? <Finished ride={finished} onClose={() => setFinished(null)} tags={c?.rating_tags.passenger ?? []} />
            : <>
              <Row style={{ justifyContent: 'space-between' }}>
                <View style={{ flex: 1 }}><T big>{d.is_online ? 'Você está disponível' : 'Você está indisponível'}</T>
                  <T small muted>{d.is_online ? 'Passageiros perto veem seu carro no radar e o seu preço. Mantenha o app aberto.' : 'Fique disponível para aparecer no radar dos passageiros.'}</T></View>
                <Pressable onPress={() => online.mutate(!d.is_online)} disabled={online.isPending || (!d.is_online && (!pos || !vehicleId))} accessibilityLabel={d.is_online ? 'Ficar indisponível' : 'Ficar disponível'}
                  style={{ width: 68, height: 68, borderRadius: 34, backgroundColor: d.is_online ? C.alert : C.ok, alignItems: 'center', justifyContent: 'center', opacity: !d.is_online && (!pos || !vehicleId) ? 0.4 : 1 }}>
                  <Ionicons name="power" size={30} color="#fff" />
                </Pressable>
              </Row>
              {!d.is_online && <><T small b muted>VEÍCULO DE HOJE</T>
                {!approved.length && <T muted>Nenhum veículo aprovado ainda.</T>}
                {approved.map((v) => <Chip key={v.id} on={vehicleId === v.id} onPress={() => setVehicleId(v.id)} icon={v.kind === 'moto' ? 'bicycle' : 'car'} label={`${v.make} ${v.model} · ${v.plate}`} />)}</>}
              {d.is_online && vehicle && <Row style={{ flexWrap: 'wrap' }}>{vehicle.categories.map((k) => <Chip key={k} icon={CAT_ICON[k]} label={c?.categories.find((x) => x.key === k)?.name ?? k} />)}</Row>}
              <ErrorText error={online.error} />
              <Row>
                {[['Corridas', String(d.rides_done), '/motorista/ganhos'], ['Nota', d.rating ? d.rating.toFixed(1).replace('.', ',') : '—', '/motorista/ganhos'], ['Promoções', '%', '/motorista/promocoes']].map(([l, v, to]) => (
                  <Pressable key={l} onPress={() => router.push(to as never)} style={{ flex: 1, backgroundColor: C.mist, borderRadius: 14, padding: 10, alignItems: 'center' }}><T big>{v}</T><T small muted>{l}</T></Pressable>
                ))}
              </Row>
              <T small muted>Sua localização só é enviada com o app aberto e é apagada quando você fica indisponível.</T>
            </>}
        </ScrollView>
      </View>
    </View>
  )
}

function ActiveRide({ ride, act, pos, onRefresh, reasons, timeout }: { ride: Ride; act: Act; pos: { lat: number; lng: number } | null; onRefresh: () => void; reasons: string[]; timeout: number }) {
  const left = useCountdown(ride.status === 'requested' ? ride.expires_at : null)
  const [pin, setPin] = useState('')
  const [final, setFinal] = useState('')
  const [cancelOpen, setCancelOpen] = useState(false)
  const target = ride.status === 'in_progress' ? ride.dest : ride.origin
  const dist = pos ? Math.round(Math.hypot((pos.lat - ride.origin.lat) * 111_000, (pos.lng - ride.origin.lng) * 111_000 * Math.cos((pos.lat * Math.PI) / 180))) : null
  const due = ride.final_cents ?? 0

  if (ride.status === 'requested') return (
    <View style={{ gap: 10 }}>
      <Row style={{ justifyContent: 'space-between' }}><T big>Nova corrida · {ride.category_label}</T><View style={{ width: 56, height: 56, borderRadius: 28, backgroundColor: C.brand, alignItems: 'center', justifyContent: 'center' }}><T big>{left}</T></View></Row>
      <View style={{ height: 6, borderRadius: 3, backgroundColor: C.mist, overflow: 'hidden' }}><View style={{ height: 6, width: `${(left / timeout) * 100}%`, backgroundColor: C.ink }} /></View>
      <View style={{ backgroundColor: C.mist, borderRadius: 14, padding: 12, gap: 4 }}>
        <T><T b color={C.ok}>● </T>{ride.origin.address}{dist != null ? `  (${km(dist)} de você)` : ''}</T>
        <T><T b>■ </T>{ride.dest.address}</T>
        <T small muted>{km(ride.distance_m)} · {mins(ride.duration_s)} · {ride.payment_label}</T>
        {ride.delivery?.what && <T small><T small b>Levar:</T> {ride.delivery.what}{ride.helpers ? ` · ${ride.helpers} ajudante(s)` : ''}</T>}
        {ride.notes && <T small><T small b>Recado:</T> {ride.notes}</T>}
      </View>
      <T big center>{brl(due)}</T>
      <ErrorText error={act.error} />
      <Row><Btn kind="ghost" label="Recusar" icon="close" onPress={() => act.mutate({ action: 'recusar' })} disabled={act.isPending} style={{ flex: 1 }} /><Btn kind="primary" label="Aceitar" icon="checkmark" onPress={() => act.mutate({ action: 'aceitar' })} disabled={act.isPending || left === 0} style={{ flex: 2 }} /></Row>
    </View>
  )

  return (
    <View style={{ gap: 10 }}>
      <Row style={{ justifyContent: 'space-between' }}><T big>{STATUS_LABEL[ride.status]}</T><T muted>{ride.code}</T></Row>
      {ride.passenger && <Row style={{ backgroundColor: C.mist, borderRadius: 14, padding: 10 }}><Avatar url={ride.passenger.avatar} name={ride.passenger.name} size={42} /><View style={{ flex: 1 }}><T b>{ride.passenger.name}</T><T small muted>{ride.payment_label} · {brl(due)}</T></View></Row>}
      <T><T b>{ride.status === 'in_progress' ? 'Destino: ' : 'Embarque: '}</T>{target.address}</T>
      {ride.delivery?.what && <T small><T small b>Levar:</T> {ride.delivery.what}{ride.delivery.receiver_name ? ` · recebe: ${ride.delivery.receiver_name}` : ''}{ride.delivery.receiver_phone ? ` (${ride.delivery.receiver_phone})` : ''}</T>}
      {ride.notes && <T small><T small b>Recado:</T> {ride.notes}</T>}
      <Row>
        <Btn kind="ghost" icon="navigate" label="Google Maps" style={{ flex: 1 }} onPress={() => void Linking.openURL(`google.navigation:q=${target.lat},${target.lng}`).catch(() => Linking.openURL(`https://www.google.com/maps/dir/?api=1&destination=${target.lat},${target.lng}`))} />
        <Btn kind="ghost" label="Waze" style={{ flex: 1 }} onPress={() => void Linking.openURL(`https://waze.com/ul?ll=${target.lat},${target.lng}&navigate=yes`)} />
      </Row>
      <ErrorText error={act.error} />
      {ride.status === 'accepted' && <Btn label="Cheguei no embarque" onPress={() => act.mutate({ action: 'cheguei' })} busy={act.isPending} />}
      {['accepted', 'arrived'].includes(ride.status) && (
        <Row>
          <TextInput value={pin} onChangeText={(v) => setPin(v.replace(/\D/g, '').slice(0, 4))} keyboardType="number-pad" placeholder="Código do passageiro" accessibilityLabel="Código de 4 números do passageiro" style={[s.input, { flex: 1, textAlign: 'center', fontSize: 20, letterSpacing: 6 }]} placeholderTextColor="#9ca3af" />
          <Btn kind="primary" label="Iniciar" disabled={pin.length !== 4} busy={act.isPending} onPress={() => act.mutate({ action: 'iniciar', body: { pin } })} />
        </Row>
      )}
      {ride.status === 'in_progress' && (
        <View style={{ gap: 6 }}>
          <T small muted>Valor recebido (pode ser menor que {brl(due)} se você deu desconto)</T>
          <TextInput value={final} onChangeText={setFinal} keyboardType="decimal-pad" placeholder={moneyInput(due)} style={s.input} placeholderTextColor="#9ca3af" />
          <Btn kind="primary" label="Concluir corrida" busy={act.isPending} onPress={() => act.mutate({ action: 'concluir', body: final ? { final_cents: parseMoney(final) } : {} })} />
        </View>
      )}
      <RideChat ride={ride} me="driver" url={`/motorista/painel/corridas/${ride.id}/mensagens`} onSent={onRefresh} />
      {ride.status !== 'in_progress' && (!cancelOpen ? <Pressable onPress={() => setCancelOpen(true)}><T small muted style={{ textDecorationLine: 'underline' }}>Cancelar corrida</T></Pressable> : (
        <View style={{ gap: 6 }}><T b>Motivo do cancelamento</T>
          <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 6 }}>{reasons.map((r) => <Chip key={r} label={r} onPress={() => act.mutate({ action: 'cancelar', body: { reason: r } })} />)}</View>
          <T small muted>Cancelar depois de aceitar conta no seu histórico.</T></View>
      ))}
    </View>
  )
}

function Finished({ ride, onClose, tags }: { ride: Ride; onClose: () => void; tags: string[] }) {
  const [rated, setRated] = useState(false)
  return (
    <View style={{ gap: 10 }}>
      <T big>{STATUS_LABEL[ride.status]}</T>
      {ride.status === 'completed' && <View style={{ backgroundColor: C.okBg, borderRadius: 16, padding: 14, alignItems: 'center' }}><T small>Receba do passageiro ({ride.payment_label})</T><T big style={{ fontSize: 30 }}>{brl(ride.final_cents ?? 0)}</T></View>}
      {ride.status === 'cancelled' && <T muted>Cancelada{ride.cancelled_by === 'passenger' ? ' pelo passageiro' : ''}{ride.cancel_reason ? `: ${ride.cancel_reason}` : ''}.</T>}
      {ride.status === 'expired' && <T muted>O tempo para aceitar acabou.</T>}
      {ride.status === 'completed' && !rated && <RateBox url={`/motorista/painel/corridas/${ride.id}/avaliar`} tags={tags} who={`o passageiro ${ride.passenger?.name ?? ''}`} onDone={() => setRated(true)} />}
      <Btn label="Voltar a ficar disponível" onPress={onClose} />
    </View>
  )
}

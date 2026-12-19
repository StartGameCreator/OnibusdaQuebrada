import { useMemo, useState } from 'react'
import { Linking, Pressable, ScrollView, Share, View } from 'react-native'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Ionicons } from '@expo/vector-icons'
import { api, WEB_URL } from '@/api'
import { STATUS_LABEL, brl, decodePolyline, useCatalog, useUser } from '@/lib'
import { useRideEvents } from '@/realtime'
import { C } from '@/theme'
import { RideMap, type MapMarker, type MarkerKind } from './RideMap'
import { Avatar, Chip, Row, Stars, T, s } from './ui'
import { CopyBtn, RideChat, useCountdown } from './RideBits'
import type { Ride } from '@/types'

/** Acompanhamento da corrida pelo passageiro. */
export function PassengerRide({ initial }: { initial: Ride }) {
  const qc = useQueryClient()
  const c = useCatalog()
  const user = useUser()
  const [pos, setPos] = useState<{ lat: number; lng: number; heading: number | null } | null>(null)
  const live = useRideEvents(user?.id, (name, e) => {
    if (name === 'ride.driver_location' && e.ride_id === initial.id) setPos({ lat: Number(e.lat), lng: Number(e.lng), heading: (e.heading as number | null) ?? null })
    else { void qc.invalidateQueries({ queryKey: ['mdq-ride', initial.id] }); void qc.invalidateQueries({ queryKey: ['mdq-current'] }) }
  })
  const q = useQuery({ queryKey: ['mdq-ride', initial.id], queryFn: () => api<{ data: Ride }>(`/motorista/corridas/${initial.id}`), refetchInterval: live ? 15_000 : 4_000, initialData: { data: initial } })
  const ride = q.data.data
  const left = useCountdown(ride.status === 'requested' ? ride.expires_at : null)
  const [cancelOpen, setCancelOpen] = useState(false)
  const cancel = useMutation({ mutationFn: (reason: string) => api(`/motorista/corridas/${ride.id}/cancelar`, { method: 'POST', body: { reason } }), onSuccess: () => void qc.invalidateQueries({ queryKey: ['mdq-current'] }) })
  const drv = pos ?? ride.driver_live
  const markers = useMemo(() => {
    const m: MapMarker[] = [{ id: 'o', lat: ride.origin.lat, lng: ride.origin.lng, kind: 'origin' }, { id: 'd', lat: ride.dest.lat, lng: ride.dest.lng, kind: 'dest' }]
    if (drv) m.push({ id: 'drv', lat: drv.lat, lng: drv.lng, kind: (ride.vehicle?.kind as MarkerKind) ?? 'car', heading: drv.heading })
    return m
  }, [ride, drv])
  const route = useMemo(() => (ride.polyline ? decodePolyline(ride.polyline) : null), [ride.polyline])
  const fit = ride.status === 'in_progress' ? [ride.origin, ride.dest] : drv ? [ride.origin, drv] : [ride.origin, ride.dest]

  return (
    <View style={{ flex: 1 }}>
      <RideMap markers={markers} route={route} fitTo={fit} bottomPad={420} />
      <View style={[s.sheet, { maxHeight: '68%' }]}>
        <ScrollView contentContainerStyle={{ gap: 10, paddingBottom: 10 }}>
          <Row style={{ justifyContent: 'space-between' }}>
            <View style={{ flex: 1 }}><T small muted>{ride.category_label} · {ride.code}</T><T big>{STATUS_LABEL[ride.status]}</T></View>
            {ride.status === 'requested' && <View style={{ width: 56, height: 56, borderRadius: 28, backgroundColor: C.brand, alignItems: 'center', justifyContent: 'center' }}><T big>{left}</T></View>}
          </Row>
          {ride.status === 'requested' && <T small muted>Se {ride.driver?.name} não aceitar a tempo, você escolhe outro motorista.</T>}
          {ride.driver && (
            <Row style={{ backgroundColor: C.mist, borderRadius: 16, padding: 10 }}>
              <Avatar url={ride.driver.avatar} name={ride.driver.name} size={50} />
              <View style={{ flex: 1 }}><Row><T b>{ride.driver.name}</T><Stars value={ride.driver.rating} /></Row><T small muted>{ride.vehicle?.make} {ride.vehicle?.model} · {ride.vehicle?.color}</T></View>
              {ride.vehicle?.plate && <View style={{ borderWidth: 2, borderColor: C.ink, borderRadius: 8, paddingHorizontal: 8, paddingVertical: 3, backgroundColor: C.paper }}><T b style={{ fontFamily: 'monospace', letterSpacing: 1.5 }}>{ride.vehicle.plate}</T></View>}
            </Row>
          )}
          {['accepted', 'arrived'].includes(ride.status) && ride.pin && (
            <Row style={{ backgroundColor: C.ink, borderRadius: 16, padding: 12 }}>
              <Ionicons name="shield-checkmark" size={24} color={C.brand} />
              <T small color={C.paper} style={{ flex: 1 }}>Confira a placa. Diga este código ao motorista para começar:</T>
              <T big color={C.brand} style={{ letterSpacing: 6, fontFamily: 'monospace' }}>{ride.pin}</T>
            </Row>
          )}
          <Row style={{ justifyContent: 'space-between', borderWidth: 1, borderColor: C.line, borderRadius: 14, padding: 12 }}>
            <T>{ride.payment_label}</T><T big>{brl(ride.final_cents ?? 0)}</T>
          </Row>
          {ride.pix && (
            <View style={{ backgroundColor: C.okBg, borderRadius: 14, padding: 12, gap: 4 }}>
              <T b>Pix do motorista</T><T style={{ fontFamily: 'monospace' }}>{ride.pix.pix_key}</T>{ride.pix.pix_name && <T small>Em nome de {ride.pix.pix_name}</T>}
              <View style={{ alignSelf: 'flex-start' }}><CopyBtn text={ride.pix.pix_key} label="Copiar chave Pix" /></View>
              <T small muted>Confira o nome antes de confirmar no app do banco.</T>
            </View>
          )}
          {['accepted', 'arrived', 'in_progress'].includes(ride.status) && <RideChat ride={ride} me="passenger" url={`/motorista/corridas/${ride.id}/mensagens`} onSent={() => void q.refetch()} />}
          <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>
            {ride.share_token && <Chip icon="share-social-outline" label="Compartilhar viagem" onPress={() => void Share.share({ message: `Acompanhe minha corrida: ${WEB_URL}/viagem/${ride.share_token}` })} />}
            <Chip icon="call-outline" label="Emergência 190" onPress={() => void Linking.openURL('tel:190')} />
            {ride.status !== 'in_progress' && <Chip icon="close" label="Cancelar" onPress={() => setCancelOpen(!cancelOpen)} />}
          </View>
          {cancelOpen && (
            <View style={{ gap: 6 }}><T b>Por que cancelar?</T>
              <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 6 }}>{(c?.cancel_reasons.passenger ?? ['Outro motivo']).map((r) => <Pressable key={r} disabled={cancel.isPending} onPress={() => cancel.mutate(r)} style={s.chip}><T small>{r}</T></Pressable>)}</View>
              {cancel.error && <T color={C.alert}>{(cancel.error as Error).message}</T>}
            </View>
          )}
        </ScrollView>
      </View>
    </View>
  )
}

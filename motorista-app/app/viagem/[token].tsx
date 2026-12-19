import { useMemo } from 'react'
import { View } from 'react-native'
import { useLocalSearchParams } from 'expo-router'
import { useQuery } from '@tanstack/react-query'
import { api } from '@/api'
import { STATUS_LABEL, decodePolyline } from '@/lib'
import { RideMap, type MapMarker, type MarkerKind } from '@/components/RideMap'
import { Avatar, Row, T, s } from '@/components/ui'
import type { Ride } from '@/types'

/** Link compartilhado (https://motorista.daquebrada.app.br/viagem/…) aberto no app. */
export default function SharedTrip() {
  const { token } = useLocalSearchParams<{ token: string }>()
  const q = useQuery({ queryKey: ['mdq-share', token], queryFn: () => api<{ data: Ride }>(`/motorista/viagem/${token}`), refetchInterval: 8_000, retry: false })
  const r = q.data?.data
  const markers = useMemo(() => {
    if (!r) return []
    const m: MapMarker[] = [{ id: 'o', lat: r.origin.lat, lng: r.origin.lng, kind: 'origin' }, { id: 'd', lat: r.dest.lat, lng: r.dest.lng, kind: 'dest' }]
    if (r.driver_live) m.push({ id: 'drv', lat: r.driver_live.lat, lng: r.driver_live.lng, kind: (r.vehicle?.kind as MarkerKind) ?? 'car', heading: r.driver_live.heading })
    return m
  }, [r])
  if (q.error) return <T center muted style={{ marginTop: 60 }}>Este acompanhamento não está mais disponível.</T>
  if (!r) return <T center muted style={{ marginTop: 60 }}>Carregando…</T>
  return (
    <View style={{ flex: 1 }}>
      <RideMap markers={markers} route={r.polyline ? decodePolyline(r.polyline) : null} fitTo={[r.origin, r.dest, ...(r.driver_live ? [r.driver_live] : [])]} showsUser={false} bottomPad={220} />
      <View style={[s.sheet, { gap: 6 }]}>
        <T big>{STATUS_LABEL[r.status]}</T>
        <T small muted>{r.origin.address} → {r.dest.address}</T>
        {r.driver && <Row><Avatar url={r.driver.avatar} name={r.driver.name} size={40} /><View><T b>{r.driver.name}</T><T small muted>{r.vehicle?.make} {r.vehicle?.model} · {r.vehicle?.color} · {r.vehicle?.plate}</T></View></Row>}
        <T small muted>Em emergência, ligue 190.</T>
      </View>
    </View>
  )
}

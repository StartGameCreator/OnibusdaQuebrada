import { useEffect, useRef } from 'react'
import { View } from 'react-native'
import MapView, { Marker, Polyline, PROVIDER_GOOGLE, type Region } from 'react-native-maps'
import { Ionicons } from '@expo/vector-icons'
import { C } from '@/theme'

export type MarkerKind = 'origin' | 'dest' | 'car' | 'moto' | 'van' | 'utility' | 'truck'
export interface MapMarker { id: string; lat: number; lng: number; kind: MarkerKind; heading?: number | null; title?: string }
type LL = { latitude: number; longitude: number }

/** Brasília (centro inicial antes do GPS). */
const START: Region = { latitude: -15.7939, longitude: -47.8828, latitudeDelta: 0.08, longitudeDelta: 0.08 }

/** Mapa Google (Maps SDK for Android) com marcadores, rota e "pino no centro" para escolher o ponto. */
export function RideMap({ center, markers = [], route, fitTo, pick = false, onCenter, showsUser = true, bottomPad = 280 }: {
  center?: { lat: number; lng: number } | null; markers?: MapMarker[]; route?: LL[] | null; fitTo?: { lat: number; lng: number }[] | null
  pick?: boolean; onCenter?: (lat: number, lng: number) => void; showsUser?: boolean; bottomPad?: number
}) {
  const map = useRef<MapView>(null)
  const cKey = center ? `${center.lat.toFixed(5)},${center.lng.toFixed(5)}` : ''
  useEffect(() => { if (center) map.current?.animateToRegion({ latitude: center.lat, longitude: center.lng, latitudeDelta: 0.012, longitudeDelta: 0.012 }, 500) }, [cKey]) // eslint-disable-line react-hooks/exhaustive-deps
  const fKey = fitTo?.map((p) => `${p.lat.toFixed(4)},${p.lng.toFixed(4)}`).join('|') ?? ''
  useEffect(() => {
    if (!fitTo || fitTo.length < 2) return
    map.current?.fitToCoordinates(fitTo.map((p) => ({ latitude: p.lat, longitude: p.lng })), { edgePadding: { top: 80, right: 50, bottom: bottomPad, left: 50 }, animated: true })
  }, [fKey]) // eslint-disable-line react-hooks/exhaustive-deps

  return (
    <View style={{ flex: 1 }}>
      <MapView ref={map} style={{ flex: 1 }} provider={PROVIDER_GOOGLE} initialRegion={START} showsUserLocation={showsUser} showsMyLocationButton={false} toolbarEnabled={false}
        onRegionChangeComplete={(r) => { if (pick) onCenter?.(r.latitude, r.longitude) }}>
        {route && route.length > 1 && <Polyline coordinates={route} strokeColor={C.ink} strokeWidth={5} />}
        {markers.map((m) => (
          <Marker key={m.id} coordinate={{ latitude: m.lat, longitude: m.lng }} title={m.title} anchor={{ x: 0.5, y: 0.5 }} rotation={m.kind === 'origin' || m.kind === 'dest' ? 0 : m.heading ?? 0} flat tracksViewChanges={false}>
            {m.kind === 'origin' ? <View style={{ width: 20, height: 20, borderRadius: 10, backgroundColor: C.ok, borderWidth: 4, borderColor: '#fff' }} />
              : m.kind === 'dest' ? <View style={{ width: 20, height: 20, borderRadius: 3, backgroundColor: C.ink, borderWidth: 3, borderColor: '#fff' }} />
              : <View style={{ backgroundColor: C.ink, borderRadius: 14, padding: 5, borderWidth: 2, borderColor: C.brand }}><Ionicons name={m.kind === 'moto' ? 'bicycle' : m.kind === 'truck' || m.kind === 'utility' || m.kind === 'van' ? 'bus' : 'car'} size={16} color={C.brand} /></View>}
          </Marker>
        ))}
      </MapView>
      {pick && (
        <View pointerEvents="none" style={{ position: 'absolute', left: '50%', top: '50%', marginLeft: -18, marginTop: -44 }}>
          <Ionicons name="location" size={44} color={C.ink} />
        </View>
      )}
    </View>
  )
}

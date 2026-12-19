import { useEffect, useMemo, useRef, useState } from 'react'
import { ActivityIndicator, Modal, Pressable, ScrollView, TextInput, View } from 'react-native'
import { SafeAreaView } from 'react-native-safe-area-context'
import { Ionicons } from '@expo/vector-icons'
import { api } from '@/api'
import { C } from '@/theme'
import { T, s } from './ui'
import type { Point } from '@/types'

interface Suggestion { place_id: string; main: string; secondary: string }
const recent: Point[] = []
export const rememberSpot = (p: Point) => { const i = recent.findIndex((x) => x.address === p.address); if (i >= 0) recent.splice(i, 1); recent.unshift(p); recent.splice(6) }

/** Campo de endereço que abre a busca em tela cheia (Google Places pelo backend). */
export function AddressField({ label, value, near, google, onPick, onMapPick }: {
  label: string; value: Point | null; near: { lat: number; lng: number } | null; google: boolean; onPick: (p: Point) => void; onMapPick: () => void
}) {
  const [open, setOpen] = useState(false)
  const [q, setQ] = useState('')
  const [list, setList] = useState<Suggestion[]>([])
  const [busy, setBusy] = useState(false)
  const [err, setErr] = useState<string | null>(null)
  const session = useMemo(() => `${Date.now()}${Math.random().toString(36).slice(2)}`, [open]) // eslint-disable-line react-hooks/exhaustive-deps
  const t = useRef<ReturnType<typeof setTimeout> | null>(null)
  useEffect(() => {
    if (!google || q.trim().length < 3) { setList([]); return }
    if (t.current) clearTimeout(t.current)
    t.current = setTimeout(() => {
      setBusy(true)
      const p = new URLSearchParams({ q: q.trim(), session, ...(near ? { lat: String(near.lat), lng: String(near.lng) } : {}) })
      api<{ data: Suggestion[] }>(`/motorista/geo/autocomplete?${p.toString()}`).then((r) => setList(r.data)).catch(() => setList([])).finally(() => setBusy(false))
    }, 300)
    return () => { if (t.current) clearTimeout(t.current) }
  }, [q, google, session]) // eslint-disable-line react-hooks/exhaustive-deps
  const choose = async (x: Suggestion) => {
    setErr(null)
    try {
      const r = await api<{ data: Point }>(`/motorista/geo/place/${encodeURIComponent(x.place_id)}?session=${session}`)
      onPick({ ...r.data, address: x.secondary ? `${x.main}, ${x.secondary}` : x.main }); setOpen(false); setQ('')
    } catch (e) { setErr((e as Error).message) }
  }
  const row = (icon: keyof typeof Ionicons.glyphMap, title: string, sub: string | null, onPress: () => void, key: string) => (
    <Pressable key={key} onPress={onPress} style={{ flexDirection: 'row', gap: 12, paddingVertical: 12, borderBottomWidth: 1, borderColor: C.mist }}>
      <Ionicons name={icon} size={20} color={C.grey} /><View style={{ flex: 1 }}><T b>{title}</T>{sub ? <T small muted>{sub}</T> : null}</View>
    </Pressable>
  )
  return (
    <>
      <Pressable onPress={() => setOpen(true)} accessibilityRole="button" accessibilityLabel={label} style={[s.input, { flexDirection: 'row', alignItems: 'center', gap: 8 }]}>
        <Ionicons name="search" size={17} color={C.grey} /><T muted={!value} style={{ flex: 1 }}>{value?.address ?? label}</T>
      </Pressable>
      <Modal visible={open} animationType="slide" onRequestClose={() => setOpen(false)}>
        <SafeAreaView style={{ flex: 1, backgroundColor: C.paper }}>
          <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8, padding: 12 }}>
            <Pressable onPress={() => setOpen(false)} accessibilityLabel="Voltar" style={{ padding: 6 }}><Ionicons name="arrow-back" size={24} /></Pressable>
            <TextInput autoFocus value={q} onChangeText={setQ} placeholder={label} style={[s.input, { flex: 1 }]} placeholderTextColor="#9ca3af" />
            {busy && <ActivityIndicator />}
          </View>
          <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ paddingHorizontal: 16 }}>
            {row('map-outline', 'Marcar no mapa', 'Arraste o mapa até o pino', () => { setOpen(false); onMapPick() }, 'map')}
            {list.map((x) => row('location-outline', x.main, x.secondary, () => void choose(x), x.place_id))}
            {!q && recent.map((r) => row('time-outline', r.address, null, () => { onPick(r); setOpen(false) }, r.address))}
            {!google && <T small muted style={{ marginTop: 10 }}>Busca por endereço ainda não ativada. Use "Marcar no mapa".</T>}
            {google && q.trim().length >= 3 && !busy && !list.length && <T small muted style={{ marginTop: 10 }}>Nada encontrado. Tente rua e bairro, ou marque no mapa.</T>}
            {err && <T color={C.alert}>{err}</T>}
          </ScrollView>
        </SafeAreaView>
      </Modal>
    </>
  )
}

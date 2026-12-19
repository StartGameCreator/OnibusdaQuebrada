import { useMemo, useState } from 'react'
import { Modal, Pressable, ScrollView, TextInput, View } from 'react-native'
import { SafeAreaView } from 'react-native-safe-area-context'
import { Ionicons } from '@expo/vector-icons'
import { useUfCities, useUfs, type GeoCity } from '@/lib'
import { C } from '@/theme'
import { Chip, T, s } from './ui'

const fold = (x: string) => x.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase()

/** Estado → cidade pela lista oficial do IBGE (mesmo padrão dos sites). */
export function CityPicker({ label, value, onChange }: { label: string; value: { id: number; name: string; uf: string } | null; onChange: (c: GeoCity) => void }) {
  const [open, setOpen] = useState(false)
  const [uf, setUf] = useState(value?.uf ?? '')
  const [q, setQ] = useState('')
  const ufs = useUfs()
  const cities = useUfCities(uf)
  const list = useMemo(() => (cities ?? []).filter((c) => !q || fold(c.name).includes(fold(q))).slice(0, 80), [cities, q])
  return (
    <View style={{ marginBottom: 12 }}>
      <T small b muted>{label}</T>
      <Pressable onPress={() => setOpen(true)} style={[s.input, { flexDirection: 'row', alignItems: 'center', gap: 8, marginTop: 4 }]}><Ionicons name="location-outline" size={17} /><T muted={!value}>{value ? `${value.name} / ${value.uf}` : 'Escolher estado e cidade'}</T></Pressable>
      <Modal visible={open} animationType="slide" onRequestClose={() => setOpen(false)}>
        <SafeAreaView style={{ flex: 1, backgroundColor: C.paper, padding: 16 }}>
          <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}><Pressable onPress={() => setOpen(false)} style={{ padding: 6 }}><Ionicons name="arrow-back" size={24} /></Pressable><T big>{uf ? `Cidade em ${uf}` : 'Estado'}</T></View>
          {!uf ? (
            <ScrollView contentContainerStyle={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8, paddingTop: 12 }}>{ufs?.map((u) => <Chip key={u.uf} label={`${u.uf} · ${u.name}`} onPress={() => setUf(u.uf)} />)}</ScrollView>
          ) : <>
            <Chip label="Trocar estado" icon="swap-horizontal" onPress={() => { setUf(''); setQ('') }} />
            <TextInput value={q} onChangeText={setQ} placeholder="Buscar cidade" style={[s.input, { marginVertical: 10 }]} placeholderTextColor="#9ca3af" />
            <ScrollView keyboardShouldPersistTaps="handled">
              {!cities && <T muted>Carregando…</T>}
              {list.map((c) => <Pressable key={c.id} onPress={() => { onChange(c); setOpen(false) }} style={{ paddingVertical: 12, borderBottomWidth: 1, borderColor: C.mist }}><T>{c.name}</T></Pressable>)}
            </ScrollView>
          </>}
        </SafeAreaView>
      </Modal>
    </View>
  )
}

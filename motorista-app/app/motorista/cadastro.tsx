import { useEffect, useState } from 'react'
import { Alert, Pressable, View } from 'react-native'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { Ionicons } from '@expo/vector-icons'
import { api } from '@/api'
import { CAT_ICON, useCatalog, useDriver } from '@/lib'
import { CityPicker } from '@/components/CityPicker'
import { Btn, Card, Chip, ErrorText, Field, LoginBox, Note, Row, Screen, StatusPill, T } from '@/components/ui'
import { useAuth } from '@/stores'
import { C } from '@/theme'
import type { Category, Driver, Vehicle } from '@/types'

export default function DriverProfile() {
  const token = useAuth((st) => st.token)
  const d = useDriver().data?.data
  const qc = useQueryClient()
  const [name, setName] = useState('')
  const [phone, setPhone] = useState('')
  const [city, setCity] = useState<{ id: number; name: string; uf: string } | null>(null)
  useEffect(() => { if (d) { setName(d.display_name); setPhone(d.phone); setCity(d.municipality) } }, [d?.id]) // eslint-disable-line react-hooks/exhaustive-deps
  const save = useMutation({ mutationFn: () => api<{ data: Driver }>('/motorista/painel', { method: 'PUT', body: { display_name: name, phone, municipality_id: city?.id } }), onSuccess: (r) => qc.setQueryData(['mdq-driver'], r) })
  if (!token) return <Screen><LoginBox /></Screen>
  return (
    <Screen>
      <T muted>O passageiro vê só seu primeiro nome, sua foto do Google, seu veículo e sua nota. Telefone e documentos ficam com a equipe.</T>
      {d && <Row><T>Situação:</T><StatusPill status={d.status} /></Row>}
      <Card>
        <Field label="Nome completo (como na CNH)" value={name} onChangeText={setName} maxLength={80} />
        <Field label="Celular com DDD" value={phone} onChangeText={setPhone} keyboardType="phone-pad" maxLength={20} hint="Só a equipe vê. Vocês conversam pelo chat da corrida." />
        <CityPicker label="Cidade onde você roda" value={city} onChange={(c) => setCity(c)} />
        <ErrorText error={save.error} />
        <Btn label={d ? 'Salvar dados' : 'Criar meu cadastro'} busy={save.isPending} disabled={!city || name.trim().length < 3} onPress={() => save.mutate()} />
        {save.isSuccess && <T color={C.ok} small style={{ marginTop: 6 }}>Salvo.</T>}
      </Card>
      {d && <Vehicles d={d} />}
    </Screen>
  )
}

const EMPTY = { kind: 'car', plate: '', make: '', model: '', color: '', year: String(new Date().getFullYear()), seats: '4', cargo_note: '', categories: ['car'] as Category[] }

function Vehicles({ d }: { d: Driver }) {
  const c = useCatalog()
  const qc = useQueryClient()
  const [edit, setEdit] = useState<Vehicle | 'new' | null>(null)
  const [v, setV] = useState(EMPTY)
  useEffect(() => { if (edit === 'new') setV(EMPTY); else if (edit) setV({ ...edit, year: String(edit.year), seats: String(edit.seats), cargo_note: edit.cargo_note ?? '' }) }, [edit])
  const save = useMutation({
    mutationFn: () => api<{ data: Driver }>(edit === 'new' ? '/motorista/painel/veiculos' : `/motorista/painel/veiculos/${(edit as Vehicle).id}`, { method: edit === 'new' ? 'POST' : 'PUT', body: { ...v, year: Number(v.year), seats: Number(v.seats), cargo_note: v.cargo_note || null } }),
    onSuccess: (r) => { qc.setQueryData(['mdq-driver'], r); setEdit(null) },
  })
  const del = useMutation({ mutationFn: (id: number) => api<{ data: Driver }>(`/motorista/painel/veiculos/${id}`, { method: 'DELETE' }), onSuccess: (r) => qc.setQueryData(['mdq-driver'], r) })
  const allowed = (c?.categories ?? []).filter((k) => k.vehicle_kinds.includes(v.kind))
  return (
    <Card>
      <Row style={{ justifyContent: 'space-between' }}><T big>Veículos</T>{!edit && <Chip icon="add" label="Adicionar" onPress={() => setEdit('new')} />}</Row>
      {!d.vehicles.length && !edit && <T small muted>Cadastre pelo menos um veículo. Depois envie o CRLV dele em Documentos.</T>}
      {d.vehicles.map((x) => (
        <View key={x.id} style={{ backgroundColor: C.mist, borderRadius: 14, padding: 10, marginTop: 8, gap: 4 }}>
          <Row><T b style={{ fontFamily: 'monospace' }}>{x.plate}</T><T style={{ flex: 1 }}>{x.make} {x.model} {x.year}</T><StatusPill status={x.status} /></Row>
          <T small muted>{x.color} · {x.categories.map((k) => c?.categories.find((y) => y.key === k)?.name ?? k).join(', ')}</T>
          {x.review_note && <T small color={C.alert}>{x.review_note}</T>}
          <Row><Chip icon="create-outline" label="Editar" onPress={() => setEdit(x)} /><Chip icon="trash-outline" label="Remover" onPress={() => Alert.alert('Remover veículo?', `${x.plate}`, [{ text: 'Cancelar' }, { text: 'Remover', style: 'destructive', onPress: () => del.mutate(x.id) }])} /></Row>
        </View>
      ))}
      <ErrorText error={del.error} />
      {edit && (
        <View style={{ marginTop: 14, borderTopWidth: 1, borderColor: C.line, paddingTop: 12 }}>
          <T small b muted>TIPO</T>
          <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 6, marginVertical: 6 }}>
            {(Object.entries(c?.vehicle_kinds ?? {}) as [string, string][]).map(([k, l]) => <Chip key={k} label={l} on={v.kind === k} onPress={() => setV({ ...v, kind: k, seats: k === 'moto' ? '1' : v.seats, categories: (c?.categories ?? []).filter((x) => x.vehicle_kinds.includes(k)).slice(0, 1).map((x) => x.key) })} />)}
          </View>
          <Field label="Placa" value={v.plate} onChangeText={(t) => setV({ ...v, plate: t.toUpperCase() })} autoCapitalize="characters" maxLength={8} placeholder="ABC1D23" />
          <Row><View style={{ flex: 1 }}><Field label="Marca" value={v.make} onChangeText={(t) => setV({ ...v, make: t })} maxLength={40} /></View><View style={{ flex: 1 }}><Field label="Modelo" value={v.model} onChangeText={(t) => setV({ ...v, model: t })} maxLength={60} /></View></Row>
          <Row><View style={{ flex: 1 }}><Field label="Cor" value={v.color} onChangeText={(t) => setV({ ...v, color: t })} maxLength={30} /></View><View style={{ flex: 1 }}><Field label="Ano" value={v.year} onChangeText={(t) => setV({ ...v, year: t.replace(/\D/g, '') })} keyboardType="number-pad" maxLength={4} /></View></Row>
          {v.kind !== 'moto' && <Field label="Lugares" value={v.seats} onChangeText={(t) => setV({ ...v, seats: t.replace(/\D/g, '') })} keyboardType="number-pad" maxLength={2} />}
          {['utility', 'van', 'truck'].includes(v.kind) && <Field label="Carga (fretes)" value={v.cargo_note} onChangeText={(t) => setV({ ...v, cargo_note: t })} maxLength={120} placeholder="Ex.: baú 3 m³" />}
          <T small b muted>CATEGORIAS QUE VOCÊ ATENDE</T>
          <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 6, marginVertical: 6 }}>
            {allowed.map((k) => { const on = v.categories.includes(k.key); return <Chip key={k.key} icon={CAT_ICON[k.key]} label={k.name} on={on} onPress={() => setV({ ...v, categories: on ? v.categories.filter((x) => x !== k.key) : [...v.categories, k.key] })} /> })}
          </View>
          {v.categories.includes('xl') && Number(v.seats) < 6 && <Note tone="warn">Carro grande precisa de pelo menos 6 lugares.</Note>}
          <ErrorText error={save.error} />
          <Row><Btn kind="ghost" label="Cancelar" onPress={() => setEdit(null)} /><Btn label="Salvar veículo" busy={save.isPending} disabled={!v.categories.length} onPress={() => save.mutate()} style={{ flex: 1 }} /></Row>
          {edit !== 'new' && <T small muted style={{ marginTop: 6 }}>Trocar placa ou tipo manda o veículo de novo para conferência.</T>}
        </View>
      )}
      {!edit && <Pressable onPress={() => setEdit('new')} style={{ flexDirection: 'row', alignItems: 'center', gap: 6, marginTop: 10 }}><Ionicons name="add-circle-outline" size={18} /><T b>Adicionar veículo</T></Pressable>}
    </Card>
  )
}

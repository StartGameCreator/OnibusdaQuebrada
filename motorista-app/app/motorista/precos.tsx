import { useState } from 'react'
import { View } from 'react-native'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Ionicons } from '@expo/vector-icons'
import { api } from '@/api'
import { CAT_ICON, brl, moneyInput, parseMoney, useCatalog, useDriver } from '@/lib'
import { Btn, Card, Chip, ErrorText, Field, Row, Screen, T } from '@/components/ui'
import { C } from '@/theme'
import type { Category, Driver, Tariff } from '@/types'

export default function Tariffs() {
  const d = useDriver().data?.data
  const c = useCatalog()
  if (!d) return <Screen><T muted>Faça seu cadastro primeiro.</T></Screen>
  const cats = Array.from(new Set<Category>(d.vehicles.flatMap((v) => v.categories)))
  return (
    <Screen>
      <T muted>Você decide quanto cobra. O passageiro vê o preço de cada motorista antes de escolher. Valores em reais.</T>
      {!cats.length && <Card><T b>Cadastre um veículo e escolha as categorias primeiro.</T></Card>}
      {cats.map((k) => <TariffCard key={k} cat={k} name={c?.categories.find((x) => x.key === k)?.name ?? k} current={d.tariffs.find((t) => t.category === k)} />)}
    </Screen>
  )
}

function TariffCard({ cat, name, current }: { cat: Category; name: string; current?: Tariff }) {
  const qc = useQueryClient()
  const [f, setF] = useState({ base: moneyInput(current?.base_cents), km: moneyInput(current?.per_km_cents), min: moneyInput(current?.per_min_cents), minimum: moneyInput(current?.min_cents), helper: moneyInput(current?.helper_cents), active: current?.active ?? true })
  const body = () => ({ base_cents: parseMoney(f.base) ?? 0, per_km_cents: parseMoney(f.km) ?? 0, per_min_cents: parseMoney(f.min) ?? 0, min_cents: parseMoney(f.minimum) ?? 0, helper_cents: cat === 'freight' ? parseMoney(f.helper) ?? 0 : null, active: f.active })
  const save = useMutation({ mutationFn: () => api<{ data: Driver }>(`/motorista/painel/tarifas/${cat}`, { method: 'PUT', body: body() }), onSuccess: (r) => qc.setQueryData(['mdq-driver'], r) })
  const sim = useQuery({ queryKey: ['mdq-sim', cat, f.base, f.km, f.min, f.minimum], queryFn: () => api<{ data: { km: number; min: number; cents: number }[] }>('/motorista/painel/tarifas/simular', { method: 'POST', body: body() }), enabled: !!f.minimum })
  const money = (k: 'base' | 'km' | 'min' | 'minimum' | 'helper', label: string, hint?: string) => <View style={{ flex: 1 }}><Field label={`${label} (R$)`} hint={hint} value={f[k]} onChangeText={(t) => setF({ ...f, [k]: t })} keyboardType="decimal-pad" placeholder="0,00" /></View>
  return (
    <Card>
      <Row style={{ justifyContent: 'space-between', marginBottom: 8 }}><Row><Ionicons name={CAT_ICON[cat]} size={22} /><T big>{name}</T></Row><Chip label={f.active ? 'Atendo' : 'Pausada'} on={f.active} onPress={() => setF({ ...f, active: !f.active })} /></Row>
      <Row>{money('base', 'Bandeirada')}{money('km', 'Por km')}</Row>
      <Row>{money('min', 'Por minuto', 'Pode ser 0')}{money('minimum', 'Corrida mínima')}</Row>
      {cat === 'freight' && money('helper', 'Por ajudante')}
      <ErrorText error={save.error} />
      <Btn label={`Salvar tabela de ${name.toLowerCase()}`} busy={save.isPending} onPress={() => save.mutate()} />
      {save.isSuccess && <T small color={C.ok} style={{ marginTop: 6 }}>Tabela salva.</T>}
      {sim.data && <View style={{ backgroundColor: C.mist, borderRadius: 12, padding: 10, marginTop: 10 }}><T small b>Simulação</T>{sim.data.data.map((x) => <T key={x.km} small>{x.km} km / {x.min} min: <T small b>{brl(x.cents)}</T></T>)}</View>}
    </Card>
  )
}

import { useState } from 'react'
import { View } from 'react-native'
import { useQuery } from '@tanstack/react-query'
import { api } from '@/api'
import { STATUS_LABEL, brl, clock, day, useCatalog } from '@/lib'
import { Card, Chip, Row, Screen, T } from '@/components/ui'
import { C } from '@/theme'
import type { Ride } from '@/types'

type Earn = { total_cents: number; rides: number; by_method: Record<string, number>; by_day: { day: string; cents: number; rides: number }[] }

export default function Earnings() {
  const c = useCatalog()
  const [days, setDays] = useState(7)
  const e = useQuery({ queryKey: ['mdq-earn', days], queryFn: () => api<{ data: Earn }>(`/motorista/painel/ganhos?days=${days}`) }).data?.data
  const rides = useQuery({ queryKey: ['mdq-drv-rides'], queryFn: () => api<{ data: Ride[] }>('/motorista/painel/corridas') }).data?.data
  const max = Math.max(1, ...(e?.by_day.map((x) => x.cents) ?? [1]))
  return (
    <Screen>
      <Row>{[1, 7, 30].map((n) => <Chip key={n} label={n === 1 ? 'Hoje' : `${n} dias`} on={days === n} onPress={() => setDays(n)} />)}</Row>
      {e && <>
        <Row><Card style={{ flex: 1 }}><T small muted>Total recebido</T><T big>{brl(e.total_cents)}</T></Card><Card style={{ flex: 1 }}><T small muted>Corridas</T><T big>{e.rides}</T></Card></Row>
        <Card>{(Object.entries(e.by_method) as [string, number][]).map(([k, v]) => <Row key={k} style={{ justifyContent: 'space-between' }}><T>{c?.payments[k as 'cash'] ?? k}</T><T b>{brl(v)}</T></Row>)}{!Object.keys(e.by_method).length && <T muted>Sem corridas no período.</T>}</Card>
        {e.by_day.length > 1 && <Card style={{ gap: 6 }}>{e.by_day.map((x) => (
          <Row key={x.day}><T small muted style={{ width: 44 }}>{x.day.slice(8, 10)}/{x.day.slice(5, 7)}</T><View style={{ height: 16, borderRadius: 4, backgroundColor: C.ink, width: `${(x.cents / max) * 55}%` }} /><T small b style={{ marginLeft: 'auto' }}>{brl(x.cents)}</T></Row>
        ))}</Card>}
      </>}
      <T big style={{ marginTop: 8 }}>Corridas feitas</T>
      {rides?.map((r) => (
        <Card key={r.id}><T small muted>{day(r.times.created)} {clock(r.times.created)} · {r.category_label} · {r.code}</T><T small numberOfLines={1}>{r.origin.address} → {r.dest.address}</T>
          <Row style={{ justifyContent: 'space-between' }}><T small muted>{STATUS_LABEL[r.status]} · {r.payment_label}</T>{r.status === 'completed' && <T b>{brl(r.final_cents ?? 0)}</T>}</Row></Card>
      ))}
    </Screen>
  )
}

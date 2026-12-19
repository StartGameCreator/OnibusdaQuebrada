import { View } from 'react-native'
import { router, useLocalSearchParams } from 'expo-router'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { api } from '@/api'
import { STATUS_LABEL, brl, clock, day, km, mins, useCatalog } from '@/lib'
import { Avatar, Btn, Card, ErrorText, Note, Row, Screen, Stars, T } from '@/components/ui'
import { CopyBtn, RateBox } from '@/components/RideBits'
import { C } from '@/theme'
import type { Ride } from '@/types'

type Coupon = { id: number; code: string; benefit: string | null; merchant_name: string; valid: boolean }

export default function RideSummary() {
  const { id } = useLocalSearchParams<{ id: string }>()
  const c = useCatalog()
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['mdq-ride', Number(id)], queryFn: () => api<{ data: Ride }>(`/motorista/corridas/${id}`) })
  const coupons = useQuery({ queryKey: ['mdq-coupons'], queryFn: () => api<{ data: Coupon[] }>('/motorista/cupons') })
  const r = q.data?.data
  if (!r) return <Screen><ErrorText error={q.error} /></Screen>
  const mine = (coupons.data?.data ?? []).filter((x) => x.valid).slice(0, 3)
  return (
    <Screen title={STATUS_LABEL[r.status]}>
      <T muted>{r.category_label} · {day(r.times.created)} · código {r.code}</T>
      {['expired', 'declined'].includes(r.status) && <Card><T>{r.driver?.name ?? 'O motorista'} não pôde aceitar. Escolha outro motorista.</T><Btn kind="primary" label="Escolher outro motorista" style={{ marginTop: 10 }} onPress={() => router.replace('/')} /></Card>}
      {r.status === 'cancelled' && <Card><T>Corrida cancelada{r.cancelled_by === 'driver' ? ' pelo motorista' : r.cancelled_by === 'passenger' ? ' por você' : ''}{r.cancel_reason ? `: ${r.cancel_reason}` : ''}.</T><Btn kind="primary" label="Pedir outra corrida" style={{ marginTop: 10 }} onPress={() => router.replace('/')} /></Card>}
      <Card>
        <T><T b color={C.ok}>● </T>{r.origin.address}</T>
        <T><T b>■ </T>{r.dest.address}</T>
        <T small muted style={{ marginTop: 6 }}>{km(r.distance_m)} · {mins(r.duration_s)}{r.times.started && r.times.completed ? ` · embarque ${clock(r.times.started)}, chegada ${clock(r.times.completed)}` : ''}</T>
        {r.driver && <Row style={{ marginTop: 10, borderTopWidth: 1, borderColor: C.mist, paddingTop: 10 }}>
          <Avatar url={r.driver.avatar} name={r.driver.name} size={42} />
          <View style={{ flex: 1 }}><Row><T b>{r.driver.name}</T><Stars value={r.driver.rating} /></Row><T small muted>{r.vehicle?.make} {r.vehicle?.model} · {r.vehicle?.plate}</T></View>
          {r.status === 'completed' && <View style={{ alignItems: 'flex-end' }}><T small muted>{r.payment_label}</T><T big>{brl(r.final_cents ?? 0)}</T></View>}
        </Row>}
      </Card>
      {r.status === 'completed' && r.pix && <Card><T b>Pix do motorista</T><T style={{ fontFamily: 'monospace' }}>{r.pix.pix_key}</T>{r.pix.pix_name && <T small>Em nome de {r.pix.pix_name}</T>}<View style={{ alignSelf: 'flex-start', marginTop: 6 }}><CopyBtn text={r.pix.pix_key} label="Copiar chave Pix" /></View></Card>}
      {r.status === 'completed' && !r.rated?.includes('passenger') && c && <RateBox url={`/motorista/corridas/${r.id}/avaliar`} tags={c.rating_tags.driver} who={`a corrida com ${r.driver?.name ?? 'o motorista'}`} onDone={() => void qc.invalidateQueries({ queryKey: ['mdq-ride', r.id] })} />}
      {r.status === 'completed' && r.rated?.includes('passenger') && <Note tone="ok">Obrigado pela avaliação!</Note>}
      {r.status === 'completed' && !!mine.length && <Card><T b>Cupons de lojas liberados</T>{mine.map((x) => <T key={x.id} small style={{ marginTop: 6 }}><T small b>{x.merchant_name}</T>: {x.benefit} — código <T small b>{x.code}</T></T>)}<Btn kind="ghost" label="Ver todos os cupons" style={{ marginTop: 8 }} onPress={() => router.push('/cupons')} /></Card>}
    </Screen>
  )
}

import { Linking, View } from 'react-native'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { api } from '@/api'
import { Card, Chip, Row, Screen, T } from '@/components/ui'
import { C } from '@/theme'

type Coupon = { id: number; code: string; title: string; benefit: string | null; merchant_name: string; merchant_url: string | null; merchant_address: string | null; valid: boolean; used_at: string | null }

export default function Coupons() {
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['mdq-coupons'], queryFn: () => api<{ data: Coupon[] }>('/motorista/cupons') })
  const used = useMutation({ mutationFn: (id: number) => api(`/motorista/cupons/${id}/usado`, { method: 'POST' }), onSuccess: () => void qc.invalidateQueries({ queryKey: ['mdq-coupons'] }) })
  return (
    <Screen>
      <T muted>Cupons de lojistas da quebrada liberados nas suas corridas. Mostre o código na loja.</T>
      {q.data && !q.data.data.length && <Card><T b>Nenhum cupom ainda.</T><T small muted>Faça corridas para liberar benefícios das lojas parceiras.</T></Card>}
      {q.data?.data.map((x) => (
        <Card key={x.id} style={{ borderWidth: 2, borderStyle: 'dashed', borderColor: x.valid ? C.ink : C.line, opacity: x.valid ? 1 : 0.6 }}>
          <T small b muted>{x.merchant_name.toUpperCase()}</T><T b>{x.title}</T>{x.benefit && <T small>{x.benefit}</T>}
          <T big style={{ letterSpacing: 4, fontFamily: 'monospace', marginTop: 6 }}>{x.code}</T>
          {x.merchant_address && <T small muted>{x.merchant_address}</T>}
          <View style={{ marginTop: 8 }}><Row style={{ flexWrap: 'wrap' }}>
            {x.merchant_url && <Chip icon="open-outline" label="Ver loja" onPress={() => void Linking.openURL(x.merchant_url!)} />}
            {x.valid ? <Chip label="Marcar como usado" onPress={() => used.mutate(x.id)} /> : <Chip label={x.used_at ? 'Usado' : 'Vencido'} />}
          </Row></View>
        </Card>
      ))}
    </Screen>
  )
}

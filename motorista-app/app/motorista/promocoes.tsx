import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { api } from '@/api'
import { brl, useDriver } from '@/lib'
import { Btn, Card, ErrorText, Screen, T } from '@/components/ui'
import { C } from '@/theme'
import type { Promo } from '@/types'

export default function DriverPromos() {
  const d = useDriver().data?.data
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['mdq-drv-promos'], queryFn: () => api<{ data: Promo[] }>('/motorista/painel/promocoes'), enabled: d?.status === 'approved' })
  const join = useMutation({ mutationFn: ({ id, on }: { id: number; on: boolean }) => api(`/motorista/painel/promocoes/${id}`, { method: 'POST', body: { join: on } }), onSuccess: () => void qc.invalidateQueries({ queryKey: ['mdq-drv-promos'] }) })
  if (d?.status !== 'approved') return <Screen><T muted>Disponível depois que seu cadastro for aprovado.</T></Screen>
  return (
    <Screen>
      <T muted>Cupons de loja são liberados para seus passageiros sem custo para você. Descontos na corrida só valem se você aderir — e saem do seu preço.</T>
      <ErrorText error={join.error} />
      {q.data && !q.data.data.length && <Card><T b>Nenhuma promoção ativa na sua região agora.</T></Card>}
      {q.data?.data.map((p) => (
        <Card key={p.id}>
          <T small muted>{p.merchant_name}</T><T b>{p.title}</T>
          <T small>{p.kind === 'store_coupon' ? p.benefit : p.discount_percent ? `${p.discount_percent}% de desconto${p.max_discount_cents ? ` (até ${brl(p.max_discount_cents)})` : ''}` : p.discount_cents ? `${brl(p.discount_cents)} de desconto` : ''}</T>
          {p.kind === 'ride_discount'
            ? <Btn kind={p.joined ? 'ghost' : 'dark'} label={p.joined ? 'Sair da promoção' : 'Aderir (eu banco o desconto)'} style={{ marginTop: 10 }} onPress={() => join.mutate({ id: p.id, on: !p.joined })} />
            : <T small color={C.ok} style={{ marginTop: 6 }}>Cupom da loja — automático para seus passageiros.</T>}
        </Card>
      ))}
    </Screen>
  )
}

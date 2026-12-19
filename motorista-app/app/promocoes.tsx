import { useState } from 'react'
import { Linking } from 'react-native'
import { useQuery } from '@tanstack/react-query'
import { api } from '@/api'
import { brl, day, km } from '@/lib'
import { CityPicker } from '@/components/CityPicker'
import { Card, Chip, Screen, T } from '@/components/ui'
import type { Promo } from '@/types'

export default function Promos() {
  const [city, setCity] = useState<{ id: number; name: string; uf: string } | null>(null)
  const q = useQuery({ queryKey: ['mdq-promos', city?.id], queryFn: () => api<{ data: Promo[] }>(`/motorista/promocoes${city ? `?municipality_id=${city.id}&uf=${city.uf}` : ''}`) })
  return (
    <Screen>
      <T muted>Lojistas parceiros dão benefícios para quem anda com os motoristas da quebrada. Alguns motoristas também dão desconto na corrida.</T>
      <CityPicker label="Sua cidade" value={city} onChange={(c) => setCity(c)} />
      {q.data && !q.data.data.length && <Card><T b>Nenhuma promoção ativa por aqui agora.</T></Card>}
      {q.data?.data.map((p) => (
        <Card key={p.id}>
          <T small b>{p.kind === 'store_coupon' ? 'CUPOM NA LOJA' : 'DESCONTO NA CORRIDA'}</T>
          <T small muted>{p.merchant_name}</T><T b>{p.title}</T>{p.description && <T small>{p.description}</T>}
          <T style={{ marginTop: 4 }}>{p.kind === 'store_coupon' ? p.benefit : p.discount_percent ? `${p.discount_percent}% de desconto${p.max_discount_cents ? ` (até ${brl(p.max_discount_cents)})` : ''}` : p.discount_cents ? `${brl(p.discount_cents)} de desconto` : ''}</T>
          <T small muted>{p.kind === 'store_coupon' ? `Liberado ao terminar uma corrida${p.radius_m ? ` a até ${km(p.radius_m)} da loja` : ''}.` : `Vale com os ${p.drivers ?? 0} motorista(s) que aderiram.`}{p.ends_at ? ` Até ${day(p.ends_at)}.` : ''}</T>
          {p.used && <T small b>Você já usou esta promoção.</T>}
          {p.merchant_url && <Chip icon="open-outline" label="Ver loja" onPress={() => void Linking.openURL(p.merchant_url!)} />}
        </Card>
      ))}
    </Screen>
  )
}

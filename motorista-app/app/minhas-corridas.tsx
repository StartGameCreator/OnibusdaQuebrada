import { Pressable, View } from 'react-native'
import { router } from 'expo-router'
import { useQuery } from '@tanstack/react-query'
import { api } from '@/api'
import { STATUS_LABEL, brl, clock, day } from '@/lib'
import { Card, ErrorText, Screen, T } from '@/components/ui'
import type { Ride } from '@/types'

export default function MyRides() {
  const q = useQuery({ queryKey: ['mdq-my-rides'], queryFn: () => api<{ data: Ride[] }>('/motorista/corridas') })
  return (
    <Screen>
      <ErrorText error={q.error} />
      {q.data && !q.data.data.length && <Card><T b>Nenhuma corrida ainda.</T></Card>}
      {q.data?.data.map((r) => (
        <Pressable key={r.id} onPress={() => router.push(`/corrida/${r.id}`)}>
          <Card style={{ flexDirection: 'row', alignItems: 'center', gap: 10 }}>
            <View style={{ flex: 1 }}><T small muted>{day(r.times.created)} · {clock(r.times.created)} · {r.category_label}</T><T b numberOfLines={1}>{r.dest.address}</T><T small muted>{r.driver?.name ?? '—'} · {STATUS_LABEL[r.status]}</T></View>
            {r.status === 'completed' && <T b>{brl(r.final_cents ?? 0)}</T>}
          </Card>
        </Pressable>
      ))}
    </Screen>
  )
}

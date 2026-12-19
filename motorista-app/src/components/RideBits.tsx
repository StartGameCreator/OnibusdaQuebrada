import { useEffect, useState } from 'react'
import { Pressable, ScrollView, TextInput, View } from 'react-native'
import { useMutation } from '@tanstack/react-query'
import { Ionicons } from '@expo/vector-icons'
import * as Clipboard from 'expo-clipboard'
import { api } from '@/api'
import { clock } from '@/lib'
import { C } from '@/theme'
import { Btn, Chip, ErrorText, T, s } from './ui'
import type { Ride } from '@/types'

export function RideChat({ ride, me, url, onSent }: { ride: Ride; me: 'passenger' | 'driver'; url: string; onSent: () => void }) {
  const [body, setBody] = useState('')
  const send = useMutation({ mutationFn: () => api(url, { method: 'POST', body: { body } }), onSuccess: () => { setBody(''); onSent() } })
  const open = ['accepted', 'arrived', 'in_progress'].includes(ride.status)
  const quick = me === 'passenger' ? ['Estou descendo', 'Estou na frente', 'Pode esperar 2 min?'] : ['Cheguei', 'Estou a caminho', 'Não encontrei, pode me orientar?']
  return (
    <View style={{ backgroundColor: C.mist, borderRadius: 16, padding: 12, gap: 6 }}>
      <T small b muted>MENSAGENS</T>
      <ScrollView style={{ maxHeight: 150 }}>
        {!ride.messages?.length && <T small muted>Combine o embarque por aqui. Não passe dados pessoais.</T>}
        {ride.messages?.map((m) => (
          <View key={m.id} style={{ alignItems: m.from === me ? 'flex-end' : 'flex-start', marginVertical: 2 }}>
            <View style={{ backgroundColor: m.from === me ? C.ink : C.paper, borderRadius: 14, paddingHorizontal: 10, paddingVertical: 6, maxWidth: '82%' }}>
              <T small color={m.from === me ? C.paper : C.ink}>{m.body}  <T small muted>{clock(m.at)}</T></T>
            </View>
          </View>
        ))}
      </ScrollView>
      {open && <>
        <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: 6 }}>{quick.map((q) => <Chip key={q} label={q} onPress={() => setBody(q)} />)}</ScrollView>
        <View style={{ flexDirection: 'row', gap: 8 }}>
          <TextInput value={body} onChangeText={setBody} maxLength={500} placeholder="Escreva uma mensagem" style={[s.input, { flex: 1, minHeight: 44 }]} placeholderTextColor="#9ca3af" />
          <Pressable onPress={() => body.trim() && send.mutate()} accessibilityLabel="Enviar" style={{ width: 44, height: 44, borderRadius: 12, backgroundColor: C.ink, alignItems: 'center', justifyContent: 'center' }}><Ionicons name="send" size={18} color={C.brand} /></Pressable>
        </View>
        <ErrorText error={send.error} />
      </>}
    </View>
  )
}

export function RateBox({ url, tags, who, onDone }: { url: string; tags: string[]; who: string; onDone: () => void }) {
  const [stars, setStars] = useState(0)
  const [chosen, setChosen] = useState<string[]>([])
  const [comment, setComment] = useState('')
  const send = useMutation({ mutationFn: () => api(url, { method: 'POST', body: { stars, tags: chosen, comment: comment || null } }), onSuccess: onDone })
  return (
    <View style={{ backgroundColor: C.mist, borderRadius: 16, padding: 14, gap: 8 }}>
      <T b>Como foi {who}?</T>
      <View style={{ flexDirection: 'row', gap: 4 }}>{[1, 2, 3, 4, 5].map((n) => <Pressable key={n} onPress={() => setStars(n)} accessibilityLabel={`${n} estrelas`}><Ionicons name={n <= stars ? 'star' : 'star-outline'} size={34} color={n <= stars ? C.star : '#d4d4d4'} /></Pressable>)}</View>
      {stars > 0 && <>
        <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 6 }}>{tags.map((t) => <Chip key={t} label={t} on={chosen.includes(t)} onPress={() => setChosen((c) => (c.includes(t) ? c.filter((x) => x !== t) : [...c, t]))} />)}</View>
        <TextInput value={comment} onChangeText={setComment} maxLength={400} placeholder="Comentário (opcional)" multiline style={[s.input, { minHeight: 60, textAlignVertical: 'top' }]} placeholderTextColor="#9ca3af" />
        <Btn label="Enviar avaliação" onPress={() => send.mutate()} busy={send.isPending} />
        <ErrorText error={send.error} />
      </>}
    </View>
  )
}

export function CopyBtn({ text, label }: { text: string; label: string }) {
  const [ok, setOk] = useState(false)
  return <Chip icon={ok ? 'checkmark' : 'copy-outline'} label={ok ? 'Copiado' : label} onPress={() => { void Clipboard.setStringAsync(text).then(() => { setOk(true); setTimeout(() => setOk(false), 2000) }) }} />
}

export function useCountdown(iso: string | null | undefined): number {
  const [now, setNow] = useState(() => Date.now())
  useEffect(() => { if (!iso) return; const t = setInterval(() => setNow(Date.now()), 500); return () => clearInterval(t) }, [iso])
  return iso ? Math.max(0, Math.ceil((new Date(iso).getTime() - now) / 1000)) : 0
}

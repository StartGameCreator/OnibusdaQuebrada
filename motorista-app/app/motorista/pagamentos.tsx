import { useEffect, useState } from 'react'
import { View } from 'react-native'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import * as WebBrowser from 'expo-web-browser'
import { api } from '@/api'
import { day, useDriver } from '@/lib'
import { Btn, Card, Chip, ErrorText, Field, Note, Row, Screen, T } from '@/components/ui'
import { C } from '@/theme'
import type { Driver } from '@/types'

const TYPES = [['cpf', 'CPF'], ['cnpj', 'CNPJ'], ['phone', 'Celular'], ['email', 'E-mail'], ['random', 'Aleatória']] as const

export default function Payments() {
  const d = useDriver().data?.data
  const qc = useQueryClient()
  const [f, setF] = useState({ cash: true, pix: false, card: false, key: '', type: 'cpf', name: '' })
  useEffect(() => { if (d) setF((x) => ({ ...x, cash: d.accepts_cash, pix: d.accepts_pix, card: d.accepts_card, type: d.pix_key_type ?? 'cpf', name: d.pix_name ?? '' })) }, [d?.id]) // eslint-disable-line react-hooks/exhaustive-deps
  const save = useMutation({ mutationFn: () => api<{ data: Driver }>('/motorista/painel/pagamentos', { method: 'PUT', body: { accepts_cash: f.cash, accepts_pix: f.pix, accepts_card: f.card, pix_key: f.key || null, pix_key_type: f.key ? f.type : null, pix_name: f.name || null } }),
    onSuccess: (r) => { qc.setQueryData(['mdq-driver'], r); setF((x) => ({ ...x, key: '' })) } })
  const mp = useQuery({ queryKey: ['mdq-mp'], queryFn: () => api<{ data: { configured: boolean; status: string; connected_at: string | null } }>('/motorista/painel/mercadopago'), enabled: !!d })
  const connect = useMutation({ mutationFn: () => api<{ data: { url: string } }>('/motorista/painel/mercadopago/conectar', { method: 'POST' }), onSuccess: async (r) => { await WebBrowser.openBrowserAsync(r.data.url); void mp.refetch() } })
  const disconnect = useMutation({ mutationFn: () => api('/motorista/painel/mercadopago', { method: 'DELETE' }), onSuccess: () => void mp.refetch() })
  if (!d) return <Screen><T muted>Faça seu cadastro primeiro.</T></Screen>
  const m = mp.data?.data
  return (
    <Screen>
      <T muted>Nesta fase o passageiro paga direto a você. A Daquebrada não fica com nenhuma parte.</T>
      <Card>
        <T big>Como você recebe</T>
        <Row style={{ flexWrap: 'wrap', marginVertical: 10 }}>
          <Chip icon="cash-outline" label="Dinheiro" on={f.cash} onPress={() => setF({ ...f, cash: !f.cash })} />
          <Chip icon="qr-code-outline" label="Pix" on={f.pix} onPress={() => setF({ ...f, pix: !f.pix })} />
          <Chip icon="card-outline" label="Minha maquininha" on={f.card} onPress={() => setF({ ...f, card: !f.card })} />
        </Row>
        {f.pix && <View>
          <T small b muted>TIPO DA CHAVE</T>
          <Row style={{ flexWrap: 'wrap', marginVertical: 6 }}>{TYPES.map(([k, l]) => <Chip key={k} label={l} on={f.type === k} onPress={() => setF({ ...f, type: k })} />)}</Row>
          <Field label={d.pix_key_masked ? `Chave atual: ${d.pix_key_masked}` : 'Chave Pix'} value={f.key} onChangeText={(t) => setF({ ...f, key: t })} autoCapitalize="none" placeholder={d.pix_key_masked ? 'Deixe vazio para manter' : ''} hint="Aparece para o passageiro só quando a viagem começa." />
          <Field label="Nome que aparece no Pix" value={f.name} onChangeText={(t) => setF({ ...f, name: t })} maxLength={80} />
        </View>}
        <ErrorText error={save.error} />
        <Btn label="Salvar formas de pagamento" busy={save.isPending} onPress={() => save.mutate()} />
        {save.isSuccess && <T small color={C.ok} style={{ marginTop: 6 }}>Salvo.</T>}
      </Card>
      <Card>
        <T big>Mercado Pago (em preparação)</T>
        <T small muted style={{ marginTop: 4 }}>Ligue sua conta para, numa próxima fase, receber pelo app direto na sua conta. Por enquanto nada é cobrado pelo app.</T>
        {m && !m.configured && <Note tone="warn">A equipe ainda não ativou a ligação com o Mercado Pago.</Note>}
        {m?.configured && (m.status === 'connected'
          ? <Row style={{ marginTop: 10 }}><Note tone="ok">{`Ligada desde ${day(m.connected_at)}`}</Note><Chip label="Desligar" onPress={() => disconnect.mutate()} /></Row>
          : <Btn label="Ligar minha conta Mercado Pago" icon="open-outline" style={{ marginTop: 10 }} busy={connect.isPending} onPress={() => connect.mutate()} />)}
        <ErrorText error={connect.error} />
      </Card>
    </Screen>
  )
}

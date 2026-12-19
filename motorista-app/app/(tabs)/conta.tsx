import { Linking, Pressable, View } from 'react-native'
import { router } from 'expo-router'
import { useQueryClient } from '@tanstack/react-query'
import { Ionicons } from '@expo/vector-icons'
import { useAuth } from '@/stores'
import { useDriver, useUser } from '@/lib'
import { ECOSYSTEM } from '@/ecosystem'
import { WEB_URL } from '@/api'
import { Avatar, LoginBox, Row, Screen, StatusPill, T, s } from '@/components/ui'
import { C } from '@/theme'

type Item = [keyof typeof Ionicons.glyphMap, string, () => void]

function Group({ title, items }: { title: string; items: Item[] }) {
  return (
    <View style={[s.card, { paddingVertical: 6 }]}>
      <T small b muted style={{ marginTop: 6, marginBottom: 2 }}>{title.toUpperCase()}</T>
      {items.map(([icon, label, go]) => (
        <Pressable key={label} onPress={go} accessibilityRole="button" style={{ flexDirection: 'row', alignItems: 'center', gap: 12, paddingVertical: 12 }}>
          <Ionicons name={icon} size={20} /><T style={{ flex: 1 }}>{label}</T><Ionicons name="chevron-forward" size={16} color={C.grey} />
        </Pressable>
      ))}
    </View>
  )
}

export default function AccountTab() {
  const token = useAuth((st) => st.token)
  const qc = useQueryClient()
  const user = useUser()
  const d = useDriver().data?.data
  const go = (to: string) => () => router.push(to as never)
  const web = (path: string) => () => void Linking.openURL(`${WEB_URL}${path}`)
  return (
    <Screen>
      {!token ? <LoginBox /> : user && (
        <Row style={[s.card]}><Avatar url={user.avatar_url} name={user.name} size={52} /><View style={{ flex: 1 }}><T b>{user.name}</T>{d && <Row style={{ marginTop: 4 }}><T small muted>Motorista:</T><StatusPill status={d.status} /></Row>}</View></Row>
      )}
      {token && <Group title="Passageiro" items={[['time-outline', 'Minhas corridas', go('/minhas-corridas')], ['ticket-outline', 'Meus cupons', go('/cupons')], ['pricetags-outline', 'Promoções das lojas', go('/promocoes')]]} />}
      {token && <Group title="Motorista" items={[
        ['car-outline', d ? 'Cadastro e veículos' : 'Quero ser motorista', go('/motorista/cadastro')],
        ...(d ? [
          ['document-text-outline', 'Documentos', go('/motorista/documentos')], ['list-outline', 'Minha tabela de preços', go('/motorista/precos')],
          ['wallet-outline', 'Pagamentos (Pix e Mercado Pago)', go('/motorista/pagamentos')], ['cash-outline', 'Ganhos e corridas', go('/motorista/ganhos')], ['pricetag-outline', 'Promoções com lojistas', go('/motorista/promocoes')],
        ] as Item[] : []),
      ]} />}
      <Group title="Ajuda" items={[['help-circle-outline', 'Como funciona', web('/como-funciona')], ['shield-checkmark-outline', 'Segurança', web('/seguranca')], ['lock-closed-outline', 'Privacidade', web('/privacidade')]]} />
      <View style={[s.card, { backgroundColor: C.ink }]}>
        <T small b color={C.grey}>ECOSSISTEMA DAQUEBRADA</T>
        <Pressable onPress={() => void Linking.openURL(ECOSYSTEM.lojas.url)} style={{ backgroundColor: C.brand, borderRadius: 14, padding: 12, marginVertical: 8 }}><T b>{ECOSYSTEM.lojas.name} · {ECOSYSTEM.lojas.badge}</T><T small>{ECOSYSTEM.lojas.tagline}</T></Pressable>
        {[ECOSYSTEM.onibus, ECOSYSTEM.radio, ECOSYSTEM.noticias, ECOSYSTEM.imoveis, ECOSYSTEM.gambiras, ECOSYSTEM.carangos, ECOSYSTEM.cultura, ECOSYSTEM.profissionais, ECOSYSTEM.cursos, ECOSYSTEM.eventos, ECOSYSTEM.politica, ECOSYSTEM.anuncie].map((e) => (
          <Pressable key={e.url} onPress={() => void Linking.openURL(e.url)} style={{ paddingVertical: 9 }}><T b color={C.paper}>{e.name}</T><T small color={C.grey}>{e.tagline}</T></Pressable>
        ))}
      </View>
      {token && <Pressable onPress={() => { void useAuth.getState().clear().then(() => qc.clear()) }} style={{ padding: 14, alignItems: 'center' }}><T color={C.alert} b>Sair</T></Pressable>}
      <T small muted center>Motorista da Quebrada · daquebrada.app.br</T>
    </Screen>
  )
}

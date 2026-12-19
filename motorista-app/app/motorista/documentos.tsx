import { useState } from 'react'
import { Alert, View } from 'react-native'
import { useQueryClient } from '@tanstack/react-query'
import * as ImagePicker from 'expo-image-picker'
import * as DocumentPicker from 'expo-document-picker'
import { apiUpload } from '@/api'
import { day, useCatalog, useDriver } from '@/lib'
import { Card, Chip, Note, Row, Screen, StatusPill, T } from '@/components/ui'
import { C } from '@/theme'
import type { Driver, Vehicle } from '@/types'

type Picked = { uri: string; name: string; type: string }

async function pick(kind: string, how: 'camera' | 'gallery' | 'pdf'): Promise<Picked | null> {
  if (how === 'pdf') {
    const r = await DocumentPicker.getDocumentAsync({ type: ['application/pdf', 'image/*'], copyToCacheDirectory: true })
    if (r.canceled) return null
    const a = r.assets[0]
    return { uri: a.uri, name: a.name, type: a.mimeType ?? 'application/pdf' }
  }
  const perm = how === 'camera' ? await ImagePicker.requestCameraPermissionsAsync() : await ImagePicker.requestMediaLibraryPermissionsAsync()
  if (!perm.granted) { Alert.alert('Permissão negada', how === 'camera' ? 'Permita a câmera para fotografar o documento.' : 'Permita o acesso às fotos.'); return null }
  const opts: ImagePicker.ImagePickerOptions = { mediaTypes: ['images'], quality: 0.85, cameraType: kind === 'selfie' ? ImagePicker.CameraType.front : ImagePicker.CameraType.back, exif: false }
  const r = how === 'camera' ? await ImagePicker.launchCameraAsync(opts) : await ImagePicker.launchImageLibraryAsync(opts)
  if (r.canceled) return null
  const a = r.assets[0]
  return { uri: a.uri, name: a.fileName ?? `${kind}.jpg`, type: a.mimeType ?? 'image/jpeg' }
}

export default function Docs() {
  const d = useDriver().data?.data
  const c = useCatalog()
  const qc = useQueryClient()
  const [busy, setBusy] = useState<string | null>(null)
  const [err, setErr] = useState<string | null>(null)
  if (!d) return <Screen><T muted>Faça seu cadastro primeiro.</T></Screen>
  const send = async (kind: string, how: 'camera' | 'gallery' | 'pdf', vehicle?: Vehicle) => {
    const file = await pick(kind, how)
    if (!file) return
    const key = `${kind}${vehicle?.id ?? ''}`
    setBusy(key); setErr(null)
    try {
      const r = await apiUpload<{ data: Driver }>('/motorista/painel/documentos', { kind, ...(vehicle ? { vehicle_id: String(vehicle.id) } : {}) }, file)
      qc.setQueryData(['mdq-driver'], r)
    } catch (e) { setErr((e as Error).message) } finally { setBusy(null) }
  }
  const row = (kind: string, label: string, vehicle?: Vehicle) => {
    const doc = d.docs.find((x) => x.kind === kind && (vehicle ? x.vehicle_id === vehicle.id : !x.vehicle_id))
    const key = `${kind}${vehicle?.id ?? ''}`
    return (
      <View key={key} style={{ backgroundColor: C.mist, borderRadius: 14, padding: 12, gap: 6 }}>
        <T b>{label}{vehicle ? ` — ${vehicle.plate}` : ''}</T>
        {doc ? <Row><T small muted>Enviado em {day(doc.sent_at)}</T><StatusPill status={doc.status} /></Row> : <T small muted>Ainda não enviado</T>}
        {doc?.note && <T small color={C.alert}>{doc.note}</T>}
        <Row style={{ flexWrap: 'wrap', opacity: busy === key ? 0.4 : 1 }}>
          <Chip icon="camera-outline" label={kind === 'selfie' ? 'Tirar selfie' : 'Fotografar'} onPress={() => void send(kind, 'camera', vehicle)} />
          {kind !== 'selfie' && <Chip icon="images-outline" label="Galeria" onPress={() => void send(kind, 'gallery', vehicle)} />}
          {kind !== 'selfie' && <Chip icon="document-outline" label="PDF" onPress={() => void send(kind, 'pdf', vehicle)} />}
        </Row>
      </View>
    )
  }
  return (
    <Screen>
      <T muted>Fotos nítidas, sem reflexo. Só a equipe vê, em arquivo privado; antecedentes e selfie são apagados depois da aprovação.</T>
      <Card style={{ gap: 10 }}>
        {row('cnh', c?.docs.cnh ?? 'CNH com EAR')}
        {row('criminal', c?.docs.criminal ?? 'Antecedentes criminais')}
        {row('selfie', c?.docs.selfie ?? 'Selfie com a CNH')}
        {d.vehicles.map((v) => row('crlv', c?.docs.crlv ?? 'CRLV', v))}
        {!d.vehicles.length && <T small muted>Cadastre um veículo para enviar o CRLV.</T>}
        {err && <T color={C.alert}>{err}</T>}
      </Card>
      <Note>CNH com EAR: a observação "Exerce Atividade Remunerada" precisa estar na CNH. Antecedentes: certidão da Polícia Federal ou da Polícia Civil do seu estado, dos últimos 90 dias.</Note>
    </Screen>
  )
}

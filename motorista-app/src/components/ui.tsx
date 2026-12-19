import { type ReactNode } from 'react'
import { ActivityIndicator, Image, Pressable, ScrollView, StyleSheet, Text, TextInput, View, type StyleProp, type TextInputProps, type ViewStyle } from 'react-native'
import { SafeAreaView } from 'react-native-safe-area-context'
import { Ionicons } from '@expo/vector-icons'
import * as WebBrowser from 'expo-web-browser'
import { useQueryClient } from '@tanstack/react-query'
import { API_URL, api } from '@/api'
import { useAuth } from '@/stores'
import { C, R } from '@/theme'

export function Screen({ title, children, scroll = true }: { title?: string; children: ReactNode; scroll?: boolean }) {
  const body = <>{title && <Text style={s.h1}>{title}</Text>}{children}</>
  return (
    <SafeAreaView style={s.screen} edges={['bottom', 'left', 'right']}>
      {scroll ? <ScrollView contentContainerStyle={s.pad} keyboardShouldPersistTaps="handled">{body}</ScrollView> : <View style={[s.pad, { flex: 1 }]}>{body}</View>}
    </SafeAreaView>
  )
}

export function Card({ children, style }: { children: ReactNode; style?: StyleProp<ViewStyle> }) {
  return <View style={[s.card, style]}>{children}</View>
}

export function T({ children, b, muted, small, big, center, color, style, numberOfLines }: { children: ReactNode; b?: boolean; muted?: boolean; small?: boolean; big?: boolean; center?: boolean; color?: string; style?: object; numberOfLines?: number }) {
  return <Text numberOfLines={numberOfLines} style={[{ color: color ?? (muted ? C.grey : C.ink), fontSize: big ? 22 : small ? 12.5 : 15, fontWeight: b || big ? '800' : '400', textAlign: center ? 'center' : 'left' }, style]}>{children}</Text>
}

export function Btn({ label, onPress, kind = 'dark', disabled, busy, icon, style }: {
  label: string; onPress: () => void; kind?: 'dark' | 'primary' | 'ghost' | 'danger' | 'ok'; disabled?: boolean; busy?: boolean; icon?: keyof typeof Ionicons.glyphMap; style?: StyleProp<ViewStyle>
}) {
  const bg = { dark: C.ink, primary: C.brand, ghost: 'transparent', danger: C.alert, ok: C.ok }[kind]
  const fg = kind === 'primary' || kind === 'ghost' ? C.ink : kind === 'dark' ? C.paper : '#fff'
  return (
    <Pressable accessibilityRole="button" accessibilityLabel={label} onPress={onPress} disabled={disabled || busy}
      style={({ pressed }) => [s.btn, { backgroundColor: bg, opacity: disabled ? 0.45 : pressed ? 0.85 : 1, borderWidth: kind === 'ghost' ? 1 : 0, borderColor: C.line }, style]}>
      {busy ? <ActivityIndicator color={fg} /> : <>{icon && <Ionicons name={icon} size={19} color={fg} />}<Text style={{ color: fg, fontWeight: '700', fontSize: 16 }}>{label}</Text></>}
    </Pressable>
  )
}

export function Chip({ label, on, onPress, icon }: { label: string; on?: boolean; onPress?: () => void; icon?: keyof typeof Ionicons.glyphMap }) {
  return (
    <Pressable onPress={onPress} accessibilityRole="button" accessibilityState={{ selected: !!on }} style={[s.chip, on && { backgroundColor: C.ink, borderColor: C.ink }]}>
      {icon && <Ionicons name={icon} size={15} color={on ? C.paper : C.ink} />}<Text style={{ color: on ? C.paper : C.ink, fontWeight: '600', fontSize: 13 }}>{label}</Text>
    </Pressable>
  )
}

export function Field({ label, hint, ...p }: TextInputProps & { label: string; hint?: string }) {
  return (
    <View style={{ marginBottom: 12 }}>
      <Text style={s.label}>{label}</Text>
      <TextInput placeholderTextColor="#9ca3af" {...p} style={[s.input, p.multiline && { minHeight: 70, textAlignVertical: 'top', paddingTop: 10 }, p.style]} />
      {hint && <Text style={{ color: C.grey, fontSize: 12, marginTop: 3 }}>{hint}</Text>}
    </View>
  )
}

export function Stars({ value }: { value: number }) {
  return (
    <View style={{ flexDirection: 'row', alignItems: 'center', gap: 2 }} accessibilityLabel={`${value.toFixed(1)} de 5 estrelas`}>
      <Ionicons name="star" size={13} color={C.star} /><Text style={{ fontSize: 13, fontWeight: '700' }}>{value > 0 ? value.toFixed(1).replace('.', ',') : 'novo'}</Text>
    </View>
  )
}

export function Avatar({ url, name, size = 46 }: { url?: string | null; name: string; size?: number }) {
  const ini = name.split(/\s+/).filter(Boolean).slice(0, 2).map((w) => w[0]).join('').toUpperCase()
  if (url) return <Image source={{ uri: url }} style={{ width: size, height: size, borderRadius: size / 2 }} accessibilityIgnoresInvertColors />
  return <View style={{ width: size, height: size, borderRadius: size / 2, backgroundColor: C.ink, alignItems: 'center', justifyContent: 'center' }}><Text style={{ color: C.brand, fontWeight: '900', fontSize: size * 0.38 }}>{ini || '?'}</Text></View>
}

export function ErrorText({ error }: { error: unknown }) {
  if (!error) return null
  return <Text style={s.err} accessibilityRole="alert">{(error as Error).message}</Text>
}

export function Note({ children, tone = 'info' }: { children: ReactNode; tone?: 'info' | 'ok' | 'warn' | 'bad' }) {
  const bg = { info: C.mist, ok: C.okBg, warn: C.amberBg, bad: C.alertBg }[tone]
  return <View style={{ backgroundColor: bg, borderRadius: R.md, padding: 12, marginVertical: 6 }}>{typeof children === 'string' ? <T small>{children}</T> : children}</View>
}

export function StatusPill({ status }: { status: string }) {
  const map: Record<string, [string, string, string]> = {
    draft: ['Rascunho', '#e5e5e5', C.ink], pending: ['Em análise', '#FEF3C7', '#78350F'], approved: ['Aprovado', C.okBg, C.ok], rejected: ['Recusado', C.alertBg, C.alert], suspended: ['Suspenso', C.alertBg, C.alert],
  }
  const [t, bg, fg] = map[status] ?? [status, '#e5e5e5', C.ink]
  return <View style={{ backgroundColor: bg, borderRadius: 99, paddingHorizontal: 8, paddingVertical: 2, alignSelf: 'flex-start' }}><Text style={{ color: fg, fontSize: 12, fontWeight: '700' }}>{t}</Text></View>
}

/** Entrar com Google pelo navegador do sistema; o backend devolve para motoristadaquebrada://app/auth/retorno?code=… */
export async function googleLogin(onDone?: () => void): Promise<string | null> {
  const ret = 'motoristadaquebrada://app/auth/retorno'
  const r = await WebBrowser.openAuthSessionAsync(`${API_URL}/auth/google/redirect?app=motorista_app`, ret)
  if (r.type !== 'success') return null
  const code = new URL(r.url).searchParams.get('code')
  if (!code) return 'Não foi possível entrar com o Google. Tente de novo.'
  try {
    const { token } = await api<{ token: string }>('/auth/exchange', { method: 'POST', body: { code, device_name: 'App Motorista da Quebrada (Android)' } })
    await useAuth.getState().setToken(token)
    onDone?.()
    return null
  } catch (e) { return (e as Error).message }
}

export function LoginBox({ text = 'Entre para continuar.' }: { text?: string }) {
  const qc = useQueryClient()
  return (
    <Card>
      <T b>{text}</T>
      <T small muted style={{ marginTop: 4 }}>Use a mesma conta Google dos outros sites da Daquebrada.</T>
      <Btn label="Entrar com Google" icon="logo-google" style={{ marginTop: 12 }} onPress={() => void googleLogin(() => void qc.invalidateQueries())} />
    </Card>
  )
}

export const Row = ({ children, style }: { children: ReactNode; style?: StyleProp<ViewStyle> }) => <View style={[{ flexDirection: 'row', alignItems: 'center', gap: 10 }, style]}>{children}</View>

export const s = StyleSheet.create({
  screen: { flex: 1, backgroundColor: C.mist },
  pad: { padding: 16, paddingBottom: 40, gap: 10 },
  h1: { fontSize: 26, fontWeight: '900', color: C.ink, marginBottom: 4 },
  card: { backgroundColor: C.paper, borderRadius: R.lg, padding: 16, shadowColor: '#000', shadowOpacity: 0.06, shadowRadius: 8, elevation: 2 },
  btn: { minHeight: 50, borderRadius: R.md, paddingHorizontal: 18, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8 },
  chip: { minHeight: 36, borderRadius: 99, borderWidth: 1, borderColor: C.line, backgroundColor: C.paper, paddingHorizontal: 12, flexDirection: 'row', alignItems: 'center', gap: 5 },
  label: { fontSize: 13.5, color: '#525252', marginBottom: 4, fontWeight: '600' },
  input: { minHeight: 48, borderRadius: R.md, borderWidth: 1, borderColor: C.line, backgroundColor: C.paper, paddingHorizontal: 14, fontSize: 16, color: C.ink },
  err: { backgroundColor: C.alertBg, color: '#991B1B', padding: 10, borderRadius: R.sm, fontSize: 14, marginVertical: 4 },
  sheet: { position: 'absolute', left: 0, right: 0, bottom: 0, backgroundColor: C.paper, borderTopLeftRadius: 24, borderTopRightRadius: 24, padding: 16, shadowColor: '#000', shadowOpacity: 0.2, shadowRadius: 16, elevation: 12 },
})

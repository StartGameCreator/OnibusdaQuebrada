import { useEffect } from 'react'
import { router } from 'expo-router'
import { T } from '@/components/ui'

/** O login abre e fecha pelo navegador (googleLogin); se o sistema abrir este endereço direto, só volta ao início. */
export default function AuthReturn() {
  useEffect(() => { const t = setTimeout(() => router.replace('/'), 300); return () => clearTimeout(t) }, [])
  return <T center muted style={{ marginTop: 80 }}>Entrando…</T>
}

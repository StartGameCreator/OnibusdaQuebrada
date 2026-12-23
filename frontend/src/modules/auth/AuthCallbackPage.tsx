import { useEffect, useRef, useState } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router'
import { ENTRY_PATH } from '@/app/entry'
import { api } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { Loading } from '@/components/States'
import { detectPlatform } from '@/pwa/useInstallPrompt'

/** Recebe o código de uso único do backend e troca por um token Sanctum. */
export function AuthCallbackPage() {
  const [params] = useSearchParams()
  const navigate = useNavigate()
  const setToken = useAuthStore((s) => s.setToken)
  const [error, setError] = useState<string | null>(null)
  const done = useRef(false)

  useEffect(() => {
    const code = params.get('code')
    if (!code || done.current) return
    done.current = true
    // destino por nome, de lista fechada: nunca um endereço vindo da URL
    const destination = params.get('ir') === 'painel' ? '/admin' : ENTRY_PATH
    // remove o código da barra de endereço/histórico
    window.history.replaceState(null, '', '/auth/retorno')

    const device = `${{ ios: 'iPhone/iPad', android: 'Android', desktop: 'Computador' }[detectPlatform()]} · ${new Date().toLocaleDateString('pt-BR')}`
    api<{ token: string }>('/auth/exchange', { method: 'POST', body: { code, device_name: device } })
      .then(({ token }) => {
        setToken(token)
        navigate(destination, { replace: true })
      })
      .catch((e: Error) => setError(e.message))
  }, [params, navigate, setToken])

  if (error) {
    return (
      <div className="p-6 text-center">
        <p className="text-alert">{error}</p>
        <Link to="/entrar" className="btn-primary mt-4">Tentar novamente</Link>
      </div>
    )
  }
  return <Loading label="Entrando…" />
}

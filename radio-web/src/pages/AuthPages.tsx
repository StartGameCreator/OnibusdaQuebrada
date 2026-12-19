import { useEffect, useRef, useState } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router'
import { api, googleLoginUrl } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { Logo } from '@/components/Logo'
import { Loading } from '@/components/States'

export function LoginPage() {
  const [params] = useSearchParams()
  return (
    <div className="mx-auto max-w-sm space-y-6 px-4 py-10 text-center">
      <Logo />
      <p className="text-neutral-300">Entre para conversar nas salas e pedir músicas. Para ouvir a rádio não precisa de cadastro.</p>
      {params.get('erro') && <p role="alert" className="rounded-xl bg-alert/20 p-3 text-sm">Não foi possível entrar com o Google. Tente de novo.</p>}
      <a href={googleLoginUrl()} className="btn-primary w-full">Entrar com Google</a>
      <p className="text-xs text-neutral-500">Usamos só seu e-mail para a conta. Nas salas aparece apenas o apelido que você escolher. <Link to="/privacidade" className="underline">Privacidade</Link></p>
    </div>
  )
}

/** Recebe o código de uso único do backend e troca por um token. */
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
    window.history.replaceState(null, '', '/auth/retorno')
    api<{ token: string }>('/auth/exchange', { method: 'POST', body: { code, device_name: `Rádio da Quebrada · ${new Date().toLocaleDateString('pt-BR')}` } })
      .then(({ token }) => { setToken(token); navigate('/salas', { replace: true }) })
      .catch((e: Error) => setError(e.message))
  }, [params, navigate, setToken])

  if (error) return <div className="p-6 text-center"><p className="text-alert">{error}</p><Link to="/entrar" className="btn-primary mt-4">Tentar novamente</Link></div>
  return <Loading label="Entrando…" />
}

import { useEffect, useRef, useState } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router'
import { api, googleLoginUrl } from '@/services/api'
import { takePendingPath } from '@/services/connect'
import { useAuthStore } from '@/stores/authStore'

/** Retorno do Google: troca o código de uso único por um token deste site. */
export function AuthCallbackPage() {
  const [params] = useSearchParams()
  const navigate = useNavigate()
  const setToken = useAuthStore((s) => s.setToken)
  const [error, setError] = useState<string | null>(params.get('erro') ? 'Não foi possível entrar com o Google. Tente de novo.' : null)
  const done = useRef(false)
  useEffect(() => {
    const code = params.get('code')
    if (!code || done.current) return
    done.current = true
    window.history.replaceState(null, '', '/auth/retorno')
    const device = `Daquebrada (site central) · ${/Android|iPhone|iPad/i.test(navigator.userAgent) ? 'celular' : 'computador'} · ${new Date().toLocaleDateString('pt-BR')}`
    api<{ token: string }>('/auth/exchange', { method: 'POST', body: { code, device_name: device }, auth: false })
      .then(({ token }) => { setToken(token); navigate(takePendingPath() ?? '/conta', { replace: true }) })
      .catch((e: Error) => setError(e.message))
  }, [params, navigate, setToken])
  return (
    <section className="mx-auto max-w-md px-4 py-24 text-center">
      {error ? <><p className="font-semibold text-alert">{error}</p><a href={googleLoginUrl()} className="mt-5 inline-flex rounded-full bg-ink px-6 py-3 font-semibold text-paper">Tentar novamente</a><p className="mt-3"><Link to="/" className="text-sm underline">Voltar ao início</Link></p></>
        : <p className="animate-pulse text-lg font-semibold">Entrando…</p>}
    </section>
  )
}

import { useEffect, useRef, useState } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router'
import { api, googleLoginUrl } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { Spinner } from '@/components/Ui'

/** Retorno do Google ou do site central (daquebrada.app.br): troca o código de uso único por um token deste site. */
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
    const device = `Delivery Food da Quebrada · ${/Android|iPhone|iPad/i.test(navigator.userAgent) ? 'celular' : 'computador'} · ${new Date().toLocaleDateString('pt-BR')}`
    api<{ token: string }>('/auth/exchange', { method: 'POST', body: { code, device_name: device }, auth: false })
      .then(({ token }) => { setToken(token); const back = sessionStorage.getItem('dl-back'); sessionStorage.removeItem('dl-back'); navigate(back && back.startsWith('/') ? back : '/', { replace: true }) })
      .catch((e: Error) => setError(e.message))
  }, [params, navigate, setToken])
  return (
    <section className="mx-auto max-w-md px-4 py-24 text-center">
      {error ? <><p className="font-semibold text-alert">{error}</p><a href={googleLoginUrl()} className="btn-dark mt-5">Tentar de novo</a><p className="mt-4"><Link to="/" className="text-sm underline">Voltar ao início</Link></p></> : <Spinner label="Entrando…" />}
    </section>
  )
}

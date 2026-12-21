import { useEffect, useRef } from 'react'
import { Link, useSearchParams } from 'react-router'
import { useMutation, useQuery } from '@tanstack/react-query'
import { ArrowRight, Check, LogIn } from 'lucide-react'
import { api, googleLoginUrl } from '@/services/api'
import { clearPending, parseConnect, savePending, type ConnectRequest } from '@/services/connect'
import { useMe } from '@/services/session'
import { useAuthStore } from '@/stores/authStore'

interface Info { client: string; name: string; consented: boolean }

/** Tela do "Entrar com Daquebrada" (ADR-090): mostra o que será enviado e devolve a pessoa ao sistema. */
export function ConnectPage() {
  const [params] = useSearchParams()
  const req = parseConnect(params)
  if (!req) return <Message title="Este link não é válido." text="Volte ao site de onde você veio e toque de novo em Entrar com Daquebrada." />
  return <Connect req={req} />
}

function Connect({ req }: { req: ConnectRequest }) {
  const { me, logged, loading } = useMe()
  const clear = useAuthStore((s) => s.clear)
  const info = useQuery({ queryKey: ['connect', req.client, me?.id], queryFn: () => api<Info>(`/auth/connect/${req.client}`), enabled: !!me, retry: false })
  const go = useMutation({
    mutationFn: (consent: boolean) => api<{ url: string }>(`/auth/connect/${req.client}/authorize`, { method: 'POST', body: { state: req.state, code_challenge: req.challenge, consent } }),
    onSuccess: ({ url }) => { window.location.assign(url) },
  })

  // Quem já autorizou segue direto
  const auto = useRef(false)
  const { mutate } = go
  useEffect(() => {
    if (!info.data?.consented || auto.current) return
    auto.current = true
    mutate(false)
  }, [info.data, mutate])

  const login = () => { savePending(req); window.location.assign(googleLoginUrl()) }

  if (!logged) {
    return (
      <Message title="Entre com sua conta Google." text="Um login só para a Daquebrada e para o site de onde você veio.">
        <button type="button" onClick={login} className="mt-8 inline-flex items-center gap-2 rounded-full bg-ink px-6 py-3.5 font-semibold text-paper hover:bg-neutral-800"><LogIn className="h-4 w-4" aria-hidden />Entrar com Google</button>
      </Message>
    )
  }
  if (info.error) return <Message title="Não foi possível continuar." text="Este site ainda não aceita a conta Daquebrada. Volte e use o login de lá." />
  if (go.error) {
    return (
      <Message title="Não foi possível continuar." text={(go.error as Error).message}>
        <button type="button" onClick={() => { clear(); login() }} className="mt-8 rounded-full bg-ink px-6 py-3.5 font-semibold text-paper">Entrar de novo</button>
      </Message>
    )
  }
  if (loading || !me || !info.data || info.data.consented) return <p className="animate-pulse px-4 py-24 text-center text-lg font-semibold" role="status">Entrando…</p>

  const busy = go.isPending || go.isSuccess
  return (
    <section className="mx-auto max-w-lg px-5 py-16">
      <div className="soft-card p-7 md:p-9">
        <p className="eyebrow">Conta Daquebrada</p>
        <h1 className="mt-3 text-3xl font-semibold tracking-tight">Entrar em {info.data.name}</h1>
        <p className="mt-3 text-neutral-600">Para criar ou abrir sua conta lá, vamos enviar:</p>
        <ul className="mt-4 space-y-2">
          <li className="flex items-start gap-2"><Check className="mt-1 h-4 w-4 shrink-0" aria-hidden /><span>Seu nome: <b>{me.name}</b></span></li>
          <li className="flex items-start gap-2"><Check className="mt-1 h-4 w-4 shrink-0" aria-hidden /><span className="min-w-0 break-words">Seu e-mail: <b>{me.email}</b></span></li>
        </ul>
        <p className="mt-4 text-sm text-neutral-600">Nada além disso. {info.data.name} é da mesma empresa da Daquebrada. Você pode desconectar quando quiser em Minha conta.</p>
        <button type="button" disabled={busy} onClick={() => go.mutate(true)} className="mt-7 inline-flex w-full items-center justify-center gap-2 rounded-full bg-ink px-6 py-3.5 font-semibold text-paper hover:bg-neutral-800 disabled:opacity-60">{busy ? 'Abrindo…' : 'Continuar'}<ArrowRight className="h-4 w-4" aria-hidden /></button>
        <div className="mt-5 flex flex-wrap justify-between gap-3 text-sm">
          <button type="button" className="underline underline-offset-4" onClick={() => { clear(); login() }}>Usar outra conta</button>
          <a className="underline underline-offset-4" href="https://onibus.daquebrada.app.br/privacidade" target="_blank" rel="noopener noreferrer">Política de privacidade</a>
          <Link to="/" onClick={clearPending} className="underline underline-offset-4">Cancelar</Link>
        </div>
      </div>
    </section>
  )
}

function Message({ title, text, children }: { title: string; text: string; children?: React.ReactNode }) {
  return (
    <section className="mx-auto max-w-lg px-5 py-24 text-center">
      <p className="eyebrow">Conta Daquebrada</p>
      <h1 className="mt-4 text-4xl font-semibold tracking-tight">{title}</h1>
      <p className="mt-3 text-lg text-neutral-600">{text}</p>
      {children}
    </section>
  )
}

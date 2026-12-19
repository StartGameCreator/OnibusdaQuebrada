import { useEffect, useRef, useState, type ReactNode } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router'
import { LogIn } from 'lucide-react'
import { api, googleLoginUrl } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { ECOSYSTEM } from '@/ecosystem'

function Page({ title, children }: { title: string; children: ReactNode }) {
  useEffect(() => { document.title = `${title} | Cursos da Quebrada` }, [title])
  return <div className="mx-auto max-w-3xl px-4 py-10"><h1 className="text-4xl font-black tracking-tight">{title}</h1><div className="mt-8 space-y-6">{children}</div></div>
}
const Box = ({ children }: { children: ReactNode }) => <section className="rounded-3xl bg-white p-6 shadow-[var(--shadow-fluent)]">{children}</section>

export function LoginPage() {
  const [params] = useSearchParams()
  const token = useAuthStore((s) => s.token)
  const navigate = useNavigate()
  const back = params.get('volta') ?? '/meus-cursos'
  useEffect(() => { if (token) navigate(back, { replace: true }) }, [token, back, navigate])
  return (
    <div className="mx-auto max-w-md px-4 py-16 text-center">
      <h1 className="text-3xl font-black">Entrar</h1>
      <p className="mt-2 text-neutral-600">Use a mesma conta Google dos outros sites da Daquebrada para salvar as aulas assistidas e continuar de onde parou.</p>
      {params.get('erro') && <p role="alert" className="mt-4 rounded-lg bg-red-50 p-3 text-sm text-red-800">Não foi possível entrar com o Google. Tente de novo.</p>}
      <a href={googleLoginUrl()} onClick={() => { try { if (!sessionStorage.getItem('cdq-volta')) sessionStorage.setItem('cdq-volta', back) } catch { /* */ } }} className="btn-dark mt-6 w-full"><LogIn size={18} /> Entrar com Google</a>
    </div>
  )
}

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
    api<{ token: string }>('/auth/exchange', { method: 'POST', body: { code, device_name: `Cursos da Quebrada · ${new Date().toLocaleDateString('pt-BR')}` } })
      .then(({ token }) => { setToken(token); let back = '/meus-cursos'; try { back = sessionStorage.getItem('cdq-volta') || back; sessionStorage.removeItem('cdq-volta') } catch { /* */ } navigate(back.startsWith('/') ? back : '/', { replace: true }) })
      .catch((e: Error) => setError(e.message))
  }, [params, navigate, setToken])
  if (error) return <div className="py-16 text-center"><p className="text-alert">{error}</p><Link to="/entrar" className="btn-primary mt-4">Tentar novamente</Link></div>
  return <p className="py-16 text-center text-neutral-500">Entrando…</p>
}

export function AboutPage() {
  return (
    <Page title="Como funciona">
      <Box><ul className="list-disc space-y-2 pl-5 text-neutral-700">
        <li>Os cursos são <b>gratuitos</b> e ficam em vídeo no YouTube ou no Facebook de quem produziu. Aqui eles ficam organizados em aulas, na ordem certa.</li>
        <li>Entre com sua conta Google para <b>marcar as aulas assistidas</b>, ver seu progresso e continuar de onde parou, em qualquer aparelho.</li>
        <li>O vídeo só carrega quando você toca em “Assistir aula”: a página abre rápido e gasta menos internet.</li>
        <li>Terminou um curso? Coloque no seu currículo no <a className="font-bold underline" href={ECOSYSTEM.profissionais.url}>{ECOSYSTEM.profissionais.name}</a> e ofereça seus serviços.</li>
        <li>Não emitimos certificado: não temos como comprovar que alguém assistiu a um vídeo incorporado.</li>
      </ul></Box>
    </Page>
  )
}

export function PrivacyPage() {
  return (
    <Page title="Privacidade">
      <Box><ul className="list-disc space-y-2 pl-5 text-neutral-700">
        <li>Guardamos só quais aulas você marcou como assistidas, ligadas à sua conta Daquebrada.</li>
        <li>Os vídeos são do YouTube (modo sem cookies até o play) ou do Facebook. Ao tocar em “Assistir aula”, o player deles é carregado e passa a valer a política de privacidade do YouTube ou do Facebook.</li>
        <li>Para apagar a conta e os dados, use a área de conta da Daquebrada ou fale com o atendimento.</li>
      </ul></Box>
    </Page>
  )
}

export function NotFound() {
  return <div className="px-4 py-20 text-center"><h1 className="text-3xl font-black">Página não encontrada</h1><Link to="/" className="btn-primary mt-4">Ver os cursos</Link></div>
}

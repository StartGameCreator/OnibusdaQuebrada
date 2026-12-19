import { useEffect, useRef, useState } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router'
import { Ban, CheckCircle2, LogIn } from 'lucide-react'
import { api, googleLoginUrl } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'

export function LoginPage() {
  const [params] = useSearchParams()
  const token = useAuthStore((s) => s.token)
  const navigate = useNavigate()
  const back = params.get('volta') ?? (location.pathname !== '/entrar' ? location.pathname : '/feed')
  useEffect(() => { if (token && location.pathname === '/entrar') navigate(back, { replace: true }) }, [token, back, navigate])
  return (
    <div className="mx-auto max-w-md px-4 py-16 text-center">
      <h1 className="text-3xl font-black">Entrar</h1>
      <p className="mt-2 text-neutral-600">Use a mesma conta Google dos outros sites da Daquebrada para criar seu perfil, seguir artistas, entrar em grupos e montar projetos.</p>
      {params.get('erro') && <p role="alert" className="mt-4 rounded-lg bg-red-50 p-3 text-sm text-red-800">Não foi possível entrar com o Google. Tente de novo.</p>}
      <a href={googleLoginUrl()} onClick={() => { try { sessionStorage.setItem('culq-volta', back) } catch { /* sem armazenamento */ } }} className="btn-dark mt-6 w-full"><LogIn size={18} /> Entrar com Google</a>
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
    api<{ token: string }>('/auth/exchange', { method: 'POST', body: { code, device_name: `Cultura da Quebrada · ${new Date().toLocaleDateString('pt-BR')}` } })
      .then(({ token }) => { setToken(token); let back = '/feed'; try { back = sessionStorage.getItem('culq-volta') || back; sessionStorage.removeItem('culq-volta') } catch { /* */ } navigate(back.startsWith('/') ? back : '/', { replace: true }) })
      .catch((e: Error) => setError(e.message))
  }, [params, navigate, setToken])
  if (error) return <div className="py-16 text-center"><p className="text-alert">{error}</p><Link to="/entrar" className="btn-primary mt-4">Tentar novamente</Link></div>
  return <p className="py-16 text-center text-neutral-500">Entrando…</p>
}

export function RulesPage() {
  useEffect(() => { document.title = 'Regras da rede | Cultura da Quebrada' }, [])
  return (
    <div className="mx-auto max-w-3xl space-y-6 px-4 py-10">
      <h1 className="text-3xl font-black">Regras da rede</h1>
      <section className="rounded-2xl bg-white p-5 ring-1 ring-black/5">
        <h2 className="flex items-center gap-2 text-lg font-black"><CheckCircle2 className="text-[#0aac23]" /> Aqui é lugar de</h2>
        <ul className="mt-2 list-disc space-y-1 pl-5">
          <li>Mostrar seu trabalho: música, clipe, obra, peça, foto, poesia, ensaio, bastidor.</li>
          <li>Trocar ideia, montar parceria, chamar para show, organizar coletivo e evento.</li>
          <li>Crítica com respeito. Discordar pode; humilhar, não.</li>
        </ul>
      </section>
      <section className="rounded-2xl bg-white p-5 ring-1 ring-black/5">
        <h2 className="flex items-center gap-2 text-lg font-black"><Ban className="text-[#dc3c3d]" /> Não pode</h2>
        <ul className="mt-2 list-disc space-y-1 pl-5">
          <li>Racismo, machismo, LGBTfobia, intolerância religiosa e qualquer discurso de ódio.</li>
          <li>Ameaça, assédio, perseguição e exposição de alguém (foto, endereço, conversa) sem autorização.</li>
          <li>Conteúdo sexual, e qualquer exposição de criança ou adolescente.</li>
          <li>Publicar obra de outra pessoa como se fosse sua, ou sem poder divulgar.</li>
          <li>Golpe, "rifa" falsa, pedido de dinheiro com promessa de edital ou de "aprovação garantida".</li>
          <li>Links de fora da lista de plataformas (redes sociais, música e vídeo).</li>
        </ul>
        <p className="mt-3 text-sm text-neutral-600">A rede é para 16 anos ou mais. Com 16 ou 17, não dá para mostrar cachê, receber pedido de show nem montar projeto de edital. Denúncias são vistas pela moderação, que pode ocultar o conteúdo e suspender a conta. Cada grupo também tem sua moderação, que pode apagar publicações e remover participantes.</p>
      </section>
      <section className="rounded-2xl bg-white p-5 text-sm ring-1 ring-black/5">
        <h2 className="text-lg font-black">Cachê e contratação</h2>
        <p className="mt-2">O valor "a partir de" é informado pelo próprio artista e serve como referência. O acerto final (valor, horário, som, transporte, contrato) é entre quem contrata e o artista. A Cultura da Quebrada não cobra comissão nem intermedeia o pagamento.</p>
      </section>
    </div>
  )
}

export function PrivacyPage() {
  useEffect(() => { document.title = 'Privacidade | Cultura da Quebrada' }, [])
  return (
    <article className="mx-auto max-w-2xl space-y-3 px-4 py-10 text-sm leading-relaxed">
      <h1 className="text-3xl font-extrabold">Privacidade</h1>
      <p>Perfis de artista, publicações fora de grupos fechados, agenda de shows e grupos abertos são públicos, porque a ideia é divulgar o trabalho. Grupos fechados só são vistos por quem participa.</p>
      <p><b>Cadastro na rede.</b> Guardamos nome de exibição, faixa de idade (16–17 ou 18+, sem data de nascimento) e cidade. A foto da conta Google não é usada no perfil de artista: você escolhe a sua.</p>
      <p><b>Pedidos de show.</b> Nome, telefone e e-mail de quem pede orçamento vão só para o artista. O telefone fica criptografado.</p>
      <p><b>Projetos.</b> Textos, orçamento e documentos do seu projeto são vistos só por você e pela equipe de assessoria. Notas internas da equipe não aparecem para você; as mensagens para você aparecem no projeto.</p>
      <p><b>Players.</b> Players do YouTube, Spotify, SoundCloud e outros só carregam quando você toca, e aí seguem as regras de privacidade de cada plataforma. O YouTube é carregado no modo sem cookies.</p>
      <p><b>Imagens.</b> Viram WebP e perdem os metadados, inclusive o GPS da câmera. Bloqueios feitos no Messenger valem aqui também.</p>
      <p>Não usamos cookies de publicidade neste site e não vendemos dados pessoais. [Política completa e contato do encarregado de dados: inserir link.]</p>
    </article>
  )
}

export function NotFound() {
  return <div className="py-20 text-center"><h1 className="text-3xl font-black">Página não encontrada</h1><Link to="/" className="btn-primary mt-6">Voltar ao início</Link></div>
}

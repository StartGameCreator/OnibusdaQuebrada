import { useEffect, useRef, useState } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { Ban, Bus, CheckCircle2, LogIn, ShieldCheck } from 'lucide-react'
import { api, googleLoginUrl } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { ListingCard } from '@/components/ListingCard'
import { ECOSYSTEM } from '@/ecosystem'
import type { Card } from '@/types'

export function LoginPage() {
  const [params] = useSearchParams()
  const token = useAuthStore((s) => s.token)
  const navigate = useNavigate()
  const back = params.get('volta') ?? (location.pathname !== '/entrar' ? location.pathname : '/meus-anuncios')
  useEffect(() => { if (token && location.pathname === '/entrar') navigate(back, { replace: true }) }, [token, back, navigate])
  return (
    <div className="mx-auto max-w-md px-4 py-16 text-center">
      <h1 className="text-3xl font-black">Entrar</h1>
      <p className="mt-2 text-neutral-600">Use a mesma conta Google dos outros sites da Daquebrada para anunciar, conversar e salvar favoritos.</p>
      {params.get('erro') && <p role="alert" className="mt-4 rounded-lg bg-red-50 p-3 text-sm text-red-800">Não foi possível entrar com o Google. Tente de novo.</p>}
      <a href={googleLoginUrl()} onClick={() => { try { sessionStorage.setItem('gdq-volta', back) } catch { /* sem armazenamento */ } }} className="btn-dark mt-6 w-full"><LogIn size={18} /> Entrar com Google</a>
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
    api<{ token: string }>('/auth/exchange', { method: 'POST', body: { code, device_name: `Gambiras da Quebrada · ${new Date().toLocaleDateString('pt-BR')}` } })
      .then(({ token }) => { setToken(token); let back = '/meus-anuncios'; try { back = sessionStorage.getItem('gdq-volta') || back; sessionStorage.removeItem('gdq-volta') } catch { /* */ } navigate(back.startsWith('/') ? back : '/', { replace: true }) })
      .catch((e: Error) => setError(e.message))
  }, [params, navigate, setToken])
  if (error) return <div className="py-16 text-center"><p className="text-alert">{error}</p><Link to="/entrar" className="btn-primary mt-4">Tentar novamente</Link></div>
  return <p className="py-16 text-center text-neutral-500">Entrando…</p>
}

export function FavoritesPage() {
  const token = useAuthStore((s) => s.token)
  const q = useQuery({ queryKey: ['favorites'], queryFn: () => api<{ data: (Card & { available: boolean })[] }>('/gambiras/me/favorites'), enabled: !!token })
  useEffect(() => { document.title = 'Favoritos | Gambiras da Quebrada' }, [])
  if (!token) return <LoginPage />
  return (
    <div className="mx-auto max-w-7xl px-3 py-6 sm:px-4">
      <h1 className="mb-4 text-3xl font-black">Favoritos</h1>
      {(q.data?.data.length ?? 0) === 0 && !q.isLoading && <p className="text-neutral-600">Toque no coração dos anúncios para guardar aqui.</p>}
      <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">{q.data?.data.map((c) => <div key={c.id} className={c.available ? '' : 'opacity-50'}><ListingCard c={c} /></div>)}</div>
    </div>
  )
}

export function SafetyPage() {
  useEffect(() => { document.title = 'Negócio seguro | Gambiras da Quebrada' }, [])
  const tips = [
    ['Converse pelo chat do site', 'Golpista quer te levar para o WhatsApp rápido. No chat daqui, a conversa fica registrada e pode ser denunciada.'],
    ['Nada de Pix "pra segurar"', 'Não pague sinal, frete adiantado ou "taxa" antes de ver o produto. Doação de verdade não cobra nada.'],
    ['Encontre em lugar movimentado', 'Use o ponto de encontro sugerido no anúncio: terminais de ônibus têm gente, luz e câmera. Leve alguém junto se puder.'],
    ['Teste antes de pagar', 'Ligue o celular, teste o controle, confira a peça. Para eletrônico, peça a nota ou a caixa e confira o IMEI no site da Anatel.'],
    ['Desconfie de preço bom demais', 'iPhone pela metade do preço quase sempre é golpe ou produto roubado.'],
    ['Avalie e denuncie', 'Depois do negócio, avalie. Se algo estranho acontecer, denuncie a conversa: a moderação vê o trecho e pode suspender a conta.'],
  ]
  return (
    <div className="mx-auto max-w-3xl px-4 py-10">
      <h1 className="flex items-center gap-2 text-3xl font-black"><ShieldCheck className="text-[#0aac23]" /> Negócio seguro</h1>
      <ol className="mt-6 space-y-3">{tips.map(([t, d], i) => <li key={t} className="flex gap-4 rounded-2xl bg-white p-4 ring-1 ring-black/5"><span className="grid size-9 shrink-0 place-items-center rounded-full bg-brand font-black">{i + 1}</span><span><b className="block">{t}</b>{d}</span></li>)}</ol>
      <a href={ECOSYSTEM.onibus.url} className="mt-6 inline-flex items-center gap-2 rounded-xl bg-ink px-4 py-3 font-bold text-brand"><Bus size={18} /> Ver terminais e linhas no Ônibus da Quebrada</a>
    </div>
  )
}

export function RulesPage() {
  useEffect(() => { document.title = 'O que pode anunciar | Gambiras da Quebrada' }, [])
  return (
    <div className="mx-auto max-w-3xl space-y-6 px-4 py-10">
      <h1 className="text-3xl font-black">O que pode e o que não pode</h1>
      <section className="rounded-2xl bg-white p-5 ring-1 ring-black/5">
        <h2 className="flex items-center gap-2 text-lg font-black"><CheckCircle2 className="text-[#0aac23]" /> Pode</h2>
        <p className="mt-2">Usados e novos seus: celular, eletrônico, móvel, roupa, coisa de bebê, bike, ferramenta, livro, instrumento, game, colecionável. Peças e acessórios de veículo. Acessórios de pet e animais para <b>adoção</b> (como doação). Serviços da quebrada: frete, conserto, faxina, aula, beleza.</p>
      </section>
      <section className="rounded-2xl bg-white p-5 ring-1 ring-black/5">
        <h2 className="flex items-center gap-2 text-lg font-black"><Ban className="text-[#dc3c3d]" /> Não pode</h2>
        <ul className="mt-2 list-disc space-y-1 pl-5">
          <li><b>Veículos</b> (carro, moto, caminhão): anuncie no <a href={ECOSYSTEM.carangos.url} className="font-bold underline">Carangos da Quebrada</a>.</li>
          <li><b>Imóveis</b> (casa, apê, lote, aluguel de quarto): anuncie no <a href={ECOSYSTEM.imoveis.url} className="font-bold underline">Imóveis da Quebrada</a>.</li>
          <li>Armas, munição, simulacros, drogas, remédios controlados, anabolizantes.</li>
          <li>Venda de animais, documentos, contas, cartões, chips, seguidores.</li>
          <li>Produtos falsificados, réplicas, piratas ou sem procedência.</li>
        </ul>
        <p className="mt-3 text-sm text-neutral-600">Anúncios com sinais de golpe (Pix antecipado, link de pagamento, valor alto em conta nova) passam pela moderação antes de ir ao ar.</p>
      </section>
    </div>
  )
}

export function PrivacyPage() {
  useEffect(() => { document.title = 'Privacidade | Gambiras da Quebrada' }, [])
  return (
    <article className="mx-auto max-w-2xl space-y-3 px-4 py-10 text-sm leading-relaxed">
      <h1 className="text-3xl font-extrabold">Privacidade</h1>
      <p>Para ver anúncios não é preciso cadastro. Contamos visualizações sem identificar quem viu.</p>
      <p><b>Perfil.</b> Para anunciar e conversar, guardamos seu nome de exibição, cidade, a declaração de que você tem 18 anos ou mais, sua nota e quantos negócios fechou. Sua foto vem da conta Google.</p>
      <p><b>Localização.</b> O ponto que você marca é arredondado e o anúncio mostra só uma área de cerca de 500 m. Seu endereço nunca aparece. As fotos são convertidas para WebP e perdem os metadados, inclusive o GPS gravado pela câmera.</p>
      <p><b>Chat.</b> As mensagens ficam criptografadas no banco. Se alguém denunciar a conversa, a moderação vê só as últimas mensagens dela. Bloqueios valem em todos os sites da Daquebrada.</p>
      <p>Não usamos cookies de publicidade neste site e não vendemos dados pessoais. [Política completa e contato do encarregado de dados: inserir link.]</p>
    </article>
  )
}

export function NotFound() {
  return <div className="py-20 text-center"><h1 className="text-3xl font-black">Página não encontrada</h1><Link to="/" className="btn-primary mt-6">Voltar ao início</Link></div>
}

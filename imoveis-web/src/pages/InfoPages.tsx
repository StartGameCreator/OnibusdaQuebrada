import { useEffect, useRef, useState } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { LogIn, ShieldCheck } from 'lucide-react'
import { api, googleLoginUrl } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { PropertyCard } from '@/components/PropertyCard'
import type { Card } from '@/types'

export function LoginPage() {
  const [params] = useSearchParams()
  const token = useAuthStore((s) => s.token)
  const navigate = useNavigate()
  const back = params.get('volta') ?? '/painel'
  useEffect(() => { if (token) navigate(back, { replace: true }) }, [token, back, navigate])
  return (
    <div className="mx-auto max-w-md px-4 py-16 text-center">
      <h1 className="text-3xl font-black">Entrar</h1>
      <p className="mt-2 text-neutral-600">Use a mesma conta Google do Ônibus, da Rádio e das Notícias da Quebrada para salvar favoritos e anunciar imóveis.</p>
      {params.get('erro') && <p role="alert" className="mt-4 rounded-lg bg-red-50 p-3 text-sm text-red-800">Não foi possível entrar com o Google. Tente de novo.</p>}
      <a href={googleLoginUrl()} onClick={() => { try { sessionStorage.setItem('idq-volta', back) } catch { /* sem armazenamento */ } }} className="btn-dark mt-6 w-full"><LogIn size={18} /> Entrar com Google</a>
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
    api<{ token: string }>('/auth/exchange', { method: 'POST', body: { code, device_name: `Imóveis da Quebrada · ${new Date().toLocaleDateString('pt-BR')}` } })
      .then(({ token }) => {
        setToken(token)
        let back = '/painel'
        try { back = sessionStorage.getItem('idq-volta') || back; sessionStorage.removeItem('idq-volta') } catch { /* sem armazenamento */ }
        navigate(back.startsWith('/') ? back : '/painel', { replace: true })
      })
      .catch((e: Error) => setError(e.message))
  }, [params, navigate, setToken])
  if (error) return <div className="py-16 text-center"><p className="text-alert">{error}</p><Link to="/entrar" className="btn-primary mt-4">Tentar novamente</Link></div>
  return <p className="py-16 text-center text-neutral-500">Entrando…</p>
}

export function FavoritesPage() {
  const token = useAuthStore((s) => s.token)
  const q = useQuery({ queryKey: ['favorites'], queryFn: () => api<{ data: (Card & { available: boolean })[] }>('/imoveis/me/favorites'), enabled: !!token })
  useEffect(() => { document.title = 'Favoritos | Imóveis da Quebrada' }, [])
  if (!token) return <LoginPage />
  return (
    <div className="mx-auto max-w-7xl px-4 py-8">
      <h1 className="mb-4 text-3xl font-black">Favoritos</h1>
      {(q.data?.data.length ?? 0) === 0 && !q.isLoading && <p className="text-neutral-600">Toque no coração dos anúncios para guardar aqui. <Link to="/comprar" className="font-bold underline">Buscar imóveis</Link></p>}
      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        {q.data?.data.map((p) => <div key={p.id} className={p.available ? '' : 'opacity-60'}>{!p.available && <p className="mb-1 text-sm font-bold text-neutral-500">Não está mais disponível</p>}<PropertyCard p={p} /></div>)}
      </div>
    </div>
  )
}

export function SafetyPage() {
  useEffect(() => { document.title = 'Dicas contra golpes | Imóveis da Quebrada' }, [])
  const tips = [
    ['Visite antes de pagar', 'Nunca faça Pix, depósito ou pague "sinal" para reservar um imóvel que você não visitou.'],
    ['Confira quem é o dono', 'Peça a matrícula atualizada do imóvel (cartório) e confira o nome do proprietário. No aluguel, desconfie de quem não pode mostrar o imóvel por dentro.'],
    ['Corretor tem CRECI', 'Corretores e imobiliárias precisam de CRECI ativo. Você pode consultar no site do CRECI-DF ou CRECI-GO. O selo "conferido" no anúncio significa que a moderação conferiu o número.'],
    ['Preço bom demais', 'Aluguel ou venda muito abaixo do preço da região é o golpe mais comum. Compare com anúncios parecidos.'],
    ['Contrato por escrito', 'Feche negócio com contrato e recibo, de preferência com assessoria jurídica ou de um corretor responsável.'],
    ['Denuncie', 'Achou algo estranho? Use "Denunciar anúncio" no fim da página do imóvel. A moderação analisa e tira do ar.'],
  ]
  return (
    <div className="mx-auto max-w-3xl px-4 py-10">
      <h1 className="flex items-center gap-2 text-3xl font-black"><ShieldCheck className="text-[#0aac23]" /> Negócio seguro</h1>
      <p className="mt-2 text-neutral-600">Todo anúncio passa pela moderação antes de ir ao ar, mas a conferência final é sua. Siga estas dicas:</p>
      <ol className="mt-6 space-y-4">{tips.map(([t, d], i) => <li key={t} className="flex gap-4 rounded-2xl bg-mist p-4"><span className="grid size-9 shrink-0 place-items-center rounded-full bg-brand font-black">{i + 1}</span><span><b className="block">{t}</b>{d}</span></li>)}</ol>
    </div>
  )
}

export function PrivacyPage() {
  useEffect(() => { document.title = 'Privacidade | Imóveis da Quebrada' }, [])
  return (
    <article className="mx-auto max-w-2xl space-y-3 px-4 py-10 text-sm leading-relaxed">
      <h1 className="text-3xl font-extrabold">Privacidade</h1>
      <p>Para buscar imóveis não é preciso cadastro. Contamos visualizações de cada anúncio sem identificar quem viu.</p>
      <p><b>Contato com anunciante.</b> Ao enviar mensagem, seu nome, e-mail/telefone e a mensagem vão para o anunciante daquele imóvel, com sua autorização. O telefone fica criptografado no banco. O clique em "Conversar no WhatsApp" é contado para o anunciante, sem guardar seus dados.</p>
      <p><b>Anunciantes.</b> Guardamos nome de exibição, tipo (proprietário, corretor ou imobiliária), CRECI e telefone (criptografado). O telefone não aparece na página: ele só é usado para abrir a conversa no WhatsApp quando alguém clica.</p>
      <p><b>Endereço do imóvel.</b> Se o anunciante não autorizar mostrar o endereço, a página mostra só o bairro e uma área aproximada de cerca de 300 m no mapa.</p>
      <p><b>Fotos.</b> As fotos enviadas são convertidas para WebP e todos os metadados (inclusive a localização GPS gravada pela câmera) são removidos. O arquivo original não é guardado.</p>
      <p>Não usamos cookies de publicidade neste site e não vendemos dados pessoais. [Política completa e contato do encarregado de dados: inserir link.]</p>
    </article>
  )
}

export function NotFound() {
  return <div className="py-20 text-center"><h1 className="text-3xl font-black">Página não encontrada</h1><Link to="/" className="btn-primary mt-6">Voltar ao início</Link></div>
}

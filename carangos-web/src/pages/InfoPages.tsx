import { useEffect, useRef, useState } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { Ban, Bus, CheckCircle2, ClipboardCheck, LogIn, ShieldAlert } from 'lucide-react'
import { api, googleLoginUrl } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { CarCard } from '@/components/CarCard'
import { ECOSYSTEM } from '@/ecosystem'
import type { Card } from '@/types'

export function LoginPage() {
  const [params] = useSearchParams()
  const token = useAuthStore((s) => s.token)
  const navigate = useNavigate()
  const back = params.get('volta') ?? (location.pathname !== '/entrar' ? location.pathname : '/painel')
  useEffect(() => { if (token && location.pathname === '/entrar') navigate(back, { replace: true }) }, [token, back, navigate])
  return (
    <div className="mx-auto max-w-md px-4 py-16 text-center">
      <h1 className="text-3xl font-black">Entrar</h1>
      <p className="mt-2 text-neutral-600">Use a mesma conta Google dos outros sites da Daquebrada para anunciar, receber propostas e salvar favoritos.</p>
      {params.get('erro') && <p role="alert" className="mt-4 rounded-lg bg-red-50 p-3 text-sm text-red-800">Não foi possível entrar com o Google. Tente de novo.</p>}
      <a href={googleLoginUrl()} onClick={() => { try { sessionStorage.setItem('cdq-volta', back) } catch { /* sem armazenamento */ } }} className="btn-dark mt-6 w-full"><LogIn size={18} /> Entrar com Google</a>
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
    api<{ token: string }>('/auth/exchange', { method: 'POST', body: { code, device_name: `Carangos da Quebrada · ${new Date().toLocaleDateString('pt-BR')}` } })
      .then(({ token }) => { setToken(token); let back = '/painel'; try { back = sessionStorage.getItem('cdq-volta') || back; sessionStorage.removeItem('cdq-volta') } catch { /* */ } navigate(back.startsWith('/') ? back : '/', { replace: true }) })
      .catch((e: Error) => setError(e.message))
  }, [params, navigate, setToken])
  if (error) return <div className="py-16 text-center"><p className="text-alert">{error}</p><Link to="/entrar" className="btn-primary mt-4">Tentar novamente</Link></div>
  return <p className="py-16 text-center text-neutral-500">Entrando…</p>
}

export function FavoritesPage() {
  const token = useAuthStore((s) => s.token)
  const q = useQuery({ queryKey: ['favorites'], queryFn: () => api<{ data: (Card & { available: boolean })[] }>('/carangos/me/favorites'), enabled: !!token })
  useEffect(() => { document.title = 'Favoritos | Carangos da Quebrada' }, [])
  if (!token) return <LoginPage />
  return (
    <div className="mx-auto max-w-7xl px-3 py-6 sm:px-4">
      <h1 className="mb-4 text-3xl font-black">Favoritos</h1>
      {(q.data?.data.length ?? 0) === 0 && !q.isLoading && <p className="text-neutral-600">Toque no coração dos veículos para guardar aqui.</p>}
      <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">{q.data?.data.map((c) => <div key={c.id} className={c.available ? '' : 'opacity-50'}><CarCard c={c} /></div>)}</div>
    </div>
  )
}

export function SafeBuyPage() {
  useEffect(() => { document.title = 'Compra segura | Carangos da Quebrada' }, [])
  const steps = [
    ['Desconfie de preço muito abaixo', 'Carro bem mais barato que os parecidos (ou que a FIPE) é a isca mais comum. Golpista tem pressa e sempre tem uma história: viagem, transferência, herança.'],
    ['Nada de sinal por Pix', 'Não pague "para segurar", frete, despachante ou vistoria antes de ver o carro. Quem vende de verdade espera você ver.'],
    ['Cuidado com o golpe do intermediário', 'O golpista anuncia o carro de outra pessoa e manda você pagar numa conta dele, enquanto diz ao dono que você é parente. Converse sempre com o dono e pague só na conta de quem está no documento.'],
    ['Confira o documento', 'Peça o CRLV digital, confira se o nome, a placa, o chassi e o motor batem com o carro. Consulte débitos, multas, restrições e recall no site do Detran.'],
    ['Faça vistoria cautelar', 'Uma vistoria cautelar em empresa credenciada aponta chassi remarcado, leilão, sinistro e estrutura mexida. Vale cada centavo.'],
    ['Leve um mecânico', 'Motor, câmbio, suspensão, pneus, vazamentos e painel. Teste dirigindo, em subida e com o motor frio.'],
    ['Primeiro encontro em lugar movimentado', 'Use o terminal de ônibus sugerido no anúncio ou o pátio da revenda. Vá acompanhado e de dia.'],
    ['Transferência na hora', 'Combine a transferência no cartório e no Detran logo depois do pagamento. Se o carro for financiado, a quitação é feita no banco, nunca "por fora".'],
  ]
  return (
    <div className="mx-auto max-w-3xl px-4 py-10">
      <h1 className="flex items-center gap-2 text-3xl font-black"><ClipboardCheck className="text-[#0aac23]" /> Compra segura</h1>
      <p className="mt-2 text-neutral-700">Checklist para comprar carro ou moto de particular ou de loja sem dor de cabeça.</p>
      <ol className="mt-6 space-y-3">{steps.map(([t, d], i) => <li key={t} className="flex gap-4 rounded-2xl bg-white p-4 ring-1 ring-black/5"><span className="grid size-9 shrink-0 place-items-center rounded-full bg-brand font-black">{i + 1}</span><span><b className="block">{t}</b>{d}</span></li>)}</ol>
      <p className="mt-6 flex items-start gap-2 rounded-2xl bg-ink p-4 text-sm text-paper"><ShieldAlert className="shrink-0 text-brand" /> Caiu em golpe ou desconfiou de um anúncio? Denuncie pelo botão no anúncio e registre boletim de ocorrência na delegacia (também dá pela internet).</p>
      <a href={ECOSYSTEM.onibus.url} className="mt-4 inline-flex items-center gap-2 rounded-xl bg-ink px-4 py-3 font-bold text-brand"><Bus size={18} /> Ver terminais e linhas no Ônibus da Quebrada</a>
    </div>
  )
}

export function RulesPage() {
  useEffect(() => { document.title = 'Regras para anunciar | Carangos da Quebrada' }, [])
  return (
    <div className="mx-auto max-w-3xl space-y-6 px-4 py-10">
      <h1 className="text-3xl font-black">Regras para anunciar</h1>
      <section className="rounded-2xl bg-white p-5 ring-1 ring-black/5">
        <h2 className="flex items-center gap-2 text-lg font-black"><CheckCircle2 className="text-[#0aac23]" /> Pode</h2>
        <p className="mt-2">Carros, motos, caminhões, utilitários e vans com documentação regular, seus ou da sua loja. Particular anuncia até 5 veículos ao mesmo tempo; revenda com CNPJ conferido anuncia o estoque e 0 km. Veículo financiado, de leilão ou recuperado de sinistro pode, <b>desde que isso esteja marcado no histórico</b>.</p>
      </section>
      <section className="rounded-2xl bg-white p-5 ring-1 ring-black/5">
        <h2 className="flex items-center gap-2 text-lg font-black"><Ban className="text-[#dc3c3d]" /> Não pode</h2>
        <ul className="mt-2 list-disc space-y-1 pl-5">
          <li>Veículo sem documento, clonado ("dublê"), roubado, com chassi ou motor adulterado.</li>
          <li>Esconder leilão, sinistro, alienação ou débitos.</li>
          <li>Preço falso para atrair contato, anúncio repetido ou de veículo que não é seu.</li>
          <li>Telefone ou link no texto do anúncio: o contato é pelo portal.</li>
          <li><b>Peças e acessórios</b> vão no <a href={ECOSYSTEM.gambiras.url} className="font-bold underline">Gambiras da Quebrada</a>. Imóveis vão no <a href={ECOSYSTEM.imoveis.url} className="font-bold underline">Imóveis da Quebrada</a>.</li>
        </ul>
        <p className="mt-3 text-sm text-neutral-600">Quando a moderação está ligada, o primeiro anúncio de cada conta, anúncios com sinais de golpe, preço muito abaixo dos parecidos no portal ou placa repetida passam por ela antes de ir ao ar.</p>
      </section>
    </div>
  )
}

export function PrivacyPage() {
  useEffect(() => { document.title = 'Privacidade | Carangos da Quebrada' }, [])
  return (
    <article className="mx-auto max-w-2xl space-y-3 px-4 py-10 text-sm leading-relaxed">
      <h1 className="text-3xl font-extrabold">Privacidade</h1>
      <p>Para ver anúncios não é preciso cadastro. Contamos visualizações sem identificar quem viu. A lista de comparação fica só no seu navegador.</p>
      <p><b>Anunciante.</b> Guardamos nome de exibição, tipo (particular ou revenda), CNPJ da revenda, cidade e telefone. O telefone fica criptografado e nunca aparece na página: só vai no link do WhatsApp quando alguém clica. Endereço e horário da loja aparecem só para revenda conferida.</p>
      <p><b>Placa.</b> A placa completa é guardada com criptografia e serve só para a moderação achar anúncios clonados ou repetidos. Publicamos apenas o último número.</p>
      <p><b>Localização.</b> Para particular, o ponto marcado é arredondado e o anúncio mostra só uma área de cerca de 800 m. As fotos são convertidas para WebP e perdem os metadados, inclusive o GPS gravado pela câmera.</p>
      <p><b>Contato e propostas.</b> Nome, telefone, e-mail, mensagem, proposta e veículo na troca vão só para o anunciante daquele veículo. O telefone fica criptografado.</p>
      <p><b>Simulador.</b> A simulação de financiamento é calculada no seu aparelho e não é enviada a ninguém.</p>
      <p>Não usamos cookies de publicidade neste site e não vendemos dados pessoais. [Política completa e contato do encarregado de dados: inserir link.]</p>
    </article>
  )
}

export function NotFound() {
  return <div className="py-20 text-center"><h1 className="text-3xl font-black">Página não encontrada</h1><Link to="/" className="btn-primary mt-6">Voltar ao início</Link></div>
}

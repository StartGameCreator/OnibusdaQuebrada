import { useEffect, useRef, useState, type ReactNode } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router'
import { BadgeCheck, Ban, CalendarCheck, Camera, CheckCircle2, ClipboardList, HandCoins, LogIn, MessagesSquare, Send, ShieldCheck, Star, TriangleAlert, Users } from 'lucide-react'
import { api, googleLoginUrl } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'

function Page({ title, lead, children }: { title: string; lead?: string; children: ReactNode }) {
  useEffect(() => { document.title = `${title} | Profissionais da Quebrada` }, [title])
  return <div className="mx-auto max-w-3xl px-4 py-10"><h1 className="text-4xl font-black tracking-tight">{title}</h1>{lead && <p className="mt-2 text-lg text-neutral-700">{lead}</p>}<div className="mt-8 space-y-6">{children}</div></div>
}
const Box = ({ children }: { children: ReactNode }) => <section className="rounded-3xl bg-white p-6 shadow-[var(--shadow-fluent)]">{children}</section>

export function LoginPage() {
  const [params] = useSearchParams()
  const token = useAuthStore((s) => s.token)
  const navigate = useNavigate()
  const back = params.get('volta') ?? '/meus-pedidos'
  useEffect(() => { if (token) navigate(back, { replace: true }) }, [token, back, navigate])
  return (
    <div className="mx-auto max-w-md px-4 py-16 text-center">
      <h1 className="text-3xl font-black">Entrar</h1>
      <p className="mt-2 text-neutral-600">Use a mesma conta Google dos outros sites da Daquebrada para pedir orçamento, contratar ou oferecer seus serviços.</p>
      {params.get('erro') && <p role="alert" className="mt-4 rounded-lg bg-red-50 p-3 text-sm text-red-800">Não foi possível entrar com o Google. Tente de novo.</p>}
      <a href={googleLoginUrl()} onClick={() => { try { if (!sessionStorage.getItem('pdq-volta')) sessionStorage.setItem('pdq-volta', back) } catch { /* */ } }} className="btn-dark mt-6 w-full"><LogIn size={18} /> Entrar com Google</a>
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
    api<{ token: string }>('/auth/exchange', { method: 'POST', body: { code, device_name: `Profissionais da Quebrada · ${new Date().toLocaleDateString('pt-BR')}` } })
      .then(({ token }) => { setToken(token); let back = '/meus-pedidos'; try { back = sessionStorage.getItem('pdq-volta') || back; sessionStorage.removeItem('pdq-volta') } catch { /* */ } navigate(back.startsWith('/') ? back : '/', { replace: true }) })
      .catch((e: Error) => setError(e.message))
  }, [params, navigate, setToken])
  if (error) return <div className="py-16 text-center"><p className="text-alert">{error}</p><Link to="/entrar" className="btn-primary mt-4">Tentar novamente</Link></div>
  return <p className="py-16 text-center text-neutral-500">Entrando…</p>
}

export function HowItWorksPage() {
  const step = (I: typeof Send, t: string, d: string) => <li className="flex gap-4"><span className="grid size-12 shrink-0 place-items-center rounded-2xl bg-brand"><I size={22} /></span><span><b className="text-lg">{t}</b><span className="mt-1 block text-neutral-700">{d}</span></span></li>
  return (
    <Page title="Como funciona" lead="Três jeitos de contratar, sempre com quem é da sua região.">
      <Box><h2 className="mb-4 text-xl font-black">1. Pedido de orçamento (o mais usado)</h2><ol className="space-y-5">
        {step(Send, 'Você descreve o serviço', 'Escolha o serviço, conte os detalhes e diga a cidade e o bairro. Telefone e endereço completo não vão no pedido.')}
        {step(Users, 'Profissionais da região são avisados', 'Quem faz aquele serviço e atende até a sua cidade recebe o aviso. Serviço regulamentado só chega para quem tem registro conferido.')}
        {step(MessagesSquare, 'Até 5 propostas', 'Compare preço, prazo, avaliações e selos. Converse com cada um antes de decidir.')}
        {step(CheckCircle2, 'Contrate e avalie', 'Ao escolher, o pedido fecha. Depois do serviço, confirme que foi feito e avalie.')}
      </ol></Box>
      <Box><h2 className="mb-4 text-xl font-black">2. Serviço com preço e agenda online</h2><ol className="space-y-5">
        {step(ClipboardList, 'Preço na hora', 'Muitos profissionais publicam serviços com preço fechado ou "a partir de".')}
        {step(CalendarCheck, 'Escolha o horário', 'Quando o serviço tem agenda online, você escolhe um horário livre e o profissional confirma.')}
      </ol></Box>
      <Box><h2 className="mb-4 text-xl font-black">3. Contato direto</h2><p className="text-neutral-700">Pelo perfil você manda mensagem, contrata direto ou usa o WhatsApp (quando o profissional deixa e você está logado).</p></Box>
      <Box><h2 className="mb-2 text-xl font-black">E o pagamento?</h2><p className="text-neutral-700">É combinado direto com o profissional: a Daquebrada não cobra do cliente e não segura seu dinheiro. Nunca pague taxa, sinal ou material adiantado para quem você não conhece. Veja <Link to="/seguranca" className="underline">como contratar com segurança</Link>.</p></Box>
      <div className="flex flex-wrap gap-3"><Link to="/pedir" className="btn-primary"><Send size={18} /> Pedir orçamento grátis</Link><Link to="/buscar" className="btn-dark">Encontrar profissionais</Link></div>
    </Page>
  )
}

export function BecomeProPage() {
  const token = useAuthStore((s) => s.token)
  const item = (I: typeof Send, t: string, d: string) => <div className="rounded-3xl bg-white p-5 shadow-[var(--shadow-fluent)]"><I size={24} /><p className="mt-2 font-black">{t}</p><p className="mt-1 text-sm text-neutral-600">{d}</p></div>
  useEffect(() => { document.title = 'Seja profissional | Profissionais da Quebrada' }, [])
  return (
    <div>
      <section className="bg-ink px-4 py-14 text-paper"><div className="mx-auto max-w-5xl"><p className="text-xs font-extrabold uppercase tracking-widest text-brand">Para profissionais</p><h1 className="mt-2 text-4xl font-black tracking-tight sm:text-5xl">Clientes da sua região,<br />direto no seu celular.</h1><p className="mt-4 max-w-2xl text-lg text-neutral-300">Autônomo, MEI ou empresa: crie seu perfil grátis, receba pedidos de orçamento, publique preços, deixe a agenda online e construa sua reputação com avaliações de quem contratou.</p>
        <Link to={token ? '/painel' : '/entrar?volta=/painel'} className="btn-primary mt-6"><HandCoins size={18} /> Criar meu perfil grátis</Link></div></section>
      <div className="mx-auto grid max-w-5xl gap-3 px-4 py-10 sm:grid-cols-2 lg:grid-cols-3">
        {item(Send, 'Pedidos na sua área', 'Aviso na hora quando alguém da sua região pede o serviço que você faz. Você manda a proposta com preço e prazo.')}
        {item(ClipboardList, 'Preços e agenda', 'Publique serviços com preço fechado e deixe o cliente marcar horário sozinho.')}
        {item(Camera, 'Portfólio', 'Mostre fotos dos trabalhos. Antes e depois vende muito.')}
        {item(BadgeCheck, 'Selos', 'Documento conferido e registro no conselho dão confiança e são exigidos em serviços regulamentados.')}
        {item(Star, 'Reputação', 'Cada serviço concluído pode virar uma avaliação. Você responde publicamente.')}
        {item(MessagesSquare, 'Conversa protegida', 'Fale com o cliente pelo site, sem expor seu número se não quiser.')}
      </div>
      <div className="mx-auto max-w-5xl px-4"><Box><h2 className="text-xl font-black">Quanto custa?</h2><p className="mt-2 text-neutral-700">Por enquanto é <b>gratuito</b>. Quando houver planos pagos, os valores aparecem no seu painel em "Plano e créditos", e você decide se quer.</p></Box></div>
    </div>
  )
}

export function SafetyPage() {
  const tips: [typeof Send, string, string][] = [
    [Ban, 'Nada de taxa ou sinal adiantado', 'Golpe comum: pedir Pix para "taxa de cadastro", "visita", "material" ou "reserva" antes de começar. Pague por etapa, depois de ver o serviço andando.'],
    [BadgeCheck, 'Prefira quem tem selo', 'O selo verde quer dizer documento conferido pela equipe. Em engenharia, saúde, advocacia, contabilidade e corretagem, o registro no conselho é obrigatório.'],
    [Star, 'Leia as avaliações', 'Só avalia quem contratou pela plataforma e confirmou o serviço. Veja também as respostas do profissional.'],
    [MessagesSquare, 'Combine tudo por escrito', 'Use a conversa do site para combinar preço, prazo, material e garantia. Fica registrado.'],
    [ShieldCheck, 'Peça recibo ou nota', 'Para serviços maiores, peça orçamento detalhado e recibo. Obras podem precisar de responsável técnico (ART/RRT).'],
    [TriangleAlert, 'Denuncie', 'Perfil falso, cobrança indevida, assédio ou serviço proibido: use "Denunciar". A moderação analisa.'],
  ]
  return <Page title="Contratar com segurança" lead="A maioria dos profissionais é gente séria. Estas dicas protegem você dos poucos que não são.">{tips.map(([I, t, d]) => <Box key={t}><h2 className="flex items-center gap-2 text-lg font-black"><I size={20} /> {t}</h2><p className="mt-1 text-neutral-700">{d}</p></Box>)}</Page>
}

export function RulesPage() {
  return (
    <Page title="Regras do Profissionais da Quebrada">
      <Box><h2 className="text-lg font-black">Para todos</h2><ul className="mt-2 list-disc space-y-1 pl-5 text-neutral-700">
        <li>Para contratar ou oferecer serviços é preciso ter 18 anos ou mais.</li>
        <li>Respeito sempre: ofensa, assédio, discriminação e ameaça levam à suspensão.</li>
        <li>Links não são aceitos em mensagens, propostas e textos do perfil (evita golpe e spam).</li>
        <li>A Daquebrada conecta cliente e profissional. Preço, prazo, garantia e pagamento são combinados entre vocês.</li>
      </ul></Box>
      <Box><h2 className="text-lg font-black">Para profissionais</h2><ul className="mt-2 list-disc space-y-1 pl-5 text-neutral-700">
        <li>Não é permitido cobrar taxa, sinal ou material adiantado de forma enganosa, nem pedir pagamento fora do combinado.</li>
        <li>Serviços regulamentados (CREA, CAU, OAB, CRC, CRECI, saúde e outros) só com registro no conselho conferido.</li>
        <li>Proibido: serviço ilegal, documentos falsos, invasão de contas e celulares, armas, drogas, conteúdo sexual, promessas de "aprovação garantida" ou "cura garantida".</li>
        <li>Um documento (CPF/CNPJ) por perfil. Fotos do portfólio precisam ser de trabalhos seus.</li>
        <li>Avaliações não são apagadas a pedido do profissional; avaliação falsa ou ofensiva pode ser denunciada.</li>
      </ul></Box>
      <Box><h2 className="text-lg font-black">Planos e destaque</h2><p className="mt-2 text-neutral-700">Usar a plataforma é gratuito por enquanto. Se houver planos, créditos ou destaque pago, os valores ficam no painel, e todo destaque pago aparece marcado como "Patrocinado" na busca.</p></Box>
    </Page>
  )
}

export function PrivacyPage() {
  return (
    <Page title="Privacidade">
      <Box><ul className="list-disc space-y-2 pl-5 text-neutral-700">
        <li><b>Cliente:</b> o profissional vê seu primeiro nome, o pedido, a cidade e o bairro. Endereço completo só depois de você contratar e se você informar.</li>
        <li><b>Profissional:</b> CPF/CNPJ e a foto do documento servem só para a equipe conferir; a foto é apagada depois da conferência e o número nunca aparece. WhatsApp só aparece para quem está logado, se você permitir.</li>
        <li><b>Conversas</b> ficam entre cliente e profissional. A moderação só vê o que for denunciado.</li>
        <li>Fotos são convertidas para WebP sem dados de localização (metadados).</li>
        <li>Para apagar a conta e os dados, use a área de conta da Daquebrada ou fale com o atendimento.</li>
      </ul></Box>
    </Page>
  )
}

export function NotFound() {
  return <div className="px-4 py-20 text-center"><h1 className="text-3xl font-black">Página não encontrada</h1><Link to="/" className="btn-primary mt-4">Ir para o início</Link></div>
}

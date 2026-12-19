import { useEffect, useRef, useState, type ReactNode } from 'react'
import { Link, useNavigate, useParams, useSearchParams } from 'react-router'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { Bot, Box as Cube, Calculator, ClipboardCheck, CreditCard, Factory, FileText, LogIn, Package, Ruler, ScanLine, Search, Store, Tag, Truck, Users } from 'lucide-react'
import { api, googleLoginUrl } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { useCatalog, useMe } from '@/lib'
import { Box, ErrorNote, Field, LoginHint, Page } from '@/components/Bits'
import { CityPicker } from '@/components/CityPicker'

export function LoginPage() {
  const [params] = useSearchParams()
  const token = useAuthStore((s) => s.token)
  const navigate = useNavigate()
  const back = params.get('volta') ?? '/'
  useEffect(() => { if (token) navigate(back, { replace: true }) }, [token, back, navigate])
  return (
    <div className="mx-auto max-w-md px-4 py-16 text-center">
      <h1 className="text-3xl font-black">Entrar</h1>
      <p className="mt-2 muted">Use a mesma conta Google dos outros sites da Daquebrada.</p>
      {params.get('erro') && <p role="alert" className="mt-4 rounded-lg bg-red-50 p-3 text-sm text-red-800">Não foi possível entrar com o Google. Tente de novo.</p>}
      <a href={googleLoginUrl()} onClick={() => { try { if (!sessionStorage.getItem('mcq-volta')) sessionStorage.setItem('mcq-volta', back) } catch { /* */ } }} className="btn-dark mt-6 w-full"><LogIn size={18} /> Entrar com Google</a>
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
    api<{ token: string }>('/auth/exchange', { method: 'POST', body: { code, device_name: `Marceneiros da Quebrada · ${new Date().toLocaleDateString('pt-BR')}` } })
      .then(({ token }) => { setToken(token); let back = '/'; try { back = sessionStorage.getItem('mcq-volta') || back; sessionStorage.removeItem('mcq-volta') } catch { /* */ } navigate(back.startsWith('/') ? back : '/', { replace: true }) })
      .catch((e: Error) => setError(e.message))
  }, [params, navigate, setToken])
  if (error) return <div className="py-16 text-center"><p className="text-alert">{error}</p><Link to="/entrar" className="btn-primary mt-4">Tentar novamente</Link></div>
  return <p className="py-16 text-center muted">Entrando…</p>
}

/** "Seja profissional": cria a vitrine (rascunho) e leva ao painel para completar. */
export function BecomeProPage() {
  const token = useAuthStore((s) => s.token)
  const catalog = useCatalog()
  const me = useMe().data?.data
  const navigate = useNavigate()
  const qc = useQueryClient()
  const [f, setF] = useState({ kind: 'empresa', trade_name: '', municipality_id: null as number | null })
  const create = useMutation({ mutationFn: () => api<{ data: { id: number } }>('/marceneiro/vitrines', { method: 'POST', body: f }), onSuccess: (r) => { void qc.invalidateQueries({ queryKey: ['mcq-me'] }); navigate(`/painel/${r.data.id}/vitrine`) } })
  return (
    <Page title="Seja profissional" lead="Crie a vitrine da sua marcenaria, do seu trabalho de projetista ou de montador. É grátis para começar.">
      <ul className="grid gap-3 sm:grid-cols-3">
        {[[Store, 'Vitrine e portfólio', 'Fotos em WebP leves e vídeos do YouTube, Instagram, TikTok ou Vimeo.'], [ClipboardCheck, 'Pedidos e agenda', 'Pedidos de orçamento, conversa e visitas técnicas nos seus horários.'], [Users, 'Equipe e clientes', 'Convide projetista, operador de corte e montador com permissões próprias.']].map(([I, t, d], i) => { const Icon = I as typeof Store; return (
          <li key={i} className="surface p-4"><Icon className="text-wood dark:text-wood-light" /><p className="mt-2 font-black">{t as string}</p><p className="text-sm muted">{d as string}</p></li>
        ) })}
      </ul>
      {!!me?.workshops.length && <Box><p className="font-bold">Você já faz parte de:</p><ul className="mt-2 space-y-1">{me.workshops.map((w) => <li key={w.id}><Link to={`/painel/${w.id}`} className="underline">{w.trade_name}</Link> <span className="text-sm muted">({catalog?.member_roles[w.role] ?? w.role})</span></li>)}</ul></Box>}
      {!token ? <LoginHint text="Entre com Google para criar sua vitrine." /> : (
        <Box>
          <form onSubmit={(e) => { e.preventDefault(); create.mutate() }} className="space-y-4">
            <fieldset><legend className="label">Você é</legend><div className="flex flex-wrap gap-2">{catalog && Object.entries(catalog.kinds).map(([k, v]) => <button type="button" key={k} onClick={() => setF({ ...f, kind: k })} aria-pressed={f.kind === k} className={`chip ${f.kind === k ? 'chip-active' : ''}`}>{v}</button>)}</div></fieldset>
            <Field label="Nome da vitrine *" hint="Como os clientes vão te encontrar. Dá para mudar depois."><input value={f.trade_name} onChange={(e) => setF({ ...f, trade_name: e.target.value })} required minLength={3} maxLength={120} className="field" /></Field>
            <CityPicker value={f.municipality_id} onChange={(id) => setF({ ...f, municipality_id: id })} required label="Cidade onde fica" />
            <ErrorNote error={create.error} />
            <button className="btn-primary w-full" disabled={create.isPending || !f.municipality_id}>Criar e continuar</button>
            <p className="text-xs muted">A vitrine começa como rascunho. Você completa os dados, envia, e ela é publicada {`(ou passa por análise, se a plataforma exigir)`}.</p>
          </form>
        </Box>
      )}
    </Page>
  )
}

export function InvitePage() {
  const { token: invite } = useParams()
  const token = useAuthStore((s) => s.token)
  const navigate = useNavigate()
  const qc = useQueryClient()
  const accept = useMutation({ mutationFn: () => api<{ data: { workshop_id: number } }>(`/marceneiro/convites/${invite}`, { method: 'POST' }), onSuccess: (r) => { void qc.invalidateQueries({ queryKey: ['mcq-me'] }); navigate(`/painel/${r.data.workshop_id}`) } })
  return (
    <Page title="Convite para equipe" lead="Você foi convidado para fazer parte da equipe de uma marcenaria.">
      {!token ? <LoginHint text="Entre com o mesmo e-mail que recebeu o convite." /> : <Box>
        <p>Ao aceitar, você passa a ver o painel da marcenaria com as permissões do seu papel.</p>
        <ErrorNote error={accept.error} />
        <button onClick={() => accept.mutate()} className="btn-primary mt-4" disabled={accept.isPending}>Aceitar convite</button>
      </Box>}
    </Page>
  )
}

const Step = ({ n, title, children }: { n: number; title: string; children: ReactNode }) => (
  <li className="flex gap-4"><span className="grid size-10 shrink-0 place-items-center rounded-xl bg-brand font-black text-ink">{n}</span><span><b className="text-lg">{title}</b><span className="mt-1 block muted">{children}</span></span></li>
)

export function HowItWorksPage() {
  return (
    <Page title="Como funciona" lead="O Marceneiros da Quebrada aproxima clientes e profissionais de marcenaria da mesma região.">
      <Box><h2 className="mb-4 text-xl font-black">Para quem quer um móvel</h2><ol className="space-y-5">
        <Step n={1} title="Encontre">Busque por cidade, bairro, especialidade, nota e preço inicial. Use “Perto de mim” se quiser: a localização é lida uma vez, arredondada e não fica guardada.</Step>
        <Step n={2} title="Veja trabalhos reais">Portfólio com fotos e vídeos de móveis feitos pelo profissional, separados por tipo.</Step>
        <Step n={3} title="Peça orçamento e converse">Descreva o que precisa com medidas aproximadas. A medida certa é tirada na visita técnica.</Step>
        <Step n={4} title="Agende a visita técnica">Escolha um horário livre na agenda do profissional.</Step>
        <Step n={5} title="Feche e avalie">Por enquanto, valores e pagamento são combinados diretamente com o profissional. Só quem conclui um pedido pela plataforma pode avaliar.</Step>
      </ol></Box>
      <Box><h2 className="mb-4 text-xl font-black">Para profissionais</h2><ol className="space-y-5">
        <Step n={1} title="Crie a vitrine">Empresa de marcenaria, marceneiro autônomo, projetista ou montador. Logo, capa, especialidades, serviços, garantia e área de atendimento.</Step>
        <Step n={2} title="Monte o portfólio">Fotos convertidas para WebP em vários tamanhos (carregam rápido no celular) e vídeos por link.</Step>
        <Step n={3} title="Atenda">Pedidos com funil (novo, em contato, visita, orçamento, fechado), conversa, agenda semanal e lista de clientes.</Step>
        <Step n={4} title="Trabalhe em equipe">Gerente, projetista, operador de corte, montador e colaborador, cada um com o que pode ver e fazer.</Step>
      </ol></Box>
    </Page>
  )
}

/** O que está previsto e ainda não está pronto — transparência sobre as fases seguintes. */
export function RoadmapPage() {
  const items: [typeof Bot, string, string, string][] = [
    [CreditCard, 'Pagamento pela plataforma', 'Mercado Pago com repasse direto para a marcenaria: pronto, liga depois do teste com conta real. Até lá o pagamento é combinado direto.', 'Em teste'],
    [Calculator, 'Cobrança online dos planos e créditos de IA', 'Hoje a equipe ativa o plano depois de receber.', 'Próxima etapa'],
    [Tag, 'Publicidade de fornecedores e serviços premium', 'Regras já configuráveis pela equipe; venda ainda não aberta.', 'Próxima etapa'],
    [FileText, 'Integração com WhatsApp', 'Por API oficial autorizada, quando disponível.', 'Próxima etapa'],
  ]
  const ready: [typeof Bot, string, string][] = [
    [Bot, 'Assistente de projeto', 'Organiza a descrição em requisitos com origem e confiança, sem inventar medidas.'],
    [Ruler, 'Motor paramétrico', 'Balcão, aéreo, guarda-roupa e estante: peças em mm, fita de borda, ferragens e avisos técnicos.'],
    [Cube, 'Visualização 2D e 3D', 'Vista frontal com cotas e 3D no navegador; preliminar até a validação técnica.'],
    [ScanLine, 'Plano de corte e etiquetas', 'Aproveitamento de chapas, sobras reaproveitáveis e etiquetas com QR.'],
    [Package, 'Materiais, manual e orçamento', 'Lista de materiais, passo a passo de montagem e orçamento com a tabela da marcenaria.'],
    [Tag, 'Projetos prontos', 'Compre projetos validados com plano de corte e manual, ou venda os seus.'],
    [Truck, 'Fornecedores e cotações', 'Cotação a partir da lista de materiais, com comparação de preço e prazo.'],
    [Factory, 'Gestão da marcenaria', 'Produção por etapa, estoque, contas, fluxo de caixa, garantias e montagem agendada.'],
  ]
  return (
    <Page title="O que vem por aí" lead="Já funciona: vitrine, busca, portfólio, pedidos, conversa com fotos e áudio, visitas, equipe, clientes, avaliações, projetos, produção e compras. Abaixo, o que ainda não está disponível.">
      <ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">{ready.map(([Icon, t, d]) => (
        <li key={t} className="surface flex gap-3 border-2 border-ok/30 p-4"><Icon className="mt-1 shrink-0 text-ok" /><div><p className="font-black">{t} <span className="ml-1 rounded-full bg-[#e6f4ea] px-2 py-0.5 text-[11px] font-bold text-ok">Disponível</span></p><p className="text-sm muted">{d}</p></div></li>
      ))}</ul>
      <h2 className="text-xl font-black">Em desenvolvimento</h2>
      <ul className="grid gap-3 sm:grid-cols-2">{items.map(([Icon, t, d, phase]) => (
        <li key={t} className="surface flex gap-3 p-4"><Icon className="mt-1 shrink-0 text-wood dark:text-wood-light" /><div><p className="font-black">{t} <span className="ml-1 rounded-full bg-neutral-200 px-2 py-0.5 text-[11px] font-bold text-neutral-700 dark:bg-neutral-700 dark:text-neutral-200">{phase}</span></p><p className="text-sm muted">{d}</p></div></li>
      ))}</ul>
      <Link to="/busca" className="btn-primary"><Search size={18} /> Encontrar marceneiro agora</Link>
    </Page>
  )
}

export function PrivacyPage() {
  return (
    <Page title="Privacidade e segurança" lead="Como tratamos seus dados no Marceneiros da Quebrada (LGPD).">
      <Box className="space-y-3 text-[15px]">
        <p><b>Conta:</b> entrada com Google; usamos nome, e-mail e foto para identificar você.</p>
        <p><b>Localização:</b> só quando você toca em “Perto de mim”, uma única leitura, arredondada (cerca de 100 m) e não guardada. Não há rastreamento em segundo plano.</p>
        <p><b>Endereço da visita técnica:</b> guardado criptografado; só você e a marcenaria escolhida veem.</p>
        <p><b>Dados das marcenarias:</b> CPF/CNPJ, telefone e endereço ficam criptografados. A vitrine mostra o documento mascarado.</p>
        <p><b>Clientes no painel:</b> cada marcenaria só enxerga os próprios clientes, pedidos e conversas (isolamento por empresa).</p>
        <p><b>Avaliações:</b> só de quem concluiu um pedido pela plataforma. Mostramos o primeiro nome e a inicial do sobrenome.</p>
        <p><b>Seus direitos:</b> pedir cópia, correção ou exclusão dos seus dados pelo Messenger da Daquebrada ou pelo e-mail informado em daquebrada.app.br.</p>
      </Box>
    </Page>
  )
}

export function NotFound() {
  return <div className="mx-auto max-w-md px-4 py-20 text-center"><p className="text-6xl font-black text-wood">404</p><p className="mt-2 text-xl font-bold">Página não encontrada</p><Link to="/" className="btn-primary mt-6">Voltar ao início</Link></div>
}

import { GeoConsentToggle } from '@/audience/GeoConsent'
import { useEffect, useRef, useState } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router'
import { api } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { Loading } from '@/components/States'

export function AboutPage() {
  return (
    <article className="mx-auto max-w-2xl space-y-4 [&_h2]:pt-4 [&_h2]:text-xl [&_h2]:font-extrabold [&_li]:ml-5 [&_li]:list-disc">
      <h1 className="text-3xl font-extrabold">Expediente e política editorial</h1>
      <p>O Política da Quebrada é o portal de política da plataforma daquebrada.app.br: da câmara da sua cidade ao Congresso, explicado a partir das quebradas. Usa a mesma redação e as mesmas regras do Notícias da Quebrada.</p>
      <h2>Compromissos na cobertura política</h2>
      <ul>
        <li>Apartidário: não apoiamos partidos, candidaturas nem governos. Colunas de opinião ficam na editoria Opinião e a opinião é de quem assina.</li>
        <li>Ouvimos as pessoas e instituições citadas e publicamos a resposta delas quando chega depois (direito de resposta).</li>
        <li>Números, votações e gastos vêm de fontes oficiais (portais de transparência, diários oficiais, câmaras, tribunais e IBGE), com link sempre que possível.</li>
        <li>Pesquisas eleitorais só com o número de registro e os dados obrigatórios informados; resultados de eleição só os oficiais da Justiça Eleitoral.</li>
        <li>Matérias de política nunca são vendidas: o sistema não permite marcar matéria deste portal como patrocinada. Anúncios, quando houver, aparecem separados e marcados como patrocinados.</li>
        <li>Estados e municípios seguem a lista oficial do IBGE, para você filtrar a política do seu lugar.</li>
      </ul>
      <h2>Como trabalhamos</h2>
      <ul>
        <li>Toda matéria é escrita por um repórter e revisada por um editor antes de ser publicada.</li>
        <li>Informamos a fonte sempre que possível e ouvimos os lados envolvidos.</li>
        <li>Pautas enviadas por leitores são apuradas antes de virar notícia.</li>
        <li>Erros são corrigidos com errata pública e data no fim da matéria.</li>
        <li>Conteúdo patrocinado é sempre identificado como tal.</li>
        <li>Usamos inteligência artificial (Gemini) como apoio à pesquisa e à escrita; toda matéria é revisada por jornalistas, e as que usaram o assistente trazem um aviso no fim.</li>
        <li>Não publicamos dados pessoais de vítimas, crianças e adolescentes.</li>
      </ul>
      <h2>Expediente</h2>
      <p>[Nome do responsável editorial, CNPJ, endereço e contato da redação — a preencher.]</p>
      <h2>Fale com a redação</h2>
      <p><Link to="/envie-sua-pauta" className="underline">Envie sua pauta ou correção</Link>.</p>
    </article>
  )
}

export function PrivacyPage() {
  return (
    <article className="mx-auto max-w-2xl space-y-3 text-sm">
      <h1 className="text-3xl font-extrabold">Privacidade</h1>
      <p>Para ler não é preciso cadastro. Contamos as leituras de cada matéria por dia, sem identificar quem leu.</p>
      <p>Para enviar pauta, pedimos login com Google (a mesma conta do Ônibus e da Rádio da Quebrada). A pauta é vista só pela redação; seu e-mail só é mostrado aos jornalistas se você autorizar contato.</p>
      <p><b>Vídeos:</b> vídeos do YouTube e do Facebook só são carregados quando você toca no play. A partir daí, o YouTube (no modo de privacidade reforçada) ou o Facebook podem usar cookies próprios, conforme as políticas deles.</p>
      <p><b>Audiência da rádio.</b> Quando você aperta o play, contamos de forma anônima onde a rádio está sendo ouvida (app do Ônibus da Quebrada, site da rádio ou portal de notícias), por qual caminho você chegou (por exemplo WhatsApp ou Google, sem guardar o endereço da página), o tipo de aparelho e por quanto tempo. Cada audição recebe um código novo, que não identifica você. Só se você permitir, usamos também sua região aproximada: a posição é arredondada no seu aparelho (cerca de 1 km) e guardamos apenas uma área aproximada e o município. Os registros detalhados são apagados em 30 dias; ficam só totais.</p>
      <GeoConsentToggle />
      <p><b>Messenger da Daquebrada.</b> Se você ativar o Messenger, guardamos seu nome de exibição, título, cidade, a faixa de idade que você declarou (18+ ou 16–17, sem data de nascimento) e suas conversas, com o texto criptografado no banco. Só conversa quem aceitou o convite um do outro. Online, de onde você está conectado e o que você está ouvindo na rádio ficam desligados até você ligar, e só suas conexões veem. Mensagens apagadas somem para os dois na hora; o texto é eliminado em 30 dias (prazo para denúncias). Se alguém denunciar uma conversa, a moderação vê só as últimas mensagens até a denúncia.</p>
      <p>Não usamos cookies de publicidade neste site e não vendemos dados pessoais. [Política completa e contato do encarregado de dados: inserir link.]</p>
    </article>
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
    api<{ token: string }>('/auth/exchange', { method: 'POST', body: { code, device_name: `Política da Quebrada · ${new Date().toLocaleDateString('pt-BR')}` } })
      .then(({ token }) => { setToken(token); navigate('/envie-sua-pauta', { replace: true }) })
      .catch((e: Error) => setError(e.message))
  }, [params, navigate, setToken])
  if (error) return <div className="py-10 text-center"><p className="text-alert">{error}</p><Link to="/envie-sua-pauta" className="btn-primary mt-4">Tentar novamente</Link></div>
  return <Loading label="Entrando…" />
}

export function NotFound() {
  return (
    <div className="py-16 text-center">
      <p className="text-5xl">📰</p>
      <p className="mt-3 text-xl font-bold">Página não encontrada.</p>
      <Link to="/" className="btn-primary mt-4">Ir para a capa</Link>
    </div>
  )
}

import { GeoConsentToggle } from '@/audience/GeoConsent'
import { Link } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { api } from '@/services/api'
import { PageHeader } from '@/components/States'

export function RulesPage() {
  const cfg = useQuery({ queryKey: ['rooms-meta'], queryFn: () => api<{ meta: { min_age: number } }>('/radio-web/chat/rooms'), staleTime: 3_600_000 })
  return (
    <>
      <PageHeader title="Regras das salas" subtitle="Resenha boa é resenha segura." />
      <article className="space-y-3 px-4 text-neutral-200 [&_li]:ml-5 [&_li]:list-disc">
        <p>As salas são públicas: todo mundo lê. Para escrever, é preciso entrar com Google, escolher um apelido e ter {cfg.data?.meta.min_age ?? 16} anos ou mais.</p>
        <h2 className="pt-2 font-bold text-paper">Não é permitido</h2>
        <ul>
          <li>Ofensas, preconceito, ameaças, assédio ou perseguição.</li>
          <li>Conteúdo sexual, violento ou que incentive crimes, drogas ou automutilação.</li>
          <li>Passar ou pedir telefone, endereço, escola, redes sociais, fotos ou dinheiro.</li>
          <li>Chamar alguém para conversar no privado ou em outro aplicativo.</li>
          <li>Links, divulgação, golpes e flood (mensagens repetidas).</li>
          <li>Se passar por outra pessoa, pela equipe da rádio ou pela moderação.</li>
        </ul>
        <h2 className="pt-2 font-bold text-paper">Como funciona a moderação</h2>
        <ul>
          <li>Links, telefones, e-mails e convites para outros apps são bloqueados automaticamente.</li>
          <li>Cada sala tem um intervalo mínimo entre mensagens (modo lento).</li>
          <li>Mensagens denunciadas por várias pessoas somem até a análise. Denúncias de risco a criança ou adolescente escondem a mensagem na hora.</li>
          <li>A moderação pode ocultar mensagens, silenciar por um tempo ou banir.</li>
        </ul>
        <h2 className="pt-2 font-bold text-paper">Se precisar de ajuda</h2>
        <p>Perigo imediato: <b>190</b>. Abuso contra crianças e adolescentes: <b>Disque 100</b> (gratuito, 24 h). Apoio emocional: <b>CVV 188</b>.</p>
      </article>
    </>
  )
}

export function PrivacyPage() {
  return (
    <>
      <PageHeader title="Privacidade" />
      <article className="space-y-3 px-4 text-sm text-neutral-200">
        <p>A Rádio da Quebrada usa a mesma conta e a mesma política de privacidade do Ônibus da Quebrada.</p>
        <p><b>Para ouvir</b> não pedimos cadastro nem guardamos quem está ouvindo. O servidor de streaming (AzuraCast) registra o número de ouvintes e dados técnicos de conexão (como IP e aplicativo de áudio) para estatísticas da rádio.</p>
        <p><b>Nas salas</b> aparece só o seu apelido. Guardamos as mensagens por até 90 dias, as denúncias e as ações de moderação, para segurança de todos. Não guardamos sua data de nascimento: só a confirmação de que você tem a idade mínima.</p>
        <p><b>Audiência da rádio.</b> Quando você aperta o play, contamos de forma anônima onde a rádio está sendo ouvida (app do Ônibus da Quebrada, site da rádio ou portal de notícias), por qual caminho você chegou (por exemplo WhatsApp ou Google, sem guardar o endereço da página), o tipo de aparelho e por quanto tempo. Cada audição recebe um código novo, que não identifica você. Só se você permitir, usamos também sua região aproximada: a posição é arredondada no seu aparelho (cerca de 1 km) e guardamos apenas uma área aproximada e o município. Os registros detalhados são apagados em 30 dias; ficam só totais.</p>
        <GeoConsentToggle />
        <p><b>Messenger da Daquebrada.</b> Se você ativar o Messenger, guardamos seu nome de exibição, título, cidade, a faixa de idade que você declarou (18+ ou 16–17, sem data de nascimento) e suas conversas, com o texto criptografado no banco. Só conversa quem aceitou o convite um do outro. Online, de onde você está conectado e o que você está ouvindo na rádio ficam desligados até você ligar, e só suas conexões veem. Mensagens apagadas somem para os dois na hora; o texto é eliminado em 30 dias (prazo para denúncias). Se alguém denunciar uma conversa, a moderação vê só as últimas mensagens até a denúncia.</p>
        <p><b>Pedidos de música</b> exigem login para limitar abusos; não publicamos quem pediu.</p>
        <p>Os anúncios de lojistas locais exibidos aqui são da própria Daquebrada, sempre marcados como “Patrocinado”: contamos exibições e cliques apenas de forma agregada, sem identificar você. Reportagens e ofertas vêm do Notícias da Quebrada e do Lojas da Quebrada; ao abrir um link, valem as políticas daquele site.</p>
        <p>Não vendemos dados pessoais e não usamos cookies de publicidade neste site. [Política completa e contato do encarregado: inserir link.]</p>
        <Link to="/regras" className="text-brand underline">Regras das salas</Link>
      </article>
    </>
  )
}

export function NotFound() {
  return (
    <div className="p-10 text-center">
      <p className="text-5xl">📻</p>
      <p className="mt-3 font-bold">Essa página saiu do ar.</p>
      <Link to="/" className="btn-primary mt-4">Voltar para a rádio</Link>
    </div>
  )
}

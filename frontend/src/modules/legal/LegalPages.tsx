import type { ReactNode } from 'react'
import { Link } from 'react-router'
import { ArrowLeft } from 'lucide-react'
import { GeoConsentToggle } from '@/modules/radio/audience/GeoConsent'

function LegalLayout({ title, children }: { title: string; children: ReactNode }) {
  return (
    <article className="mx-auto max-w-2xl space-y-4 p-5 text-sm leading-relaxed [&_h2]:mt-6 [&_h2]:text-lg [&_h2]:font-bold [&_li]:ml-5 [&_li]:list-disc">
      <Link to="/" className="btn-ghost -ml-3 min-h-10 px-3"><ArrowLeft size={18} /> Início</Link>
      <h1 className="text-2xl font-extrabold">{title}</h1>
      <p role="note" className="rounded-xl bg-delayed/15 p-3 text-delayed">
        <strong>RASCUNHO — pendente de revisão jurídica.</strong> Texto-base preparado para orientar a redação final pelo responsável legal e pelo encarregado de dados. Campos entre colchetes precisam ser preenchidos.
      </p>
      {children}
    </article>
  )
}

export function PrivacyPage() {
  return (
    <LegalLayout title="Política de Privacidade">
      <p>Esta política explica como o <strong>Ônibus da Quebrada</strong> ([razão social e CNPJ do controlador]) trata dados pessoais, conforme a Lei Geral de Proteção de Dados (Lei nº 13.709/2018).</p>

      <h2>1. Quem pode usar sem cadastro</h2>
      <p>Mapa, linhas, horários, previsão de chegada, "Estou no ponto", "Estou neste ônibus", alertas e favoritos funcionam sem login. Nesses casos o app usa um identificador aleatório gerado no seu aparelho; o servidor guarda apenas uma versão cifrada (hash) dele, sem relação com seu nome ou telefone.</p>

      <h2>2. Dados tratados</h2>
      <ul>
        <li><strong>Conta (login Google):</strong> nome, e-mail, foto, cidade/região informadas e, se você quiser, telefone (armazenado criptografado).</li>
        <li><strong>Profissionais do transporte:</strong> vínculo com a empresa, matrícula e a localização do <strong>veículo</strong> enviada pelo celular somente durante a operação iniciada por você.</li>
        <li><strong>Passageiros:</strong> sua localização é usada apenas no aparelho para centralizar o mapa e, uma única vez, para confirmar que você está perto do ônibus no "Estou neste ônibus" — ela não é armazenada.</li>
        <li><strong>Ocorrências e mensagens:</strong> conteúdo enviado por profissionais (texto, fotos, áudios, vídeos e documentos), com local da ocorrência. Anexos ficam em armazenamento privado e só abrem por link temporário para quem participa da conversa.</li>
        <li><strong>Anunciantes:</strong> nome do negócio, CPF ou CNPJ, contato e dados de cobrança, usados para emitir cobranças e verificar o anunciante.</li>
        <li><strong>Publicidade:</strong> contamos exibições e cliques de cada anúncio por dia, sem identificar quem viu. Se você aceitar os cookies de publicidade, o Google (AdSense) pode exibir anúncios e usar cookies próprios; recusar não limita nenhuma função do app.</li>
        <li><strong>Audiência da rádio:</strong> ao tocar a Rádio da Quebrada, contamos de forma anônima onde ela está sendo ouvida (este app, o site da rádio ou o portal de notícias), por qual caminho você chegou (sem guardar o endereço da página), o tipo de aparelho e o tempo ouvido. Cada audição recebe um código novo, que não identifica você nem seu aparelho. <strong>Só se você permitir</strong>, usamos também sua região aproximada: a posição é arredondada no aparelho (cerca de 1 km) e guardamos apenas uma área aproximada e o município — mesmo que você já tenha liberado a localização para o mapa, a rádio pergunta separadamente.</li>
        <li><strong>Messenger:</strong> Se você ativar o Messenger, guardamos seu nome de exibição, título, cidade, a faixa de idade que você declarou (18+ ou 16–17, sem data de nascimento) e suas conversas, com o texto criptografado no banco. Só conversa quem aceitou o convite um do outro. Online, de onde você está conectado e o que você está ouvindo na rádio ficam desligados até você ligar, e só suas conexões veem. Mensagens apagadas somem para os dois na hora; o texto é eliminado em 30 dias (prazo para denúncias). Se alguém denunciar uma conversa, a moderação vê só as últimas mensagens até a denúncia.</li>
        <li><strong>Registros técnicos:</strong> endereço IP, navegador e ações administrativas (registro de auditoria), para segurança.</li>
      </ul>

      <h2>3. Para que usamos e bases legais</h2>
      <ul>
        <li>Prestar o serviço de informação de transporte e o rastreamento operacional — execução de contrato/procedimentos a pedido do titular (art. 7º, V).</li>
        <li>Segurança, prevenção a fraudes e melhoria do serviço — legítimo interesse (art. 7º, IX), com dados minimizados.</li>
        <li>Medir a audiência da rádio de forma anônima — legítimo interesse (art. 7º, IX); região aproximada do ouvinte — consentimento (art. 7º, I), que pode ser retirado abaixo.</li>
        <li>Notificações no celular e cookies de publicidade de terceiros — consentimento (art. 7º, I), que pode ser retirado nas configurações do aparelho ou limpando os dados do site.</li>
        <li>Guarda de registros exigidos por lei — cumprimento de obrigação legal (art. 7º, II).</li>
      </ul>

      <GeoConsentToggle />

      <h2>4. O que nunca fazemos</h2>
      <ul>
        <li>Mostrar ao público nome, foto ou contato de motoristas e cobradores: o mapa exibe o ônibus.</li>
        <li>Coletar a localização do profissional fora da operação iniciada por ele.</li>
        <li>Vender dados pessoais.</li>
      </ul>

      <h2>5. Compartilhamento</h2>
      <p>A empresa de transporte vê os dados operacionais dos próprios profissionais e veículos. Outras empresas veem apenas ocorrências na via, identificadas pelo nome da empresa. Provedores de infraestrutura (hospedagem, mapas, notificações), o processador de pagamentos (anunciantes) e, com seu consentimento, o Google AdSense tratam dados sob contrato. O Marketplace Lojas da Quebrada é um site independente: ao abri-lo, valem a política e os termos dele. [Listar operadores.]</p>

      <h2>6. Retenção</h2>
      <ul>
        <li>Histórico de posições dos veículos: {`${180}`} dias (configurável).</li>
        <li>Alertas e avisos do passageiro: até 30 dias.</li>
        <li>Audições da rádio (registro detalhado e anônimo): 30 dias; depois ficam só totais por hora, dia, origem e região.</li>
        <li>Conta: até o pedido de exclusão; após [15] dias de análise, os dados pessoais são anonimizados. Registros operacionais podem ser mantidos sem identificação.</li>
      </ul>

      <h2>7. Seus direitos (art. 18)</h2>
      <p>Confirmação, acesso, correção, anonimização, portabilidade, eliminação e informação sobre compartilhamento. No app: <strong>Perfil → Privacidade</strong> (baixar dados e pedir exclusão). Contato do encarregado: [nome e e-mail do encarregado].</p>

      <h2>8. Crianças e adolescentes</h2>
      <p>O uso sem cadastro é possível para todos. O cadastro com login é destinado a maiores de [idade definida pelo controlador].</p>

      <h2>9. Alterações</h2>
      <p>Mudanças relevantes serão comunicadas no app. Versão: [data].</p>
    </LegalLayout>
  )
}

export function TermsPage() {
  return (
    <LegalLayout title="Termos de Uso">
      <h2>1. O serviço</h2>
      <p>O Ônibus da Quebrada reúne informações de transporte coletivo do DF e Entorno: linhas, horários de fontes oficiais, posições de ônibus transmitidas por profissionais e relatos de ocorrências.</p>

      <h2>2. Informações sem garantia de horário</h2>
      <p>Posições, previsões de chegada e alertas são <strong>estimativas</strong> baseadas no GPS dos veículos e podem variar ou ficar indisponíveis. Horários programados seguem a fonte oficial indicada em cada linha. O app não substitui comunicados oficiais dos órgãos gestores e operadoras.</p>

      <h2>3. Profissionais do transporte</h2>
      <ul>
        <li>O vínculo depende de aprovação da empresa ou da administração; o login Google não comprova vínculo.</li>
        <li>Configure a operação com o veículo parado. É proibido usar o app de forma que comprometa a direção segura; o app bloqueia ações que exigem atenção com o veículo em movimento.</li>
        <li>Relatos de ocorrências devem ser verdadeiros. Relatos falsos podem levar à suspensão.</li>
      </ul>

      <h2>4. Uso proibido</h2>
      <ul>
        <li>Enviar localização falsa, automatizar contagens ("Estou no ponto", "Estou neste ônibus") ou tentar burlar limites.</li>
        <li>Publicar conteúdo ofensivo, discriminatório ou que exponha terceiros.</li>
        <li>Coletar dados da plataforma em massa sem autorização.</li>
      </ul>

      <h2>5. Dados de demonstração</h2>
      <p>Em ambientes de teste, conteúdos marcados como "Demonstração" são fictícios.</p>

      <h2>6. Responsabilidade e foro</h2>
      <p>[Cláusulas de limitação de responsabilidade, suspensão de contas, legislação aplicável e foro, a definir pelo responsável legal.]</p>
    </LegalLayout>
  )
}

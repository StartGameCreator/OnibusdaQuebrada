import type { ReactNode } from 'react'
import { Link } from 'react-router'
import { useSeo } from '@/components/useSeo'

const Part = ({ title, children }: { title: string; children: ReactNode }) => <section><h2 className="display text-2xl">{title}</h2><div className="mt-2 space-y-2">{children}</div></section>

/** O que este site faz com os dados. Descreve o comportamento do sistema; mudou o sistema, mude aqui. */
export function PrivacyPage() {
  useSeo({ title: 'Privacidade | Mecânicos da Quebrada', description: 'Quais dados o Mecânicos da Quebrada usa, para quê, por quanto tempo e como apagar.', path: '/privacidade' })
  return (
    <div className="wrap max-w-3xl space-y-8 pb-16 pt-10">
      <header><h1 className="display text-4xl md:text-5xl">Privacidade</h1><p className="mt-3 text-lg text-muted">O que o Mecânicos da Quebrada faz com os seus dados. Vale junto com a <a href="https://onibus.daquebrada.app.br/privacidade" className="font-semibold underline">política geral da Daquebrada</a>.</p></header>
      <Part title="Quem só procura uma oficina"><p>Não precisa de conta. A sua localização só é lida se você tocar em “Perto de mim”: ela sai do aparelho arredondada (cerca de 100 metros), serve para calcular a distância e não é guardada.</p><p>Contamos visitas e toques nos botões para a oficina saber o movimento. Guardamos só a soma do dia, nunca quem foi.</p></Part>
      <Part title="Quem agenda um serviço"><p>Pedimos nome, telefone, veículo e o problema para a oficina conseguir atender. WhatsApp, e-mail, placa e quilometragem ajudam, mas a placa, a quilometragem e o e-mail são opcionais. Esses dados ficam criptografados e só a oficina escolhida vê.</p><p>Se a oficina usa o Google Agenda, o pedido confirmado vira um evento na agenda dela, com os seus dados de contato e do veículo.</p><p>Você acompanha tudo por um link pessoal. Quem tem o link vê e muda o agendamento, então não compartilhe. Depois de encerrado, o botão “Apagar meus dados” limpa nome, contatos, placa e o que você escreveu. Sem isso, apagamos sozinhos depois de dois anos.</p></Part>
      <Part title="Quem avalia"><p>A avaliação aparece com o primeiro nome e a inicial do sobrenome. Você pode editar ou apagar quando quiser.</p></Part>
      <Part title="Quem tem oficina"><p>Nome, endereço, telefone, fotos, vídeos e serviços são públicos depois da aprovação. O número do WhatsApp não aparece escrito: o botão abre a conversa. CPF ou CNPJ, e-mail, nome do responsável e razão social ficam protegidos e só a própria oficina e a equipe veem.</p></Part>
      <Part title="Google"><p>O login usa a sua conta Google só para saber quem você é. A conexão com o Google Agenda é opcional, separada do login e feita por cada oficina. Com ela, lemos os horários ocupados da agenda escolhida e criamos, mudamos ou apagamos os eventos dos agendamentos feitos aqui. Guardamos o horário dos compromissos, não o título nem quem participa.</p><p>As autorizações ficam criptografadas, uma por oficina, e não são usadas para publicidade nem para treinar inteligência artificial. Desconectar no painel apaga a autorização daqui e a cancela no Google. Você também pode retirar em <a href="https://myaccount.google.com/connections" target="_blank" rel="noopener" className="font-semibold underline">myaccount.google.com/connections</a>.</p><p>O uso das informações recebidas das APIs do Google segue a <a href="https://developers.google.com/terms/api-services-user-data-policy" target="_blank" rel="noopener" className="font-semibold underline">Política de Dados do Usuário dos Serviços de API do Google</a>, incluindo os requisitos de uso limitado.</p></Part>
      <Part title="Ver, corrigir ou apagar"><p>Seus agendamentos e avaliações estão em <Link to="/meus-agendamentos" className="font-semibold underline">Meus agendamentos</Link>; os dados da oficina, no <Link to="/painel" className="font-semibold underline">painel</Link>. Para apagar a conta inteira, em todos os sites da Daquebrada, use <a href="https://onibus.daquebrada.app.br/perfil" className="font-semibold underline">a página do seu perfil</a>.</p></Part>
    </div>
  )
}

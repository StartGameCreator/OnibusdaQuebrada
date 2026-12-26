import type { ReactNode } from 'react'
import { Link } from 'react-router'
import { useSeo } from '@/components/useSeo'

const Part = ({ title, children }: { title: string; children: ReactNode }) => <section><h2 className="display text-2xl">{title}</h2><div className="mt-2 space-y-2">{children}</div></section>

/** O que este site faz com os dados. Descreve o comportamento do sistema; mudou o sistema, mude aqui. */
export function PrivacyPage() {
  useSeo({ title: 'Privacidade | Delivery Food da Quebrada', description: 'Quais dados o Delivery Food da Quebrada usa, para quê, por quanto tempo e como apagar.', path: '/privacidade' })
  return (
    <div className="wrap max-w-3xl space-y-8 pb-16 pt-10">
      <header><h1 className="display text-4xl md:text-5xl">Privacidade</h1><p className="mt-3 text-lg text-muted">O que o Delivery Food da Quebrada faz com os seus dados. Vale junto com a <a href="https://onibus.daquebrada.app.br/privacidade" className="font-semibold underline">política geral da Daquebrada</a>.</p></header>
      <Part title="Quem só olha o cardápio"><p>Não precisa de conta. A localização só é lida se você tocar em “Usar minha localização”: ela sai arredondada (cerca de 100 metros), serve para calcular taxa e tempo e fica guardada só no seu aparelho. A sacola também.</p><p>Contamos visitas para a loja saber o movimento. Guardamos só a soma do dia, nunca quem foi.</p></Part>
      <Part title="Quem faz um pedido"><p>A loja recebe o seu nome, o celular, os itens e, na entrega, o endereço. O entregador recebe o endereço e o celular só enquanto está com a sua entrega. A cozinha vê apenas os itens. Endereço, celular e recados ficam criptografados.</p><p>Dois anos depois do pedido, apagamos nome, celular, endereço e recados. Ficam os valores, que a loja precisa guardar.</p></Part>
      <Part title="Pagamento"><p>O pagamento pelo site acontece na página do Mercado Pago, na conta da loja escolhida. Nós não recebemos nem guardamos número de cartão. Guardamos o número da transação, o valor e a situação.</p></Part>
      <Part title="Quem avalia"><p>A avaliação aparece com o primeiro nome e a inicial do sobrenome.</p></Part>
      <Part title="Quem tem loja"><p>Nome, endereço, telefone, fotos e cardápio são públicos depois da aprovação. O número do WhatsApp não aparece escrito: o botão abre a conversa. CPF ou CNPJ, e-mail e nome do responsável ficam protegidos e só a própria loja e a equipe veem. A autorização do Mercado Pago fica criptografada, uma por loja, e pode ser retirada no painel.</p></Part>
      <Part title="Quem entrega"><p>A localização só é lida com você disponível e com o site aberto. Guardamos apenas a última posição, sem histórico, e apagamos quando você fica indisponível. O cliente só vê a posição depois que você sai com o pedido dele.</p><p>As fotos dos documentos ficam em área privada, são vistas só pela equipe e são apagadas depois da análise.</p></Part>
      <Part title="Ver, corrigir ou apagar"><p>Pedidos, endereços e avisos estão em <Link to="/conta" className="font-semibold underline">Minha conta</Link>; os dados da loja, no <Link to="/painel" className="font-semibold underline">painel</Link>. Para apagar a conta inteira, em todos os sites da Daquebrada, use <a href="https://onibus.daquebrada.app.br/perfil" className="font-semibold underline">a página do seu perfil</a>.</p></Part>
    </div>
  )
}

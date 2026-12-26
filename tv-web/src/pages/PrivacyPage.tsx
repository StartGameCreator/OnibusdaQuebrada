import type { ReactNode } from 'react'
import { Link } from 'react-router'
import { useSeo } from '@/components/useSeo'

const Part = ({ title, children }: { title: string; children: ReactNode }) => <section><h2 className="display text-2xl">{title}</h2><div className="mt-2 space-y-2 leading-relaxed text-white/85">{children}</div></section>
const a = 'font-semibold underline underline-offset-4'

/** O que este site faz com os dados. Descreve o comportamento do sistema; mudou o sistema, mude aqui. */
export function PrivacyPage() {
  useSeo({ title: 'Privacidade e remoção de conteúdo | TV da Quebrada', description: 'Quais dados a TV da Quebrada usa, para quê, e como pedir a remoção de um vídeo.', path: '/privacidade' })
  return (
    <div className="wrap max-w-3xl space-y-8 pb-8 pt-10">
      <header><h1 className="display text-4xl md:text-5xl">Privacidade e remoção de conteúdo</h1><p className="mt-3 text-lg text-muted">O que a TV da Quebrada faz com os seus dados. Vale junto com a <a href="https://onibus.daquebrada.app.br/privacidade" className={a}>política geral da Daquebrada</a>.</p></header>
      <Part title="Assistir não pede cadastro"><p>Dá para ver tudo sem conta. Contamos visitas, reproduções e tempo assistido para saber o que faz sucesso, mas guardamos só a soma do dia por programa e tipo de aparelho, nunca quem assistiu.</p></Part>
      <Part title="Minha TV"><p>Sem conta, o histórico e a sua lista ficam só neste aparelho. Com a conta da Daquebrada, ficam guardados para você continuar em outra tela, e só você vê. Dá para apagar tudo em <Link to="/minha-tv" className={a}>Minha TV</Link>.</p></Part>
      <Part title="Vídeos do YouTube e de outras fontes"><p>Os vídeos vêm direto da fonte de cada um, como o YouTube, e só carregam depois que você toca em assistir. Usamos o player do YouTube no modo de privacidade reforçada. A partir daí, vale também a <a href="https://policies.google.com/privacy" target="_blank" rel="noopener" className={a}>política de privacidade do Google</a>. As miniaturas dos vídeos do YouTube são carregadas dos servidores dele.</p></Part>
      <Part title="Pedir a remoção de um vídeo"><p>Se o conteúdo é seu, se aparece a sua imagem ou voz, ou se algo está errado, abra o programa e toque em “Denunciar ou pedir remoção”. Não precisa de conta. A equipe analisa e, se o pedido procede, tira do ar.</p><p>O contato que você deixar fica criptografado, serve só para a resposta e é visto só por quem analisa.</p></Part>
      <Part title="Classificação indicativa"><p>Cada programa mostra a idade recomendada, informada por quem publicou. Se achar que está errada, avise pelo mesmo botão.</p></Part>
      <Part title="Apagar a conta"><p>Para apagar a conta inteira, em todos os sites da Daquebrada, use <a href="https://onibus.daquebrada.app.br/perfil" className={a}>a página do seu perfil</a>. O histórico e a lista da TV saem junto.</p></Part>
    </div>
  )
}

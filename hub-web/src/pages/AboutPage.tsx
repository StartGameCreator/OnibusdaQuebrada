import { Link } from 'react-router'
import { ArrowRight, BadgeCheck, HeartHandshake, KeyRound, MapPin, Store } from 'lucide-react'
import { CtaBand, MoreLink, PageIntro } from '@/components/Blocks'

const VALUES = [
  { icon: MapPin, title: 'Feito para a quebrada', text: 'Cada serviço parte das necessidades de quem vive nas periferias do DF e Entorno, com linguagem simples e pensado primeiro para o celular.' },
  { icon: BadgeCheck, title: 'Informação de verdade', text: 'O que aparece nos nossos serviços vem de dados reais. Quando a gente não sabe, dizemos que não sabemos, em vez de inventar.' },
  { icon: KeyRound, title: 'Seus dados, sua escolha', text: 'Entrada com a conta Google, sem senha nova. Dados pessoais protegidos e o controle de onde sua conta está aberta fica com você.' },
  { icon: Store, title: 'Economia local primeiro', text: 'Damos espaço para o comércio, os profissionais e os artistas da região, para o dinheiro e as oportunidades circularem perto de casa.' },
]

const STEPS = [
  { title: 'Começou pelo ônibus', text: 'O primeiro serviço foi o Ônibus da Quebrada: saber onde o ônibus está e quando ele passa, na palma da mão.' },
  { title: 'Cresceu ouvindo a comunidade', text: 'Vieram as notícias locais, a rádio, os classificados, os profissionais, os cursos, a cultura e os eventos.' },
  { title: 'Virou um ecossistema', text: 'Hoje são vários sites que conversam entre si, com o Lojas da Quebrada como marketplace oficial e projeto piloto.' },
  { title: 'Uma conta para tudo', text: 'Este site reúne todos os serviços e o login central: você entra uma vez e usa o que precisar.' },
]

export function AboutPage() {
  return (
    <>
      <PageIntro eyebrow="Sobre nós" title={<>Uma rede de serviços digitais para as <span className="underline decoration-brand decoration-[6px] underline-offset-[10px]">quebradas</span> do DF e Entorno.</>}>
        A Daquebrada junta, num lugar só, serviços que fazem diferença no dia a dia de quem vive longe do centro: se deslocar, se informar, trabalhar, comprar, vender e fazer cultura.
      </PageIntro>

      <section className="border-y border-line bg-white">
        <div className="mx-auto grid max-w-6xl gap-12 px-5 py-20 md:grid-cols-2 md:py-24">
          <div>
            <p className="eyebrow">Nossa missão</p>
            <p className="mt-5 text-2xl font-medium leading-snug tracking-tight md:text-3xl">Levar para as periferias a mesma tecnologia que já facilita a vida em outros lugares, feita a partir da nossa realidade.</p>
          </div>
          <div className="space-y-5 text-lg leading-relaxed text-neutral-600">
            <p>Acreditamos que informação confiável, oportunidades de trabalho e um comércio local forte mudam a vida de um bairro. Por isso cada serviço é pensado para ser simples de usar, leve no celular e útil logo no primeiro acesso.</p>
            <p>Somos um único ecossistema: a mesma base, a mesma identidade e a mesma conta em todos os sites.</p>
          </div>
        </div>
      </section>

      <section className="mx-auto max-w-6xl px-5 py-20 md:py-24">
        <p className="eyebrow">Como chegamos aqui</p>
        <h2 className="mt-4 text-3xl font-semibold tracking-tight md:text-5xl">Um serviço puxou o outro.</h2>
        <ol className="mt-12 grid gap-8 md:grid-cols-4">
          {STEPS.map((s, i) => (
            <li key={s.title} className="relative border-t-2 border-ink/10 pt-6">
              <span className="absolute -top-[9px] left-0 h-4 w-4 rounded-full border-4 border-cream bg-brand" aria-hidden />
              <p className="text-sm font-semibold text-neutral-400">0{i + 1}</p>
              <h3 className="mt-1 text-lg font-semibold">{s.title}</h3>
              <p className="mt-2 leading-relaxed text-neutral-600">{s.text}</p>
            </li>
          ))}
        </ol>
      </section>

      <section className="border-y border-line bg-white">
        <div className="mx-auto max-w-6xl px-5 py-20 md:py-24">
          <div className="flex flex-wrap items-end justify-between gap-6">
            <div>
              <p className="eyebrow">O que acreditamos</p>
              <h2 className="mt-4 text-3xl font-semibold tracking-tight md:text-5xl">Nossos valores.</h2>
            </div>
            <HeartHandshake className="hidden h-12 w-12 text-brand md:block" aria-hidden />
          </div>
          <div className="mt-12 grid gap-5 sm:grid-cols-2">
            {VALUES.map((v) => { const Icon = v.icon; return (
              <div key={v.title} className="soft-card p-8">
                <span className="grid h-11 w-11 place-items-center rounded-2xl bg-cream ring-1 ring-line"><Icon className="h-5 w-5" aria-hidden /></span>
                <h3 className="mt-5 text-xl font-semibold">{v.title}</h3>
                <p className="mt-2 leading-relaxed text-neutral-600">{v.text}</p>
              </div>) })}
          </div>
          <p className="mt-10"><MoreLink to="/conta-unica">Como protegemos sua conta</MoreLink></p>
        </div>
      </section>

      <CtaBand title="Conheça o que a Daquebrada faz." text="Mobilidade, informação, compra e venda, trabalho, cultura e caminhos para o seu negócio.">
        <Link to="/servicos" className="inline-flex items-center gap-2 rounded-full bg-ink px-6 py-3.5 font-semibold text-paper hover:bg-neutral-800">Ver os serviços <ArrowRight className="h-4 w-4" aria-hidden /></Link>
      </CtaBand>
    </>
  )
}

import { Link } from 'react-router'
import { ArrowRight, ArrowUpRight } from 'lucide-react'
import { CATEGORIES, byCategory } from '@/services/catalog'
import { CtaBand, MoreLink, Orbit } from '@/components/Blocks'
import { googleLoginUrl } from '@/services/api'
import { useMe } from '@/services/session'

export function HomePage() {
  const { logged } = useMe()
  return (
    <>
      {/* Apresentação */}
      <section className="mx-auto grid max-w-6xl items-center gap-12 px-5 pb-20 pt-8 md:pt-14 lg:grid-cols-[1.1fr_1fr]">
        <div>
          <p className="eyebrow fade-up">Daquebrada · DF e Entorno</p>
          <h1 className="fade-up mt-5 text-[2.5rem] font-semibold leading-[1.06] tracking-tight md:text-6xl lg:text-[4.1rem]" style={{ animationDelay: '60ms' }}>
            Tecnologia que nasce na <span className="relative inline-block"><span className="relative z-10">quebrada</span><span className="absolute inset-x-0 bottom-1 h-3 rounded-full bg-brand/70 md:bottom-2 md:h-4" aria-hidden /></span> e trabalha para ela.
          </h1>
          <p className="fade-up mt-6 max-w-xl text-lg leading-relaxed text-neutral-600" style={{ animationDelay: '120ms' }}>
            Somos uma rede de serviços digitais para quem vive nas periferias do DF e Entorno: mobilidade, informação, trabalho, comércio e cultura, com uma conta só.
          </p>
          <div className="fade-up mt-9 flex flex-wrap gap-3" style={{ animationDelay: '180ms' }}>
            <Link to="/conheca" className="inline-flex items-center gap-2 rounded-full bg-ink px-6 py-3.5 font-semibold text-paper transition hover:bg-neutral-800">Conheça a Daquebrada <ArrowRight className="h-4 w-4" aria-hidden /></Link>
            <Link to="/servicos" className="inline-flex items-center gap-2 rounded-full border border-ink/15 bg-white px-6 py-3.5 font-semibold transition hover:border-ink/40">Ver os serviços</Link>
          </div>
        </div>
        <div className="hidden md:block"><Orbit /></div>
      </section>

      {/* Quem somos (resumo) */}
      <section className="border-y border-line bg-white">
        <div className="mx-auto grid max-w-6xl gap-10 px-5 py-20 md:grid-cols-[1fr_1.2fr] md:py-28">
          <div>
            <p className="eyebrow">Quem somos</p>
            <h2 className="mt-4 text-3xl font-semibold leading-tight tracking-tight md:text-5xl">Feito por perto, para quem está perto.</h2>
          </div>
          <div className="space-y-5 text-lg leading-relaxed text-neutral-600">
            <p>A Daquebrada começou pelo transporte, com o Ônibus da Quebrada, e cresceu ouvindo o que faltava no dia a dia da comunidade: informação local, um lugar para vender e contratar, espaço para a cultura e para aprender uma profissão.</p>
            <p>Cada serviço tem o seu site, mas todos funcionam juntos e com a mesma conta.</p>
            <div className="pt-2"><MoreLink to="/sobre">Nossa história e o que acreditamos</MoreLink></div>
          </div>
        </div>
      </section>

      {/* O que fazemos */}
      <section className="mx-auto max-w-6xl px-5 py-20 md:py-28">
        <div className="flex flex-wrap items-end justify-between gap-6">
          <div>
            <p className="eyebrow">O que fazemos</p>
            <h2 className="mt-4 max-w-2xl text-3xl font-semibold leading-tight tracking-tight md:text-5xl">Seis áreas, um mesmo cuidado.</h2>
          </div>
          <MoreLink to="/servicos">Todos os serviços</MoreLink>
        </div>
        <div className="mt-12 grid grid-cols-2 gap-px overflow-hidden rounded-3xl border border-line bg-line lg:grid-cols-3">
          {CATEGORIES.map((c) => {
            const Icon = c.icon
            return (
              <Link key={c.id} to={`/servicos/${c.id}`} className="group flex flex-col bg-white p-5 transition-colors hover:bg-cream sm:p-8">
                <span className="grid h-12 w-12 place-items-center rounded-2xl bg-brand/90 transition-transform duration-300 group-hover:-rotate-6"><Icon className="h-5 w-5" aria-hidden /></span>
                <h3 className="mt-5 text-lg font-semibold sm:mt-6 sm:text-xl">{c.name}</h3>
                <p className="mt-2 flex-1 text-sm text-neutral-600 sm:text-base">{c.hint}</p>
                <span className="mt-6 inline-flex items-center gap-1.5 text-sm font-semibold text-neutral-500 transition-colors group-hover:text-ink">
                  {byCategory(c.id).length} {byCategory(c.id).length === 1 ? 'serviço' : 'serviços'} <ArrowUpRight className="h-4 w-4 transition-transform group-hover:-translate-y-0.5 group-hover:translate-x-0.5" aria-hidden /></span>
              </Link>
            )
          })}
        </div>
      </section>

      <CtaBand title="Uma conta para todos os serviços." text="Entre uma vez com sua conta Google e abra qualquer serviço da Daquebrada já conectado.">
        <Link to="/conta-unica" className="inline-flex items-center gap-2 rounded-full bg-ink px-6 py-3.5 font-semibold text-paper hover:bg-neutral-800">Como funciona <ArrowRight className="h-4 w-4" aria-hidden /></Link>
        {!logged && <a href={googleLoginUrl()} className="inline-flex items-center gap-2 rounded-full bg-white/70 px-6 py-3.5 font-semibold hover:bg-white">Entrar</a>}
      </CtaBand>
    </>
  )
}

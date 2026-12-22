import type { ReactNode } from 'react'
import { Link } from 'react-router'
import { ArrowRight } from 'lucide-react'
import { LogoMark } from './Logo'
import { CATEGORIES } from '@/services/catalog'

export function PageIntro({ eyebrow, title, children }: { eyebrow: string; title: ReactNode; children?: ReactNode }) {
  return (
    <section className="mx-auto max-w-6xl px-5 pb-12 pt-10 md:pb-16 md:pt-16">
      <p className="eyebrow fade-up">{eyebrow}</p>
      <h1 className="fade-up mt-4 max-w-4xl text-4xl font-semibold leading-[1.08] tracking-tight md:text-6xl" style={{ animationDelay: '60ms' }}>{title}</h1>
      {children && <div className="fade-up mt-6 max-w-2xl text-lg leading-relaxed text-neutral-600" style={{ animationDelay: '120ms' }}>{children}</div>}
    </section>
  )
}

export function MoreLink({ to, children }: { to: string; children: ReactNode }) {
  return <Link to={to} className="group inline-flex items-center gap-2 font-semibold underline decoration-brand decoration-2 underline-offset-[6px] hover:decoration-ink">{children}<ArrowRight className="h-4 w-4 transition-transform group-hover:translate-x-1" aria-hidden /></Link>
}

/** Topo da página inicial: a marca no centro e as áreas em volta; cada área é um link para a sua página de serviços. */
export function Orbit() {
  const R = 42
  return (
    <nav className="orbit-in relative mx-auto aspect-square w-full max-w-[30rem]" aria-label="Áreas da Daquebrada">
      <div className="absolute inset-[8%] rounded-full bg-brand/25 blur-3xl" aria-hidden />
      <svg className="absolute inset-0 h-full w-full" viewBox="0 0 100 100" aria-hidden>
        <circle cx="50" cy="50" r={R} fill="none" stroke="#171717" strokeOpacity=".12" strokeDasharray="1 2.2" strokeWidth=".5" />
        <circle cx="50" cy="50" r="26" fill="none" stroke="#171717" strokeOpacity=".08" strokeWidth=".4" />
      </svg>
      <div className="absolute left-1/2 top-1/2 grid h-[30%] w-[30%] -translate-x-1/2 -translate-y-1/2 place-items-center rounded-full bg-white p-2 shadow-[0_20px_50px_-20px_rgb(0_0_0/0.35)]" aria-hidden>
        <LogoMark className="!h-full" />
      </div>
      {CATEGORIES.map((c, i) => {
        const a = (i / CATEGORIES.length) * Math.PI * 2 - Math.PI / 2
        const Icon = c.icon
        return (
          <div key={c.id} className="absolute -translate-x-1/2 -translate-y-1/2" style={{ left: `${50 + R * Math.cos(a)}%`, top: `${50 + R * Math.sin(a)}%` }}>
            <Link to={`/servicos/${c.id}`} className="group flex min-h-11 items-center gap-2 whitespace-nowrap rounded-full border border-line bg-white py-1.5 pl-1.5 pr-3.5 text-sm font-medium shadow-sm transition duration-200 hover:-translate-y-0.5 hover:border-ink/40 hover:shadow-md active:translate-y-0 active:scale-[0.98]">
              <span className="grid h-8 w-8 place-items-center rounded-full bg-brand transition-transform duration-200 group-hover:-rotate-6"><Icon className="h-4 w-4" aria-hidden /></span>{c.name}
            </Link>
          </div>
        )
      })}
    </nav>
  )
}

export function CtaBand({ title, text, children }: { title: string; text: string; children: ReactNode }) {
  return (
    <section className="mx-auto max-w-6xl px-5 py-16">
      <div className="relative overflow-hidden rounded-[2rem] bg-brand px-8 py-12 md:px-14 md:py-16">
        <div className="absolute -right-16 -top-16 h-64 w-64 rounded-full bg-white/30 blur-2xl" aria-hidden />
        <div className="relative grid items-center gap-8 md:grid-cols-[1.4fr_1fr]">
          <div>
            <h2 className="text-3xl font-semibold leading-tight tracking-tight md:text-4xl">{title}</h2>
            <p className="mt-3 max-w-xl text-lg text-ink/75">{text}</p>
          </div>
          <div className="flex flex-wrap gap-3 md:justify-end">{children}</div>
        </div>
      </div>
    </section>
  )
}

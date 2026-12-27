import { Link, Navigate, useParams } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { ArrowLeft, ArrowRight, ArrowUpRight, Newspaper, Radio } from 'lucide-react'
import { api } from '@/services/api'
import { CATEGORIES, SERVICES, byCategory, categoryById } from '@/services/catalog'
import { MoreLink, PageIntro } from '@/components/Blocks'
import { ServiceCard } from '@/components/ServiceCard'

/** /servicos — as áreas; cada uma leva à sua página. */
export function ServicesPage() {
  const lojas = SERVICES.find((s) => s.id === 'lojas')!
  return (
    <>
      <PageIntro eyebrow="Serviços" title="Tudo o que a Daquebrada oferece, organizado por área.">
        Escolha uma área para conhecer os serviços. Cada um tem o seu site, e todos usam a mesma conta.
      </PageIntro>
      <section className="mx-auto max-w-6xl px-5 pb-10">
        <div className="grid gap-5 md:grid-cols-2">
          {CATEGORIES.map((c, i) => {
            const Icon = c.icon
            const items = byCategory(c.id)
            return (
              <Link key={c.id} to={`/servicos/${c.id}`} className="soft-card group flex min-w-0 flex-col p-8 transition-shadow duration-300 hover:shadow-[0_1px_2px_rgb(0_0_0/0.04),0_24px_48px_-24px_rgb(0_0_0/0.25)] md:p-10">
                <div className="flex items-center justify-between">
                  <span className="grid h-12 w-12 place-items-center rounded-2xl bg-brand transition-transform duration-300 group-hover:-rotate-6"><Icon className="h-5 w-5" aria-hidden /></span>
                  <span className="text-sm font-semibold text-neutral-400">0{i + 1}</span>
                </div>
                <p className="eyebrow mt-8">{c.name}</p>
                <h2 className="mt-2 text-2xl font-semibold leading-snug tracking-tight">{c.title}</h2>
                <p className="mt-3 flex-1 leading-relaxed text-neutral-600">{c.text}</p>
                <div className="mt-8 flex items-center justify-between border-t border-line pt-5">
                  <span className="truncate text-sm text-neutral-500">{items.map((s) => s.name.replace(/ da Quebrada| na Daquebrada/, '')).join(' · ')}</span>
                  <ArrowRight className="h-5 w-5 shrink-0 transition-transform group-hover:translate-x-1" aria-hidden />
                </div>
              </Link>
            )
          })}
        </div>
      </section>
      <section className="mx-auto max-w-6xl px-5 pb-20">
        <a href={lojas.url} className="group flex flex-wrap items-center gap-5 rounded-3xl border border-dashed border-ink/20 px-8 py-7 hover:border-ink/40">
          <span className="eyebrow">{lojas.badge}</span>
          <span className="text-lg"><b className="font-semibold">{lojas.name}</b> <span className="text-neutral-600">— o marketplace oficial da Daquebrada.</span></span>
          <span className="ml-auto inline-flex items-center gap-1.5 font-semibold">Visitar <ArrowUpRight className="h-4 w-4 transition-transform group-hover:-translate-y-0.5 group-hover:translate-x-0.5" aria-hidden /></span>
        </a>
      </section>
    </>
  )
}

interface Card { slug: string; title: string; cover_url: string | null; category: { name: string } | null; published_at: string | null }
interface Now { live?: { is_live: boolean } | null; now_playing?: { title?: string; artist?: string } | null; current_program?: { name?: string } | null }

/** Na área de Informação: as últimas matérias e o que está no ar na rádio, das APIs públicas. */
function NowOnAir() {
  const news = useQuery({ queryKey: ['news'], queryFn: () => api<{ data: Card[] }>('/news/articles', { auth: false }), staleTime: 300_000, retry: 1 })
  const radio = useQuery({ queryKey: ['radio'], queryFn: () => api<{ data: Now | null }>('/radio-web/now', { auth: false }), refetchInterval: 60_000, retry: 1 })
  const items = (news.data?.data ?? []).slice(0, 3)
  const r = radio.data?.data
  const onAir = r?.now_playing?.title ? `${r.now_playing.title}${r.now_playing.artist ? ` — ${r.now_playing.artist}` : ''}` : r?.current_program?.name
  if (!items.length && !onAir) return null
  return (
    <section className="mx-auto max-w-6xl px-5 pb-6">
      <p className="eyebrow">Agora</p>
      <div className="mt-5 grid gap-5 lg:grid-cols-[2fr_1fr]">
        <ul className="soft-card divide-y divide-line">
          {items.map((a) => (
            <li key={a.slug}><a href={`https://noticias.daquebrada.app.br/materia/${a.slug}`} className="group flex items-start gap-4 p-6 hover:bg-cream">
              <Newspaper className="mt-1 h-5 w-5 shrink-0 text-neutral-400" aria-hidden />
              <span className="min-w-0 flex-1"><span className="block text-xs text-neutral-500">{a.category?.name}{a.published_at ? ` · ${new Date(a.published_at).toLocaleDateString('pt-BR', { day: '2-digit', month: 'long' })}` : ''}</span>
                <span className="mt-1 block font-semibold leading-snug group-hover:underline">{a.title}</span></span>
              <ArrowUpRight className="h-4 w-4 shrink-0 text-neutral-400" aria-hidden /></a></li>
          ))}
        </ul>
        {onAir && (
          <a href="https://radio.daquebrada.app.br" className="soft-card flex flex-col justify-between bg-ink p-7 text-paper">
            <span className="flex items-center gap-2 text-sm text-brand"><Radio className="h-4 w-4" aria-hidden />Rádio da Quebrada{r?.live?.is_live && <span className="ml-auto rounded-full bg-alert px-2 py-0.5 text-[11px] font-semibold text-white">AO VIVO</span>}</span>
            <span className="my-6 text-xl font-semibold leading-snug">{onAir}</span>
            <span className="inline-flex items-center gap-1.5 text-sm font-semibold">Ouvir agora <ArrowUpRight className="h-4 w-4" aria-hidden /></span>
          </a>
        )}
      </div>
    </section>
  )
}

/** /servicos/:area — os serviços de uma área, com o caminho até cada um. */
export function CategoryPage() {
  const { area } = useParams()
  const c = categoryById(area)
  if (!c) return <Navigate to="/servicos" replace />
  const Icon = c.icon
  const others = CATEGORIES.filter((x) => x.id !== c.id)
  return (
    <>
      <div className="mx-auto max-w-6xl px-5 pt-8"><Link to="/servicos" className="inline-flex items-center gap-1.5 text-sm text-neutral-600 hover:text-ink"><ArrowLeft className="h-4 w-4" aria-hidden />Todas as áreas</Link></div>
      <PageIntro eyebrow={c.name} title={c.title}>{c.text}</PageIntro>
      <section className="mx-auto max-w-6xl space-y-5 px-5 pb-16">
        {byCategory(c.id).map((s) => <ServiceCard key={s.id} s={s} />)}
      </section>
      {c.id === 'informacao' && <NowOnAir />}
      <section className="border-t border-line bg-white">
        <div className="mx-auto max-w-6xl px-5 py-16">
          <div className="flex items-center gap-3"><span className="grid h-9 w-9 place-items-center rounded-xl bg-cream ring-1 ring-line"><Icon className="h-4 w-4" aria-hidden /></span><p className="eyebrow">Outras áreas</p></div>
          <ul className="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
            {others.map((o) => { const OIcon = o.icon; return (
              <li key={o.id}><Link to={`/servicos/${o.id}`} className="flex items-center gap-3 rounded-2xl border border-line px-4 py-3.5 hover:border-ink/30 hover:bg-cream">
                <OIcon className="h-4 w-4 text-neutral-500" aria-hidden /><span className="font-medium">{o.name}</span></Link></li>) })}
          </ul>
          <p className="mt-10"><MoreLink to="/conta-unica">Use todos com uma conta só</MoreLink></p>
        </div>
      </section>
    </>
  )
}

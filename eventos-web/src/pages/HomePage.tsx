import { useEffect, useState } from 'react'
import { Link } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { Camera, ChevronLeft, ChevronRight, Images, PlayCircle } from 'lucide-react'
import { api } from '@/services/api'
import { day } from '@/lib'
import { CoverageCard, Empty, EventTile, Img, SectionTitle } from '@/components/Cards'
import type { Coverage, EventCard } from '@/types'

interface Home { featured: Coverage[]; latest: Coverage[]; week: EventCard[]; videos: Coverage[] }

/** Destaque grande que troca sozinho (pausa ao passar o mouse; sem animação para quem pediu menos movimento). */
function Hero({ items }: { items: Coverage[] }) {
  const [i, setI] = useState(0)
  const [paused, setPaused] = useState(false)
  useEffect(() => {
    if (items.length < 2 || paused || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return
    const t = setInterval(() => setI((x) => (x + 1) % items.length), 6000)
    return () => clearInterval(t)
  }, [items.length, paused])
  const c = items[i]
  if (!c) return null
  return (
    <section aria-roledescription="carrossel" aria-label="Coberturas em destaque" onMouseEnter={() => setPaused(true)} onMouseLeave={() => setPaused(false)} className="relative overflow-hidden bg-black">
      <div className="relative mx-auto aspect-[4/5] max-h-[78vh] w-full sm:aspect-[21/9]">
        {c.cover ? <Img key={c.id} p={c.cover} sizes="100vw" eager className="absolute inset-0 size-full object-cover" /> : c.video_thumb && <img src={c.video_thumb} alt="" className="absolute inset-0 size-full object-cover" />}
        <div className="absolute inset-0 bg-gradient-to-t from-[#0B0B0B] via-black/40 to-black/10" />
        <div className="absolute inset-x-0 bottom-0 mx-auto max-w-7xl px-4 pb-8 sm:pb-12">
          <p className="inline-flex items-center gap-2 rounded-full bg-brand px-3 py-1 text-xs font-black uppercase tracking-wider text-ink"><Camera size={14} /> Cobertura</p>
          <h1 className="mt-3 max-w-4xl text-3xl font-black leading-[1.05] tracking-tight text-white sm:text-6xl">{c.title}</h1>
          {c.subtitle && <p className="mt-2 max-w-2xl text-lg text-neutral-200">{c.subtitle}</p>}
          <p className="mt-3 text-sm font-semibold text-neutral-300">{[day(c.happened_on), c.venue, c.city].filter(Boolean).join(' · ')}{c.credit ? ` · 📷 ${c.credit}` : ''}</p>
          <div className="mt-5 flex flex-wrap gap-2">
            <Link to={c.url_path} className="btn-primary"><Images size={18} /> Ver {c.photos_count ? `as ${c.photos_count} fotos` : 'a cobertura'}</Link>
            {c.has_video && <Link to={`${c.url_path}#video`} className="btn bg-white/10 text-white hover:bg-white/20"><PlayCircle size={18} /> Assistir</Link>}
          </div>
        </div>
        {items.length > 1 && (
          <div className="absolute bottom-4 right-4 flex items-center gap-2">
            <button onClick={() => setI((i - 1 + items.length) % items.length)} aria-label="Destaque anterior" className="rounded-full bg-black/60 p-2 text-white hover:bg-black/80"><ChevronLeft size={20} /></button>
            <span className="text-xs font-bold text-white" aria-live="polite">{i + 1}/{items.length}</span>
            <button onClick={() => setI((i + 1) % items.length)} aria-label="Próximo destaque" className="rounded-full bg-black/60 p-2 text-white hover:bg-black/80"><ChevronRight size={20} /></button>
          </div>
        )}
      </div>
    </section>
  )
}

export function HomePage() {
  const q = useQuery({ queryKey: ['ev-home'], queryFn: () => api<{ data: Home }>('/eventos/home') })
  const d = q.data?.data
  useEffect(() => { document.title = 'Eventos da Quebrada — fotos das festas e agenda da noite' }, [])
  const hero = d ? (d.featured.length ? d.featured : d.latest.slice(0, 3)) : []
  const rest = d ? (d.featured.length ? d.latest : d.latest.slice(3)) : []

  return (
    <div>
      {q.isLoading ? <div className="aspect-[4/5] animate-pulse bg-neutral-900 sm:aspect-[21/9]" /> : <Hero items={hero} />}
      <div className="mx-auto max-w-7xl space-y-14 px-4 py-10">
        <section>
          <SectionTitle title="Agenda da semana" to="/agenda" cta="Agenda completa" />
          {!d ? null : !d.week.length ? <Empty>Nenhum evento divulgado para os próximos dias. <Link to="/painel" className="font-bold text-brand underline">Produtor? Divulgue o seu.</Link></Empty> : (
            <div className="-mx-4 flex snap-x gap-3 overflow-x-auto px-4 pb-2">
              {d.week.map((e) => <div key={e.id} className="w-[46vw] max-w-[220px] shrink-0 snap-start"><EventTile e={e} /></div>)}
            </div>
          )}
        </section>

        <section>
          <SectionTitle title="Últimas coberturas" to="/coberturas" />
          {!d ? null : !rest.length && !hero.length ? <Empty>As primeiras coberturas estão chegando.</Empty> : (
            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">{rest.map((c, i) => <div key={c.id} className={i === 0 ? 'sm:col-span-2' : ''}><CoverageCard c={c} big={i === 0} /></div>)}</div>
          )}
        </section>

        {d && d.videos.length > 0 && (
          <section>
            <SectionTitle title="Vídeos" to="/videos" />
            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">{d.videos.map((c) => <CoverageCard key={c.id} c={c} />)}</div>
          </section>
        )}

        <section className="overflow-hidden rounded-3xl bg-gradient-to-br from-brand to-[#ffb800] p-6 text-ink sm:p-10">
          <h2 className="text-3xl font-black tracking-tight sm:text-4xl">Fotógrafo, filmmaker ou produtor?</h2>
          <p className="mt-2 max-w-2xl text-lg">Publique suas coberturas com crédito e perfil, ou divulgue a agenda da sua casa. As fotos viram WebP em alta, leves para quem vê no celular.</p>
          <Link to="/painel" className="btn-dark mt-5">Quero ser parceiro</Link>
        </section>
      </div>
    </div>
  )
}

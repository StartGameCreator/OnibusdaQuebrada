import { useEffect, useState } from 'react'
import { Link } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { api } from '@/services/api'
import { Carousel } from '@/components/Carousel'
import { VideoStrip } from '@/components/VideoStrip'
import { Feed } from '@/components/Feed'
import { AgoraList, BlockTitle, DestaqueSide, MostRead, PautaCta, RegionBand, SectionBand, StatesGrid } from '@/components/Blocks'
import { AdBanner } from '@/components/Ads'
import { RadioWidget } from '@/components/Widgets'
import { PlacePicker } from '@/components/PlacePicker'
import { ErrorState, Loading } from '@/components/States'
import { useUi } from '@/stores/uiStore'
import type { Home } from '@/types'

/**
 * Capa: urgente → bloco de destaques (carrossel + manchetes com chamadas relacionadas, ou a
 * linha do tempo "Agora") → Sua quebrada → feed com "Veja mais" e blocos intercalados
 * (vídeos e editorias) → coluna lateral (mais lidas, rádio, trânsito, publicidade).
 * Tudo vem da API; blocos sem conteúdo não aparecem.
 */
export function HomePage() {
  const q = useQuery({ queryKey: ['home'], queryFn: () => api<{ data: Home }>('/news/home'), refetchInterval: 120_000 })
  const openMenu = useUi((s) => s.openMenu)
  const [shown, setShown] = useState(0)
  useEffect(() => { document.title = 'Política da Quebrada — da câmara da sua cidade ao Congresso' }, [])
  if (q.isLoading) return <Loading />
  if (q.error) return <ErrorState error={q.error} />
  const h = q.data!.data

  if (h.carousel.length === 0 && h.latest.length === 0) {
    return (
      <section className="rounded-2xl bg-mist p-10 text-center dark:bg-neutral-900">
        <h1 className="text-3xl font-extrabold">Em breve, as primeiras matérias de política.</h1>
        <p className="mt-2 text-neutral-500">A redação está preparando a cobertura: câmaras, prefeituras, estados e Congresso. Sabe de algo na sua cidade?</p>
        <Link to="/envie-sua-pauta" className="btn-primary mt-4">Envie sua pauta</Link>
        <div className="mx-auto mt-8 max-w-xl text-left"><p className="mb-2 text-sm font-bold">Já escolha seu estado e sua cidade:</p><PlacePicker /></div>
      </section>
    )
  }

  // Manchetes laterais: destaques que não abrem o carrossel; o carrossel não as repete.
  const lead = h.carousel[0]?.slug
  const side = h.featured.filter((a) => a.slug !== lead).slice(0, 2)
  const useSide = side.length === 2
  const sideSlugs = new Set(useSide ? side.map((a) => a.slug) : [])
  const slides = h.carousel.filter((a) => !sideSlugs.has(a.slug))
  const agora = h.latest.slice(0, 5)
  const top = [...slides, ...(useSide ? side : [])].map((a) => a.slug)
  const sections = h.sections
  const sectionAt = (i: number) => (i >= 8 && (i - 8) % 5 === 0 ? (i - 8) / 5 : null)
  // Editorias que o feed ainda não alcançou aparecem logo abaixo dele.
  const leftover = sections.filter((_, k) => 8 + k * 5 >= shown)
  // Blocos intercalados no feed: vídeos depois do 4º post, editorias a cada 5 posts depois disso.
  const inserts = (i: number) => {
    if (i === 3 && h.videos.length > 0) return <div className="py-6"><VideoStrip videos={h.videos} /></div>
    const k = sectionAt(i)
    if (k !== null && sections[k]) return <SectionBand category={sections[k].category} articles={sections[k].articles} />
    return null
  }

  return (
    <div className="space-y-8">
      {h.breaking.length > 0 && (
        <section aria-label="Urgente" className="overflow-hidden rounded-lg bg-alert text-white">
          {h.breaking.map((b) => (
            <Link key={b.slug} to={`/materia/${b.slug}`} className="flex items-center gap-3 border-b border-white/20 px-4 py-2.5 font-bold last:border-0 hover:underline">
              <span className="shrink-0 rounded-sm bg-white px-1.5 text-xs font-extrabold uppercase text-alert">Urgente</span> {b.title}
            </Link>
          ))}
        </section>
      )}

      <section aria-label="Destaques" className="grid gap-6 lg:grid-cols-3">
        <div className="lg:col-span-2"><Carousel slides={slides} /></div>
        {useSide ? <DestaqueSide items={side} /> : <AgoraList items={agora} />}
      </section>

      <RegionBand onPick={() => openMenu(true)} />

      <StatesGrid />

      <AdBanner />

      <div className="grid gap-10 lg:grid-cols-[1fr_320px]">
        <div className="min-w-0">
          <BlockTitle id="ultimas-h" title="Últimas notícias" to="/ultimas" more="Todas" />
          <Feed exclude={top} inserts={inserts} onCount={setShown} />
          {leftover.map((s) => <SectionBand key={s.category.slug} category={s.category} articles={s.articles} />)}
        </div>
        <aside className="space-y-8">
          {useSide && <AgoraList items={agora} />}
          <MostRead items={h.most_read} />
          <RadioWidget />
          <PautaCta />
        </aside>
      </div>
    </div>
  )
}

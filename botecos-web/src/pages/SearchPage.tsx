import { useEffect, useState } from 'react'
import { Link, useParams, useSearchParams } from 'react-router'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { LocateFixed, Map as MapIcon, Search, X } from 'lucide-react'
import { api, qs } from '@/services/api'
import { useNear } from '@/services/near'
import { usePageVisit } from '@/services/visit'
import type { Catalog, PlaceCard as P } from '@/services/types'
import { AreaFilter } from '@/components/Area'
import { PlaceGrid } from '@/components/PlaceCard'
import { AdBanner } from '@/components/Ads'
import { CategoryIcon, Empty, ErrorNote, Spinner } from '@/components/Ui'
import { useSeo } from '@/components/useSeo'

export const useCatalog = () => useQuery({ queryKey: ['catalog'], queryFn: () => api<{ data: Catalog }>('/botecos/catalogo', { auth: false }), staleTime: 10 * 60_000 }).data?.data

/** /estabelecimentos e /categoria/:slug: os filtros ficam no endereço, então a busca pode ser compartilhada. */
export function SearchPage() {
  const { slug } = useParams()
  const [params, setParams] = useSearchParams()
  const near = useNear()
  const cat = useCatalog()
  const [q, setQ] = useState(params.get('q') ?? '')
  useEffect(() => setQ(params.get('q') ?? ''), [params])
  const set = (v: Record<string, string | null>) => {
    const n = new URLSearchParams(params); n.delete('page')
    for (const [k, x] of Object.entries(v)) { if (x) n.set(k, x); else n.delete(k) }
    setParams(n, { replace: true })
  }
  useEffect(() => { if (near.me) set({ lat: String(near.me.lat), lng: String(near.me.lng) }) }, [near.me])   // eslint-disable-line react-hooks/exhaustive-deps
  const page = Number(params.get('page') ?? 1)
  const f = { ...Object.fromEntries(['q', 'city', 'neighborhood', 'delivery', 'open_now', 'contest', 'lat', 'lng'].map((k) => [k, params.get(k)])), category: slug ?? params.get('category'), page }
  const r = useQuery({ queryKey: ['places', f], queryFn: () => api<{ data: P[]; meta: { total: number; last: number } }>(`/botecos/estabelecimentos${qs(f)}`, { auth: false }), placeholderData: keepPreviousData })
  const category = cat?.categories.find((c) => c.slug === slug)
  const city = cat?.cities.find((c) => c.slug === params.get('city'))
  const place = [params.get('neighborhood'), city?.full_name].filter(Boolean).join(', ')
  const title = (category ? category.name : params.get('q') ? `Busca por ${params.get('q')}` : place ? 'Onde comer' : 'Onde comer na quebrada') + (place ? ` em ${place}` : '')
  usePageVisit({ page: 'busca' })
  useSeo({ title: `${title} | Botecos da Quebrada`, description: category ? `${category.name} da quebrada com cardápio, horário, mapa e WhatsApp.` : 'Bares, restaurantes, lanchonetes e espetinhos da quebrada com cardápio, horário, mapa e WhatsApp.', path: slug ? `/categoria/${slug}` : '/estabelecimentos' })
  const toggle = (k: string, label: string) => <button type="button" aria-pressed={!!params.get(k)} onClick={() => set({ [k]: params.get(k) ? null : '1' })} className={`chip ${params.get(k) ? 'chip-active' : ''}`}>{label}</button>
  const isNear = !!params.get('lat')
  const goPage = (n: number) => { const x = new URLSearchParams(params); x.set('page', String(n)); setParams(x); window.scrollTo(0, 0) }
  const keep = params.toString()
  return (
    <div className="wrap pb-4 pt-8">
      <h1 className="display text-4xl md:text-5xl">{title}</h1>
      <form role="search" onSubmit={(e) => { e.preventDefault(); set({ q: q.trim() || null }) }} className="mt-5 flex max-w-xl gap-2">
        <label className="field flex min-w-0 flex-1 items-center gap-2 py-1"><Search className="size-5 shrink-0 text-muted" aria-hidden /><input type="search" value={q} onChange={(e) => setQ(e.target.value)} maxLength={80} placeholder="Prato, lugar ou bairro" aria-label="Buscar prato, lugar ou bairro" className="min-w-0 flex-1 bg-transparent py-1 outline-none" /></label>
        <button className="btn-dark">Buscar</button>
      </form>
      <AreaFilter city={params.get('city') ?? ''} hood={params.get('neighborhood') ?? ''} onChange={(v) => set({ city: v.city || null, neighborhood: v.hood || null })} className="mt-2 max-w-xl" />
      <div className="no-bar -mx-4 mt-4 flex gap-2 overflow-x-auto px-4 pb-1">
        <button type="button" aria-pressed={isNear} disabled={near.busy} onClick={() => { if (isNear) { near.clear(); set({ lat: null, lng: null }) } else near.locate() }} className={`chip ${isNear ? 'chip-active' : ''}`}><LocateFixed className="size-4" aria-hidden />{near.busy ? 'Procurando…' : 'Perto de mim'}</button>
        {toggle('open_now', 'Aberto agora')}{toggle('delivery', 'Faz entrega')}{toggle('contest', 'No concurso')}
        <Link to={`/mapa${qs({ city: params.get('city'), neighborhood: params.get('neighborhood') })}`} className="chip"><MapIcon className="size-4" aria-hidden />Ver no mapa</Link>
      </div>
      <nav aria-label="Categorias" className="no-bar -mx-4 mt-2 flex gap-2 overflow-x-auto px-4 pb-1">
        {slug && <Link to={`/estabelecimentos${keep ? `?${keep}` : ''}`} className="chip"><X className="size-4" aria-hidden />Todas</Link>}
        {cat?.categories.map((c) => <Link key={c.slug} to={`/categoria/${c.slug}${keep ? `?${keep}` : ''}`} aria-current={c.slug === slug ? 'page' : undefined} className={`chip ${c.slug === slug ? 'chip-active' : ''}`}><CategoryIcon icon={c.icon} className="size-4" />{c.name}</Link>)}
      </nav>
      {near.error && <p role="alert" className="mt-3 text-sm font-medium text-alert">{near.error}</p>}
      <div className="mt-6" aria-live="polite">
        {r.isLoading ? <Spinner /> : r.error ? <ErrorNote error={r.error} /> : r.data!.data.length === 0
          ? <Empty title="Nada por aqui com esses filtros">{isNear ? 'Não há estabelecimento cadastrado perto de você ainda.' : 'Tente outro nome, outro prato ou tire um filtro.'} Conhece um lugar bom? <Link to="/cadastrar" className="font-bold underline">Chame o dono para se cadastrar</Link>.</Empty>
          : <><p className="mb-3 text-sm text-muted">{r.data!.meta.total} {r.data!.meta.total === 1 ? 'lugar' : 'lugares'}{isNear && ', do mais perto para o mais longe'}</p><PlaceGrid places={r.data!.data} /></>}
        {r.data && r.data.meta.last > 1 && <nav aria-label="Páginas" className="mt-8 flex items-center justify-center gap-3"><button type="button" disabled={page <= 1} onClick={() => goPage(page - 1)} className="btn-line btn-sm">Anterior</button><span className="text-sm">{page} de {r.data.meta.last}</span><button type="button" disabled={page >= r.data.meta.last} onClick={() => goPage(page + 1)} className="btn-line btn-sm">Próxima</button></nav>}
      </div>
      <div className="-mx-4 mt-6"><AdBanner /></div>
    </div>
  )
}

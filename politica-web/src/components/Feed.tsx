import { Fragment, useEffect, type ReactNode } from 'react'
import { Link } from 'react-router'
import { useInfiniteQuery } from '@tanstack/react-query'
import { Loader2, Play } from 'lucide-react'
import { api } from '@/services/api'
import { timeAgo } from './States'
import { FeedAd, useFeedAds } from './Ads'
import type { Card, Paged, Related } from '@/types'

/** Cor do chapéu: a cor da editoria, exceto o amarelo da marca (pouco contraste no fundo branco). */
export const kickerColor = (c?: string | null) => (!c || c.toUpperCase() === '#FFD500' ? undefined : c)

/** Chapéu: Urgente / Patrocinado / editoria · cidade. */
export function Chapeu({ a, light = false }: { a: Card; light?: boolean }) {
  return (
    <span className="flex flex-wrap items-center gap-x-2 gap-y-1 text-[13px] font-bold">
      {a.is_breaking && <span className="rounded-sm bg-alert px-1.5 text-[11px] uppercase text-white">Urgente</span>}
      {a.is_sponsored && <span className="rounded-sm bg-neutral-200 px-1.5 text-[11px] uppercase text-neutral-700">Patrocinado</span>}
      {a.format === 'video' && <span className="flex items-center gap-1 rounded-sm bg-ink px-1.5 text-[11px] uppercase text-brand dark:bg-brand dark:text-ink"><Play size={10} /> {a.video?.is_live ? 'Ao vivo' : 'Vídeo'}</span>}
      {a.category && <span className={light ? 'text-brand' : ''} style={light ? undefined : { color: kickerColor(a.category.color) }}>{a.category.name}</span>}
    </span>
  )
}

export function Meta({ a }: { a: Card }) {
  return (
    <span className="block text-[13px] text-neutral-500">
      {timeAgo(a.published_at).replace(/^há/, 'Há')}{a.municipality && <> — Em {a.municipality}</>}
    </span>
  )
}

/** Chamadas relacionadas (lista com marcador, como nos blocos de destaque dos grandes portais). */
export function Chamadas({ items, light = false }: { items?: Related[]; light?: boolean }) {
  if (!items?.length) return null
  return (
    <ul className="mt-2 space-y-1.5">
      {items.map((r) => (
        <li key={r.slug} className="flex gap-2 text-[15px] leading-snug">
          <span className={`mt-2 size-1.5 shrink-0 rounded-full ${light ? 'bg-brand' : 'bg-ink dark:bg-paper'}`} aria-hidden="true" />
          <Link to={`/materia/${r.slug}`} className="font-semibold hover:underline">{r.title}</Link>
        </li>
      ))}
    </ul>
  )
}

/** Post do feed: chapéu, título forte, resumo e foto à direita no desktop (em cima no celular). */
export function FeedPost({ a, related }: { a: Card; related?: Related[] }) {
  const to = `/materia/${a.slug}`
  return (
    <article className="grid gap-3 py-6 sm:grid-cols-[1fr_minmax(0,40%)] sm:gap-6">
      <div className="order-2 min-w-0 sm:order-1">
        <Chapeu a={a} />
        <h3 className="mt-1 text-xl font-extrabold leading-tight tracking-tight sm:text-[26px]">
          <Link to={to} className="hover:underline">{a.title}</Link>
        </h3>
        {a.subtitle && <p className="mt-2 text-[15px] leading-relaxed text-neutral-600 dark:text-neutral-300">{a.subtitle}</p>}
        <Chamadas items={related} />
        <p className="mt-3"><Meta a={a} /></p>
      </div>
      {a.cover_url && (
        <Link to={to} tabIndex={-1} aria-hidden="true" className="relative order-1 block overflow-hidden rounded-lg sm:order-2">
          <img src={a.cover_url} alt="" loading="lazy" className="aspect-[16/10] w-full object-cover transition-transform duration-500 hover:scale-[1.03]" />
          {a.format === 'video' && <span className="absolute inset-0 m-auto grid size-14 place-items-center rounded-full bg-black/60 text-white"><Play size={26} /></span>}
        </Link>
      )}
    </article>
  )
}

export type FeedFilter = { category?: string; municipality_id?: number; uf?: string; scope?: 'municipal' | 'estadual' | 'nacional'; format?: 'video' | 'article'; q?: string; tag?: string }

/**
 * Feed infinito com botão "Veja mais" (sem rolagem infinita automática, para o rodapé continuar
 * alcançável). `exclude` evita repetir o que já está nos blocos acima; `inserts` permite
 * intercalar blocos (vídeos, editorias) depois de certas posições; anúncios do espaço news_feed
 * entram a cada 6 posts, sempre marcados como patrocinados.
 */
export function Feed({ filter = {}, exclude = [], inserts, emptyText = 'Nenhuma matéria encontrada.', onTotal, onCount }: {
  filter?: FeedFilter; exclude?: string[]; inserts?: (index: number) => ReactNode; emptyText?: string; onTotal?: (n: number) => void; onCount?: (n: number) => void
}) {
  const params = Object.fromEntries(Object.entries(filter).filter(([, v]) => v !== undefined && v !== '').map(([k, v]) => [k, String(v)]))
  const ads = useFeedAds()
  const q = useInfiniteQuery({
    queryKey: ['feed', params],
    initialPageParam: 1,
    queryFn: async ({ pageParam }) => {
      const r = await api<Paged<Card>>(`/news/articles?${new URLSearchParams({ ...params, page: String(pageParam) })}`)
      if (pageParam === 1) onTotal?.(r.meta.total)
      return r
    },
    getNextPageParam: (last) => (last.meta.page < last.meta.last_page ? last.meta.page + 1 : undefined),
  })

  const skip = new Set(exclude)
  const seen = new Set<string>()
  const items = (q.data?.pages ?? []).flatMap((p) => p.data).filter((a) => !skip.has(a.slug) && !seen.has(a.slug) && seen.add(a.slug))
  useEffect(() => { if (!q.isLoading) onCount?.(items.length) }, [items.length, q.isLoading, onCount])

  if (q.isLoading) return <div role="status" className="flex justify-center py-10 text-neutral-500"><Loader2 className="animate-spin" /></div>
  if (items.length === 0) return <p className="py-10 text-center text-neutral-500">{emptyText}</p>

  return (
    <div>
      <div className="divide-y divide-black/10 dark:divide-white/10">
        {items.map((a, i) => (
          <Fragment key={a.slug}>
            <FeedPost a={a} />
            {inserts?.(i)}
            {ads.length > 0 && (i + 1) % 6 === 0 && <FeedAd ad={ads[((i + 1) / 6 - 1) % ads.length]} />}
          </Fragment>
        ))}
      </div>
      {q.hasNextPage && (
        <button onClick={() => void q.fetchNextPage()} disabled={q.isFetchingNextPage}
          className="mt-4 flex min-h-12 w-full items-center justify-center gap-2 rounded-lg bg-ink font-extrabold uppercase tracking-wide text-paper hover:bg-neutral-800 disabled:opacity-60 dark:bg-paper dark:text-ink">
          {q.isFetchingNextPage ? <Loader2 className="animate-spin" size={18} /> : 'Veja mais'}
        </button>
      )}
    </div>
  )
}

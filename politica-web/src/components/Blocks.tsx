import { Link } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { ChevronRight, MapPin, Play, Send } from 'lucide-react'
import { api } from '@/services/api'
import { Chamadas, Chapeu, Meta, kickerColor } from './Feed'
import { timeAgo } from './States'
import { placeLabel, placePath, usePlace } from '@/stores/regionStore'
import { usePlaces, useStates } from '@/hooks/useMunicipalities'
import type { Card, Category, Featured, Paged } from '@/types'

/** Título de bloco: barra na cor da editoria (ou amarelo da marca) e link "ver mais". */
export function BlockTitle({ id, title, color, to, more = 'Ver mais' }: { id: string; title: string; color?: string; to?: string; more?: string }) {
  return (
    <div className="mb-2 flex items-center justify-between gap-3">
      <h2 id={id} className="flex items-center gap-2 text-[22px] font-extrabold tracking-tight">
        <span className="h-6 w-1.5 rounded-full" style={{ background: color ?? '#FFD500' }} aria-hidden="true" />{title}
      </h2>
      {to && <Link to={to} className="flex items-center text-sm font-bold hover:underline">{more} <ChevronRight size={16} /></Link>}
    </div>
  )
}

/** Manchetes secundárias ao lado do carrossel, com chamadas relacionadas. */
export function DestaqueSide({ items }: { items: Featured[] }) {
  return (
    <div className="flex flex-col divide-y divide-black/10 dark:divide-white/10">
      {items.map((a) => (
        <article key={a.slug} className="py-4 first:pt-0">
          {a.cover_url && (
            <Link to={`/materia/${a.slug}`} tabIndex={-1} aria-hidden="true" className="relative mb-3 block overflow-hidden rounded-lg">
              <img src={a.cover_url} alt="" loading="lazy" className="aspect-[16/9] w-full object-cover transition-transform duration-500 hover:scale-[1.03]" />
              {a.format === 'video' && <Play size={30} className="absolute inset-0 m-auto text-white drop-shadow-lg" />}
            </Link>
          )}
          <Chapeu a={a} />
          <h2 className="mt-1 text-xl font-extrabold leading-tight tracking-tight"><Link to={`/materia/${a.slug}`} className="hover:underline">{a.title}</Link></h2>
          <Chamadas items={a.related} />
        </article>
      ))}
    </div>
  )
}

/** "Agora": linha do tempo das mais recentes. */
export function AgoraList({ items }: { items: Card[] }) {
  if (items.length === 0) return null
  return (
    <section aria-labelledby="agora-h" className="rounded-xl bg-mist p-4 dark:bg-neutral-900">
      <h2 id="agora-h" className="flex items-center gap-2 text-sm font-extrabold uppercase tracking-widest">
        <span className="relative flex size-2.5"><span className="absolute inline-flex size-full animate-ping rounded-full bg-alert opacity-60 motion-reduce:animate-none" /><span className="relative inline-flex size-2.5 rounded-full bg-alert" /></span> Agora
      </h2>
      <ol className="mt-3 space-y-0 border-l-2 border-brand">
        {items.map((a) => (
          <li key={a.slug} className="relative pb-3 pl-4 last:pb-0">
            <span className="absolute -left-[5px] top-1.5 size-2 rounded-full bg-ink dark:bg-paper" aria-hidden="true" />
            <span className="text-xs font-bold text-neutral-500">{timeAgo(a.published_at)}</span>
            <Link to={`/materia/${a.slug}`} className="block font-bold leading-snug hover:underline">{a.title}</Link>
          </li>
        ))}
      </ol>
      <Link to="/ultimas" className="mt-3 flex items-center text-sm font-bold hover:underline">Todas as últimas <ChevronRight size={16} /></Link>
    </section>
  )
}

/** Bloco de editoria: 1 destaque com foto + lista ao lado, com a cor da editoria. */
export function SectionBand({ category, articles }: { category: Pick<Category, 'slug' | 'name' | 'color'>; articles: Card[] }) {
  if (articles.length === 0) return null
  const [lead, ...rest] = articles
  return (
    <section aria-labelledby={`sec-${category.slug}`} className="py-6">
      <BlockTitle id={`sec-${category.slug}`} title={category.name} color={category.color} to={`/editoria/${category.slug}`} more={`Mais de ${category.name}`} />
      <div className="mt-3 grid gap-5 md:grid-cols-2">
        <Link to={`/materia/${lead.slug}`} className="group block">
          <span className="relative block overflow-hidden rounded-lg">
            {lead.cover_url
              ? <img src={lead.cover_url} alt="" loading="lazy" className="aspect-[16/10] w-full object-cover transition-transform duration-500 group-hover:scale-[1.03]" />
              : <span className="block aspect-[16/10] w-full" style={{ background: category.color, opacity: 0.2 }} />}
            {lead.format === 'video' && <Play size={34} className="absolute inset-0 m-auto text-white drop-shadow-lg" />}
          </span>
          <span className="mt-2 block text-xl font-extrabold leading-tight tracking-tight group-hover:underline">{lead.title}</span>
          {lead.subtitle && <span className="mt-1 block text-[15px] text-neutral-600 dark:text-neutral-300">{lead.subtitle}</span>}
        </Link>
        <ul className="divide-y divide-black/10 dark:divide-white/10">
          {rest.map((a) => (
            <li key={a.slug} className="py-3 first:pt-0">
              <Link to={`/materia/${a.slug}`} className="group flex gap-3">
                <span className="min-w-0 flex-1">
                  <span className="block text-[17px] font-bold leading-snug group-hover:underline">{a.title}</span>
                  <span className="mt-1 block"><Meta a={a} /></span>
                </span>
                {a.cover_url && <img src={a.cover_url} alt="" loading="lazy" className="size-20 shrink-0 rounded-lg object-cover sm:w-28" />}
              </Link>
            </li>
          ))}
        </ul>
      </div>
    </section>
  )
}

/** Mais lidas: ranking numerado. */
export function MostRead({ items }: { items: Card[] }) {
  if (items.length === 0) return null
  return (
    <section aria-labelledby="mais-lidas-h">
      <BlockTitle id="mais-lidas-h" title="Mais lidas" />
      <ol className="divide-y divide-black/10 dark:divide-white/10">
        {items.map((a, i) => (
          <li key={a.slug} className="flex gap-3 py-3">
            <span className="w-8 shrink-0 text-4xl font-black leading-none text-brand [-webkit-text-stroke:1px_#171717] dark:[-webkit-text-stroke:0]">{i + 1}</span>
            <span className="min-w-0">
              <span className="text-xs font-bold" style={{ color: kickerColor(a.category?.color) }}>{a.category?.name}</span>
              <Link to={`/materia/${a.slug}`} className="block font-bold leading-snug hover:underline">{a.title}</Link>
            </span>
          </li>
        ))}
      </ol>
    </section>
  )
}

/** "Sua região": política do estado/cidade escolhidos pelo leitor (ou convite para escolher pelo IBGE). */
export function RegionBand({ onPick }: { onPick?: () => void }) {
  const place = usePlace((s) => s.place)
  const q = useQuery({
    queryKey: ['region-band', place?.uf, place?.id],
    queryFn: () => api<Paged<Card>>(`/news/articles?${place!.id ? `municipality_id=${place!.id}` : `uf=${place!.uf}`}`),
    enabled: !!place,
    staleTime: 2 * 60_000,
  })
  if (!place) {
    return (
      <button onClick={onPick} className="flex w-full items-center gap-3 rounded-xl border-2 border-dashed border-black/15 p-4 text-left hover:border-brand dark:border-white/15">
        <MapPin className="shrink-0 text-alert" />
        <span><b className="block">Escolha seu estado e sua cidade</b><span className="text-sm text-neutral-500">Veja primeiro a política de onde você mora: câmara, prefeitura e governo do estado.</span></span>
      </button>
    )
  }
  const items = (q.data?.data ?? []).slice(0, 4)
  return (
    <section aria-labelledby="regiao-h" className="rounded-xl bg-ink p-4 text-paper sm:p-6">
      <div className="mb-3 flex items-center justify-between gap-3">
        <h2 id="regiao-h" className="flex items-center gap-2 text-xl font-extrabold"><MapPin className="text-brand" /> Política em {placeLabel(place)}</h2>
        <Link to={placePath(place)} className="flex items-center text-sm font-bold text-brand hover:underline">Ver tudo <ChevronRight size={16} /></Link>
      </div>
      {items.length === 0 ? <p className="text-sm text-neutral-400">Ainda não há matérias recentes de {placeLabel(place)}. <Link to="/envie-sua-pauta" className="text-brand underline">Mande uma pauta</Link> ou <button onClick={onPick} className="text-brand underline">escolha outro lugar</button>.</p> : (
        <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
          {items.map((a) => (
            <li key={a.slug}>
              <Link to={`/materia/${a.slug}`} className="group block">
                {a.cover_url && <img src={a.cover_url} alt="" loading="lazy" className="aspect-[16/10] w-full rounded-lg object-cover" />}
                <span className="mt-2 block font-bold leading-snug group-hover:underline">{a.title}</span>
                <span className="text-xs text-neutral-400">{[a.municipality, timeAgo(a.published_at)].filter(Boolean).join(' · ')}</span>
              </Link>
            </li>
          ))}
        </ul>
      )}
    </section>
  )
}

/** Política por estado: as 27 UFs do IBGE, com quantas matérias cada uma tem (últimos 12 meses). */
export function StatesGrid() {
  const states = useStates().data?.data ?? []
  const counts = new Map<string, number>((usePlaces().data?.data.states ?? []).map((s) => [s.uf, Number(s.total)]))
  const national = usePlaces().data?.data.national ?? 0
  if (!states.length) return null
  return (
    <section aria-labelledby="estados-h">
      <BlockTitle id="estados-h" title="Política por estado" to="/nacional" more={`Nacional${national ? ` (${national})` : ''}`} />
      <ul className="grid grid-cols-3 gap-2 sm:grid-cols-5 lg:grid-cols-9">
        {states.map((s) => {
          const n: number = counts.get(s.uf) ?? 0
          return (
            <li key={s.uf}>
              <Link to={`/estado/${s.uf.toLowerCase()}`} title={s.name} className={`flex h-full flex-col rounded-lg border p-2 transition hover:border-brand hover:bg-brand/10 ${n ? 'border-black/15 dark:border-white/20' : 'border-black/5 text-neutral-400 dark:border-white/5'}`}>
                <span className="text-xl font-black leading-none">{s.uf}</span>
                <span className="mt-1 truncate text-[11px]">{s.name}</span>
                <span className="mt-auto pt-1 text-[11px] font-bold">{n ? `${n} matéria${n > 1 ? 's' : ''}` : '—'}</span>
              </Link>
            </li>
          )
        })}
      </ul>
    </section>
  )
}

export function PautaCta() {
  return (
    <Link to="/envie-sua-pauta" className="flex items-center gap-3 rounded-xl bg-brand p-4 text-ink hover:bg-brand-strong">
      <Send className="shrink-0" />
      <span><b className="block text-lg leading-tight">Viu algo na política da sua cidade?</b><span className="text-sm">Mande sua pauta: a redação apura antes de publicar.</span></span>
    </Link>
  )
}

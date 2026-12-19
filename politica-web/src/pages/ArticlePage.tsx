import { useEffect, useState } from 'react'
import { Link, useParams } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { api, ApiError } from '@/services/api'
import { Markdown } from '@/components/Markdown'
import { VideoPlayer } from '@/components/VideoPlayer'
import { Feed, FeedPost, kickerColor } from '@/components/Feed'
import { BlockTitle, PautaCta } from '@/components/Blocks'
import { AdBanner } from '@/components/Ads'
import { ShareButtons } from '@/components/Share'
import { RadioWidget, TrafficWidget } from '@/components/Widgets'
import { Loading, timeAgo } from '@/components/States'
import type { Article } from '@/types'

const dt = (iso: string) => new Date(iso).toLocaleString('pt-BR', { day: '2-digit', month: 'long', year: 'numeric', hour: '2-digit', minute: '2-digit' })

export function ArticlePage() {
  const { slug = '' } = useParams()
  const q = useQuery({ queryKey: ['article', slug], queryFn: () => api<{ data: Article }>(`/news/articles/${slug}`) })
  const a = q.data?.data

  useEffect(() => {
    if (!a) return
    document.title = `${a.title} | Política da Quebrada`
    void api(`/news/articles/${slug}/view`, { method: 'POST' }).catch(() => {})
    return () => { document.title = 'Política da Quebrada — da câmara da sua cidade ao Congresso' }
  }, [a, slug])

  if (q.isLoading) return <Loading />
  if (q.error) return (
    <div className="py-16 text-center">
      <p className="text-xl font-bold">{(q.error as ApiError).status === 404 ? 'Matéria não encontrada.' : (q.error as Error).message}</p>
      <Link to="/" className="btn-primary mt-4">Voltar para a capa</Link>
    </div>
  )
  if (!a) return null
  const url = `${window.location.origin}/materia/${a.slug}`
  const updated = new Date(a.updated_at).getTime() - new Date(a.published_at).getTime() > 10 * 60_000

  return (
    <div>
      <ReadingProgress />
      <article className="mx-auto max-w-4xl">
        <header className="space-y-4 border-b border-black/10 pb-5 dark:border-white/10">
          <p className="flex flex-wrap items-center gap-2 text-sm font-extrabold">
            {a.is_breaking && <span className="rounded-sm bg-alert px-1.5 text-xs uppercase text-white">Urgente</span>}
            {a.category && <Link to={`/editoria/${a.category.slug}`} className="hover:underline" style={{ color: kickerColor(a.category.color) }}>{a.category.name}</Link>}
            {a.municipality && a.uf && a.municipality_id ? <Link to={`/estado/${a.uf.toLowerCase()}/${a.municipality_id}`} className="font-semibold text-neutral-500 hover:underline">· {a.municipality} - {a.uf}</Link>
              : a.uf ? <Link to={`/estado/${a.uf.toLowerCase()}`} className="font-semibold text-neutral-500 hover:underline">· {a.uf}</Link>
              : a.geo_scope === 'nacional' && <Link to="/nacional" className="font-semibold text-neutral-500 hover:underline">· Nacional</Link>}
          </p>
          {a.is_sponsored && <p className="rounded-lg bg-neutral-100 p-2 text-sm text-neutral-700 dark:bg-neutral-800 dark:text-neutral-300">Conteúdo patrocinado: produzido em parceria comercial e identificado como tal.</p>}
          <h1 className="text-[32px] font-black leading-[1.08] tracking-tight sm:text-5xl lg:text-[56px]">{a.title}</h1>
          {a.subtitle && <p className="text-xl leading-snug text-neutral-600 sm:text-2xl dark:text-neutral-300">{a.subtitle}</p>}
          <div className="flex flex-wrap items-end justify-between gap-4 pt-1">
            <p className="text-sm leading-relaxed text-neutral-500">
              Por <b className="text-ink dark:text-paper">{a.byline}</b>, Política da Quebrada<br />
              <time dateTime={a.published_at}>{dt(a.published_at)}</time>{updated && <> · Atualizado {timeAgo(a.updated_at)}</>}{a.format !== 'video' && ` · ${a.reading_minutes} min de leitura`}
            </p>
            <ShareButtons title={a.title} url={url} />
          </div>
        </header>

        {a.video ? (
          <figure className="my-6">
            <VideoPlayer video={a.video} poster={a.cover_url} title={a.title} />
            {(a.cover_caption || a.cover_credit) && <figcaption className="mt-1 text-sm text-neutral-500">{a.cover_caption}{a.cover_credit && <span className="ml-1 italic">— {a.cover_credit}</span>}</figcaption>}
            <a href={a.video.watch_url} target="_blank" rel="noopener noreferrer" className="mt-1 inline-block text-xs underline">Abrir no {a.video.provider === 'youtube' ? 'YouTube' : 'Facebook'}</a>
          </figure>
        ) : a.cover_url && (
          <figure className="my-6">
            <img src={a.cover_url} alt={a.cover_caption ?? ''} className="w-full rounded-lg" />
            {(a.cover_caption || a.cover_credit) && <figcaption className="mt-1 text-sm text-neutral-500">{a.cover_caption}{a.cover_credit && <span className="ml-1 italic">— {a.cover_credit}</span>}</figcaption>}
          </figure>
        )}

        <div className="mx-auto max-w-[680px]">
          {a.body && <Markdown source={a.body} className="mt-6 text-[19px] leading-[1.7]" />}

          {a.source && (
            <p className="mt-6 text-sm text-neutral-500">Fonte: {a.source.url ? <a href={a.source.url} target="_blank" rel="noopener noreferrer nofollow" className="underline">{a.source.name}</a> : a.source.name}</p>
          )}
          {a.correction && (
            <aside className="mt-6 rounded-xl border-l-4 border-delayed bg-amber-50 p-4 text-sm text-amber-900">
              <b>Errata{a.correction.at && ` (${dt(a.correction.at)})`}:</b> {a.correction.note}
            </aside>
          )}
          {a.ai_assisted && (
            <p className="mt-6 text-xs text-neutral-500">Esta matéria foi produzida com auxílio de inteligência artificial na pesquisa ou na redação e revisada por jornalistas do Política da Quebrada.</p>
          )}
          {a.tags.length > 0 && (
            <ul className="mt-6 flex flex-wrap gap-2" aria-label="Tags">
              {a.tags.map((t) => <li key={t}><Link to={`/busca?tag=${encodeURIComponent(t)}`} className="chip">#{t}</Link></li>)}
            </ul>
          )}
          <div className="mt-8 flex flex-wrap items-center justify-between gap-3 border-y border-black/10 py-4 dark:border-white/10">
            <span className="text-sm font-bold">Compartilhe esta notícia</span>
            <ShareButtons title={a.title} url={url} />
          </div>
          <div className="mt-6 rounded-xl bg-mist p-4 text-sm dark:bg-neutral-900">
            Viu um erro ou tem mais informações sobre o assunto? <Link to="/envie-sua-pauta" className="font-semibold underline">Fale com a redação</Link>.
          </div>
        </div>
      </article>

      <div className="mx-auto mt-10 grid max-w-6xl gap-10 lg:grid-cols-[1fr_320px]">
        <div className="min-w-0">
          {a.related.length > 0 && (
            <section aria-labelledby="rel-h">
              <BlockTitle id="rel-h" title="Veja também" color={a.category?.color} to={a.category ? `/editoria/${a.category.slug}` : undefined} more={a.category ? `Mais de ${a.category.name}` : undefined} />
              <div className="divide-y divide-black/10 dark:divide-white/10">{a.related.map((r) => <FeedPost key={r.slug} a={r} />)}</div>
            </section>
          )}
          <section aria-labelledby="ult-h" className="mt-8">
            <BlockTitle id="ult-h" title="Últimas notícias" to="/ultimas" more="Todas" />
            <Feed exclude={[a.slug, ...a.related.map((r) => r.slug)]} />
          </section>
        </div>
        <aside className="space-y-8"><AdBanner /><RadioWidget /><TrafficWidget /><PautaCta /></aside>
      </div>
    </div>
  )
}

/** Barra amarela de progresso de leitura no topo da página. */
function ReadingProgress() {
  const [p, setP] = useState(0)
  useEffect(() => {
    const on = () => {
      const h = document.documentElement
      const max = h.scrollHeight - h.clientHeight
      setP(max > 0 ? Math.min(1, h.scrollTop / max) : 0)
    }
    on()
    window.addEventListener('scroll', on, { passive: true })
    return () => window.removeEventListener('scroll', on)
  }, [])
  return <div className="fixed inset-x-0 top-0 z-50 h-1 origin-left bg-ink dark:bg-brand" style={{ transform: `scaleX(${p})` }} aria-hidden="true" />
}

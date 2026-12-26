import { useParams, useSearchParams } from 'react-router'
import { AdBanner } from '@/components/Ads'
import { NotFound } from '@/components/NotFound'
import { ProgramCard, useChannelColor } from '@/components/Row'
import { ChannelIcon, Empty, ErrorNote, Spinner } from '@/components/Ui'
import { useSeo } from '@/components/useSeo'
import { ApiError } from '@/services/api'
import { plural } from '@/services/format'
import { useChannel, useVisit } from '@/services/queries'

export const GRID = 'grid grid-cols-2 gap-x-3 gap-y-7 sm:gap-x-4 md:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-5'

export function ChannelPage() {
  const { channel = '' } = useParams()
  const [params, setParams] = useSearchParams()
  const sub = params.get('categoria') ?? ''
  const q = useChannel(channel, sub)
  const c = q.data?.pages[0]?.data
  const color = useChannelColor(channel)
  useSeo({ title: c ? `${c.name}: programas e vídeos | TV da Quebrada` : 'TV da Quebrada', description: c?.description ?? undefined, path: `/${channel}`, image: c?.image })
  if (q.error instanceof ApiError && q.error.status === 404) return <NotFound title="Este canal não está no ar" />
  if (q.isLoading) return <Spinner />
  if (!c) return <ErrorNote error={q.error} retry={() => void q.refetch()} />
  const list = q.data!.pages.flatMap((p) => p.data.programs)
  const total = q.data!.pages[0]!.meta.total
  const pick = (slug: string) => setParams(slug ? { categoria: slug } : {}, { replace: true, preventScrollReset: true })
  return (
    <>
      <Visit slug={channel} />
      <header className="relative isolate overflow-hidden">
        {c.image && <><img src={c.image} alt="" className="absolute inset-0 -z-20 size-full object-cover" /><div className="absolute inset-0 -z-10 bg-linear-to-r from-night via-night/75 to-night/20" /></>}
        <div className={`wrap ${c.image ? 'py-16 md:py-28' : 'pb-4 pt-10'}`}>
          <div className="flex items-center gap-4"><span aria-hidden className="grid size-14 shrink-0 place-items-center rounded-lg text-ink" style={{ background: color }}><ChannelIcon icon={c.icon} className="size-8" /></span><h1 className="display text-4xl sm:text-5xl">{c.name}</h1></div>
          {c.description && <p className="mt-4 max-w-2xl text-lg text-white/85">{c.description}</p>}
        </div>
      </header>
      <div className="wrap py-6">
        {c.categories.length > 0 && <div data-row role="group" aria-label="Categorias" className="no-bar relative -mx-1 mb-6 flex gap-2 overflow-x-auto p-1">{[{ slug: '', name: 'Tudo' }, ...c.categories].map((x) => <button key={x.slug} type="button" aria-pressed={sub === x.slug} onClick={() => pick(x.slug)} className={`chip ${sub === x.slug ? 'chip-active' : ''}`}>{x.name}</button>)}</div>}
        {list.length ? <><p className="mb-4 text-sm text-muted">{plural(total, 'programa', 'programas')}</p><ul className={GRID}>{list.map((p, i) => <ProgramCard key={p.id} p={p} spot="canal" grid eager={i < 4} />)}</ul></>
          : <Empty title={sub ? 'Nada nesta categoria por enquanto' : 'Este canal ainda não tem programas'}><p>Assim que a equipe publicar, eles aparecem aqui.</p></Empty>}
        {q.hasNextPage && <div className="mt-8 text-center"><button type="button" onClick={() => void q.fetchNextPage()} disabled={q.isFetchingNextPage} className="btn-soft">{q.isFetchingNextPage ? 'Carregando…' : 'Mostrar mais'}</button></div>}
      </div>
      <AdBanner />
    </>
  )
}
function Visit({ slug }: { slug: string }) { useVisit(slug); return null }

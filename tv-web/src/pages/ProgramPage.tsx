import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import { Link, useNavigate, useParams, useSearchParams } from 'react-router'
import { useQueryClient } from '@tanstack/react-query'
import { CalendarClock, Play, RotateCcw } from 'lucide-react'
import { ReportButton, SaveButton, ShareButton } from '@/components/Actions'
import { AdBanner } from '@/components/Ads'
import { NotFound } from '@/components/NotFound'
import { Art, ProgramCard, Row } from '@/components/Row'
import { ErrorNote, Rating, Spinner } from '@/components/Ui'
import { useSeo } from '@/components/useSeo'
import { Player } from '@/player/Player'
import { ApiError } from '@/services/api'
import { clock, date, length, plural, when } from '@/services/format'
import { resumeAt, useMyTv } from '@/services/myTv'
import { useCatalog, useProgram, useTz } from '@/services/queries'
import type { Episode, Person, Program } from '@/services/types'

export function ProgramPage() {
  const { slug = '' } = useParams()
  const q = useProgram(slug)
  if (q.error instanceof ApiError && q.error.status === 404) return <NotFound title="Este programa não está no ar">Ele pode ter sido retirado ou o endereço mudou.</NotFound>
  if (q.isLoading) return <Spinner />
  if (!q.data) return <ErrorNote error={q.error} retry={() => void q.refetch()} />
  return <View key={slug} p={q.data} />
}

function View({ p }: { p: Program }) {
  const { episode } = useParams()
  const [params, setParams] = useSearchParams()
  const navigate = useNavigate()
  const qc = useQueryClient()
  const tz = useTz()
  const ratings = useCatalog()?.ratings
  const my = useMyTv()
  const series = p.kind === 'series'
  const slot = Number(params.get('no-ar')) || undefined
  // Série sem episódio no endereço: o último que a pessoa estava vendo, ou o primeiro
  const seen = my.history.find((h) => p.list.some((x) => x.id === h.id))
  const e = (episode ? p.list.find((x) => x.slug === episode) : p.list.find((x) => x.id === seen?.id)) ?? p.list[0]!
  const lost = !!episode && !p.list.some((x) => x.slug === episode)
  const at = resumeAt(my.history.find((h) => h.id === e.id))
  const [play, setPlay] = useState<{ id: number; start: number; slot?: number } | null>(null)
  const [adult, setAdult] = useState(false)
  const top = useRef<HTMLDivElement>(null)
  const i = p.list.findIndex((x) => x.id === e.id)
  const next = series ? p.list[i + 1] : undefined
  const path = `/programa/${p.slug}${series && episode ? `/${e.slug}` : ''}`

  const start = useCallback((from: number, withSlot = false) => {
    if (p.rating === '18' && !adult) { setAdult(true); return }
    setPlay({ id: e.id, start: from, slot: withSlot ? slot : undefined })
  }, [p.rating, adult, e.id, slot])
  const to = useCallback((x: Episode) => { setPlay({ id: x.id, start: 0 }); void navigate(`/programa/${p.slug}/${x.slug}`, { replace: true, preventScrollReset: true }) }, [navigate, p.slug])
  const onNext = useMemo(() => (next ? () => to(next) : undefined), [next, to])

  // Veio do botão "Assistir" de outra tela: já começa. O pedido sai do endereço para não recomeçar ao voltar
  const asked = params.get('assistir')
  useEffect(() => { if (asked && !my.loading) { start(at); setParams({}, { replace: true, preventScrollReset: true }) } }, [asked, my.loading])   // eslint-disable-line react-hooks/exhaustive-deps
  useEffect(() => { if (play && play.id !== e.id) setPlay(null) }, [e.id])   // eslint-disable-line react-hooks/exhaustive-deps
  useEffect(() => { if (!play) return; top.current?.scrollIntoView({ block: 'nearest' }); top.current?.querySelector<HTMLElement>('[data-play]')?.focus({ preventScroll: true }) }, [play])
  // Ao sair do player, a Minha TV já mostra o ponto novo
  useEffect(() => () => { void qc.invalidateQueries({ queryKey: ['my-tv'] }) }, [play, qc])

  const image = e.cover ?? p.cover
  useSeo({
    title: `${series && episode ? `${e.title} · ` : ''}${p.title} | TV da Quebrada`, description: ((series && episode && e.description) || p.description || p.subtitle || '').replace(/\s+/g, ' ').slice(0, 200), path, image,
    jsonLd: { '@context': 'https://schema.org', '@type': 'VideoObject', name: e.title, description: e.description || p.description, thumbnailUrl: image, uploadDate: e.published_at ?? p.published_at, duration: e.duration ? `PT${e.duration}S` : undefined, contentRating: p.rating, url: `https://tv.daquebrada.app.br${path}` },
  })
  if (lost) return <NotFound title="Este episódio não está no ar">O programa continua disponível no canal dele.</NotFound>
  const backdrop = p.banner ?? image
  return (
    <>
      <div ref={top} className="scroll-mt-32">
        {play ? (
          <div className="wrap max-w-[90rem] pt-3">
            <Player key={play.id} what={{ episode: play.id, slot: play.slot }} start={play.start} title={p.title} subtitle={series ? e.title : p.subtitle} art={image} onNext={onNext} end={<End next={next} onNext={onNext} />} />
          </div>
        ) : (
          <section className="relative isolate overflow-hidden">
            {backdrop ? <img src={backdrop} alt="" fetchPriority="high" className="absolute inset-0 -z-20 size-full object-cover" /> : <Art src={null} title="" channel={p.category} className="absolute! inset-0 -z-20 size-full" />}
            <div className="absolute inset-0 -z-10 bg-linear-to-t from-night via-night/60 to-night/20 md:bg-linear-to-r md:from-night md:via-night/70 md:to-night/10" />
            <div className="absolute inset-x-0 bottom-0 -z-10 h-24 bg-linear-to-t from-night to-transparent" />
            <div className="wrap flex min-h-[56dvh] flex-col justify-end pb-8 pt-40 md:min-h-[64dvh]"><Heading p={p} big />{watch()}</div>
          </section>
        )}
      </div>
      <div className="wrap grid gap-10 py-6 lg:grid-cols-[1fr_22rem]">
        <div className="min-w-0">
          {play && <Heading p={p} />}
          {series && play && <p className="mt-2 text-lg font-semibold">{e.title}</p>}
          <div className="mt-5 flex flex-wrap gap-3"><SaveButton slug={p.slug} /><ShareButton title={`${p.title} na TV da Quebrada`} path={path} /></div>
          {p.description && <p className="mt-6 max-w-[70ch] whitespace-pre-line text-lg leading-relaxed text-white/90">{p.description}</p>}
          {series && e.description && <p className="mt-4 max-w-[70ch] whitespace-pre-line text-white/80"><b>{e.title}:</b> {e.description}</p>}
          <div className="mt-4"><ReportButton target={{ program: p.slug, episode: e.id }} title={series ? `${p.title} · ${e.title}` : p.title} /></div>
        </div>
        <aside className="space-y-6">
          <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-2.5 text-[15px]">
            <Info k="Canal"><Link to={`/${p.category!.slug}`} className="underline underline-offset-4">{p.category!.name}</Link></Info>
            {p.subcategory && <Info k="Categoria"><Link to={`/${p.category!.slug}?categoria=${p.subcategory.slug}`} className="underline underline-offset-4">{p.subcategory.name}</Link></Info>}
            {(e.published_at ?? p.published_at) && <Info k="Publicado">{date((e.published_at ?? p.published_at)!, tz)}</Info>}
            {e.duration && <Info k="Duração">{length(e.duration)}</Info>}
            <Info k="Classificação">{ratings?.[p.rating] ?? p.rating}</Info>
            {p.sponsor && <Info k="Patrocinado por">{p.sponsor}</Info>}
          </dl>
          <People title={p.hosts.length > 1 ? 'Apresentação' : 'Apresentador ou apresentadora'} list={p.hosts} />
          <People title="Participações" list={p.guests} />
          {p.next.length > 0 && <div><h2 className="mb-2 font-bold">Na programação da TV</h2><ul className="space-y-1.5 text-white/85">{p.next.map((d) => <li key={d} className="flex items-center gap-2"><CalendarClock size={16} aria-hidden className="text-muted" />{when(d, tz)}</li>)}</ul></div>}
        </aside>
      </div>
      {series && <Episodes list={p.list} on={e.id} onPick={to} />}
      {p.related.length > 0 && <Row id="parecidos" title={`Mais em ${p.category!.name}`} link={`/${p.category!.slug}`}>{p.related.map((x) => <ProgramCard key={x.id} p={x} spot="parecidos" />)}</Row>}
      <AdBanner />
    </>
  )

  function watch() {
    if (adult && p.rating === '18') return <div className="mt-6 max-w-xl rounded-lg bg-night/85 p-5"><p className="font-semibold">Este programa não é recomendado para menores de 18 anos.</p><div className="mt-4 flex flex-wrap gap-3"><button type="button" autoFocus onClick={() => start(at, !!slot)} className="btn-primary">Tenho 18 anos ou mais</button><button type="button" onClick={() => setAdult(false)} className="btn-soft">Voltar</button></div></div>
    return (
      <div className="mt-6 flex flex-wrap gap-3">
        {slot && <button type="button" data-first onClick={() => start(0, true)} className="btn-primary"><Play size={20} fill="currentColor" /> Assistir junto com a grade</button>}
        <button type="button" data-first onClick={() => start(at)} className={slot ? 'btn-soft' : 'btn-primary'}><Play size={20} fill="currentColor" /> {at ? `Continuar de ${clock(at)}` : slot ? 'Ver do começo' : series ? `Assistir ${e.title.length < 26 ? e.title : 'episódio'}` : 'Assistir'}</button>
        {at > 0 && <button type="button" onClick={() => start(0)} className="btn-soft"><RotateCcw size={18} /> Do começo</button>}
      </div>
    )
  }
}

function Heading({ p, big = false }: { p: Program; big?: boolean }) {
  return (
    <div className="max-w-3xl">
      <h1 className={`display ${big ? 'text-4xl sm:text-6xl' : 'text-3xl'}`}>{p.title}</h1>
      {p.subtitle && <p className="mt-2 text-lg text-white/85 sm:text-xl">{p.subtitle}</p>}
      {big && <p className="mt-3 flex flex-wrap items-center gap-x-3 gap-y-1 text-white/85"><Rating value={p.rating} /><span>{p.category?.name}</span><span>{p.kind === 'series' ? plural(p.list.length, 'episódio', 'episódios') : p.duration ? length(p.duration) : ''}</span></p>}
    </div>
  )
}
const Info = ({ k, children }: { k: string; children: React.ReactNode }) => <><dt className="text-muted">{k}</dt><dd>{children}</dd></>

function People({ title, list }: { title: string; list: Person[] }) {
  if (!list.length) return null
  return <div><h2 className="mb-2 font-bold">{title}</h2><ul className="space-y-3">{list.map((x) => <li key={x.name} className="flex items-center gap-3">{x.photo ? <img src={x.photo} alt="" loading="lazy" className="size-12 shrink-0 rounded-full object-cover" /> : <span aria-hidden className="grid size-12 shrink-0 place-items-center rounded-full bg-panel-2 font-bold">{x.name.charAt(0)}</span>}<span><span className="block font-semibold">{x.name}</span>{x.bio && <span className="block text-sm text-muted">{x.bio}</span>}</span></li>)}</ul></div>
}

function Episodes({ list, on, onPick }: { list: Episode[]; on: number; onPick: (e: Episode) => void }) {
  const seasons = [...new Set(list.map((e) => e.season ?? 0))]
  const [season, setSeason] = useState(() => list.find((e) => e.id === on)?.season ?? 0)
  const shown = seasons.length > 1 ? list.filter((e) => (e.season ?? 0) === season) : list
  return (
    <section className="wrap py-4" aria-label="Episódios">
      <div className="mb-4 flex flex-wrap items-center gap-4"><h2 className="display text-xl sm:text-2xl">Episódios</h2>{seasons.length > 1 && <select value={season} onChange={(e) => setSeason(Number(e.target.value))} aria-label="Temporada" className="field w-auto">{seasons.map((s) => <option key={s} value={s}>{s ? `Temporada ${s}` : 'Especiais'}</option>)}</select>}</div>
      <ul className="grid gap-2 lg:grid-cols-2">
        {shown.map((e) => (
          <li key={e.id}><button type="button" data-spot={`ep:${e.id}`} aria-current={e.id === on || undefined} onClick={() => onPick(e)} className={`flex w-full items-center gap-4 rounded-lg p-2.5 text-left hover:bg-panel-2 ${e.id === on ? 'bg-panel-2' : 'bg-panel'}`}>
            <Art src={e.cover} title="" className="w-32 shrink-0 rounded-md sm:w-44" />
            <span className="min-w-0 py-1"><span className="line-clamp-2 block font-bold">{e.number ? `${e.number}. ` : ''}{e.title}</span><span className="mt-1 block text-sm text-muted">{[e.duration ? length(e.duration) : null, e.id === on ? 'Selecionado' : null].filter(Boolean).join(' · ')}</span>{e.description && <span className="mt-1 line-clamp-2 hidden text-sm text-muted sm:block">{e.description}</span>}</span>
          </button></li>
        ))}
      </ul>
    </section>
  )
}

/** Fim do vídeo: o próximo episódio começa sozinho em 10 segundos, e dá para cancelar. */
function End({ next, onNext }: { next?: Episode; onNext?: () => void }) {
  const [left, setLeft] = useState(10)
  const [stop, setStop] = useState(false)
  useEffect(() => {
    if (!onNext || stop) return
    if (left <= 0) { onNext(); return }
    const t = window.setTimeout(() => setLeft(left - 1), 1000)
    return () => window.clearTimeout(t)
  }, [left, stop, onNext])
  if (!next || !onNext) return <div><p className="display text-2xl">Fim do programa</p><Link to="/programacao" className="btn-primary mt-4">Ver o que vem na programação</Link></div>
  return <div><p className="text-white/80">{stop ? 'Próximo episódio' : `Próximo episódio em ${left} s`}</p><p className="display mt-1 text-2xl">{next.title}</p><div className="mt-4 flex justify-center gap-3"><button type="button" autoFocus onClick={onNext} className="btn-primary"><Play size={18} fill="currentColor" /> Assistir agora</button>{!stop && <button type="button" onClick={() => setStop(true)} className="btn-soft">Cancelar</button>}</div></div>
}

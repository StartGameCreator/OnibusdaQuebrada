import { Fragment, useEffect, useState } from 'react'
import { Link } from 'react-router'
import { CalendarClock, ChevronLeft, ChevronRight, Pause, Play } from 'lucide-react'
import { AdBanner } from '@/components/Ads'
import { Bars, BARS } from '@/components/Logo'
import { ContinueCard, LiveBadge, NowCard, ProgramCard, Row, TimeBadge } from '@/components/Row'
import { ChannelIcon, ErrorNote, Rating, Spinner } from '@/components/Ui'
import { useSeo } from '@/components/useSeo'
import { resumeAt, useMyTv } from '@/services/myTv'
import { useCatalog, useHome, useNow, useTz, useVisit } from '@/services/queries'
import { time, when } from '@/services/format'
import type { Banner, Now } from '@/services/types'

const LD = { '@context': 'https://schema.org', '@type': 'WebSite', name: 'TV da Quebrada', url: 'https://tv.daquebrada.app.br/', potentialAction: { '@type': 'SearchAction', target: 'https://tv.daquebrada.app.br/pesquisa?q={q}', 'query-input': 'required name=q' } }

export function HomePage() {
  useSeo({ title: 'TV da Quebrada: a televisão da nossa comunidade', description: 'Shows, notícias, cultura, turismo, gastronomia e moda da região. Programação própria, vídeos quando quiser e transmissões ao vivo.', path: '/', jsonLd: LD })
  useVisit()
  const home = useHome()
  const now = useNow().data
  const { history } = useMyTv()
  const going = history.filter((e) => resumeAt(e))
  if (home.isLoading) return <Spinner label="Ligando a TV…" />
  if (!home.data) return <ErrorNote error={home.error} retry={() => void home.refetch()} />
  const rows = home.data.filter((b) => b.programs?.length)
  const hero = home.data.find((b) => b.type === 'hero')
  let n = 0
  return (
    <>
      {hero?.banners?.length ? <Billboard banners={hero.banners} /> : <Opening now={now} empty={!rows.length} />}
      {going.length > 0 && <Row id="continuar" title="Continuar assistindo" link="/minha-tv">{going.slice(0, 12).map((e) => <ContinueCard key={e.id} e={e} spot="continuar" />)}</Row>}
      {home.data.map((b, i) => {
        if (b.type === 'live') return <NowRow key={i} title={b.title} now={now} />
        if (!b.programs?.length) return null
        n++
        return (
          <Fragment key={i}>
            <Row id={`fila${i}`} title={b.title} link={b.link}>{b.programs.map((p, k) => <ProgramCard key={p.id} p={p} spot={`fila${i}`} rank={b.type === 'popular' ? k + 1 : undefined} eager={n === 1 && k < 4} />)}</Row>
            {n === 2 && <AdBanner />}
          </Fragment>
        )
      })}
      <Channels empty={!rows.length} />
    </>
  )
}

/** Destaques cadastrados no painel. Troca sozinho, com botão de pausar; parado para quem pede menos movimento. */
function Billboard({ banners }: { banners: Banner[] }) {
  const [i, setI] = useState(0)
  const [auto, setAuto] = useState(() => !matchMedia('(prefers-reduced-motion: reduce)').matches)
  const many = banners.length > 1
  useEffect(() => {
    if (!auto || !many) return
    const t = window.setInterval(() => { if (!document.hidden) setI((x) => (x + 1) % banners.length) }, 9000)
    return () => window.clearInterval(t)
  }, [auto, many, banners.length, i])
  const b = banners[Math.min(i, banners.length - 1)]!
  const go = (d: number) => { setAuto(false); setI((x) => (x + d + banners.length) % banners.length) }
  const round = 'grid size-11 place-items-center rounded-lg bg-night/60 hover:bg-night'
  return (
    <section aria-label="Destaques" className="relative isolate -mt-px overflow-hidden">
      {banners.map((x, k) => <img key={x.image} src={x.image} alt="" loading={k ? 'lazy' : 'eager'} fetchPriority={k ? 'auto' : 'high'} className={`absolute inset-0 -z-20 size-full object-cover transition-opacity duration-700 ${k === i ? 'opacity-100' : 'opacity-0'}`} />)}
      <div className="absolute inset-0 -z-10 bg-linear-to-t from-night via-night/45 to-night/10 md:bg-linear-to-r md:from-night/95 md:via-night/50 md:to-transparent" />
      <div className="absolute inset-x-0 bottom-0 -z-10 h-32 bg-linear-to-t from-night to-transparent" />
      <div className="wrap flex min-h-[62dvh] flex-col justify-end pb-10 pt-40 md:min-h-[72dvh] md:justify-center md:pt-20">
        <h1 className="font-bold"><span className="text-brand">TV da Quebrada</span> <span className="block sm:inline">A televisão da nossa comunidade.</span></h1>
        <div className="mt-4 max-w-2xl" aria-live={auto ? 'off' : 'polite'}>
          {b.title && <p className="display text-4xl sm:text-6xl">{b.title}</p>}
          {b.subtitle && <p className="mt-3 text-lg text-white/85">{b.subtitle}</p>}
          {b.category && <p className="mt-3 flex items-center gap-2 text-white/85"><Rating value={b.rating} />{b.category.name}</p>}
        </div>
        <div className="mt-6 flex flex-wrap items-center gap-3">
          {b.program ? <Link to={`/programa/${b.program}?assistir=1`} data-first data-spot="destaque" className="btn-primary"><Play size={20} fill="currentColor" /> Assistir</Link> : null}
          {b.program && <Link to={`/programa/${b.program}`} data-spot="destaque-info" className="btn-soft">Mais informações</Link>}
          {many && <span className="flex items-center gap-2 md:ml-auto"><button type="button" onClick={() => go(-1)} aria-label="Destaque anterior" className={round}><ChevronLeft /></button><button type="button" onClick={() => setAuto(!auto)} aria-label={auto ? 'Parar a troca automática' : 'Ligar a troca automática'} className={round}>{auto ? <Pause size={18} /> : <Play size={18} />}</button><span className="text-sm tabular-nums">{i + 1}/{banners.length}</span><button type="button" onClick={() => go(1)} aria-label="Próximo destaque" className={round}><ChevronRight /></button></span>}
        </div>
      </div>
    </section>
  )
}

/** Abertura sem banner: as barras de cor da TV e o que está no ar de verdade agora, se houver. */
function Opening({ now, empty }: { now?: Now; empty: boolean }) {
  const slogan = useCatalog()?.slogan ?? 'A televisão da nossa comunidade.'
  const tz = useTz()
  const live = now?.live[0], air = now?.on_air, next = now?.next_live[0] ?? now?.next[0]
  return (
    <section className="relative isolate overflow-hidden">
      <Bars className="absolute inset-y-0 right-0 -z-10 w-[34%] max-md:inset-x-0 max-md:bottom-auto max-md:h-40 max-md:w-full" />
      <div className="wrap flex min-h-[56dvh] flex-col justify-center pb-12 pt-52 md:max-w-none md:pt-12">
        <div className="md:max-w-[58%]">
          <h1><span className="display block text-5xl sm:text-7xl xl:text-8xl">TV da Quebrada</span> <span className="mt-4 block text-xl text-white/85 sm:text-2xl">{slogan}</span></h1>
          <p className="mt-6 max-w-xl text-lg">
            {live ? <><LiveBadge className="mr-2" />{live.title}</> : air ? <><b>No ar agora:</b> {air.title}, até {time(air.ends_at, tz)}</> : next ? <><b>A seguir:</b> {next.title}, {when(next.starts_at, tz)}</> : empty ? <span className="text-muted">Os primeiros programas estão sendo preparados. Conheça os canais enquanto isso.</span> : null}
          </p>
          <div className="mt-7 flex flex-wrap gap-3">
            {live ? <Link to={`/ao-vivo/${live.id}`} data-first data-spot="abertura" className="btn-primary"><Play size={20} fill="currentColor" /> Assistir ao vivo</Link>
              : air?.program && air.offset !== null ? <Link to={`/programa/${air.program}/${air.episode_slug}?no-ar=${air.id}`} data-first data-spot="abertura" className="btn-primary"><Play size={20} fill="currentColor" /> Assistir junto</Link> : null}
            <Link to="/programacao" data-spot="abertura-grade" className={live || (air?.program && air.offset !== null) ? 'btn-soft' : 'btn-primary'}><CalendarClock size={20} /> Ver a programação</Link>
          </div>
        </div>
      </div>
    </section>
  )
}

function NowRow({ title, now }: { title: string; now?: Now }) {
  const tz = useTz()
  if (!now || !(now.live.length || now.on_air || now.next_live.length || now.next.length)) return null
  const air = now.on_air
  const gone = air ? Math.min(100, Math.max(0, ((Date.now() - Date.parse(air.starts_at)) / (Date.parse(air.ends_at) - Date.parse(air.starts_at))) * 100)) : 0
  return (
    <Row id="agora" title={now.live.length ? title : 'Na programação'} link="/programacao">
      {now.live.map((s) => <NowCard key={`l${s.id}`} spot={`agora:l${s.id}`} to={`/ao-vivo/${s.id}`} art={s.cover} title={s.title} channel={s.category} badge={<LiveBadge />} note={s.category?.name ?? 'Transmissão ao vivo'} />)}
      {air && <NowCard spot="agora:ar" to={air.program ? `/programa/${air.program}${air.episode_slug ? `/${air.episode_slug}` : ''}${air.offset !== null ? `?no-ar=${air.id}` : ''}` : '/programacao'} art={air.cover} title={air.title} channel={air.category} badge={<TimeBadge>No ar agora</TimeBadge>} note={`Até ${time(air.ends_at, tz)}`} progress={gone} />}
      {now.next_live.map((s) => <NowCard key={`p${s.id}`} spot={`agora:p${s.id}`} to={`/ao-vivo/${s.id}`} art={s.cover} title={s.title} channel={s.category} badge={<TimeBadge>Próxima transmissão</TimeBadge>} note={when(s.starts_at, tz)} />)}
      {now.next.map((x) => <NowCard key={`g${x.id}`} spot={`agora:g${x.id}`} to={x.program ? `/programa/${x.program}` : '/programacao'} art={x.cover} title={x.title} channel={x.category} badge={<TimeBadge>{time(x.starts_at, tz)}</TimeBadge>} note={`Programado para ${when(x.starts_at, tz)}`} />)}
    </Row>
  )
}

function Channels({ empty }: { empty: boolean }) {
  const list = useCatalog()?.channels ?? []
  if (!list.length) return null
  return (
    <section className="wrap py-8" aria-label="Canais">
      <h2 className="display mb-4 text-xl sm:text-2xl">Canais</h2>
      <ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
        {list.map((c, i) => (
          <li key={c.slug}><Link to={`/${c.slug}`} data-spot={`canal:${c.slug}`} className="card-link block h-full"><span className="card-art flex h-full items-stretch overflow-hidden rounded-lg bg-panel hover:bg-panel-2"><span aria-hidden className="grid w-16 shrink-0 place-items-center text-ink" style={{ background: BARS[i % BARS.length] }}><ChannelIcon icon={c.icon} className="size-7" /></span><span className="min-w-0 p-4"><span className="block text-lg font-bold">{c.name}</span>{c.description && <span className={`mt-1 block text-sm text-muted ${empty ? '' : 'line-clamp-2'}`}>{c.description}</span>}</span></span></Link></li>
        ))}
      </ul>
    </section>
  )
}

import { useEffect, useRef } from 'react'
import { Link, useSearchParams } from 'react-router'
import { ChevronLeft, ChevronRight, Play } from 'lucide-react'
import { Art, LiveBadge, useChannelColor } from '@/components/Row'
import { Empty, ErrorNote, Rating, Spinner } from '@/components/Ui'
import { useSeo } from '@/components/useSeo'
import { addDays, dayOf, longDay, shortDay, time } from '@/services/format'
import { useCatalog, useGuide } from '@/services/queries'
import type { GuideItem } from '@/services/types'

/** PROGRAMAÇÃO DA TV: hoje, amanhã, a semana e os dias em volta, por canal e categoria. */
export function GuidePage() {
  useSeo({ title: 'Programação da TV | TV da Quebrada', description: 'O que passa hoje, amanhã e na semana na TV da Quebrada: horários, canais e transmissões ao vivo.', path: '/programacao' })
  const cat = useCatalog()
  const tz = cat?.timezone ?? 'America/Sao_Paulo'
  const [params, setParams] = useSearchParams()
  const today = dayOf(new Date().toISOString(), tz), tomorrow = addDays(today, 1)
  const raw = params.get('dia') ?? ''
  const day = /^\d{4}-\d{2}-\d{2}$/.test(raw) && !Number.isNaN(Date.parse(raw)) ? raw : today
  const week = params.get('ver') === 'semana'
  const canal = params.get('canal') ?? '', categoria = params.get('categoria') ?? ''
  const q = useGuide(day, week ? 7 : 1, canal, categoria)
  const set = (o: Record<string, string>) => setParams((p) => { for (const [k, v] of Object.entries(o)) if (v) p.set(k, v); else p.delete(k); return p }, { replace: true, preventScrollReset: true })
  const channel = cat?.channels.find((c) => c.slug === canal)
  const days = [...new Set((q.data?.data ?? []).map((x) => dayOf(x.starts_at, tz)))]
  const step = week ? 7 : 1
  const tab = (on: boolean) => `chip ${on ? 'chip-active' : ''}`
  const dayName = (d: string) => (d === today ? `Hoje, ${longDay(d)}` : d === tomorrow ? `Amanhã, ${longDay(d)}` : longDay(d).replace(/^./, (c) => c.toUpperCase()))
  return (
    <div className="wrap max-w-6xl pb-8 pt-8">
      <h1 className="display text-4xl sm:text-5xl">Programação da TV</h1>
      <div className="mt-6 flex flex-wrap items-center gap-2">
        <button type="button" onClick={() => set({ dia: addDays(day, -step) })} aria-label={week ? 'Semana anterior' : 'Dia anterior'} className="chip w-11 justify-center px-0"><ChevronLeft size={20} /></button>
        <button type="button" data-first aria-pressed={!week && day === today} onClick={() => set({ dia: '', ver: '' })} className={tab(!week && day === today)}>Hoje</button>
        <button type="button" aria-pressed={!week && day === tomorrow} onClick={() => set({ dia: tomorrow, ver: '' })} className={tab(!week && day === tomorrow)}>Amanhã</button>
        <button type="button" aria-pressed={week} onClick={() => set({ dia: '', ver: 'semana' })} className={tab(week)}>Semana</button>
        {!week && day !== today && day !== tomorrow && <span className="chip chip-active">{shortDay(day)}</span>}
        <button type="button" onClick={() => set({ dia: addDays(day, step) })} aria-label={week ? 'Próxima semana' : 'Próximo dia'} className="chip w-11 justify-center px-0"><ChevronRight size={20} /></button>
        <span className="flex w-full gap-2 sm:ml-auto sm:w-auto">
          <select value={canal} onChange={(e) => set({ canal: e.target.value, categoria: '' })} aria-label="Canal" className="field min-h-11 flex-1 py-1.5 sm:w-48"><option value="">Todos os canais</option>{cat?.channels.map((c) => <option key={c.slug} value={c.slug}>{c.name}</option>)}</select>
          {!!channel?.categories.length && <select value={categoria} onChange={(e) => set({ categoria: e.target.value })} aria-label="Categoria" className="field min-h-11 flex-1 py-1.5 sm:w-48"><option value="">Todas as categorias</option>{channel.categories.map((c) => <option key={c.slug} value={c.slug}>{c.name}</option>)}</select>}
        </span>
      </div>
      <p className="mt-3 text-sm text-muted">{tz === 'America/Sao_Paulo' ? 'Horário de Brasília.' : `Horários no fuso ${tz.split('/').pop()!.replace(/_/g, ' ')}.`}</p>
      <div className="mt-6" aria-live="polite" aria-busy={q.isFetching}>
        {q.isLoading ? <Spinner /> : !q.data ? <ErrorNote error={q.error} retry={() => void q.refetch()} /> : !days.length
          ? <Empty title={week ? 'Nada marcado nesta semana' : `Nada marcado para ${day === today ? 'hoje' : day === tomorrow ? 'amanhã' : longDay(day)}`}><p>{canal ? 'Tente outro canal ou outro dia.' : 'Os programas publicados continuam disponíveis nos canais, a qualquer hora.'}</p><Link to="/" className="btn-primary mt-5">Ver os programas</Link></Empty>
          : days.map((d) => <section key={d} className="mb-10"><h2 className="mb-3 text-lg font-bold">{dayName(d)}</h2><ol className="space-y-2">{q.data!.data.filter((x) => dayOf(x.starts_at, tz) === d).map((x) => <Item key={`${x.kind}${x.id}`} x={x} tz={tz} jump={d === today} />)}</ol></section>)}
      </div>
    </div>
  )
}

const LABEL: Record<string, string> = { ended: 'Encerrado', cancelled: 'Cancelado', scheduled: 'Programado', no_signal: 'Sem sinal' }

function Item({ x, tz, jump }: { x: GuideItem; tz: string; jump: boolean }) {
  const color = useChannelColor(x.category?.slug)
  const ref = useRef<HTMLLIElement>(null)
  const slot = x.kind === 'slot' ? x : null
  const air = slot?.status === 'on_air', live = x.kind === 'stream' && x.live
  const off = x.status === 'ended' || x.status === 'cancelled'
  // Abre a tela já no programa de agora, se ele estiver fora da vista
  useEffect(() => { if (jump && air && window.scrollY < 10 && ref.current!.getBoundingClientRect().top > window.innerHeight) ref.current?.scrollIntoView({ block: 'center' }) }, [])   // eslint-disable-line react-hooks/exhaustive-deps
  const to = x.kind === 'stream' ? (x.status === 'cancelled' ? null : `/ao-vivo/${x.id}`) : x.program ? `/programa/${x.program}${x.episode_slug ? `/${x.episode_slug}` : ''}${x.offset !== null ? `?no-ar=${x.id}` : ''}` : null
  const gone = air ? Math.min(100, ((Date.now() - Date.parse(x.starts_at)) / (Date.parse(x.ends_at!) - Date.parse(x.starts_at))) * 100) : 0
  const body = (
    <>
      <span className={`w-14 shrink-0 text-xl font-black tabular-nums sm:w-20 sm:text-2xl ${off ? 'text-muted' : ''}`}><time dateTime={x.starts_at}>{time(x.starts_at, tz)}</time>{x.ends_at && <span className="block text-xs font-normal text-muted">até {time(x.ends_at, tz)}</span>}</span>
      <Art src={x.cover} title="" channel={x.category} className="hidden w-40 shrink-0 self-center rounded-md sm:block" />
      <span className="min-w-0 flex-1">
        <span className="flex flex-wrap items-center gap-2">{live ? <LiveBadge /> : air ? <span className="rounded bg-paper px-2 py-0.5 text-sm font-bold text-ink">No ar agora</span> : <span className={`text-sm ${x.status === 'cancelled' ? 'font-semibold text-alert' : 'text-muted'}`}>{x.kind === 'stream' && x.status === 'scheduled' ? 'Transmissão ao vivo programada' : LABEL[x.status]}</span>}{x.category && <span className="inline-flex items-center gap-1.5 text-sm text-muted"><span aria-hidden className="size-2.5 rounded-xs" style={{ background: color }} />{x.category.name}</span>}<Rating value={x.rating} /></span>
        <span className={`mt-1 block text-lg font-bold leading-snug ${x.status === 'cancelled' ? 'line-through decoration-2' : ''}`}>{x.title}{slot?.episode && <span className="font-normal text-muted"> · {slot.episode}</span>}</span>
        {x.description && <span className="mt-0.5 line-clamp-2 text-sm text-muted">{x.description}</span>}
      </span>
      {to && (live || (air && slot!.offset !== null)) && <span className="btn-primary btn-sm self-center max-sm:hidden"><Play size={16} fill="currentColor" /> {live ? 'Assistir' : 'Assistir junto'}</span>}
    </>
  )
  const cls = `relative flex items-start gap-3 overflow-hidden rounded-lg p-3 sm:gap-5 sm:p-4 ${air || live ? 'bg-panel-2' : 'bg-panel'}`
  return <li ref={ref}>{to ? <Link to={to} data-spot={`grade:${x.kind}${x.id}`} className={`${cls} hover:bg-panel-2`}>{body}{air && <span aria-hidden className="absolute inset-x-0 bottom-0 h-1 bg-white/15"><span className="block h-full bg-brand" style={{ width: `${gone}%` }} /></span>}</Link> : <div className={cls}>{body}</div>}</li>
}

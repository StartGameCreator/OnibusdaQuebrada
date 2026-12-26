import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { api } from '@/services/api'
import { one, plural, shortDay } from '@/services/format'
import type { Managed } from '@/services/types'
import { ErrorNote, Spinner } from '@/components/Ui'
import { base } from './shared'

const METRICS = [['views', 'Visitas à página'], ['whatsapp', 'Toques no WhatsApp'], ['calls', 'Ligações'], ['maps', 'Toques no Google Maps'], ['videos', 'Vídeos abertos'], ['bookings', 'Agendamentos'], ['site', 'Toques no site'], ['social', 'Toques nas redes'], ['shares', 'Compartilhamentos']] as const
type Metric = (typeof METRICS)[number][0]
type Point = { day: string } & Record<Metric, number>
interface Summary { totals: Record<Exclude<Metric, 'bookings'>, number>; series: Point[]; bookings: { received: number; from_site: number; confirmed: number; done: number; pending_now: number }; reviews: { count: number; average: number | null; new: number }; conversion_bp: number | null }
const PERIODS = [['week', '7 dias'], ['month', '30 dias'], ['year', '12 meses']] as const

const monthShort = (k: string) => new Date(`${k}-15T12:00:00`).toLocaleDateString('pt-BR', { month: 'short' }).replace('.', '')
const label = (k: string) => (k.length === 7 ? `${monthShort(k)}/${k.slice(2, 4)}` : shortDay(k))

export function NumbersTab({ w }: { w: Managed }) {
  const [period, setPeriod] = useState<string>('month'); const [metric, setMetric] = useState<Metric>('views')
  const q = useQuery({ queryKey: ['numbers', w.id, period], queryFn: () => api<{ data: Summary }>(`${base(w.id)}/numeros?period=${period}`) })
  const d = q.data?.data
  const total = (m: Metric) => (m === 'bookings' ? d!.bookings.received : d!.totals[m])
  return (
    <div>
      <div role="group" aria-label="Período" className="mb-5 flex gap-2">{PERIODS.map(([k, l]) => <button key={k} type="button" aria-pressed={period === k} onClick={() => setPeriod(k)} className={`chip ${period === k ? 'chip-active' : ''}`}>{l}</button>)}</div>
      {q.isLoading ? <Spinner /> : q.error || !d ? <ErrorNote error={q.error} /> : <>
        <section className="surface p-5">
          <ul className="grid grid-cols-2 gap-1 sm:grid-cols-3">{METRICS.map(([k, l]) => <li key={k}><button type="button" aria-pressed={metric === k} onClick={() => setMetric(k)} className={`w-full rounded-xl p-3 text-left ${metric === k ? 'bg-brand' : 'hover:bg-mist'}`}><span className="block text-sm">{l}</span><b className="display text-2xl">{total(k).toLocaleString('pt-BR')}</b></button></li>)}</ul>
          <Bars points={d.series} metric={metric} name={METRICS.find(([k]) => k === metric)![1]} />
        </section>
        <div className="mt-4 grid gap-4 md:grid-cols-2">
          <section className="surface p-5"><h2 className="display text-xl">Agendamentos no período</h2><dl className="mt-2 divide-y divide-line">{([['Recebidos', d.bookings.received], ['Pelo site', d.bookings.from_site], ['Confirmados', d.bookings.confirmed], ['Atendimentos concluídos', d.bookings.done], ['Esperando resposta agora', d.bookings.pending_now]] as const).map(([l, v]) => <div key={l} className="flex justify-between py-2"><dt>{l}</dt><dd className="font-bold tabular-nums">{v}</dd></div>)}</dl></section>
          <section className="surface p-5"><h2 className="display text-xl">De visita a agendamento</h2><p className="display mt-3 text-4xl">{d.conversion_bp == null ? 'Sem dados' : `${(d.conversion_bp / 100).toLocaleString('pt-BR', { maximumFractionDigits: 1 })}%`}</p><p className="mt-1 text-sm text-muted">Pedidos feitos pelo site divididos pelas visitas à página no período.</p>
            <h2 className="display mt-6 text-xl">Avaliações no Da Quebrada</h2><p className="mt-1">{d.reviews.average == null ? 'Nenhuma ainda.' : <><b>{one(d.reviews.average / 100)}</b> de 5, com {plural(d.reviews.count, 'avaliação', 'avaliações')}. {d.reviews.new ? `${plural(d.reviews.new, 'nova', 'novas')} no período.` : 'Nenhuma nova no período.'}</>}</p></section>
        </div>
        <p className="mt-3 text-xs text-muted">Contamos uma vez por pessoa a cada 30 minutos, sem robôs. Guardamos só a soma do dia, nunca quem visitou.</p></>}
    </div>
  )
}

/** Uma medida por vez, uma cor só: quem identifica a série é o título. O valor aparece ao passar, tocar ou navegar pelo teclado. */
function Bars({ points, metric, name }: { points: Point[]; metric: Metric; name: string }) {
  const [at, setAt] = useState<number | null>(null)
  const max = Math.max(...points.map((p) => p[metric]))
  const top = max <= 4 ? 4 : Math.ceil(max / 4) * 4
  const H = 160, step = Math.ceil(points.length / 7)
  const move = (e: React.PointerEvent<HTMLDivElement>) => { const b = e.currentTarget.getBoundingClientRect(); setAt(Math.min(points.length - 1, Math.max(0, Math.floor(((e.clientX - b.left) / b.width) * points.length)))) }
  const p = at == null ? null : points[at]
  if (!max) return <p className="mt-4 rounded-xl bg-mist p-8 text-center text-sm text-muted">Nada registrado neste período.</p>
  return (
    <figure className="mt-5">
      <figcaption className="flex min-h-6 justify-between gap-3 text-sm"><b>{name}</b><span aria-live="polite" className="text-muted">{p && <>{label(p.day)}: <b className="text-ink">{p[metric].toLocaleString('pt-BR')}</b></>}</span></figcaption>
      <div className="mt-3 flex gap-2">
        <div aria-hidden className="relative w-8 shrink-0 text-right text-xs tabular-nums text-muted" style={{ height: H }}>{[top, top / 2, 0].map((v) => <span key={v} className="absolute right-0 -translate-y-1/2" style={{ top: H - (v / top) * H }}>{v.toLocaleString('pt-BR')}</span>)}</div>
        <div className="min-w-0 flex-1">
          <div role="img" aria-label={`${name}: gráfico de barras. Os valores estão na tabela abaixo.`} tabIndex={0} onPointerMove={move} onPointerDown={move} onPointerLeave={() => setAt(null)} onBlur={() => setAt(null)}
            onKeyDown={(e) => { if (e.key === 'ArrowRight') setAt((x) => Math.min(points.length - 1, (x ?? -1) + 1)); if (e.key === 'ArrowLeft') setAt((x) => Math.max(0, (x ?? points.length) - 1)) }} className="relative flex touch-pan-y items-end border-b border-neutral-400" style={{ height: H }}>
            {[0, 0.5].map((y) => <span key={y} aria-hidden className="absolute inset-x-0 border-t border-line" style={{ top: `${y * 100}%` }} />)}
            {points.map((x, i) => <span key={x.day} className="relative flex h-full flex-1 items-end justify-center px-px"><span className={`w-full max-w-6 rounded-t ${at === i ? 'bg-brand-strong' : 'bg-ink'}`} style={{ height: x[metric] ? Math.max(3, (x[metric] / top) * H) : 0 }} /></span>)}
          </div>
          <div aria-hidden className="mt-1 flex text-xs text-muted">{points.map((x, i) => <span key={x.day} className="relative h-4 flex-1">{i % step === 0 && <span className="absolute left-1/2 -translate-x-1/2 whitespace-nowrap">{label(x.day)}</span>}</span>)}</div>
        </div>
      </div>
      <details className="mt-3 text-sm"><summary className="cursor-pointer font-semibold">Ver em tabela</summary><div className="mt-2 max-h-64 overflow-y-auto"><table className="w-full"><thead><tr className="text-left"><th className="py-1">Data</th><th className="py-1 text-right">{name}</th></tr></thead><tbody>{points.map((x) => <tr key={x.day} className="border-t border-line"><td className="py-1">{label(x.day)}</td><td className="py-1 text-right tabular-nums">{x[metric]}</td></tr>)}</tbody></table></div></details>
    </figure>
  )
}

import { useEffect, useRef, useState } from 'react'

/**
 * Gráficos do painel executivo, em SVG puro (sem biblioteca).
 * Regras da skill de dataviz: linha 2px, grade de 1px recessiva, 1 eixo, legenda para 2 séries,
 * crosshair com tooltip em todas as séries, barras ≤ 24px com ponta arredondada de 4px, texto
 * sempre na cor de texto (nunca na cor da série) e tabela como alternativa acessível.
 */
const VIZ_CSS = `
.viz{--viz-s1:#257de0;--viz-prev:#9a9a9a;--viz-grid:rgba(0,0,0,.08);--viz-surface:#fff}
.dark .viz{--viz-s1:#338ced;--viz-prev:#7a7a7a;--viz-grid:rgba(255,255,255,.1);--viz-surface:#171717}`

export function VizStyle() { return <style>{VIZ_CSS}</style> }

/** Valor compacto para eixos e rótulos: R$ 1,2 mil / R$ 3,4 mi. */
export const brlShort = (cents: number) => {
  const v = cents / 100
  if (Math.abs(v) >= 1_000_000) return `R$ ${(v / 1_000_000).toLocaleString('pt-BR', { maximumFractionDigits: 1 })} mi`
  if (Math.abs(v) >= 1_000) return `R$ ${(v / 1_000).toLocaleString('pt-BR', { maximumFractionDigits: 1 })} mil`
  return `R$ ${v.toLocaleString('pt-BR', { maximumFractionDigits: 0 })}`
}
const dm = (iso: string) => `${iso.slice(8, 10)}/${iso.slice(5, 7)}`

function niceMax(v: number): number {
  if (v <= 0) return 100
  const p = 10 ** Math.floor(Math.log10(v))
  for (const m of [1, 2, 2.5, 5, 10]) if (m * p >= v) return m * p
  return 10 * p
}

function useWidth<T extends HTMLElement>(): [React.RefObject<T | null>, number] {
  const ref = useRef<T>(null)
  const [w, setW] = useState(600)
  useEffect(() => {
    if (!ref.current) return
    const ro = new ResizeObserver(([e]) => setW(Math.max(260, Math.round(e.contentRect.width))))
    ro.observe(ref.current)
    return () => ro.disconnect()
  }, [])
  return [ref, w]
}

type Pt = { day: string; cents: number }

/** Faturamento por dia: período atual (azul) x período anterior (cinza tracejado), alinhados pelo dia do período. */
export function RevenueChart({ series, previous }: { series: Pt[]; previous: Pt[] }) {
  const [ref, width] = useWidth<HTMLDivElement>()
  const [hover, setHover] = useState<number | null>(null)
  const h = 220, padL = 64, padR = 12, padT = 12, padB = 26
  const n = series.length
  const max = niceMax(Math.max(...series.map((p) => p.cents), ...previous.map((p) => p.cents), 0))
  const x = (i: number) => padL + (n <= 1 ? 0 : (i / (n - 1)) * (width - padL - padR))
  const y = (c: number) => padT + (1 - c / max) * (h - padT - padB)
  const path = (pts: Pt[]) => pts.slice(0, n).map((p, i) => `${i ? 'L' : 'M'}${x(i).toFixed(1)},${y(p.cents).toFixed(1)}`).join('')
  const ticks = [0, 0.5, 1].map((f) => f * max)
  const labelIdx = n <= 1 ? [0] : [0, Math.floor((n - 1) / 2), n - 1]
  const pick = (clientX: number, el: SVGSVGElement) => {
    const r = el.getBoundingClientRect()
    const px = ((clientX - r.left) / r.width) * width
    const i = Math.round(((px - padL) / (width - padL - padR)) * (n - 1))
    setHover(Math.max(0, Math.min(n - 1, i)))
  }
  const hv = hover !== null ? series[hover] : null
  return (
    <div ref={ref} className="viz relative">
      <div className="mb-2 flex flex-wrap gap-4 text-xs muted">
        <span className="flex items-center gap-1.5"><svg width="18" height="4" aria-hidden><line x1="0" y1="2" x2="18" y2="2" stroke="var(--viz-s1)" strokeWidth="2" strokeLinecap="round" /></svg>Período escolhido</span>
        <span className="flex items-center gap-1.5"><svg width="18" height="4" aria-hidden><line x1="0" y1="2" x2="18" y2="2" stroke="var(--viz-prev)" strokeWidth="2" strokeDasharray="4 3" /></svg>Período anterior</span>
      </div>
      {n === 0 ? <p className="py-10 text-center text-sm muted">Sem dias no período.</p> : (
        <svg role="img" aria-label={`Faturamento por dia de ${dm(series[0].day)} a ${dm(series[n - 1].day)}`} width="100%" viewBox={`0 0 ${width} ${h}`} className="touch-none select-none"
          onPointerMove={(e) => pick(e.clientX, e.currentTarget)} onPointerDown={(e) => pick(e.clientX, e.currentTarget)} onPointerLeave={() => setHover(null)}>
          {ticks.map((t) => <g key={t}><line x1={padL} x2={width - padR} y1={y(t)} y2={y(t)} stroke="var(--viz-grid)" strokeWidth="1" />
            <text x={padL - 8} y={y(t) + 4} textAnchor="end" className="fill-current text-[11px] opacity-60">{brlShort(t)}</text></g>)}
          {labelIdx.map((i) => <text key={i} x={x(i)} y={h - 6} textAnchor={i === 0 ? 'start' : i === n - 1 ? 'end' : 'middle'} className="fill-current text-[11px] opacity-60">{dm(series[i].day)}</text>)}
          <path d={path(previous)} fill="none" stroke="var(--viz-prev)" strokeWidth="2" strokeDasharray="4 3" strokeLinejoin="round" strokeLinecap="round" />
          <path d={`${path(series)}L${x(n - 1)},${y(0)}L${x(0)},${y(0)}Z`} fill="var(--viz-s1)" opacity="0.1" />
          <path d={path(series)} fill="none" stroke="var(--viz-s1)" strokeWidth="2" strokeLinejoin="round" strokeLinecap="round" />
          {hover !== null && <g>
            <line x1={x(hover)} x2={x(hover)} y1={padT} y2={h - padB} stroke="currentColor" strokeOpacity="0.35" strokeWidth="1" />
            <circle cx={x(hover)} cy={y(series[hover].cents)} r="4.5" fill="var(--viz-s1)" stroke="var(--viz-surface)" strokeWidth="2" />
          </g>}
        </svg>
      )}
      {hv && hover !== null && (
        <div role="status" className="pointer-events-none absolute top-8 rounded-xl bg-paper px-3 py-2 text-xs shadow-lg ring-1 ring-black/10 dark:bg-ink dark:ring-white/15"
          style={{ left: Math.min(Math.max(x(hover) / width * 100, 8), 70) + '%' }}>
          <p className="muted">{dm(hv.day)}</p>
          <p className="flex items-center gap-1.5"><svg width="12" height="4" aria-hidden><line x1="0" y1="2" x2="12" y2="2" stroke="var(--viz-s1)" strokeWidth="2" /></svg><b className="tabular-nums">{brlShort(hv.cents)}</b></p>
          {previous[hover] && <p className="flex items-center gap-1.5"><svg width="12" height="4" aria-hidden><line x1="0" y1="2" x2="12" y2="2" stroke="var(--viz-prev)" strokeWidth="2" strokeDasharray="3 2" /></svg><b className="tabular-nums">{brlShort(previous[hover].cents)}</b><span className="muted">em {dm(previous[hover].day)}</span></p>}
        </div>
      )}
    </div>
  )
}

/** Barras horizontais de uma só série, com o valor na ponta (sem legenda: uma série só). */
export function HBars({ rows, format, label }: { rows: { key: string; label: string; value: number }[]; format: (v: number) => string; label: string }) {
  const max = Math.max(...rows.map((r) => r.value), 0) || 1
  if (!rows.length) return <p className="py-6 text-center text-sm muted">Nada no período.</p>
  return (
    <ul aria-label={label} className="viz space-y-2">
      {rows.map((r) => (
        <li key={r.key} tabIndex={0} title={`${r.label}: ${format(r.value)}`} className="group grid grid-cols-[minmax(84px,38%)_1fr] items-center gap-3 rounded-lg outline-offset-2">
          <span className="truncate text-sm">{r.label}</span>
          <span className="flex items-center gap-2">
            <span className="h-4 rounded-r-[4px] transition-opacity group-hover:opacity-80 group-focus:opacity-80" style={{ width: `${Math.max((r.value / max) * 85, r.value ? 1.5 : 0)}%`, background: 'var(--viz-s1)' }} />
            <span className="shrink-0 text-sm font-semibold tabular-nums">{format(r.value)}</span>
          </span>
        </li>
      ))}
    </ul>
  )
}

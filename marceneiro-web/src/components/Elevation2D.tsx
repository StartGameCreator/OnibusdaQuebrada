import type { EngineResult } from '@/types'

/** Vista frontal 2D (SVG) com cotas gerais e de cada módulo. Mostra a caixa e, por cima, as frentes. */
export function Elevation2D({ result, showFronts = true }: { result: EngineResult; showFronts?: boolean }) {
  const { width: W, height: H } = result.overall
  if (!W || !H) return null
  const pad = Math.max(W, H) * 0.08
  const boxes = result.components.flatMap((c) => c.placements.map((p) => ({ c, p })))
    .filter(({ c }) => showFronts || c.usage !== 'front')
    .sort((a, b) => (a.p.z + a.p.sz) - (b.p.z + b.p.sz))
  const fill: Record<string, string> = { carcass: '#D8B48A', front: '#EFE2CF', back: '#8B5A2B', drawer: '#C9A47A', drawer_bottom: '#8B5A2B' }
  const fs = Math.max(W, H) / 45
  return (
    <svg viewBox={`${-pad} ${-pad} ${W + pad * 2} ${H + pad * 2.2}`} className="w-full rounded-2xl bg-white dark:bg-neutral-900" role="img" aria-label={`Vista frontal ${W} × ${H} mm`}>
      <g transform={`translate(0 ${H}) scale(1 -1)`}>
        {boxes.map(({ c, p }, i) => (
          <rect key={i} x={p.x} y={p.y} width={p.sx} height={p.sy} fill={fill[c.usage] ?? '#ddd'} stroke="#171717" strokeWidth={Math.max(W, H) / 900} opacity={c.usage === 'back' ? 0.5 : 1}>
            <title>{`${c.code} ${c.name} ${c.length_mm} × ${c.width_mm} × ${c.thickness_mm} mm`}</title>
          </rect>
        ))}
      </g>
      <g fontSize={fs} fill="currentColor" textAnchor="middle" fontFamily="Segoe UI, system-ui, sans-serif">
        <line x1={0} y1={H + pad * 0.6} x2={W} y2={H + pad * 0.6} stroke="currentColor" strokeWidth={fs / 10} />
        <text x={W / 2} y={H + pad * 0.6 + fs * 1.2}>{W} mm</text>
        {result.modules.length > 1 && result.modules.map((m) => m.width ? <text key={m.index} x={m.x + m.width / 2} y={H + pad * 1.6} fontSize={fs * 0.8}>{m.width}</text> : null)}
        <line x1={-pad * 0.5} y1={0} x2={-pad * 0.5} y2={H} stroke="currentColor" strokeWidth={fs / 10} />
        <text x={-pad * 0.7} y={H / 2} transform={`rotate(-90 ${-pad * 0.7} ${H / 2})`}>{H} mm</text>
      </g>
    </svg>
  )
}

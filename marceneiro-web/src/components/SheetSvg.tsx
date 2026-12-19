import type { PlanSheet } from '@/types'

/** Desenho de uma chapa do plano de corte: peças, sobras reaproveitáveis (tracejado) e, na guilhotina, os cortes numerados. */
export function SheetSvg({ sheet, showCuts = false, highlight }: { sheet: PlanSheet; showCuts?: boolean; highlight?: string | null }) {
  const L = sheet.length_mm
  const W = sheet.width_mm
  const fs = Math.max(L, W) / 70
  return (
    <svg viewBox={`-10 -10 ${L + 20} ${W + 20}`} className="w-full rounded-xl bg-[#F4F1EC] dark:bg-neutral-800" role="img" aria-label={`Chapa ${sheet.index}: ${L} × ${W} mm, ${sheet.pieces.length} peças`}>
      <rect x={0} y={0} width={L} height={W} fill={sheet.offcut_id ? '#EFE2CF' : '#E9DDCB'} stroke="#8B5A2B" strokeWidth={fs / 4} />
      {sheet.leftovers.map((l, i) => <rect key={`l${i}`} x={l.x} y={l.y} width={l.length} height={l.width} fill="#ffffff" fillOpacity={0.6} stroke="#0A7D1B" strokeDasharray={`${fs} ${fs / 2}`} strokeWidth={fs / 6}><title>{`Sobra ${l.length} × ${l.width} mm`}</title></rect>)}
      {sheet.pieces.map((p) => {
        const code = p.code.split('-')[0]
        return (
          <g key={p.code}>
            <rect x={p.x} y={p.y} width={p.length} height={p.width} fill={highlight === code ? '#FFD500' : '#D8B48A'} stroke="#171717" strokeWidth={fs / 8}><title>{`${p.code} — ${p.rotated ? p.width : p.length} × ${p.rotated ? p.length : p.width} mm${p.rotated ? ' (girada)' : ''}`}</title></rect>
            {p.length > fs * 4 && p.width > fs * 1.6 && <text x={p.x + p.length / 2} y={p.y + p.width / 2} fontSize={Math.min(fs * 1.2, p.width / 2.5)} textAnchor="middle" dominantBaseline="middle" fill="#171717" fontFamily="Segoe UI, system-ui, sans-serif">
              {p.code}{p.width > fs * 3.5 ? '' : ''}</text>}
            {p.length > fs * 6 && p.width > fs * 3.6 && <text x={p.x + p.length / 2} y={p.y + p.width / 2 + fs * 1.3} fontSize={fs * 0.8} textAnchor="middle" fill="#171717" opacity={0.8}>{p.rotated ? `${p.width}×${p.length}` : `${p.length}×${p.width}`}</text>}
          </g>
        )
      })}
      {showCuts && sheet.cuts.map((c, i) => c.dir === 'x'
        ? <g key={`c${i}`}><line x1={c.pos} y1={c.from} x2={c.pos} y2={c.from + c.len} stroke="#DC2626" strokeWidth={fs / 5} /><text x={c.pos + fs / 3} y={c.from + fs} fontSize={fs * 0.8} fill="#DC2626">{i + 1}</text></g>
        : <g key={`c${i}`}><line x1={c.from} y1={c.pos} x2={c.from + c.len} y2={c.pos} stroke="#DC2626" strokeWidth={fs / 5} /><text x={c.from + fs / 3} y={c.pos - fs / 3} fontSize={fs * 0.8} fill="#DC2626">{i + 1}</text></g>)}
    </svg>
  )
}

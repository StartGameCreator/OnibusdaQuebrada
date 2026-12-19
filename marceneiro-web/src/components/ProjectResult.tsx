import { lazy, Suspense, useState } from 'react'
import { AlertTriangle, CircleAlert } from 'lucide-react'
import { Elevation2D } from './Elevation2D'
import type { EngineResult } from '@/types'

const Viewer3D = lazy(() => import('./Viewer3D'))

export const USAGE: Record<string, string> = { carcass: 'Caixa', front: 'Portas e frentes', back: 'Fundo', drawer: 'Caixa de gaveta', drawer_bottom: 'Fundo de gaveta' }
const band = (e: Record<string, number>) => {
  const n = Object.values(e).filter((x) => x > 0).length
  return n ? `${n} ${n === 1 ? 'borda' : 'bordas'}` : '—'
}

export function Issues({ result }: { result: EngineResult }) {
  if (!result.errors.length && !result.warnings.length) return null
  return (
    <div className="space-y-2">
      {result.errors.map((e, i) => <p key={`e${i}`} role="alert" className="flex gap-2 rounded-xl bg-red-50 p-3 text-sm text-red-800 dark:bg-red-950 dark:text-red-200"><CircleAlert size={16} className="mt-0.5 shrink-0" />{e.message}</p>)}
      {result.warnings.map((w, i) => <p key={`w${i}`} className="flex gap-2 rounded-xl bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-200"><AlertTriangle size={16} className="mt-0.5 shrink-0" />{w.module ? `Módulo ${w.module}: ` : ''}{w.message}</p>)}
    </div>
  )
}

/** Abas do resultado do motor: 3D, vista frontal, peças, ferragens e totais. */
export function ProjectResult({ result }: { result: EngineResult }) {
  const [tab, setTab] = useState<'3d' | '2d' | 'pecas' | 'ferragens'>('3d')
  const tabs = { '3d': '3D', '2d': 'Vista frontal', pecas: `Peças (${result.totals.pieces})`, ferragens: `Ferragens (${result.hardware.length})` } as const
  return (
    <div className="space-y-3">
      <p className="rounded-xl bg-wood-pale p-3 text-sm font-semibold text-wood dark:bg-wood/20 dark:text-wood-light">Projeto PRELIMINAR — medidas, peças e ferragens dependem da validação técnica no local antes de qualquer produção.</p>
      <Issues result={result} />
      <div role="tablist" className="flex gap-1 overflow-x-auto">
        {(Object.keys(tabs) as (keyof typeof tabs)[]).map((k) => <button key={k} role="tab" aria-selected={tab === k} onClick={() => setTab(k)} className={`chip ${tab === k ? 'chip-active' : ''}`}>{tabs[k]}</button>)}
      </div>
      {tab === '3d' && (result.components.length ? <Suspense fallback={<p className="muted">Carregando 3D…</p>}><Viewer3D result={result} /></Suspense> : <p className="muted">Sem peças para mostrar.</p>)}
      {tab === '2d' && <Elevation2D result={result} />}
      {tab === 'pecas' && (
        <div className="overflow-x-auto">
          <table className="w-full min-w-[640px] text-sm">
            <thead><tr className="text-left text-xs uppercase muted"><th className="p-2">Cód.</th><th className="p-2">Peça</th><th className="p-2">Mód.</th><th className="p-2 text-right">Compr.</th><th className="p-2 text-right">Larg.</th><th className="p-2 text-right">Esp.</th><th className="p-2 text-right">Qtd.</th><th className="p-2">Uso</th><th className="p-2">Fita</th><th className="p-2">Veio</th></tr></thead>
            <tbody>{result.components.map((c) => (
              <tr key={c.code} className="border-t border-black/5 dark:border-white/10"><td className="p-2 font-mono">{c.code}</td><td className="p-2">{c.name}</td><td className="p-2">{c.module}</td><td className="p-2 text-right tabular-nums">{c.length_mm}</td><td className="p-2 text-right tabular-nums">{c.width_mm}</td><td className="p-2 text-right tabular-nums">{c.thickness_mm}</td><td className="p-2 text-right tabular-nums">{c.quantity}</td><td className="p-2">{USAGE[c.usage] ?? c.usage}</td><td className="p-2">{band(c.edge_banding)}</td><td className="p-2">{c.grain === 'length' ? 'no comprimento' : '—'}</td></tr>
            ))}</tbody>
          </table>
          <div className="mt-3 grid gap-2 text-sm sm:grid-cols-2">
            <div><b>Área por uso (m²)</b><ul>{Object.entries(result.totals.area_m2).map(([k, v]) => { const [u, t] = k.split(/_(?=\d+$)/); return <li key={k}>{USAGE[u] ?? u} {t} mm: {v.toLocaleString('pt-BR')}</li> })}</ul></div>
            <div><b>Fita de borda (m)</b><ul>{Object.entries(result.totals.edge_m).map(([k, v]) => <li key={k}>{Number(k).toLocaleString('pt-BR')} mm: {v.toLocaleString('pt-BR')}</li>)}</ul></div>
          </div>
          <p className="mt-2 text-xs muted">Medidas finais em mm (comprimento no sentido do veio quando o padrão tem veio). Sem perda de corte: o plano de corte é a fase 3.</p>
        </div>
      )}
      {tab === 'ferragens' && (
        <ul className="divide-y divide-black/5 text-sm dark:divide-white/10">{result.hardware.map((h, i) => (
          <li key={i} className="py-2"><div className="flex justify-between gap-2"><b>{h.name}</b><span className="tabular-nums">{h.quantity}</span></div><p className="text-xs muted">{h.rules.join(' · ')}</p></li>
        ))}</ul>
      )}
    </div>
  )
}

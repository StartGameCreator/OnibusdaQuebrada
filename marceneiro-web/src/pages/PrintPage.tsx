import { useEffect, useState } from 'react'
import { useParams } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import QRCode from 'qrcode'
import { api } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { brl } from '@/lib'
import { SheetSvg } from '@/components/SheetSvg'
import { Elevation2D } from '@/components/Elevation2D'
import { LoginHint } from '@/components/Bits'
import type { AssemblyView, BomView, DigitalContent, LabelsView, PlanView } from '@/types'

/**
 * Páginas de impressão (fase 3): manual, etiquetas com QR, plano de corte e lista de materiais.
 * O PDF é gerado pelo navegador ("Imprimir → Salvar como PDF"). Tudo que não estiver liberado sai com a marca PRELIMINAR.
 */
export function PrintPage() {
  const { w, pid, kind } = useParams()
  const token = useAuthStore((s) => s.token)
  const base = `/marceneiro/painel/${w}/projetos/${pid}`
  const path = { manual: 'montagem', etiquetas: 'etiquetas', plano: 'plano-corte', materiais: 'lista-materiais' }[kind ?? ''] ?? 'montagem'
  const r = useQuery({ queryKey: ['mcq-print', base, path], queryFn: () => api<{ data: unknown }>(`${base}/${path}`), enabled: !!token })
  const proj = useQuery({ queryKey: ['mcq-print-proj', base], queryFn: () => api<{ data: { code: string; title: string; is_preliminary: boolean; version: { number: number } | null; workshop: { trade_name: string } | null } }>(base), enabled: !!token })
  useEffect(() => { document.documentElement.classList.remove('dark') }, [])
  if (!token) return <div className="p-8"><LoginHint /></div>
  if (r.error) return <p className="p-8 text-alert">{(r.error as Error).message}</p>
  if (!r.data || !proj.data) return <p className="p-8">Carregando…</p>
  const p = proj.data.data
  const title = { manual: 'Manual de montagem', etiquetas: 'Etiquetas das peças', plano: 'Plano de corte', materiais: 'Lista de materiais' }[kind ?? 'manual']
  const plan = kind === 'plano' ? (r.data.data as PlanView | null) : null
  const labels = kind === 'etiquetas' ? (r.data.data as LabelsView) : null
  const prelim = p.is_preliminary || (plan && plan.status !== 'final') || (labels && !labels.released)
  return (
    <div className="mx-auto max-w-[190mm] bg-white p-6 text-ink print:p-0">
      <style>{`@page { size: A4; margin: 12mm } @media print { .no-print { display: none !important } body { background: white } }`}</style>
      <div className="no-print mb-4 flex gap-2"><button onClick={() => window.print()} className="btn-primary">Imprimir / salvar PDF</button><button onClick={() => window.close()} className="btn-ghost">Fechar</button></div>
      <header className="mb-4 flex items-start justify-between border-b-2 border-ink pb-2">
        <div><p className="text-xs uppercase tracking-widest">{p.workshop?.trade_name}</p><h1 className="text-2xl font-black">{title}</h1><p className="text-sm">{p.title} · {p.code} · versão {p.version?.number}</p></div>
        {prelim ? <span className="rounded border-2 border-alert px-2 py-1 text-sm font-black text-alert">PRELIMINAR — NÃO PRODUZIR</span> : <span className="rounded border-2 border-ok px-2 py-1 text-sm font-black text-ok">LIBERADO</span>}
      </header>
      {kind === 'manual' && <Manual a={r.data.data as AssemblyView} />}
      {kind === 'plano' && (plan ? <PlanPrint plan={plan} /> : <p>Sem plano de corte.</p>)}
      {kind === 'materiais' && <BomPrint b={r.data.data as BomView} />}
      {kind === 'etiquetas' && labels && <Labels l={labels} />}
      <footer className="mt-6 border-t pt-2 text-[10px]">Gerado em {new Date().toLocaleString('pt-BR')} · Marceneiros da Quebrada · medidas em mm</footer>
    </div>
  )
}

/** Impressão do projeto digital comprado (o pacote congelado na publicação). */
export function DigitalPrintPage() {
  const { oid, kind } = useParams()
  const token = useAuthStore((s) => s.token)
  const r = useQuery({ queryKey: ['mcq-digital', oid], queryFn: () => api<{ data: DigitalContent }>(`/marceneiro/meus-projetos-digitais/${oid}`), enabled: !!token })
  useEffect(() => { document.documentElement.classList.remove('dark') }, [])
  if (!token) return <div className="p-8"><LoginHint /></div>
  if (r.error) return <p className="p-8 text-alert">{(r.error as Error).message}</p>
  const c = r.data?.data
  if (!c) return <p className="p-8">Carregando…</p>
  const pkg = c.package
  const title = { manual: 'Manual de montagem', plano: 'Plano de corte', materiais: 'Lista de materiais' }[kind ?? 'manual'] ?? 'Manual de montagem'
  return (
    <div className="mx-auto max-w-[190mm] bg-white p-6 text-ink print:p-0">
      <style>{`@page { size: A4; margin: 12mm } @media print { .no-print { display: none !important } body { background: white } }`}</style>
      <div className="no-print mb-4 flex gap-2"><button onClick={() => window.print()} className="btn-primary">Imprimir / salvar PDF</button><button onClick={() => window.close()} className="btn-ghost">Fechar</button></div>
      <header className="mb-4 border-b-2 border-ink pb-2">
        <p className="text-xs uppercase tracking-widest">{c.product.workshop?.trade_name} · projeto digital</p><h1 className="text-2xl font-black">{title}</h1>
        <p className="text-sm">{c.product.title} · versão {pkg?.version.number} · licença {c.license.kind} para {c.license.licensee} ({c.license.order})</p>
      </header>
      {!pkg && <p>Este projeto traz só arquivos para baixar.</p>}
      {pkg && kind === 'manual' && <Manual a={{ ...pkg.assembly, result: pkg.result, project: { code: c.order.code, title: c.product.title, version: pkg.version.number, preliminary: false } }} />}
      {pkg && kind === 'plano' && (pkg.plan ? <PlanPrint plan={pkg.plan} /> : <p>Sem plano de corte.</p>)}
      {pkg && kind === 'materiais' && <BomPrint b={{ lines: pkg.bom.lines.map((l) => ({ ...l, total_cents: null })), known_total_cents: 0, missing_prices: [], complete: false, note: pkg.bom.note, plan: null }} noCost />}
      <footer className="mt-6 border-t pt-2 text-[10px]">Uso conforme a licença {c.license.kind}{c.license.terms ? ` — ${c.license.terms}` : ''}. Gerado em {new Date().toLocaleString('pt-BR')} · Marceneiros da Quebrada · medidas em mm</footer>
    </div>
  )
}

function Manual({ a }: { a: AssemblyView }) {
  return (
    <>
      {a.result && <div className="mb-4 w-2/3"><Elevation2D result={a.result} /></div>}
      {a.safety.map((s) => <p key={s} className="mb-2 rounded border border-amber-500 p-2 text-sm">⚠ {s}</p>)}
      {a.result && <><h2 className="mt-4 text-lg font-black">Peças</h2>
        <table className="w-full text-xs"><thead><tr className="text-left"><th>Cód.</th><th>Peça</th><th>Mód.</th><th className="text-right">Medidas (mm)</th><th className="text-right">Qtd.</th></tr></thead>
          <tbody>{a.result.components.map((c) => <tr key={c.code} className="border-t"><td>{c.code}</td><td>{c.name}</td><td>{c.module}</td><td className="text-right">{c.length_mm} × {c.width_mm} × {c.thickness_mm}</td><td className="text-right">{c.quantity}</td></tr>)}</tbody></table>
        <h2 className="mt-4 text-lg font-black">Ferragens</h2>
        <ul className="text-xs">{a.result.hardware.map((h, i) => <li key={i}>{h.quantity} × {h.name}</li>)}</ul></>}
      <h2 className="mt-4 text-lg font-black">Passo a passo</h2>
      <ol className="space-y-3">{a.steps.map((s) => (
        <li key={s.number} className="break-inside-avoid border-l-4 border-wood pl-3 text-sm"><b>{s.number}. {s.title}</b> <span className="text-xs">({s.module_label})</span><p>{s.description}</p>
          {s.component_codes.length > 0 && <p className="text-xs"><b>Peças:</b> {s.component_codes.join(', ')}</p>}
          {s.hardware.length > 0 && <p className="text-xs"><b>Ferragens:</b> {s.hardware.map((h) => `${h.quantity} × ${h.name}`).join('; ')}</p>}
          {s.tools.length > 0 && <p className="text-xs"><b>Ferramentas:</b> {s.tools.join('; ')}</p>}</li>
      ))}</ol>
    </>
  )
}

function PlanPrint({ plan }: { plan: PlanView }) {
  return (
    <>
      <p className="mb-2 text-sm">{plan.sheets_count} chapa(s) nova(s) · aproveitamento {plan.utilization.toLocaleString('pt-BR')}% · {plan.algorithm} · serra {plan.kerf_mm} mm · refilo {plan.trim_mm} mm</p>
      {plan.sheets.map((s) => (
        <section key={s.index} className="mb-6 break-inside-avoid">
          <h2 className="font-black">{s.offcut_id ? `Retalho #${s.offcut_id}` : `Chapa ${s.index}`} — {s.material} ({s.length_mm} × {s.width_mm})</h2>
          <SheetSvg sheet={s} showCuts={plan.algorithm === 'guillotine'} />
          <table className="mt-1 w-full text-[10px]"><tbody>{s.pieces.map((p) => <tr key={p.code} className="border-t"><td>{p.code}</td><td>{p.rotated ? `${p.width} × ${p.length} (girada)` : `${p.length} × ${p.width}`}</td><td>x {p.x} · y {p.y}</td></tr>)}</tbody></table>
          {s.cuts.length > 0 && <p className="mt-1 text-[10px]"><b>Sequência:</b> {s.cuts.map((c, i) => `${i + 1}) ${c.kind === 'refilo' ? 'refilo' : 'corte'} ${c.dir === 'x' ? 'transversal em x' : 'longitudinal em y'} = ${c.pos}`).join(' · ')}</p>}
        </section>
      ))}
    </>
  )
}

function BomPrint({ b, noCost = false }: { b: BomView; noCost?: boolean }) {
  return (
    <table className="w-full text-sm"><thead><tr className="text-left"><th>Item</th><th className="text-right">Qtd.</th>{!noCost && <th className="text-right">Custo</th>}</tr></thead>
      <tbody>{b.lines.map((l, i) => <tr key={i} className="border-t"><td>{l.name}</td><td className="text-right">{l.quantity.toLocaleString('pt-BR')} {l.unit}</td>{!noCost && <td className="text-right">{l.total_cents != null ? brl(l.total_cents) : '—'}</td>}</tr>)}</tbody>
      {noCost ? <caption className="caption-bottom pt-2 text-left text-xs">{b.note}</caption> : <tfoot><tr className="border-t-2 font-black"><td>Custo de material conhecido</td><td /><td className="text-right">{brl(b.known_total_cents)}</td></tr></tfoot>}</table>
  )
}

function Qr({ text }: { text: string }) {
  const [svg, setSvg] = useState('')
  useEffect(() => { QRCode.toString(text, { type: 'svg', margin: 0, errorCorrectionLevel: 'M' }).then(setSvg).catch(() => setSvg('')) }, [text])
  return <span className="block size-[22mm]" aria-hidden dangerouslySetInnerHTML={{ __html: svg }} />
}

function Labels({ l }: { l: LabelsView }) {
  const edges = (e: Record<string, number>) => ['l1', 'l2', 'w1', 'w2'].map((k) => (e[k] ? '■' : '□')).join('')
  return (
    <div className="grid grid-cols-2 gap-[3mm]">{l.labels.map((x) => (
      <div key={x.piece} className="flex break-inside-avoid gap-2 border border-ink p-[2mm] text-[9pt] leading-tight" style={{ height: '34mm' }}>
        <Qr text={x.qr} />
        <div className="min-w-0 flex-1"><p className="text-[12pt] font-black">{x.code} <span className="text-[8pt] font-normal">{x.i}/{x.of}</span></p>
          <p className="truncate font-semibold">{x.name} · mód. {x.module}</p><p>{x.length_mm} × {x.width_mm} × {x.thickness_mm} mm</p>
          <p className="truncate">{x.material} · chapa {x.sheet}</p><p>Fita C1C2L1L2 {edges(x.edges)}{x.grain === 'length' ? ' · veio ↕' : ''}</p>
          <p className="text-[7pt]">{l.project.code} v{l.project.version}{l.released ? '' : ' · PRELIMINAR'}</p></div>
      </div>
    ))}</div>
  )
}

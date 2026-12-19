import { useEffect, useMemo, useState } from 'react'
import { useParams, useSearchParams } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { FileSpreadsheet, FileText, Printer } from 'lucide-react'
import { api, apiDownload } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { Box, Empty, ErrorNote, Field, LoginHint } from '@/components/Bits'
import { usePanel } from '@/pages/PanelPages'
import { isoDay } from '@/pages/pcp/common'

type Col = { key: string; label: string; type: 'text' | 'int' | 'num' | 'money' | 'pct' | 'date'; no_total?: boolean }
type Rep = { key: string; title: string; label: string; group: string; from: string | null; to: string | null; columns: Col[]; rows: Record<string, unknown>[]; totals: Record<string, number> | null; notes: string[]; generated_at: string }
type Item = { key: string; label: string; group: string; period: boolean }

/** Mesma formatação do servidor (`Engine/Report::text`). */
export function fmt(v: unknown, t: Col['type']): string {
  if (v === null || v === undefined || v === '') return ''
  const n = Number(v)
  switch (t) {
    case 'money': return (n / 100).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
    case 'pct': return `${n.toLocaleString('pt-BR', { minimumFractionDigits: 1, maximumFractionDigits: 1 })}%`
    case 'num': return n.toLocaleString('pt-BR', { maximumFractionDigits: 3 })
    case 'int': return Math.trunc(n).toLocaleString('pt-BR')
    case 'date': { const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(v)); return m ? `${m[3]}/${m[2]}/${m[1]}` : String(v) }
    default: return String(v)
  }
}
const numeric = (t: Col['type']) => t !== 'text' && t !== 'date'

const PRESETS: [string, () => [string, string]][] = [
  ['Este mês', () => { const d = new Date(); return [isoDay(new Date(d.getFullYear(), d.getMonth(), 1)), isoDay(d)] }],
  ['Mês passado', () => { const d = new Date(); return [isoDay(new Date(d.getFullYear(), d.getMonth() - 1, 1)), isoDay(new Date(d.getFullYear(), d.getMonth(), 0))] }],
  ['Últimos 90 dias', () => { const d = new Date(); return [isoDay(new Date(d.getTime() - 89 * 864e5)), isoDay(d)] }],
  ['Este ano', () => { const d = new Date(); return [isoDay(new Date(d.getFullYear(), 0, 1)), isoDay(d)] }],
]

export function ReportTable({ r }: { r: Rep }) {
  if (!r.rows.length) return <Empty title="Nada neste período." />
  return (
    <div className="overflow-x-auto">
      <table className="w-full min-w-[560px] text-sm [&_td]:px-2 [&_td]:py-1.5 [&_th]:px-2 [&_th]:py-1.5">
        <thead><tr className="border-b border-black/10 text-left text-xs dark:border-white/10">{r.columns.map((c) => <th key={c.key} className={numeric(c.type) ? 'text-right' : ''}>{c.label}{c.type === 'money' ? ' (R$)' : ''}</th>)}</tr></thead>
        <tbody>{r.rows.map((row, i) => <tr key={i} className="border-b border-black/5 dark:border-white/5">{r.columns.map((c) => <td key={c.key} className={numeric(c.type) ? 'text-right tabular-nums' : ''}>{fmt(row[c.key], c.type)}</td>)}</tr>)}</tbody>
        {r.totals && <tfoot><tr className="border-t-2 border-black/20 font-black dark:border-white/20">{r.columns.map((c, i) => <td key={c.key} className={numeric(c.type) ? 'text-right tabular-nums' : ''}>{i === 0 ? 'Total' : c.key in r.totals! ? fmt(r.totals![c.key], c.type) : ''}</td>)}</tr></tfoot>}
      </table>
    </div>
  )
}

/** Relatórios gerenciais (ADR-083, seção 35): escolha, período, tabela e exportação. */
export function PanelReportsErp() {
  const { id } = usePanel()
  const [sp, setSp] = useSearchParams()
  const cat = useQuery({ queryKey: ['mc-reports', id], queryFn: () => api<{ data: Item[] }>(`/marceneiro/painel/${id}/relatorios-erp`) })
  const [def] = useState(() => PRESETS[0][1]())
  const key = sp.get('r') ?? cat.data?.data[0]?.key ?? ''
  const from = sp.get('de') ?? def[0]
  const to = sp.get('ate') ?? def[1]
  const set = (p: Record<string, string>) => setSp({ r: key, de: from, ate: to, ...p }, { replace: true })
  const q = `from=${from}&to=${to}`
  const rep = useQuery({ queryKey: ['mc-report', id, key, from, to], queryFn: () => api<{ data: Rep }>(`/marceneiro/painel/${id}/relatorios-erp/${key}?${q}`), enabled: !!key })
  const [err, setErr] = useState<unknown>(null)
  const groups = useMemo(() => Object.entries((cat.data?.data ?? []).reduce<Record<string, Item[]>>((a, i) => { (a[i.group] ??= []).push(i); return a }, {})), [cat.data])
  const item = cat.data?.data.find((i) => i.key === key)
  const file = (fmtx: 'csv' | 'xlsx') => { setErr(null); apiDownload(`/marceneiro/painel/${id}/relatorios-erp/${key}?${q}&format=${fmtx}`, `${item?.label ?? key} ${from} a ${to}.${fmtx}`).catch(setErr) }
  if (cat.data && !cat.data.data.length) return <Empty title="Seu acesso não inclui relatórios." />
  return (
    <>
      <h2 className="text-xl font-black">Relatórios</h2>
      <ErrorNote error={cat.error} />
      <div className="grid gap-3 lg:grid-cols-[230px_minmax(0,1fr)]">
        <nav aria-label="Relatórios" className="surface max-h-[70vh] overflow-y-auto p-2 lg:sticky lg:top-20">
          <select value={key} onChange={(e) => set({ r: e.target.value })} className="field lg:hidden" aria-label="Relatório">{groups.map(([g, items]) => <optgroup key={g} label={g}>{items.map((i) => <option key={i.key} value={i.key}>{i.label}</option>)}</optgroup>)}</select>
          <div className="hidden lg:block">{groups.map(([g, items]) => <div key={g} className="mb-2"><p className="px-2 pt-1 text-[11px] font-black uppercase tracking-wide opacity-60">{g}</p>
            {items.map((i) => <button key={i.key} type="button" onClick={() => set({ r: i.key })} aria-current={i.key === key} className={`block w-full rounded-lg px-2 py-1 text-left text-sm ${i.key === key ? 'bg-ink font-bold text-paper dark:bg-brand dark:text-ink' : 'hover:bg-black/5 dark:hover:bg-white/10'}`}>{i.label}</button>)}</div>)}</div>
        </nav>
        <div className="min-w-0 space-y-3">
          <div className="flex flex-wrap items-end gap-2">
            {item?.period !== false && <>
              <div className="flex flex-wrap gap-1">{PRESETS.map(([l, f]) => { const [a, b] = f(); return <button key={l} type="button" onClick={() => set({ de: a, ate: b })} className={`chip ${from === a && to === b ? 'chip-active' : ''}`}>{l}</button> })}</div>
              <Field label="De" className="min-w-0"><input type="date" value={from} max={to} onChange={(e) => e.target.value && set({ de: e.target.value })} className="field" /></Field>
              <Field label="Até" className="min-w-0"><input type="date" value={to} min={from} onChange={(e) => e.target.value && set({ ate: e.target.value })} className="field" /></Field></>}
            <div className="ml-auto flex flex-wrap gap-1">
              <button type="button" onClick={() => file('xlsx')} disabled={!rep.data} className="chip"><FileSpreadsheet size={14} /> Excel</button>
              <button type="button" onClick={() => file('csv')} disabled={!rep.data} className="chip"><FileText size={14} /> CSV</button>
              <a href={`/imprimir-relatorio/${id}/${key}?${q}`} target="_blank" rel="noreferrer" className={`chip ${rep.data ? '' : 'pointer-events-none opacity-50'}`}><Printer size={14} /> PDF / imprimir</a>
            </div>
          </div>
          <ErrorNote error={rep.error ?? err} />
          {rep.isLoading && <p className="text-sm opacity-70">Montando o relatório…</p>}
          {rep.data && <Box className="space-y-2">
            <h3 className="font-black">{rep.data.data.title}</h3>
            <ReportTable r={rep.data.data} />
            {rep.data.data.notes.map((n) => <p key={n} className="text-xs opacity-70">{n}</p>)}
          </Box>}
        </div>
      </div>
    </>
  )
}

/** Página limpa para imprimir ou salvar em PDF pelo navegador. */
export function ReportPrintPage() {
  const { w, key } = useParams()
  const [sp] = useSearchParams()
  const token = useAuthStore((s) => s.token)
  const r = useQuery({ queryKey: ['mc-report-print', w, key, sp.toString()], queryFn: () => api<{ data: Rep }>(`/marceneiro/painel/${w}/relatorios-erp/${key}?from=${sp.get('from')}&to=${sp.get('to')}`), enabled: !!token })
  const panel = useQuery({ queryKey: ['mc-report-ws', w], queryFn: () => api<{ data: { trade_name: string } }>(`/marceneiro/painel/${w}`), enabled: !!token })
  useEffect(() => { document.documentElement.classList.remove('dark') }, [])
  if (!token) return <div className="p-8"><LoginHint /></div>
  if (r.error) return <p className="p-8 text-alert">{(r.error as Error).message}</p>
  if (!r.data) return <p className="p-8">Carregando…</p>
  const d = r.data.data
  return (
    <div className="mx-auto max-w-[277mm] bg-white p-6 text-ink print:p-0">
      <style>{`@page { size: A4 landscape; margin: 10mm } @media print { .no-print { display: none !important } body { background: white } tr { break-inside: avoid } thead { display: table-header-group } }`}</style>
      <div className="no-print mb-4 flex gap-2"><button onClick={() => window.print()} className="btn-primary">Imprimir / salvar PDF</button><button onClick={() => window.close()} className="btn-ghost">Fechar</button></div>
      <header className="mb-3 border-b border-black/20 pb-2">
        <p className="text-xs uppercase tracking-wide">{panel.data?.data.trade_name}</p>
        <h1 className="text-xl font-black">{d.title}</h1>
        <p className="text-xs">Gerado em {new Date(d.generated_at).toLocaleString('pt-BR')}</p>
      </header>
      <ReportTable r={d} />
      <footer className="mt-3 space-y-1 text-xs">{d.notes.map((n) => <p key={n}>{n}</p>)}<p>Relatório gerencial, sem valor fiscal.</p></footer>
    </div>
  )
}

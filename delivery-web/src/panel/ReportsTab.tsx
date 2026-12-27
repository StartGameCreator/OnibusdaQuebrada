import { useState } from 'react'
import { useMutation, useQuery } from '@tanstack/react-query'
import { Download } from 'lucide-react'
import { API_URL, api } from '@/services/api'
import { brl, pct } from '@/services/format'
import type { Managed, Report } from '@/services/types'
import { useAuthStore } from '@/stores/authStore'
import { ErrorNote, Spinner } from '@/components/Ui'
import { base } from './shared'

const PERIODS: [string, string][] = [['today', 'Hoje'], ['week', '7 dias'], ['month', '30 dias'], ['year', '12 meses']]
const FILES: [string, string][] = [['orders', 'Pedidos'], ['products', 'Produtos'], ['payments', 'Pagamentos']]

export function ReportsTab({ s }: { s: Managed }) {
  const [period, setPeriod] = useState('month')
  const url = `${base(s.id)}/relatorios`
  const r = useQuery({ queryKey: ['report', String(s.id), period], queryFn: () => api<{ data: Report }>(`${url}?period=${period}`) })
  const down = useMutation({ mutationFn: async (what: string) => { const res = await fetch(`${API_URL}${url}/${what}.csv?period=${period}`, { headers: { Authorization: `Bearer ${useAuthStore.getState().token}` } }); if (!res.ok) throw new Error('Não foi possível baixar a planilha.'); const a = Object.assign(document.createElement('a'), { href: URL.createObjectURL(await res.blob()), download: `${s.slug}-${what}.csv` }); a.click(); setTimeout(() => URL.revokeObjectURL(a.href), 10_000) } })
  return <div className="space-y-5"><div className="flex flex-wrap items-center gap-2">{PERIODS.map(([k, l]) => <button key={k} type="button" aria-pressed={period === k} onClick={() => setPeriod(k)} className={`chip ${period === k ? 'chip-active' : ''}`}>{l}</button>)}</div>{r.isLoading ? <Spinner /> : r.error ? <ErrorNote error={r.error} /> : <ReportView d={r.data!.data} />}
    <section className="surface p-5"><h2 className="display text-xl">Baixar planilhas</h2><p className="text-sm text-muted">Abrem no Excel e no Google Planilhas, com o período escolhido acima.</p><div className="mt-3 flex flex-wrap gap-2">{FILES.map(([k, l]) => <button key={k} type="button" disabled={down.isPending} onClick={() => down.mutate(k)} className="btn-line btn-sm"><Download className="size-4" aria-hidden />{l}</button>)}</div>{down.error && <div className="mt-3"><ErrorNote error={down.error} /></div>}</section></div>
}

const Bars = ({ rows }: { rows: { name: string; value: number; label: string }[] }) => { const max = Math.max(1, ...rows.map((r) => r.value)); return <ul className="mt-3 space-y-2.5 text-sm">{rows.map((r) => <li key={r.name}><span className="flex justify-between gap-3"><span className="truncate">{r.name}</span><b className="shrink-0">{r.label}</b></span><span className="mt-1 block h-2 rounded-full bg-black/5"><span className="block h-2 rounded-full bg-ink" style={{ width: `${Math.max(2, (r.value / max) * 100)}%` }} /></span></li>)}</ul> }

function ReportView({ d }: { d: Report }) {
  const t = d.totals
  const v = d.visits
  const box = (l: string, x: string, sub?: string) => <div key={l} className="surface p-4"><dt className="text-sm text-muted">{l}</dt><dd className="text-2xl font-black">{x}</dd>{sub && <dd className="text-xs text-muted">{sub}</dd>}</div>
  const max = Math.max(1, ...d.series.map((x) => x.sales_cents))
  const peak = Math.max(1, ...d.by_hour)
  const card = 'surface p-5'
  return (
    <><dl className="grid grid-cols-2 gap-3 lg:grid-cols-4">{box('Vendas', brl(t.sales_cents), `${t.delivered.toLocaleString('pt-BR')} de ${t.orders.toLocaleString('pt-BR')} pedidos concluídos`)}{box('Valor médio', brl(t.ticket_cents))}{box('Cancelados', pct(t.cancel_bp), `${t.cancelled} pedidos`)}{box('Clientes', d.customers.total.toLocaleString('pt-BR'), `${d.customers.returning} voltaram`)}</dl>
      {d.series.length > 1 && <section className={card}><h2 className="display text-xl">Vendas por dia</h2><div className="mt-4 flex h-40 items-end gap-[2px]" role="img" aria-label={`Maior dia: ${brl(max === 1 ? 0 : max)}`}>{d.series.map((x) => <div key={x.day} title={`${x.day.split('-').reverse().join('/')}: ${brl(x.sales_cents)}, ${x.orders} pedidos`} className="min-w-px flex-1 rounded-t bg-ink hover:bg-brand-strong" style={{ height: `${x.sales_cents ? Math.max(3, (x.sales_cents / max) * 100) : 0}%` }} />)}</div><div className="mt-1 flex justify-between border-t border-line pt-1 text-xs text-muted"><span>{d.series[0]!.day.split('-').reverse().slice(0, 2).join('/')}</span><span>{d.series[d.series.length - 1]!.day.split('-').reverse().slice(0, 2).join('/')}</span></div></section>}
      <div className="grid gap-5 lg:grid-cols-2"><section className={card}><h2 className="display text-xl">Mais vendidos</h2>{d.products.length ? <Bars rows={d.products.slice(0, 10).map((p) => ({ name: p.name, value: p.qty, label: `${p.qty} · ${brl(p.cents)}` }))} /> : <p className="mt-2 text-sm text-muted">Sem vendas no período.</p>}</section>
        <section className={card}><h2 className="display text-xl">Como pagaram</h2>{d.by_method.length ? <Bars rows={d.by_method.map((m) => ({ name: m.label, value: m.cents, label: brl(m.cents) }))} /> : <p className="mt-2 text-sm text-muted">Sem vendas no período.</p>}</section>
        <section className={card}><h2 className="display text-xl">Horário dos pedidos</h2><div className="mt-4 flex h-24 items-end gap-[2px]" role="img" aria-label="Pedidos por hora do dia">{d.by_hour.map((n, h) => <div key={h} title={`${h}h: ${n} pedidos`} className="flex-1 rounded-t bg-ink" style={{ height: `${n ? Math.max(4, (n / peak) * 100) : 0}%` }} />)}</div><div className="mt-1 flex justify-between border-t border-line pt-1 text-xs text-muted"><span>0h</span><span>6h</span><span>12h</span><span>18h</span><span>23h</span></div></section>
        <section className={card}><h2 className="display text-xl">Bairros</h2>{d.by_area.length ? <Bars rows={d.by_area.slice(0, 8).map((a) => ({ name: a.name, value: a.count, label: String(a.count) }))} /> : <p className="mt-2 text-sm text-muted">Sem entregas no período.</p>}</section>
        <section className={card}><h2 className="display text-xl">Tempo</h2><dl className="mt-3 space-y-2 text-sm">{([['Preparo médio', d.times.prep_min == null ? '–' : `${Math.round(d.times.prep_min)} min`], ['Do pedido à entrega', d.times.total_min == null ? '–' : `${Math.round(d.times.total_min)} min`], ['Depois da previsão', pct(d.times.late_bp)]] as const).map(([l, x]) => <div key={l} className="flex justify-between"><dt>{l}</dt><dd className="font-bold">{x}</dd></div>)}</dl></section>
        <section className={card}><h2 className="display text-xl">Visitas</h2><dl className="mt-3 space-y-2 text-sm">{([['Viram a loja', v.views.toLocaleString('pt-BR')], ['Abriram a sacola', v.carts.toLocaleString('pt-BR')], ['Tocaram no WhatsApp', v.whatsapp.toLocaleString('pt-BR')], ['Visitas que viraram pedido', pct(v.conversion_bp)]] as const).map(([l, x]) => <div key={l} className="flex justify-between"><dt>{l}</dt><dd className="font-bold">{x}</dd></div>)}</dl></section></div></>
  )
}

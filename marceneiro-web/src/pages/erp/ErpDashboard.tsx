import { useMemo, useState } from 'react'
import { Link } from 'react-router'
import { useMutation, useQuery } from '@tanstack/react-query'
import { AlertTriangle, ArrowDownRight, ArrowUpRight, Download, Minus, Printer } from 'lucide-react'
import { api, apiDownload } from '@/services/api'
import { brl, can } from '@/lib'
import { Box, Empty, ErrorNote } from '@/components/Bits'
import { usePanel } from '@/pages/PanelPages'
import { HBars, RevenueChart, VizStyle, brlShort } from './Charts'

type Pt = { day: string; cents: number }
export interface ErpMeta {
  modules: string[]; module_labels: Record<string, string>; channels: Record<string, string>; permission_groups: Record<string, Record<string, string>>
  roles: Record<string, string>; role_permissions: Record<string, string[]>; branches: { id: number; name: string; code: string; is_main: boolean }[]
}
interface Dash {
  period: { from: string; to: string; previous: { from: string; to: string } }
  sales: { revenue_cents: number; revenue_change: number | null; count: number; count_change: number | null; ticket_cents: number | null; ticket_change: number | null
    today_cents: number; month_cents: number; by_channel: { channel: string; label: string; count: number; cents: number }[]; series: Pt[]; previous_series: Pt[] }
  quotes: { pending: number; sent: number; approved: number; conversion: number | null }
  production: { by_stage: { stage: string; label: string; count: number }[]; open: number; late_count: number; late: { id: number; code: string; stage: string; due_on: string | null; project: string | null }[]
    projects_in_progress: number; team: { user_id: number; name: string; finished: number }[] }
  stock: { critical_items: number; sheets_consumed: number; utilization_avg: number | null; waste_m2: number; plans: number; offcuts_available: number }
  agenda: { assemblies_7d: number; technical_7d: number }
  not_available_yet: Record<string, string>
  profit?: { revenue_cents: number; cost_cents: number; gross_cents: number; margin_pct: number | null; markup_pct: number | null; contribution: { cents: number; pct: number | null }; orders_with_cost: number; orders: number; note: string }
  finance?: { receivable_open_cents: number; receivable_overdue_cents: number; payable_open_cents: number; payable_overdue_cents: number; realized_balance_cents: number }
}

const iso = (d: Date) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
const PRESETS: [string, string, () => [string, string]][] = [
  ['hoje', 'Hoje', () => { const t = iso(new Date()); return [t, t] }],
  ['7d', '7 dias', () => { const d = new Date(); d.setDate(d.getDate() - 6); return [iso(d), iso(new Date())] }],
  ['mes', 'Este mês', () => { const d = new Date(); return [iso(new Date(d.getFullYear(), d.getMonth(), 1)), iso(d)] }],
  ['30d', '30 dias', () => { const d = new Date(); d.setDate(d.getDate() - 29); return [iso(d), iso(new Date())] }],
  ['90d', '90 dias', () => { const d = new Date(); d.setDate(d.getDate() - 89); return [iso(d), iso(new Date())] }],
  ['ano', 'Este ano', () => { const d = new Date(); return [iso(new Date(d.getFullYear(), 0, 1)), iso(d)] }],
]
const pct = (v: number | null | undefined) => (v === null || v === undefined ? '—' : `${v.toLocaleString('pt-BR', { maximumFractionDigits: 1 })}%`)
const br = (s: string) => s.split('-').reverse().join('/')

/** Variação vs período anterior: seta + texto (nunca só cor). */
function Delta({ v, upIsGood = true }: { v: number | null; upIsGood?: boolean }) {
  if (v === null) return <span className="text-xs muted">sem base anterior</span>
  const Icon = v > 0 ? ArrowUpRight : v < 0 ? ArrowDownRight : Minus
  const good = v === 0 ? null : (v > 0) === upIsGood
  return <span className={`inline-flex items-center gap-0.5 text-xs font-semibold ${good === null ? 'muted' : good ? 'text-ok' : 'text-alert'}`}><Icon size={14} aria-hidden />{v > 0 ? '+' : ''}{pct(v)} <span className="font-normal muted">vs anterior</span></span>
}

function Tile({ label, value, delta, to, warn }: { label: string; value: string; delta?: number | null; to?: string; warn?: boolean }) {
  const body = <><p className="text-sm muted">{label}</p><p className="mt-1 flex items-center gap-1.5 text-2xl font-black">{warn && <AlertTriangle size={18} className="text-alert" aria-label="Atenção" />}{value}</p>{delta !== undefined && <Delta v={delta} />}</>
  return to ? <Link to={to} className="surface block p-4 hover:-translate-y-0.5">{body}</Link> : <div className="surface p-4">{body}</div>
}

/** Painel executivo (ERP Fase 1): números reais do banco, filtrados por período, canal e filial. */
export function ErpDashboard() {
  const { id, perms, w } = usePanel()
  const [preset, setPreset] = useState('mes')
  const [range, setRange] = useState<[string, string]>(() => PRESETS[2][2]())
  const [channel, setChannel] = useState('')
  const [branch, setBranch] = useState('')
  const [table, setTable] = useState(false)
  const qs = useMemo(() => new URLSearchParams({ from: range[0], to: range[1], ...(channel ? { channel } : {}), ...(branch ? { branch_id: branch } : {}) }).toString(), [range, channel, branch])
  const meta = useQuery({ queryKey: ['mc-erp-meta', id], queryFn: () => api<{ data: ErpMeta }>(`/marceneiro/painel/${id}/erp/meta`) })
  const q = useQuery({ queryKey: ['mc-erp-dash', id, qs], queryFn: () => api<{ data: Dash }>(`/marceneiro/painel/${id}/erp/indicadores?${qs}`), placeholderData: (p) => p })
  const csv = useMutation({ mutationFn: () => apiDownload(`/marceneiro/painel/${id}/erp/indicadores?${qs}&format=csv`, `indicadores_${range[0]}_${range[1]}.csv`) })
  if (!can(perms, 'dashboard.view')) return <Empty title="Seu acesso não inclui o painel executivo." />
  const d = q.data?.data
  const branches = meta.data?.data.branches ?? []
  return (
    <>
      <VizStyle />
      <div className="flex flex-wrap items-end gap-2 print:hidden">
        <div role="group" aria-label="Período" className="flex flex-wrap gap-1">
          {PRESETS.map(([k, l, f]) => <button key={k} type="button" aria-pressed={preset === k} onClick={() => { setPreset(k); setRange(f()) }} className={`chip min-h-10 ${preset === k ? 'bg-ink text-paper dark:bg-brand dark:text-ink' : ''}`}>{l}</button>)}
        </div>
        <label className="text-xs muted">De<input type="date" value={range[0]} max={range[1]} onChange={(e) => { setPreset(''); setRange([e.target.value, range[1]]) }} className="field mt-0.5 min-h-10 w-auto py-1" /></label>
        <label className="text-xs muted">Até<input type="date" value={range[1]} min={range[0]} onChange={(e) => { setPreset(''); setRange([range[0], e.target.value]) }} className="field mt-0.5 min-h-10 w-auto py-1" /></label>
        <select aria-label="Canal de venda" value={channel} onChange={(e) => setChannel(e.target.value)} className="field min-h-10 w-auto py-1">
          <option value="">Todos os canais</option>{Object.entries(meta.data?.data.channels ?? {}).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
        </select>
        {branches.length > 1 && <select aria-label="Filial" value={branch} onChange={(e) => setBranch(e.target.value)} className="field min-h-10 w-auto py-1">
          <option value="">Todas as filiais</option>{branches.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
        </select>}
        <div className="ml-auto flex gap-2">
          <button type="button" onClick={() => csv.mutate()} disabled={csv.isPending || !d} className="btn-ghost min-h-10 text-sm"><Download size={16} /> Planilha</button>
          <button type="button" onClick={() => window.print()} disabled={!d} className="btn-ghost min-h-10 text-sm"><Printer size={16} /> Imprimir</button>
        </div>
      </div>
      <ErrorNote error={q.error ?? csv.error} />
      {!d ? <p className="py-10 text-center muted">Carregando indicadores…</p> : (
        <div className={`space-y-5 ${q.isFetching ? 'opacity-70' : ''}`}>
          <p className="text-sm muted">{w.trade_name} · {br(d.period.from)} a {br(d.period.to)} · comparado com {br(d.period.previous.from)} a {br(d.period.previous.to)}</p>

          <section aria-label="Vendas" className="grid grid-cols-2 gap-3 md:grid-cols-4">
            <div className="surface col-span-2 p-4">
              <p className="text-sm muted">Faturamento no período</p>
              <p className="mt-1 text-5xl font-black">{brl(d.sales.revenue_cents)}</p>
              <Delta v={d.sales.revenue_change} />
              <p className="mt-2 text-xs muted">Hoje {brl(d.sales.today_cents)} · Mês atual {brl(d.sales.month_cents)}</p>
            </div>
            <Tile label="Vendas fechadas" value={d.sales.count.toLocaleString('pt-BR')} delta={d.sales.count_change} to={`/painel/${id}/vendas`} />
            <Tile label="Ticket médio" value={d.sales.ticket_cents === null ? '—' : brl(d.sales.ticket_cents)} delta={d.sales.ticket_change} />
            <Tile label="Orçamentos aguardando" value={String(d.quotes.pending)} to={`/painel/${id}/vendas`} />
            <Tile label="Conversão de orçamentos" value={pct(d.quotes.conversion)} />
            <Tile label="Produção em aberto" value={String(d.production.open)} to={`/painel/${id}/producao`} />
            <Tile label="Ordens atrasadas" value={String(d.production.late_count)} warn={d.production.late_count > 0} to={`/painel/${id}/producao`} />
          </section>

          <Box>
            <div className="flex flex-wrap items-center gap-2"><h2 className="text-lg font-black">Faturamento por dia</h2>
              <button type="button" onClick={() => setTable(!table)} className="btn-ghost ml-auto min-h-9 text-sm print:hidden" aria-pressed={table}>{table ? 'Ver gráfico' : 'Ver tabela'}</button></div>
            <div className="mt-3">{table ? (
              <div className="max-h-80 overflow-y-auto"><table className="w-full text-sm"><thead><tr className="text-left muted"><th className="py-1">Dia</th><th className="text-right">Faturamento</th><th className="text-right">Período anterior</th></tr></thead>
                <tbody>{d.sales.series.map((p, i) => <tr key={p.day} className="border-t border-black/5 dark:border-white/10"><td className="py-1">{br(p.day)}</td><td className="text-right tabular-nums">{brl(p.cents)}</td><td className="text-right tabular-nums muted">{d.sales.previous_series[i] ? brl(d.sales.previous_series[i].cents) : '—'}</td></tr>)}</tbody></table></div>
            ) : <RevenueChart series={d.sales.series} previous={d.sales.previous_series} />}</div>
          </Box>

          <div className="grid gap-5 lg:grid-cols-2">
            <Box><h2 className="text-lg font-black">Vendas por canal</h2><div className="mt-3">
              <HBars label="Faturamento por canal" format={brlShort} rows={[...d.sales.by_channel].sort((a, b) => b.cents - a.cents).map((c) => ({ key: c.channel, label: `${c.label} (${c.count})`, value: c.cents }))} />
            </div></Box>
            <Box><h2 className="text-lg font-black">Produção por etapa</h2><div className="mt-3">
              <HBars label="Ordens de produção por etapa" format={(v) => v.toLocaleString('pt-BR')} rows={d.production.by_stage.map((s) => ({ key: s.stage, label: s.label, value: s.count }))} />
            </div></Box>
          </div>

          {d.profit && <Box>
            <h2 className="text-lg font-black">Resultado (só gestão)</h2>
            <div className="mt-3 grid grid-cols-2 gap-3 md:grid-cols-4">
              <Tile label="Custo dos pedidos" value={brl(d.profit.cost_cents)} />
              <Tile label="Lucro bruto" value={brl(d.profit.gross_cents)} />
              <Tile label="Margem bruta" value={pct(d.profit.margin_pct)} />
              <Tile label="Margem de contribuição" value={pct(d.profit.contribution.pct)} />
            </div>
            <p className="mt-2 text-xs muted">{d.profit.note} Pedidos com custo conhecido: {d.profit.orders_with_cost} de {d.profit.orders}. Markup: {pct(d.profit.markup_pct)}.</p>
          </Box>}

          {d.finance && <Box>
            <h2 className="text-lg font-black">Financeiro</h2>
            <div className="mt-3 grid grid-cols-2 gap-3 md:grid-cols-4">
              <Tile label="A receber" value={brl(d.finance.receivable_open_cents)} to={`/painel/${id}/financeiro`} />
              <Tile label="Recebíveis vencidos" value={brl(d.finance.receivable_overdue_cents)} warn={d.finance.receivable_overdue_cents > 0} />
              <Tile label="A pagar" value={brl(d.finance.payable_open_cents)} to={`/painel/${id}/financeiro`} />
              <Tile label="Contas vencidas" value={brl(d.finance.payable_overdue_cents)} warn={d.finance.payable_overdue_cents > 0} />
            </div>
            <p className="mt-2 text-sm">Saldo realizado (recebido − pago): <b>{brl(d.finance.realized_balance_cents)}</b></p>
          </Box>}

          <div className="grid gap-5 lg:grid-cols-3">
            <Box><h2 className="text-lg font-black">Estoque e corte</h2><dl className="mt-2 space-y-1 text-sm">
              <div className="flex justify-between"><dt>Itens abaixo do mínimo</dt><dd className={`font-bold ${d.stock.critical_items ? 'text-alert' : ''}`}>{d.stock.critical_items}</dd></div>
              <div className="flex justify-between"><dt>Chapas consumidas</dt><dd className="font-bold">{d.stock.sheets_consumed}</dd></div>
              <div className="flex justify-between"><dt>Aproveitamento médio</dt><dd className="font-bold">{pct(d.stock.utilization_avg)}</dd></div>
              <div className="flex justify-between"><dt>Perda</dt><dd className="font-bold">{d.stock.waste_m2.toLocaleString('pt-BR')} m²</dd></div>
              <div className="flex justify-between"><dt>Retalhos disponíveis</dt><dd className="font-bold">{d.stock.offcuts_available}</dd></div>
            </dl></Box>
            <Box><h2 className="text-lg font-black">Próximos 7 dias</h2><dl className="mt-2 space-y-1 text-sm">
              <div className="flex justify-between"><dt>Montagens</dt><dd className="font-bold">{d.agenda.assemblies_7d}</dd></div>
              <div className="flex justify-between"><dt>Visitas técnicas</dt><dd className="font-bold">{d.agenda.technical_7d}</dd></div>
              <div className="flex justify-between"><dt>Projetos em produção</dt><dd className="font-bold">{d.production.projects_in_progress}</dd></div>
            </dl><Link to={`/painel/${id}/agenda`} className="mt-3 inline-block text-sm font-semibold underline print:hidden">Abrir agenda</Link></Box>
            <Box><h2 className="text-lg font-black">Produtividade</h2>
              {d.production.team.length ? <ul className="mt-2 space-y-1 text-sm">{d.production.team.slice(0, 6).map((t) => <li key={t.user_id} className="flex justify-between"><span>{t.name}</span><b>{t.finished} etapas</b></li>)}</ul>
                : <p className="mt-2 text-sm muted">Ninguém concluiu etapas no período.</p>}</Box>
          </div>

          {!!d.production.late.length && <Box className="border-2 border-alert/40">
            <h2 className="text-lg font-black">Ordens atrasadas</h2>
            <ul className="mt-2 divide-y divide-black/5 text-sm dark:divide-white/10">{d.production.late.map((o) => <li key={o.id} className="flex flex-wrap gap-2 py-2"><b>{o.code}</b><span>{o.project ?? '—'}</span><span className="ml-auto muted">prazo {o.due_on ? br(o.due_on) : '—'}</span></li>)}</ul>
          </Box>}

          <p className="text-xs muted">Ainda não medidos (chegam nas próximas fases): {Object.entries(d.not_available_yet).map(([k, v]) => `${k} — ${v}`).join(' · ')}.</p>
        </div>
      )}
    </>
  )
}

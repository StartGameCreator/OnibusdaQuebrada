import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { AlertTriangle } from 'lucide-react'
import { api } from '@/services/api'
import { brl, can, moneyInput, parseMoney } from '@/lib'
import { Box, Empty, ErrorNote, Field } from '@/components/Bits'
import { usePanel } from '@/pages/PanelPages'
import { isoDay } from '@/pages/pcp/common'

type Calc = { profit: number | null; margin_pct: number | null; markup_pct: number | null }
type Cost = { project: { id: number; title: string; category_label: string | null }; order: { code: string; status: string } | null; notes: string[]; missing_prices: string[]; price: number | null
  rows: { key: string; label: string; planned: number | null; actual: number | null; deviation: number | null; deviation_pct: number | null }[]; planned_total: number; actual_total: number; deviation: number
  planned: Calc; actual: Calc; planned_incomplete: string[]; actual_incomplete: string[] }
type Group = { name: string; orders: number; price: number; cost: number; profit: number; margin_pct: number | null; incomplete: number }
type Prof = { orders: { order: string; project: string; category: string; price: number; cost: number; profit: number; margin_pct: number | null; incomplete: boolean }[]; by_category: Group[]; by_mode: Group[]; by_material: Group[] }
type Settings = { energy_kwh_cents: number | null; overhead_bp: number | null }

const pct = (v: number | null) => (v == null ? '—' : `${v.toLocaleString('pt-BR')}%`)
const money = (v: number | null) => (v == null ? 'sem dado' : brl(v))

/** Custeio por projeto e rentabilidade (ADR-078, seção 26). */
export function PanelCosting() {
  const { id, perms } = usePanel()
  const qc = useQueryClient()
  const [project, setProject] = useState('')
  const [p, setP] = useState({ from: isoDay(new Date(Date.now() - 180 * 864e5)), to: isoDay(new Date()) })
  const projects = useQuery({ queryKey: ['mcq-projects', id], queryFn: () => api<{ data: { id: number; title: string; status: string }[] }>(`/marceneiro/painel/${id}/projetos`) })
  const cost = useQuery({ queryKey: ['mc-fin-cost', id, project], enabled: !!project, queryFn: () => api<{ data: Cost; meta: { settings: Settings } }>(`/marceneiro/painel/${id}/financeiro-erp/custeio/projetos/${project}`) })
  const prof = useQuery({ queryKey: ['mc-fin-prof', id, p.from, p.to], queryFn: () => api<{ data: Prof; meta: { settings: Settings } }>(`/marceneiro/painel/${id}/financeiro-erp/custeio/rentabilidade?from=${p.from}&to=${p.to}`) })
  const s = prof.data?.meta.settings
  const [cfg, setCfg] = useState<{ kwh: string; overhead: string } | null>(null)
  const c2 = cfg ?? { kwh: moneyInput(s?.energy_kwh_cents ?? null), overhead: s?.overhead_bp != null ? String(s.overhead_bp / 100).replace('.', ',') : '' }
  const save = useMutation({ mutationFn: () => api(`/marceneiro/painel/${id}/financeiro-erp/custeio/configuracoes`, { method: 'PUT', body: { energy_kwh_cents: c2.kwh ? parseMoney(c2.kwh) : null,
    overhead_bp: c2.overhead ? Math.round(Number(c2.overhead.replace(',', '.')) * 100) : null } }), onSuccess: () => { setCfg(null); void qc.invalidateQueries({ predicate: (q) => String(q.queryKey[0]).startsWith('mc-fin') }) } })
  if (!can(perms, 'costs.view')) return <Empty title="Seu acesso não inclui custos e margens." />
  const c = cost.data?.data
  const groups = (t: string, list: Group[]) => <Box><h3 className="font-black">{t}</h3>{!list.length ? <p className="mt-1 text-sm muted">Sem pedidos pagos no período.</p> :
    <table className="mt-2 w-full text-sm [&_td]:px-2 [&_th]:px-2"><thead><tr className="text-left muted"><th>Grupo</th><th className="text-right">Pedidos</th><th className="text-right">Vendido</th><th className="text-right">Lucro</th><th className="text-right">Margem</th></tr></thead>
      <tbody>{list.map((g) => <tr key={g.name} className="border-t border-black/5 dark:border-white/10"><td className="py-1">{g.name}{g.incomplete ? <span className="text-xs muted"> ({g.incomplete} incompleto)</span> : null}</td><td className="text-right">{g.orders}</td>
        <td className="text-right tabular-nums">{brl(g.price)}</td><td className="text-right tabular-nums">{brl(g.profit)}</td><td className={`text-right font-bold ${(g.margin_pct ?? 0) < 0 ? 'text-alert' : ''}`}>{pct(g.margin_pct)}</td></tr>)}</tbody></table>}</Box>
  return (
    <>
      <h2 className="text-xl font-black">Custeio e rentabilidade</h2>
      <p className="text-sm muted"><b>Margem</b> = lucro ÷ preço de venda. <b>Markup</b> = lucro ÷ custo. São números diferentes: margem de 50% equivale a markup de 100%.</p>
      <Box><h3 className="font-black">Custo de um projeto</h3>
        <select aria-label="Projeto" value={project} onChange={(e) => setProject(e.target.value)} className="field mt-2"><option value="">Escolha o projeto</option>{projects.data?.data.map((x) => <option key={x.id} value={x.id}>{x.title}</option>)}</select>
        <ErrorNote error={cost.error} />
        {c && <div className="mt-3 space-y-3">
          <p className="text-sm">{c.order ? `Pedido ${c.order.code} · preço ${brl(c.price ?? 0)}` : 'Sem pedido: só o custo (sem preço de venda).'}</p>
          <div className="grid grid-cols-2 gap-2 md:grid-cols-4">
            {([['Custo previsto', brl(c.planned_total)], ['Custo realizado', brl(c.actual_total)], ['Margem prevista → realizada', `${pct(c.planned.margin_pct)} → ${pct(c.actual.margin_pct)}`], ['Markup realizado', pct(c.actual.markup_pct)]] as const).map(([l, v]) =>
              <div key={l} className="rounded-xl bg-black/5 p-3 dark:bg-white/5"><p className="text-xs muted">{l}</p><p className="font-black">{v}</p></div>)}</div>
          {c.actual.profit != null && <p className="text-sm">Lucro bruto realizado: <b className={c.actual.profit < 0 ? 'text-alert' : ''}>{brl(c.actual.profit)}</b> · desvio do custo {c.deviation >= 0 ? '+' : '−'}{brl(Math.abs(c.deviation))}</p>}
          <div className="overflow-x-auto"><table className="w-full min-w-[520px] text-sm"><thead><tr className="text-left muted"><th>Item</th><th className="text-right">Previsto</th><th className="text-right">Realizado</th><th className="text-right">Desvio</th></tr></thead>
            <tbody>{c.rows.map((r) => <tr key={r.key} className="border-t border-black/5 dark:border-white/10"><td className="py-1">{r.label}</td><td className="text-right tabular-nums">{r.planned === null ? <span className="muted">sem dado</span> : money(r.planned)}</td>
              <td className="text-right tabular-nums">{r.actual === null ? <span className="muted">sem dado</span> : money(r.actual)}</td>
              <td className={`text-right tabular-nums ${(r.deviation ?? 0) > 0 ? 'text-alert' : (r.deviation ?? 0) < 0 ? 'text-ok' : ''}`}>{r.deviation == null ? '' : `${r.deviation > 0 ? '+' : ''}${brl(r.deviation)}${r.deviation_pct != null ? ` (${r.deviation_pct.toLocaleString('pt-BR')}%)` : ''}`}</td></tr>)}</tbody></table></div>
          {(!!c.actual_incomplete.length || !!c.planned_incomplete.length || !!c.missing_prices.length || !!c.notes.length) && <ul className="rounded-xl border border-amber-500 p-3 text-xs">
            {!!c.actual_incomplete.length && <li><AlertTriangle size={12} className="inline" /> Realizado sem dado: {c.actual_incomplete.join(', ')} (custo/hora da máquina ou preço faltando).</li>}
            {!!c.planned_incomplete.length && <li>Previsto sem dado: {c.planned_incomplete.join(', ')}.</li>}
            {!!c.missing_prices.length && <li>Sem preço no catálogo: {c.missing_prices.join(', ')}.</li>}
            {c.notes.map((n) => <li key={n}>{n}</li>)}</ul>}
        </div>}
      </Box>
      <div className="flex flex-wrap items-end gap-2"><Field label="Pedidos pagos de"><input type="date" value={p.from} onChange={(e) => setP({ ...p, from: e.target.value })} className="field w-auto" /></Field>
        <Field label="Até"><input type="date" value={p.to} onChange={(e) => setP({ ...p, to: e.target.value })} className="field w-auto" /></Field></div>
      <ErrorNote error={prof.error} />
      {prof.data && <div className="space-y-3">{groups('Por tipo de móvel', prof.data.data.by_category)}{groups('Por modalidade', prof.data.data.by_mode)}{groups('Por material principal', prof.data.data.by_material)}</div>}
      {can(perms, 'finance.manage') && s && <Box><h3 className="font-black">Parâmetros do custeio</h3><p className="text-xs muted">Valores da sua marcenaria; vazio = o item não entra no custo (e aparece como faltando).</p>
        <div className="mt-2 flex flex-wrap items-end gap-2"><Field label="Preço do kWh (R$)"><input inputMode="decimal" value={c2.kwh} onChange={(e) => setCfg({ ...c2, kwh: e.target.value })} className="field w-32" /></Field>
          <Field label="Despesas indiretas (% do custo direto)"><input inputMode="decimal" value={c2.overhead} onChange={(e) => setCfg({ ...c2, overhead: e.target.value })} className="field w-32" /></Field>
          <button type="button" disabled={!cfg || save.isPending} onClick={() => save.mutate()} className="btn-primary min-h-11">Salvar</button></div><ErrorNote error={save.error} /></Box>}
    </>
  )
}

import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { AlertTriangle, ArrowLeft, ArrowRight, Plus } from 'lucide-react'
import { api } from '@/services/api'
import { brl, can, day, parseMoney } from '@/lib'
import { Box, Empty, ErrorNote, Field, StatusPill } from '@/components/Bits'
import { usePanel } from './PanelPages'
import type { MaterialItem } from '@/types'

const isoDay = (d: string | null | undefined) => (d ? d.split('-').reverse().join('/') : '')

// ------------------------------------------------------------------ produção (Kanban)

type Card = { id: number; code: string; stage: string; position: number; due_on: string | null; late: boolean; notes: string | null; assigned: { id: number; name: string | null } | null
  order: { id: number; code: string; status: string; customer: string | null } | null; project: { id: number; title: string; code: string } | null }
type Board = { stages: Record<string, string>; cards: Card[]; members: Record<string, string | null> }

export function PanelProduction() {
  const { id, perms } = usePanel()
  const qc = useQueryClient()
  const key = ['mcq-board', id]
  const r = useQuery({ queryKey: key, queryFn: () => api<{ data: Board }>(`/marceneiro/painel/${id}/producao`), refetchInterval: 30_000 })
  const mv = useMutation({ mutationFn: ({ cid, body }: { cid: number; body: Record<string, unknown> }) => api<{ data: Board }>(`/marceneiro/painel/${id}/producao/${cid}`, { method: 'PUT', body }), onSuccess: (x) => qc.setQueryData(key, x) })
  const edit = can(perms, 'production.manage')
  const b = r.data?.data
  if (!b) return <><ErrorNote error={r.error} />{r.isLoading && <p className="muted">Carregando…</p>}</>
  const stages = Object.keys(b.stages)
  if (!b.cards.length) return <Empty title="Nenhuma ordem de produção.">Ao iniciar a produção de um pedido pago, ele aparece aqui.</Empty>
  return (
    <div className="space-y-3">
      <h2 className="text-xl font-black">Produção</h2>
      <ErrorNote error={mv.error} />
      <div className="flex gap-3 overflow-x-auto pb-3">
        {stages.map((s, si) => {
          const cards = b.cards.filter((c) => c.stage === s)
          return (
            <section key={s} aria-label={b.stages[s]} className="w-64 shrink-0 rounded-2xl bg-black/5 p-2 dark:bg-white/5">
              <h3 className="flex justify-between px-1 pb-2 text-sm font-black">{b.stages[s]}<span className="muted">{cards.length}</span></h3>
              <ul className="space-y-2">{cards.map((c) => (
                <li key={c.id} className="surface p-3 text-sm">
                  <p className="font-black">{c.project?.title ?? c.code}</p>
                  <p className="text-xs muted">{c.order?.code} · {c.order?.customer}</p>
                  {c.due_on && <p className={`mt-1 text-xs font-bold ${c.late ? 'text-alert' : ''}`}>{c.late && <AlertTriangle size={12} className="mr-1 inline" />}Prazo {isoDay(c.due_on)}</p>}
                  {edit ? <>
                    <select aria-label="Responsável" value={c.assigned?.id ?? ''} onChange={(e) => mv.mutate({ cid: c.id, body: { assigned_user_id: e.target.value ? Number(e.target.value) : null } })} className="field mt-2 min-h-9 py-1 text-xs">
                      <option value="">Sem responsável</option>{Object.entries(b.members).map(([uid, n]) => <option key={uid} value={uid}>{n}</option>)}
                    </select>
                    <input type="date" aria-label="Prazo" value={c.due_on ?? ''} onChange={(e) => mv.mutate({ cid: c.id, body: { due_on: e.target.value || null } })} className="field mt-1 min-h-9 py-1 text-xs" />
                    <div className="mt-2 flex justify-between">
                      <button disabled={si === 0 || mv.isPending} onClick={() => mv.mutate({ cid: c.id, body: { stage: stages[si - 1] } })} aria-label={`Voltar para ${b.stages[stages[si - 1]] ?? ''}`} className="btn-ghost min-h-8 px-2"><ArrowLeft size={16} /></button>
                      <button disabled={si === stages.length - 1 || mv.isPending} onClick={() => mv.mutate({ cid: c.id, body: { stage: stages[si + 1] } })} aria-label={`Avançar para ${b.stages[stages[si + 1]] ?? ''}`} className="btn-primary min-h-8 px-2"><ArrowRight size={16} /></button>
                    </div>
                  </> : c.assigned && <p className="mt-1 text-xs">Com {c.assigned.name}</p>}
                </li>))}
              </ul>
            </section>
          )
        })}
      </div>
      <p className="text-xs muted">O quadro acompanha o pedido: “Em acabamento”, “Pronto” e “Concluído” nas vendas movem o cartão sozinhos.</p>
    </div>
  )
}

// ------------------------------------------------------------------ estoque

type StockRow = { id: number; item_type: 'material' | 'hardware'; item_id: number; name: string; quantity: number; unit: string; min_quantity: number | null; location: string | null; low: boolean
  movements: { kind: string; quantity: number; note: string | null; created_at: string }[] }
type HwLite = { id: number; name: string }

export function PanelStock() {
  const { id, perms } = usePanel()
  const qc = useQueryClient()
  const key = ['mcq-stock', id]
  const r = useQuery({ queryKey: key, queryFn: () => api<{ data: StockRow[] }>(`/marceneiro/painel/${id}/estoque`) })
  const edit = can(perms, 'production.manage')
  const [f, setF] = useState({ item_type: 'material' as 'material' | 'hardware', item_id: '', kind: 'in', quantity: '', note: '' })
  const mats = useQuery({ queryKey: ['mcq-cat-m', id], queryFn: () => api<{ data: MaterialItem[] }>(`/marceneiro/painel/${id}/catalogo/materiais`), enabled: edit })
  const hws = useQuery({ queryKey: ['mcq-cat-h', id], queryFn: () => api<{ data: HwLite[] }>(`/marceneiro/painel/${id}/catalogo/ferragens`), enabled: edit })
  const move = useMutation({ mutationFn: () => api(`/marceneiro/painel/${id}/estoque/movimentos`, { method: 'POST', body: { ...f, item_id: Number(f.item_id), quantity: Number(f.quantity.replace(',', '.')), note: f.note || null } }),
    onSuccess: () => { setF({ ...f, quantity: '', note: '' }); void qc.invalidateQueries({ queryKey: key }) } })
  const setMin = useMutation({ mutationFn: ({ sid, min }: { sid: number; min: number | null }) => api<{ data: StockRow[] }>(`/marceneiro/painel/${id}/estoque/${sid}`, { method: 'PUT', body: { min_quantity: min } }), onSuccess: (x) => qc.setQueryData(key, x) })
  const options = f.item_type === 'material' ? (mats.data?.data ?? []).map((m) => ({ id: m.id, name: m.name })) : (hws.data?.data ?? [])
  const low = r.data?.data.filter((s) => s.low) ?? []
  return (
    <div className="space-y-4">
      <h2 className="text-xl font-black">Estoque</h2>
      {low.length > 0 && <p className="rounded-xl bg-amber-100 p-3 text-sm font-semibold text-amber-900 dark:bg-amber-900/30 dark:text-amber-200"><AlertTriangle size={16} className="mr-1 inline" />{low.length} item(ns) abaixo do mínimo: {low.map((s) => s.name).join(', ')}</p>}
      {edit && <Box>
        <h3 className="font-black">Lançar movimento</h3>
        <form onSubmit={(e) => { e.preventDefault(); move.mutate() }} className="mt-2 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
          <Field label="Tipo"><select value={f.item_type} onChange={(e) => setF({ ...f, item_type: e.target.value as 'material' | 'hardware', item_id: '' })} className="field"><option value="material">Chapa / material</option><option value="hardware">Ferragem</option></select></Field>
          <Field label="Item"><select required value={f.item_id} onChange={(e) => setF({ ...f, item_id: e.target.value })} className="field"><option value="">Escolha</option>{options.map((o) => <option key={o.id} value={o.id}>{o.name}</option>)}</select></Field>
          <Field label="Movimento"><select value={f.kind} onChange={(e) => setF({ ...f, kind: e.target.value })} className="field"><option value="in">Entrada (compra)</option><option value="out">Saída (uso, perda)</option><option value="adjust">Ajuste (contagem: define o saldo)</option></select></Field>
          <Field label="Quantidade"><input required inputMode="decimal" value={f.quantity} onChange={(e) => setF({ ...f, quantity: e.target.value })} className="field" /></Field>
          <Field label="Observação" className="sm:col-span-2"><input value={f.note} maxLength={200} onChange={(e) => setF({ ...f, note: e.target.value })} className="field" placeholder="Nota fiscal, fornecedor, motivo" /></Field>
          <div className="sm:col-span-2 lg:col-span-3"><ErrorNote error={move.error} /><button className="btn-primary" disabled={move.isPending}><Plus size={16} /> Lançar</button></div>
        </form>
        <p className="mt-2 text-xs muted">Só os itens lançados aqui são controlados. Ao finalizar um plano de corte, as chapas novas saem sozinhas; ao iniciar a produção, saem as ferragens ligadas ao motor.</p>
      </Box>}
      <ErrorNote error={r.error} />
      {r.data && !r.data.data.length && <Empty title="Nenhum item controlado.">Lance a primeira entrada para começar.</Empty>}
      {!!r.data?.data.length && <div className="surface overflow-x-auto"><table className="w-full text-sm">
        <thead><tr className="text-left muted"><th className="p-3">Item</th><th className="p-3 text-right">Saldo</th><th className="p-3 text-right">Mínimo</th><th className="p-3">Últimos movimentos</th></tr></thead>
        <tbody>{r.data.data.map((s) => <tr key={s.id} className="border-t border-black/5 align-top dark:border-white/10">
          <td className="p-3"><b>{s.name}</b><span className="block text-xs muted">{s.item_type === 'material' ? 'Material' : 'Ferragem'}{s.location ? ` · ${s.location}` : ''}</span></td>
          <td className={`p-3 text-right font-black tabular-nums ${s.low ? 'text-alert' : ''}`}>{s.quantity.toLocaleString('pt-BR')} {s.unit}</td>
          <td className="p-3 text-right">{edit ? <input aria-label={`Mínimo de ${s.name}`} defaultValue={s.min_quantity ?? ''} inputMode="decimal" onBlur={(e) => { const v = e.target.value.trim(); const n = v ? Number(v.replace(',', '.')) : null; if (n !== s.min_quantity) setMin.mutate({ sid: s.id, min: n }) }} className="field ml-auto min-h-9 w-20 py-1 text-right" /> : s.min_quantity ?? '—'}</td>
          <td className="p-3 text-xs">{s.movements.map((m, i) => <span key={i} className="block">{day(m.created_at)} · {m.quantity > 0 ? '+' : ''}{m.quantity.toLocaleString('pt-BR')} {m.note ? `· ${m.note}` : ''}</span>)}</td>
        </tr>)}</tbody></table></div>}
    </div>
  )
}

// ------------------------------------------------------------------ financeiro

type Tx = { id: number; kind: 'receivable' | 'payable'; category: string; description: string; amount_cents: number; due_on: string; paid_on: string | null; status: string; counterparty: string | null; order_id: number | null; overdue: boolean }
type Month = { month: string; received: number; paid: number; to_receive: number; to_pay: number; net_realized: number; net_projected: number; balance_projected: number }
type Flow = { months: Month[]; overdue: { receivable: number; payable: number }; totals: Record<string, number> }

const MONTH = (ym: string) => new Date(`${ym}-15T12:00:00`).toLocaleDateString('pt-BR', { month: 'short', year: '2-digit' })

export function PanelFinance() {
  const { id, perms } = usePanel()
  const qc = useQueryClient()
  const [tab, setTab] = useState<'open' | 'paid' | ''>('open')
  const list = useQuery({ queryKey: ['mcq-fin', id, tab], queryFn: () => api<{ data: Tx[]; categories: Record<string, string> }>(`/marceneiro/painel/${id}/financeiro${tab ? `?status=${tab}` : ''}`) })
  const flow = useQuery({ queryKey: ['mcq-flow', id], queryFn: () => api<{ data: Flow }>(`/marceneiro/painel/${id}/financeiro/fluxo`) })
  const edit = can(perms, 'finance.manage')
  const empty = { kind: 'payable', category: 'materiais', description: '', amount: '', due_on: new Date().toISOString().slice(0, 10), paid: false, counterparty: '' }
  const [f, setF] = useState(empty)
  const refresh = () => { void qc.invalidateQueries({ queryKey: ['mcq-fin', id] }); void qc.invalidateQueries({ queryKey: ['mcq-flow', id] }) }
  const create = useMutation({ mutationFn: () => api(`/marceneiro/painel/${id}/financeiro`, { method: 'POST', body: { kind: f.kind, category: f.category, description: f.description, amount_cents: parseMoney(f.amount), due_on: f.due_on, paid_on: f.paid ? f.due_on : null, counterparty: f.counterparty || null } }),
    onSuccess: () => { setF(empty); refresh() } })
  const upd = useMutation({ mutationFn: ({ tid, status }: { tid: number; status: string }) => api(`/marceneiro/painel/${id}/financeiro/${tid}`, { method: 'PUT', body: { status } }), onSuccess: refresh })
  const cats = list.data?.categories ?? {}
  const fl = flow.data?.data
  return (
    <div className="space-y-4">
      <h2 className="text-xl font-black">Financeiro</h2>
      {fl && <Box>
        <h3 className="font-black">Fluxo de caixa</h3>
        {(fl.overdue.receivable > 0 || fl.overdue.payable > 0) && <p className="mt-1 text-sm text-alert">Em atraso: a receber {brl(fl.overdue.receivable)} · a pagar {brl(fl.overdue.payable)}</p>}
        <div className="mt-2 overflow-x-auto"><table className="w-full text-sm tabular-nums">
          <thead><tr className="text-left muted"><th className="py-1 pr-3">Mês</th><th className="py-1 pr-3 text-right">Recebido</th><th className="py-1 pr-3 text-right">Pago</th><th className="py-1 pr-3 text-right">A receber</th><th className="py-1 pr-3 text-right">A pagar</th><th className="py-1 text-right">Saldo previsto</th></tr></thead>
          <tbody>{fl.months.map((m) => <tr key={m.month} className="border-t border-black/5 dark:border-white/10">
            <td className="py-1 pr-3 font-semibold capitalize">{MONTH(m.month)}</td><td className="py-1 pr-3 text-right">{brl(m.received)}</td><td className="py-1 pr-3 text-right">{brl(m.paid)}</td>
            <td className="py-1 pr-3 text-right">{brl(m.to_receive)}</td><td className="py-1 pr-3 text-right">{brl(m.to_pay)}</td>
            <td className={`py-1 text-right font-black ${m.balance_projected < 0 ? 'text-alert' : ''}`}>{brl(m.balance_projected)}</td></tr>)}</tbody>
        </table></div>
        <p className="mt-2 text-xs muted">Saldo previsto acumula o realizado e o que está em aberto, mês a mês, a partir de dois meses atrás. Vendas pagas pelo site entram sozinhas, com tarifa e comissão.</p>
      </Box>}
      {edit && <Box>
        <h3 className="font-black">Novo lançamento</h3>
        <form onSubmit={(e) => { e.preventDefault(); create.mutate() }} className="mt-2 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
          <Field label="Tipo"><select value={f.kind} onChange={(e) => setF({ ...f, kind: e.target.value, category: e.target.value === 'receivable' ? 'venda' : 'materiais' })} className="field"><option value="payable">Conta a pagar</option><option value="receivable">Conta a receber</option></select></Field>
          <Field label="Categoria"><select value={f.category} onChange={(e) => setF({ ...f, category: e.target.value })} className="field">{Object.entries(cats).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></Field>
          <Field label="Valor (R$)"><input required inputMode="decimal" value={f.amount} onChange={(e) => setF({ ...f, amount: e.target.value })} className="field" placeholder="0,00" /></Field>
          <Field label="Descrição" className="sm:col-span-2"><input required maxLength={200} value={f.description} onChange={(e) => setF({ ...f, description: e.target.value })} className="field" /></Field>
          <Field label="Vencimento"><input required type="date" value={f.due_on} onChange={(e) => setF({ ...f, due_on: e.target.value })} className="field" /></Field>
          <Field label="Fornecedor / cliente"><input maxLength={120} value={f.counterparty} onChange={(e) => setF({ ...f, counterparty: e.target.value })} className="field" /></Field>
          <label className="flex items-center gap-2 self-end pb-3 text-sm font-semibold"><input type="checkbox" checked={f.paid} onChange={(e) => setF({ ...f, paid: e.target.checked })} /> Já foi pago/recebido</label>
          <div className="sm:col-span-2 lg:col-span-3"><ErrorNote error={create.error} /><button className="btn-primary" disabled={create.isPending || parseMoney(f.amount) == null}><Plus size={16} /> Lançar</button></div>
        </form>
      </Box>}
      <div className="flex gap-2">{([['open', 'Em aberto'], ['paid', 'Pagos'], ['', 'Todos']] as const).map(([k, l]) => <button key={k} onClick={() => setTab(k)} aria-pressed={tab === k} className={`rounded-xl px-3 py-2 text-sm font-semibold ${tab === k ? 'bg-ink text-paper dark:bg-brand dark:text-ink' : 'bg-black/5 dark:bg-white/10'}`}>{l}</button>)}</div>
      <ErrorNote error={list.error ?? upd.error} />
      {list.data && !list.data.data.length && <Empty title="Nada por aqui." />}
      <ul className="space-y-2">{list.data?.data.map((t) => (
        <li key={t.id} className="surface flex flex-wrap items-center gap-3 p-3 text-sm">
          <div className="min-w-0 flex-1"><p className="font-bold">{t.description}</p><p className="text-xs muted">{cats[t.category] ?? t.category}{t.counterparty ? ` · ${t.counterparty}` : ''} · vence {isoDay(t.due_on)}{t.paid_on ? ` · pago ${isoDay(t.paid_on)}` : ''}</p></div>
          <b className={`tabular-nums ${t.kind === 'receivable' ? 'text-ok' : ''}`}>{t.kind === 'receivable' ? '+' : '−'} {brl(t.amount_cents)}</b>
          {t.overdue ? <StatusPill status="overdue" labels={{ overdue: 'Atrasado' }} /> : <StatusPill status={t.status} labels={{ open: 'Em aberto', paid: t.kind === 'receivable' ? 'Recebido' : 'Pago', cancelled: 'Cancelado' }} />}
          {edit && t.status === 'open' && <><button onClick={() => upd.mutate({ tid: t.id, status: 'paid' })} className="btn-primary min-h-9 text-sm">{t.kind === 'receivable' ? 'Recebi' : 'Paguei'}</button><button onClick={() => { if (confirm('Cancelar este lançamento?')) upd.mutate({ tid: t.id, status: 'cancelled' }) }} className="btn-ghost min-h-9 text-sm">Cancelar</button></>}
        </li>))}</ul>
    </div>
  )
}

// ------------------------------------------------------------------ relatórios

type Report = { orders: { order: string; project: string | null; status: string; revenue_cents: number; cost_cents: number; tax_cents: number; commission_cents: number; fee_cents: number; profit_cents: number; margin_pct: number | null }[]
  totals: { revenue_cents: number; profit_cents: number }; waste: { plans: number; sheets: number; avg_utilization: number | null; waste_m2: number }; note: string }

export function PanelReports() {
  const { id } = usePanel()
  const r = useQuery({ queryKey: ['mcq-reports', id], queryFn: () => api<{ data: Report }>(`/marceneiro/painel/${id}/relatorios`) })
  const d = r.data?.data
  if (!d) return <><ErrorNote error={r.error} />{r.isLoading && <p className="muted">Carregando…</p>}</>
  return (
    <div className="space-y-4">
      <h2 className="text-xl font-black">Relatórios</h2>
      <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        {[['Faturado (pedidos pagos)', brl(d.totals.revenue_cents)], ['Lucro estimado', brl(d.totals.profit_cents)], ['Aproveitamento médio (90 dias)', d.waste.avg_utilization != null ? `${d.waste.avg_utilization.toLocaleString('pt-BR')}%` : '—'], ['Sobra de chapa (90 dias)', `${d.waste.waste_m2.toLocaleString('pt-BR')} m² em ${d.waste.sheets} chapas`]].map(([l, v]) => (
          <div key={l} className="surface p-4"><p className="text-xs muted">{l}</p><p className="mt-1 text-xl font-black tabular-nums">{v}</p></div>))}
      </div>
      {d.orders.length ? <div className="surface overflow-x-auto"><table className="w-full text-sm tabular-nums">
        <thead><tr className="text-left muted"><th className="p-3">Pedido</th><th className="p-3 text-right">Preço</th><th className="p-3 text-right">Custo</th><th className="p-3 text-right">Impostos</th><th className="p-3 text-right">Comissão + tarifa</th><th className="p-3 text-right">Lucro</th><th className="p-3 text-right">Margem</th></tr></thead>
        <tbody>{d.orders.map((o) => <tr key={o.order} className="border-t border-black/5 dark:border-white/10">
          <td className="p-3"><b>{o.project ?? o.order}</b><span className="block text-xs muted">{o.order}</span></td><td className="p-3 text-right">{brl(o.revenue_cents)}</td><td className="p-3 text-right">{brl(o.cost_cents)}</td>
          <td className="p-3 text-right">{brl(o.tax_cents)}</td><td className="p-3 text-right">{brl(o.commission_cents + o.fee_cents)}</td>
          <td className={`p-3 text-right font-black ${o.profit_cents < 0 ? 'text-alert' : ''}`}>{brl(o.profit_cents)}</td><td className="p-3 text-right">{o.margin_pct != null ? `${o.margin_pct.toLocaleString('pt-BR')}%` : '—'}</td></tr>)}</tbody>
      </table></div> : <Empty title="Sem pedidos pagos ainda." />}
      <p className="text-xs muted">{d.note}</p>
    </div>
  )
}

// ------------------------------------------------------------------ garantias

type Wr = { id: number; starts_on: string; ends_on: string; status: string; terms: string | null; order: { id: number; code: string; customer: string | null; project: string | null } | null }

export function PanelWarranties() {
  const { id } = usePanel()
  const qc = useQueryClient()
  const key = ['mcq-warranties', id]
  const r = useQuery({ queryKey: key, queryFn: () => api<{ data: Wr[] }>(`/marceneiro/painel/${id}/garantias`) })
  const set = useMutation({ mutationFn: ({ wid, status }: { wid: number; status: string }) => api<{ data: Wr[] }>(`/marceneiro/painel/${id}/garantias/${wid}`, { method: 'PUT', body: { status } }), onSuccess: (x) => qc.setQueryData(key, x) })
  return (
    <div className="space-y-4">
      <h2 className="text-xl font-black">Garantias</h2>
      <ErrorNote error={r.error ?? set.error} />
      {r.data && !r.data.data.length && <Empty title="Nenhuma garantia ainda.">Ao concluir um pedido, a garantia começa a contar.</Empty>}
      <ul className="space-y-2">{r.data?.data.map((w) => (
        <li key={w.id} className="surface flex flex-wrap items-center gap-3 p-3 text-sm">
          <div className="min-w-0 flex-1"><p className="font-bold">{w.order?.project ?? w.order?.code}</p><p className="text-xs muted">{w.order?.customer} · {isoDay(w.starts_on)} a {isoDay(w.ends_on)}</p></div>
          <StatusPill status={w.status} labels={{ active: 'Vigente', claimed: 'Acionada', expired: 'Vencida' }} />
          {w.status === 'active' && <button onClick={() => set.mutate({ wid: w.id, status: 'claimed' })} className="btn-ghost min-h-9 text-sm">Registrar acionamento</button>}
          {w.status === 'claimed' && <button onClick={() => set.mutate({ wid: w.id, status: 'active' })} className="btn-ghost min-h-9 text-sm">Atendimento concluído</button>}
        </li>))}</ul>
    </div>
  )
}


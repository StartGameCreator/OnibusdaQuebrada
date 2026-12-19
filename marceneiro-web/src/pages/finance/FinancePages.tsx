import { useMemo, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { AlertTriangle, ArrowLeftRight, Ban, Check, FileUp, Plus, RotateCcw, Undo2 } from 'lucide-react'
import { api, apiUpload } from '@/services/api'
import { brl, can, moneyInput, parseMoney } from '@/lib'
import { Box, Empty, ErrorNote, Field } from '@/components/Bits'
import { usePanel } from '@/pages/PanelPages'
import { Side, isoDay } from '@/pages/pcp/common'

type Chart = { id: number; code: string; name: string; dre_group: string; legacy_category: string | null; active: boolean }
type Center = { id: number; code: string; name: string; active: boolean }
type Account = { id: number; kind: string; name: string; bank_code: string | null; number_masked: string | null; opening_balance_cents: number; opening_on: string | null; active: boolean; balance_cents: number }
type Rec = { id: number; kind: string; description: string; amount_cents: number; chart_account_id: number | null; cost_center_id: number | null; counterparty: string | null; frequency: string; next_on: string; ends_on: string | null; active: boolean }
type Cat = { chart: Chart[]; centers: Center[]; accounts: Account[]; groups: Record<string, string>; states: Record<string, string>; recurrences: Rec[] }
type Tx = { id: number; kind: 'receivable' | 'payable'; category: string; description: string; amount_cents: number; due_on: string; paid_on: string | null; status: string; counterparty: string | null
  state: string; state_label: string; paid_cents: number; open_cents: number; chart_account_id: number | null; chart: string | null; dre_group: string | null; cost_center_id: number | null; cost_center: string | null
  account_id: number | null; project_id: number | null; project: string | null; competence_on: string; document: string | null; notes: string | null; locked: boolean; reversal_reason: string | null }

const d = (iso: string | null) => (iso ? iso.slice(0, 10).split('-').reverse().join('/') : '')
const TONE: Record<string, string> = { forecast: '', overdue: 'border-alert text-alert', partial: 'border-amber-500 text-amber-700 dark:text-amber-300', settled: 'border-ok text-ok',
  cancelled: 'opacity-60', reversed: 'opacity-60', renegotiated: 'opacity-60' }
const KIND_ACC: Record<string, string> = { bank: 'Banco', cash: 'Caixa', wallet: 'Carteira', mercadopago: 'Mercado Pago', card: 'Cartão' }
const month0 = () => { const t = new Date(); return isoDay(new Date(t.getFullYear(), t.getMonth(), 1)) }
const monthEnd = () => { const t = new Date(); return isoDay(new Date(t.getFullYear(), t.getMonth() + 1, 0)) }

function useCat() {
  const { id } = usePanel()
  return useQuery({ queryKey: ['mc-fin-cat', id], queryFn: () => api<{ data: Cat }>(`/marceneiro/painel/${id}/financeiro-erp/cadastros`) })
}
function useRefresh() {
  const qc = useQueryClient()
  return () => { void qc.invalidateQueries({ predicate: (q) => String(q.queryKey[0]).startsWith('mc-fin') }) }
}
const ChartSelect = ({ chart, value, onChange, kind, className = 'field' }: { chart: Chart[]; value: string; onChange: (v: string) => void; kind?: string; className?: string }) => (
  <select aria-label="Plano de contas" value={value} onChange={(e) => onChange(e.target.value)} className={className}><option value="">Sem classificação</option>
    {chart.filter((c) => c.active && (!kind || (kind === 'receivable' ? ['revenue', 'financial', 'off', 'cost'] : ['deductions', 'cost', 'expense', 'financial', 'off']).includes(c.dre_group))).map((c) => <option key={c.id} value={c.id}>{c.code} {c.name}</option>)}</select>)

type Tab = 'titulos' | 'contas' | 'conciliacao' | 'fluxo' | 'dre' | 'inadimplencia' | 'comissoes' | 'cadastros'
const TABS: [Tab, string][] = [['titulos', 'A pagar e a receber'], ['contas', 'Contas e saldos'], ['conciliacao', 'Conciliação'], ['fluxo', 'Fluxo e projeção'], ['dre', 'DRE'],
  ['inadimplencia', 'Inadimplência'], ['comissoes', 'Comissões'], ['cadastros', 'Plano de contas e recorrências']]

/** Financeiro (ADR-078, seção 25). */
export function PanelFinanceErp() {
  const { perms } = usePanel()
  const [tab, setTab] = useState<Tab>('titulos')
  const cat = useCat()
  if (!can(perms, 'finance.view')) return <Empty title="Seu acesso não inclui o financeiro." />
  return (
    <>
      <h2 className="text-xl font-black">Financeiro</h2>
      <div role="tablist" className="-mx-1 flex gap-1 overflow-x-auto px-1 pb-1">{TABS.map(([t, l]) => <button key={t} role="tab" aria-selected={tab === t} onClick={() => setTab(t)} className={`chip shrink-0 ${tab === t ? 'chip-active' : ''}`}>{l}</button>)}</div>
      <ErrorNote error={cat.error} />
      {cat.data && (tab === 'titulos' ? <TitlesTab cat={cat.data.data} /> : tab === 'contas' ? <AccountsTab cat={cat.data.data} /> : tab === 'conciliacao' ? <ReconTab cat={cat.data.data} />
        : tab === 'fluxo' ? <FlowTab /> : tab === 'dre' ? <DreTab cat={cat.data.data} /> : tab === 'inadimplencia' ? <DelinqTab /> : tab === 'comissoes' ? <CommissionsTab /> : <SetupTab cat={cat.data.data} />)}
    </>
  )
}

function TitlesTab({ cat }: { cat: Cat }) {
  const { id, perms } = usePanel()
  const [f, setF] = useState({ kind: '', state: 'open', from: '', to: '', q: '' })
  const [open, setOpen] = useState<Tx | 'new' | null>(null)
  const qs = new URLSearchParams(Object.entries(f).filter(([, v]) => v)).toString()
  const r = useQuery({ queryKey: ['mc-fin-tx', id, qs], queryFn: () => api<{ data: { rows: Tx[]; totals: { open_cents: number; overdue_cents: number; paid_cents: number } } }>(`/marceneiro/painel/${id}/financeiro-erp/titulos?${qs}`) })
  const t = r.data?.data
  return (
    <>
      <div className="flex flex-wrap items-end gap-2">
        <select aria-label="Tipo" value={f.kind} onChange={(e) => setF({ ...f, kind: e.target.value })} className="field w-auto"><option value="">Pagar e receber</option><option value="receivable">A receber</option><option value="payable">A pagar</option></select>
        <select aria-label="Situação" value={f.state} onChange={(e) => setF({ ...f, state: e.target.value })} className="field w-auto"><option value="open">Em aberto</option><option value="overdue">Vencidos</option><option value="forecast">Previstos</option>
          <option value="settled">Liquidados</option><option value="cancelled">Cancelados e estornados</option><option value="">Todos</option></select>
        <input type="date" aria-label="Vencimento de" value={f.from} onChange={(e) => setF({ ...f, from: e.target.value })} className="field w-auto" />
        <input type="date" aria-label="Vencimento até" value={f.to} onChange={(e) => setF({ ...f, to: e.target.value })} className="field w-auto" />
        <input aria-label="Buscar" placeholder="Descrição ou cliente/fornecedor" value={f.q} onChange={(e) => setF({ ...f, q: e.target.value })} className="field min-w-48 flex-1" />
        {can(perms, 'finance.manage') && <button type="button" onClick={() => setOpen('new')} className="btn-primary min-h-11"><Plus size={16} /> Lançamento</button>}
      </div>
      <ErrorNote error={r.error} />
      {t && <div className="grid grid-cols-3 gap-3"><div className="surface p-3"><p className="text-xs muted">Em aberto</p><p className="text-lg font-black">{brl(t.totals.open_cents)}</p></div>
        <div className="surface p-3"><p className="text-xs muted">Vencido</p><p className={`text-lg font-black ${t.totals.overdue_cents ? 'text-alert' : ''}`}>{brl(t.totals.overdue_cents)}</p></div>
        <div className="surface p-3"><p className="text-xs muted">Já baixado</p><p className="text-lg font-black">{brl(t.totals.paid_cents)}</p></div></div>}
      {t && !t.rows.length && <Empty title="Nenhum título com esses filtros." />}
      <div className="surface overflow-x-auto p-0"><table className="w-full min-w-[720px] text-sm"><tbody>{t?.rows.map((x) => (
        <tr key={x.id} onClick={() => setOpen(x)} className="cursor-pointer border-t border-black/5 first:border-0 hover:bg-black/5 dark:border-white/10 dark:hover:bg-white/5">
          <td className="py-2 pl-3 tabular-nums">{d(x.due_on)}</td>
          <td className="px-2"><span className={`text-xs font-bold ${x.kind === 'receivable' ? 'text-ok' : 'text-alert'}`}>{x.kind === 'receivable' ? 'RECEBER' : 'PAGAR'}</span> {x.description}<span className="block text-xs muted">{[x.counterparty, x.chart, x.cost_center, x.project].filter(Boolean).join(' · ') || 'sem classificação'}</span></td>
          <td className="px-2"><span className={`chip ${TONE[x.state]}`}>{x.state_label}</span></td>
          <td className="px-2 text-right tabular-nums">{brl(x.amount_cents)}{x.paid_cents > 0 && x.state !== 'settled' && <span className="block text-xs muted">baixado {brl(x.paid_cents)}</span>}</td>
          <td className="pr-3 text-right font-bold tabular-nums">{x.open_cents ? brl(x.open_cents) : ''}</td></tr>))}</tbody></table></div>
      {open && <TitleSide tx={open === 'new' ? null : open} cat={cat} onClose={() => setOpen(null)} />}
    </>
  )
}

function TitleSide({ tx, cat, onClose }: { tx: Tx | null; cat: Cat; onClose: () => void }) {
  const { id, perms } = usePanel()
  const refresh = useRefresh()
  const manage = can(perms, 'finance.manage')
  const base = `/marceneiro/painel/${id}/financeiro-erp/titulos`
  const [f, setF] = useState({ kind: tx?.kind ?? 'payable', description: tx?.description ?? '', amount: moneyInput(tx?.amount_cents ?? null), due_on: tx?.due_on ?? isoDay(new Date()), competence_on: tx?.competence_on ?? '',
    installments: '1', chart: tx?.chart_account_id?.toString() ?? '', center: tx?.cost_center_id?.toString() ?? '', counterparty: tx?.counterparty ?? '', document: tx?.document ?? '', notes: tx?.notes ?? '' })
  const [s, setS] = useState({ account: tx?.account_id?.toString() ?? cat.accounts[0]?.id.toString() ?? '', cash: moneyInput(tx?.open_cents ?? null), interest: '', discount: '', on: isoDay(new Date()) })
  const done = () => { refresh(); onClose() }
  const save = useMutation({ mutationFn: () => api(tx ? `${base}/${tx.id}` : base, { method: tx ? 'PUT' : 'POST', body: tx && tx.state !== 'forecast' && tx.state !== 'overdue'
    ? { chart_account_id: f.chart ? Number(f.chart) : null, cost_center_id: f.center ? Number(f.center) : null, notes: f.notes || null }
    : { kind: f.kind, description: f.description, amount_cents: parseMoney(f.amount), due_on: f.due_on, competence_on: f.competence_on || null, installments: tx ? undefined : Number(f.installments) || 1,
      chart_account_id: f.chart ? Number(f.chart) : null, cost_center_id: f.center ? Number(f.center) : null, counterparty: f.counterparty || null, document: f.document || null, notes: f.notes || null } }), onSuccess: done })
  const settle = useMutation({ mutationFn: () => api(`${base}/${tx!.id}/baixar`, { method: 'POST', body: { account_id: Number(s.account), cash_cents: parseMoney(s.cash) ?? 0, interest_cents: parseMoney(s.interest) ?? 0, discount_cents: parseMoney(s.discount) ?? 0, on: s.on } }), onSuccess: done })
  const act = useMutation({ mutationFn: (a: 'estornar' | 'cancelar') => { const reason = window.prompt(a === 'estornar' ? 'Motivo do estorno:' : 'Motivo do cancelamento:'); if (!reason || reason.trim().length < 5) throw new Error('Informe o motivo (mínimo 5 letras).'); return api(`${base}/${tx!.id}/${a}`, { method: 'POST', body: { reason } }) }, onSuccess: done })
  const editMoney = !tx || ((tx.state === 'forecast' || tx.state === 'overdue') && !tx.paid_cents && !tx.locked)
  const t = (k: keyof typeof f) => ({ value: f[k], onChange: (e: { target: { value: string } }) => setF({ ...f, [k]: e.target.value }) })
  return (
    <Side title={tx ? tx.description : 'Novo lançamento'} onClose={onClose}>
      {tx && <div className="mb-3 space-y-1 text-sm"><p><span className={`chip ${TONE[tx.state]}`}>{tx.state_label}</span> <b className="ml-2">{brl(tx.amount_cents)}</b> · vence {d(tx.due_on)}{tx.paid_on ? ` · liquidado ${d(tx.paid_on)}` : ''}</p>
        {tx.paid_cents > 0 && <p className="muted">Baixado {brl(tx.paid_cents)} · em aberto {brl(tx.open_cents)}</p>}
        {tx.locked && <p className="muted">Gerado por venda: valores e estorno pela própria venda.</p>}{tx.reversal_reason && <p className="muted">Motivo: {tx.reversal_reason}</p>}</div>}
      {manage && tx && tx.open_cents > 0 && <Box><h4 className="font-black">Baixar {tx.kind === 'receivable' ? 'recebimento' : 'pagamento'}</h4>
        {!cat.accounts.length ? <p className="text-sm muted">Cadastre uma conta em <b>Contas e saldos</b> primeiro.</p> : <form onSubmit={(e) => { e.preventDefault(); settle.mutate() }} className="mt-2 grid gap-2 sm:grid-cols-2">
          <Field label="Conta"><select value={s.account} onChange={(e) => setS({ ...s, account: e.target.value })} className="field">{cat.accounts.filter((a) => a.active).map((a) => <option key={a.id} value={a.id}>{a.name}</option>)}</select></Field>
          <Field label="Data"><input type="date" max={isoDay(new Date())} value={s.on} onChange={(e) => setS({ ...s, on: e.target.value })} className="field" /></Field>
          <Field label="Valor que entrou/saiu (R$)"><input inputMode="decimal" required value={s.cash} onChange={(e) => setS({ ...s, cash: e.target.value })} className="field" /></Field>
          <Field label="Juros/multa (R$)"><input inputMode="decimal" value={s.interest} onChange={(e) => setS({ ...s, interest: e.target.value })} className="field" /></Field>
          <Field label="Desconto (R$)"><input inputMode="decimal" value={s.discount} onChange={(e) => setS({ ...s, discount: e.target.value })} className="field" /></Field>
          <button disabled={settle.isPending} className="btn-primary min-h-11 self-end"><Check size={16} /> Baixar</button></form>}
        <ErrorNote error={settle.error} /></Box>}
      {(manage || !tx) && <form onSubmit={(e) => { e.preventDefault(); save.mutate() }} className="mt-3 space-y-3">
        {editMoney && <>
          {!tx && <div className="flex gap-1">{([['payable', 'A pagar'], ['receivable', 'A receber']] as const).map(([k, l]) => <button key={k} type="button" onClick={() => setF({ ...f, kind: k })} className={`chip ${f.kind === k ? 'chip-active' : ''}`}>{l}</button>)}</div>}
          <Field label="Descrição"><input required maxLength={200} {...t('description')} className="field" /></Field>
          <div className="grid gap-2 sm:grid-cols-3"><Field label="Valor (R$)"><input required inputMode="decimal" {...t('amount')} className="field" /></Field>
            <Field label={tx ? 'Vencimento' : '1º vencimento'}><input type="date" required {...t('due_on')} className="field" /></Field>
            {!tx && <Field label="Parcelas"><input inputMode="numeric" {...t('installments')} className="field" /></Field>}</div>
          <div className="grid gap-2 sm:grid-cols-2"><Field label={f.kind === 'receivable' ? 'Cliente' : 'Fornecedor'}><input maxLength={120} {...t('counterparty')} className="field" /></Field>
            <Field label="Competência" hint="Mês a que pertence (vazio = vencimento)"><input type="date" {...t('competence_on')} className="field" /></Field></div>
          <Field label="Documento (nº nota, boleto)"><input maxLength={40} {...t('document')} className="field" /></Field>
        </>}
        <div className="grid gap-2 sm:grid-cols-2"><Field label="Plano de contas"><ChartSelect chart={cat.chart} value={f.chart} onChange={(v) => setF({ ...f, chart: v })} kind={f.kind} /></Field>
          <Field label="Centro de custo"><select {...t('center')} className="field"><option value="">—</option>{cat.centers.filter((c) => c.active).map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</select></Field></div>
        <Field label="Observações"><textarea rows={2} maxLength={500} {...t('notes')} className="field" /></Field>
        <button disabled={save.isPending} className="btn-primary w-full">{tx ? 'Salvar' : 'Lançar'}</button><ErrorNote error={save.error} />
      </form>}
      {manage && tx && !tx.locked && <div className="mt-4 flex flex-wrap gap-2">
        {(tx.state === 'settled' || tx.state === 'partial' || (tx.state === 'overdue' && tx.paid_cents > 0)) && <button type="button" onClick={() => act.mutate('estornar')} className="btn-ghost min-h-10 text-sm"><Undo2 size={16} /> Estornar</button>}
        {(tx.state === 'forecast' || tx.state === 'overdue') && !tx.paid_cents && <button type="button" onClick={() => act.mutate('cancelar')} className="btn-ghost min-h-10 text-sm"><Ban size={16} /> Cancelar</button>}
      </div>}
      <ErrorNote error={act.error} />
      <p className="mt-3 text-xs muted">Lançamento liquidado não se apaga nem se edita: estorne e lance de novo. Tudo fica no histórico de auditoria.</p>
    </Side>
  )
}

function AccountsTab({ cat }: { cat: Cat }) {
  const { id, perms } = usePanel()
  const refresh = useRefresh()
  const manage = can(perms, 'finance.manage')
  const [edit, setEdit] = useState<Account | 'new' | null>(null)
  const [tr, setTr] = useState(false)
  const [view, setView] = useState<Account | null>(null)
  const total = cat.accounts.filter((a) => a.active).reduce((s, a) => s + a.balance_cents, 0)
  return (
    <>
      <div className="flex flex-wrap items-center gap-2"><p className="text-sm">Saldo somado: <b>{brl(total)}</b></p>
        {manage && <><button type="button" onClick={() => setTr(true)} disabled={cat.accounts.length < 2} className="btn-ghost ml-auto min-h-10 text-sm"><ArrowLeftRight size={16} /> Transferir</button>
          <button type="button" onClick={() => setEdit('new')} className="btn-primary min-h-10 text-sm"><Plus size={16} /> Conta</button></>}</div>
      {!cat.accounts.length && <Empty title="Nenhuma conta cadastrada.">Cadastre banco, caixa da loja e a conta do Mercado Pago para baixar títulos e conciliar extratos.</Empty>}
      <div className="grid gap-3 md:grid-cols-3">{cat.accounts.map((a) => <Box key={a.id} className={a.active ? '' : 'opacity-60'}><p className="text-sm muted">{KIND_ACC[a.kind]}{a.number_masked ? ` · ${a.number_masked}` : ''}</p><h3 className="font-black">{a.name}</h3>
        <p className={`text-2xl font-black ${a.balance_cents < 0 ? 'text-alert' : ''}`}>{brl(a.balance_cents)}</p>
        <div className="mt-2 flex gap-2"><button type="button" onClick={() => setView(a)} className="btn-ghost min-h-9 text-sm">Extrato</button>{manage && <button type="button" onClick={() => setEdit(a)} className="btn-ghost min-h-9 text-sm">Editar</button>}</div></Box>)}</div>
      {edit && <AccountSide a={edit === 'new' ? null : edit} onClose={() => setEdit(null)} onSaved={() => { setEdit(null); refresh() }} />}
      {tr && <TransferSide accounts={cat.accounts.filter((a) => a.active)} onClose={() => setTr(false)} onSaved={() => { setTr(false); refresh() }} />}
      {view && <StatementSide a={view} onClose={() => setView(null)} id={id} />}
    </>
  )
}

function AccountSide({ a, onClose, onSaved }: { a: Account | null; onClose: () => void; onSaved: () => void }) {
  const { id } = usePanel()
  const [f, setF] = useState({ kind: a?.kind ?? 'bank', name: a?.name ?? '', bank_code: a?.bank_code ?? '', number: '', opening: moneyInput(a?.opening_balance_cents ?? 0), opening_on: a?.opening_on ?? isoDay(new Date()), active: a?.active ?? true })
  const save = useMutation({ mutationFn: () => api(`/marceneiro/painel/${id}/financeiro-erp/contas${a ? `/${a.id}` : ''}`, { method: a ? 'PUT' : 'POST', body: { kind: f.kind, name: f.name, bank_code: f.bank_code || null,
    ...(f.number ? { number_masked: f.number } : {}), opening_balance_cents: parseMoney(f.opening) ?? 0, opening_on: f.opening_on || null, active: f.active } }), onSuccess: onSaved })
  return (
    <Side title={a ? a.name : 'Nova conta'} onClose={onClose}>
      <form onSubmit={(e) => { e.preventDefault(); save.mutate() }} className="space-y-3">
        <Field label="Tipo"><select value={f.kind} onChange={(e) => setF({ ...f, kind: e.target.value })} className="field">{Object.entries(KIND_ACC).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select></Field>
        <Field label="Nome"><input required maxLength={80} value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} placeholder="Ex.: Banco do Brasil — conta PJ" className="field" /></Field>
        <div className="grid gap-2 sm:grid-cols-2"><Field label="Código do banco"><input maxLength={8} value={f.bank_code} onChange={(e) => setF({ ...f, bank_code: e.target.value })} className="field" /></Field>
          <Field label="Número da conta" hint="Guardamos só os 4 últimos dígitos"><input maxLength={30} value={f.number} onChange={(e) => setF({ ...f, number: e.target.value })} placeholder={a?.number_masked ?? ''} className="field" /></Field></div>
        <div className="grid gap-2 sm:grid-cols-2"><Field label="Saldo inicial (R$)"><input inputMode="decimal" value={f.opening} onChange={(e) => setF({ ...f, opening: e.target.value })} className="field" /></Field>
          <Field label="Em"><input type="date" value={f.opening_on} onChange={(e) => setF({ ...f, opening_on: e.target.value })} className="field" /></Field></div>
        {a && <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={f.active} onChange={(e) => setF({ ...f, active: e.target.checked })} /> Ativa</label>}
        <button disabled={save.isPending} className="btn-primary w-full">Salvar</button><ErrorNote error={save.error} />
      </form>
    </Side>
  )
}

function TransferSide({ accounts, onClose, onSaved }: { accounts: Account[]; onClose: () => void; onSaved: () => void }) {
  const { id } = usePanel()
  const [f, setF] = useState({ from: String(accounts[0]?.id ?? ''), to: String(accounts[1]?.id ?? ''), amount: '', on: isoDay(new Date()), note: '' })
  const save = useMutation({ mutationFn: () => api(`/marceneiro/painel/${id}/financeiro-erp/transferencias`, { method: 'POST', body: { from_account_id: Number(f.from), to_account_id: Number(f.to), amount_cents: parseMoney(f.amount), on: f.on, note: f.note || null } }), onSuccess: onSaved })
  return (
    <Side title="Transferência entre contas" onClose={onClose}>
      <form onSubmit={(e) => { e.preventDefault(); save.mutate() }} className="space-y-3">
        {(['from', 'to'] as const).map((k) => <Field key={k} label={k === 'from' ? 'De' : 'Para'}><select value={f[k]} onChange={(e) => setF({ ...f, [k]: e.target.value })} className="field">{accounts.map((a) => <option key={a.id} value={a.id}>{a.name} ({brl(a.balance_cents)})</option>)}</select></Field>)}
        <div className="grid gap-2 sm:grid-cols-2"><Field label="Valor (R$)"><input required inputMode="decimal" value={f.amount} onChange={(e) => setF({ ...f, amount: e.target.value })} className="field" /></Field>
          <Field label="Data"><input type="date" value={f.on} onChange={(e) => setF({ ...f, on: e.target.value })} className="field" /></Field></div>
        <Field label="Observação"><input maxLength={120} value={f.note} onChange={(e) => setF({ ...f, note: e.target.value })} placeholder="Ex.: depósito do caixa" className="field" /></Field>
        <button disabled={save.isPending} className="btn-primary w-full">Transferir</button><ErrorNote error={save.error} />
      </form>
    </Side>
  )
}

function StatementSide({ a, onClose, id }: { a: Account; onClose: () => void; id: number }) {
  const [p, setP] = useState({ from: month0(), to: isoDay(new Date()) })
  const r = useQuery({ queryKey: ['mc-fin-st', id, a.id, p.from, p.to], queryFn: () => api<{ data: { opening_cents: number; closing_cents: number; rows: { id: number; on: string; description: string; direction: string; amount_cents: number; balance_cents: number; reversed: boolean; is_reversal: boolean }[] } }>(`/marceneiro/painel/${id}/financeiro-erp/contas/${a.id}/extrato?from=${p.from}&to=${p.to}`) })
  const x = r.data?.data
  return (
    <Side title={`Extrato — ${a.name}`} onClose={onClose} wide>
      <div className="flex gap-2"><input type="date" aria-label="De" value={p.from} onChange={(e) => setP({ ...p, from: e.target.value })} className="field w-auto" /><input type="date" aria-label="Até" value={p.to} onChange={(e) => setP({ ...p, to: e.target.value })} className="field w-auto" /></div>
      <ErrorNote error={r.error} />
      {x && <table className="mt-3 w-full text-sm"><tbody><tr className="muted"><td colSpan={3} className="py-1">Saldo anterior</td><td className="text-right">{brl(x.opening_cents)}</td></tr>
        {x.rows.map((m) => <tr key={m.id} className={`border-t border-black/5 dark:border-white/10 ${m.reversed || m.is_reversal ? 'opacity-60' : ''}`}><td className="py-1 pr-2">{d(m.on)}</td><td>{m.description}</td>
          <td className={`px-2 text-right tabular-nums ${m.direction === 'in' ? 'text-ok' : 'text-alert'}`}>{m.direction === 'in' ? '+' : '−'}{brl(m.amount_cents)}</td><td className="text-right tabular-nums">{brl(m.balance_cents)}</td></tr>)}
        <tr className="border-t-2 font-black"><td colSpan={3} className="py-1">Saldo final</td><td className="text-right">{brl(x.closing_cents)}</td></tr></tbody></table>}
    </Side>
  )
}

type Line = { id: number; posted_on: string; amount_cents: number; fee_cents: number; description: string; reference: string | null; status: string; is_payout: boolean
  suggestions: { id: number; description: string; counterparty: string | null; amount_cents: number; kind: string; due_on: string; status: string; by_reference: boolean }[] }

function ReconTab({ cat }: { cat: Cat }) {
  const { id, perms } = usePanel()
  const refresh = useRefresh()
  const manage = can(perms, 'finance.manage')
  const [acc, setAcc] = useState(String(cat.accounts[0]?.id ?? ''))
  const [status, setStatus] = useState('unmatched')
  const [file, setFile] = useState<{ f: File; source: string; header: string[] } | null>(null)
  const [map, setMap] = useState<Record<string, string>>({})
  const [create, setCreate] = useState<Record<number, string>>({})
  const lines = useQuery({ queryKey: ['mc-fin-lines', id, acc, status], enabled: !!acc, queryFn: () => api<{ data: Line[] }>(`/marceneiro/painel/${id}/financeiro-erp/contas/${acc}/conciliacao?status=${status}`) })
  const imp = useMutation({ mutationFn: () => { const fd = new FormData(); fd.append('account_id', acc); fd.append('source', file!.source); fd.append('file', file!.f)
    if (file!.source === 'csv') Object.entries(map).forEach(([k, v]) => v !== '' && fd.append(`map[${k}]`, v)); return apiUpload<{ data: { lines: number; duplicates: number } }>(`/marceneiro/painel/${id}/financeiro-erp/conciliacao/importar`, fd) },
    onSuccess: () => { setFile(null); refresh() } })
  const rec = useMutation({ mutationFn: (v: { line: number; body: Record<string, unknown> }) => api(`/marceneiro/painel/${id}/financeiro-erp/conciliacao/linhas/${v.line}`, { method: 'POST', body: v.body }), onSuccess: refresh })
  const pick = async (f: File) => {
    const text = await f.slice(0, 4000).text()
    const source = /<OFX>/i.test(text) ? 'ofx' : /SOURCE_ID/i.test(text) && /RECORD_TYPE/i.test(text) ? 'mercadopago' : 'csv'
    const first = text.split(/\r?\n/)[0] ?? ''
    const sep = [';', ',', '\t'].sort((a, b) => first.split(b).length - first.split(a).length)[0]
    const header = first.split(sep).map((h) => h.replace(/^"|"$/g, '').trim())
    const guess = (re: RegExp) => { const i = header.findIndex((h) => re.test(h)); return i >= 0 ? String(i) : '' }
    setMap({ date: guess(/data|date/i), description: guess(/hist|descr|memo|lança/i), amount: guess(/^valor$|amount|^value/i), credit: guess(/cr[eé]dito|entrada/i), debit: guess(/d[eé]bito|sa[ií]da/i) })
    setFile({ f, source, header })
  }
  if (!cat.accounts.length) return <Empty title="Cadastre uma conta primeiro.">Em Contas e saldos.</Empty>
  return (
    <>
      <div className="flex flex-wrap items-end gap-2">
        <Field label="Conta"><select value={acc} onChange={(e) => setAcc(e.target.value)} className="field w-auto">{cat.accounts.map((a) => <option key={a.id} value={a.id}>{a.name}</option>)}</select></Field>
        <div className="flex gap-1 pb-1">{[['unmatched', 'A conciliar'], ['matched', 'Conciliadas'], ['ignored', 'Ignoradas']].map(([k, l]) => <button key={k} type="button" onClick={() => setStatus(k)} className={`chip ${status === k ? 'chip-active' : ''}`}>{l}</button>)}</div>
        {manage && <label className="btn-primary ml-auto min-h-11 cursor-pointer"><FileUp size={16} /> Importar extrato<input type="file" accept=".ofx,.csv,.txt" className="sr-only" onChange={(e) => { const x = e.target.files?.[0]; if (x) void pick(x); e.target.value = '' }} /></label>}
      </div>
      <p className="text-xs muted">Aceita OFX do banco, CSV (você escolhe as colunas) e o “relatório de dinheiro liberado” do Mercado Pago. Linhas já importadas não entram de novo.</p>
      {file && <Box><p className="font-bold">{file.f.name} · {file.source === 'ofx' ? 'OFX' : file.source === 'mercadopago' ? 'Relatório do Mercado Pago' : 'CSV'}</p>
        {file.source === 'csv' && <div className="mt-2 grid gap-2 sm:grid-cols-5">{([['date', 'Data'], ['description', 'Descrição'], ['amount', 'Valor (com sinal)'], ['credit', 'ou Crédito'], ['debit', 'e Débito']] as const).map(([k, l]) =>
          <Field key={k} label={l}><select value={map[k] ?? ''} onChange={(e) => setMap({ ...map, [k]: e.target.value })} className="field"><option value="">—</option>{file.header.map((h, i) => <option key={i} value={i}>{h || `coluna ${i + 1}`}</option>)}</select></Field>)}</div>}
        <div className="mt-2 flex gap-2"><button type="button" onClick={() => imp.mutate()} disabled={imp.isPending} className="btn-primary min-h-10 text-sm">Importar</button><button type="button" onClick={() => setFile(null)} className="btn-ghost min-h-10 text-sm">Cancelar</button></div>
        <ErrorNote error={imp.error} /></Box>}
      {imp.data && <p className="text-sm text-ok">{imp.data.data.lines} linha(s) nova(s){imp.data.data.duplicates ? `, ${imp.data.data.duplicates} já importada(s)` : ''}.</p>}
      <ErrorNote error={lines.error ?? rec.error} />
      {lines.data && !lines.data.data.length && <Empty title={status === 'unmatched' ? 'Nada para conciliar nesta conta.' : 'Nenhuma linha aqui.'} />}
      <ul className="space-y-2">{lines.data?.data.map((l) => <li key={l.id} className="surface p-3 text-sm">
        <div className="flex flex-wrap items-center gap-2"><span className="tabular-nums">{d(l.posted_on)}</span><span className="min-w-0 flex-1">{l.description}</span>
          {l.fee_cents > 0 && <span className="text-xs muted">tarifa {brl(l.fee_cents)}</span>}<b className={`tabular-nums ${l.amount_cents < 0 ? 'text-alert' : 'text-ok'}`}>{brl(l.amount_cents)}</b></div>
        {manage && l.status === 'unmatched' && <div className="mt-2 space-y-2">
          {l.suggestions.map((s) => <div key={s.id} className="flex flex-wrap items-center gap-2 rounded-xl bg-black/5 p-2 dark:bg-white/5"><span className="min-w-0 flex-1">{s.by_reference && <b className="text-ok">mesmo pagamento · </b>}{s.description}{s.counterparty ? ` · ${s.counterparty}` : ''} · vence {d(s.due_on)} · {brl(s.amount_cents)}{s.status === 'paid' ? ' (já baixado, sem conta)' : ''}</span>
            <button type="button" onClick={() => rec.mutate({ line: l.id, body: { action: 'match', transaction_id: s.id } })} className="btn-primary min-h-9 text-sm"><Check size={14} /> Conciliar</button></div>)}
          <div className="flex flex-wrap items-center gap-2"><ChartSelect chart={cat.chart} value={create[l.id] ?? ''} onChange={(v) => setCreate({ ...create, [l.id]: v })} kind={l.amount_cents >= 0 ? 'receivable' : 'payable'} className="field min-h-9 w-auto max-w-xs text-sm" />
            <button type="button" disabled={!create[l.id]} onClick={() => rec.mutate({ line: l.id, body: { action: 'create', chart_account_id: Number(create[l.id]) } })} className="btn-ghost min-h-9 shrink-0 text-sm"><Plus size={14} /> Lançar</button>
            {cat.accounts.length > 1 && <select aria-label="Transferência para" defaultValue="" onChange={(e) => e.target.value && rec.mutate({ line: l.id, body: { action: 'transfer', to_account_id: Number(e.target.value) } })} className="field w-auto min-h-9 text-sm">
              <option value="">{l.is_payout ? 'Saque: transferir para…' : 'É transferência para…'}</option>{cat.accounts.filter((a) => String(a.id) !== acc).map((a) => <option key={a.id} value={a.id}>{a.name}</option>)}</select>}
            <button type="button" onClick={() => rec.mutate({ line: l.id, body: { action: 'ignore' } })} className="text-xs underline">ignorar</button></div></div>}
        {manage && l.status === 'ignored' && <button type="button" onClick={() => rec.mutate({ line: l.id, body: { action: 'restore' } })} className="mt-1 text-xs underline"><RotateCcw size={12} className="inline" /> voltar para conciliar</button>}
      </li>)}</ul>
    </>
  )
}

type Flow = { months: { month: string; in: number; out: number; forecast_in: number; forecast_out: number }[]; balance_cents: number
  projection: { days: { date: string; in_out: number; balance: number }[]; min: { date: string; balance: number }; first_negative: string | null } }

function FlowTab() {
  const { id } = usePanel()
  const [days, setDays] = useState(90)
  const r = useQuery({ queryKey: ['mc-fin-flow', id, days], queryFn: () => api<{ data: Flow }>(`/marceneiro/painel/${id}/financeiro-erp/fluxo?days=${days}`) })
  const x = r.data?.data
  const max = Math.max(1, ...(x?.months.flatMap((m) => [m.in + m.forecast_in, m.out + m.forecast_out]) ?? [1]))
  const pts = x?.projection.days ?? []
  const [lo, hi] = [Math.min(0, ...pts.map((p) => p.balance)), Math.max(1, ...pts.map((p) => p.balance))]
  const path = pts.map((p, i) => `${i ? 'L' : 'M'}${(i * 600) / Math.max(1, pts.length - 1)},${150 - ((p.balance - lo) * 140) / (hi - lo || 1)}`).join(' ')
  return (
    <>
      <ErrorNote error={r.error} />
      {x && <>
        <div className="grid gap-3 md:grid-cols-3"><div className="surface p-4"><p className="text-sm muted">Saldo das contas hoje</p><p className="text-2xl font-black">{brl(x.balance_cents)}</p></div>
          <div className="surface p-4"><p className="text-sm muted">Menor saldo previsto</p><p className={`text-2xl font-black ${x.projection.min.balance < 0 ? 'text-alert' : ''}`}>{brl(x.projection.min.balance)}</p><p className="text-xs muted">em {d(x.projection.min.date)}</p></div>
          <div className="surface p-4"><p className="text-sm muted">Fica negativo em</p><p className={`text-2xl font-black ${x.projection.first_negative ? 'text-alert' : 'text-ok'}`}>{x.projection.first_negative ? d(x.projection.first_negative) : 'não fica'}</p>
            <select aria-label="Horizonte" value={days} onChange={(e) => setDays(Number(e.target.value))} className="field mt-1 min-h-8 w-auto text-xs"><option value={30}>30 dias</option><option value={90}>90 dias</option><option value={180}>180 dias</option></select></div></div>
        <Box><h3 className="font-black">Projeção do saldo</h3><svg viewBox="0 0 600 160" preserveAspectRatio="none" className="mt-2 h-40 w-full" role="img" aria-label="Saldo projetado dia a dia">
          {lo < 0 && <line x1="0" x2="600" y1={150 - ((0 - lo) * 140) / (hi - lo || 1)} y2={150 - ((0 - lo) * 140) / (hi - lo || 1)} stroke="currentColor" strokeOpacity=".3" strokeDasharray="4 4" />}
          <path d={path} fill="none" stroke="var(--color-wood, #b7791f)" strokeWidth="2" vectorEffect="non-scaling-stroke" /></svg>
          <p className="text-xs muted">Saldo de hoje somando os títulos em aberto (vencidos entram hoje).</p></Box>
        <Box><h3 className="font-black">Por mês</h3><ul className="mt-2 space-y-2">{x.months.map((m) => <li key={m.month} className="text-sm"><div className="flex justify-between"><b>{m.month.split('-').reverse().join('/')}</b>
          <span className="tabular-nums">{brl(m.in + m.forecast_in - m.out - m.forecast_out)}</span></div>
          <div className="mt-1 flex h-2 overflow-hidden rounded bg-black/5 dark:bg-white/5"><span className="bg-ok" style={{ width: `${(m.in * 100) / max}%` }} /><span className="bg-ok/40" style={{ width: `${(m.forecast_in * 100) / max}%` }} /></div>
          <div className="mt-0.5 flex h-2 overflow-hidden rounded bg-black/5 dark:bg-white/5"><span className="bg-alert" style={{ width: `${(m.out * 100) / max}%` }} /><span className="bg-alert/40" style={{ width: `${(m.forecast_out * 100) / max}%` }} /></div>
          <p className="text-xs muted">entrou {brl(m.in)}{m.forecast_in ? ` + previsto ${brl(m.forecast_in)}` : ''} · saiu {brl(m.out)}{m.forecast_out ? ` + previsto ${brl(m.forecast_out)}` : ''}</p></li>)}</ul></Box>
      </>}
    </>
  )
}

type Dre = { result: Record<string, number | null>; lines: { group: string; code: string | null; name: string; cents: number }[] }

function DreTab({ cat }: { cat: Cat }) {
  const { id } = usePanel()
  const [p, setP] = useState({ from: month0(), to: monthEnd(), basis: 'competence', center: '' })
  const r = useQuery({ queryKey: ['mc-fin-dre', id, p], queryFn: () => api<{ data: Dre }>(`/marceneiro/painel/${id}/financeiro-erp/dre?from=${p.from}&to=${p.to}&basis=${p.basis}${p.center ? `&cost_center_id=${p.center}` : ''}`) })
  const x = r.data?.data
  const line = (label: string, v: number | null | undefined, strong = false, neg = false) => <tr className={`border-t border-black/5 dark:border-white/10 ${strong ? 'font-black' : ''}`}><td className="py-1.5">{label}</td><td className={`text-right tabular-nums ${!neg && (v ?? 0) < 0 ? 'text-alert' : ''}`}>{(neg ? !!v : (v ?? 0) < 0) ? '−' : ''}{brl(Math.abs(v ?? 0))}</td></tr>
  const detail = (g: string) => x?.lines.filter((l) => l.group === g).map((l) => <tr key={`${g}${l.code}${l.name}`} className="text-xs muted"><td className="py-0.5 pl-4">{l.code} {l.name}</td><td className="text-right tabular-nums">{brl(l.cents)}</td></tr>)
  return (
    <>
      <div className="flex flex-wrap items-end gap-2"><Field label="De"><input type="date" value={p.from} onChange={(e) => setP({ ...p, from: e.target.value })} className="field w-auto" /></Field>
        <Field label="Até"><input type="date" value={p.to} onChange={(e) => setP({ ...p, to: e.target.value })} className="field w-auto" /></Field>
        <div className="flex gap-1 pb-1">{[['competence', 'Competência'], ['cash', 'Caixa']].map(([k, l]) => <button key={k} type="button" onClick={() => setP({ ...p, basis: k })} className={`chip ${p.basis === k ? 'chip-active' : ''}`}>{l}</button>)}</div>
        <Field label="Centro de custo"><select value={p.center} onChange={(e) => setP({ ...p, center: e.target.value })} className="field w-auto"><option value="">Todos</option>{cat.centers.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</select></Field></div>
      <p className="text-xs muted">{p.basis === 'competence' ? 'Competência: pelo mês a que o lançamento pertence, pago ou não.' : 'Caixa: pelo que de fato entrou e saiu no período.'} Adiantamentos, reembolsos e aportes ficam fora.</p>
      <ErrorNote error={r.error} />
      {x && <Box><table className="w-full text-sm"><tbody>
        {line('Receita bruta', x.result.revenue)}{detail('revenue')}{line('(−) Deduções', x.result.deductions, false, true)}{detail('deductions')}
        {line('Receita líquida', x.result.net_revenue, true)}{line('(−) Custos', x.result.cost, false, true)}{detail('cost')}
        {line(`Lucro bruto${x.result.gross_margin_pct != null ? ` (${x.result.gross_margin_pct.toLocaleString('pt-BR')}%)` : ''}`, x.result.gross_profit, true)}
        {line('(−) Despesas operacionais', x.result.expense, false, true)}{detail('expense')}{line(`Resultado operacional${x.result.operating_margin_pct != null ? ` (${x.result.operating_margin_pct.toLocaleString('pt-BR')}%)` : ''}`, x.result.operating_result, true)}
        {line('Resultado financeiro', x.result.financial)}{detail('financial')}{!!x.result.unclassified && line('Sem classificação', x.result.unclassified)}
        {line(`Resultado do período${x.result.net_margin_pct != null ? ` (${x.result.net_margin_pct.toLocaleString('pt-BR')}%)` : ''}`, x.result.result, true)}
      </tbody></table>
      {!!x.result.unclassified && <p className="mt-2 text-xs text-alert"><AlertTriangle size={12} className="inline" /> Há lançamentos sem plano de contas: classifique-os para o DRE ficar certo.</p>}
      <p className="mt-2 text-xs muted">Margem = resultado ÷ receita líquida. DRE gerencial — não substitui a contabilidade oficial.</p></Box>}
    </>
  )
}

function DelinqTab() {
  const { id, perms } = usePanel()
  const refresh = useRefresh()
  const r = useQuery({ queryKey: ['mc-fin-del', id], queryFn: () => api<{ data: { aging: { cents: Record<string, number>; count: Record<string, number>; total_cents: number }; customers: { counterparty: string; count: number; open_cents: number; oldest_due: string; ids: number[] }[] } }>(`/marceneiro/painel/${id}/financeiro-erp/inadimplencia`) })
  const [ren, setRen] = useState<{ who: string; ids: number[]; open: number } | null>(null)
  const [f, setF] = useState({ n: '3', first: isoDay(new Date(Date.now() + 7 * 864e5)), total: '', note: '' })
  const go = useMutation({ mutationFn: () => api(`/marceneiro/painel/${id}/financeiro-erp/renegociacoes`, { method: 'POST', body: { ids: ren!.ids, installments: Number(f.n), first_due_on: f.first, new_total_cents: f.total ? parseMoney(f.total) : null, note: f.note || null } }),
    onSuccess: () => { setRen(null); refresh() } })
  const x = r.data?.data
  const L: Record<string, string> = { '1_30': '1 a 30 dias', '31_60': '31 a 60', '61_90': '61 a 90', '90_plus': 'mais de 90' }
  return (
    <>
      <ErrorNote error={r.error} />
      {x && <><div className="grid grid-cols-2 gap-3 md:grid-cols-4">{Object.entries(L).map(([k, l]) => <div key={k} className="surface p-3"><p className="text-xs muted">{l}</p><p className={`text-lg font-black ${x.aging.cents[k] ? 'text-alert' : ''}`}>{brl(x.aging.cents[k])}</p><p className="text-xs muted">{x.aging.count[k]} título(s)</p></div>)}</div>
        {!x.customers.length && <Empty title="Ninguém em atraso." />}
        <ul className="space-y-2">{x.customers.map((c) => <li key={c.counterparty} className="surface flex flex-wrap items-center gap-2 p-3 text-sm"><b className="min-w-0 flex-1">{c.counterparty}</b><span className="muted">{c.count} título(s) · desde {d(c.oldest_due)}</span><b className="text-alert">{brl(c.open_cents)}</b>
          {can(perms, 'finance.manage') && <button type="button" onClick={() => setRen({ who: c.counterparty, ids: c.ids, open: c.open_cents })} className="btn-ghost min-h-9 text-sm">Renegociar</button>}</li>)}</ul></>}
      {ren && <Side title={`Renegociar — ${ren.who}`} onClose={() => setRen(null)}><form onSubmit={(e) => { e.preventDefault(); go.mutate() }} className="space-y-3 text-sm">
        <p>Em aberto: <b>{brl(ren.open)}</b> em {ren.ids.length} título(s). Eles ficam como “renegociados” (não somem) e viram as novas parcelas.</p>
        <div className="grid gap-2 sm:grid-cols-2"><Field label="Parcelas"><input inputMode="numeric" value={f.n} onChange={(e) => setF({ ...f, n: e.target.value.replace(/\D/g, '') })} className="field" /></Field>
          <Field label="1º vencimento"><input type="date" value={f.first} onChange={(e) => setF({ ...f, first: e.target.value })} className="field" /></Field></div>
        <Field label="Novo total (R$)" hint="Vazio = mesmo valor; com juros combinados, informe o total"><input inputMode="decimal" value={f.total} onChange={(e) => setF({ ...f, total: e.target.value })} placeholder={moneyInput(ren.open)} className="field" /></Field>
        <Field label="Combinado"><textarea rows={2} maxLength={500} value={f.note} onChange={(e) => setF({ ...f, note: e.target.value })} className="field" /></Field>
        <button disabled={go.isPending} className="btn-primary w-full">Renegociar</button><ErrorNote error={go.error} /></form></Side>}
    </>
  )
}

function CommissionsTab() {
  const { id, perms } = usePanel()
  const refresh = useRefresh()
  const [p, setP] = useState({ from: month0(), to: monthEnd(), due: monthEnd() })
  const [rates, setRates] = useState<Record<number, string>>({})
  const r = useQuery({ queryKey: ['mc-fin-com', id, p.from, p.to], queryFn: () => api<{ data: { user_id: number; name: string; pos_count: number; pos_cents: number; orders_count: number; orders_cents: number }[] }>(`/marceneiro/painel/${id}/financeiro-erp/comissoes?from=${p.from}&to=${p.to}`) })
  const pay = useMutation({ mutationFn: () => api<{ data: { ids: number[] } }>(`/marceneiro/painel/${id}/financeiro-erp/comissoes`, { method: 'POST', body: { from: p.from, to: p.to, due_on: p.due,
    rows: Object.entries(rates).filter(([, v]) => v).map(([u, v]) => ({ user_id: Number(u), rate_bp: Math.round(Number(v.replace(',', '.')) * 100) })) } }), onSuccess: () => { setRates({}); refresh() } })
  const rows = r.data?.data ?? []
  return (
    <>
      <div className="flex flex-wrap items-end gap-2"><Field label="Vendas de"><input type="date" value={p.from} onChange={(e) => setP({ ...p, from: e.target.value })} className="field w-auto" /></Field>
        <Field label="Até"><input type="date" value={p.to} onChange={(e) => setP({ ...p, to: e.target.value })} className="field w-auto" /></Field>
        <Field label="Pagar em"><input type="date" value={p.due} onChange={(e) => setP({ ...p, due: e.target.value })} className="field w-auto" /></Field></div>
      <p className="text-xs muted">Vendas do balcão e pedidos pagos por vendedor. O percentual é da sua marcenaria: informe e gere as contas a pagar.</p>
      <ErrorNote error={r.error ?? pay.error} />
      {r.data && !rows.length && <Empty title="Nenhuma venda com vendedor no período." />}
      {!!rows.length && <div className="surface overflow-x-auto p-0"><table className="w-full text-sm"><thead><tr className="text-left muted"><th className="p-3">Vendedor</th><th className="text-right">Balcão</th><th className="text-right">Pedidos</th><th className="w-28 px-3">%</th><th className="pr-3 text-right">Comissão</th></tr></thead>
        <tbody>{rows.map((x) => { const pct = Number((rates[x.user_id] ?? '').replace(',', '.')) || 0; return <tr key={x.user_id} className="border-t border-black/5 dark:border-white/10"><td className="p-3">{x.name}</td>
          <td className="text-right tabular-nums">{brl(x.pos_cents)} <span className="text-xs muted">({x.pos_count})</span></td><td className="text-right tabular-nums">{brl(x.orders_cents)} <span className="text-xs muted">({x.orders_count})</span></td>
          <td className="px-3"><input aria-label={`Percentual de ${x.name}`} inputMode="decimal" value={rates[x.user_id] ?? ''} onChange={(e) => setRates({ ...rates, [x.user_id]: e.target.value.replace(/[^\d,]/g, '') })} className="field min-h-9 text-right" /></td>
          <td className="pr-3 text-right font-bold tabular-nums">{pct ? brl(Math.round(((x.pos_cents + x.orders_cents) * pct) / 100)) : ''}</td></tr> })}</tbody></table></div>}
      {can(perms, 'finance.manage') && Object.values(rates).some(Boolean) && <button type="button" onClick={() => pay.mutate()} disabled={pay.isPending} className="btn-primary min-h-10">Gerar contas a pagar de comissão</button>}
      {pay.data && <p className="text-sm text-ok">{pay.data.data.ids.length} conta(s) a pagar criada(s).</p>}
    </>
  )
}

function SetupTab({ cat }: { cat: Cat }) {
  const { id, perms } = usePanel()
  const refresh = useRefresh()
  const manage = can(perms, 'finance.manage')
  const [ch, setCh] = useState({ code: '', name: '', group: 'expense' })
  const [cc, setCc] = useState({ code: '', name: '' })
  const [rc, setRc] = useState({ kind: 'payable', description: '', amount: '', frequency: 'monthly', next_on: isoDay(new Date()), chart: '', counterparty: '' })
  const post = useMutation({ mutationFn: (v: { path: string; body: Record<string, unknown>; method?: string }) => api(`/marceneiro/painel/${id}/financeiro-erp/${v.path}`, { method: v.method ?? 'POST', body: v.body }), onSuccess: refresh })
  const byGroup = useMemo(() => Object.entries(cat.groups).map(([g, l]) => [g, l, cat.chart.filter((c) => c.dre_group === g)] as const), [cat])
  return (
    <>
      <ErrorNote error={post.error} />
      <div className="grid gap-3 lg:grid-cols-2">
        <Box><h3 className="font-black">Plano de contas</h3><p className="text-xs muted">Modelo gerencial inicial — ajuste com seu contador. Não traz alíquotas.</p>
          {byGroup.map(([g, l, list]) => <div key={g} className="mt-2"><p className="text-xs font-bold uppercase muted">{l}</p><ul className="text-sm">{list.map((c) => <li key={c.id} className={`flex items-center gap-2 py-0.5 ${c.active ? '' : 'opacity-50'}`}><span className="w-10 tabular-nums muted">{c.code}</span><span className="flex-1">{c.name}</span>
            {manage && <button type="button" onClick={() => post.mutate({ path: `plano-de-contas/${c.id}`, method: 'PUT', body: { active: !c.active } })} className="text-xs underline">{c.active ? 'desativar' : 'ativar'}</button>}</li>)}</ul></div>)}
          {manage && <form onSubmit={(e) => { e.preventDefault(); post.mutate({ path: 'plano-de-contas', body: { code: ch.code, name: ch.name, dre_group: ch.group } }, { onSuccess: () => setCh({ code: '', name: '', group: ch.group }) }) }} className="mt-3 flex flex-wrap gap-2">
            <input required placeholder="4.11" value={ch.code} onChange={(e) => setCh({ ...ch, code: e.target.value })} className="field w-20" /><input required placeholder="Nome da conta" value={ch.name} onChange={(e) => setCh({ ...ch, name: e.target.value })} className="field min-w-40 flex-1" />
            <select value={ch.group} onChange={(e) => setCh({ ...ch, group: e.target.value })} className="field w-auto">{Object.entries(cat.groups).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select><button className="btn-ghost min-h-11"><Plus size={16} /></button></form>}</Box>
        <div className="space-y-3">
          <Box><h3 className="font-black">Centros de custo</h3><ul className="mt-1 text-sm">{cat.centers.map((c) => <li key={c.id} className={c.active ? '' : 'opacity-50'}><span className="muted">{c.code}</span> {c.name}</li>)}</ul>
            {manage && <form onSubmit={(e) => { e.preventDefault(); post.mutate({ path: 'centros-de-custo', body: cc }, { onSuccess: () => setCc({ code: '', name: '' }) }) }} className="mt-2 flex gap-2">
              <input required placeholder="Código" value={cc.code} onChange={(e) => setCc({ ...cc, code: e.target.value })} className="field w-24" /><input required placeholder="Nome" value={cc.name} onChange={(e) => setCc({ ...cc, name: e.target.value })} className="field" /><button className="btn-ghost min-h-11"><Plus size={16} /></button></form>}</Box>
          <Box><h3 className="font-black">Receitas e despesas recorrentes</h3><p className="text-xs muted">Os títulos dos próximos 60 dias são criados sozinhos.</p>
            <ul className="mt-1 text-sm">{cat.recurrences.map((x) => <li key={x.id} className={`flex items-center gap-2 py-0.5 ${x.active ? '' : 'opacity-50'}`}><span className="flex-1">{x.description} · {brl(x.amount_cents)} · {x.frequency === 'monthly' ? 'mensal' : x.frequency === 'weekly' ? 'semanal' : 'anual'} · próxima {d(x.next_on)}</span>
              {manage && x.active && <button type="button" onClick={() => post.mutate({ path: `recorrencias/${x.id}`, method: 'PUT', body: { active: false } })} className="text-xs underline">encerrar</button>}</li>)}</ul>
            {manage && <form onSubmit={(e) => { e.preventDefault(); post.mutate({ path: 'recorrencias', body: { kind: rc.kind, description: rc.description, amount_cents: parseMoney(rc.amount), frequency: rc.frequency, next_on: rc.next_on, chart_account_id: rc.chart ? Number(rc.chart) : null, counterparty: rc.counterparty || null } }, { onSuccess: () => setRc({ ...rc, description: '', amount: '' }) }) }} className="mt-2 grid gap-2 sm:grid-cols-2">
              <select value={rc.kind} onChange={(e) => setRc({ ...rc, kind: e.target.value })} className="field"><option value="payable">Despesa</option><option value="receivable">Receita</option></select>
              <input required placeholder="Descrição (ex.: Aluguel do galpão)" value={rc.description} onChange={(e) => setRc({ ...rc, description: e.target.value })} className="field" />
              <input required inputMode="decimal" placeholder="Valor (R$)" value={rc.amount} onChange={(e) => setRc({ ...rc, amount: e.target.value })} className="field" />
              <select value={rc.frequency} onChange={(e) => setRc({ ...rc, frequency: e.target.value })} className="field"><option value="monthly">Mensal</option><option value="weekly">Semanal</option><option value="yearly">Anual</option></select>
              <input type="date" aria-label="Primeiro vencimento" value={rc.next_on} onChange={(e) => setRc({ ...rc, next_on: e.target.value })} className="field" />
              <ChartSelect chart={cat.chart} value={rc.chart} onChange={(v) => setRc({ ...rc, chart: v })} kind={rc.kind} />
              <button className="btn-primary min-h-11 sm:col-span-2"><Plus size={16} /> Recorrência</button></form>}</Box>
        </div>
      </div>
    </>
  )
}

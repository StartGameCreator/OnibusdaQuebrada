import { Fragment, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Calculator, Plus, Send, Trash2 } from 'lucide-react'
import { api } from '@/services/api'
import { brl, dateTime, parseMoney } from '@/lib'
import { ErrorNote, Field } from './Bits'
import type { ProjectView, QuoteCalc, QuoteV } from '@/types'

const KIND: Record<string, string> = { labor: 'Mão de obra', design: 'Projeto', assembly: 'Montagem', transport: 'Frete', travel: 'Deslocamento', finishing: 'Acabamento', cutting: 'Corte', drilling: 'Furação', machining: 'Usinagem', fee: 'Taxa' }
type Line = { kind: string; description: string; quantity: string; unit: string; price: string }
const pct = (bp: string) => Math.round(Number(bp.replace(',', '.') || 0) * 100)

/** Orçamento do projeto (fase 4): materiais vêm da lista de materiais; serviços, indiretos, margem, imposto e desconto são da marcenaria. */
export function QuoteEditor({ w, p }: { w: number; p: ProjectView }) {
  const base = `/marceneiro/painel/${w}/projetos/${p.id}`
  const qc = useQueryClient()
  const list = useQuery({ queryKey: ['mcq-quotes', base], queryFn: () => api<{ data: QuoteV[]; modes: Record<string, string> }>(`${base}/orcamentos`) })
  const [mode, setMode] = useState('full')
  const [lines, setLines] = useState<Line[]>([{ kind: 'labor', description: 'Fabricação', quantity: '', unit: 'h', price: '' }, { kind: 'assembly', description: 'Montagem no local', quantity: '', unit: 'h', price: '' }])
  const [f, setF] = useState({ overhead: '', margin: '', tax: '', discount: '', notes: '' })
  const body = () => ({ commercial_mode: mode, services: lines.filter((l) => l.quantity && l.price).map((l) => ({ kind: l.kind, description: l.description || KIND[l.kind], quantity: Number(l.quantity.replace(',', '.')), unit: l.unit, unit_price_cents: parseMoney(l.price) ?? 0 })),
    overhead_bp: pct(f.overhead), margin_bp: pct(f.margin), tax_bp: pct(f.tax), discount_cents: parseMoney(f.discount) ?? 0, notes: f.notes || null })
  const prev = useMutation({ mutationFn: () => api<{ data: QuoteCalc }>(`${base}/orcamentos/previa`, { method: 'POST', body: body() }) })
  const save = useMutation({ mutationFn: () => api<{ data: QuoteV }>(`${base}/orcamentos`, { method: 'POST', body: body() }), onSuccess: () => qc.invalidateQueries({ queryKey: ['mcq-quotes', base] }) })
  const send = useMutation({ mutationFn: (id: number) => api(`/marceneiro/painel/${w}/orcamentos/${id}/enviar`, { method: 'POST' }), onSuccess: () => { void qc.invalidateQueries({ queryKey: ['mcq-quotes', base] }); void qc.invalidateQueries({ queryKey: ['mcq-project'] }) } })
  const c = prev.data?.data
  const modes = list.data?.modes ?? { full: 'Móvel fabricado e montado' }
  return (
    <div className="space-y-4">
      <div className="grid gap-3 sm:grid-cols-2">
        <Field label="Modalidade"><select value={mode} onChange={(e) => setMode(e.target.value)} className="field">{Object.entries(modes).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></Field>
        <p className="self-end text-xs muted">Materiais entram pela lista de materiais (catálogo + plano de corte). Item sem preço bloqueia o orçamento.</p>
      </div>
      <div className="space-y-2">
        <p className="label">Serviços</p>
        {lines.map((l, i) => (
          <div key={i} className="grid grid-cols-2 gap-2 sm:grid-cols-[150px_1fr_90px_70px_110px_40px]">
            <select aria-label="Tipo" value={l.kind} onChange={(e) => setLines(lines.map((x, j) => (j === i ? { ...x, kind: e.target.value } : x)))} className="field min-h-10">{Object.entries(KIND).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select>
            <input aria-label="Descrição" value={l.description} onChange={(e) => setLines(lines.map((x, j) => (j === i ? { ...x, description: e.target.value } : x)))} maxLength={200} className="field min-h-10" />
            <input aria-label="Quantidade" inputMode="decimal" placeholder="Qtd." value={l.quantity} onChange={(e) => setLines(lines.map((x, j) => (j === i ? { ...x, quantity: e.target.value } : x)))} className="field min-h-10" />
            <input aria-label="Unidade" value={l.unit} onChange={(e) => setLines(lines.map((x, j) => (j === i ? { ...x, unit: e.target.value } : x)))} maxLength={8} className="field min-h-10" />
            <input aria-label="Preço unitário" inputMode="decimal" placeholder="R$ unit." value={l.price} onChange={(e) => setLines(lines.map((x, j) => (j === i ? { ...x, price: e.target.value } : x)))} className="field min-h-10" />
            <button type="button" onClick={() => setLines(lines.filter((_, j) => j !== i))} aria-label="Remover linha" className="rounded-lg p-2 hover:bg-black/5"><Trash2 size={16} /></button>
          </div>
        ))}
        <button type="button" onClick={() => setLines([...lines, { kind: 'transport', description: '', quantity: '1', unit: 'un', price: '' }])} className="btn-ghost min-h-9 text-sm"><Plus size={14} /> Linha</button>
      </div>
      <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
        <Field label="Custos indiretos (%)"><input inputMode="decimal" value={f.overhead} onChange={(e) => setF({ ...f, overhead: e.target.value })} className="field min-h-10" placeholder="0" /></Field>
        <Field label="Margem (%)"><input inputMode="decimal" value={f.margin} onChange={(e) => setF({ ...f, margin: e.target.value })} className="field min-h-10" placeholder="0" /></Field>
        <Field label="Imposto sobre o preço (%)"><input inputMode="decimal" value={f.tax} onChange={(e) => setF({ ...f, tax: e.target.value })} className="field min-h-10" placeholder="0" /></Field>
        <Field label="Desconto (R$)"><input inputMode="decimal" value={f.discount} onChange={(e) => setF({ ...f, discount: e.target.value })} className="field min-h-10" placeholder="0,00" /></Field>
      </div>
      <Field label="Observações para o cliente"><textarea value={f.notes} onChange={(e) => setF({ ...f, notes: e.target.value })} rows={2} maxLength={3000} className="field py-2" placeholder="Prazo, condições, o que não está incluso…" /></Field>
      <div className="flex flex-wrap gap-2"><button onClick={() => prev.mutate()} disabled={prev.isPending} className="btn-ghost"><Calculator size={16} /> Calcular</button><button onClick={() => save.mutate()} disabled={save.isPending} className="btn-primary">Salvar orçamento (rascunho)</button></div>
      <ErrorNote error={prev.error ?? save.error ?? send.error} />
      {c && <div className="rounded-2xl bg-black/[0.03] p-4 text-sm dark:bg-white/5">
        {c.errors.map((e, i) => <p key={i} className="text-alert">{e.message}</p>)}
        <dl className="grid grid-cols-2 gap-1 sm:max-w-md">
          {([['Custo (materiais + serviços)', c.totals.cost_cents], ['Custos indiretos', c.totals.overhead_cents], ['Margem', c.totals.margin_cents], ['Desconto', -c.totals.discount_cents], ['Imposto', c.totals.tax_cents]] as const).map(([k, v]) => <Fragment key={k}><dt>{k}</dt><dd className="text-right tabular-nums">{brl(v)}</dd></Fragment>)}
          <dt className="font-black">Preço ao cliente</dt><dd className="text-right font-black tabular-nums">{brl(c.totals.total_cents)}</dd>
          <dt className="muted">Comissão da plataforma{c.totals.commission_bp ? ` (${(c.totals.commission_bp / 100).toLocaleString('pt-BR')}%)` : ''}</dt><dd className="text-right tabular-nums muted">−{brl(c.totals.commission_cents)}</dd>
          <dt className="font-bold">Você recebe</dt><dd className="text-right font-bold tabular-nums">{brl(c.totals.workshop_receives_cents)}</dd>
        </dl><p className="mt-1 text-xs muted">{c.note}</p>
      </div>}
      {!!list.data?.data.length && <div>
        <p className="label">Orçamentos</p>
        <ul className="divide-y divide-black/5 text-sm dark:divide-white/10">{list.data.data.map((q) => (
          <li key={q.id} className="flex flex-wrap items-center gap-2 py-2"><b>{q.number} v{q.version}</b><span className="chip min-h-6 text-xs">{q.status_label}</span><span>{q.commercial_mode_label}</span>
            <span className="ml-auto tabular-nums font-bold">{brl(q.total_cents)}</span><span className="text-xs muted">recebe {brl(q.workshop_receives_cents ?? 0)} · válido até {q.valid_until?.split('-').reverse().join('/')}{q.sent_at ? ` · enviado ${dateTime(q.sent_at)}` : ''}</span>
            {q.status === 'draft' && <button onClick={() => send.mutate(q.id)} disabled={send.isPending || p.is_preliminary} title={p.is_preliminary ? 'Valide o projeto antes' : undefined} className="btn-dark min-h-9 text-sm"><Send size={14} /> Enviar ao cliente</button>}</li>
        ))}</ul>
        {p.is_preliminary && <p className="text-xs text-amber-700">Envio liberado só depois da validação técnica.</p>}
      </div>}
    </div>
  )
}


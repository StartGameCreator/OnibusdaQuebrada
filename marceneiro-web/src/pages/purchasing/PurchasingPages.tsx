import { useMemo, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { FileUp, Pencil, Plus, Star, Trash2, X } from 'lucide-react'
import { api, apiUpload } from '@/services/api'
import { brl, can, moneyInput, parseMoney } from '@/lib'
import { Box, Empty, ErrorNote, Field } from '@/components/Bits'
import { usePanel } from '@/pages/PanelPages'

type Vendor = { id: number; name: string; document_masked: string | null; contact_name: string | null; phone: string | null; email: string | null; city: string | null; payment_terms: string | null
  lead_time_days: number | null; notes: string | null; active: boolean; rating: number | null; ratings: number }
type ItemType = 'product' | 'material' | 'hardware'
type CatItem = { type: ItemType; id: number; name: string; unit: string }
type PoItem = { id?: number; item_type: ItemType; item_id: number; description: string; unit?: string; quantity: number; received_quantity?: number; unit_cost_cents: number; total_cents?: number }
type Po = { id: number; code: string; vendor_id: number; vendor: string | null; status: string; total_cents: number; expected_on: string | null; installments: number; first_due_days: number; notes: string | null
  created_at: string | null; items?: PoItem[]; receipts?: { id: number; code: string; total_cents: number; nfe_number: string | null; at: string | null }[] }

const PO_ST: Record<string, [string, string]> = { draft: ['Rascunho', ''], pending_approval: ['Aguardando aprovação', 'border-amber-500 text-amber-700 dark:text-amber-300'], approved: ['Aprovado', 'border-ok text-ok'],
  sent: ['Enviado ao fornecedor', 'border-blue-500 text-blue-700 dark:text-blue-300'], partial: ['Recebido em parte', 'border-amber-500 text-amber-700 dark:text-amber-300'], received: ['Recebido', 'border-ok text-ok'], cancelled: ['Cancelado', 'border-alert text-alert'] }
const TYPE: Record<ItemType, string> = { material: 'Material', hardware: 'Ferragem', product: 'Produto' }
const dt = (iso: string | null) => (iso ? (/^\d{4}-\d{2}-\d{2}$/.test(iso) ? iso.split('-').reverse().join('/') : new Date(iso).toLocaleDateString('pt-BR')) : '')

function useVendors(id: number) {
  return useQuery({ queryKey: ['mc-vendors', id], queryFn: () => api<{ data: Vendor[] }>(`/marceneiro/painel/${id}/compras/fornecedores`) })
}

/** Catálogo comprável: materiais e ferragens do catálogo técnico + produtos de venda. */
function useItems(id: number): CatItem[] {
  const mats = useQuery({ queryKey: ['mcq-materials', id], retry: false, queryFn: () => api<{ data: { id: number; name: string; sale_unit: string }[] }>(`/marceneiro/painel/${id}/catalogo/materiais`) })
  const hw = useQuery({ queryKey: ['mcq-hardware', id], retry: false, queryFn: () => api<{ data: { id: number; name: string }[] }>(`/marceneiro/painel/${id}/catalogo/ferragens`) })
  const prods = useQuery({ queryKey: ['mc-pos-products', id, ''], retry: false, queryFn: () => api<{ data: { id: number; name: string; unit: string }[] }>(`/marceneiro/painel/${id}/pdv/produtos?q=`) })
  return useMemo(() => [
    ...(mats.data?.data ?? []).map((m) => ({ type: 'material' as const, id: m.id, name: m.name, unit: m.sale_unit === 'm' ? 'm' : 'chapa' })),
    ...(hw.data?.data ?? []).map((h) => ({ type: 'hardware' as const, id: h.id, name: h.name, unit: 'un' })),
    ...(prods.data?.data ?? []).map((p) => ({ type: 'product' as const, id: p.id, name: p.name, unit: p.unit })),
  ], [mats.data, hw.data, prods.data])
}

function ItemSelect({ items, value, onChange }: { items: CatItem[]; value: { type: ItemType; id: number } | null; onChange: (i: CatItem) => void }) {
  const [q, setQ] = useState('')
  const cur = value ? items.find((i) => i.type === value.type && i.id === value.id) : undefined
  const hits = q.trim().length >= 2 ? items.filter((i) => i.name.toLowerCase().includes(q.toLowerCase())).slice(0, 10) : []
  if (cur && !q) return <button type="button" onClick={() => setQ(' ')} className="w-full text-left"><b>{cur.name}</b> <span className="text-xs muted">{TYPE[cur.type]}</span></button>
  return <div className="relative"><input aria-label="Buscar item" autoFocus={!!cur} value={q.trimStart()} onChange={(e) => setQ(e.target.value)} placeholder="Buscar chapa, ferragem ou produto" className="field min-h-10" />
    {!!hits.length && <ul className="absolute z-20 mt-1 w-full rounded-xl border border-black/10 bg-white shadow-lg dark:border-white/15 dark:bg-neutral-900">{hits.map((i) => <li key={`${i.type}${i.id}`}>
      <button type="button" onClick={() => { onChange(i); setQ('') }} className="w-full px-3 py-2 text-left text-sm hover:bg-black/5 dark:hover:bg-white/10">{i.name} <span className="muted">· {TYPE[i.type]}</span></button></li>)}</ul>}</div>
}

// ------------------------------------------------------------------ fornecedores

export function PanelVendors() {
  const { id, perms } = usePanel()
  const qc = useQueryClient()
  const r = useVendors(id)
  const blank = { name: '', document: '', contact_name: '', phone: '', email: '', city: '', payment_terms: '', lead_time_days: '', notes: '', active: true }
  const [f, setF] = useState<(typeof blank & { id?: number; masked?: string | null }) | null>(null)
  const save = useMutation({ mutationFn: () => api(`/marceneiro/painel/${id}/compras/fornecedores${f?.id ? `/${f.id}` : ''}`, { method: f?.id ? 'PUT' : 'POST', body: {
    name: f!.name, ...(f!.document ? { document: f!.document } : {}), contact_name: f!.contact_name || null, phone: f!.phone || null, email: f!.email || null, city: f!.city || null,
    payment_terms: f!.payment_terms || null, lead_time_days: f!.lead_time_days ? Number(f!.lead_time_days) : null, notes: f!.notes || null, active: f!.active } }),
    onSuccess: () => { setF(null); void qc.invalidateQueries({ queryKey: ['mc-vendors', id] }) } })
  if (!can(perms, 'purchasing.manage')) return <Empty title="Seu acesso não inclui compras." />
  return (
    <>
      <div className="flex items-center gap-2"><h2 className="text-xl font-black">Fornecedores</h2><button type="button" onClick={() => setF({ ...blank })} className="btn-primary ml-auto min-h-10 text-sm"><Plus size={16} /> Novo fornecedor</button></div>
      <p className="text-sm muted">Seus fornecedores (privados da marcenaria). Para pedir cotação aos fornecedores da plataforma, use Cotações.</p>
      <ErrorNote error={r.error} />
      {f && <Box><form onSubmit={(e) => { e.preventDefault(); save.mutate() }} className="grid gap-3 md:grid-cols-3">
        <Field label="Nome" className="md:col-span-2"><input required minLength={2} maxLength={160} value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} className="field" /></Field>
        <Field label="CNPJ ou CPF" hint={f.masked ? `Atual: ${f.masked}. Vazio = manter.` : 'Usado para reconhecer a NF-e.'}><input inputMode="numeric" value={f.document} onChange={(e) => setF({ ...f, document: e.target.value })} className="field" /></Field>
        <Field label="Contato"><input maxLength={120} value={f.contact_name} onChange={(e) => setF({ ...f, contact_name: e.target.value })} className="field" /></Field>
        <Field label="Telefone"><input inputMode="tel" value={f.phone} onChange={(e) => setF({ ...f, phone: e.target.value })} className="field" /></Field>
        <Field label="E-mail"><input type="email" value={f.email} onChange={(e) => setF({ ...f, email: e.target.value })} className="field" /></Field>
        <Field label="Cidade"><input maxLength={80} value={f.city} onChange={(e) => setF({ ...f, city: e.target.value })} className="field" /></Field>
        <Field label="Condições de pagamento"><input maxLength={120} value={f.payment_terms} onChange={(e) => setF({ ...f, payment_terms: e.target.value })} placeholder="Ex.: 30/60 dias" className="field" /></Field>
        <Field label="Prazo de entrega (dias)"><input inputMode="numeric" value={f.lead_time_days} onChange={(e) => setF({ ...f, lead_time_days: e.target.value.replace(/\D/g, '') })} className="field" /></Field>
        <Field label="Observações" className="md:col-span-3"><textarea maxLength={2000} rows={2} value={f.notes} onChange={(e) => setF({ ...f, notes: e.target.value })} className="field py-2" /></Field>
        {f.id && <label className="flex items-center gap-2"><input type="checkbox" checked={f.active} onChange={(e) => setF({ ...f, active: e.target.checked })} /> Ativo</label>}
        <ErrorNote error={save.error} />
        <div className="flex gap-2 md:col-span-3"><button className="btn-primary" disabled={save.isPending}>Salvar</button><button type="button" onClick={() => setF(null)} className="btn-ghost">Cancelar</button></div>
      </form></Box>}
      {r.data && !r.data.data.length ? <Empty title="Nenhum fornecedor ainda." /> : <ul className="grid gap-3 md:grid-cols-2">{r.data?.data.map((v) => (
        <li key={v.id} className={`surface p-4 ${v.active ? '' : 'opacity-60'}`}>
          <div className="flex items-start gap-2"><div className="flex-1"><b>{v.name}</b><p className="text-sm muted">{[v.document_masked, v.city, v.contact_name].filter(Boolean).join(' · ')}</p></div>
            {v.rating != null && <span className="flex items-center gap-1 text-sm font-bold"><Star size={14} className="fill-star text-star" /> {v.rating.toLocaleString('pt-BR')} <span className="font-normal muted">({v.ratings})</span></span>}
            <button type="button" onClick={() => setF({ id: v.id, masked: v.document_masked, name: v.name, document: '', contact_name: v.contact_name ?? '', phone: v.phone ?? '', email: v.email ?? '', city: v.city ?? '',
              payment_terms: v.payment_terms ?? '', lead_time_days: v.lead_time_days?.toString() ?? '', notes: v.notes ?? '', active: v.active })} aria-label={`Editar ${v.name}`} className="rounded-lg p-2 hover:bg-black/5 dark:hover:bg-white/10"><Pencil size={16} /></button></div>
          <p className="mt-1 text-sm">{[v.phone, v.email].filter(Boolean).join(' · ')}</p>
          {(v.payment_terms || v.lead_time_days != null) && <p className="text-sm muted">{[v.payment_terms, v.lead_time_days != null ? `entrega em ${v.lead_time_days} dia(s)` : null].filter(Boolean).join(' · ')}</p>}
        </li>))}</ul>}
    </>
  )
}

// ------------------------------------------------------------------ compras

export function PanelPurchases() {
  const { perms } = usePanel()
  const [tab, setTab] = useState<'pedidos' | 'receber' | 'recebimentos' | 'sugestoes'>('pedidos')
  const [receivePo, setReceivePo] = useState<Po | null>(null)
  if (!can(perms, 'purchasing.manage')) return <Empty title="Seu acesso não inclui compras." />
  return (
    <>
      <h2 className="text-xl font-black">Compras</h2>
      <div role="tablist" className="flex flex-wrap gap-1">{(['pedidos', 'receber', 'recebimentos', 'sugestoes'] as const).map((t) => (
        <button key={t} role="tab" aria-selected={tab === t} onClick={() => { setTab(t); if (t !== 'receber') setReceivePo(null) }} className={`chip ${tab === t ? 'chip-active' : ''}`}>
          {t === 'pedidos' ? 'Pedidos de compra' : t === 'receber' ? 'Receber mercadoria' : t === 'recebimentos' ? 'Recebimentos' : 'Sugestão de compra'}</button>))}</div>
      {tab === 'pedidos' ? <Orders onReceive={(po) => { setReceivePo(po); setTab('receber') }} /> : tab === 'receber' ? <Receive po={receivePo} onDone={() => { setReceivePo(null); setTab('recebimentos') }} />
        : tab === 'recebimentos' ? <Receipts /> : <Suggestions onCreated={() => setTab('pedidos')} />}
    </>
  )
}

function Orders({ onReceive }: { onReceive: (po: Po) => void }) {
  const { id } = usePanel()
  const qc = useQueryClient()
  const r = useQuery({ queryKey: ['mc-pos-orders', id], queryFn: () => api<{ data: Po[]; meta: { can_approve: boolean } }>(`/marceneiro/painel/${id}/compras/pedidos`) })
  const vendors = useVendors(id)
  const items = useItems(id)
  const [f, setF] = useState<{ id?: number; vendor_id: string; expected_on: string; installments: string; first_due_days: string; notes: string; items: PoItem[] } | null>(null)
  const [open, setOpen] = useState<number | null>(null)
  const refresh = () => { void qc.invalidateQueries({ queryKey: ['mc-pos-orders', id] }); void qc.invalidateQueries({ queryKey: ['mc-po', id] }) }
  const save = useMutation({ mutationFn: () => api<{ data: Po }>(`/marceneiro/painel/${id}/compras/pedidos${f?.id ? `/${f.id}` : ''}`, { method: f?.id ? 'PUT' : 'POST', body: {
    vendor_id: Number(f!.vendor_id), expected_on: f!.expected_on || null, installments: Number(f!.installments) || 1, first_due_days: Number(f!.first_due_days) || 0, notes: f!.notes || null,
    items: f!.items.filter((i) => i.item_id).map((i) => ({ item_type: i.item_type, item_id: i.item_id, quantity: i.quantity, unit_cost_cents: i.unit_cost_cents })) } }),
    onSuccess: (x) => { setF(null); setOpen(x.data.id); refresh() } })
  const act = useMutation({ mutationFn: (v: { po: number; action: string; note?: string }) => api(`/marceneiro/painel/${id}/compras/pedidos/${v.po}/${v.action}`, { method: 'POST', body: v.note ? { note: v.note } : {} }), onSuccess: refresh })
  const po = useQuery({ queryKey: ['mc-po', id, open], enabled: !!open, queryFn: () => api<{ data: Po }>(`/marceneiro/painel/${id}/compras/pedidos/${open}`) })
  const lastPrice = async (i: CatItem) => {
    try { const h = await api<{ data: { history: { unit_cost_cents: number }[] } }>(`/marceneiro/painel/${id}/compras/precos?item_type=${i.type}&item_id=${i.id}`); return h.data.history[0]?.unit_cost_cents ?? 0 } catch { return 0 }
  }
  const total = f?.items.reduce((a, i) => a + Math.round(i.quantity * i.unit_cost_cents), 0) ?? 0
  const p = po.data?.data
  return (
    <>
      <div className="flex"><button type="button" onClick={() => setF({ vendor_id: '', expected_on: '', installments: '1', first_due_days: '30', notes: '', items: [{ item_type: 'material', item_id: 0, description: '', quantity: 1, unit_cost_cents: 0 }] })}
        disabled={!vendors.data?.data.length} className="btn-primary ml-auto min-h-10 text-sm"><Plus size={16} /> Novo pedido</button></div>
      {vendors.data && !vendors.data.data.length && <p className="text-sm muted">Cadastre um fornecedor primeiro (menu Fornecedores).</p>}
      <ErrorNote error={r.error ?? act.error} />
      {f && <Box><form onSubmit={(e) => { e.preventDefault(); save.mutate() }} className="space-y-3">
        <div className="grid gap-3 md:grid-cols-4">
          <Field label="Fornecedor" className="md:col-span-2"><select required value={f.vendor_id} onChange={(e) => setF({ ...f, vendor_id: e.target.value })} className="field"><option value="">Escolha</option>{vendors.data?.data.filter((v) => v.active).map((v) => <option key={v.id} value={v.id}>{v.name}</option>)}</select></Field>
          <Field label="Previsão de entrega"><input type="date" value={f.expected_on} onChange={(e) => setF({ ...f, expected_on: e.target.value })} className="field" /></Field>
          <Field label="Parcelas / 1º vencimento (dias)"><div className="flex gap-2"><input aria-label="Parcelas" inputMode="numeric" value={f.installments} onChange={(e) => setF({ ...f, installments: e.target.value.replace(/\D/g, '') })} className="field" />
            <input aria-label="Dias até o primeiro vencimento" inputMode="numeric" value={f.first_due_days} onChange={(e) => setF({ ...f, first_due_days: e.target.value.replace(/\D/g, '') })} className="field" /></div></Field>
        </div>
        <table className="w-full text-sm"><thead><tr className="text-left muted"><th>Item</th><th className="w-24 text-right">Qtd.</th><th className="w-32 text-right">Custo unit. (R$)</th><th className="w-28 text-right">Total</th><th className="w-8" /></tr></thead>
          <tbody>{f.items.map((it, n) => <tr key={n} className="align-top">
            <td className="py-1 pr-2"><ItemSelect items={items} value={it.item_id ? { type: it.item_type, id: it.item_id } : null} onChange={(i) => { void lastPrice(i).then((c) => setF((x) => x && ({ ...x, items: x.items.map((y, k) => (k === n ? { ...y, item_type: i.type, item_id: i.id, description: i.name, unit_cost_cents: y.unit_cost_cents || c } : y)) }))) }} /></td>
            <td className="py-1"><input aria-label="Quantidade" inputMode="decimal" value={String(it.quantity).replace('.', ',')} onChange={(e) => { const q = Number(e.target.value.replace(',', '.')); setF({ ...f, items: f.items.map((y, k) => (k === n ? { ...y, quantity: q || 0 } : y)) }) }} className="field min-h-10 text-right" /></td>
            <td className="py-1"><input aria-label="Custo unitário" inputMode="decimal" defaultValue={moneyInput(it.unit_cost_cents)} key={`${it.item_id}-${it.unit_cost_cents}`} onBlur={(e) => setF({ ...f, items: f.items.map((y, k) => (k === n ? { ...y, unit_cost_cents: parseMoney(e.target.value) ?? 0 } : y)) })} className="field min-h-10 text-right" /></td>
            <td className="py-1 text-right tabular-nums leading-10">{brl(Math.round(it.quantity * it.unit_cost_cents))}</td>
            <td><button type="button" onClick={() => setF({ ...f, items: f.items.filter((_, k) => k !== n) })} aria-label="Tirar item" className="p-2"><Trash2 size={14} /></button></td></tr>)}</tbody></table>
        <div className="flex items-center gap-2"><button type="button" onClick={() => setF({ ...f, items: [...f.items, { item_type: 'material', item_id: 0, description: '', quantity: 1, unit_cost_cents: 0 }] })} className="btn-ghost min-h-10 text-sm"><Plus size={14} /> Item</button>
          <b className="ml-auto text-lg">{brl(total)}</b></div>
        <Field label="Observações"><textarea maxLength={2000} rows={2} value={f.notes} onChange={(e) => setF({ ...f, notes: e.target.value })} className="field py-2" /></Field>
        <ErrorNote error={save.error} />
        <div className="flex gap-2"><button className="btn-primary" disabled={save.isPending}>Salvar rascunho</button><button type="button" onClick={() => setF(null)} className="btn-ghost">Cancelar</button></div>
      </form></Box>}
      {r.data && !r.data.data.length && !f ? <Empty title="Nenhum pedido de compra." /> : <ul className="surface divide-y divide-black/5 p-0 dark:divide-white/10">{r.data?.data.map((x) => (
        <li key={x.id}><button type="button" onClick={() => setOpen(open === x.id ? null : x.id)} className="flex w-full flex-wrap items-center gap-2 p-4 text-left hover:bg-black/5 dark:hover:bg-white/5">
          <b>{x.code}</b><span className={`chip ${PO_ST[x.status]?.[1] ?? ''}`}>{PO_ST[x.status]?.[0] ?? x.status}</span><span className="text-sm muted">{x.vendor} · {dt(x.created_at)}{x.expected_on ? ` · entrega ${dt(x.expected_on)}` : ''}</span>
          <b className="ml-auto tabular-nums">{brl(x.total_cents)}</b></button>
          {open === x.id && p && <div className="border-t border-black/5 p-4 dark:border-white/10">
            <table className="w-full text-sm"><thead><tr className="text-left muted"><th>Item</th><th className="text-right">Pedido</th><th className="text-right">Recebido</th><th className="text-right">Custo</th><th className="text-right">Total</th></tr></thead>
              <tbody>{p.items?.map((i) => <tr key={i.id} className="border-t border-black/5 dark:border-white/10"><td className="py-1">{i.description}</td><td className="text-right">{i.quantity.toLocaleString('pt-BR')} {i.unit}</td>
                <td className="text-right">{(i.received_quantity ?? 0).toLocaleString('pt-BR')}</td><td className="text-right">{brl(i.unit_cost_cents)}</td><td className="text-right">{brl(i.total_cents ?? 0)}</td></tr>)}</tbody></table>
            {p.notes && <p className="mt-2 whitespace-pre-line text-sm muted">{p.notes}</p>}
            {!!p.receipts?.length && <p className="mt-2 text-sm">Recebimentos: {p.receipts.map((rc) => `${rc.code} (${brl(rc.total_cents)}${rc.nfe_number ? `, NF ${rc.nfe_number}` : ''})`).join(' · ')}</p>}
            <div className="mt-3 flex flex-wrap gap-2">
              {p.status === 'draft' && <><button type="button" onClick={() => setF({ id: p.id, vendor_id: String(p.vendor_id), expected_on: p.expected_on ?? '', installments: String(p.installments), first_due_days: String(p.first_due_days), notes: p.notes ?? '', items: p.items ?? [] })} className="btn-ghost min-h-10 text-sm">Editar</button>
                <button type="button" onClick={() => act.mutate({ po: p.id, action: 'enviar-aprovacao' })} className="btn-primary min-h-10 text-sm">Enviar para aprovação</button></>}
              {p.status === 'pending_approval' && r.data?.meta.can_approve && <><button type="button" onClick={() => act.mutate({ po: p.id, action: 'aprovar' })} className="btn-primary min-h-10 text-sm">Aprovar</button>
                <button type="button" onClick={() => { const note = prompt('Motivo da recusa?') ?? ''; act.mutate({ po: p.id, action: 'recusar', note }) }} className="btn-ghost min-h-10 text-sm">Recusar</button></>}
              {p.status === 'approved' && <button type="button" onClick={() => act.mutate({ po: p.id, action: 'enviado' })} className="btn-ghost min-h-10 text-sm">Marcar como enviado</button>}
              {['approved', 'sent', 'partial'].includes(p.status) && <button type="button" onClick={() => onReceive(p)} className="btn-primary min-h-10 text-sm">Receber</button>}
              {['draft', 'pending_approval', 'approved', 'sent'].includes(p.status) && <button type="button" onClick={() => { if (confirm('Cancelar este pedido?')) act.mutate({ po: p.id, action: 'cancelar' }) }} className="btn-ghost min-h-10 text-sm">Cancelar pedido</button>}
            </div>
          </div>}
        </li>))}</ul>}
    </>
  )
}

type RecLine = { po_item_id?: number; item_type: ItemType; item_id: number; name: string; unit: string; quantity: string; rejected: string; cost: string; lot: string; create_sheets: boolean; vendor_code?: string; conversion?: string; nfe_desc?: string }
type NfePreview = { nfe: { key: string; number: string | null; emitter: { document: string | null; name: string | null }; totals: { total_cents: number; freight_cents: number }; duplicates: { number: string | null; due_on: string | null; cents: number }[]
  items: { code: string; ean: string | null; description: string; unit: string; quantity: number; unit_cents: number; total_cents: number; match: { item_type: ItemType; item_id: number; conversion: number; name: string; by: string } | null }[] }
  vendor: Vendor | null; vendor_suggestion: { name: string; document: string } | null; warnings: string[] }

function Receive({ po, onDone }: { po: Po | null; onDone: () => void }) {
  const { id } = usePanel()
  const qc = useQueryClient()
  const vendors = useVendors(id)
  const items = useItems(id)
  const full = useQuery({ queryKey: ['mc-po', id, po?.id], enabled: !!po, queryFn: () => api<{ data: Po }>(`/marceneiro/painel/${id}/compras/pedidos/${po!.id}`) })
  const [vendor, setVendor] = useState<string>(po ? String(po.vendor_id) : '')
  const [lines, setLines] = useState<RecLine[] | null>(null)
  const [nfe, setNfe] = useState<NfePreview | null>(null)
  const [extra, setExtra] = useState({ freight: '', installments: '', first_due_on: '', rating_delivery: 0, rating_quality: 0, notes: '' })
  const fromPo = useMemo<RecLine[]>(() => (full.data?.data.items ?? []).filter((i) => (i.received_quantity ?? 0) < i.quantity).map((i) => ({ po_item_id: i.id, item_type: i.item_type, item_id: i.item_id, name: i.description,
    unit: i.unit ?? '', quantity: String(Math.round((i.quantity - (i.received_quantity ?? 0)) * 1000) / 1000).replace('.', ','), rejected: '', cost: moneyInput(i.unit_cost_cents), lot: '', create_sheets: i.item_type === 'material' })), [full.data])
  const rows = lines ?? fromPo
  const upload = useMutation({ mutationFn: (file: File) => { const fd = new FormData(); fd.append('file', file); return apiUpload<{ data: NfePreview }>(`/marceneiro/painel/${id}/compras/nfe`, fd) },
    onSuccess: (x) => { setNfe(x.data); if (x.data.vendor) setVendor(String(x.data.vendor.id))
      setLines(x.data.nfe.items.map((i) => ({ item_type: i.match?.item_type ?? 'material', item_id: i.match?.item_id ?? 0, name: i.match?.name ?? '', unit: i.unit, quantity: String(i.quantity).replace('.', ','), rejected: '',
        cost: moneyInput(i.unit_cents), lot: x.data.nfe.number ? `NF-${x.data.nfe.number}` : '', create_sheets: (i.match?.item_type ?? 'material') === 'material', vendor_code: i.code, conversion: String(i.match?.conversion ?? 1).replace('.', ','), nfe_desc: i.description }))) } })
  const createVendor = useMutation({ mutationFn: () => api<{ data: Vendor }>(`/marceneiro/painel/${id}/compras/fornecedores`, { method: 'POST', body: { name: nfe!.vendor_suggestion!.name, document: nfe!.vendor_suggestion!.document } }),
    onSuccess: (x) => { setVendor(String(x.data.id)); setNfe((n) => n && { ...n, vendor: x.data }); void qc.invalidateQueries({ queryKey: ['mc-vendors', id] }) } })
  const num = (v: string) => Number(v.replace(',', '.')) || 0
  const save = useMutation({ mutationFn: () => api(`/marceneiro/painel/${id}/compras/recebimentos`, { method: 'POST', body: {
    vendor_id: Number(vendor), purchase_order_id: po?.id ?? null, freight_cents: extra.freight ? parseMoney(extra.freight) : 0, installments: extra.installments ? Number(extra.installments) : null,
    first_due_on: extra.first_due_on || null, rating_delivery: extra.rating_delivery || null, rating_quality: extra.rating_quality || null, notes: extra.notes || null,
    nfe: nfe ? { key: nfe.nfe.key, number: nfe.nfe.number, duplicates: nfe.nfe.duplicates } : null,
    items: rows.filter((l) => l.item_id && num(l.quantity) > 0).map((l) => ({ po_item_id: l.po_item_id ?? null, item_type: l.item_type, item_id: l.item_id, quantity: num(l.quantity), rejected_quantity: num(l.rejected),
      unit_cost_cents: parseMoney(l.cost) ?? 0, lot: l.lot || null, create_sheets: l.item_type === 'material' && l.create_sheets, vendor_code: l.vendor_code ?? null, conversion: l.conversion ? num(l.conversion) : 1 })) } }),
    onSuccess: () => { void qc.invalidateQueries({ queryKey: ['mc-pos-orders', id] }); onDone() } })
  const set = (n: number, p: Partial<RecLine>) => setLines(rows.map((l, k) => (k === n ? { ...l, ...p } : l)))
  const total = rows.reduce((a, l) => a + Math.round((num(l.quantity) - num(l.rejected)) * (parseMoney(l.cost) ?? 0)), 0) + (parseMoney(extra.freight) ?? 0)
  const stars = (k: 'rating_delivery' | 'rating_quality', label: string) => <div className="flex items-center gap-1 text-sm"><span className="w-28">{label}</span>{[1, 2, 3, 4, 5].map((s) =>
    <button key={s} type="button" aria-label={`${label}: ${s}`} onClick={() => setExtra({ ...extra, [k]: s })}><Star size={20} className={s <= extra[k] ? 'fill-star text-star' : 'muted'} /></button>)}</div>
  return (
    <>
      {!po && <Box><div className="flex flex-wrap items-center gap-2"><div><h3 className="font-black">Receber com a nota fiscal</h3><p className="text-sm muted">Envie o XML da NF-e: o fornecedor e os itens são reconhecidos e as duplicatas viram contas a pagar.</p></div>
        <label className="btn-primary ml-auto cursor-pointer"><FileUp size={18} /> Enviar XML<input type="file" accept=".xml,text/xml,application/xml" className="sr-only" onChange={(e) => { const f = e.target.files?.[0]; if (f) upload.mutate(f); e.target.value = '' }} /></label></div>
        <ErrorNote error={upload.error} /><p className="mt-2 text-xs muted">Ou receba um pedido de compra aprovado pela aba Pedidos, ou lance os itens à mão abaixo.</p></Box>}
      {nfe && <Box>
        <p className="text-sm"><b>NF {nfe.nfe.number}</b> · {nfe.nfe.emitter.name} · total {brl(nfe.nfe.totals.total_cents)}{nfe.nfe.duplicates.length ? ` · ${nfe.nfe.duplicates.length} duplicata(s)` : ''}</p>
        {nfe.warnings.map((w) => <p key={w} className="mt-1 rounded-lg bg-amber-50 p-2 text-sm text-amber-900">{w}</p>)}
        {!nfe.vendor && nfe.vendor_suggestion && <p className="mt-2 text-sm">Fornecedor não cadastrado. <button type="button" onClick={() => createVendor.mutate()} className="underline">Cadastrar “{nfe.vendor_suggestion.name}”</button></p>}
        <ErrorNote error={createVendor.error} />
      </Box>}
      <Box>
        <div className="grid gap-3 md:grid-cols-3">
          <Field label="Fornecedor"><select required value={vendor} disabled={!!po} onChange={(e) => setVendor(e.target.value)} className="field"><option value="">Escolha</option>{vendors.data?.data.map((v) => <option key={v.id} value={v.id}>{v.name}</option>)}</select></Field>
          {po && <p className="self-end text-sm">Pedido <b>{po.code}</b></p>}
        </div>
        <table className="mt-3 w-full text-sm"><thead><tr className="text-left muted"><th>Item</th><th className="w-20 text-right">Chegou</th><th className="w-20 text-right">Recusado</th><th className="w-28 text-right">Custo unit.</th><th className="w-28">Lote</th><th className="w-20">Chapas</th><th className="w-8" /></tr></thead>
          <tbody>{rows.map((l, n) => <tr key={n} className="border-t border-black/5 align-top dark:border-white/10">
            <td className="py-1 pr-2">{l.nfe_desc && <p className="text-xs muted">NF: {l.nfe_desc} ({l.unit})</p>}{l.po_item_id ? <b>{l.name}</b> : <ItemSelect items={items} value={l.item_id ? { type: l.item_type, id: l.item_id } : null} onChange={(i) => set(n, { item_type: i.type, item_id: i.id, name: i.name, create_sheets: i.type === 'material' })} />}
              {l.vendor_code !== undefined && <label className="mt-1 flex items-center gap-1 text-xs muted">1 {l.unit || 'un'} da nota = <input aria-label="Conversão" inputMode="decimal" value={l.conversion ?? '1'} onChange={(e) => set(n, { conversion: e.target.value.replace(/[^\d,]/g, '') })} className="w-14 rounded border border-black/10 px-1 dark:border-white/15" /> no estoque</label>}</td>
            <td className="py-1"><input aria-label="Quantidade recebida" inputMode="decimal" value={l.quantity} onChange={(e) => set(n, { quantity: e.target.value.replace(/[^\d,]/g, '') })} className="field min-h-10 text-right" /></td>
            <td className="py-1"><input aria-label="Quantidade recusada" inputMode="decimal" value={l.rejected} onChange={(e) => set(n, { rejected: e.target.value.replace(/[^\d,]/g, '') })} placeholder="0" className="field min-h-10 text-right" /></td>
            <td className="py-1"><input aria-label="Custo unitário" inputMode="decimal" value={l.cost} onChange={(e) => set(n, { cost: e.target.value.replace(/[^\d,]/g, '') })} className="field min-h-10 text-right" /></td>
            <td className="py-1"><input aria-label="Lote" maxLength={40} value={l.lot} onChange={(e) => set(n, { lot: e.target.value })} className="field min-h-10" /></td>
            <td className="py-1 text-center">{l.item_type === 'material' && <input type="checkbox" aria-label="Criar chapas individuais" title="Cria uma chapa com código e etiqueta para cada unidade aceita" checked={l.create_sheets} onChange={(e) => set(n, { create_sheets: e.target.checked })} className="mt-3" />}</td>
            <td>{!l.po_item_id && <button type="button" onClick={() => setLines(rows.filter((_, k) => k !== n))} aria-label="Tirar" className="p-2"><Trash2 size={14} /></button>}</td></tr>)}</tbody></table>
        {!po && <button type="button" onClick={() => setLines([...rows, { item_type: 'material', item_id: 0, name: '', unit: '', quantity: '1', rejected: '', cost: '', lot: '', create_sheets: true }])} className="btn-ghost mt-2 min-h-10 text-sm"><Plus size={14} /> Item</button>}
        <div className="mt-4 grid gap-3 md:grid-cols-4">
          <Field label="Frete (R$)"><input inputMode="decimal" value={extra.freight} onChange={(e) => setExtra({ ...extra, freight: e.target.value.replace(/[^\d,]/g, '') })} className="field" /></Field>
          {!nfe?.nfe.duplicates.length && <><Field label="Parcelas"><input inputMode="numeric" value={extra.installments} onChange={(e) => setExtra({ ...extra, installments: e.target.value.replace(/\D/g, '') })} placeholder={String(po?.installments ?? 1)} className="field" /></Field>
            <Field label="1º vencimento"><input type="date" value={extra.first_due_on} onChange={(e) => setExtra({ ...extra, first_due_on: e.target.value })} className="field" /></Field></>}
          <div className="space-y-1">{stars('rating_delivery', 'Prazo')}{stars('rating_quality', 'Qualidade')}</div>
        </div>
        <p className="mt-3 text-lg">Total aceito: <b>{brl(total)}</b>{nfe?.nfe.duplicates.length ? <span className="text-sm muted"> · contas a pagar pelas duplicatas da nota (se a soma bater)</span> : null}</p>
        <ErrorNote error={save.error} />
        <button type="button" onClick={() => save.mutate()} disabled={!vendor || !rows.some((l) => l.item_id) || save.isPending} className="btn-primary mt-2">Confirmar recebimento</button>
        <p className="mt-2 text-xs muted">Só a quantidade aceita entra no estoque e nas contas a pagar. A nota não é validada na SEFAZ — confira com a mercadoria.</p>
      </Box>
    </>
  )
}

function Receipts() {
  const { id } = usePanel()
  const r = useQuery({ queryKey: ['mc-receipts', id], queryFn: () => api<{ data: { id: number; code: string; vendor: string | null; nfe_number: string | null; total_cents: number; at: string | null
    items: { id: number; description: string; quantity: number; rejected_quantity: number; returned_quantity: number; unit_cost_cents: number }[] }[] }>(`/marceneiro/painel/${id}/compras/recebimentos`) })
  const [ret, setRet] = useState<{ rid: number; qty: Record<number, string>; reason: string } | null>(null)
  const send = useMutation({ mutationFn: () => api(`/marceneiro/painel/${id}/compras/recebimentos/${ret!.rid}/devolver`, { method: 'POST', body: { reason: ret!.reason,
    items: Object.entries(ret!.qty).filter(([, v]) => Number(v.replace(',', '.')) > 0).map(([k, v]) => ({ receipt_item_id: Number(k), quantity: Number(v.replace(',', '.')) })) } }), onSuccess: () => { setRet(null); void r.refetch() } })
  if (r.data && !r.data.data.length) return <Empty title="Nenhum recebimento ainda." />
  return <ul className="space-y-3">{r.data?.data.map((x) => (
    <li key={x.id} className="surface p-4">
      <div className="flex flex-wrap items-center gap-2"><b>{x.code}</b><span className="text-sm muted">{x.vendor}{x.nfe_number ? ` · NF ${x.nfe_number}` : ''} · {dt(x.at)}</span><b className="ml-auto">{brl(x.total_cents)}</b></div>
      <ul className="mt-2 text-sm">{x.items.map((i) => <li key={i.id} className="flex flex-wrap gap-2">{i.description} · {i.quantity.toLocaleString('pt-BR')}{i.rejected_quantity ? ` (recusado ${i.rejected_quantity})` : ''}{i.returned_quantity ? ` (devolvido ${i.returned_quantity})` : ''} · {brl(i.unit_cost_cents)}
        {ret?.rid === x.id && <input aria-label={`Devolver de ${i.description}`} inputMode="decimal" value={ret.qty[i.id] ?? ''} onChange={(e) => setRet({ ...ret, qty: { ...ret.qty, [i.id]: e.target.value.replace(/[^\d,]/g, '') } })} placeholder="devolver" className="ml-auto w-24 rounded-lg border border-black/10 px-2 dark:border-white/15" />}</li>)}</ul>
      {ret?.rid === x.id ? <div className="mt-2 flex flex-wrap gap-2"><input aria-label="Motivo da devolução" value={ret.reason} onChange={(e) => setRet({ ...ret, reason: e.target.value })} placeholder="Motivo" className="field flex-1" />
        <button type="button" onClick={() => send.mutate()} disabled={ret.reason.trim().length < 5 || send.isPending} className="btn-primary">Devolver</button><button type="button" onClick={() => setRet(null)} aria-label="Cancelar" className="btn-ghost"><X size={16} /></button><ErrorNote error={send.error} /></div>
        : <button type="button" onClick={() => setRet({ rid: x.id, qty: {}, reason: '' })} className="mt-2 text-sm underline">Devolver ao fornecedor</button>}
    </li>))}</ul>
}

type Sug = { item_type: ItemType; item_id: number; name: string; unit: string; quantity: number; min: number | null; pending: number; suggested: number; vendor_id: number | null; vendor: string | null; last_cost_cents: number | null; reason: string }

function Suggestions({ onCreated }: { onCreated: () => void }) {
  const { id } = usePanel()
  const r = useQuery({ queryKey: ['mc-suggest', id], queryFn: () => api<{ data: Sug[] }>(`/marceneiro/painel/${id}/compras/sugestoes`) })
  const vendors = useVendors(id)
  const [pick, setPick] = useState<Record<string, { on: boolean; qty: string; vendor: string; cost: string }>>({})
  const key = (s: Sug) => `${s.item_type}:${s.item_id}`
  const val = (s: Sug) => pick[key(s)] ?? { on: !!s.vendor_id, qty: String(s.suggested).replace('.', ','), vendor: s.vendor_id ? String(s.vendor_id) : '', cost: moneyInput(s.last_cost_cents) }
  const create = useMutation({ mutationFn: () => api(`/marceneiro/painel/${id}/compras/sugestoes/pedidos`, { method: 'POST', body: { rows: (r.data?.data ?? []).filter((s) => val(s).on && val(s).vendor).map((s) => ({
    vendor_id: Number(val(s).vendor), item_type: s.item_type, item_id: s.item_id, quantity: Number(val(s).qty.replace(',', '.')), unit_cost_cents: parseMoney(val(s).cost) ?? 0 })) } }), onSuccess: onCreated })
  if (r.data && !r.data.data.length) return <Empty title="Nada para comprar agora."><p className="text-sm muted">Aparecem aqui os itens abaixo do estoque mínimo ou comprometidos por projetos (saldo negativo), já descontando o que está pedido.</p></Empty>
  const chosen = (r.data?.data ?? []).filter((s) => val(s).on && val(s).vendor)
  return (
    <>
      <p className="text-sm muted">Itens abaixo do mínimo ou comprometidos por projetos já liberados, descontando pedidos em aberto. Os escolhidos viram um rascunho de pedido por fornecedor (necessidades de vários projetos juntas).</p>
      <ErrorNote error={r.error ?? create.error} />
      <div className="surface overflow-x-auto p-0"><table className="w-full text-sm"><thead><tr className="text-left muted"><th className="w-8 p-3" /><th>Item</th><th className="px-2 text-right">Saldo</th><th className="px-2 text-right">Pedido</th><th className="w-24 px-2 text-right">Comprar</th><th className="pl-2">Fornecedor</th><th className="w-28 text-right">Custo</th></tr></thead>
        <tbody>{r.data?.data.map((s) => { const v = val(s); const set = (p: Partial<typeof v>) => setPick({ ...pick, [key(s)]: { ...v, ...p } }); return (
          <tr key={key(s)} className="border-t border-black/5 dark:border-white/10"><td className="p-3"><input type="checkbox" aria-label={`Comprar ${s.name}`} checked={v.on} onChange={(e) => set({ on: e.target.checked })} /></td>
            <td>{s.name}<span className="block text-xs muted">{s.reason}{s.min != null ? ` · mínimo ${s.min}` : ''}</span></td>
            <td className={`text-right tabular-nums ${s.quantity < 0 ? 'text-alert' : ''}`}>{s.quantity.toLocaleString('pt-BR')} {s.unit}</td><td className="text-right">{s.pending.toLocaleString('pt-BR')}</td>
            <td><input aria-label="Quantidade a comprar" inputMode="decimal" value={v.qty} onChange={(e) => set({ qty: e.target.value.replace(/[^\d,]/g, '') })} className="field min-h-9 text-right" /></td>
            <td><select aria-label="Fornecedor" value={v.vendor} onChange={(e) => set({ vendor: e.target.value, on: true })} className="field min-h-9"><option value="">Escolha</option>{vendors.data?.data.filter((x) => x.active).map((x) => <option key={x.id} value={x.id}>{x.name}</option>)}</select></td>
            <td><input aria-label="Custo unitário" inputMode="decimal" value={v.cost} onChange={(e) => set({ cost: e.target.value.replace(/[^\d,]/g, '') })} className="field min-h-9 text-right" /></td></tr>) })}</tbody></table></div>
      <button type="button" onClick={() => create.mutate()} disabled={!chosen.length || create.isPending} className="btn-primary">Gerar {new Set(chosen.map((s) => val(s).vendor)).size} pedido(s) em rascunho</button>
    </>
  )
}

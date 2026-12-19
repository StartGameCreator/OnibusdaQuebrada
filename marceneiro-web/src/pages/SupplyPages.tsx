import { useEffect, useState } from 'react'
import { Link, useParams } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Award, Check, PackageCheck, Plus, Timer, Trash2 } from 'lucide-react'
import { api } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { brl, dateTime, moneyInput, parseMoney, useUfs } from '@/lib'
import { Box, Empty, ErrorNote, Field, LoginHint, Page, StatusPill } from '@/components/Bits'
import { CityPicker } from '@/components/CityPicker'
import { SupplierAds } from '@/components/Ads'
import { usePanel } from './PanelPages'
import type { RfqResponseItem, RfqV, SupplierV } from '@/types'

const RFQ_ST = { open: 'Aberta', closed: 'Fornecedor escolhido', cancelled: 'Cancelada' }
const RESP_ST = { submitted: 'Enviada', accepted: 'Escolhida', declined: 'Não escolhida', withdrawn: 'Retirada' }
const qty = (n: number) => n.toLocaleString('pt-BR', { maximumFractionDigits: 3 })

// ------------------------------------------------------------------ área do fornecedor

export function SupplierPage() {
  const token = useAuthStore((s) => s.token)
  const qc = useQueryClient()
  const me = useQuery({ queryKey: ['mcq-supplier'], queryFn: () => api<{ data: SupplierV | null; kinds: Record<string, string> }>('/marceneiro/fornecedor'), enabled: !!token })
  const s = me.data?.data
  const list = useQuery({ queryKey: ['mcq-supplier-rfqs'], queryFn: () => api<{ data: RfqV[]; history: { id: number; status: string; total_cents: number; rfq: { id: number; code: string; title: string; workshop: string; status: string } }[] }>('/marceneiro/fornecedor/cotacoes'),
    enabled: !!s })
  const [editing, setEditing] = useState(false)
  if (!token) return <Page title="Área do fornecedor"><LoginHint text="Entre para cadastrar sua empresa como fornecedora." /></Page>
  if (me.isLoading) return <Page title="Área do fornecedor"><p className="muted">Carregando…</p></Page>
  return (
    <Page title="Área do fornecedor" lead="Receba pedidos de cotação de marcenarias com a lista de materiais pronta e responda item a item.">
      {(!s || editing) && <SupplierForm s={s ?? null} kinds={me.data?.kinds ?? {}} onSaved={() => { setEditing(false); void qc.invalidateQueries({ queryKey: ['mcq-supplier'] }) }} />}
      {s && !editing && <Box tour="sup-status">
        <div className="flex flex-wrap items-center gap-2"><h2 className="text-xl font-black">{s.name}</h2><StatusPill status={s.status} labels={{ pending: 'Em análise', active: 'Ativo', suspended: 'Suspenso' }} />
          <button onClick={() => setEditing(true)} className="btn-ghost ml-auto min-h-9 text-sm">Editar</button></div>
        <p className="text-sm muted">{s.kinds_label.join(' · ')}{s.city ? ` · ${s.city}` : ''} · atende {s.coverage.length ? s.coverage.join(', ') : 'todo o Brasil'}</p>
        {s.status === 'pending' && <p className="mt-2 text-sm">A equipe está analisando seu cadastro. Você recebe as cotações assim que for aprovado.</p>}
        {s.review_note && s.status !== 'active' && <p className="mt-2 text-sm text-alert">{s.review_note}</p>}
      </Box>}
      {s?.status === 'active' && <>
        <h2 data-tour="sup-rfqs" className="text-xl font-black">Cotações abertas para você</h2>
        <ErrorNote error={list.error} />
        {list.data && !list.data.data.length && <Empty title="Nenhuma cotação aberta agora.">Quando uma marcenaria da sua região pedir algo da sua área, aparece aqui.</Empty>}
        <ul className="space-y-2">{list.data?.data.map((r) => <li key={r.id}><Link to={`/fornecedor/cotacoes/${r.id}`} className="surface flex flex-wrap items-center gap-3 p-4 hover:ring-2 hover:ring-brand">
          <span className="min-w-0 flex-1"><b>{r.title}</b><span className="block text-xs muted">{r.workshop.trade_name}{r.workshop.city ? ` · ${r.workshop.city}` : ''} · {r.items.length} itens · até {dateTime(r.closes_at)}</span></span>
          {r.my_response ? <StatusPill status={r.my_response.status} labels={RESP_ST} /> : <span className="rounded-full bg-brand px-3 py-1 text-xs font-black text-ink">Responder</span>}
        </Link></li>)}</ul>
        {!!list.data?.history.length && <details className="surface p-4"><summary className="cursor-pointer font-bold">Histórico ({list.data.history.length})</summary>
          <ul className="mt-2 text-sm">{list.data.history.map((h) => <li key={h.id} className="flex justify-between gap-2 border-t border-black/5 py-1 dark:border-white/10">
            <span>{h.rfq.code} · {h.rfq.title} · {h.rfq.workshop}</span><span className="flex items-center gap-2 tabular-nums">{brl(h.total_cents)} <StatusPill status={h.status} labels={RESP_ST} /></span></li>)}</ul></details>}
      </>}
    </Page>
  )
}

function SupplierForm({ s, kinds, onSaved }: { s: SupplierV | null; kinds: Record<string, string>; onSaved: () => void }) {
  const ufs = useUfs()
  const [f, setF] = useState({ name: s?.name ?? '', kinds: s?.kinds ?? [] as string[], about: s?.about ?? '', document: '', contact_phone: s?.contact_phone ?? '', contact_email: s?.contact_email ?? '',
    website: s?.website ?? '', municipality_id: s?.municipality_id ?? null as number | null, coverage: s?.coverage ?? [] as string[] })
  const save = useMutation({ mutationFn: () => api('/marceneiro/fornecedor', { method: 'PUT', body: { ...f, document: f.document || undefined, about: f.about || null, contact_phone: f.contact_phone || null,
    contact_email: f.contact_email || null, website: f.website || null } }), onSuccess: onSaved })
  const toggle = (arr: string[], v: string) => (arr.includes(v) ? arr.filter((x) => x !== v) : [...arr, v])
  return (
    <Box tour="sup-form">
      <h2 className="font-black">{s ? 'Editar cadastro' : 'Cadastrar minha empresa'}</h2>
      <form onSubmit={(e) => { e.preventDefault(); save.mutate() }} className="mt-3 grid gap-3 sm:grid-cols-2">
        <Field label="Nome da empresa" className="sm:col-span-2"><input required minLength={3} maxLength={120} value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} className="field" /></Field>
        <fieldset className="sm:col-span-2"><legend className="mb-1 text-sm font-semibold">O que você fornece</legend>
          <div className="flex flex-wrap gap-2">{Object.entries(kinds).map(([k, l]) => <button type="button" key={k} onClick={() => setF({ ...f, kinds: toggle(f.kinds, k) })} aria-pressed={f.kinds.includes(k)}
            className={`rounded-xl px-3 py-2 text-sm font-semibold ${f.kinds.includes(k) ? 'bg-ink text-paper dark:bg-brand dark:text-ink' : 'bg-black/5 dark:bg-white/10'}`}>{l}</button>)}</div></fieldset>
        <Field label="Sobre" className="sm:col-span-2"><textarea maxLength={1000} rows={3} value={f.about} onChange={(e) => setF({ ...f, about: e.target.value })} className="field py-2" /></Field>
        <Field label="CNPJ ou CPF" hint={s?.document_masked ? `Atual: ${s.document_masked}. Mudar volta para análise.` : 'Fica guardado criptografado; aparece mascarado.'}><input inputMode="numeric" maxLength={20} value={f.document} onChange={(e) => setF({ ...f, document: e.target.value })} className="field" /></Field>
        <CityPicker value={f.municipality_id} onChange={(id) => setF({ ...f, municipality_id: id })} />
        <Field label="Telefone / WhatsApp" hint="Só as marcenarias que recebem sua proposta veem."><input inputMode="tel" maxLength={20} value={f.contact_phone} onChange={(e) => setF({ ...f, contact_phone: e.target.value })} className="field" /></Field>
        <Field label="E-mail comercial"><input type="email" maxLength={160} value={f.contact_email} onChange={(e) => setF({ ...f, contact_email: e.target.value })} className="field" /></Field>
        <Field label="Site" className="sm:col-span-2"><input type="url" maxLength={200} value={f.website} onChange={(e) => setF({ ...f, website: e.target.value })} className="field" placeholder="https://" /></Field>
        <fieldset className="sm:col-span-2"><legend className="mb-1 text-sm font-semibold">Estados que você atende <span className="font-normal muted">(nenhum = todo o Brasil)</span></legend>
          <div className="flex flex-wrap gap-1">{ufs?.map((u) => <button type="button" key={u.uf} onClick={() => setF({ ...f, coverage: toggle(f.coverage, u.uf) })} aria-pressed={f.coverage.includes(u.uf)} title={u.name}
            className={`min-w-11 rounded-lg px-2 py-1 text-sm font-semibold ${f.coverage.includes(u.uf) ? 'bg-ink text-paper dark:bg-brand dark:text-ink' : 'bg-black/5 dark:bg-white/10'}`}>{u.uf}</button>)}</div></fieldset>
        <div className="sm:col-span-2"><ErrorNote error={save.error} /><button className="btn-primary" disabled={save.isPending || !f.kinds.length}>{s ? 'Salvar' : 'Enviar para análise'}</button></div>
      </form>
    </Box>
  )
}

export function SupplierRfqPage() {
  const { id } = useParams()
  const qc = useQueryClient()
  const token = useAuthStore((s) => s.token)
  const r = useQuery({ queryKey: ['mcq-supplier-rfq', id], queryFn: () => api<{ data: RfqV }>(`/marceneiro/fornecedor/cotacoes/${id}`), enabled: !!token })
  const [items, setItems] = useState<Record<string, { price: string; available: boolean; note: string }>>({})
  const [meta, setMeta] = useState({ delivery_days: '', valid_until: '', notes: '' })
  const rfq = r.data?.data
  useEffect(() => {
    if (!rfq) return
    const mine = rfq.my_response
    setItems(Object.fromEntries(rfq.items.map((it) => { const x = mine?.items[it.key]; return [it.key, { price: moneyInput(x?.unit_price_cents ?? null), available: x ? x.available : true, note: x?.note ?? '' }] })))
    setMeta({ delivery_days: mine?.delivery_days?.toString() ?? '', valid_until: mine?.valid_until ?? '', notes: mine?.notes ?? '' })
  }, [rfq])
  const send = useMutation({ mutationFn: () => api<{ data: { total_cents: number } }>(`/marceneiro/fornecedor/cotacoes/${id}/resposta`, { method: 'POST', body: {
    items: Object.fromEntries(Object.entries(items).map(([k, v]) => [k, { unit_price_cents: parseMoney(v.price), available: v.available && parseMoney(v.price) != null, note: v.note || null } satisfies RfqResponseItem])),
    delivery_days: meta.delivery_days ? Number(meta.delivery_days) : null, valid_until: meta.valid_until || null, notes: meta.notes || null } }),
  onSuccess: () => void qc.invalidateQueries({ queryKey: ['mcq-supplier-rfq', id] }) })
  const withdraw = useMutation({ mutationFn: () => api(`/marceneiro/fornecedor/cotacoes/${id}/resposta`, { method: 'DELETE' }), onSuccess: () => void qc.invalidateQueries({ queryKey: ['mcq-supplier-rfq', id] }) })
  if (!token) return <Page title="Cotação"><LoginHint /></Page>
  if (!rfq) return <Page title="Cotação"><ErrorNote error={r.error} />{r.isLoading && <p className="muted">Carregando…</p>}</Page>
  const editable = rfq.open && (!rfq.my_response || ['submitted', 'withdrawn'].includes(rfq.my_response.status))
  let total = 0
  for (const it of rfq.items) { const v = items[it.key]; const p = v ? parseMoney(v.price) : null; if (v?.available && p != null) total += Math.ceil(Math.round(it.quantity * 1000) * p / 1000) }
  return (
    <Page title={rfq.title} lead={`${rfq.code} · ${rfq.workshop.trade_name ?? ''}${rfq.workshop.city ? ` · ${rfq.workshop.city}` : ''} · fecha ${dateTime(rfq.closes_at)}`}>
      {rfq.notes && <Box><p className="whitespace-pre-line text-sm">{rfq.notes}</p></Box>}
      {rfq.my_response && <p className="text-sm">Sua proposta: <StatusPill status={rfq.my_response.status} labels={RESP_ST} /> {brl(rfq.my_response.total_cents)}</p>}
      <form onSubmit={(e) => { e.preventDefault(); send.mutate() }} className="space-y-3">
        <div className="surface overflow-x-auto"><table className="w-full text-sm">
          <thead><tr className="text-left muted"><th className="p-3">Item</th><th className="p-3 text-right">Qtd.</th><th className="p-3">Tenho</th><th className="p-3">Preço unitário (R$)</th><th className="p-3">Obs.</th></tr></thead>
          <tbody>{rfq.items.map((it) => { const v = items[it.key] ?? { price: '', available: true, note: '' }; return (
            <tr key={it.key} className="border-t border-black/5 dark:border-white/10">
              <td className="p-3 font-semibold">{it.name}</td><td className="p-3 text-right tabular-nums">{qty(it.quantity)} {it.unit}</td>
              <td className="p-3"><input type="checkbox" aria-label={`Tenho ${it.name}`} disabled={!editable} checked={v.available} onChange={(e) => setItems({ ...items, [it.key]: { ...v, available: e.target.checked } })} /></td>
              <td className="p-3"><input aria-label={`Preço de ${it.name}`} disabled={!editable || !v.available} inputMode="decimal" value={v.price} onChange={(e) => setItems({ ...items, [it.key]: { ...v, price: e.target.value } })} className="field min-h-9 w-28 py-1" placeholder="0,00" /></td>
              <td className="p-3"><input aria-label={`Observação de ${it.name}`} disabled={!editable} maxLength={120} value={v.note} onChange={(e) => setItems({ ...items, [it.key]: { ...v, note: e.target.value } })} className="field min-h-9 py-1" placeholder="marca, cor, similar" /></td>
            </tr>) })}</tbody>
          <tfoot><tr className="border-t-2 font-black"><td className="p-3" colSpan={3}>Total (calculado)</td><td className="p-3 tabular-nums" colSpan={2}>{brl(total)}</td></tr></tfoot>
        </table></div>
        <div className="grid gap-3 sm:grid-cols-3">
          <Field label="Prazo de entrega (dias)"><input disabled={!editable} inputMode="numeric" value={meta.delivery_days} onChange={(e) => setMeta({ ...meta, delivery_days: e.target.value.replace(/\D/g, '') })} className="field" /></Field>
          <Field label="Proposta válida até"><input disabled={!editable} type="date" value={meta.valid_until} onChange={(e) => setMeta({ ...meta, valid_until: e.target.value })} className="field" /></Field>
          <Field label="Condições" className="sm:col-span-3"><textarea disabled={!editable} maxLength={1000} rows={2} value={meta.notes} onChange={(e) => setMeta({ ...meta, notes: e.target.value })} className="field py-2" placeholder="Frete, forma de pagamento, retirada" /></Field>
        </div>
        <ErrorNote error={send.error ?? withdraw.error} />
        {editable && <div className="flex gap-2"><button className="btn-primary" disabled={send.isPending || total <= 0}>{rfq.my_response?.status === 'submitted' ? 'Atualizar proposta' : 'Enviar proposta'}</button>
          {rfq.my_response?.status === 'submitted' && <button type="button" onClick={() => withdraw.mutate()} className="btn-ghost">Retirar proposta</button>}</div>}
        <p className="text-xs muted">O total é recalculado pela plataforma (preço × quantidade). A marcenaria vê seu nome e contato junto com a proposta.</p>
      </form>
    </Page>
  )
}

// ------------------------------------------------------------------ painel: cotações

type RfqRow = { id: number; code: string; title: string; status: string; open: boolean; items: number; responses: number; closes_at: string | null; received_at: string | null; created_at: string | null }

export function PanelRfqs() {
  const { id } = usePanel()
  const qc = useQueryClient()
  const [open, setOpen] = useState(false)
  const list = useQuery({ queryKey: ['mcq-rfqs', id], queryFn: () => api<{ data: RfqRow[] }>(`/marceneiro/painel/${id}/cotacoes`) })
  return (
    <div className="space-y-4">
      <div className="flex items-center gap-2"><h2 className="text-xl font-black">Cotações com fornecedores</h2><button onClick={() => setOpen(!open)} className="btn-primary ml-auto min-h-10 text-sm"><Plus size={16} /> Nova cotação</button></div>
      <SupplierAds />
      {open && <NewRfq onDone={() => { setOpen(false); void qc.invalidateQueries({ queryKey: ['mcq-rfqs', id] }) }} />}
      <ErrorNote error={list.error} />
      {list.data && !list.data.data.length && <Empty title="Nenhuma cotação ainda.">Monte a partir da lista de materiais de um projeto e compare preços e prazos.</Empty>}
      <ul className="space-y-2">{list.data?.data.map((r) => <li key={r.id}><Link to={`/painel/${id}/cotacoes/${r.id}`} className="surface flex flex-wrap items-center gap-3 p-4 hover:ring-2 hover:ring-brand">
        <span className="min-w-0 flex-1"><b>{r.title}</b><span className="block text-xs muted">{r.code} · {r.items} itens · {r.responses} proposta(s){r.open ? ` · fecha ${dateTime(r.closes_at)}` : ''}</span></span>
        <StatusPill status={r.received_at ? 'received' : r.status} labels={{ ...RFQ_ST, received: 'Recebida' }} />
      </Link></li>)}</ul>
    </div>
  )
}

function NewRfq({ onDone }: { onDone: () => void }) {
  const { id } = usePanel()
  const projects = useQuery({ queryKey: ['mcq-projects-lite', id], queryFn: () => api<{ data: { id: number; code: string; title: string }[] }>(`/marceneiro/painel/${id}/projetos`) })
  const sup = useQuery({ queryKey: ['mcq-suppliers', id], queryFn: () => api<{ data: SupplierV[]; kinds: Record<string, string>; uf: string | null }>(`/marceneiro/painel/${id}/fornecedores`) })
  const inAWeek = new Date(Date.now() + 7 * 864e5).toISOString().slice(0, 16)
  const [f, setF] = useState({ title: '', source: 'project' as 'project' | 'manual', project_id: '', only: ['sheet', 'edge', 'hardware'], items: [{ name: '', quantity: '', unit: 'un' }],
    kinds: ['chapas', 'ferragens', 'fitas'], supplier_ids: [] as number[], closes_at: inAWeek, notes: '' })
  const create = useMutation({ mutationFn: () => api(`/marceneiro/painel/${id}/cotacoes`, { method: 'POST', body: {
    title: f.title, notes: f.notes || null, closes_at: new Date(f.closes_at).toISOString(), kinds: f.supplier_ids.length ? [] : f.kinds, supplier_ids: f.supplier_ids.length ? f.supplier_ids : null,
    ...(f.source === 'project' ? { project_id: Number(f.project_id), only: f.only } : { items: f.items.filter((i) => i.name && i.quantity).map((i) => ({ ...i, quantity: Number(i.quantity.replace(',', '.')) })) }) } }),
  onSuccess: onDone })
  const toggle = <T,>(arr: T[], v: T) => (arr.includes(v) ? arr.filter((x) => x !== v) : [...arr, v])
  const kinds = sup.data?.kinds ?? {}
  return (
    <Box>
      <form onSubmit={(e) => { e.preventDefault(); create.mutate() }} className="grid gap-3">
        <Field label="Título"><input required minLength={3} maxLength={120} value={f.title} onChange={(e) => setF({ ...f, title: e.target.value })} className="field" placeholder="Chapas e ferragens do guarda-roupa" /></Field>
        <div className="flex gap-2">{([['project', 'Da lista de materiais de um projeto'], ['manual', 'Itens avulsos']] as const).map(([k, l]) => <button type="button" key={k} onClick={() => setF({ ...f, source: k })} aria-pressed={f.source === k}
          className={`rounded-xl px-3 py-2 text-sm font-semibold ${f.source === k ? 'bg-ink text-paper dark:bg-brand dark:text-ink' : 'bg-black/5 dark:bg-white/10'}`}>{l}</button>)}</div>
        {f.source === 'project' ? <>
          <Field label="Projeto" hint="As chapas vêm do plano de corte; seus preços e os dados do cliente não vão para o fornecedor."><select required value={f.project_id} onChange={(e) => setF({ ...f, project_id: e.target.value })} className="field"><option value="">Escolha</option>{projects.data?.data.map((p) => <option key={p.id} value={p.id}>{p.code} · {p.title}</option>)}</select></Field>
          <div className="flex flex-wrap gap-3 text-sm">{([['sheet', 'Chapas'], ['edge', 'Fitas'], ['hardware', 'Ferragens']] as const).map(([k, l]) => <label key={k} className="flex items-center gap-1"><input type="checkbox" checked={f.only.includes(k)} onChange={() => setF({ ...f, only: toggle(f.only, k) })} /> {l}</label>)}</div>
        </> : <div className="space-y-2">{f.items.map((it, i) => <div key={i} className="flex gap-2">
          <input aria-label="Item" value={it.name} maxLength={160} onChange={(e) => setF({ ...f, items: f.items.map((x, j) => (j === i ? { ...x, name: e.target.value } : x)) })} className="field" placeholder="Item" />
          <input aria-label="Quantidade" value={it.quantity} inputMode="decimal" onChange={(e) => setF({ ...f, items: f.items.map((x, j) => (j === i ? { ...x, quantity: e.target.value } : x)) })} className="field w-24" placeholder="Qtd." />
          <input aria-label="Unidade" value={it.unit} maxLength={10} onChange={(e) => setF({ ...f, items: f.items.map((x, j) => (j === i ? { ...x, unit: e.target.value } : x)) })} className="field w-20" />
          <button type="button" aria-label="Remover item" onClick={() => setF({ ...f, items: f.items.filter((_, j) => j !== i) })} className="btn-ghost px-2"><Trash2 size={16} /></button></div>)}
          <button type="button" onClick={() => setF({ ...f, items: [...f.items, { name: '', quantity: '', unit: 'un' }] })} className="btn-ghost min-h-9 text-sm"><Plus size={14} /> Item</button></div>}
        <fieldset><legend className="mb-1 text-sm font-semibold">Enviar para fornecedores de{sup.data?.uf ? ` (${sup.data.uf})` : ''}</legend>
          <div className="flex flex-wrap gap-2">{Object.entries(kinds).map(([k, l]) => <button type="button" key={k} disabled={!!f.supplier_ids.length} onClick={() => setF({ ...f, kinds: toggle(f.kinds, k) })} aria-pressed={f.kinds.includes(k)}
            className={`rounded-xl px-3 py-1.5 text-sm font-semibold disabled:opacity-40 ${f.kinds.includes(k) ? 'bg-ink text-paper dark:bg-brand dark:text-ink' : 'bg-black/5 dark:bg-white/10'}`}>{l}</button>)}</div></fieldset>
        {!!sup.data?.data.length && <details><summary className="cursor-pointer text-sm font-semibold">Ou convidar fornecedores específicos ({f.supplier_ids.length})</summary>
          <ul className="mt-2 max-h-56 space-y-1 overflow-y-auto text-sm">{sup.data.data.map((s) => <li key={s.id}><label className="flex items-center gap-2"><input type="checkbox" checked={f.supplier_ids.includes(s.id)} onChange={() => setF({ ...f, supplier_ids: toggle(f.supplier_ids, s.id) })} />
            <span><b>{s.name}</b> <span className="muted">· {s.kinds_label.join(', ')}{s.city ? ` · ${s.city}` : ''}</span></span></label></li>)}</ul></details>}
        {sup.data && !sup.data.data.length && <p className="text-xs muted">Ainda não há fornecedores ativos na sua região. A cotação fica aberta e aparece para quem se cadastrar.</p>}
        <div className="grid gap-3 sm:grid-cols-2">
          <Field label="Recebe propostas até"><input required type="datetime-local" value={f.closes_at} onChange={(e) => setF({ ...f, closes_at: e.target.value })} className="field" /></Field>
          <Field label="Observações para o fornecedor"><input maxLength={1000} value={f.notes} onChange={(e) => setF({ ...f, notes: e.target.value })} className="field" placeholder="Entrega no bairro X, retirada…" /></Field>
        </div>
        <ErrorNote error={create.error} />
        <button className="btn-primary" disabled={create.isPending}>Enviar cotação</button>
      </form>
    </Box>
  )
}

export function PanelRfq() {
  const { id } = usePanel()
  const { rid } = useParams()
  const qc = useQueryClient()
  const key = ['mcq-rfq', id, rid]
  const r = useQuery({ queryKey: key, queryFn: () => api<{ data: RfqV }>(`/marceneiro/painel/${id}/cotacoes/${rid}`) })
  const [due, setDue] = useState(new Date(Date.now() + 7 * 864e5).toISOString().slice(0, 10))
  const [stockMsg, setStockMsg] = useState<string | null>(null)
  const done = (x: { data: RfqV }) => { qc.setQueryData(key, x); void qc.invalidateQueries({ queryKey: ['mcq-rfqs', id] }) }
  const accept = useMutation({ mutationFn: (rid2: number) => api<{ data: RfqV }>(`/marceneiro/painel/${id}/cotacoes/${rid}/escolher`, { method: 'POST', body: { response_id: rid2, due_on: due } }), onSuccess: done })
  const receive = useMutation({ mutationFn: () => api<{ data: RfqV; stock: { stocked: string[]; not_stocked: string[] } }>(`/marceneiro/painel/${id}/cotacoes/${rid}/receber`, { method: 'POST' }),
    onSuccess: (x) => { done(x); setStockMsg(`Entrou no estoque: ${x.stock.stocked.join(', ') || 'nada'}.${x.stock.not_stocked.length ? ` Sem item no catálogo: ${x.stock.not_stocked.join(', ')}.` : ''}`) } })
  const cancel = useMutation({ mutationFn: () => api<{ data: RfqV }>(`/marceneiro/painel/${id}/cotacoes/${rid}/cancelar`, { method: 'POST' }), onSuccess: done })
  const q = r.data?.data
  if (!q) return <><ErrorNote error={r.error} />{r.isLoading && <p className="muted">Carregando…</p>}</>
  const cmp = q.comparison
  const resp = q.responses ?? []
  const best = cmp?.best_by_item ?? {}
  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center gap-2"><h2 className="text-xl font-black">{q.title}</h2><StatusPill status={q.received_at ? 'received' : q.status} labels={{ ...RFQ_ST, received: 'Recebida' }} />
        {q.open && <button onClick={() => { if (confirm('Cancelar a cotação?')) cancel.mutate() }} className="btn-ghost ml-auto min-h-9 text-sm">Cancelar</button>}</div>
      <p className="text-sm muted">{q.code} · {q.open ? `recebe propostas até ${dateTime(q.closes_at)}` : 'encerrada'}</p>
      <ErrorNote error={accept.error ?? receive.error ?? cancel.error} />
      {stockMsg && <p className="rounded-xl bg-green-100 p-3 text-sm text-green-900 dark:bg-green-900/30 dark:text-green-200">{stockMsg}</p>}
      {cmp && resp.length > 0 && <div className="grid gap-3 sm:grid-cols-3">
        <div className="surface p-4"><p className="flex items-center gap-1 text-xs muted"><Award size={14} /> Mais barato completo</p><p className="text-lg font-black">{cmp.cheapest_complete ? `${brl(cmp.cheapest_complete.total_cents)} · ${resp.find((x) => x.id === cmp.cheapest_complete!.response_id)?.supplier?.name}` : '—'}</p></div>
        <div className="surface p-4"><p className="flex items-center gap-1 text-xs muted"><Timer size={14} /> Mais rápido completo</p><p className="text-lg font-black">{cmp.fastest_complete ? `${cmp.fastest_complete.delivery_days ?? '?'} dias · ${resp.find((x) => x.id === cmp.fastest_complete!.response_id)?.supplier?.name}` : '—'}</p></div>
        <div className="surface p-4"><p className="text-xs muted">Comprando cada item de quem cobra menos</p><p className="text-lg font-black">{brl(cmp.split.total_cents)}</p>
          <p className="text-xs">{cmp.split.complete ? (cmp.split.savings_vs_single_cents ? `${brl(cmp.split.savings_vs_single_cents)} a menos que o melhor completo` : 'mesmo valor do melhor completo') : `faltam ${cmp.split.missing.length} item(ns)`}</p></div>
      </div>}
      <div className="surface overflow-x-auto"><table className="w-full text-sm tabular-nums">
        <thead><tr className="text-left align-bottom"><th className="p-3">Item</th><th className="p-3 text-right">Qtd.</th>{resp.map((x) => <th key={x.id} className="p-3 text-right">{x.supplier?.name}<span className="block text-xs font-normal muted">{x.delivery_days != null ? `${x.delivery_days} dias` : 'prazo ?'}</span></th>)}</tr></thead>
        <tbody>{q.items.map((it) => <tr key={it.key} className="border-t border-black/5 dark:border-white/10"><td className="p-3">{it.name}</td><td className="p-3 text-right">{qty(it.quantity)} {it.unit}</td>
          {resp.map((x) => { const c = cmp?.responses.find((y) => y.id === x.id)?.lines[it.key]; return <td key={x.id} className={`p-3 text-right ${best[it.key]?.response_id === x.id ? 'font-black text-ok' : ''}`}>{c != null ? brl(c) : <span className="muted">—</span>}</td> })}</tr>)}</tbody>
        <tfoot><tr className="border-t-2 font-black"><td className="p-3" colSpan={2}>Total</td>{resp.map((x) => { const c = cmp?.responses.find((y) => y.id === x.id); return <td key={x.id} className="p-3 text-right">{brl(c?.total_cents ?? 0)}<span className="block text-xs font-normal">{c?.covered}/{c?.of} itens</span></td> })}</tr></tfoot>
      </table>{!resp.length && <p className="p-4 muted">Nenhuma proposta ainda.</p>}</div>
      {resp.map((x) => <Box key={x.id}>
        <div className="flex flex-wrap items-center gap-2"><b>{x.supplier?.name}</b><StatusPill status={x.status} labels={RESP_ST} />{x.id === q.winner_response_id && <Check size={16} className="text-ok" />}</div>
        <p className="text-xs muted">{x.supplier?.contact_phone}{x.supplier?.contact_email ? ` · ${x.supplier.contact_email}` : ''}{x.valid_until ? ` · válida até ${x.valid_until.split('-').reverse().join('/')}` : ''}</p>
        {x.notes && <p className="mt-1 whitespace-pre-line text-sm">{x.notes}</p>}
        {q.open && x.status === 'submitted' && <div className="mt-2 flex flex-wrap items-end gap-2">
          <Field label="Vencimento da conta"><input type="date" value={due} onChange={(e) => setDue(e.target.value)} className="field min-h-9 py-1" /></Field>
          <button onClick={() => { if (confirm(`Escolher ${x.supplier?.name}? A conta a pagar é lançada no financeiro.`)) accept.mutate(x.id) }} disabled={accept.isPending} className="btn-primary min-h-9 text-sm">Escolher este fornecedor</button></div>}
      </Box>)}
      {q.status === 'closed' && !q.received_at && <button onClick={() => receive.mutate()} disabled={receive.isPending} className="btn-primary"><PackageCheck size={16} /> Mercadoria recebida (dar entrada no estoque)</button>}
    </div>
  )
}

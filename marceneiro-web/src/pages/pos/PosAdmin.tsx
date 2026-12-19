import { useMemo, useState } from 'react'
import { Link } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ExternalLink, FileUp, Pencil, Plus, Printer, Scissors, X } from 'lucide-react'
import { api, apiUpload } from '@/services/api'
import { brl, can, moneyInput, parseMoney } from '@/lib'
import { Box, Empty, ErrorNote, Field } from '@/components/Bits'
import { usePanel } from '@/pages/PanelPages'
import type { MaterialItem } from '@/types'
import { DENOMINATIONS } from './pricing'
import { Receipt } from './Receipt'
import type { PosSettings, SaleResult } from './types'

type Prod = {
  id: number; sku: string; barcode: string | null; plu: string | null; kind: string; name: string; description: string | null; category: string | null; subcategory: string | null; brand: string | null
  manufacturer: string | null; vendor_name: string | null; unit: string; material_id: number | null; length_mm: number | null; width_mm: number | null; thickness_mm: number | null; weight_g: number | null
  color: string | null; texture: string | null; price_cents: number; price_m2_cents: number | null; prices: Record<string, number>; min_stock: number | null; max_stock: number | null; location: string | null
  fiscal: { ncm?: string; cest?: string; cfop?: string; origin?: number; notes?: string } | null; track_stock: boolean; weighable: boolean; pos_visible: boolean; active: boolean; stock: number | null
  cost_cents?: number | null
}
type ProdMeta = { units: Record<string, string>; kinds: Record<string, string>; table_kinds: Record<string, string>; tables: { id: number; name: string; kind: string; is_default: boolean; active: boolean; valid_from: string | null; valid_until: string | null }[]
  can_price: boolean; can_cost: boolean; categories: string[] }

const blankProd = { sku: '', barcode: '', plu: '', kind: 'good', name: '', description: '', category: '', subcategory: '', brand: '', manufacturer: '', vendor_name: '', unit: 'un', material_id: '' as number | '',
  length_mm: '', width_mm: '', thickness_mm: '', weight_g: '', color: '', texture: '', price: '', price_m2: '', cost: '', min_stock: '', max_stock: '', location: '', ncm: '', cest: '', cfop: '', origin: '',
  track_stock: false, weighable: false, pos_visible: true, active: true }
type ProdForm = typeof blankProd & { id?: number }
const intOrNull = (v: string) => (v.trim() === '' ? null : Math.trunc(Number(v)))
const numOrNull = (v: string) => (v.trim() === '' ? null : Number(v.replace(',', '.')))

/** Produtos e preços (ADR-074): cadastro unificado de venda, tabelas de preço, importação CSV e configurações do PDV. */
export function PanelProducts() {
  const { id, perms } = usePanel()
  const [tab, setTab] = useState<'produtos' | 'tabelas' | 'config'>('produtos')
  if (!can(perms, 'products.manage') && !can(perms, 'pos.sell')) return <Empty title="Seu acesso não inclui produtos." />
  return (
    <>
      <div className="flex flex-wrap items-center gap-2">
        <h2 className="text-xl font-black">Produtos e preços</h2>
        <Link to={`/pdv/${id}`} className="btn-primary ml-auto min-h-10 text-sm"><ExternalLink size={16} /> Abrir o PDV</Link>
      </div>
      <div role="tablist" className="flex gap-1">
        {(['produtos', 'tabelas', 'config'] as const).map((t) => <button key={t} role="tab" aria-selected={tab === t} onClick={() => setTab(t)} className={`chip ${tab === t ? 'chip-active' : ''}`}>
          {t === 'produtos' ? 'Produtos' : t === 'tabelas' ? 'Tabelas de preço' : 'Configurações do PDV'}</button>)}
      </div>
      {tab === 'produtos' ? <ProductsTab /> : tab === 'tabelas' ? <TablesTab /> : <SettingsTab />}
    </>
  )
}

function ProductsTab() {
  const { id, perms } = usePanel()
  const qc = useQueryClient()
  const [q, setQ] = useState('')
  const key = ['mc-pos-products', id, q]
  const r = useQuery({ queryKey: key, queryFn: () => api<{ data: Prod[]; meta: ProdMeta }>(`/marceneiro/painel/${id}/pdv/produtos?q=${encodeURIComponent(q)}`), placeholderData: (p) => p })
  const mats = useQuery({ queryKey: ['mcq-materials', id], queryFn: () => api<{ data: MaterialItem[] }>(`/marceneiro/painel/${id}/catalogo/materiais`), enabled: can(perms, 'products.manage') })
  const [f, setF] = useState<ProdForm | null>(null)
  const [imp, setImp] = useState<{ imported: number; error_count: number; errors: { line: number; error: string }[] } | null>(null)
  const refresh = () => qc.invalidateQueries({ queryKey: ['mc-pos-products', id] })
  const meta = r.data?.meta
  const save = useMutation({
    mutationFn: () => {
      if (!f) throw new Error('—')
      const body = { sku: f.sku, barcode: f.barcode || null, plu: f.plu || null, kind: f.kind, name: f.name, description: f.description || null, category: f.category || null, subcategory: f.subcategory || null,
        brand: f.brand || null, manufacturer: f.manufacturer || null, vendor_name: f.vendor_name || null, unit: f.unit, material_id: f.material_id || null, length_mm: intOrNull(f.length_mm), width_mm: intOrNull(f.width_mm),
        thickness_mm: intOrNull(f.thickness_mm), weight_g: intOrNull(f.weight_g), color: f.color || null, texture: f.texture || null, price_cents: parseMoney(f.price) ?? 0, price_m2_cents: f.price_m2 ? parseMoney(f.price_m2) : null,
        ...(meta?.can_cost ? { cost_cents: f.cost ? parseMoney(f.cost) : null } : {}), min_stock: numOrNull(f.min_stock), max_stock: numOrNull(f.max_stock), location: f.location || null,
        fiscal: { ncm: f.ncm || null, cest: f.cest || null, cfop: f.cfop || null, origin: f.origin === '' ? null : Number(f.origin) }, track_stock: f.track_stock, weighable: f.weighable, pos_visible: f.pos_visible, active: f.active }
      return api(`/marceneiro/painel/${id}/pdv/produtos${f.id ? `/${f.id}` : ''}`, { method: f.id ? 'PUT' : 'POST', body })
    },
    onSuccess: () => { setF(null); void refresh() },
  })
  const upload = useMutation({ mutationFn: (file: File) => { const fd = new FormData(); fd.append('file', file); return apiUpload<{ data: NonNullable<typeof imp> }>(`/marceneiro/painel/${id}/pdv/produtos/importar`, fd) },
    onSuccess: (x) => { setImp(x.data); void refresh() } })
  const edit = (p: Prod) => setF({ ...blankProd, id: p.id, sku: p.sku, barcode: p.barcode ?? '', plu: p.plu ?? '', kind: p.kind, name: p.name, description: p.description ?? '', category: p.category ?? '', subcategory: p.subcategory ?? '',
    brand: p.brand ?? '', manufacturer: p.manufacturer ?? '', vendor_name: p.vendor_name ?? '', unit: p.unit, material_id: p.material_id ?? '', length_mm: p.length_mm?.toString() ?? '', width_mm: p.width_mm?.toString() ?? '',
    thickness_mm: p.thickness_mm?.toString() ?? '', weight_g: p.weight_g?.toString() ?? '', color: p.color ?? '', texture: p.texture ?? '', price: moneyInput(p.price_cents), price_m2: moneyInput(p.price_m2_cents),
    cost: moneyInput(p.cost_cents ?? null), min_stock: p.min_stock?.toString() ?? '', max_stock: p.max_stock?.toString() ?? '', location: p.location ?? '', ncm: p.fiscal?.ncm ?? '', cest: p.fiscal?.cest ?? '',
    cfop: p.fiscal?.cfop ?? '', origin: p.fiscal?.origin?.toString() ?? '', track_stock: p.track_stock, weighable: p.weighable, pos_visible: p.pos_visible, active: p.active })
  const manage = can(perms, 'products.manage')
  const set = <K extends keyof ProdForm>(k: K, v: ProdForm[K]) => f && setF({ ...f, [k]: v })
  const mat = f && f.material_id ? mats.data?.data.find((m) => m.id === f.material_id) : undefined
  return (
    <>
      <div className="flex flex-wrap gap-2">
        <input aria-label="Buscar produto" value={q} onChange={(e) => setQ(e.target.value)} placeholder="Buscar por nome, SKU ou código" className="field min-w-60 flex-1" />
        {manage && <>
          <button type="button" onClick={() => setF({ ...blankProd })} className="btn-primary"><Plus size={18} /> Novo produto</button>
          <label className="btn-ghost cursor-pointer"><FileUp size={18} /> Importar Excel ou CSV<input type="file" accept=".xlsx,.csv,text/csv,text/plain,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" className="sr-only" onChange={(e) => { const x = e.target.files?.[0]; if (x) upload.mutate(x); e.target.value = '' }} /></label>
        </>}
      </div>
      <ErrorNote error={r.error ?? upload.error} />
      {imp && <Box><p className="font-bold">{imp.imported} produto(s) importado(s){imp.error_count ? `, ${imp.error_count} linha(s) com erro` : ''}.</p>
        {!!imp.errors.length && <ul className="mt-2 max-h-40 overflow-y-auto text-sm">{imp.errors.map((e) => <li key={e.line}>Linha {e.line}: {e.error}</li>)}</ul>}
        <p className="mt-2 text-xs muted">Planilha Excel (.xlsx, primeira aba) ou CSV. Colunas: sku; nome; preco; unidade; codigo_barras; categoria; custo; tipo. Para XML de nota fiscal de compra, use Compras › Receber com a nota fiscal.</p></Box>}
      {f && meta && <Box>
        <form onSubmit={(e) => { e.preventDefault(); save.mutate() }} className="grid gap-3 md:grid-cols-3">
          <h3 className="font-black md:col-span-3">{f.id ? 'Editar produto' : 'Novo produto'}</h3>
          <Field label="Nome" className="md:col-span-2"><input required minLength={2} maxLength={160} value={f.name} onChange={(e) => set('name', e.target.value)} className="field" /></Field>
          <Field label="Tipo"><select value={f.kind} onChange={(e) => set('kind', e.target.value)} className="field">{Object.entries(meta.kinds).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></Field>
          <Field label="SKU"><input required maxLength={60} value={f.sku} onChange={(e) => set('sku', e.target.value)} className="field" /></Field>
          <Field label="Código de barras" hint="EAN-13/EAN-8; conferimos o dígito"><input inputMode="numeric" maxLength={14} value={f.barcode} onChange={(e) => set('barcode', e.target.value.replace(/\D/g, ''))} className="field" /></Field>
          <Field label="Unidade de venda"><select value={f.unit} onChange={(e) => set('unit', e.target.value)} className="field">{Object.entries(meta.units).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></Field>
          {f.kind === 'sheet' && <Field label="Material (catálogo técnico)" className="md:col-span-2" hint="O tamanho da chapa vem daqui; o motor de engenharia usa o mesmo cadastro">
            <select required value={f.material_id} onChange={(e) => set('material_id', e.target.value ? Number(e.target.value) : '')} className="field"><option value="">Escolha</option>
              {mats.data?.data.map((m) => <option key={m.id} value={m.id}>{m.name} {m.sheet_length_mm ? `(${m.sheet_length_mm} × ${m.sheet_width_mm})` : '(sem tamanho)'}</option>)}</select></Field>}
          {f.kind === 'sheet' && mat?.price && <p className="self-end text-xs muted md:col-span-1">Custo no catálogo: chapa {mat.price.sheet_cents != null ? brl(mat.price.sheet_cents) : '—'} · m² {mat.price.m2_cents != null ? brl(mat.price.m2_cents) : '—'}</p>}
          <Field label={f.kind === 'sheet' ? 'Preço da chapa inteira (R$)' : 'Preço de venda (R$)'} hint={meta.can_price ? undefined : 'Só quem pode alterar preços'}>
            <input inputMode="decimal" disabled={!meta.can_price && !!f.id} value={f.price} onChange={(e) => set('price', e.target.value.replace(/[^\d,]/g, ''))} className="field" /></Field>
          {f.kind === 'sheet' && <Field label="Preço do m² para peça cortada (R$)" hint="Vazio = proporcional ao preço da chapa"><input inputMode="decimal" disabled={!meta.can_price && !!f.id} value={f.price_m2} onChange={(e) => set('price_m2', e.target.value.replace(/[^\d,]/g, ''))} className="field" /></Field>}
          {meta.can_cost && <Field label="Custo de aquisição (R$)"><input inputMode="decimal" value={f.cost} onChange={(e) => set('cost', e.target.value.replace(/[^\d,]/g, ''))} className="field" /></Field>}
          <Field label="Categoria"><input list="mc-cats" maxLength={60} value={f.category} onChange={(e) => set('category', e.target.value)} className="field" /><datalist id="mc-cats">{meta.categories.map((c) => <option key={c} value={c} />)}</datalist></Field>
          <Field label="Subcategoria"><input maxLength={60} value={f.subcategory} onChange={(e) => set('subcategory', e.target.value)} className="field" /></Field>
          <Field label="Marca"><input maxLength={60} value={f.brand} onChange={(e) => set('brand', e.target.value)} className="field" /></Field>
          <Field label="Fabricante"><input maxLength={80} value={f.manufacturer} onChange={(e) => set('manufacturer', e.target.value)} className="field" /></Field>
          <Field label="Fornecedor"><input maxLength={120} value={f.vendor_name} onChange={(e) => set('vendor_name', e.target.value)} className="field" /></Field>
          <Field label="Cor / textura"><div className="flex gap-2"><input aria-label="Cor" maxLength={60} value={f.color} onChange={(e) => set('color', e.target.value)} className="field" /><input aria-label="Textura" maxLength={60} value={f.texture} onChange={(e) => set('texture', e.target.value)} className="field" /></div></Field>
          <Field label="Dimensões C × L × E (mm)" className="md:col-span-2"><div className="flex gap-2">
            {(['length_mm', 'width_mm', 'thickness_mm'] as const).map((k) => <input key={k} aria-label={k} inputMode="numeric" value={f[k]} onChange={(e) => set(k, e.target.value.replace(/\D/g, ''))} className="field" />)}</div></Field>
          <Field label="Peso (g)"><input inputMode="numeric" value={f.weight_g} onChange={(e) => set('weight_g', e.target.value.replace(/\D/g, ''))} className="field" /></Field>
          <Field label="Estoque mínimo / máximo"><div className="flex gap-2"><input aria-label="Mínimo" inputMode="decimal" value={f.min_stock} onChange={(e) => set('min_stock', e.target.value)} className="field" /><input aria-label="Máximo" inputMode="decimal" value={f.max_stock} onChange={(e) => set('max_stock', e.target.value)} className="field" /></div></Field>
          <Field label="Localização física"><input maxLength={60} value={f.location} onChange={(e) => set('location', e.target.value)} className="field" /></Field>
          <Field label="Código de balança (PLU)" hint="4 a 6 dígitos, para etiquetas de peso"><input inputMode="numeric" maxLength={6} value={f.plu} onChange={(e) => set('plu', e.target.value.replace(/\D/g, ''))} className="field" /></Field>
          <fieldset className="grid gap-2 rounded-xl border border-black/10 p-3 md:col-span-3 md:grid-cols-4 dark:border-white/15"><legend className="px-1 text-sm font-bold">Dados fiscais (para o contador conferir; emissão fiscal está desligada)</legend>
            <Field label="NCM"><input inputMode="numeric" maxLength={8} value={f.ncm} onChange={(e) => set('ncm', e.target.value.replace(/\D/g, ''))} className="field" /></Field>
            <Field label="CEST"><input inputMode="numeric" maxLength={7} value={f.cest} onChange={(e) => set('cest', e.target.value.replace(/\D/g, ''))} className="field" /></Field>
            <Field label="CFOP"><input inputMode="numeric" maxLength={4} value={f.cfop} onChange={(e) => set('cfop', e.target.value.replace(/\D/g, ''))} className="field" /></Field>
            <Field label="Origem (0–8)"><input inputMode="numeric" maxLength={1} value={f.origin} onChange={(e) => set('origin', e.target.value.replace(/[^0-8]/g, ''))} className="field" /></Field>
          </fieldset>
          <div className="flex flex-wrap gap-4 md:col-span-3">
            {([['track_stock', 'Controlar estoque'], ['weighable', 'Vendido por peso (balança)'], ['pos_visible', 'Aparece no PDV'], ['active', 'Ativo']] as const).map(([k, l]) =>
              <label key={k} className="flex items-center gap-2"><input type="checkbox" checked={f[k]} onChange={(e) => set(k, e.target.checked)} /> {l}</label>)}
          </div>
          <Field label="Descrição" className="md:col-span-3"><textarea maxLength={3000} rows={2} value={f.description} onChange={(e) => set('description', e.target.value)} className="field py-2" /></Field>
          <ErrorNote error={save.error} />
          <div className="flex gap-2 md:col-span-3"><button className="btn-primary" disabled={save.isPending}>Salvar</button><button type="button" onClick={() => setF(null)} className="btn-ghost">Cancelar</button></div>
        </form>
      </Box>}
      {r.data && !r.data.data.length && !f ? <Empty title="Nenhum produto ainda."><p className="text-sm muted">Cadastre os itens de balcão (chapas, ferragens, fitas, serviços) ou importe uma planilha CSV.</p></Empty> : (
        <div className="surface overflow-x-auto p-0"><table className="w-full text-sm">
          <thead><tr className="text-left muted"><th className="p-3">Produto</th><th>SKU</th><th>Unidade</th><th className="text-right">Preço</th><th className="text-right">Estoque</th><th className="p-3" /></tr></thead>
          <tbody>{r.data?.data.map((p) => (
            <tr key={p.id} className={`border-t border-black/5 dark:border-white/10 ${p.active ? '' : 'opacity-50'}`}>
              <td className="p-3"><b>{p.name}</b><span className="block text-xs muted">{meta?.kinds[p.kind]}{p.category ? ` · ${p.category}` : ''}{p.barcode ? ` · ${p.barcode}` : ''}</span></td>
              <td>{p.sku}</td><td>{meta?.units[p.unit] ?? p.unit}</td><td className="text-right tabular-nums">{brl(p.price_cents)}{p.price_m2_cents != null && <span className="block text-xs muted">{brl(p.price_m2_cents)}/m²</span>}</td>
              <td className={`text-right tabular-nums ${p.track_stock && p.min_stock != null && (p.stock ?? 0) <= p.min_stock ? 'font-bold text-alert' : ''}`}>{p.track_stock ? (p.stock ?? 0).toLocaleString('pt-BR') : '—'}</td>
              <td className="p-3 text-right">{manage && <button type="button" onClick={() => edit(p)} aria-label={`Editar ${p.name}`} className="rounded-lg p-2 hover:bg-black/5 dark:hover:bg-white/10"><Pencil size={16} /></button>}</td>
            </tr>
          ))}</tbody>
        </table></div>
      )}
      <p className="text-xs muted">Entrada de mercadoria e ajuste de estoque ficam em Estoque. Produto com “Controlar estoque” baixa sozinho em cada venda do PDV.</p>
    </>
  )
}

function TablesTab() {
  const { id, perms } = usePanel()
  const qc = useQueryClient()
  const r = useQuery({ queryKey: ['mc-pos-products', id, ''], queryFn: () => api<{ data: Prod[]; meta: ProdMeta }>(`/marceneiro/painel/${id}/pdv/produtos?q=`) })
  const [t, setT] = useState<{ id?: number; name: string; kind: string; is_default: boolean; active: boolean; valid_from: string; valid_until: string } | null>(null)
  const [sel, setSel] = useState<number | null>(null)
  const [edits, setEdits] = useState<Record<number, string>>({})
  const refresh = () => qc.invalidateQueries({ queryKey: ['mc-pos-products', id] })
  const saveT = useMutation({ mutationFn: () => api(`/marceneiro/painel/${id}/pdv/tabelas${t?.id ? `/${t.id}` : ''}`, { method: t?.id ? 'PUT' : 'POST', body: { ...t, valid_from: t?.valid_from || null, valid_until: t?.valid_until || null } }),
    onSuccess: () => { setT(null); void refresh() } })
  const saveP = useMutation({ mutationFn: () => api(`/marceneiro/painel/${id}/pdv/tabelas/${sel}/precos`, { method: 'PUT', body: { prices: Object.entries(edits).map(([pid, v]) => ({ product_id: Number(pid), price_cents: v.trim() === '' ? null : parseMoney(v) })) } }),
    onSuccess: () => { setEdits({}); void refresh() } })
  const meta = r.data?.meta
  const table = meta?.tables.find((x) => x.id === sel)
  return (
    <>
      <Box>
        <div className="flex items-center gap-2"><h3 className="font-black">Tabelas</h3>
          {can(perms, 'products.manage') && <button type="button" onClick={() => setT({ name: '', kind: 'retail', is_default: false, active: true, valid_from: '', valid_until: '' })} className="btn-ghost ml-auto min-h-10 text-sm"><Plus size={16} /> Nova tabela</button>}</div>
        <p className="mt-1 text-sm muted">Sem tabela, vale o preço do produto. Numa tabela, o produto sem preço próprio também usa o preço do produto.</p>
        <ul className="mt-2 divide-y divide-black/5 dark:divide-white/10">{meta?.tables.map((x) => (
          <li key={x.id} className="flex flex-wrap items-center gap-2 py-2">
            <button type="button" onClick={() => { setSel(x.id); setEdits({}) }} className={`font-bold underline-offset-2 ${sel === x.id ? 'underline' : ''}`}>{x.name}</button>
            <span className="chip">{meta.table_kinds[x.kind]}</span>{x.is_default && <span className="chip">Padrão do PDV</span>}{!x.active && <span className="chip">Inativa</span>}
            {(x.valid_from || x.valid_until) && <span className="text-xs muted">{x.valid_from ?? '…'} a {x.valid_until ?? '…'}</span>}
            {can(perms, 'products.manage') && <button type="button" onClick={() => setT({ id: x.id, name: x.name, kind: x.kind, is_default: x.is_default, active: x.active, valid_from: x.valid_from ?? '', valid_until: x.valid_until ?? '' })} aria-label={`Editar ${x.name}`} className="ml-auto rounded-lg p-2 hover:bg-black/5"><Pencil size={16} /></button>}
          </li>))}</ul>
        {t && meta && <form onSubmit={(e) => { e.preventDefault(); saveT.mutate() }} className="mt-3 grid gap-3 rounded-xl bg-black/5 p-4 sm:grid-cols-3 dark:bg-white/5">
          <Field label="Nome"><input required minLength={2} maxLength={60} value={t.name} onChange={(e) => setT({ ...t, name: e.target.value })} className="field" /></Field>
          <Field label="Tipo"><select value={t.kind} onChange={(e) => setT({ ...t, kind: e.target.value })} className="field">{Object.entries(meta.table_kinds).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></Field>
          <div className="flex flex-col justify-end gap-1"><label className="flex items-center gap-2"><input type="checkbox" checked={t.is_default} onChange={(e) => setT({ ...t, is_default: e.target.checked })} /> Padrão do PDV</label>
            <label className="flex items-center gap-2"><input type="checkbox" checked={t.active} onChange={(e) => setT({ ...t, active: e.target.checked })} /> Ativa</label></div>
          <Field label="Vale de"><input type="date" value={t.valid_from} onChange={(e) => setT({ ...t, valid_from: e.target.value })} className="field" /></Field>
          <Field label="Vale até"><input type="date" value={t.valid_until} onChange={(e) => setT({ ...t, valid_until: e.target.value })} className="field" /></Field>
          <ErrorNote error={saveT.error} />
          <div className="flex gap-2 sm:col-span-3"><button className="btn-primary" disabled={saveT.isPending}>Salvar</button><button type="button" onClick={() => setT(null)} className="btn-ghost">Cancelar</button></div>
        </form>}
      </Box>
      {table && <Box>
        <div className="flex items-center gap-2"><h3 className="font-black">Preços em “{table.name}”</h3>
          {can(perms, 'prices.edit') && !!Object.keys(edits).length && <button type="button" onClick={() => saveP.mutate()} disabled={saveP.isPending} className="btn-primary ml-auto min-h-10 text-sm">Salvar {Object.keys(edits).length} preço(s)</button>}</div>
        {!can(perms, 'prices.edit') && <p className="mt-1 text-sm muted">Só quem pode alterar preços edita esta tabela.</p>}
        <ErrorNote error={saveP.error} />
        <div className="mt-2 max-h-[60vh] overflow-y-auto"><table className="w-full text-sm"><thead><tr className="text-left muted"><th className="py-1">Produto</th><th className="text-right">Preço do produto</th><th className="text-right">Nesta tabela</th></tr></thead>
          <tbody>{r.data?.data.map((p) => {
            const cur = p.prices[String(table.id)]
            return <tr key={p.id} className="border-t border-black/5 dark:border-white/10"><td className="py-1.5">{p.name}<span className="block text-xs muted">{p.sku}</span></td><td className="text-right muted">{brl(p.price_cents)}</td>
              <td className="text-right"><input aria-label={`Preço de ${p.name} em ${table.name}`} inputMode="decimal" disabled={!can(perms, 'prices.edit')} placeholder="usar do produto"
                value={edits[p.id] ?? (cur != null ? moneyInput(cur) : '')} onChange={(e) => setEdits({ ...edits, [p.id]: e.target.value.replace(/[^\d,]/g, '') })} className="field min-h-10 w-36 text-right" /></td></tr>
          })}</tbody></table></div>
      </Box>}
    </>
  )
}

function SettingsTab() {
  const { id, perms } = usePanel()
  const r = useQuery({ queryKey: ['mc-pos-settings', id], queryFn: () => api<{ data: { settings: PosSettings } }>(`/marceneiro/painel/${id}/pdv/catalogo`).then((x) => x.data.settings) })
  const [f, setF] = useState<Record<string, string | boolean> | null>(null)
  const s = r.data
  const cur = f ?? (s ? { discount_limit: String(s.discount_limit_bp / 100).replace('.', ','), cut_price: moneyInput(s.cut_price_cents), edge_price: moneyInput(s.edge_price_m_cents), edge_waste_pct: String(s.edge_waste_pct),
    cut_policy: s.cut_policy, scale_plu_digits: String(s.scale_plu_digits), scale_mode: s.scale_mode, receipt_width: String(s.receipt_width), receipt_header: s.receipt_header, receipt_footer: s.receipt_footer, allow_negative_stock: s.allow_negative_stock } : null)
  const save = useMutation({ mutationFn: () => {
    const c = cur!
    const prices = can(perms, 'prices.edit') ? { discount_limit_bp: Math.round(Number(String(c.discount_limit).replace(',', '.') || 0) * 100), cut_price_cents: c.cut_price ? parseMoney(String(c.cut_price)) : null,
      edge_price_m_cents: c.edge_price ? parseMoney(String(c.edge_price)) : null } : {}
    return api(`/marceneiro/painel/${id}/pdv/configuracoes`, { method: 'PUT', body: { ...prices, edge_waste_pct: Number(c.edge_waste_pct) || 0, cut_policy: c.cut_policy, scale_plu_digits: Number(c.scale_plu_digits), scale_mode: c.scale_mode,
      receipt_width: Number(c.receipt_width), receipt_header: c.receipt_header || null, receipt_footer: c.receipt_footer || null, allow_negative_stock: !!c.allow_negative_stock } })
  }, onSuccess: () => { setF(null); void r.refetch() } })
  if (!can(perms, 'workshop.edit')) return <Empty title="Só a gestão muda as configurações do PDV." />
  if (!cur) return <p className="muted">Carregando…</p>
  const set = (k: string, v: string | boolean) => setF({ ...cur, [k]: v })
  const priceLock = !can(perms, 'prices.edit')
  return (
    <Box>
      <form onSubmit={(e) => { e.preventDefault(); save.mutate() }} className="grid gap-3 md:grid-cols-3">
        <Field label="Limite de desconto sem autorização (%)" hint="0 = só quem tem permissão de desconto"><input inputMode="decimal" disabled={priceLock} value={String(cur.discount_limit)} onChange={(e) => set('discount_limit', e.target.value)} className="field" /></Field>
        <Field label="Preço por corte (R$)" hint="Vazio = corte não é cobrado"><input inputMode="decimal" disabled={priceLock} value={String(cur.cut_price)} onChange={(e) => set('cut_price', e.target.value.replace(/[^\d,]/g, ''))} className="field" /></Field>
        <Field label="Fita de borda: preço do metro (R$)"><input inputMode="decimal" disabled={priceLock} value={String(cur.edge_price)} onChange={(e) => set('edge_price', e.target.value.replace(/[^\d,]/g, ''))} className="field" /></Field>
        <Field label="Perda de fita (%)"><input inputMode="numeric" value={String(cur.edge_waste_pct)} onChange={(e) => set('edge_waste_pct', e.target.value.replace(/\D/g, ''))} className="field" /></Field>
        <Field label="Peça cortada cobra"><select value={String(cur.cut_policy)} onChange={(e) => set('cut_policy', e.target.value)} className="field"><option value="proportional">Só a área da peça</option><option value="full_sheet">A chapa inteira</option></select></Field>
        <Field label="Cupom"><select value={String(cur.receipt_width)} onChange={(e) => set('receipt_width', e.target.value)} className="field"><option value="80">Bobina 80 mm</option><option value="58">Bobina 58 mm</option></select></Field>
        <Field label="Balança: dígitos do código (PLU)"><select value={String(cur.scale_plu_digits)} onChange={(e) => set('scale_plu_digits', e.target.value)} className="field">{[4, 5, 6].map((n) => <option key={n} value={n}>{n}</option>)}</select></Field>
        <Field label="Balança: etiqueta traz"><select value={String(cur.scale_mode)} onChange={(e) => set('scale_mode', e.target.value)} className="field"><option value="weight">Peso (gramas)</option><option value="price">Preço (centavos)</option></select></Field>
        <label className="flex items-center gap-2 self-end"><input type="checkbox" checked={!!cur.allow_negative_stock} onChange={(e) => set('allow_negative_stock', e.target.checked)} /> Vender mesmo sem saldo no sistema</label>
        <Field label="Texto no topo do cupom" className="md:col-span-3"><textarea maxLength={300} rows={2} value={String(cur.receipt_header)} onChange={(e) => set('receipt_header', e.target.value)} className="field py-2" /></Field>
        <Field label="Texto no rodapé do cupom" className="md:col-span-3"><textarea maxLength={300} rows={2} value={String(cur.receipt_footer)} onChange={(e) => set('receipt_footer', e.target.value)} className="field py-2" /></Field>
        <p className="text-xs muted md:col-span-3">O cupom sai como “documento sem valor fiscal” enquanto o módulo fiscal estiver desligado. A impressora térmica funciona pela impressão do navegador (escolha a bobina acima). Leitor de código USB funciona sem instalar nada.</p>
        <ErrorNote error={save.error ?? r.error} />
        <div className="md:col-span-3"><button className="btn-primary" disabled={save.isPending}>Salvar configurações</button></div>
      </form>
    </Box>
  )
}

// ------------------------------------------------------------------ caixa

type Reg = { id: number; name: string; code: string; branch_id: number | null; warehouse_id: number | null; active: boolean; mp_terminal_id?: string | null; session: { id: number; opened_at: string; opened_by: string | null; opened_by_id: number | null } | null }
type Sess = { id: number; register: string | null; register_id: number; status: string; opened_at: string; opened_by: string | null; opening_cents: number; closed_at: string | null; closed_by: string | null
  expected_cents: number | null; counted_cents: number | null; difference_cents: number | null; justification: string | null
  summary: { expected_cash_cents: number; by_method: Record<string, number>; by_kind: Record<string, number>; sales_count: number; sales_cents: number; cancelled_count: number; receivable_cents: number } | null
  movements?: { id: number; kind: string; kind_label: string; method: string; amount_cents: number; user: string | null; sale: string | null; note: string | null; at: string | null }[] }
const METHOD: Record<string, string> = { cash: 'Dinheiro', debit: 'Débito', credit: 'Crédito', pix: 'Pix', transfer: 'Transferência', boleto: 'Boleto', term: 'A prazo' }
const dt = (iso: string | null) => (iso ? new Date(iso).toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short' }) : '—')

/** Caixa (seção 10): caixas, turnos, sangria/suprimento/transferência, conferência por cédula e relatórios. */
export function PanelCash() {
  const { id, perms } = usePanel()
  const qc = useQueryClient()
  const regs = useQuery({ queryKey: ['mc-cash-regs', id], queryFn: () => api<{ data: Reg[] }>(`/marceneiro/painel/${id}/pdv/caixas`) })
  const [sessId, setSessId] = useState<number | null>(null)
  const [newReg, setNewReg] = useState<{ id?: number; name: string; code: string; active: boolean; mp_terminal_id?: string | null } | null>(null)
  const terms = useQuery({ queryKey: ['mc-mp-terminals', id], queryFn: () => api<{ data: { id: string; operating_mode: string | null }[] }>(`/marceneiro/painel/${id}/pdv/maquininhas`), enabled: !!newReg && can(perms, 'branches.manage'), retry: false })
  const pdvMode = useMutation({ mutationFn: (t: string) => api(`/marceneiro/painel/${id}/pdv/maquininhas/modo-pdv`, { method: 'POST', body: { terminal_id: t } }), onSuccess: () => { void terms.refetch() } })
  const [from, setFrom] = useState(() => { const d = new Date(); d.setDate(d.getDate() - 30); return d.toISOString().slice(0, 10) })
  const [to, setTo] = useState(() => new Date().toISOString().slice(0, 10))
  const canHist = can(perms, 'cash.close') || can(perms, 'finance.view')
  const hist = useQuery({ queryKey: ['mc-cash-hist', id, from, to], queryFn: () => api<{ data: Sess[]; report: { by_operator: { id: number | null; name: string; sales: number; total_cents: number; discount_cents: number; cancelled: number }[]; by_register: { id: number | null; name: string; sales: number; total_cents: number; cancelled: number }[]; sessions: number; differences_cents: number; sessions_with_difference: number } }>(`/marceneiro/painel/${id}/pdv/turnos?from=${from}&to=${to}`), enabled: canHist })
  const saveReg = useMutation({ mutationFn: () => api(`/marceneiro/painel/${id}/pdv/caixas${newReg?.id ? `/${newReg.id}` : ''}`, { method: newReg?.id ? 'PUT' : 'POST', body: newReg }),
    onSuccess: () => { setNewReg(null); void qc.invalidateQueries({ queryKey: ['mc-cash-regs', id] }) } })
  if (!can(perms, 'pos.sell') && !can(perms, 'cash.operate') && !can(perms, 'cash.close')) return <Empty title="Seu acesso não inclui o caixa." />
  return (
    <>
      <div className="flex flex-wrap items-center gap-2"><h2 className="text-xl font-black">Caixa</h2><Link to={`/pdv/${id}`} className="btn-primary ml-auto min-h-10 text-sm"><ExternalLink size={16} /> Abrir o PDV</Link></div>
      <ErrorNote error={regs.error} />
      <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">{regs.data?.data.map((r) => (
        <div key={r.id} className={`surface p-4 ${r.active ? '' : 'opacity-60'}`}>
          <div className="flex items-center gap-2"><b className="text-lg">{r.name}</b><span className="chip">{r.code}</span>
            <span className={`ml-auto chip ${r.session ? 'border-ok text-ok' : ''}`}>{r.session ? 'Aberto' : 'Fechado'}</span></div>
          {r.session ? <><p className="mt-1 text-sm muted">Aberto por {r.session.opened_by ?? '—'} em {dt(r.session.opened_at)}</p>
            <button type="button" onClick={() => setSessId(r.session!.id)} className="btn-ghost mt-3 min-h-10 w-full text-sm">Ver turno, sangria e fechamento</button></>
            : <p className="mt-1 text-sm muted">Abra pelo PDV para começar a vender.</p>}
          {can(perms, 'branches.manage') && <button type="button" onClick={() => setNewReg({ id: r.id, name: r.name, code: r.code, active: r.active, mp_terminal_id: r.mp_terminal_id ?? null })} className="mt-2 text-xs underline">Editar caixa</button>}
        </div>
      ))}
        {can(perms, 'branches.manage') && <button type="button" onClick={() => setNewReg({ name: '', code: '', active: true })} className="surface flex min-h-28 items-center justify-center gap-2 p-4 font-semibold"><Plus size={18} /> Novo caixa</button>}
      </div>
      {newReg && <Box><form onSubmit={(e) => { e.preventDefault(); saveReg.mutate() }} className="grid gap-3 sm:grid-cols-3">
        <Field label="Nome"><input required minLength={2} maxLength={60} value={newReg.name} onChange={(e) => setNewReg({ ...newReg, name: e.target.value })} className="field" /></Field>
        <Field label="Código"><input required value={newReg.code} onChange={(e) => setNewReg({ ...newReg, code: e.target.value.toUpperCase().replace(/[^A-Z0-9-]/g, '').slice(0, 10) })} className="field" /></Field>
        {newReg.id && <label className="flex items-center gap-2 self-end"><input type="checkbox" checked={newReg.active} onChange={(e) => setNewReg({ ...newReg, active: e.target.checked })} /> Ativo</label>}
        <Field label="Maquininha Mercado Pago (Point)" className="sm:col-span-3" hint={terms.error ? (terms.error as Error).message : 'A maquininha precisa estar no modo PDV para receber cobranças do caixa.'}>
          <div className="flex flex-wrap gap-2"><select value={newReg.mp_terminal_id ?? ''} onChange={(e) => setNewReg({ ...newReg, mp_terminal_id: e.target.value || null })} className="field max-w-md">
            <option value="">Nenhuma</option>{newReg.mp_terminal_id && !terms.data?.data.some((t) => t.id === newReg.mp_terminal_id) && <option value={newReg.mp_terminal_id}>{newReg.mp_terminal_id}</option>}
            {terms.data?.data.map((t) => <option key={t.id} value={t.id}>{t.id} ({t.operating_mode === 'PDV' ? 'modo PDV' : t.operating_mode ?? 'modo ?'})</option>)}</select>
            {newReg.mp_terminal_id && terms.data?.data.find((t) => t.id === newReg.mp_terminal_id)?.operating_mode !== 'PDV' && terms.data &&
              <button type="button" onClick={() => pdvMode.mutate(newReg.mp_terminal_id!)} disabled={pdvMode.isPending} className="btn-ghost">Colocar em modo PDV</button>}</div>
          <ErrorNote error={pdvMode.error} /></Field>
        <ErrorNote error={saveReg.error} />
        <div className="flex gap-2 sm:col-span-3"><button className="btn-primary" disabled={saveReg.isPending}>Salvar</button><button type="button" onClick={() => setNewReg(null)} className="btn-ghost">Cancelar</button></div>
      </form></Box>}
      {(can(perms, 'cash.close') || can(perms, 'refunds.manage')) && <OrphanCharges />}
      {sessId && <SessionBox sid={sessId} registers={regs.data?.data ?? []} onClose={() => { setSessId(null); void qc.invalidateQueries({ queryKey: ['mc-cash-regs', id] }); void hist.refetch() }} />}
      {canHist && <Box>
        <div className="flex flex-wrap items-end gap-2"><h3 className="font-black">Turnos e relatório</h3>
          <label className="ml-auto text-xs muted">De<input type="date" value={from} onChange={(e) => setFrom(e.target.value)} className="field mt-0.5 min-h-10 w-auto py-1" /></label>
          <label className="text-xs muted">Até<input type="date" value={to} onChange={(e) => setTo(e.target.value)} className="field mt-0.5 min-h-10 w-auto py-1" /></label></div>
        <ErrorNote error={hist.error} />
        {hist.data?.report && <>
          <p className="mt-2 text-sm">{hist.data.report.sessions} turno(s) · diferenças somadas <b className={hist.data.report.differences_cents ? 'text-alert' : ''}>{brl(hist.data.report.differences_cents)}</b> em {hist.data.report.sessions_with_difference} turno(s)</p>
          <div className="mt-3 grid gap-4 lg:grid-cols-2">
            {([['Por operador', hist.data.report.by_operator], ['Por caixa', hist.data.report.by_register]] as const).map(([t, rows]) => (
              <div key={t}><h4 className="text-sm font-bold">{t}</h4><table className="mt-1 w-full text-sm"><thead><tr className="text-left muted"><th>Nome</th><th className="text-right">Vendas</th><th className="text-right">Total</th><th className="text-right">Cancel.</th></tr></thead>
                <tbody>{rows.map((x) => <tr key={String(x.id)} className="border-t border-black/5 dark:border-white/10"><td className="py-1">{x.name}</td><td className="text-right">{x.sales}</td><td className="text-right tabular-nums">{brl(x.total_cents)}</td><td className="text-right">{x.cancelled}</td></tr>)}</tbody></table></div>
            ))}
          </div>
          <table className="mt-4 w-full text-sm"><thead><tr className="text-left muted"><th className="py-1">Caixa</th><th>Aberto</th><th>Fechado</th><th className="text-right">Vendas</th><th className="text-right">Diferença</th><th /></tr></thead>
            <tbody>{hist.data.data.map((s) => <tr key={s.id} className="border-t border-black/5 dark:border-white/10">
              <td className="py-1.5">{s.register}</td><td>{dt(s.opened_at)}<span className="block text-xs muted">{s.opened_by}</span></td><td>{s.status === 'open' ? 'aberto' : dt(s.closed_at)}<span className="block text-xs muted">{s.closed_by}</span></td>
              <td className="text-right tabular-nums">{s.summary ? brl(s.summary.sales_cents) : '—'}</td><td className={`text-right tabular-nums ${s.difference_cents ? 'font-bold text-alert' : ''}`}>{s.difference_cents == null ? '—' : brl(s.difference_cents)}</td>
              <td className="text-right"><button type="button" onClick={() => setSessId(s.id)} className="text-xs underline">detalhe</button></td></tr>)}</tbody></table>
        </>}
      </Box>}
    </>
  )
}

/** Pix/Point pagos que não entraram em venda (aparelho desligou, venda abandonada): estornar ou conferir. */
function OrphanCharges() {
  const { id } = usePanel()
  const r = useQuery({ queryKey: ['mc-pos-orphans', id], queryFn: () => api<{ data: { id: number; method: string; amount_cents: number; status: string; created_at: string }[] }>(`/marceneiro/painel/${id}/pdv/cobrancas/pendentes`), retry: false })
  const refund = useMutation({ mutationFn: (cid: number) => api(`/marceneiro/painel/${id}/pdv/cobrancas/${cid}/cancelar`, { method: 'POST' }), onSuccess: () => { void r.refetch() } })
  if (!r.data?.data.length) return null
  return (
    <Box className="border-2 border-amber-400">
      <h3 className="font-black">Cobranças do Mercado Pago sem venda</h3>
      <p className="text-sm muted">Foram pagas (ou precisam de conferência na maquininha) mas não entraram em nenhuma venda. Estorne ou refaça a venda.</p>
      <ErrorNote error={refund.error} />
      <ul className="mt-2 divide-y divide-black/5 text-sm dark:divide-white/10">{r.data.data.map((c) => <li key={c.id} className="flex flex-wrap items-center gap-2 py-2">
        <span>{dt(c.created_at)} · {c.method === 'pix_mp' ? 'Pix' : 'Point'} · {c.status === 'approved' ? 'pago' : 'conferir na maquininha'}</span><b className="ml-auto">{brl(c.amount_cents)}</b>
        <button type="button" onClick={() => { if (confirm('Estornar/cancelar esta cobrança no Mercado Pago?')) refund.mutate(c.id) }} className="btn-ghost min-h-9 text-sm">Estornar</button></li>)}</ul>
    </Box>
  )
}

function SessionBox({ sid, registers, onClose }: { sid: number; registers: Reg[]; onClose: () => void }) {
  const { id, perms } = usePanel()
  const r = useQuery({ queryKey: ['mc-cash-sess', id, sid], queryFn: () => api<{ data: Sess }>(`/marceneiro/painel/${id}/pdv/turnos/${sid}`) })
  const [mv, setMv] = useState<{ kind: 'supply' | 'withdrawal' | 'transfer'; amount: string; note: string; to: string } | null>(null)
  const [counts, setCounts] = useState<Record<number, string>>({})
  const [just, setJust] = useState('')
  const move = useMutation({ mutationFn: () => api(`/marceneiro/painel/${id}/pdv/turnos/${sid}/movimento`, { method: 'POST', body: { kind: mv?.kind, amount_cents: parseMoney(mv?.amount ?? '') ?? 0, note: mv?.note || null, to_session_id: mv?.to ? Number(mv.to) : null } }),
    onSuccess: () => { setMv(null); void r.refetch() } })
  const close = useMutation({ mutationFn: () => api(`/marceneiro/painel/${id}/pdv/turnos/${sid}/fechar`, { method: 'POST', body: { counts: Object.fromEntries(Object.entries(counts).filter(([, v]) => v !== '').map(([k, v]) => [k, Number(v)])), justification: just || null } }),
    onSuccess: () => { void r.refetch() } })
  const s = r.data?.data
  const counted = useMemo(() => Object.entries(counts).reduce((a, [d, n]) => a + Number(d) * (Number(n) || 0), 0), [counts])
  if (!s) return <Box><ErrorNote error={r.error} /><p className="muted">Carregando…</p></Box>
  const open = s.status === 'open'
  const others = registers.filter((x) => x.session && x.session.id !== s.id)
  const diff = s.summary ? counted - s.summary.expected_cash_cents : 0
  return (
    <Box className="border-2 border-brand/50">
      <div className="flex items-center gap-2"><h3 className="text-lg font-black">{s.register} · turno {open ? 'aberto' : 'fechado'}</h3><button type="button" onClick={onClose} aria-label="Fechar detalhe" className="ml-auto rounded-lg p-2 hover:bg-black/5"><X size={18} /></button></div>
      <p className="text-sm muted">Aberto por {s.opened_by} em {dt(s.opened_at)} com {brl(s.opening_cents)}{s.closed_at ? ` · fechado por ${s.closed_by} em ${dt(s.closed_at)}` : ''}</p>
      {s.summary && <div className="mt-3 grid grid-cols-2 gap-2 md:grid-cols-4">
        <div className="rounded-xl bg-black/5 p-3 dark:bg-white/5"><p className="text-xs muted">Dinheiro esperado</p><p className="text-xl font-black">{brl(s.summary.expected_cash_cents)}</p></div>
        <div className="rounded-xl bg-black/5 p-3 dark:bg-white/5"><p className="text-xs muted">Vendas ({s.summary.sales_count})</p><p className="text-xl font-black">{brl(s.summary.sales_cents)}</p></div>
        <div className="rounded-xl bg-black/5 p-3 dark:bg-white/5"><p className="text-xs muted">A prazo / boleto</p><p className="text-xl font-black">{brl(s.summary.receivable_cents)}</p></div>
        <div className="rounded-xl bg-black/5 p-3 dark:bg-white/5"><p className="text-xs muted">Cancelamentos</p><p className="text-xl font-black">{s.summary.cancelled_count}</p></div>
      </div>}
      {s.summary && <p className="mt-2 text-sm">Por forma (líquido): {Object.entries(s.summary.by_method).map(([k, v]) => `${METHOD[k] ?? k} ${brl(v)}`).join(' · ') || '—'}</p>}
      {!open && <p className={`mt-2 rounded-xl p-3 text-sm ${s.difference_cents ? 'bg-red-50 text-red-900 dark:bg-red-950 dark:text-red-100' : 'bg-green-50 text-green-900 dark:bg-green-950 dark:text-green-100'}`}>
        Contado {brl(s.counted_cents ?? 0)} · esperado {brl(s.expected_cents ?? 0)} · diferença {brl(s.difference_cents ?? 0)}{s.justification ? ` — ${s.justification}` : ''}</p>}
      {open && <div className="mt-3 flex flex-wrap gap-2">
        {can(perms, 'cash.operate') && <button type="button" onClick={() => setMv({ kind: 'supply', amount: '', note: '', to: '' })} className="btn-ghost min-h-10 text-sm">Suprimento</button>}
        {can(perms, 'cash.withdraw') && <button type="button" onClick={() => setMv({ kind: 'withdrawal', amount: '', note: '', to: '' })} className="btn-ghost min-h-10 text-sm">Sangria</button>}
        {can(perms, 'cash.withdraw') && others.length > 0 && <button type="button" onClick={() => setMv({ kind: 'transfer', amount: '', note: '', to: String(others[0].session!.id) })} className="btn-ghost min-h-10 text-sm">Transferir para outro caixa</button>}
      </div>}
      {mv && <form onSubmit={(e) => { e.preventDefault(); move.mutate() }} className="mt-3 grid gap-2 rounded-xl bg-black/5 p-3 sm:grid-cols-3 dark:bg-white/5">
        <Field label="Valor (R$)"><input required inputMode="decimal" autoFocus value={mv.amount} onChange={(e) => setMv({ ...mv, amount: e.target.value.replace(/[^\d,]/g, '') })} className="field" /></Field>
        {mv.kind === 'transfer' && <Field label="Para"><select value={mv.to} onChange={(e) => setMv({ ...mv, to: e.target.value })} className="field">{others.map((o) => <option key={o.id} value={o.session!.id}>{o.name}</option>)}</select></Field>}
        <Field label={mv.kind === 'supply' ? 'Observação' : 'Motivo (obrigatório)'} className={mv.kind === 'transfer' ? '' : 'sm:col-span-2'}><input required={mv.kind !== 'supply'} maxLength={300} value={mv.note} onChange={(e) => setMv({ ...mv, note: e.target.value })} className="field" /></Field>
        <ErrorNote error={move.error} />
        <div className="flex gap-2 sm:col-span-3"><button className="btn-primary" disabled={move.isPending}>Lançar</button><button type="button" onClick={() => setMv(null)} className="btn-ghost">Cancelar</button></div>
      </form>}
      {open && <div className="mt-4 rounded-xl border border-black/10 p-3 dark:border-white/15">
        <h4 className="font-bold">Fechar caixa — conte o dinheiro da gaveta</h4>
        <div className="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-4 lg:grid-cols-7">{DENOMINATIONS.map((d) => (
          <label key={d} className="text-xs muted">{brl(d)}<input inputMode="numeric" value={counts[d] ?? ''} onChange={(e) => setCounts({ ...counts, [d]: e.target.value.replace(/\D/g, '') })} className="field mt-0.5 min-h-10 text-center" placeholder="0" /></label>
        ))}</div>
        <p className="mt-2 text-sm">Contado <b>{brl(counted)}</b> · esperado <b>{brl(s.summary?.expected_cash_cents ?? 0)}</b> · {diff === 0 ? <b className="text-ok">confere</b> : <b className="text-alert">{diff > 0 ? 'sobra' : 'falta'} {brl(Math.abs(diff))}</b>}</p>
        {diff !== 0 && <Field label="Justificativa da diferença" className="mt-2"><input maxLength={500} value={just} onChange={(e) => setJust(e.target.value)} className="field" /></Field>}
        <ErrorNote error={close.error} />
        <button type="button" onClick={() => { if (confirm('Fechar o caixa? Depois de fechado, o turno não pode ser reaberto.')) close.mutate() }} disabled={close.isPending} className="btn-dark mt-2">Fechar caixa</button>
      </div>}
      {!!s.movements?.length && <details className="mt-3"><summary className="cursor-pointer text-sm font-semibold">Movimentos ({s.movements.length})</summary>
        <table className="mt-2 w-full text-sm"><tbody>{s.movements.map((m) => <tr key={m.id} className="border-t border-black/5 dark:border-white/10">
          <td className="py-1">{dt(m.at)}</td><td>{m.kind_label}{m.sale ? ` ${m.sale}` : ''}<span className="block text-xs muted">{m.user}{m.note ? ` · ${m.note}` : ''}</span></td><td>{METHOD[m.method] ?? m.method}</td>
          <td className={`text-right tabular-nums ${m.amount_cents < 0 ? 'text-alert' : ''}`}>{brl(m.amount_cents)}</td></tr>)}</tbody></table></details>}
    </Box>
  )
}

// ------------------------------------------------------------------ vendas do balcão

type SaleRow = { id: number; code: string; status: string; total_cents: number; customer: { name: string } | null; operator: string | null; completed_at: string | null; created_at: string; offline: boolean; sync_warnings: string[] | null }

export function PanelPosSales() {
  const { id, perms } = usePanel()
  const [status, setStatus] = useState('')
  const [q, setQ] = useState('')
  const [open, setOpen] = useState<number | null>(null)
  const r = useQuery({ queryKey: ['mc-pos-sales', id, status, q], queryFn: () => api<{ data: SaleRow[]; meta: { total: number } }>(`/marceneiro/painel/${id}/pdv/vendas?${new URLSearchParams({ ...(status ? { status } : {}), ...(q ? { q } : {}) })}`), placeholderData: (p) => p })
  if (!can(perms, 'pos.sell')) return <Empty title="Seu acesso não inclui o PDV." />
  return (
    <>
      <div className="flex flex-wrap items-center gap-2"><h2 className="text-xl font-black">Vendas do balcão</h2><Link to={`/pdv/${id}`} className="btn-primary ml-auto min-h-10 text-sm"><ExternalLink size={16} /> Abrir o PDV</Link></div>
      <div className="flex flex-wrap gap-2">
        <input aria-label="Buscar pelo número" value={q} onChange={(e) => setQ(e.target.value)} placeholder="Número da venda (PDV-…)" className="field max-w-xs" />
        {['', 'completed', 'suspended', 'cancelled'].map((s) => <button key={s} type="button" onClick={() => setStatus(s)} aria-pressed={status === s} className={`chip min-h-12 ${status === s ? 'chip-active' : ''}`}>{s === '' ? 'Todas' : s === 'completed' ? 'Concluídas' : s === 'suspended' ? 'Suspensas' : 'Canceladas'}</button>)}
      </div>
      <ErrorNote error={r.error} />
      {r.data && !r.data.data.length ? <Empty title="Nenhuma venda." /> : <ul className="surface divide-y divide-black/5 p-0 dark:divide-white/10">{r.data?.data.map((s) => (
        <li key={s.id}><button type="button" onClick={() => setOpen(s.id)} className="flex w-full flex-wrap items-center gap-2 p-4 text-left hover:bg-black/5 dark:hover:bg-white/5">
          <b>{s.code}</b><span className={`chip ${s.status === 'cancelled' ? 'border-alert text-alert' : ''}`}>{s.status === 'completed' ? 'Concluída' : s.status === 'suspended' ? 'Suspensa' : 'Cancelada'}</span>
          {s.offline && <span className="chip">Feita sem internet</span>}{!!s.sync_warnings?.length && <span className="chip border-amber-500 text-amber-700">Conferir</span>}
          <span className="text-sm muted">{s.customer?.name ?? 'Consumidor'} · {s.operator} · {dt(s.completed_at ?? s.created_at)}</span><b className="ml-auto tabular-nums">{brl(s.total_cents)}</b>
        </button></li>
      ))}</ul>}
      {open && <SaleDetail sid={open} onClose={() => { setOpen(null); void r.refetch() }} />}
    </>
  )
}

function SaleDetail({ sid, onClose }: { sid: number; onClose: () => void }) {
  const { id, perms } = usePanel()
  const r = useQuery({ queryKey: ['mc-pos-sale', id, sid], queryFn: () => api<{ data: SaleResult & { status: string } }>(`/marceneiro/painel/${id}/pdv/vendas/${sid}`) })
  const [reason, setReason] = useState('')
  const cancel = useMutation({ mutationFn: () => api(`/marceneiro/painel/${id}/pdv/vendas/${sid}/cancelar`, { method: 'POST', body: { reason } }), onSuccess: () => { void r.refetch() } })
  const [ret, setRet] = useState<{ qty: Record<number, string>; to: 'cash' | 'store_credit' | 'voucher'; reason: string } | null>(null)
  const [voucherOut, setVoucherOut] = useState<{ code: string; amount_cents: number } | null>(null)
  const devolver = useMutation({
    mutationFn: () => api<{ data: { amount_cents: number; voucher: { code: string; amount_cents: number } | null } }>(`/marceneiro/painel/${id}/pdv/vendas/${sid}/devolver`, { method: 'POST', body: {
      items: Object.entries(ret?.qty ?? {}).filter(([, v]) => Number(v.replace(',', '.')) > 0).map(([k, v]) => ({ item_id: Number(k), quantity: Number(v.replace(',', '.')) })), refund_to: ret?.to, reason: ret?.reason } }),
    onSuccess: (x) => { setVoucherOut(x.data.voucher); setRet(null); void r.refetch() },
  })
  const [mail, setMail] = useState('')
  const email = useMutation({ mutationFn: () => api(`/marceneiro/painel/${id}/pdv/vendas/${sid}/email`, { method: 'POST', body: mail ? { email: mail } : {} }) })
  const s = r.data?.data
  return (
    <div className="fixed inset-0 z-50 flex items-end justify-center bg-black/50 sm:items-center sm:p-4" onClick={onClose}>
      <div role="dialog" aria-modal="true" aria-label="Venda" onClick={(e) => e.stopPropagation()} className="surface max-h-[92vh] w-full max-w-lg overflow-y-auto p-5">
        <div className="flex items-center gap-2"><h3 className="text-lg font-black">{s?.code ?? 'Venda'}</h3><button type="button" onClick={onClose} aria-label="Fechar" className="ml-auto rounded-lg p-2 hover:bg-black/5"><X size={18} /></button></div>
        <ErrorNote error={r.error} />
        {s && <>
          {!!s.sync_warnings?.length && <div className="mt-2 rounded-xl bg-amber-50 p-3 text-sm text-amber-900"><b>Feita sem internet — conferir:</b><ul className="list-disc pl-5">{s.sync_warnings.map((w, i) => <li key={i}>{w}</li>)}</ul></div>}
          <div className="mt-3 rounded-xl bg-white p-2 shadow-inner"><Receipt sale={s} width={s.receipt?.width ?? 80} /></div>
          <button type="button" onClick={() => window.print()} className="btn-ghost mt-3 w-full"><Printer size={18} /> Reimprimir cupom</button>
          <div className="mt-2 flex gap-2"><input aria-label="E-mail para enviar o cupom" type="email" value={mail} onChange={(e) => setMail(e.target.value)} placeholder={s.customer ? 'E-mail (vazio = do cadastro)' : 'E-mail do cliente'} className="field" />
            <button type="button" onClick={() => email.mutate()} disabled={email.isPending} className="btn-ghost shrink-0">Enviar</button></div>
          {email.isSuccess && <p className="mt-1 text-sm text-ok">Cupom enviado.</p>}<ErrorNote error={email.error} />
          {voucherOut && <p className="mt-3 rounded-xl bg-brand p-3 text-center font-bold text-ink">Vale-compra {voucherOut.code} — {brl(voucherOut.amount_cents)}. Anote ou imprima o cupom de troca.</p>}
          {!!s.returns?.length && <div className="mt-3 text-sm"><h4 className="font-bold">Trocas e devoluções</h4><ul>{s.returns.map((x) => <li key={x.id} className="border-t border-black/5 py-1 dark:border-white/10">
            {dt(x.at)} · {brl(x.amount_cents)} em {x.refund_to === 'cash' ? 'dinheiro' : x.refund_to === 'store_credit' ? 'crédito do cliente' : `vale ${x.voucher ?? ''}`} — {x.reason}</li>)}</ul></div>}
          {s.status === 'completed' && (can(perms, 'pos.cancel') || can(perms, 'refunds.manage')) && (ret ? <div className="mt-4 rounded-xl border border-black/10 p-3 dark:border-white/15">
            <h4 className="font-bold">Troca ou devolução</h4>
            <ul className="mt-2 space-y-1 text-sm">{s.items.map((i) => { const left = i.quantity - (i.returned_quantity ?? 0); return i.id && left > 0 ? (
              <li key={i.id} className="flex items-center gap-2"><span className="flex-1">{i.description} <span className="muted">(até {left.toLocaleString('pt-BR')})</span></span>
                <input aria-label={`Devolver de ${i.description}`} inputMode="decimal" value={ret.qty[i.id] ?? ''} onChange={(e) => setRet({ ...ret, qty: { ...ret.qty, [i.id!]: e.target.value.replace(/[^\d,]/g, '') } })} placeholder="0" className="field min-h-10 w-20 text-center" /></li>) : null })}</ul>
            <div className="mt-2 flex flex-wrap gap-1">{([['cash', 'Dinheiro'], ['store_credit', 'Crédito do cliente'], ['voucher', 'Vale-compra']] as const).map(([k, l]) =>
              <button key={k} type="button" disabled={k === 'store_credit' && !s.customer} onClick={() => setRet({ ...ret, to: k })} aria-pressed={ret.to === k} className={`chip ${ret.to === k ? 'chip-active' : ''} disabled:opacity-40`}>{l}</button>)}</div>
            <input aria-label="Motivo" value={ret.reason} onChange={(e) => setRet({ ...ret, reason: e.target.value })} placeholder="Motivo" maxLength={300} className="field mt-2" />
            <p className="mt-1 text-xs muted">O valor devolvido é proporcional ao que o cliente pagou (descontos rateados). Peça cortada volta como valor, não como chapa.</p>
            <ErrorNote error={devolver.error} />
            <div className="mt-2 flex gap-2"><button type="button" onClick={() => devolver.mutate()} disabled={devolver.isPending || ret.reason.trim().length < 5} className="btn-primary">Confirmar devolução</button>
              <button type="button" onClick={() => setRet(null)} className="btn-ghost">Cancelar</button></div>
          </div> : <button type="button" onClick={() => setRet({ qty: {}, to: 'voucher', reason: '' })} className="btn-ghost mt-3 w-full">Troca ou devolução de itens</button>)}
          {s.status === 'completed' && can(perms, 'pos.cancel') && <div className="mt-4 rounded-xl border border-alert/40 p-3">
            <h4 className="font-bold">Cancelar venda</h4>
            <p className="text-xs muted">Devolve o estoque, lança a devolução no caixa aberto e o estorno no financeiro. Cartão e Pix: faça o estorno na maquininha ou no banco.</p>
            <input aria-label="Motivo do cancelamento" value={reason} onChange={(e) => setReason(e.target.value)} placeholder="Motivo" maxLength={300} className="field mt-2" />
            <ErrorNote error={cancel.error} />
            <button type="button" onClick={() => cancel.mutate()} disabled={reason.trim().length < 5 || cancel.isPending} className="btn-danger mt-2">Cancelar venda</button>
          </div>}
        </>}
      </div>
    </div>
  )
}

// ------------------------------------------------------------------ fila de corte do balcão

type Cut = { id: number; sale_code: string; sold_at: string; description: string; customer: string | null; cut_status: string
  spec: { length_mm: number; width_mm: number; thickness_mm: number | null; quantity: number; edges_long: number; edges_short: number; cuts: number; rotated: boolean } }

export function PanelCutQueue() {
  const { id, perms } = usePanel()
  const r = useQuery({ queryKey: ['mc-pos-cuts', id], queryFn: () => api<{ data: Cut[] }>(`/marceneiro/painel/${id}/pdv/cortes`), refetchInterval: 30000 })
  const done = useMutation({ mutationFn: (cid: number) => api(`/marceneiro/painel/${id}/pdv/cortes/${cid}/feito`, { method: 'POST' }), onSuccess: () => { void r.refetch() } })
  if (!can(perms, 'pos.sell') && !can(perms, 'production.view')) return <Empty title="Seu acesso não inclui a fila de corte." />
  return (
    <>
      <div className="flex flex-wrap items-center gap-2"><h2 className="text-xl font-black">Fila de corte do balcão</h2>
        <button type="button" onClick={() => window.print()} className="btn-ghost ml-auto min-h-10 text-sm"><Printer size={16} /> Imprimir fila</button></div>
      <p className="text-sm muted">Peças vendidas no PDV esperando a serra. Projetos inteiros seguem pelo plano de corte da Produção.</p>
      <ErrorNote error={r.error ?? done.error} />
      {r.data && !r.data.data.length ? <Empty title="Nenhuma peça esperando corte." /> : <ul className="grid gap-3 md:grid-cols-2">{r.data?.data.map((c) => (
        <li key={c.id} className="surface p-4">
          <div className="flex items-center gap-2"><Scissors size={18} /><b>{c.sale_code}</b><span className="text-sm muted">{dt(c.sold_at)}</span></div>
          <p className="mt-1">{c.description}</p>
          <p className="mt-1 text-2xl font-black tabular-nums">{c.spec.quantity} × {c.spec.length_mm} × {c.spec.width_mm}{c.spec.thickness_mm ? ` × ${c.spec.thickness_mm}` : ''} mm</p>
          <p className="text-sm muted">Fita: {c.spec.edges_long} lado(s) longo(s), {c.spec.edges_short} curto(s) · {c.spec.cuts} corte(s){c.spec.rotated ? ' · girar na chapa' : ''}{c.customer ? ` · ${c.customer}` : ''}</p>
          {(can(perms, 'pos.sell') || can(perms, 'production.manage')) && <button type="button" onClick={() => done.mutate(c.id)} disabled={done.isPending} className="btn-primary mt-3 min-h-10 text-sm print:hidden">Cortada</button>}
        </li>
      ))}</ul>}
    </>
  )
}

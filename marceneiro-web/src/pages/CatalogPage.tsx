import { SupplierAds } from '@/components/Ads'
import { useState } from 'react'
import { Link } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Plus } from 'lucide-react'
import { api } from '@/services/api'
import { brl, can, day, moneyInput, parseMoney } from '@/lib'
import { Box, ErrorNote, Field } from '@/components/Bits'
import { usePanel } from './PanelPages'
import type { MaterialItem } from '@/types'

const CATS: Record<string, string> = { mdf: 'MDF', mdp: 'MDP', compensado: 'Compensado', macica: 'Madeira maciça', osb: 'OSB', hdf: 'HDF', laminado: 'Laminado', vidro: 'Vidro', espelho: 'Espelho', perfil: 'Perfil', fita: 'Fita de borda', revestimento: 'Revestimento' }
type Hw = { id: number; own: boolean; sku: string; manufacturer: string | null; model: string | null; name: string; category: string; engine_key: string | null; unit_price_cents: number | null; active: boolean }
type Offcut = { id: number; material: string | null; material_id: number; length_mm: number; width_mm: number; thickness_mm: number; status: string; location: string | null; source_plan_id: number | null; created_at: string }

/** Catálogo da marcenaria (fase 3): chapas/fitas com preço, ferragens ligadas ao motor e retalhos. */
export function PanelCatalog() {
  const { id, perms } = usePanel()
  const [tab, setTab] = useState<'materiais' | 'ferragens' | 'retalhos'>('materiais')
  const edit = can(perms, 'catalog.manage')
  return (
    <>
      <Link to={`/painel/${id}/projetos`} className="text-sm underline">← Projetos</Link>
      <h2 className="text-xl font-black">Catálogo</h2>
      <SupplierAds />
      <p className="text-sm muted">Itens “genéricos” são da biblioteca central, sem fabricante nem preço. Cadastre os que você compra e informe o preço: só o que está aqui entra no custo.</p>
      <div role="tablist" className="flex gap-1">{(['materiais', 'ferragens', 'retalhos'] as const).map((k) => <button key={k} role="tab" aria-selected={tab === k} onClick={() => setTab(k)} className={`chip ${tab === k ? 'chip-active' : ''}`}>{{ materiais: 'Chapas e fitas', ferragens: 'Ferragens', retalhos: 'Retalhos' }[k]}</button>)}</div>
      {tab === 'materiais' && <Materials id={id} edit={edit} />}
      {tab === 'ferragens' && <HardwareTab id={id} edit={edit} />}
      {tab === 'retalhos' && <Offcuts id={id} edit={can(perms, 'production.manage')} />}
    </>
  )
}

function Materials({ id, edit }: { id: number; edit: boolean }) {
  const qc = useQueryClient()
  const key = ['mcq-materials', id]
  const r = useQuery({ queryKey: key, queryFn: () => api<{ data: MaterialItem[] }>(`/marceneiro/painel/${id}/catalogo/materiais`) })
  const blank = { sku: '', manufacturer: '', name: '', category: 'mdf', thickness_mm: '18', sheet_length_mm: '2750', sheet_width_mm: '1850', grain: 'none', sale_unit: 'sheet' }
  const [f, setF] = useState<(typeof blank & { id?: number }) | null>(null)
  const [price, setPrice] = useState<Record<number, string>>({})
  const save = useMutation({ mutationFn: () => api(`/marceneiro/painel/${id}/catalogo/materiais${f?.id ? `/${f.id}` : ''}`, { method: f?.id ? 'PUT' : 'POST', body: { ...f, manufacturer: f?.manufacturer || null,
    thickness_mm: f?.thickness_mm ? Number(f.thickness_mm) : null, sheet_length_mm: f?.sheet_length_mm ? Number(f.sheet_length_mm) : null, sheet_width_mm: f?.sheet_width_mm ? Number(f.sheet_width_mm) : null } }),
  onSuccess: () => { setF(null); void qc.invalidateQueries({ queryKey: key }) } })
  const setP = useMutation({ mutationFn: (m: MaterialItem) => { const c = parseMoney(price[m.id] ?? ''); return api(`/marceneiro/painel/${id}/catalogo/materiais/${m.id}/preco`, { method: 'PUT', body: m.category === 'fita' ? { price_m_cents: c } : m.sale_unit === 'm2' ? { price_m2_cents: c } : { price_sheet_cents: c } }) },
    onSuccess: () => { setPrice({}); void qc.invalidateQueries({ queryKey: key }) } })
  const cur = (m: MaterialItem) => (m.category === 'fita' ? m.price?.m_cents : m.sale_unit === 'm2' ? m.price?.m2_cents : m.price?.sheet_cents) ?? null
  const unit = (m: MaterialItem) => (m.category === 'fita' ? '/m' : m.sale_unit === 'm2' ? '/m²' : '/chapa')
  return (
    <>
      {edit && <button onClick={() => setF({ ...blank })} className="btn-primary min-h-10 w-fit"><Plus size={16} /> Nova chapa ou fita</button>}
      {f && <Box><form onSubmit={(e) => { e.preventDefault(); save.mutate() }} className="grid gap-3 sm:grid-cols-3">
        <Field label="Código *"><input value={f.sku} onChange={(e) => setF({ ...f, sku: e.target.value })} required maxLength={60} className="field" /></Field>
        <Field label="Nome *" className="sm:col-span-2"><input value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} required maxLength={160} className="field" placeholder="MDF 18 mm Branco TX" /></Field>
        <Field label="Fabricante"><input value={f.manufacturer} onChange={(e) => setF({ ...f, manufacturer: e.target.value })} maxLength={80} className="field" /></Field>
        <Field label="Tipo"><select value={f.category} onChange={(e) => setF({ ...f, category: e.target.value, sale_unit: e.target.value === 'fita' ? 'm' : f.sale_unit })} className="field">{Object.entries(CATS).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></Field>
        <Field label="Espessura (mm)"><input type="number" value={f.thickness_mm} onChange={(e) => setF({ ...f, thickness_mm: e.target.value })} className="field" /></Field>
        {f.category !== 'fita' && <>
          <Field label="Chapa — comprimento (mm)"><input type="number" value={f.sheet_length_mm} onChange={(e) => setF({ ...f, sheet_length_mm: e.target.value })} className="field" /></Field>
          <Field label="Chapa — largura (mm)"><input type="number" value={f.sheet_width_mm} onChange={(e) => setF({ ...f, sheet_width_mm: e.target.value })} className="field" /></Field>
          <Field label="Veio"><select value={f.grain} onChange={(e) => setF({ ...f, grain: e.target.value })} className="field"><option value="none">Sem veio (pode girar)</option><option value="length">Veio no comprimento</option></select></Field>
          <Field label="Venda por"><select value={f.sale_unit} onChange={(e) => setF({ ...f, sale_unit: e.target.value })} className="field"><option value="sheet">Chapa</option><option value="m2">m²</option></select></Field>
        </>}
        <div className="flex gap-2 sm:col-span-3"><button className="btn-primary" disabled={save.isPending}>Salvar</button><button type="button" onClick={() => setF(null)} className="btn-ghost">Cancelar</button></div>
        <div className="sm:col-span-3"><ErrorNote error={save.error} /></div>
      </form></Box>}
      <ErrorNote error={setP.error} />
      <ul className="surface divide-y divide-black/5 dark:divide-white/10">{r.data?.data.map((m) => (
        <li key={m.id} className="flex flex-wrap items-center gap-3 p-3 text-sm">
          <div className="min-w-0 flex-1"><b>{m.name}</b> {!m.own && <span className="chip min-h-6 text-[11px]">genérico</span>}<p className="text-xs muted">{CATS[m.category] ?? m.category}{m.thickness_mm ? ` · ${m.thickness_mm} mm` : ''}{m.sheet_length_mm ? ` · ${m.sheet_length_mm} × ${m.sheet_width_mm}` : ''}{m.grain !== 'none' ? ' · com veio' : ''} · {m.sku}</p></div>
          <span className="tabular-nums">{cur(m) != null ? `${brl(cur(m)!)}${unit(m)}` : <span className="text-amber-700">sem preço</span>}{m.price?.updated_at && <span className="block text-[11px] muted">{day(m.price.updated_at)}</span>}</span>
          {edit && <form onSubmit={(e) => { e.preventDefault(); setP.mutate(m) }} className="flex gap-1"><input aria-label={`Preço de ${m.name}`} inputMode="decimal" value={price[m.id] ?? moneyInput(cur(m))} onChange={(e) => setPrice({ ...price, [m.id]: e.target.value })} className="field min-h-9 w-24" placeholder="0,00" /><button className="btn-ghost min-h-9 px-3 text-xs">Preço</button></form>}
          {edit && m.own && <button onClick={() => setF({ id: m.id, sku: m.sku, manufacturer: m.manufacturer ?? '', name: m.name, category: m.category, thickness_mm: String(m.thickness_mm ?? ''), sheet_length_mm: String(m.sheet_length_mm ?? ''), sheet_width_mm: String(m.sheet_width_mm ?? ''), grain: m.grain, sale_unit: m.sale_unit })} className="btn-ghost min-h-9 px-3 text-xs">Editar</button>}
        </li>
      ))}</ul>
    </>
  )
}

function HardwareTab({ id, edit }: { id: number; edit: boolean }) {
  const qc = useQueryClient()
  const key = ['mcq-hw', id]
  const r = useQuery({ queryKey: key, queryFn: () => api<{ data: Hw[]; engine_keys: Record<string, { name: string }> }>(`/marceneiro/painel/${id}/catalogo/ferragens`) })
  const blank = { sku: '', manufacturer: '', model: '', name: '', engine_key: '', price: '' }
  const [f, setF] = useState<(typeof blank & { id?: number }) | null>(null)
  const save = useMutation({ mutationFn: () => api(`/marceneiro/painel/${id}/catalogo/ferragens${f?.id ? `/${f.id}` : ''}`, { method: f?.id ? 'PUT' : 'POST', body: { sku: f!.sku, manufacturer: f!.manufacturer || null, model: f!.model || null, name: f!.name, engine_key: f!.engine_key || null, unit_price_cents: parseMoney(f!.price) } }),
    onSuccess: () => { setF(null); void qc.invalidateQueries({ queryKey: key }) } })
  const keys = r.data?.engine_keys ?? {}
  return (
    <>
      <p className="text-sm muted">Ligue cada ferragem que você usa a um item do motor (ex.: sua dobradiça → “Dobradiça de caneco 35 mm”). O projeto passa a usar o seu item e o seu preço. Confira no catálogo do fabricante as regras de quantidade e furação.</p>
      {edit && <button onClick={() => setF({ ...blank })} className="btn-primary min-h-10 w-fit"><Plus size={16} /> Nova ferragem</button>}
      {f && <Box><form onSubmit={(e) => { e.preventDefault(); save.mutate() }} className="grid gap-3 sm:grid-cols-3">
        <Field label="Código *"><input value={f.sku} onChange={(e) => setF({ ...f, sku: e.target.value })} required maxLength={60} className="field" /></Field>
        <Field label="Nome *" className="sm:col-span-2"><input value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} required maxLength={160} className="field" /></Field>
        <Field label="Fabricante"><input value={f.manufacturer} onChange={(e) => setF({ ...f, manufacturer: e.target.value })} maxLength={80} className="field" /></Field>
        <Field label="Modelo"><input value={f.model} onChange={(e) => setF({ ...f, model: e.target.value })} maxLength={80} className="field" /></Field>
        <Field label="Preço unitário (R$)"><input inputMode="decimal" value={f.price} onChange={(e) => setF({ ...f, price: e.target.value })} className="field" /></Field>
        <Field label="Usar no motor como" className="sm:col-span-3"><select value={f.engine_key} onChange={(e) => setF({ ...f, engine_key: e.target.value })} className="field"><option value="">Não usar no cálculo</option>{Object.entries(keys).map(([k, v]) => <option key={k} value={k}>{v.name}</option>)}</select></Field>
        <div className="flex gap-2 sm:col-span-3"><button className="btn-primary" disabled={save.isPending}>Salvar</button><button type="button" onClick={() => setF(null)} className="btn-ghost">Cancelar</button></div>
        <div className="sm:col-span-3"><ErrorNote error={save.error} /></div>
      </form></Box>}
      <ul className="surface divide-y divide-black/5 dark:divide-white/10">{r.data?.data.map((h) => (
        <li key={h.id} className="flex flex-wrap items-center gap-3 p-3 text-sm"><div className="min-w-0 flex-1"><b>{h.name}</b> {!h.own && <span className="chip min-h-6 text-[11px]">genérico</span>}<p className="text-xs muted">{[h.manufacturer, h.model, h.sku].filter(Boolean).join(' · ')}{h.engine_key ? ` · motor: ${keys[h.engine_key]?.name ?? h.engine_key}` : ''}</p></div>
          <span className="tabular-nums">{h.unit_price_cents != null ? brl(h.unit_price_cents) : <span className="text-amber-700">sem preço</span>}</span>
          {edit && h.own && <button onClick={() => setF({ id: h.id, sku: h.sku, manufacturer: h.manufacturer ?? '', model: h.model ?? '', name: h.name, engine_key: h.engine_key ?? '', price: moneyInput(h.unit_price_cents) })} className="btn-ghost min-h-9 px-3 text-xs">Editar</button>}
          {edit && !h.own && h.engine_key && <button onClick={() => setF({ ...blank, engine_key: h.engine_key ?? '', name: h.name.replace(' (genérica)', '') })} className="btn-ghost min-h-9 px-3 text-xs">Cadastrar a minha</button>}
        </li>
      ))}</ul>
    </>
  )
}

function Offcuts({ id, edit }: { id: number; edit: boolean }) {
  const qc = useQueryClient()
  const key = ['mcq-offcuts', id]
  const r = useQuery({ queryKey: key, queryFn: () => api<{ data: Offcut[] }>(`/marceneiro/painel/${id}/retalhos`) })
  const mats = useQuery({ queryKey: ['mcq-materials', id], queryFn: () => api<{ data: MaterialItem[] }>(`/marceneiro/painel/${id}/catalogo/materiais`) })
  const [f, setF] = useState({ material_id: '', length_mm: '', width_mm: '', location: '' })
  const add = useMutation({ mutationFn: () => api(`/marceneiro/painel/${id}/retalhos`, { method: 'POST', body: { material_id: Number(f.material_id), length_mm: Number(f.length_mm), width_mm: Number(f.width_mm), location: f.location || null } }),
    onSuccess: () => { setF({ material_id: '', length_mm: '', width_mm: '', location: '' }); void qc.invalidateQueries({ queryKey: key }) } })
  const discard = useMutation({ mutationFn: (oid: number) => api(`/marceneiro/painel/${id}/retalhos/${oid}`, { method: 'PUT', body: { status: 'discarded' } }), onSuccess: () => qc.invalidateQueries({ queryKey: key }) })
  return (
    <>
      <p className="text-sm muted">Sobras dos planos finalizados entram aqui sozinhas. O plano de corte usa os retalhos antes de abrir chapa nova.</p>
      {edit && <Box><form onSubmit={(e) => { e.preventDefault(); add.mutate() }} className="grid gap-3 sm:grid-cols-5">
        <Field label="Material" className="sm:col-span-2"><select value={f.material_id} onChange={(e) => setF({ ...f, material_id: e.target.value })} required className="field"><option value="">Escolha</option>{mats.data?.data.filter((m) => m.category !== 'fita').map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}</select></Field>
        <Field label="Comprimento (mm)"><input type="number" min={50} value={f.length_mm} onChange={(e) => setF({ ...f, length_mm: e.target.value })} required className="field" /></Field>
        <Field label="Largura (mm)"><input type="number" min={50} value={f.width_mm} onChange={(e) => setF({ ...f, width_mm: e.target.value })} required className="field" /></Field>
        <Field label="Onde está"><input value={f.location} onChange={(e) => setF({ ...f, location: e.target.value })} maxLength={60} className="field" /></Field>
        <div className="sm:col-span-5"><ErrorNote error={add.error} /><button className="btn-primary" disabled={add.isPending}>Cadastrar retalho</button></div>
      </form></Box>}
      <ul className="surface divide-y divide-black/5 dark:divide-white/10">{r.data?.data.map((o) => (
        <li key={o.id} className="flex flex-wrap items-center gap-3 p-3 text-sm"><div className="flex-1"><b>#{o.id} · {o.length_mm} × {o.width_mm} × {o.thickness_mm} mm</b><p className="text-xs muted">{o.material}{o.location ? ` · ${o.location}` : ''}{o.source_plan_id ? ` · sobra do plano ${o.source_plan_id}` : ''} · {day(o.created_at)}</p></div>
          {edit && <button onClick={() => discard.mutate(o.id)} className="btn-ghost min-h-9 px-3 text-xs">Descartar</button>}</li>
      ))}</ul>
      {r.data && !r.data.data.length && <p className="text-sm muted">Nenhum retalho disponível.</p>}
    </>
  )
}

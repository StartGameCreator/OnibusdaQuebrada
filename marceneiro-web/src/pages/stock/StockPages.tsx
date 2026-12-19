import { useMemo, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ClipboardCheck, History, Plus, Printer, Tag, X } from 'lucide-react'
import { api } from '@/services/api'
import { brl, can, moneyInput, parseMoney } from '@/lib'
import { Box, Empty, ErrorNote, Field } from '@/components/Bits'
import { usePanel } from '@/pages/PanelPages'
import type { MaterialItem } from '@/types'
import { Code39 } from './Code39'

type Sheet = { id: number; code: string; material_id: number; material: string | null; manufacturer: string | null; color: string | null; thickness_mm: number; length_mm: number; width_mm: number
  area_m2: number; grain: string; lot: string | null; cost_cents?: number | null; warehouse_id: number | null; location: string | null; status: string; status_label: string
  reserved_project_id: number | null; reserved_project: string | null; notes: string | null }
type Off = { id: number; code: string | null; material_id: number; material: string | null; length_mm: number; width_mm: number; thickness_mm: number; area_m2: number; grain: string
  warehouse_id: number | null; location: string | null; status: string; condition: string; source_project: string | null; created_at: string | null; marketplace_listed: boolean; price_cents: number | null; cost_cents?: number | null }
type Savings = { reused_count: number; reused_area_m2: number; avoided_cents: number; offcut_cost_cents: number; net_savings_cents: number; unpriced: number; available_count: number; available_area_m2: number; available_cost_cents: number }
type Wh = { id: number; name: string; code: string }
type Label = { code: string; title: string; line: string }

const dt = (iso: string | null) => (iso ? (/^\d{4}-\d{2}-\d{2}$/.test(iso) ? iso.split('-').reverse().join('/') : new Date(iso).toLocaleDateString('pt-BR')) : '')
const COND: Record<string, string> = { good: 'Boa', marks: 'Com marcas', damaged: 'Danificada' }
const STATUS_COLOR: Record<string, string> = { available: 'border-ok text-ok', reserved: 'border-amber-500 text-amber-700 dark:text-amber-300', cutting: 'border-blue-500 text-blue-700 dark:text-blue-300', damaged: 'border-alert text-alert' }

function useWarehouses(id: number, enabled: boolean) {
  return useQuery({ queryKey: ['mc-erp-branches', id], enabled, retry: false, queryFn: () => api<{ data: { warehouses: Wh[] } }>(`/marceneiro/painel/${id}/erp/filiais`) }).data?.data.warehouses ?? []
}

/** Etiquetas (60 × 40 mm) com código de barras Code 39 — chapas e sobras. O leitor do PDV lê o código SB- da sobra. */
function Labels({ labels, onClose }: { labels: Label[]; onClose: () => void }) {
  return (
    <div className="fixed inset-0 z-50 overflow-y-auto bg-black/50 p-4" onClick={onClose}>
      <style>{`@media print { @page { margin: 5mm; } body * { visibility: hidden !important; } .mc-labels, .mc-labels * { visibility: visible !important; } .mc-labels { position: absolute; left: 0; top: 0; background: #fff; padding: 0 !important; } .mc-labels-bar { display: none !important; } }`}</style>
      <div className="mc-labels mx-auto max-w-3xl rounded-2xl bg-white p-4 text-black" onClick={(e) => e.stopPropagation()}>
        <div className="mc-labels-bar mb-3 flex gap-2"><b className="text-lg">{labels.length} etiqueta(s)</b><button type="button" onClick={() => window.print()} className="btn-primary ml-auto min-h-10 text-sm"><Printer size={16} /> Imprimir</button>
          <button type="button" onClick={onClose} aria-label="Fechar" className="rounded-lg p-2 hover:bg-black/5"><X size={18} /></button></div>
        <div className="flex flex-wrap gap-2">{labels.map((l) => (
          <div key={l.code} className="flex flex-col justify-between border border-black p-2" style={{ width: '60mm', height: '40mm', breakInside: 'avoid' }}>
            <p className="truncate text-[11px] font-bold leading-tight">{l.title}</p>
            <p className="text-[10px] leading-tight">{l.line}</p>
            <Code39 value={l.code} />
            <p className="text-center font-mono text-[12px] font-bold tracking-widest">{l.code}</p>
          </div>
        ))}</div>
      </div>
    </div>
  )
}

/** Chapas, sobras e inventário (ADR-076, seções 17 e 18). */
export function PanelSheets() {
  const { perms } = usePanel()
  const [tab, setTab] = useState<'chapas' | 'sobras' | 'inventario'>('chapas')
  if (!can(perms, 'production.view')) return <Empty title="Seu acesso não inclui o estoque." />
  return (
    <>
      <h2 className="text-xl font-black">Chapas, sobras e inventário</h2>
      <div role="tablist" className="flex gap-1">{(['chapas', 'sobras', 'inventario'] as const).map((t) => (
        <button key={t} role="tab" aria-selected={tab === t} onClick={() => setTab(t)} className={`chip ${tab === t ? 'chip-active' : ''}`}>{t === 'chapas' ? 'Chapas' : t === 'sobras' ? 'Sobras' : 'Inventário'}</button>))}</div>
      {tab === 'chapas' ? <SheetsTab /> : tab === 'sobras' ? <OffcutsTab /> : <CountsTab />}
    </>
  )
}

function SheetsTab() {
  const { id, perms } = usePanel()
  const qc = useQueryClient()
  const [status, setStatus] = useState('')
  const [material, setMaterial] = useState('')
  const [q, setQ] = useState('')
  const r = useQuery({ queryKey: ['mc-sheets', id, status, material, q], placeholderData: (p) => p,
    queryFn: () => api<{ data: { sheets: Sheet[]; summary: { material_id: number; material: string; available: number; reserved: number }[]; statuses: Record<string, string> } }>(`/marceneiro/painel/${id}/estoque-erp/chapas?${new URLSearchParams({ ...(status ? { status } : {}), ...(material ? { material_id: material } : {}), ...(q ? { q } : {}) })}`) })
  const mats = useQuery({ queryKey: ['mcq-materials', id], queryFn: () => api<{ data: MaterialItem[] }>(`/marceneiro/painel/${id}/catalogo/materiais`) })
  const projects = useQuery({ queryKey: ['mcq-projects', id, ''], queryFn: () => api<{ data: { id: number; title: string; status: string }[] }>(`/marceneiro/painel/${id}/projetos`), enabled: can(perms, 'projects.view') })
  const whs = useWarehouses(id, can(perms, 'members.view'))
  const [sel, setSel] = useState<number[]>([])
  const [entry, setEntry] = useState<{ material_id: string; quantity: string; lot: string; cost: string; location: string; warehouse_id: string } | null>(null)
  const [reserve, setReserve] = useState<string>('')
  const [loss, setLoss] = useState<{ sheet: Sheet; status: 'damaged' | 'discarded' | 'available'; note: string } | null>(null)
  const [hist, setHist] = useState<Sheet | null>(null)
  const [labels, setLabels] = useState<Label[] | null>(null)
  const refresh = () => { setSel([]); void qc.invalidateQueries({ queryKey: ['mc-sheets', id] }) }
  const base = `/marceneiro/painel/${id}/estoque-erp`
  const create = useMutation({ mutationFn: () => api(`${base}/chapas`, { method: 'POST', body: { material_id: Number(entry!.material_id), quantity: Number(entry!.quantity), lot: entry!.lot || null,
    ...(entry!.cost ? { cost_cents: parseMoney(entry!.cost) } : {}), location: entry!.location || null, warehouse_id: entry!.warehouse_id ? Number(entry!.warehouse_id) : null } }), onSuccess: () => { setEntry(null); refresh() } })
  const doReserve = useMutation({ mutationFn: () => api(`${base}/chapas/reservar`, { method: 'POST', body: { project_id: Number(reserve), sheet_ids: sel } }), onSuccess: () => { setReserve(''); refresh() } })
  const release = useMutation({ mutationFn: (sid: number) => api(`${base}/chapas/${sid}/liberar`, { method: 'POST' }), onSuccess: refresh })
  const setSt = useMutation({ mutationFn: () => api(`${base}/chapas/${loss!.sheet.id}/situacao`, { method: 'POST', body: { status: loss!.status, note: loss!.note } }), onSuccess: () => { setLoss(null); refresh() } })
  const history = useQuery({ queryKey: ['mc-sheet-hist', id, hist?.id], enabled: !!hist, queryFn: () => api<{ data: { kind: string; from: string | null; to: string | null; note: string | null; user: string | null; at: string | null }[] }>(`${base}/historico/chapa/${hist!.id}`) })
  const d = r.data?.data
  const manage = can(perms, 'production.manage')
  const toggle = (sid: number) => setSel((s) => (s.includes(sid) ? s.filter((x) => x !== sid) : [...s, sid]))
  const selected = d?.sheets.filter((s) => sel.includes(s.id)) ?? []
  return (
    <>
      {!!d?.summary.length && <div className="flex flex-wrap gap-2">{d.summary.map((s) => <div key={s.material_id} className="surface px-4 py-2 text-sm"><b>{s.material}</b><span className="ml-2 muted">{s.available} livre(s) · {s.reserved} reservada(s)</span></div>)}</div>}
      <div className="flex flex-wrap gap-2">
        <input aria-label="Código ou lote" value={q} onChange={(e) => setQ(e.target.value)} placeholder="Código (CH-…) ou lote" className="field max-w-[14rem]" />
        <select aria-label="Material" value={material} onChange={(e) => setMaterial(e.target.value)} className="field w-auto"><option value="">Todos os materiais</option>{mats.data?.data.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}</select>
        <select aria-label="Situação" value={status} onChange={(e) => setStatus(e.target.value)} className="field w-auto"><option value="">Em uso (livres, reservadas, em corte)</option>{Object.entries(d?.statuses ?? {}).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select>
        {manage && <button type="button" onClick={() => setEntry({ material_id: '', quantity: '1', lot: '', cost: '', location: '', warehouse_id: '' })} className="btn-primary ml-auto"><Plus size={18} /> Entrada de chapas</button>}
      </div>
      <ErrorNote error={r.error ?? release.error} />
      {entry && <Box><form onSubmit={(e) => { e.preventDefault(); create.mutate() }} className="grid gap-3 md:grid-cols-3">
        <Field label="Material" className="md:col-span-2"><select required value={entry.material_id} onChange={(e) => setEntry({ ...entry, material_id: e.target.value })} className="field"><option value="">Escolha</option>
          {mats.data?.data.filter((m) => m.sale_unit !== 'm').map((m) => <option key={m.id} value={m.id}>{m.name} {m.sheet_length_mm ? `(${m.sheet_length_mm} × ${m.sheet_width_mm})` : ''}</option>)}</select></Field>
        <Field label="Quantidade"><input required inputMode="numeric" value={entry.quantity} onChange={(e) => setEntry({ ...entry, quantity: e.target.value.replace(/\D/g, '') })} className="field" /></Field>
        <Field label="Lote"><input maxLength={40} value={entry.lot} onChange={(e) => setEntry({ ...entry, lot: e.target.value })} className="field" /></Field>
        {can(perms, 'costs.view') && <Field label="Custo por chapa (R$)"><input inputMode="decimal" value={entry.cost} onChange={(e) => setEntry({ ...entry, cost: e.target.value.replace(/[^\d,]/g, '') })} className="field" /></Field>}
        {!!whs.length && <Field label="Depósito"><select value={entry.warehouse_id} onChange={(e) => setEntry({ ...entry, warehouse_id: e.target.value })} className="field"><option value="">Principal</option>{whs.map((w) => <option key={w.id} value={w.id}>{w.name}</option>)}</select></Field>}
        <Field label="Localização"><input maxLength={60} value={entry.location} onChange={(e) => setEntry({ ...entry, location: e.target.value })} placeholder="Ex.: Rack 2" className="field" /></Field>
        <p className="text-xs muted md:col-span-3">Cada chapa ganha um código (CH-…) e etiqueta. Compras recebidas com “criar chapas” entram aqui sozinhas.</p>
        <ErrorNote error={create.error} />
        <div className="flex gap-2 md:col-span-3"><button className="btn-primary" disabled={create.isPending}>Dar entrada</button><button type="button" onClick={() => setEntry(null)} className="btn-ghost">Cancelar</button></div>
      </form></Box>}
      {!!sel.length && <Box className="sticky top-2 z-10 border-2 border-brand">
        <div className="flex flex-wrap items-center gap-2"><b>{sel.length} chapa(s) selecionada(s)</b>
          {manage && projects.data && <><select aria-label="Projeto" value={reserve} onChange={(e) => setReserve(e.target.value)} className="field w-auto min-w-48"><option value="">Reservar para o projeto…</option>
            {projects.data.data.map((p) => <option key={p.id} value={p.id}>{p.title}</option>)}</select>
          <button type="button" onClick={() => doReserve.mutate()} disabled={!reserve || doReserve.isPending} className="btn-primary min-h-10 text-sm">Reservar</button></>}
          <button type="button" onClick={() => setLabels(selected.map((s) => ({ code: s.code, title: s.material ?? 'Chapa', line: `${s.length_mm} × ${s.width_mm} × ${s.thickness_mm} mm${s.lot ? ` · lote ${s.lot}` : ''}` })))} className="btn-ghost min-h-10 text-sm"><Tag size={16} /> Etiquetas</button>
          <button type="button" onClick={() => setSel([])} className="ml-auto text-sm underline">limpar</button>
        </div><ErrorNote error={doReserve.error} />
      </Box>}
      {d && !d.sheets.length ? <Empty title="Nenhuma chapa cadastrada individualmente."><p className="text-sm muted">Sem chapas individuais, o estoque continua pelo saldo de cada material. Para controlar medidas, lote, custo e reserva por chapa, dê entrada aqui.</p></Empty> : (
        <div className="surface overflow-x-auto p-0"><table className="w-full text-sm">
          <thead><tr className="text-left muted"><th className="w-8 p-3" /><th>Código</th><th>Material</th><th>Medidas</th><th>Lote</th>{can(perms, 'costs.view') && <th className="pr-4 text-right">Custo</th>}<th>Situação</th><th className="p-3" /></tr></thead>
          <tbody>{d?.sheets.map((s) => (
            <tr key={s.id} className="border-t border-black/5 dark:border-white/10">
              <td className="p-3"><input type="checkbox" aria-label={`Selecionar ${s.code}`} checked={sel.includes(s.id)} onChange={() => toggle(s.id)} /></td>
              <td className="font-mono font-bold">{s.code}</td><td>{s.material}<span className="block text-xs muted">{[s.manufacturer, s.color].filter(Boolean).join(' · ')}</span></td>
              <td className="tabular-nums">{s.length_mm} × {s.width_mm} × {s.thickness_mm}<span className="block text-xs muted">{s.area_m2.toLocaleString('pt-BR')} m²{s.grain !== 'none' ? ' · com veio' : ''}{s.location ? ` · ${s.location}` : ''}</span></td>
              <td>{s.lot ?? '—'}</td>{can(perms, 'costs.view') && <td className="pr-4 text-right tabular-nums">{s.cost_cents != null ? brl(s.cost_cents) : '—'}</td>}
              <td><span className={`chip ${STATUS_COLOR[s.status] ?? ''}`}>{s.status_label}</span>{s.reserved_project && <span className="block text-xs muted">{s.reserved_project}</span>}</td>
              <td className="p-3 text-right"><div className="flex justify-end gap-1">
                {manage && s.status === 'reserved' && <button type="button" onClick={() => release.mutate(s.id)} className="text-xs underline">liberar</button>}
                {can(perms, 'stock.adjust') && ['available', 'reserved'].includes(s.status) && <button type="button" onClick={() => setLoss({ sheet: s, status: 'damaged', note: '' })} className="text-xs underline">avaria</button>}
                {can(perms, 'stock.adjust') && s.status === 'damaged' && <><button type="button" onClick={() => setLoss({ sheet: s, status: 'available', note: '' })} className="text-xs underline">recuperar</button>
                  <button type="button" onClick={() => setLoss({ sheet: s, status: 'discarded', note: '' })} className="text-xs underline">descartar</button></>}
                <button type="button" onClick={() => setHist(s)} aria-label={`Histórico de ${s.code}`} className="rounded p-1 hover:bg-black/5 dark:hover:bg-white/10"><History size={14} /></button>
              </div></td>
            </tr>
          ))}</tbody>
        </table></div>
      )}
      {loss && <Box className="border-2 border-alert/40"><form onSubmit={(e) => { e.preventDefault(); setSt.mutate() }} className="space-y-2">
        <b>{loss.sheet.code}: {loss.status === 'damaged' ? 'marcar como danificada (sai do saldo)' : loss.status === 'discarded' ? 'descartar' : 'voltar a disponível (entra no saldo)'}</b>
        <input required minLength={3} maxLength={300} value={loss.note} onChange={(e) => setLoss({ ...loss, note: e.target.value })} placeholder="Motivo" className="field" />
        <ErrorNote error={setSt.error} /><div className="flex gap-2"><button className="btn-primary" disabled={setSt.isPending}>Confirmar</button><button type="button" onClick={() => setLoss(null)} className="btn-ghost">Cancelar</button></div>
      </form></Box>}
      {hist && <Box><div className="flex items-center"><h3 className="font-black">Histórico de {hist.code}</h3><button type="button" onClick={() => setHist(null)} aria-label="Fechar" className="ml-auto p-1"><X size={16} /></button></div>
        <ul className="mt-2 text-sm">{history.data?.data.map((e, i) => <li key={i} className="border-t border-black/5 py-1 dark:border-white/10">{e.at ? new Date(e.at).toLocaleString('pt-BR') : ''} · <b>{d?.statuses[e.to ?? ''] ?? e.kind}</b>{e.user ? ` · ${e.user}` : ''}{e.note ? ` — ${e.note}` : ''}</li>)}</ul></Box>}
      {labels && <Labels labels={labels} onClose={() => setLabels(null)} />}
    </>
  )
}

function OffcutsTab() {
  const { id, perms } = usePanel()
  const qc = useQueryClient()
  const [status, setStatus] = useState('available')
  const r = useQuery({ queryKey: ['mc-offcuts-erp', id, status], queryFn: () => api<{ data: Off[]; savings: Savings | null }>(`/marceneiro/painel/${id}/estoque-erp/sobras?status=${status}`) })
  const whs = useWarehouses(id, can(perms, 'members.view'))
  const [edit, setEdit] = useState<{ o: Off; condition: string; location: string; listed: boolean; price: string; warehouse: string } | null>(null)
  const [sel, setSel] = useState<number[]>([])
  const [labels, setLabels] = useState<Label[] | null>(null)
  const base = `/marceneiro/painel/${id}/estoque-erp`
  const refresh = () => void qc.invalidateQueries({ queryKey: ['mc-offcuts-erp', id] })
  const save = useMutation({ mutationFn: async () => {
    const e = edit!
    await api(`${base}/sobras/${e.o.id}`, { method: 'PUT', body: { condition: e.condition, location: e.location || null, ...(can(perms, 'prices.edit') ? { marketplace_listed: e.listed, ...(e.price ? { price_cents: parseMoney(e.price) } : {}) } : {}) } })
    if (e.warehouse && Number(e.warehouse) !== e.o.warehouse_id) await api(`${base}/transferir`, { method: 'POST', body: { type: 'offcut', id: e.o.id, warehouse_id: Number(e.warehouse), location: e.location || null } })
  }, onSuccess: () => { setEdit(null); refresh() } })
  const discard = useMutation({ mutationFn: (v: { oid: number; reason: string }) => api(`${base}/sobras/${v.oid}/descartar`, { method: 'POST', body: { reason: v.reason } }), onSuccess: refresh })
  const s = r.data?.savings
  const list = r.data?.data ?? []
  const totalArea = useMemo(() => list.reduce((a, o) => a + o.area_m2, 0), [list])
  return (
    <>
      {s && <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
        <div className="surface p-4"><p className="text-sm muted">Economia com reaproveitamento (90 dias)</p><p className="text-2xl font-black">{brl(s.net_savings_cents)}</p><p className="text-xs muted">{brl(s.avoided_cents)} de material novo evitado − {brl(s.offcut_cost_cents)} já atribuído às sobras</p></div>
        <div className="surface p-4"><p className="text-sm muted">Sobras reaproveitadas</p><p className="text-2xl font-black">{s.reused_count}</p><p className="text-xs muted">{s.reused_area_m2.toLocaleString('pt-BR')} m²{s.unpriced ? ` · ${s.unpriced} sem preço de material` : ''}</p></div>
        <div className="surface p-4"><p className="text-sm muted">Disponíveis</p><p className="text-2xl font-black">{s.available_count}</p><p className="text-xs muted">{s.available_area_m2.toLocaleString('pt-BR')} m²</p></div>
        <div className="surface p-4"><p className="text-sm muted">Valor em sobras</p><p className="text-2xl font-black">{brl(s.available_cost_cents)}</p><p className="text-xs muted">custo rateado da chapa de origem</p></div>
      </div>}
      <div className="flex flex-wrap items-center gap-2">
        {(['available', 'used', 'discarded'] as const).map((k) => <button key={k} type="button" aria-pressed={status === k} onClick={() => setStatus(k)} className={`chip ${status === k ? 'chip-active' : ''}`}>{k === 'available' ? 'Disponíveis' : k === 'used' ? 'Usadas' : 'Descartadas'}</button>)}
        <span className="text-sm muted">{list.length} sobra(s) · {totalArea.toLocaleString('pt-BR', { maximumFractionDigits: 2 })} m²</span>
        {!!sel.length && <button type="button" onClick={() => setLabels(list.filter((o) => sel.includes(o.id) && o.code).map((o) => ({ code: o.code!, title: `Sobra ${o.material ?? ''}`, line: `${o.length_mm} × ${o.width_mm} × ${o.thickness_mm} mm${o.location ? ` · ${o.location}` : ''}` })))} className="btn-ghost ml-auto min-h-10 text-sm"><Tag size={16} /> Etiquetas ({sel.length})</button>}
      </div>
      <p className="text-xs muted">O plano de corte usa as sobras disponíveis antes de chapa nova. Sobra vendida no PDV: leia o código SB- da etiqueta. Anunciadas aparecem na sua vitrine.</p>
      <ErrorNote error={r.error ?? discard.error} />
      {r.data && !list.length ? <Empty title="Nenhuma sobra aqui." /> : <div className="surface overflow-x-auto p-0"><table className="w-full text-sm">
        <thead><tr className="text-left muted"><th className="w-8 p-3" /><th>Código</th><th>Material</th><th>Medidas</th><th>Origem</th>{can(perms, 'costs.view') && <th className="pr-4 text-right">Custo</th>}<th>Condição</th><th className="p-3" /></tr></thead>
        <tbody>{list.map((o) => (
          <tr key={o.id} className="border-t border-black/5 dark:border-white/10">
            <td className="p-3"><input type="checkbox" aria-label={`Selecionar ${o.code}`} checked={sel.includes(o.id)} onChange={() => setSel((x) => (x.includes(o.id) ? x.filter((y) => y !== o.id) : [...x, o.id]))} /></td>
            <td className="font-mono font-bold">{o.code ?? `#${o.id}`}</td><td>{o.material}</td>
            <td className="tabular-nums">{o.length_mm} × {o.width_mm} × {o.thickness_mm}<span className="block text-xs muted">{o.area_m2.toLocaleString('pt-BR')} m²{o.location ? ` · ${o.location}` : ''}</span></td>
            <td className="text-xs">{o.source_project ?? 'cadastro manual'}<span className="block muted">{dt(o.created_at)}</span></td>
            {can(perms, 'costs.view') && <td className="pr-4 text-right tabular-nums">{o.cost_cents != null ? brl(o.cost_cents) : '—'}</td>}
            <td>{COND[o.condition] ?? o.condition}{o.marketplace_listed && <span className="block text-xs text-ok">à venda {o.price_cents != null ? brl(o.price_cents) : ''}</span>}</td>
            <td className="p-3 text-right">{status === 'available' && can(perms, 'production.manage') && <div className="flex justify-end gap-2">
              <button type="button" onClick={() => setEdit({ o, condition: o.condition, location: o.location ?? '', listed: o.marketplace_listed, price: moneyInput(o.price_cents), warehouse: String(o.warehouse_id ?? '') })} className="text-xs underline">editar</button>
              {can(perms, 'stock.adjust') && <button type="button" onClick={() => { const reason = prompt('Motivo do descarte?'); if (reason && reason.trim().length >= 3) discard.mutate({ oid: o.id, reason }) }} className="text-xs underline">descartar</button>}
            </div>}</td>
          </tr>
        ))}</tbody></table></div>}
      {edit && <Box><form onSubmit={(e) => { e.preventDefault(); save.mutate() }} className="grid gap-3 md:grid-cols-3">
        <h3 className="font-black md:col-span-3">Sobra {edit.o.code}</h3>
        <Field label="Condição"><select value={edit.condition} onChange={(e) => setEdit({ ...edit, condition: e.target.value })} className="field">{Object.entries(COND).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></Field>
        {!!whs.length && <Field label="Depósito"><select value={edit.warehouse} onChange={(e) => setEdit({ ...edit, warehouse: e.target.value })} className="field"><option value="">—</option>{whs.map((w) => <option key={w.id} value={w.id}>{w.name}</option>)}</select></Field>}
        <Field label="Localização"><input maxLength={60} value={edit.location} onChange={(e) => setEdit({ ...edit, location: e.target.value })} className="field" /></Field>
        {can(perms, 'prices.edit') && <><label className="flex items-center gap-2 self-end"><input type="checkbox" checked={edit.listed} onChange={(e) => setEdit({ ...edit, listed: e.target.checked })} /> Anunciar na vitrine</label>
          <Field label="Preço de venda (R$)"><input inputMode="decimal" value={edit.price} onChange={(e) => setEdit({ ...edit, price: e.target.value.replace(/[^\d,]/g, '') })} className="field" /></Field></>}
        <ErrorNote error={save.error} />
        <div className="flex gap-2 md:col-span-3"><button className="btn-primary" disabled={save.isPending}>Salvar</button><button type="button" onClick={() => setEdit(null)} className="btn-ghost">Cancelar</button></div>
      </form></Box>}
      {labels && <Labels labels={labels} onClose={() => setLabels(null)} />}
    </>
  )
}

type CountView = { id: number; warehouse_id: number | null; status: string; note: string | null; created_at: string | null; closed_at: string | null
  items: { id: number; name: string; unit: string; expected: number; current: number; counted: number | null; difference: number | null; value_cents: number | null }[] }

function CountsTab() {
  const { id, perms } = usePanel()
  const qc = useQueryClient()
  const list = useQuery({ queryKey: ['mc-counts', id], queryFn: () => api<{ data: { id: number; warehouse_id: number | null; status: string; note: string | null; created_at: string | null; closed_at: string | null }[] }>(`/marceneiro/painel/${id}/estoque-erp/inventarios`) })
  const whs = useWarehouses(id, can(perms, 'members.view'))
  const [open, setOpen] = useState<number | null>(null)
  const [wh, setWh] = useState('')
  const base = `/marceneiro/painel/${id}/estoque-erp/inventarios`
  const start = useMutation({ mutationFn: () => api<{ data: CountView }>(base, { method: 'POST', body: { warehouse_id: wh ? Number(wh) : null } }), onSuccess: (x) => { setOpen(x.data.id); void list.refetch() } })
  const cur = useQuery({ queryKey: ['mc-count', id, open], enabled: !!open, queryFn: () => api<{ data: CountView }>(`${base}/${open}`) })
  const [vals, setVals] = useState<Record<number, string>>({})
  const saveC = useMutation({ mutationFn: () => api(`${base}/${open}`, { method: 'PUT', body: { items: Object.entries(vals).map(([k, v]) => ({ id: Number(k), counted: v.trim() === '' ? null : Number(v.replace(',', '.')) })) } }),
    onSuccess: () => { setVals({}); void cur.refetch() } })
  const close = useMutation({ mutationFn: () => api<{ data: { adjusted: number } }>(`${base}/${open}/fechar`, { method: 'POST' }), onSuccess: () => { void cur.refetch(); void list.refetch(); void qc.invalidateQueries({ queryKey: ['mcq-stock', id] }) } })
  const c = cur.data?.data
  const value = c?.items.reduce((a, i) => a + (i.value_cents ?? 0), 0) ?? 0
  return (
    <>
      {can(perms, 'stock.adjust') && <Box><div className="flex flex-wrap items-end gap-2"><div><h3 className="font-black">Nova contagem</h3><p className="text-sm muted">Tira uma foto do saldo de cada item; você conta e o sistema ajusta só o que diferir.</p></div>
        {!!whs.length && <select aria-label="Depósito" value={wh} onChange={(e) => setWh(e.target.value)} className="field ml-auto w-auto"><option value="">Depósito principal</option>{whs.map((w) => <option key={w.id} value={w.id}>{w.name}</option>)}</select>}
        <button type="button" onClick={() => start.mutate()} disabled={start.isPending} className={`btn-primary ${whs.length ? '' : 'ml-auto'}`}><ClipboardCheck size={18} /> Começar</button></div><ErrorNote error={start.error} /></Box>}
      <ul className="flex flex-wrap gap-2">{list.data?.data.map((x) => <li key={x.id}><button type="button" onClick={() => { setOpen(x.id); setVals({}) }} className={`chip ${open === x.id ? 'chip-active' : ''}`}>#{x.id} · {dt(x.created_at)} · {x.status === 'open' ? 'aberta' : 'fechada'}</button></li>)}</ul>
      {c && <Box>
        <div className="flex flex-wrap items-center gap-2"><h3 className="font-black">Contagem #{c.id} {c.status === 'open' ? '(aberta)' : '(fechada)'}</h3>
          {c.status === 'open' && <><button type="button" onClick={() => saveC.mutate()} disabled={!Object.keys(vals).length || saveC.isPending} className="btn-ghost ml-auto min-h-10 text-sm">Salvar contagem</button>
            {can(perms, 'stock.adjust') && <button type="button" onClick={() => { if (confirm('Fechar e ajustar o saldo para o que foi contado?')) close.mutate() }} disabled={close.isPending || !!Object.keys(vals).length} className="btn-primary min-h-10 text-sm">Fechar e ajustar</button>}</>}</div>
        {close.data && <p className="mt-2 text-sm text-ok">{close.data.data.adjusted} item(ns) ajustado(s).</p>}
        <ErrorNote error={saveC.error ?? close.error} />
        <table className="mt-3 w-full text-sm"><thead><tr className="text-left muted"><th className="py-1">Item</th><th className="text-right">Na abertura</th><th className="text-right">Agora</th><th className="text-right">Contado</th><th className="text-right">Diferença</th></tr></thead>
          <tbody>{c.items.map((i) => <tr key={i.id} className="border-t border-black/5 dark:border-white/10"><td className="py-1.5">{i.name} <span className="muted">({i.unit})</span></td>
            <td className="text-right tabular-nums">{i.expected.toLocaleString('pt-BR')}</td><td className="text-right tabular-nums">{i.current.toLocaleString('pt-BR')}</td>
            <td className="text-right">{c.status === 'open' ? <input aria-label={`Contado de ${i.name}`} inputMode="decimal" value={vals[i.id] ?? (i.counted ?? '').toString().replace('.', ',')} onChange={(e) => setVals({ ...vals, [i.id]: e.target.value.replace(/[^\d,]/g, '') })} className="field min-h-9 w-24 text-right" /> : i.counted ?? '—'}</td>
            <td className={`text-right tabular-nums ${i.difference ? 'font-bold text-alert' : ''}`}>{i.difference == null ? '—' : i.difference.toLocaleString('pt-BR')}{i.value_cents ? <span className="block text-xs font-normal">{brl(i.value_cents)}</span> : null}</td></tr>)}</tbody></table>
        {!!value && <p className="mt-2 text-sm">Diferença em valor (custo médio): <b className={value < 0 ? 'text-alert' : ''}>{brl(value)}</b></p>}
      </Box>}
    </>
  )
}

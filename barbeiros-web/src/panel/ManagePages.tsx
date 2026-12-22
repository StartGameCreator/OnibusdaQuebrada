import { useEffect, useState } from 'react'
import { useSearchParams } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Camera, Mail, Pencil, Plus, Send, Trash2, Upload } from 'lucide-react'
import { api, upload } from '@/services/api'
import { DAYS, ago, brl, mins, money, moneyInput, pct } from '@/services/format'
import type { Review, Service, ShopFull, Week } from '@/services/types'
import { Avatar, Empty, ErrorNote, Modal, Spinner, Stars } from '@/components/Ui'
import { can, usePanel } from './PanelLayout'

const refresh = (qc: ReturnType<typeof useQueryClient>, ...keys: string[]) => keys.forEach((k) => void qc.invalidateQueries({ queryKey: [k] }))

// ------------------------------------------------------------------ serviços e produtos

export function CatalogPage() {
  const o = usePanel()
  const qc = useQueryClient()
  const edit = can(o, 'shop.edit')
  const svcs = useQuery({ queryKey: ['bb-svcs', o.shop.id], queryFn: () => api<{ data: (Service & { active: boolean; commission_bp: number | null })[] }>(`/barbeiros/painel/${o.shop.id}/servicos`) })
  const prods = useQuery({ queryKey: ['bb-prods', o.shop.id], queryFn: () => api<{ data: { id: number; name: string; price_cents: number; stock: number | null; active: boolean }[] }>(`/barbeiros/painel/${o.shop.id}/produtos`) })
  const [svc, setSvc] = useState<Partial<Service & { active: boolean; commission_bp: number | null }> | null>(null)
  const [prod, setProd] = useState<{ id?: number; name: string; price_cents: number; stock: number | null; active: boolean } | null>(null)
  const saveSvc = useMutation({ mutationFn: (b: typeof svc) => api(`/barbeiros/painel/${o.shop.id}/servicos${b!.id ? `/${b!.id}` : ''}`, { method: b!.id ? 'PATCH' : 'POST', body: b }),
    onSuccess: () => { setSvc(null); refresh(qc, 'bb-svcs', 'bb-panel') } })
  const saveProd = useMutation({ mutationFn: (b: typeof prod) => api(`/barbeiros/painel/${o.shop.id}/produtos${b!.id ? `/${b!.id}` : ''}`, { method: b!.id ? 'PATCH' : 'POST', body: b }),
    onSuccess: () => { setProd(null); refresh(qc, 'bb-prods') } })
  return (
    <div className="grid gap-8 lg:grid-cols-[1.4fr_1fr]">
      <section>
        <div className="mb-3 flex items-center justify-between"><h2 className="display text-3xl font-bold">Serviços</h2>{edit && <button type="button" className="btn-brass btn-sm" onClick={() => setSvc({ name: '', category: 'corte', duration_min: 30, price_cents: 0, active: true })}><Plus className="h-4 w-4" />Serviço</button>}</div>
        {svcs.isLoading ? <Spinner /> : svcs.data!.data.length ? <ul className="card divide-y divide-line">{svcs.data!.data.map((s) => (
          <li key={s.id} className={`flex items-center gap-3 p-4 ${s.active ? '' : 'opacity-50'}`}>
            <div className="min-w-0 flex-1"><p className="font-semibold">{s.name}</p><p className="text-xs text-neutral-500">{o.categories[s.category]} · {mins(s.duration_min)}{s.commission_bp != null && ` · comissão própria ${pct(s.commission_bp)}`}{!s.active && ' · desativado'}</p></div>
            <p className="display text-lg font-semibold">{s.price_from && <span className="mr-1 text-[10px] font-normal normal-case">a partir de</span>}{brl(s.price_cents)}</p>
            {edit && <button type="button" className="p-1.5 hover:bg-cream" aria-label={`Editar ${s.name}`} onClick={() => setSvc(s)}><Pencil className="h-4 w-4" /></button>}
          </li>))}</ul> : <Empty title="Nenhum serviço">Cadastre corte, barba, combos… Sem serviço, a vitrine não pode ser publicada.</Empty>}
      </section>
      <section>
        <div className="mb-3 flex items-center justify-between"><h2 className="display text-3xl font-bold">Produtos do balcão</h2>{edit && <button type="button" className="btn-line btn-sm" onClick={() => setProd({ name: '', price_cents: 0, stock: null, active: true })}><Plus className="h-4 w-4" />Produto</button>}</div>
        <p className="mb-3 text-sm text-neutral-600">O que a barbearia vende no caixa (pomada, bebida…). Comissão pelo percentual de produtos de cada barbeiro.</p>
        {prods.data?.data.length ? <ul className="card divide-y divide-line">{prods.data.data.map((p) => (
          <li key={p.id} className={`flex items-center gap-3 p-3 text-sm ${p.active ? '' : 'opacity-50'}`}><span className="flex-1 font-semibold">{p.name}</span>{p.stock !== null && <span className="text-xs text-neutral-500">estoque {p.stock}</span>}<span>{brl(p.price_cents)}</span>
            {edit && <button type="button" className="p-1.5 hover:bg-cream" aria-label={`Editar ${p.name}`} onClick={() => setProd(p)}><Pencil className="h-4 w-4" /></button>}</li>))}</ul> : <p className="card p-4 text-sm text-neutral-500">Nenhum produto.</p>}
      </section>
      <Modal open={!!svc} onClose={() => setSvc(null)} title={svc?.id ? 'Editar serviço' : 'Novo serviço'}>
        {svc && <SvcForm v={svc} cats={o.categories} onSave={(b) => saveSvc.mutate(b)} error={saveSvc.error} busy={saveSvc.isPending} />}
      </Modal>
      <Modal open={!!prod} onClose={() => setProd(null)} title={prod?.id ? 'Editar produto' : 'Novo produto'}>
        {prod && <ProdForm v={prod} onSave={(b) => saveProd.mutate(b)} error={saveProd.error} busy={saveProd.isPending} />}
      </Modal>
    </div>
  )
}

function SvcForm({ v, cats, onSave, error, busy }: { v: Partial<Service & { active: boolean; commission_bp: number | null }>; cats: Record<string, string>; onSave: (b: typeof v) => void; error: unknown; busy: boolean }) {
  const [f, setF] = useState({ ...v, price: moneyInput(v.price_cents ?? 0), comm: v.commission_bp != null ? String(v.commission_bp / 100) : '' })
  return (
    <form className="space-y-3" onSubmit={(e) => { e.preventDefault(); onSave({ ...f, price_cents: money(f.price), commission_bp: f.comm === '' ? null : Math.round(Number(f.comm.replace(',', '.')) * 100) }) }}>
      <label className="block text-sm font-semibold">Nome<input value={f.name ?? ''} onChange={(e) => setF({ ...f, name: e.target.value })} required maxLength={80} className="field mt-1" /></label>
      <label className="block text-sm font-semibold">Descrição<input value={f.description ?? ''} onChange={(e) => setF({ ...f, description: e.target.value })} maxLength={300} className="field mt-1" /></label>
      <div className="grid grid-cols-3 gap-2">
        <label className="text-sm font-semibold">Tipo<select value={f.category} onChange={(e) => setF({ ...f, category: e.target.value })} className="field mt-1">{Object.entries(cats).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select></label>
        <label className="text-sm font-semibold">Minutos<input type="number" min={5} max={600} step={5} value={f.duration_min} onChange={(e) => setF({ ...f, duration_min: Number(e.target.value) })} className="field mt-1" /></label>
        <label className="text-sm font-semibold">Preço (R$)<input value={f.price} onChange={(e) => setF({ ...f, price: e.target.value })} inputMode="decimal" className="field mt-1" /></label>
      </div>
      <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={!!f.price_from} onChange={(e) => setF({ ...f, price_from: e.target.checked })} />Mostrar "a partir de"</label>
      <label className="block text-sm font-semibold">Comissão própria deste serviço (%) <span className="font-normal text-neutral-500">— vazio usa a do barbeiro</span><input value={f.comm} onChange={(e) => setF({ ...f, comm: e.target.value })} inputMode="decimal" className="field mt-1" /></label>
      <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={f.active !== false} onChange={(e) => setF({ ...f, active: e.target.checked })} />Ativo (aparece na vitrine)</label>
      {error ? <ErrorNote error={error} /> : null}
      <button type="submit" className="btn-brass w-full" disabled={busy}>Salvar</button>
    </form>
  )
}

function ProdForm({ v, onSave, error, busy }: { v: { id?: number; name: string; price_cents: number; stock: number | null; active: boolean }; onSave: (b: typeof v) => void; error: unknown; busy: boolean }) {
  const [f, setF] = useState({ ...v, price: moneyInput(v.price_cents), st: v.stock == null ? '' : String(v.stock) })
  return (
    <form className="space-y-3" onSubmit={(e) => { e.preventDefault(); onSave({ id: f.id, name: f.name, price_cents: money(f.price), stock: f.st === '' ? null : Number(f.st), active: f.active }) }}>
      <label className="block text-sm font-semibold">Nome<input value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} required maxLength={80} className="field mt-1" /></label>
      <div className="grid grid-cols-2 gap-2"><label className="text-sm font-semibold">Preço (R$)<input value={f.price} onChange={(e) => setF({ ...f, price: e.target.value })} inputMode="decimal" className="field mt-1" /></label>
        <label className="text-sm font-semibold">Estoque <span className="font-normal text-neutral-500">(vazio = não controla)</span><input value={f.st} onChange={(e) => setF({ ...f, st: e.target.value })} inputMode="numeric" className="field mt-1" /></label></div>
      <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={f.active} onChange={(e) => setF({ ...f, active: e.target.checked })} />Ativo</label>
      {error ? <ErrorNote error={error} /> : null}
      <button type="submit" className="btn-brass w-full" disabled={busy}>Salvar</button>
    </form>
  )
}

// ------------------------------------------------------------------ equipe

interface TeamRow { id: number; name: string; bio: string | null; photo: string | null; role: string; role_label: string; status: string; takes_bookings: boolean; schedule: Week | null; email: string | null; service_bp: number | null; product_bp: number | null }

export function WeekEditor({ value, onChange }: { value: Week; onChange: (w: Week) => void }) {
  return (
    <div className="space-y-1.5">{DAYS.map(([k, l]) => { const r = value[k] ?? []; const on = r.length > 0; return (
      <div key={k} className="flex flex-wrap items-center gap-2 text-sm">
        <label className="flex w-28 items-center gap-1.5"><input type="checkbox" checked={on} onChange={(e) => onChange({ ...value, [k]: e.target.checked ? [['09:00', '19:00']] : [] })} />{l}</label>
        {on ? r.map((x, i) => (
          <span key={i} className="flex items-center gap-1">
            <input type="time" value={x[0]} onChange={(e) => onChange({ ...value, [k]: r.map((y, j) => j === i ? [e.target.value, y[1]] : y) as [string, string][] })} className="field w-auto px-2 py-1" aria-label={`${l} início`} />
            –<input type="time" value={x[1]} onChange={(e) => onChange({ ...value, [k]: r.map((y, j) => j === i ? [y[0], e.target.value] : y) as [string, string][] })} className="field w-auto px-2 py-1" aria-label={`${l} fim`} />
            {r.length > 1 && <button type="button" onClick={() => onChange({ ...value, [k]: r.filter((_, j) => j !== i) })} className="text-neutral-400 hover:text-alert" aria-label="Tirar faixa"><Trash2 className="h-3.5 w-3.5" /></button>}
          </span>)) : <span className="text-neutral-400">fechado</span>}
        {on && r.length < 3 && <button type="button" onClick={() => onChange({ ...value, [k]: [...r, ['14:00', '19:00']] })} className="text-xs underline">+ faixa (ex.: depois do almoço)</button>}
      </div>) })}</div>
  )
}

export function TeamPage() {
  const o = usePanel()
  const qc = useQueryClient()
  const r = useQuery({ queryKey: ['bb-team', o.shop.id], queryFn: () => api<{ data: TeamRow[]; meta: { can_manage: boolean } }>(`/barbeiros/painel/${o.shop.id}/equipe`) })
  const [inv, setInv] = useState(false)
  const [edit, setEdit] = useState<TeamRow | null>(null)
  const photo = useMutation({ mutationFn: ([id, file]: [number, File]) => { const f = new FormData(); f.append('photo', file); return upload(`/barbeiros/painel/${o.shop.id}/equipe/${id}/foto`, f) }, onSuccess: () => refresh(qc, 'bb-team') })
  if (r.isLoading) return <Spinner />
  if (r.error) return <ErrorNote error={r.error} />
  const manage = r.data!.meta.can_manage
  return (
    <div>
      <div className="mb-4 flex items-center justify-between"><h2 className="display text-3xl font-bold">Equipe</h2>{manage && <button type="button" className="btn-brass btn-sm" onClick={() => setInv(true)}><Mail className="h-4 w-4" />Convidar</button>}</div>
      <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">{r.data!.data.map((m) => (
        <div key={m.id} className="card p-4">
          <div className="flex items-center gap-3">
            <label className="relative cursor-pointer" title="Trocar foto">{m.photo ? <img src={m.photo} alt="" className="h-14 w-14 object-cover" /> : <Avatar name={m.name} url={null} size={56} />}
              {(manage || m.id === o.me.member_id) && <><span className="absolute -bottom-1 -right-1 bg-ink p-1 text-brand"><Camera className="h-3 w-3" /></span><input type="file" accept="image/*" className="sr-only" onChange={(e) => e.target.files?.[0] && photo.mutate([m.id, e.target.files[0]])} /></>}</label>
            <div className="min-w-0 flex-1"><p className="display text-lg font-semibold">{m.name}</p><p className="text-xs text-neutral-500">{m.role_label}{m.status === 'invited' && ' · convite pendente'}</p>{m.email && <p className="truncate text-xs text-neutral-500">{m.email}</p>}</div>
            {(manage || m.id === o.me.member_id) && <button type="button" className="p-1.5 hover:bg-cream" aria-label={`Editar ${m.name}`} onClick={() => setEdit(m)}><Pencil className="h-4 w-4" /></button>}
          </div>
          <p className="mt-3 text-xs text-neutral-600">{m.takes_bookings ? 'Atende por agendamento' : 'Não aparece na agenda'}{m.service_bp != null && ` · comissão ${pct(m.service_bp)} serviços / ${pct(m.product_bp ?? 0)} produtos`}</p>
        </div>))}</div>
      {photo.error && <div className="mt-3"><ErrorNote error={photo.error} /></div>}
      <Invite open={inv} onClose={() => setInv(false)} />
      {edit && <EditMember m={edit} manage={manage} onClose={() => setEdit(null)} />}
    </div>
  )
}

function Invite({ open, onClose }: { open: boolean; onClose: () => void }) {
  const o = usePanel()
  const qc = useQueryClient()
  const [f, setF] = useState({ email: '', display_name: '', role: 'barber', service: '40', product: '10' })
  const send = useMutation({ mutationFn: () => api(`/barbeiros/painel/${o.shop.id}/equipe`, { method: 'POST', body: { email: f.email, display_name: f.display_name, role: f.role,
    service_bp: Math.round(Number(f.service.replace(',', '.')) * 100), product_bp: Math.round(Number(f.product.replace(',', '.')) * 100) } }), onSuccess: () => { refresh(qc, 'bb-team'); onClose() } })
  return (
    <Modal open={open} onClose={onClose} title="Convidar para a equipe">
      <form className="space-y-3" onSubmit={(e) => { e.preventDefault(); send.mutate() }}>
        <label className="block text-sm font-semibold">E-mail da conta Google<input type="email" value={f.email} onChange={(e) => setF({ ...f, email: e.target.value })} required className="field mt-1" /></label>
        <label className="block text-sm font-semibold">Nome que aparece para o cliente<input value={f.display_name} onChange={(e) => setF({ ...f, display_name: e.target.value })} required maxLength={80} className="field mt-1" /></label>
        <label className="block text-sm font-semibold">Papel<select value={f.role} onChange={(e) => setF({ ...f, role: e.target.value })} className="field mt-1"><option value="barber">Barbeiro</option><option value="reception">Recepção</option><option value="manager">Gerente</option></select></label>
        <div className="grid grid-cols-2 gap-2"><label className="text-sm font-semibold">Comissão serviços (%)<input value={f.service} onChange={(e) => setF({ ...f, service: e.target.value })} inputMode="decimal" className="field mt-1" /></label>
          <label className="text-sm font-semibold">Comissão produtos (%)<input value={f.product} onChange={(e) => setF({ ...f, product: e.target.value })} inputMode="decimal" className="field mt-1" /></label></div>
        <p className="text-xs text-neutral-500">A pessoa entra com esse e-mail no Barbeiros e aceita o convite no Painel. Os percentuais são os que vocês combinaram.</p>
        {send.error && <ErrorNote error={send.error} />}
        <button type="submit" className="btn-brass w-full" disabled={send.isPending}><Send className="h-4 w-4" />Convidar</button>
      </form>
    </Modal>
  )
}

function EditMember({ m, manage, onClose }: { m: TeamRow; manage: boolean; onClose: () => void }) {
  const o = usePanel()
  const qc = useQueryClient()
  const [f, setF] = useState({ display_name: m.name, bio: m.bio ?? '', role: m.role, takes_bookings: m.takes_bookings, schedule: (m.schedule ?? {}) as Week,
    service: m.service_bp != null ? String(m.service_bp / 100) : '', product: m.product_bp != null ? String(m.product_bp / 100) : '' })
  const save = useMutation({ mutationFn: (extra: object = {}) => api(`/barbeiros/painel/${o.shop.id}/equipe/${m.id}`, { method: 'PATCH', body: {
    display_name: f.display_name, bio: f.bio || null, takes_bookings: f.takes_bookings, schedule: f.schedule,
    ...(manage && m.role !== 'owner' ? { role: f.role } : {}), ...(manage ? { service_bp: Math.round(Number(f.service.replace(',', '.') || 0) * 100), product_bp: Math.round(Number(f.product.replace(',', '.') || 0) * 100) } : {}), ...extra } }),
    onSuccess: () => { refresh(qc, 'bb-team', 'bb-panel', 'bb-agenda'); onClose() } })
  return (
    <Modal open onClose={onClose} title={`Editar ${m.name}`} wide>
      <div className="grid gap-4 md:grid-cols-2">
        <div className="space-y-3">
          <label className="block text-sm font-semibold">Nome na vitrine<input value={f.display_name} onChange={(e) => setF({ ...f, display_name: e.target.value })} maxLength={80} className="field mt-1" /></label>
          <label className="block text-sm font-semibold">Sobre (especialidades)<textarea value={f.bio} onChange={(e) => setF({ ...f, bio: e.target.value })} maxLength={400} rows={3} className="field mt-1" /></label>
          {manage && m.role !== 'owner' && <label className="block text-sm font-semibold">Papel<select value={f.role} onChange={(e) => setF({ ...f, role: e.target.value })} className="field mt-1"><option value="barber">Barbeiro</option><option value="reception">Recepção</option><option value="manager">Gerente</option></select></label>}
          {manage && <div className="grid grid-cols-2 gap-2"><label className="text-sm font-semibold">Comissão serviços (%)<input value={f.service} onChange={(e) => setF({ ...f, service: e.target.value })} inputMode="decimal" className="field mt-1" /></label>
            <label className="text-sm font-semibold">Comissão produtos (%)<input value={f.product} onChange={(e) => setF({ ...f, product: e.target.value })} inputMode="decimal" className="field mt-1" /></label></div>}
          <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={f.takes_bookings} onChange={(e) => setF({ ...f, takes_bookings: e.target.checked })} />Atende por agendamento</label>
        </div>
        <div><p className="text-sm font-semibold">Horários de atendimento</p><p className="mb-2 text-xs text-neutral-500">Dentro do horário da barbearia. Folga = dia desmarcado.</p><WeekEditor value={f.schedule} onChange={(w) => setF({ ...f, schedule: w })} /></div>
      </div>
      {save.error && <div className="mt-3"><ErrorNote error={save.error} /></div>}
      <div className="mt-5 flex flex-wrap gap-2"><button type="button" className="btn-brass" disabled={save.isPending} onClick={() => save.mutate({})}>Salvar</button>
        {manage && m.role !== 'owner' && <button type="button" className="btn-line ml-auto text-alert" onClick={() => { if (confirm(`Tirar ${m.name} da equipe?`)) save.mutate({ remove: true }) }}>Tirar da equipe</button>}</div>
    </Modal>
  )
}

// ------------------------------------------------------------------ clientes e campanhas

interface Client { user_id: number; name: string; avatar_url: string | null; visits: number; spent_cents: number; last_visit: string | null; follows: boolean; offers: boolean }

export function ClientsPage() {
  const o = usePanel()
  const [q, setQ] = useState('')
  const [onlyOffers, setOnlyOffers] = useState(false)
  const [inactive, setInactive] = useState('')
  const r = useQuery({ queryKey: ['bb-clients', o.shop.id, q, onlyOffers, inactive], queryFn: () => api<{ data: { clients: Client[]; total: number; offers_total: number; walkin_sales: number } }>(`/barbeiros/painel/${o.shop.id}/clientes?${new URLSearchParams({ ...(q ? { q } : {}), ...(onlyOffers ? { offers: '1' } : {}), ...(inactive ? { inactive_days: inactive } : {}) })}`) })
  return (
    <div className="grid gap-8 lg:grid-cols-[1.3fr_1fr]">
      <section>
        <h2 className="display text-3xl font-bold">Clientes</h2>
        <div className="mt-3 flex flex-wrap gap-2">
          <input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Buscar nome" className="field w-auto flex-1" aria-label="Buscar" />
          <select value={inactive} onChange={(e) => setInactive(e.target.value)} className="field w-auto" aria-label="Sumidos"><option value="">Todos</option><option value="30">Sumidos há 30 dias</option><option value="60">Sumidos há 60 dias</option><option value="90">Sumidos há 90 dias</option></select>
          <button type="button" onClick={() => setOnlyOffers(!onlyOffers)} className={`chip ${onlyOffers ? 'chip-on' : ''}`}>Aceitam ofertas</button>
        </div>
        {r.isLoading ? <Spinner /> : r.error ? <ErrorNote error={r.error} /> : (
          <>
            <p className="mt-3 text-xs text-neutral-500">{r.data!.data.total} clientes com conta · {r.data!.data.offers_total} aceitam ofertas · {r.data!.data.walkin_sales} vendas para clientes sem conta</p>
            <table className="card mt-2 w-full text-sm"><thead><tr className="kicker text-left text-[10px] text-neutral-500"><th className="p-3">Cliente</th><th className="text-right">Visitas</th><th className="text-right">Gasto</th><th className="text-right">Última</th><th className="p-3 text-center">Ofertas</th></tr></thead>
              <tbody>{r.data!.data.clients.map((c) => (
                <tr key={c.user_id} className="border-t border-line"><td className="flex items-center gap-2 p-3"><Avatar name={c.name} url={c.avatar_url} size={26} />{c.name}</td><td className="text-right">{c.visits}</td><td className="text-right tabular-nums">{brl(c.spent_cents)}</td>
                  <td className="text-right text-xs text-neutral-500">{c.last_visit ? ago(c.last_visit) : '—'}</td><td className="p-3 text-center">{c.offers ? '✓' : ''}</td></tr>))}</tbody></table>
            {!r.data!.data.clients.length && <p className="mt-3 text-sm text-neutral-500">Nenhum cliente com esses filtros.</p>}
          </>
        )}
        <p className="mt-3 text-xs text-neutral-500">Telefone e e-mail dos clientes não aparecem aqui (LGPD). Para falar com eles, use as campanhas: chegam só para quem aceitou receber ofertas da barbearia.</p>
      </section>
      {can(o, 'campaigns.manage') && <Campaigns />}
    </div>
  )
}

export function CampaignsPage() {
  const o = usePanel()
  if (!can(o, 'campaigns.manage')) return <ErrorNote error={new Error('Seu acesso não inclui campanhas.')} />
  return <div className="max-w-2xl"><Campaigns /></div>
}

interface Camp { id: number; title: string; message: string; kind: string; audience: { type: string; days?: number; service_id?: number }; status: string; recipients: number; sent_at: string | null; coupon: { code: string; kind: string; value: number; uses: number; ends_at: string | null } | null; product: { name: string } | null }

function Campaigns() {
  const o = usePanel()
  const qc = useQueryClient()
  const r = useQuery({ queryKey: ['bb-camps', o.shop.id], queryFn: () => api<{ data: Camp[]; meta: { limit_per_month: number; sent_last_30: number } }>(`/barbeiros/painel/${o.shop.id}/campanhas`) })
  const [open, setOpen] = useState(false)
  const send = useMutation({ mutationFn: (id: number) => api(`/barbeiros/painel/${o.shop.id}/campanhas/${id}/enviar`, { method: 'POST' }), onSuccess: () => refresh(qc, 'bb-camps') })
  return (
    <section>
      <div className="flex items-center justify-between"><h2 className="display text-3xl font-bold">Campanhas</h2><button type="button" className="btn-brass btn-sm" onClick={() => setOpen(true)}><Plus className="h-4 w-4" />Nova</button></div>
      {r.data && <p className="mt-1 text-xs text-neutral-500">{r.data.meta.sent_last_30} de {r.data.meta.limit_per_month} campanhas nos últimos 30 dias (limite para não incomodar os clientes).</p>}
      <ul className="mt-3 space-y-2">{r.data?.data.map((c) => (
        <li key={c.id} className="card p-4 text-sm">
          <div className="flex items-center gap-2"><b className="flex-1">{c.title}</b><span className={`kicker px-2 py-0.5 text-[10px] ${c.status === 'sent' ? 'bg-green-600 text-white' : 'bg-cream'}`}>{c.status === 'sent' ? `Enviada · ${c.recipients}` : 'Rascunho'}</span></div>
          <p className="mt-1 text-neutral-600">{c.message}</p>
          {c.coupon && <p className="mt-1 text-xs">Cupom <b>{c.coupon.code}</b> · {c.coupon.kind === 'percent' ? pct(c.coupon.value) : brl(c.coupon.value)} · usado {c.coupon.uses}×</p>}
          {c.product && <p className="mt-1 text-xs">Produto da loja: {c.product.name}</p>}
          {c.status === 'draft' && <button type="button" className="btn-ink btn-sm mt-3" disabled={send.isPending} onClick={() => { if (confirm('Enviar agora? Não dá para desfazer.')) send.mutate(c.id) }}><Send className="h-3.5 w-3.5" />Enviar</button>}
        </li>))}</ul>
      {send.error && <div className="mt-2"><ErrorNote error={send.error} /></div>}
      {r.data && !r.data.data.length && <p className="card mt-3 p-4 text-sm text-neutral-500">Nenhuma campanha ainda.</p>}
      <NewCampaign open={open} onClose={() => setOpen(false)} />
    </section>
  )
}

function NewCampaign({ open, onClose }: { open: boolean; onClose: () => void }) {
  const o = usePanel()
  const qc = useQueryClient()
  const [f, setF] = useState({ title: '', message: '', kind: 'discount', type: 'all', days: '30', service_id: '', code: '', ckind: 'percent', value: '15', ends: '', product: '' })
  const preview = useQuery({ queryKey: ['bb-aud', o.shop.id, f.type, f.days, f.service_id], queryFn: () => api<{ data: { count: number } }>(`/barbeiros/painel/${o.shop.id}/campanhas/publico?type=${f.type}&days=${f.days}&service_id=${f.service_id || 0}`), enabled: open })
  const products = useQuery({ queryKey: ['bb-store-pick'], queryFn: () => api<{ data: { id: number; name: string; in_stock: boolean }[] }>('/barbeiros/loja', { auth: false }), enabled: open && f.kind === 'product' })
  const save = useMutation({ mutationFn: () => api(`/barbeiros/painel/${o.shop.id}/campanhas`, { method: 'POST', body: {
    title: f.title, message: f.message, kind: f.kind, audience: { type: f.type, days: Number(f.days), service_id: f.service_id ? Number(f.service_id) : null },
    store_product_id: f.kind === 'product' && f.product ? Number(f.product) : null,
    coupon: f.kind === 'discount' ? { code: f.code, kind: f.ckind, value: f.ckind === 'percent' ? Math.round(Number(f.value.replace(',', '.')) * 100) : money(f.value), ends_at: f.ends || null } : null } }),
    onSuccess: () => { refresh(qc, 'bb-camps'); onClose() } })
  return (
    <Modal open={open} onClose={onClose} title="Nova campanha" wide>
      <form className="grid gap-3 md:grid-cols-2" onSubmit={(e) => { e.preventDefault(); save.mutate() }}>
        <div className="space-y-3">
          <label className="block text-sm font-semibold">Título<input value={f.title} onChange={(e) => setF({ ...f, title: e.target.value })} required maxLength={80} className="field mt-1" placeholder="Terça do degradê" /></label>
          <label className="block text-sm font-semibold">Mensagem<textarea value={f.message} onChange={(e) => setF({ ...f, message: e.target.value })} required maxLength={500} rows={4} className="field mt-1" /></label>
          <div className="flex gap-1.5">{[['discount', 'Desconto'], ['product', 'Produto'], ['news', 'Novidade']].map(([k, l]) => <button key={k} type="button" onClick={() => setF({ ...f, kind: k })} className={`chip ${f.kind === k ? 'chip-on' : ''}`}>{l}</button>)}</div>
          {f.kind === 'discount' && <div className="grid grid-cols-2 gap-2">
            <label className="text-sm font-semibold">Código<input value={f.code} onChange={(e) => setF({ ...f, code: e.target.value.toUpperCase() })} required minLength={4} maxLength={20} className="field mt-1 uppercase" /></label>
            <label className="text-sm font-semibold">Válido até<input type="date" value={f.ends} onChange={(e) => setF({ ...f, ends: e.target.value })} className="field mt-1" /></label>
            <label className="text-sm font-semibold">Tipo<select value={f.ckind} onChange={(e) => setF({ ...f, ckind: e.target.value })} className="field mt-1"><option value="percent">% de desconto</option><option value="fixed">R$ de desconto</option></select></label>
            <label className="text-sm font-semibold">Valor<input value={f.value} onChange={(e) => setF({ ...f, value: e.target.value })} inputMode="decimal" className="field mt-1" /></label></div>}
          {f.kind === 'product' && <label className="block text-sm font-semibold">Produto da loja<select value={f.product} onChange={(e) => setF({ ...f, product: e.target.value })} className="field mt-1"><option value="">Escolha</option>{products.data?.data.filter((p) => p.in_stock).map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}</select></label>}
        </div>
        <div className="space-y-3">
          <p className="text-sm font-semibold">Para quem</p>
          {[['all', 'Todos que aceitam ofertas'], ['inactive', 'Quem sumiu'], ['service', 'Quem já fez um serviço']].map(([k, l]) => <label key={k} className="flex items-center gap-2 text-sm"><input type="radio" checked={f.type === k} onChange={() => setF({ ...f, type: k })} />{l}</label>)}
          {f.type === 'inactive' && <select value={f.days} onChange={(e) => setF({ ...f, days: e.target.value })} className="field" aria-label="Dias"><option value="30">há mais de 30 dias</option><option value="60">há mais de 60 dias</option><option value="90">há mais de 90 dias</option></select>}
          {f.type === 'service' && <select value={f.service_id} onChange={(e) => setF({ ...f, service_id: e.target.value })} className="field" aria-label="Serviço"><option value="">Escolha</option>{o.shop.services.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</select>}
          <p className="bg-cream p-3 text-sm"><b className="display text-2xl">{preview.data?.data.count ?? '…'}</b> clientes recebem esta campanha na caixa de avisos do site.</p>
          <p className="text-xs text-neutral-500">Só chega para quem marcou que quer receber ofertas desta barbearia. Não é enviada por WhatsApp, SMS ou e-mail.</p>
        </div>
        {save.error && <div className="md:col-span-2"><ErrorNote error={save.error} /></div>}
        <button type="submit" className="btn-brass md:col-span-2" disabled={save.isPending}>Salvar rascunho</button>
      </form>
    </Modal>
  )
}

// ------------------------------------------------------------------ avaliações

export function ReviewsPage() {
  const o = usePanel()
  const qc = useQueryClient()
  const r = useQuery({ queryKey: ['bb-reviews', o.shop.id], queryFn: () => api<{ data: Review[] }>(`/barbeiros/painel/${o.shop.id}/avaliacoes`) })
  const [txt, setTxt] = useState<Record<number, string>>({})
  const reply = useMutation({ mutationFn: ([id, t]: [number, string]) => api(`/barbeiros/painel/${o.shop.id}/avaliacoes/${id}/responder`, { method: 'POST', body: { reply: t } }), onSuccess: () => refresh(qc, 'bb-reviews', 'bb-panel') })
  if (r.isLoading) return <Spinner />
  if (r.error) return <ErrorNote error={r.error} />
  return (
    <div className="max-w-3xl">
      <h2 className="display text-3xl font-bold">Avaliações</h2>
      <p className="mt-1 text-sm text-neutral-600">Só quem foi atendido com horário marcado avalia. Responder com educação conta muito para quem está escolhendo.</p>
      {r.data!.data.length ? <ul className="mt-4 space-y-3">{r.data!.data.map((v) => (
        <li key={v.id} className={`card p-4 ${v.hidden ? 'opacity-50' : ''}`}>
          <div className="flex items-center gap-2 text-sm"><Avatar name={v.author.name} url={v.author.avatar_url} size={28} /><b>{v.author.name}</b><Stars value={v.rating} />{v.barber && <span className="text-xs text-neutral-500">· {v.barber}</span>}<span className="ml-auto text-xs text-neutral-500">{ago(v.at)}</span></div>
          {v.comment && <p className="mt-2 text-sm">{v.comment}</p>}
          {v.hidden && <p className="mt-1 text-xs text-alert">Escondida por denúncias, aguardando a moderação.</p>}
          {v.reply ? <p className="mt-2 border-l-2 border-brand pl-3 text-sm text-neutral-600">{v.reply}</p> : can(o, 'reviews.reply') && (
            <form className="mt-2 flex gap-2" onSubmit={(e) => { e.preventDefault(); if ((txt[v.id] ?? '').trim()) reply.mutate([v.id, txt[v.id]]) }}>
              <input value={txt[v.id] ?? ''} onChange={(e) => setTxt({ ...txt, [v.id]: e.target.value })} maxLength={800} placeholder="Responder" className="field" aria-label="Resposta" />
              <button type="submit" className="btn-ink btn-sm" disabled={reply.isPending}>Responder</button></form>)}
        </li>))}</ul> : <div className="mt-4"><Empty title="Nenhuma avaliação ainda" /></div>}
      {reply.error && <div className="mt-2"><ErrorNote error={reply.error} /></div>}
    </div>
  )
}

// ------------------------------------------------------------------ vitrine

export function ShowcasePage() {
  const o = usePanel()
  const qc = useQueryClient()
  const s = o.shop
  const br = s.booking_rules
  const [f, setF] = useState({ name: s.name, about: s.about ?? '', neighborhood: s.neighborhood ?? '', address: s.address ?? '', whatsapp: s.whatsapp ?? '', instagram: s.instagram ?? '', google_maps_url: s.google_maps_url ?? '',
    municipality_id: s.municipality_id ? String(s.municipality_id) : '', lat: s.lat != null ? String(s.lat) : '', lng: s.lng != null ? String(s.lng) : '' })
  const [hours, setHours] = useState<Week>(s.hours)
  const [rules, setRules] = useState({ step_min: String(br.step_min), min_advance_min: String(br.min_advance_min), max_days: String(br.max_days), cancel_window_hours: String(br.cancel_window_hours),
    deposit_mode: String(br.deposit_mode), deposit_bp: String(Number(br.deposit_bp) / 100), queue_enabled: s.queue_enabled })
  const cities = useQuery({ queryKey: ['bb-cities'], queryFn: () => api<{ data: { id: number; name: string; uf: string }[] }>('/municipalities', { auth: false }), staleTime: 3_600_000 })
  const done = () => refresh(qc, 'bb-panel')
  const save = useMutation({ mutationFn: () => api<{ data: { shop: ShopFull } }>(`/barbeiros/painel/${s.id}`, { method: 'PATCH', body: {
    ...f, municipality_id: f.municipality_id ? Number(f.municipality_id) : null, lat: f.lat ? Number(f.lat) : null, lng: f.lng ? Number(f.lng) : null,
    google_maps_url: f.google_maps_url.trim() || null, hours,
    booking: { step_min: Number(rules.step_min), min_advance_min: Number(rules.min_advance_min), max_days: Number(rules.max_days), cancel_window_hours: Number(rules.cancel_window_hours),
      deposit_mode: rules.deposit_mode, deposit_bp: Math.round(Number(rules.deposit_bp) * 100) }, queue_enabled: rules.queue_enabled } }),
    // O servidor lê a localização do link do Google: mostra a latitude e a longitude que ficaram valendo.
    onSuccess: (r) => { const n = r.data.shop; setF((x) => ({ ...x, lat: n.lat != null ? String(n.lat) : '', lng: n.lng != null ? String(n.lng) : '' })); done() } })
  const publish = useMutation({ mutationFn: (on: boolean) => api(`/barbeiros/painel/${s.id}/publicar`, { method: 'POST', body: { on } }), onSuccess: done })
  const img = useMutation({ mutationFn: ([role, file]: [string, File]) => { const fd = new FormData(); fd.append('photo', file); return upload(role === 'foto' ? `/barbeiros/painel/${s.id}/fotos` : `/barbeiros/painel/${s.id}/imagem/${role}`, fd) }, onSuccess: done })
  const delPhoto = useMutation({ mutationFn: (pid: number) => api(`/barbeiros/painel/${s.id}/fotos/${pid}`, { method: 'DELETE' }), onSuccess: done })
  const [sp] = useSearchParams()
  useEffect(() => { if (sp.get('mp') === 'ok') done() }, []) // eslint-disable-line react-hooks/exhaustive-deps
  const locate = () => navigator.geolocation?.getCurrentPosition((p) => setF({ ...f, lat: p.coords.latitude.toFixed(6), lng: p.coords.longitude.toFixed(6) }))
  return (
    <div className="space-y-6">
      <div className={`flex flex-wrap items-center gap-3 p-5 ${s.status === 'published' ? 'bg-ink text-cream' : 'border-l-4 border-brand bg-white'}`}>
        <div className="flex-1"><p className="display text-2xl font-bold">{s.status === 'published' ? 'Vitrine publicada' : 'Vitrine em rascunho'}</p>
          <p className="text-sm opacity-75">{s.status === 'published' ? 'Aparece no marketplace e recebe agendamentos.' : o.missing.length ? `Falta: ${o.missing.join(', ')}.` : 'Tudo pronto para publicar.'}</p></div>
        {s.status !== 'suspended' && <button type="button" className={s.status === 'published' ? 'btn-line btn-sm' : 'btn-brass'} disabled={publish.isPending || (s.status !== 'published' && o.missing.length > 0)} onClick={() => publish.mutate(s.status !== 'published')}>{s.status === 'published' ? 'Tirar do ar' : 'Publicar'}</button>}
      </div>
      {publish.error && <ErrorNote error={publish.error} />}
      <div className="grid gap-6 lg:grid-cols-2">
        <section className="card space-y-3 p-5">
          <h3 className="display text-xl font-semibold">Dados</h3>
          <label className="block text-sm font-semibold">Nome<input value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} maxLength={120} className="field mt-1" /></label>
          <label className="block text-sm font-semibold">Sobre a barbearia<textarea value={f.about} onChange={(e) => setF({ ...f, about: e.target.value })} maxLength={1500} rows={4} className="field mt-1" /></label>
          <div className="grid grid-cols-2 gap-2">
            <label className="text-sm font-semibold">Cidade<select value={f.municipality_id} onChange={(e) => setF({ ...f, municipality_id: e.target.value })} className="field mt-1"><option value="">Escolha</option>{cities.data?.data.map((c) => <option key={c.id} value={c.id}>{c.name} — {c.uf}</option>)}</select></label>
            <label className="text-sm font-semibold">Bairro<input value={f.neighborhood} onChange={(e) => setF({ ...f, neighborhood: e.target.value })} maxLength={120} className="field mt-1" /></label></div>
          <label className="block text-sm font-semibold">Endereço<input value={f.address} onChange={(e) => setF({ ...f, address: e.target.value })} maxLength={200} className="field mt-1" /></label>
          <label className="block text-sm font-semibold">Link do Google Meu Negócio<input value={f.google_maps_url} onChange={(e) => setF({ ...f, google_maps_url: e.target.value })} maxLength={300} inputMode="url" className="field mt-1" placeholder="https://maps.app.goo.gl/..." /></label>
          <p className="text-xs text-neutral-500">No Google Maps, abra a sua barbearia, toque em Compartilhar e copie o link. Ao salvar, a localização do mapa é preenchida sozinha e o cliente vê o mapa e o botão "Ver no Google".</p>
          <div className="flex flex-wrap items-end gap-2"><label className="text-sm font-semibold">Latitude<input value={f.lat} onChange={(e) => setF({ ...f, lat: e.target.value })} className="field mt-1 w-36" /></label><label className="text-sm font-semibold">Longitude<input value={f.lng} onChange={(e) => setF({ ...f, lng: e.target.value })} className="field mt-1 w-36" /></label>
            <button type="button" className="btn-line btn-sm" onClick={locate}>Usar onde estou</button></div>
          <p className="text-xs text-neutral-500">Com a localização, a barbearia aparece em "perto de mim" e ganha o botão "Como chegar". Use quando estiver dentro da barbearia.</p>
          <div className="grid grid-cols-2 gap-2"><label className="text-sm font-semibold">WhatsApp<input value={f.whatsapp} onChange={(e) => setF({ ...f, whatsapp: e.target.value })} inputMode="tel" className="field mt-1" /></label>
            <label className="text-sm font-semibold">Instagram<input value={f.instagram} onChange={(e) => setF({ ...f, instagram: e.target.value })} className="field mt-1" placeholder="@suabarbearia" /></label></div>
        </section>
        <section className="card space-y-3 p-5">
          <h3 className="display text-xl font-semibold">Fotos</h3>
          <div className="grid grid-cols-2 gap-3">
            <label className="cursor-pointer"><p className="text-sm font-semibold">Logo</p><div className="mt-1 grid aspect-square place-items-center border border-dashed border-line bg-cream">{s.logo ? <img src={s.logo} alt="" className="h-full w-full object-cover" /> : <Upload className="h-5 w-5 text-neutral-400" />}</div>
              <input type="file" accept="image/*" className="sr-only" onChange={(e) => e.target.files?.[0] && img.mutate(['logo', e.target.files[0]])} /></label>
            <label className="cursor-pointer"><p className="text-sm font-semibold">Capa</p><div className="mt-1 grid aspect-square place-items-center border border-dashed border-line bg-cream">{s.cover ? <img src={s.cover} alt="" className="h-full w-full object-cover" /> : <Upload className="h-5 w-5 text-neutral-400" />}</div>
              <input type="file" accept="image/*" className="sr-only" onChange={(e) => e.target.files?.[0] && img.mutate(['capa', e.target.files[0]])} /></label>
          </div>
          <p className="text-sm font-semibold">Galeria (até 12)</p>
          <div className="grid grid-cols-4 gap-2">{s.photos.map((p) => <div key={p.id} className="group relative aspect-square"><img src={p.thumb} alt="" className="h-full w-full object-cover" />
            <button type="button" onClick={() => delPhoto.mutate(p.id)} className="absolute right-1 top-1 bg-ink/80 p-1 text-cream opacity-0 group-hover:opacity-100" aria-label="Apagar foto"><Trash2 className="h-3 w-3" /></button></div>)}
            {s.photos.length < 12 && <label className="grid aspect-square cursor-pointer place-items-center border border-dashed border-line bg-cream"><Plus className="h-5 w-5 text-neutral-400" /><input type="file" accept="image/*" className="sr-only" onChange={(e) => e.target.files?.[0] && img.mutate(['foto', e.target.files[0]])} /></label>}</div>
          {img.isPending && <p className="text-xs text-neutral-500">Enviando…</p>}
          {img.error && <ErrorNote error={img.error} />}
        </section>
        <section className="card p-5"><h3 className="display mb-3 text-xl font-semibold">Horário de funcionamento</h3><WeekEditor value={hours} onChange={setHours} /></section>
        <section className="card space-y-3 p-5">
          <h3 className="display text-xl font-semibold">Regras de agendamento e fila</h3>
          <div className="grid grid-cols-2 gap-2">
            <label className="text-sm font-semibold">Horários de quanto em quanto<select value={rules.step_min} onChange={(e) => setRules({ ...rules, step_min: e.target.value })} className="field mt-1">{['10', '15', '20', '30'].map((x) => <option key={x} value={x}>{x} min</option>)}</select></label>
            <label className="text-sm font-semibold">Antecedência mínima<select value={rules.min_advance_min} onChange={(e) => setRules({ ...rules, min_advance_min: e.target.value })} className="field mt-1">{[['0', 'Nenhuma'], ['30', '30 min'], ['60', '1 h'], ['120', '2 h'], ['720', '12 h'], ['1440', '1 dia']].map(([v, l]) => <option key={v} value={v}>{l}</option>)}</select></label>
            <label className="text-sm font-semibold">Agenda aberta por<select value={rules.max_days} onChange={(e) => setRules({ ...rules, max_days: e.target.value })} className="field mt-1">{['7', '14', '30', '60'].map((x) => <option key={x} value={x}>{x} dias</option>)}</select></label>
            <label className="text-sm font-semibold">Cliente cancela até<select value={rules.cancel_window_hours} onChange={(e) => setRules({ ...rules, cancel_window_hours: e.target.value })} className="field mt-1">{['0', '1', '2', '6', '12', '24'].map((x) => <option key={x} value={x}>{x} h antes</option>)}</select></label>
          </div>
          <div className="grid grid-cols-2 gap-2">
            <label className="text-sm font-semibold">Sinal online<select value={rules.deposit_mode} onChange={(e) => setRules({ ...rules, deposit_mode: e.target.value })} className="field mt-1" disabled={!o.payments.connected}><option value="none">Não cobrar</option><option value="percent">Percentual</option><option value="full">Valor total</option></select></label>
            {rules.deposit_mode === 'percent' && <label className="text-sm font-semibold">Percentual (%)<input value={rules.deposit_bp} onChange={(e) => setRules({ ...rules, deposit_bp: e.target.value })} inputMode="decimal" className="field mt-1" /></label>}
          </div>
          {!o.payments.connected && <p className="text-xs text-neutral-500">Para cobrar sinal, ligue a sua conta do Mercado Pago em Pagamentos.</p>}
          <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={rules.queue_enabled} onChange={(e) => setRules({ ...rules, queue_enabled: e.target.checked })} />Usar fila de quem chegou (abre e fecha pelo painel)</label>
        </section>
      </div>
      {save.error && <ErrorNote error={save.error} />}
      <div className="sticky bottom-0 -mx-4 border-t border-line bg-bone/95 px-4 py-3 backdrop-blur"><button type="button" className="btn-brass" disabled={save.isPending} onClick={() => save.mutate()}>{save.isPending ? 'Salvando…' : save.isSuccess ? 'Salvo ✓' : 'Salvar vitrine'}</button></div>
    </div>
  )
}

export function PaymentsPage() {
  const o = usePanel()
  const connect = useMutation({ mutationFn: () => api<{ data: { url: string } }>(`/barbeiros/painel/${o.shop.id}/pagamentos/ligar`, { method: 'POST' }), onSuccess: (r) => window.location.assign(r.data.url) })
  return (
    <div className="max-w-2xl space-y-4">
      <h2 className="display text-3xl font-bold">Pagamentos online</h2>
      <p className="text-neutral-700">Com a sua conta do Mercado Pago ligada, você pode cobrar um sinal na hora do agendamento. O dinheiro cai direto na conta da barbearia; a plataforma não cobra taxa por enquanto.</p>
      <div className="card p-5">
        <p className="font-semibold">{o.payments.connected ? '✓ Conta do Mercado Pago ligada' : 'Conta do Mercado Pago não ligada'}</p>
        {!o.payments.platform_enabled && <p className="mt-2 text-sm text-neutral-600">O pagamento online ainda está sendo testado pela plataforma. Você já pode ligar a conta; o sinal passa a ser cobrado quando for liberado.</p>}
        {connect.error && <div className="mt-3"><ErrorNote error={connect.error} /></div>}
        <button type="button" className="btn-brass mt-4" disabled={connect.isPending} onClick={() => connect.mutate()}>{o.payments.connected ? 'Ligar de novo' : 'Ligar Mercado Pago'}</button>
      </div>
      <p className="text-xs text-neutral-500">A confirmação do pagamento vem do próprio Mercado Pago (nunca de print ou comprovante). Se o cliente cancelar no prazo ou a barbearia cancelar, o sinal é devolvido.</p>
    </div>
  )
}

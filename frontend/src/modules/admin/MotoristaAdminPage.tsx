import { useEffect, useMemo, useRef, useState, type FormEvent } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import maplibregl, { type GeoJSONSource, type Map as MlMap } from 'maplibre-gl'
import 'maplibre-gl/dist/maplibre-gl.css'
import { Check, ExternalLink, FileSearch, Plus, Power, X } from 'lucide-react'
import { api, API_URL } from '@/services/api'
import { ErrorState, Loading, PageHeader } from '@/components/States'
import { DF_CENTER, mapStyle } from '@/modules/maps/mapStyle'
import { ECOSYSTEM } from '@/ecosystem'
import { useAuthStore } from '@/stores/authStore'
import { useTab } from '@/modules/admin/useTab'

type Counts = Record<'pending' | 'approved' | 'online' | 'busy' | 'vehicles_pending' | 'docs_pending' | 'rides_today' | 'completed_today' | 'active_rides', number>
interface Row { id: number; display_name: string; status: string; is_online: boolean; email: string | null; city: string | null; rating: number; rides_done: number; updated_at: string }
interface Vehicle { id: number; kind_label: string; plate: string; make: string; model: string; color: string; year: number; seats: number; categories: string[]; status: string; review_note: string | null }
interface Doc { id: number; kind: string; vehicle_id: number | null; status: string; note: string | null; sent_at: string | null }
interface Driver {
  id: number; display_name: string; phone: string; status: string; review_note: string | null; email: string | null; google_name: string | null
  municipality: { name: string; uf: string } | null; vehicles: Vehicle[]; docs: Doc[]; tariffs: { category: string; base_cents: number; per_km_cents: number; per_min_cents: number; min_cents: number; active: boolean }[]
  rating: number; rides_done: number; rides_cancelled: number; accepts_cash: boolean; accepts_pix: boolean; accepts_card: boolean
}
interface RadarPt { id: number; name: string; lat: number; lng: number; busy: boolean; vehicle: { kind: string; plate: string; model: string; color: string; categories: string[] } | null; city: string | null; since: string | null }
interface Promo { id: number; kind: string; title: string; description: string | null; merchant_name: string; merchant_url: string | null; merchant_address: string | null; merchant_lat: number | null; merchant_lng: number | null; radius_m: number | null
  coupon_code: string | null; benefit: string | null; discount_percent: number | null; discount_cents: number | null; max_discount_cents: number | null; categories: string[] | null; municipality_id: number | null; uf: string | null
  starts_at: string | null; ends_at: string | null; max_uses: number | null; uses: number; per_user_limit: number; active: boolean; drivers: number }
interface RideRow { id: number; code: string; status: string; category_label: string; origin: { address: string }; dest: { address: string }; final_cents?: number; payment_label?: string; driver_name?: string; times: { created: string | null } }

const box = 'rounded-xl bg-white p-4 ring-1 ring-black/5 dark:bg-neutral-900'
const btn = 'inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-xs font-semibold'
const inp = 'w-full rounded-lg border border-neutral-300 px-2 py-1.5 text-sm dark:border-neutral-700 dark:bg-neutral-900'
const DOC: Record<string, string> = { cnh: 'CNH com EAR', crlv: 'CRLV', criminal: 'Antecedentes', selfie: 'Selfie com CNH' }
const CATS: Record<string, string> = { car: 'Carro', moto: 'Moto', delivery: 'Entrega', xl: 'Carro grande', freight: 'Frete' }
const STATUS: Record<string, string> = { draft: 'Rascunho', pending: 'Em análise', approved: 'Aprovado', rejected: 'Recusado', suspended: 'Suspenso' }
const brl = (c: number) => (c / 100).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' })
const dt = (iso: string | null) => (iso ? new Date(iso).toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short' }) : '—')

/** Abre o documento (disco privado) com o token; cada abertura fica no log de auditoria. */
async function openDoc(id: number) {
  const token = useAuthStore.getState().token
  const res = await fetch(`${API_URL}/admin/motorista/documentos/${id}`, { headers: token ? { Authorization: `Bearer ${token}` } : {} })
  if (!res.ok) { alert(res.status === 404 ? 'Arquivo já apagado após a conferência.' : 'Não foi possível abrir o arquivo.'); return }
  const url = URL.createObjectURL(await res.blob())
  window.open(url, '_blank', 'noopener')
  setTimeout(() => URL.revokeObjectURL(url), 60_000)
}

/** Painel → Motorista da Quebrada: aprovação de motoristas (documentos e veículos), radar ao vivo, corridas e promoções com lojistas. */
export function MotoristaAdminPage() {
  const [tab, setTab] = useTab<'fila' | 'radar' | 'corridas' | 'promocoes'>('fila', ['fila', 'radar', 'corridas', 'promocoes'])
  const ov = useQuery({ queryKey: ['admin-mdq'], queryFn: () => api<{ data: { counts: Counts; google: boolean } }>('/admin/motorista'), refetchInterval: 30_000 })
  const c = ov.data?.data.counts
  return (
    <div className="space-y-5">
      <PageHeader title="Motorista da Quebrada" subtitle="Corridas, mototáxi, entregas e fretes. Pagamento direto ao motorista (sem checkout nesta fase). Aprovar exige CNH com EAR, antecedentes, selfie e pelo menos um veículo com CRLV conferidos." />
      {ov.isLoading ? <Loading /> : ov.isError ? <ErrorState error={ov.error} /> : c && <>
        {!ov.data?.data.google && <p className="rounded-lg bg-amber-50 p-3 text-sm text-amber-900">Chave de servidor do Google Maps não configurada (superadmin: Admin → Chaves do Google): a busca de endereço fica desligada e as rotas/preços usam estimativa (linha reta × fator de via).</p>}
        <div className="grid grid-cols-3 gap-3 md:grid-cols-5 xl:grid-cols-9">
          {([['Cadastros p/ analisar', c.pending, true], ['Documentos pendentes', c.docs_pending, true], ['Veículos pendentes', c.vehicles_pending, true], ['Aprovados', c.approved, false], ['Disponíveis agora', c.online, false], ['Em corrida', c.busy, false], ['Corridas ativas', c.active_rides, false], ['Pedidos hoje', c.rides_today, false], ['Concluídas hoje', c.completed_today, false]] as [string, number, boolean][]).map(([l, v, alert]) => (
            <div key={l} className={`rounded-xl p-3 ring-1 ring-black/5 ${alert && v > 0 ? 'bg-amber-50 dark:bg-amber-950' : 'bg-white dark:bg-neutral-900'}`}><p className="text-xs font-semibold text-neutral-500">{l}</p><p className="text-2xl font-black tabular-nums">{v.toLocaleString('pt-BR')}</p></div>
          ))}
        </div>
      </>}
      <div className="flex flex-wrap gap-2">
        {([['fila', 'Motoristas'], ['radar', 'Radar ao vivo'], ['corridas', 'Corridas'], ['promocoes', 'Promoções com lojistas']] as const).map(([k, l]) => <button key={k} onClick={() => setTab(k)} className={`rounded-full px-3 py-1.5 text-sm font-semibold ${tab === k ? 'bg-neutral-900 text-white' : 'bg-white ring-1 ring-black/10'}`}>{l}</button>)}
        <a href={ECOSYSTEM.motorista.url} target="_blank" rel="noreferrer" className="ml-auto inline-flex items-center gap-1 text-sm font-semibold text-blue-700 hover:underline">Abrir o site <ExternalLink size={12} /></a>
      </div>
      {tab === 'fila' && <Drivers />}
      {tab === 'radar' && <RadarMap />}
      {tab === 'corridas' && <Rides />}
      {tab === 'promocoes' && <Promos />}
    </div>
  )
}

function Drivers() {
  const [status, setStatus] = useState('pending')
  const [q, setQ] = useState('')
  const [open, setOpen] = useState<number | null>(null)
  const list = useQuery({ queryKey: ['admin-mdq-drivers', status, q], queryFn: () => api<{ data: Row[]; meta: { total: number } }>(`/admin/motorista/motoristas?status=${status}&q=${encodeURIComponent(q)}`) })
  return (
    <div className="grid gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.3fr)]">
      <section className={box}>
        <div className="mb-3 flex flex-wrap gap-2">
          <select value={status} onChange={(e) => setStatus(e.target.value)} className={`${inp} w-auto`}><option value="">Todos</option>{Object.entries(STATUS).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select>
          <input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Nome ou placa" className={`${inp} flex-1`} />
        </div>
        {list.isLoading ? <Loading /> : list.isError ? <ErrorState error={list.error} /> : !list.data?.data.length ? <p className="text-sm text-neutral-500">Ninguém nesta fila.</p> : (
          <ul className="divide-y divide-neutral-100 dark:divide-neutral-800">{list.data.data.map((r) => (
            <li key={r.id}><button onClick={() => setOpen(r.id)} className={`flex w-full items-center gap-3 py-2 text-left text-sm ${open === r.id ? 'font-bold' : ''}`}>
              <span className={`size-2 rounded-full ${r.is_online ? 'bg-green-600' : 'bg-neutral-300'}`} aria-hidden />
              <span className="min-w-0 flex-1"><span className="block truncate">{r.display_name}</span><span className="block truncate text-xs font-normal text-neutral-500">{r.city ?? '—'} · {r.email}</span></span>
              <span className="text-xs text-neutral-500">{STATUS[r.status] ?? r.status}</span>
            </button></li>
          ))}</ul>
        )}
      </section>
      {open ? <DriverDetail id={open} /> : <section className={`${box} text-sm text-neutral-500`}>Escolha um motorista para conferir.</section>}
    </div>
  )
}

function DriverDetail({ id }: { id: number }) {
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['admin-mdq-driver', id], queryFn: () => api<{ data: Driver }>(`/admin/motorista/motoristas/${id}`) })
  const [note, setNote] = useState('')
  const refresh = () => { void qc.invalidateQueries({ queryKey: ['admin-mdq-driver', id] }); void qc.invalidateQueries({ queryKey: ['admin-mdq-drivers'] }); void qc.invalidateQueries({ queryKey: ['admin-mdq'] }) }
  const doc = useMutation({ mutationFn: ({ id: docId, approve }: { id: number; approve: boolean }) => api(`/admin/motorista/documentos/${docId}`, { method: 'POST', body: { approve, note: approve ? null : note || null } }), onSuccess: refresh })
  const veh = useMutation({ mutationFn: ({ id: vId, approve }: { id: number; approve: boolean }) => api(`/admin/motorista/veiculos/${vId}`, { method: 'POST', body: { approve, note: approve ? null : note || null } }), onSuccess: refresh })
  const decide = useMutation({ mutationFn: (status: string) => api(`/admin/motorista/motoristas/${id}/decidir`, { method: 'POST', body: { status, note: note || null } }), onSuccess: refresh })
  const d = q.data?.data
  if (q.isLoading) return <section className={box}><Loading /></section>
  if (!d) return <section className={box}><ErrorState error={q.error} /></section>
  const err = doc.error ?? veh.error ?? decide.error
  const docRow = (x: Doc) => (
    <li key={x.id} className="flex flex-wrap items-center gap-2 py-1.5 text-sm">
      <span className="flex-1">{DOC[x.kind] ?? x.kind}{x.vehicle_id && ` (${d.vehicles.find((v) => v.id === x.vehicle_id)?.plate ?? 'veículo'})`} · <b>{STATUS[x.status] ?? x.status}</b>{x.note && <span className="text-red-700"> — {x.note}</span>}</span>
      <button onClick={() => void openDoc(x.id)} className={`${btn} border border-neutral-300`}><FileSearch size={13} /> Ver</button>
      {x.status === 'pending' && <><button onClick={() => doc.mutate({ id: x.id, approve: true })} className={`${btn} bg-green-700 text-white`}><Check size={13} /></button><button onClick={() => doc.mutate({ id: x.id, approve: false })} className={`${btn} border border-red-300 text-red-700`}><X size={13} /></button></>}
    </li>
  )
  return (
    <section className={`${box} space-y-4`}>
      <div><h2 className="text-lg font-black">{d.display_name}</h2>
        <p className="text-sm text-neutral-600">{d.google_name} · {d.email} · {d.phone} · {d.municipality ? `${d.municipality.name}/${d.municipality.uf}` : '—'}</p>
        <p className="text-sm">Situação: <b>{STATUS[d.status] ?? d.status}</b> · nota {d.rating.toFixed(1)} · {d.rides_done} corridas · {d.rides_cancelled} canceladas</p>
        <p className="text-xs text-neutral-500">Recebe: {[d.accepts_cash && 'dinheiro', d.accepts_pix && 'Pix', d.accepts_card && 'maquininha'].filter(Boolean).join(', ') || '—'}</p></div>
      <div><h3 className="text-sm font-bold">Documentos</h3><ul className="divide-y divide-neutral-100 dark:divide-neutral-800">{d.docs.map(docRow)}</ul>{!d.docs.length && <p className="text-sm text-neutral-500">Nenhum enviado.</p>}</div>
      <div><h3 className="text-sm font-bold">Veículos</h3>
        <ul className="divide-y divide-neutral-100 dark:divide-neutral-800">{d.vehicles.map((v) => (
          <li key={v.id} className="flex flex-wrap items-center gap-2 py-1.5 text-sm">
            <span className="rounded border-2 border-neutral-900 px-1.5 font-mono font-black">{v.plate}</span>
            <span className="flex-1">{v.kind_label} · {v.make} {v.model} {v.year} · {v.color} · {v.seats} lug. · {v.categories.map((k) => CATS[k] ?? k).join(', ')} · <b>{STATUS[v.status] ?? v.status}</b></span>
            {v.status !== 'approved' && <button onClick={() => veh.mutate({ id: v.id, approve: true })} className={`${btn} bg-green-700 text-white`}><Check size={13} /> Aprovar</button>}
            {v.status !== 'rejected' && <button onClick={() => veh.mutate({ id: v.id, approve: false })} className={`${btn} border border-red-300 text-red-700`}><X size={13} /></button>}
          </li>
        ))}</ul></div>
      {!!d.tariffs.length && <div><h3 className="text-sm font-bold">Tabela de preços (definida pelo motorista)</h3>
        <ul className="text-xs text-neutral-600">{d.tariffs.map((t) => <li key={t.category}>{CATS[t.category] ?? t.category}: bandeirada {brl(t.base_cents)} + {brl(t.per_km_cents)}/km + {brl(t.per_min_cents)}/min · mínima {brl(t.min_cents)}{!t.active && ' (pausada)'}</li>)}</ul></div>}
      <div className="space-y-2 border-t border-neutral-100 pt-3 dark:border-neutral-800">
        <input value={note} onChange={(e) => setNote(e.target.value)} maxLength={300} placeholder="Recado ao motorista (obrigatório para recusar ou suspender)" className={inp} />
        <div className="flex flex-wrap gap-2">
          <button onClick={() => decide.mutate('approved')} className={`${btn} bg-green-700 text-white`}><Check size={14} /> Aprovar cadastro</button>
          <button onClick={() => decide.mutate('rejected')} className={`${btn} border border-red-300 text-red-700`}><X size={14} /> Recusar</button>
          {d.status === 'approved' && <button onClick={() => decide.mutate('suspended')} className={`${btn} bg-red-700 text-white`}><Power size={14} /> Suspender</button>}
        </div>
        {!!err && <ErrorState error={err} />}
        <p className="text-xs text-neutral-500">Ao aprovar, antecedentes e selfie conferidos são apagados do disco (fica só o resultado).</p>
      </div>
    </section>
  )
}

function RadarMap() {
  const box2 = useRef<HTMLDivElement>(null)
  const map = useRef<MlMap | null>(null)
  const q = useQuery({ queryKey: ['admin-mdq-radar'], queryFn: () => api<{ data: RadarPt[] }>('/admin/motorista/radar'), refetchInterval: 15_000 })
  const pts = useMemo(() => q.data?.data ?? [], [q.data])
  useEffect(() => {
    if (!box2.current) return
    const m = new maplibregl.Map({ container: box2.current, style: mapStyle(), center: DF_CENTER, zoom: 10 })
    m.addControl(new maplibregl.NavigationControl({ showCompass: false }))
    m.on('load', () => {
      m.addSource('drv', { type: 'geojson', data: { type: 'FeatureCollection', features: [] } })
      m.addLayer({ id: 'drv', type: 'circle', source: 'drv', paint: { 'circle-radius': 7, 'circle-color': ['case', ['get', 'busy'], '#eab308', '#16a34a'], 'circle-stroke-color': '#fff', 'circle-stroke-width': 2 } })
      m.on('click', 'drv', (e) => { const p = e.features?.[0]?.properties; if (p) new maplibregl.Popup().setLngLat(e.lngLat).setText(`${p.name} · ${p.plate} · ${p.busy ? 'em corrida' : 'disponível'}`).addTo(m) })
    })
    map.current = m
    return () => { m.remove(); map.current = null }
  }, [])
  useEffect(() => {
    const m = map.current
    if (!m) return
    const apply = () => (m.getSource('drv') as GeoJSONSource | undefined)?.setData({ type: 'FeatureCollection', features: pts.map((p) => ({ type: 'Feature', properties: { name: p.name, plate: p.vehicle?.plate ?? '', busy: p.busy }, geometry: { type: 'Point', coordinates: [p.lng, p.lat] } })) })
    if (m.isStyleLoaded() && m.getSource('drv')) apply(); else m.once('idle', apply)
  }, [pts])
  return (
    <div className="grid gap-4 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
      <div ref={box2} className="h-[60vh] overflow-hidden rounded-xl ring-1 ring-black/5" role="region" aria-label="Radar de motoristas" />
      <section className={`${box} max-h-[60vh] overflow-y-auto`}>
        <h2 className="mb-2 font-bold">{pts.length} disponíveis <span className="text-xs font-normal text-neutral-500">(verde livre · amarelo em corrida)</span></h2>
        <ul className="space-y-1 text-sm">{pts.map((p) => <li key={p.id}><b>{p.name}</b> · {p.vehicle?.plate} {p.vehicle?.model} · {p.city} · desde {dt(p.since)}{p.busy && ' · em corrida'}</li>)}</ul>
        <p className="mt-3 text-xs text-neutral-500">Posição exata visível só para a equipe; cada abertura do radar fica registrada na auditoria.</p>
      </section>
    </div>
  )
}

function Rides() {
  const [status, setStatus] = useState('active')
  const [code, setCode] = useState('')
  const q = useQuery({ queryKey: ['admin-mdq-rides', status, code], queryFn: () => api<{ data: RideRow[] }>(`/admin/motorista/corridas?status=${status}&code=${encodeURIComponent(code)}`), refetchInterval: 20_000 })
  return (
    <section className={box}>
      <div className="mb-3 flex flex-wrap gap-2">
        <select value={status} onChange={(e) => setStatus(e.target.value)} className={`${inp} w-auto`}>{[['active', 'Em andamento'], ['', 'Todas'], ['completed', 'Concluídas'], ['cancelled', 'Canceladas'], ['expired', 'Sem resposta']].map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select>
        <input value={code} onChange={(e) => setCode(e.target.value.toUpperCase())} placeholder="Código da corrida" maxLength={12} className={`${inp} w-40 font-mono`} />
      </div>
      {q.isLoading ? <Loading /> : !q.data?.data.length ? <p className="text-sm text-neutral-500">Nenhuma corrida.</p> : (
        <table className="w-full text-left text-sm"><thead><tr className="text-xs text-neutral-500"><th>Código</th><th>Quando</th><th>Tipo</th><th>Motorista</th><th>Trajeto</th><th>Situação</th><th className="text-right">Valor</th></tr></thead>
          <tbody>{q.data.data.map((r) => <tr key={r.id} className="border-t border-neutral-100 dark:border-neutral-800"><td className="font-mono">{r.code}</td><td>{dt(r.times.created)}</td><td>{r.category_label}</td><td>{r.driver_name}</td><td className="max-w-xs truncate">{r.origin.address} → {r.dest.address}</td><td>{r.status}</td><td className="text-right tabular-nums">{r.final_cents != null ? brl(r.final_cents) : ''}</td></tr>)}</tbody></table>
      )}
    </section>
  )
}

const EMPTY: Partial<Promo> = { kind: 'store_coupon', title: '', merchant_name: '', merchant_url: '', benefit: '', per_user_limit: 1, active: true }
function Promos() {
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['admin-mdq-promos'], queryFn: () => api<{ data: Promo[] }>('/admin/motorista/promocoes') })
  const [edit, setEdit] = useState<Partial<Promo> | null>(null)
  const refresh = () => void qc.invalidateQueries({ queryKey: ['admin-mdq-promos'] })
  const save = useMutation({
    mutationFn: (p: Partial<Promo>) => {
      const body = { ...p, merchant_url: p.merchant_url || null, coupon_code: p.coupon_code || null, benefit: p.benefit || null, description: p.description || null, merchant_address: p.merchant_address || null, uf: p.uf || null,
        starts_at: p.starts_at || null, ends_at: p.ends_at || null, categories: p.categories?.length ? p.categories : null }
      return api(p.id ? `/admin/motorista/promocoes/${p.id}` : '/admin/motorista/promocoes', { method: p.id ? 'PUT' : 'POST', body })
    },
    onSuccess: () => { setEdit(null); refresh() },
  })
  const off = useMutation({ mutationFn: (id: number) => api(`/admin/motorista/promocoes/${id}`, { method: 'DELETE' }), onSuccess: refresh })
  const f = edit
  const set = (k: keyof Promo, v: unknown) => setEdit({ ...f!, [k]: v })
  const num = (v: string) => (v === '' ? null : Number(v))
  return (
    <section className={`${box} space-y-4`}>
      <div className="flex items-center justify-between"><h2 className="font-bold">Promoções com lojistas da quebrada</h2><button onClick={() => setEdit(EMPTY)} className={`${btn} bg-neutral-900 text-white`}><Plus size={14} /> Nova promoção</button></div>
      <p className="text-xs text-neutral-500"><b>Cupom da loja:</b> benefício da loja liberado ao passageiro quando a corrida termina (pode exigir terminar perto da loja). <b>Desconto na corrida:</b> só vale com motoristas que aderirem no painel deles — eles bancam o desconto. As lojas são ligadas por link; o projeto {ECOSYSTEM.lojas.name} não é alterado.</p>
      {f && (
        <form onSubmit={(e: FormEvent) => { e.preventDefault(); save.mutate(f) }} className="grid gap-2 rounded-xl bg-neutral-50 p-3 sm:grid-cols-2 dark:bg-neutral-800">
          <label className="text-xs font-semibold">Tipo<select value={f.kind} onChange={(e) => set('kind', e.target.value)} className={inp}><option value="store_coupon">Cupom da loja</option><option value="ride_discount">Desconto na corrida (motorista adere)</option></select></label>
          <label className="text-xs font-semibold">Título<input value={f.title ?? ''} onChange={(e) => set('title', e.target.value)} required maxLength={120} className={inp} /></label>
          <label className="text-xs font-semibold">Loja<input value={f.merchant_name ?? ''} onChange={(e) => set('merchant_name', e.target.value)} required maxLength={120} className={inp} /></label>
          <label className="text-xs font-semibold">Link da loja (https)<input value={f.merchant_url ?? ''} onChange={(e) => set('merchant_url', e.target.value)} type="url" placeholder={`${ECOSYSTEM.lojas.url}/…`} className={inp} /></label>
          <label className="text-xs font-semibold sm:col-span-2">Descrição<input value={f.description ?? ''} onChange={(e) => set('description', e.target.value)} maxLength={600} className={inp} /></label>
          {f.kind === 'store_coupon' ? <>
            <label className="text-xs font-semibold">Benefício<input value={f.benefit ?? ''} onChange={(e) => set('benefit', e.target.value)} required maxLength={160} placeholder="10% em qualquer compra" className={inp} /></label>
            <label className="text-xs font-semibold">Código fixo (vazio = um código por passageiro)<input value={f.coupon_code ?? ''} onChange={(e) => set('coupon_code', e.target.value.toUpperCase())} maxLength={30} className={`${inp} font-mono`} /></label>
            <label className="text-xs font-semibold">Endereço da loja<input value={f.merchant_address ?? ''} onChange={(e) => set('merchant_address', e.target.value)} maxLength={200} className={inp} /></label>
            <div className="grid grid-cols-3 gap-2">
              <label className="text-xs font-semibold">Lat<input value={f.merchant_lat ?? ''} onChange={(e) => set('merchant_lat', num(e.target.value))} inputMode="decimal" className={inp} /></label>
              <label className="text-xs font-semibold">Lng<input value={f.merchant_lng ?? ''} onChange={(e) => set('merchant_lng', num(e.target.value))} inputMode="decimal" className={inp} /></label>
              <label className="text-xs font-semibold">Raio (m)<input value={f.radius_m ?? ''} onChange={(e) => set('radius_m', num(e.target.value))} inputMode="numeric" className={inp} /></label>
            </div>
          </> : <>
            <label className="text-xs font-semibold">Desconto %<input value={f.discount_percent ?? ''} onChange={(e) => set('discount_percent', num(e.target.value))} inputMode="numeric" className={inp} /></label>
            <label className="text-xs font-semibold">ou desconto fixo (centavos)<input value={f.discount_cents ?? ''} onChange={(e) => set('discount_cents', num(e.target.value))} inputMode="numeric" className={inp} /></label>
            <label className="text-xs font-semibold">Teto do desconto (centavos)<input value={f.max_discount_cents ?? ''} onChange={(e) => set('max_discount_cents', num(e.target.value))} inputMode="numeric" className={inp} /></label>
          </>}
          <fieldset className="text-xs font-semibold sm:col-span-2">Categorias (nenhuma = todas)
            <div className="mt-1 flex flex-wrap gap-2">{Object.entries(CATS).map(([k, l]) => { const on = f.categories?.includes(k) ?? false; return <label key={k} className="flex items-center gap-1 font-normal"><input type="checkbox" checked={on} onChange={() => set('categories', on ? (f.categories ?? []).filter((x) => x !== k) : [...(f.categories ?? []), k])} /> {l}</label> })}</div></fieldset>
          <label className="text-xs font-semibold">UF (vazio = todas)<input value={f.uf ?? ''} onChange={(e) => set('uf', e.target.value.toUpperCase().slice(0, 2))} maxLength={2} className={inp} /></label>
          <label className="text-xs font-semibold">ID IBGE interno da cidade (opcional)<input value={f.municipality_id ?? ''} onChange={(e) => set('municipality_id', num(e.target.value))} inputMode="numeric" className={inp} /></label>
          <label className="text-xs font-semibold">Início<input type="datetime-local" value={f.starts_at?.slice(0, 16) ?? ''} onChange={(e) => set('starts_at', e.target.value || null)} className={inp} /></label>
          <label className="text-xs font-semibold">Fim<input type="datetime-local" value={f.ends_at?.slice(0, 16) ?? ''} onChange={(e) => set('ends_at', e.target.value || null)} className={inp} /></label>
          <label className="text-xs font-semibold">Usos no total (vazio = sem limite)<input value={f.max_uses ?? ''} onChange={(e) => set('max_uses', num(e.target.value))} inputMode="numeric" className={inp} /></label>
          <label className="text-xs font-semibold">Usos por passageiro<input value={f.per_user_limit ?? 1} onChange={(e) => set('per_user_limit', num(e.target.value) ?? 1)} inputMode="numeric" className={inp} /></label>
          <label className="flex items-center gap-2 text-xs font-semibold"><input type="checkbox" checked={f.active ?? true} onChange={(e) => set('active', e.target.checked)} /> Ativa</label>
          <div className="flex gap-2 sm:col-span-2"><button type="button" onClick={() => setEdit(null)} className={`${btn} border border-neutral-300`}>Cancelar</button><button disabled={save.isPending} className={`${btn} bg-neutral-900 text-white`}>Salvar</button></div>
          {save.error && <div className="sm:col-span-2"><ErrorState error={save.error} /></div>}
        </form>
      )}
      {q.isLoading ? <Loading /> : !q.data?.data.length ? <p className="text-sm text-neutral-500">Nenhuma promoção.</p> : (
        <ul className="divide-y divide-neutral-100 dark:divide-neutral-800">{q.data.data.map((p) => (
          <li key={p.id} className="flex flex-wrap items-center gap-2 py-2 text-sm">
            <span className="flex-1"><b>{p.title}</b> · {p.merchant_name} · {p.kind === 'store_coupon' ? `cupom: ${p.benefit}` : `desconto ${p.discount_percent ? `${p.discount_percent}%` : brl(p.discount_cents ?? 0)} · ${p.drivers} motorista(s)`} · {p.uses}{p.max_uses ? `/${p.max_uses}` : ''} usos{!p.active && ' · desligada'}</span>
            <button onClick={() => setEdit(p)} className={`${btn} border border-neutral-300`}>Editar</button>
            {p.active && <button onClick={() => off.mutate(p.id)} className={`${btn} border border-red-300 text-red-700`}>Desligar</button>}
          </li>
        ))}</ul>
      )}
    </section>
  )
}

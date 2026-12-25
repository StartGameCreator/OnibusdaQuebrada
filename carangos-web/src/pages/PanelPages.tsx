import { useEffect, useMemo, useState, type FormEvent, type ReactNode } from 'react'
import { Link, NavLink, useNavigate, useParams } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { BadgeCheck, CheckCircle2, Eye, Inbox, LocateFixed, Pause, Pencil, Plus, RefreshCw, Send, Trash2 } from 'lucide-react'
import { api } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { PhotoUploader } from '@/components/PhotoUploader'
import { PinPicker } from '@/components/PinPicker'
import { ListingStatusNote } from '@/components/ListingStatusNote'
import { FipeLine } from '@/components/FipeLine'
import { FipePicker, type FipeType } from '@/components/FipePicker'
import { FipeSummary, useVehicle, VehicleFields } from '@/components/VehicleFields'
import { fipeDiff, fipeDiffText } from '@/fipe'
import { brl, km, parseMoney, useCatalog, years } from '@/lib'
import { maskDoc, validCnpj, validCpf } from '@/doc'
import { ECOSYSTEM } from '@/ecosystem'
import { LoginPage } from './InfoPages'
import type { Lead, Mine, MyAdvertiser, Status, VehicleType } from '@/types'

export const STATUS: Record<Status, [string, string]> = {
  draft: ['Rascunho', 'bg-neutral-200'], review: ['Em análise', 'bg-amber-200'], published: ['No ar', 'bg-[#0aac23] text-white'], rejected: ['Recusado', 'bg-red-200'],
  paused: ['Pausado', 'bg-neutral-200'], sold: ['Vendido', 'bg-ink text-paper'], expired: ['Expirado', 'bg-neutral-300'],
}
const useAdvertiser = () => useQuery({ queryKey: ['advertiser'], queryFn: () => api<{ data: MyAdvertiser | null; meta: { unread_leads: number } }>('/carangos/me/advertiser') })

/** Exige login e cadastro de anunciante (maior de 18 anos). */
function Gate({ children }: { children: ReactNode }) {
  const token = useAuthStore((s) => s.token)
  const a = useAdvertiser()
  if (!token) return <LoginPage />
  if (a.isLoading) return <p className="p-10 text-center text-neutral-500">Carregando…</p>
  if (!a.data?.data) return <AdvertiserForm />
  if (a.data.data.suspended) return <p className="mx-auto max-w-lg p-10 text-center">Sua conta de anunciante no Carangos foi suspensa pela moderação.</p>
  return <>{children}</>
}

function Shell({ title, children, action }: { title: string; children: ReactNode; action?: ReactNode }) {
  const a = useAdvertiser()
  const tab = ({ isActive }: { isActive: boolean }) => `chip ${isActive ? 'chip-active' : ''}`
  return (
    <div className="mx-auto max-w-5xl px-3 py-6 sm:px-4">
      <div className="mb-3 flex flex-wrap items-center gap-3"><h1 className="mr-auto text-3xl font-black">{title}</h1>{action}</div>
      <nav aria-label="Painel" className="mb-5 flex flex-wrap gap-2">
        <NavLink to="/painel" end className={tab}>Meus veículos</NavLink>
        <NavLink to="/painel/contatos" className={tab}>Contatos{a.data?.meta.unread_leads ? ` (${a.data.meta.unread_leads})` : ''}</NavLink>
        <NavLink to="/painel/cadastro" className={tab}>Meu cadastro</NavLink>
        <NavLink to="/painel/eventos" className={tab}>Meus eventos</NavLink>
      </nav>
      {a.data?.data?.pending_verification && <p className="mb-4 rounded-xl bg-amber-100 p-3 text-sm text-amber-950">CNPJ em conferência pela moderação. Enquanto isso, a loja anuncia como particular (até 5 veículos, sem 0 km e sem página da revenda).</p>}
      {children}
    </div>
  )
}

export function AdvertiserForm({ edit = false }: { edit?: boolean }) {
  const c = useCatalog()
  const me = useAuthStore((s) => s.me)
  const cur = useAdvertiser().data?.data
  const qc = useQueryClient()
  const [f, setF] = useState({ kind: 'private', display_name: me?.name ?? '', cnpj: '', phone: '', whatsapp: true, address: '', hours: '', maps_url: '', cpf: '', municipality_id: '', adult: false, accept_terms: false })
  useEffect(() => { if (cur) setF((s) => ({ ...s, kind: cur.kind, display_name: cur.name, cnpj: cur.cnpj ?? '', phone: cur.phone ?? '', whatsapp: cur.whatsapp || !cur.phone, address: cur.address ?? '', hours: cur.hours ?? '', maps_url: cur.maps_url ?? '', municipality_id: cur.municipality_id ? String(cur.municipality_id) : '' })) }, [cur])
  const save = useMutation({ mutationFn: () => api('/carangos/me/advertiser', { method: 'PUT', body: { ...f, cnpj: f.kind === 'dealer' ? f.cnpj : null, phone: f.phone || null, address: f.address || null, hours: f.hours || null, maps_url: f.kind === 'dealer' ? f.maps_url || null : null, cpf: f.kind === 'private' && f.cpf ? f.cpf : null, municipality_id: f.municipality_id ? Number(f.municipality_id) : null } }), onSuccess: () => void qc.invalidateQueries({ queryKey: ['advertiser'] }) })
  const dealer = f.kind === 'dealer'
  const cnpjBad = dealer && f.cnpj.replace(/\D/g, '').length === 14 && !validCnpj(f.cnpj)
  const cpfBad = !dealer && f.cpf.replace(/\D/g, '').length === 11 && !validCpf(f.cpf)
  const submit = (e: FormEvent) => { e.preventDefault(); if (!cnpjBad && !cpfBad) save.mutate() }
  return (
    <form onSubmit={submit} className={`mx-auto max-w-lg space-y-4 ${edit ? '' : 'px-4 py-10'}`}>
      {!edit && <><h1 className="text-3xl font-black">Cadastro de anunciante</h1><p className="text-neutral-600">É rapidinho. Seu telefone nunca aparece na página: o comprador clica e o WhatsApp abre com a mensagem pronta.</p></>}
      <div className="grid grid-cols-2 gap-2">{c && Object.entries(c.advertiser_kinds).map(([k, v]) => <button type="button" key={k} onClick={() => setF({ ...f, kind: k })} aria-pressed={f.kind === k} className={`rounded-xl border-2 p-3 text-left ${f.kind === k ? 'border-ink bg-brand' : 'border-transparent bg-white'}`}><b className="block">{v}</b><span className="text-xs">{k === 'dealer' ? 'Loja com CNPJ: estoque grande, 0 km e página própria' : 'Pessoa física, até 5 veículos'}</span></button>)}</div>
      <label className="block text-sm font-semibold">{dealer ? 'Nome da loja' : 'Nome que aparece'}<input required minLength={2} maxLength={80} value={f.display_name} onChange={(e) => setF({ ...f, display_name: e.target.value })} className="field mt-1" /></label>
      {dealer && <label className="block text-sm font-semibold">CNPJ<input required inputMode="numeric" maxLength={18} value={f.cnpj} onChange={(e) => setF({ ...f, cnpj: maskDoc(e.target.value, 'cnpj') })} placeholder="00.000.000/0000-00" aria-invalid={cnpjBad} className="field mt-1" />
        {cnpjBad ? <span role="alert" className="text-xs font-normal text-red-700">CNPJ inválido. Confira os números.</span> : <span className="text-xs font-normal text-neutral-500">A moderação confere antes de liberar o selo de revenda.</span>}</label>}
      {!dealer && <label className="block text-sm font-semibold">CPF<input required={!cur?.cpf_masked} inputMode="numeric" maxLength={14} value={f.cpf} onChange={(e) => setF({ ...f, cpf: maskDoc(e.target.value, 'cpf') })} placeholder={cur?.cpf_masked ? `${cur.cpf_masked} (já cadastrado)` : '000.000.000-00'} aria-invalid={cpfBad} className="field mt-1" />
        {cpfBad ? <span role="alert" className="text-xs font-normal text-red-700">CPF inválido. Confira os números.</span> : <span className="text-xs font-normal text-neutral-500">Não aparece no anúncio. Fica guardado com criptografia e ajuda a evitar golpes.{cur?.cpf_masked && ' Deixe em branco para manter o atual.'}</span>}</label>}
      <label className="block text-sm font-semibold">WhatsApp / celular<input inputMode="tel" value={f.phone} onChange={(e) => setF({ ...f, phone: e.target.value })} placeholder="(61) 9 9999-9999" className="field mt-1" /></label>
      <label className="flex items-center gap-2 text-sm"><input type="checkbox" className="size-4 accent-ink" checked={f.whatsapp} onChange={(e) => setF({ ...f, whatsapp: e.target.checked })} /> Receber contatos pelo WhatsApp</label>
      <label className="block text-sm font-semibold">Cidade<select value={f.municipality_id} onChange={(e) => setF({ ...f, municipality_id: e.target.value })} className="field mt-1"><option value="">Escolha</option>{c?.municipalities.map((m) => <option key={m.id} value={m.id}>{m.name} - {m.uf}</option>)}</select></label>
      {dealer && <label className="block text-sm font-semibold">Endereço da loja (público)<input maxLength={160} value={f.address} onChange={(e) => setF({ ...f, address: e.target.value })} className="field mt-1" /></label>}
      {dealer && <label className="block text-sm font-semibold">Link do Google Meu Negócio<input type="url" inputMode="url" maxLength={300} value={f.maps_url} onChange={(e) => setF({ ...f, maps_url: e.target.value.trim() })} placeholder="https://maps.app.goo.gl/…" className="field mt-1" /><span className="text-xs font-normal text-neutral-500">No Google Maps, abra a sua loja, toque em Compartilhar e copie o link. Ele vira o mapa e o botão “Como chegar” nos seus anúncios.</span></label>}
      {dealer && <label className="block text-sm font-semibold">Horário<input maxLength={120} value={f.hours} onChange={(e) => setF({ ...f, hours: e.target.value })} placeholder="Seg a sex 8h–18h, sáb 8h–13h" className="field mt-1" /></label>}
      {!cur && <>
        <label className="flex items-start gap-2 text-sm"><input type="checkbox" required checked={f.adult} onChange={(e) => setF({ ...f, adult: e.target.checked })} className="mt-0.5 size-4 accent-ink" /> Tenho 18 anos ou mais.</label>
        <label className="flex items-start gap-2 text-sm"><input type="checkbox" required checked={f.accept_terms} onChange={(e) => setF({ ...f, accept_terms: e.target.checked })} className="mt-0.5 size-4 accent-ink" /> Li as <Link to="/regras" className="underline">regras para anunciar</Link>. Esconder leilão, sinistro ou débito, ou anunciar veículo irregular, leva à suspensão.</label>
      </>}
      {save.error && <p role="alert" className="rounded bg-red-50 p-2 text-sm text-red-800">{(save.error as Error).message}</p>}
      {save.isSuccess && edit && <p className="rounded bg-[#0aac23]/10 p-2 text-sm font-semibold">Cadastro salvo.</p>}
      <button className="btn-dark w-full" disabled={save.isPending}>{cur ? 'Salvar' : 'Continuar'}</button>
    </form>
  )
}

export function AdvertiserPage() {
  useEffect(() => { document.title = 'Meu cadastro | Carangos da Quebrada' }, [])
  return <Gate><Shell title="Meu cadastro"><AdvertiserForm edit /></Shell></Gate>
}

export function PanelPage() {
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['cmine'], queryFn: () => api<{ data: Mine[] }>('/carangos/me/listings') })
  const act = useMutation({ mutationFn: ({ id, a }: { id: number; a: string }) => api(`/carangos/me/listings/${id}/${a}`, { method: 'POST' }), onSuccess: () => void qc.invalidateQueries({ queryKey: ['cmine'] }) })
  const del = useMutation({ mutationFn: (id: number) => api(`/carangos/me/listings/${id}`, { method: 'DELETE' }), onSuccess: () => void qc.invalidateQueries({ queryKey: ['cmine'] }) })
  useEffect(() => { document.title = 'Meus veículos | Carangos da Quebrada' }, [])
  const err = (act.error || del.error) as Error | null
  return (
    <Gate>
      <Shell title="Meus veículos" action={<Link to="/vender" className="btn-primary"><Plus size={18} /> Anunciar</Link>}>
        {err && <p role="alert" className="mb-3 rounded bg-red-50 p-2 text-sm text-red-800">{err.message}</p>}
        {(q.data?.data.length ?? 0) === 0 && !q.isLoading && <div className="rounded-3xl bg-white p-10 text-center"><p className="text-lg font-bold">Nenhum veículo anunciado ainda.</p><Link to="/vender" className="btn-dark mt-4">Anunciar grátis</Link></div>}
        <ul className="space-y-3">
          {q.data?.data.map((l) => (
            <li key={l.id} className="flex flex-wrap items-center gap-4 rounded-2xl bg-white p-3 ring-1 ring-black/5">
              <div className="h-20 w-28 shrink-0 overflow-hidden rounded-xl bg-mist">{l.cover?.thumb && <img src={l.cover.thumb} alt="" className="size-full object-cover" />}</div>
              <div className="min-w-0 flex-1">
                <p className="flex flex-wrap items-center gap-2"><span className={`rounded px-2 py-0.5 text-xs font-bold ${STATUS[l.status][1]}`}>{STATUS[l.status][0]}</span><b className="truncate">{l.title}</b></p>
                <p className="text-sm">{brl(l.price_cents)} · {years(l)} · {km(l.km)}</p>
                <FipeLine c={l} className="mt-1" />
                <p className="flex flex-wrap gap-3 text-xs text-neutral-500"><span className="flex items-center gap-1"><Eye size={12} />{l.views}</span><span className="flex items-center gap-1"><Inbox size={12} />{l.leads_count}{l.unread_leads > 0 && <b className="text-ink"> ({l.unread_leads} novo)</b>}</span>{l.expires_at && l.status === 'published' && <span>Vence {new Date(l.expires_at).toLocaleDateString('pt-BR')}</span>}{l.featured_until && new Date(l.featured_until) > new Date() && <span className="font-bold text-ink">Destaque até {new Date(l.featured_until).toLocaleDateString('pt-BR')}</span>}</p>
              </div>
              <div className="w-full space-y-2 empty:hidden sm:order-last"><ListingStatusNote l={l} /></div>
              <div className="flex w-full flex-wrap gap-1 sm:w-auto">
                {l.status !== 'sold' && <Link to={`/vender/${l.id}`} className="btn-ghost min-h-10 border border-neutral-300 px-3 text-sm"><Pencil size={16} /> Editar</Link>}
                {['draft', 'paused', 'expired', 'rejected'].includes(l.status) && <button onClick={() => act.mutate({ id: l.id, a: 'publish' })} className="btn-primary min-h-10 px-3 text-sm"><Send size={16} /> Publicar</button>}
                {l.status === 'published' && <button onClick={() => act.mutate({ id: l.id, a: 'renew' })} title="Renovar por mais 60 dias (a partir de 7 dias antes do vencimento)" className="btn-ghost min-h-10 px-3 text-sm"><RefreshCw size={16} /> Renovar</button>}
                {['published', 'review'].includes(l.status) && <button onClick={() => act.mutate({ id: l.id, a: 'pause' })} className="btn-ghost min-h-10 px-3 text-sm"><Pause size={16} /> Pausar</button>}
                {['published', 'paused'].includes(l.status) && <button onClick={() => { if (confirm('Marcar como vendido? O anúncio sai do ar.')) act.mutate({ id: l.id, a: 'sold' }) }} className="btn-ghost min-h-10 px-3 text-sm"><CheckCircle2 size={16} /> Vendi</button>}
                {['draft', 'rejected', 'expired', 'paused'].includes(l.status) && <button onClick={() => { if (confirm('Apagar este anúncio e as fotos?')) del.mutate(l.id) }} className="btn-ghost min-h-10 px-3 text-sm text-red-700" aria-label="Apagar"><Trash2 size={16} /></button>}
              </div>
            </li>
          ))}
        </ul>
      </Shell>
    </Gate>
  )
}

export function LeadsPage() {
  const q = useQuery({ queryKey: ['leads'], queryFn: () => api<{ data: Lead[]; meta: { whatsapp_clicks_30d: number } }>('/carangos/me/leads') })
  const qc = useQueryClient()
  const read = useMutation({ mutationFn: (id: number) => api(`/carangos/me/leads/${id}/read`, { method: 'POST' }), onSuccess: () => { void qc.invalidateQueries({ queryKey: ['leads'] }); void qc.invalidateQueries({ queryKey: ['advertiser'] }) } })
  useEffect(() => { document.title = 'Contatos recebidos | Carangos da Quebrada' }, [])
  return (
    <Gate>
      <Shell title="Contatos recebidos">
        {q.data && <p className="mb-4 text-sm text-neutral-600">{q.data.meta.whatsapp_clicks_30d} clique(s) em “Conversar no WhatsApp” nos últimos 30 dias.</p>}
        {(q.data?.data.length ?? 0) === 0 && !q.isLoading && <p className="text-neutral-600">Nenhuma mensagem ainda.</p>}
        <ul className="space-y-3">
          {q.data?.data.map((l) => (
            <li key={l.id} className={`rounded-2xl border bg-white p-4 ${l.read ? 'border-neutral-200' : 'border-ink'}`}>
              <p className="text-xs text-neutral-500">{new Date(l.created_at).toLocaleString('pt-BR')} · <Link to={`/vender/${l.listing_id}`} className="underline">{l.listing_title}</Link>{!l.read && <button onClick={() => read.mutate(l.id)} className="ml-2 font-bold text-ink underline">marcar como lida</button>}</p>
              <p className="mt-1 font-bold">{l.name}</p>
              <p className="whitespace-pre-line">{l.message}</p>
              {(l.offer_cents || l.trade_vehicle || l.wants_financing) && (
                <p className="mt-2 flex flex-wrap gap-2 text-sm">
                  {l.offer_cents && <span className="rounded bg-brand px-2 py-0.5 font-bold">Proposta: {brl(l.offer_cents)}</span>}
                  {l.trade_vehicle && <span className="rounded bg-mist px-2 py-0.5">Troca: {l.trade_vehicle}</span>}
                  {l.wants_financing && <span className="rounded bg-mist px-2 py-0.5">Quer financiar</span>}
                </p>
              )}
              <p className="mt-2 flex flex-wrap gap-3 text-sm">
                {l.phone && <a href={`https://wa.me/${l.phone.length <= 11 ? '55' + l.phone : l.phone}`} target="_blank" rel="noopener noreferrer" className="font-semibold text-[#128C7E] underline">WhatsApp {l.phone}</a>}
                {l.phone && <a href={`tel:${l.phone}`} className="underline">Ligar</a>}
                {l.email && <a href={`mailto:${l.email}`} className="underline">{l.email}</a>}
              </p>
            </li>
          ))}
        </ul>
      </Shell>
    </Gate>
  )
}

/** Versão na FIPE: a pessoa escolhe nas listas e o anúncio passa a mostrar o valor de referência. */
function FipeField({ type, yearModel, isNew, code, priceCents, onChange }: { type: FipeType; yearModel: string; isNew: boolean; code: string; priceCents: number | null; onChange: (code: string, year: string) => void }) {
  const [open, setOpen] = useState(false)
  return (
    <div className="space-y-3 rounded-xl bg-mist p-4">
      <p className="text-sm font-semibold">Tabela FIPE (opcional)</p>
      {code
        ? <p className="text-sm">Código <b>{code}</b> ligado ao anúncio. Quem vê o anúncio encontra o valor de referência do mês. <button type="button" onClick={() => onChange('', '')} className="font-semibold underline">Tirar</button></p>
        : <p className="text-sm text-neutral-600">Mostre o preço médio da FIPE no anúncio. Ajuda a pôr um preço justo e passa confiança.</p>}
      <button type="button" onClick={() => setOpen(!open)} aria-expanded={open} className="btn-dark">{open ? 'Fechar' : code ? 'Trocar versão' : 'Escolher na Tabela FIPE'}</button>
      {open && (
        <FipePicker key={type} type={type} only={{ yearModel, isNew }}>{(p, year) => (
          <div className="mt-2 space-y-2">
            {priceCents !== null && p.price_cents && <p className="text-sm">Seu preço está <b>{fipeDiffText(fipeDiff(priceCents, p.price_cents))}</b>.</p>}
            {p.fipe_code && <button type="button" onClick={() => { onChange(p.fipe_code!, year); setOpen(false) }} className="btn-dark">Usar esta versão</button>}
          </div>
        )}</FipePicker>
      )}
    </div>
  )
}

/** /vender e /vender/:id — passo a passo: veículo → detalhes → preço → onde → fotos → publicar. */
export function EditorPage() {
  const { id } = useParams()
  const lid = id ? Number(id) : null
  const navigate = useNavigate()
  const qc = useQueryClient()
  const c = useCatalog()
  const adv = useAdvertiser().data?.data
  const q = useQuery({ queryKey: ['cmine', lid], queryFn: () => api<{ data: Mine }>(`/carangos/me/listings/${lid}`), enabled: !!lid, refetchInterval: (x) => (x.state.data?.data.photos.some((p) => p.status === 'processing') ? 2000 : false) })
  const m = q.data?.data
  const empty = { type: 'car' as VehicleType, condition: 'used', brand: '', model: '', version: '', ym: '', yy: '', km: '', fuel: 'flex', transmission: 'manual', body: '', color: '', doors: '', engine_cc: '', plate: '', description: '', price: '', negotiable: true, accepts_trade: false, accepts_financing: false, features: [] as string[], history: [] as string[], fipe_code: '', fipe_year: '', municipality_id: '', region: '', neighborhood: '' }
  const [f, setF] = useState(empty)
  const [pin, setPin] = useState<{ lat: number; lng: number } | null>(null)
  const [exact, setExact] = useState(false)
  const [gps, setGps] = useState<string | null>(null)   // 'busy' ou mensagem de erro
  const locate = () => {
    if (!navigator.geolocation) { setGps('Este aparelho não informa a localização. Toque no mapa para marcar.'); return }
    setGps('busy')
    navigator.geolocation.getCurrentPosition(
      (p) => { setPin({ lat: Number(p.coords.latitude.toFixed(7)), lng: Number(p.coords.longitude.toFixed(7)) }); setGps(null) },
      (e) => setGps(e.code === e.PERMISSION_DENIED ? 'Permissão de localização negada. Libere nas configurações do navegador ou toque no mapa.' : 'Não deu para achar sua localização agora. Toque no mapa para marcar.'),
      { enableHighAccuracy: true, timeout: 15000, maximumAge: 60000 },
    )
  }
  useEffect(() => {
    if (m) {
      setF({ type: m.type, condition: m.condition, brand: String(m.car_brand_id), model: m.model, version: m.version ?? '', ym: String(m.year_manufacture), yy: String(m.year_model), km: String(m.km), fuel: m.fuel, transmission: m.transmission ?? '', body: m.body ?? '', color: m.color ?? '', doors: m.doors ? String(m.doors) : '', engine_cc: m.engine_cc ? String(m.engine_cc) : '', plate: m.plate ?? '', description: m.description, price: (m.price_cents / 100).toLocaleString('pt-BR'), negotiable: m.negotiable, accepts_trade: m.accepts_trade, accepts_financing: m.accepts_financing, features: m.features ?? [], history: m.history ?? [], fipe_code: m.fipe_code ?? '', fipe_year: m.fipe_year ?? '', municipality_id: String(m.municipality_id), region: m.administrative_region_id ? String(m.administrative_region_id) : '', neighborhood: m.neighborhood ?? '' })
      setPin(m.lat !== null && m.lng !== null ? { lat: m.lat, lng: m.lng } : null)
      setExact(!!m.show_exact_location)
    } else if (adv?.municipality_id && !f.municipality_id) setF((s) => ({ ...s, municipality_id: String(adv.municipality_id) }))
  }, [m?.id, adv]) // eslint-disable-line react-hooks/exhaustive-deps
  const moto = f.type === 'motorcycle'
  const fipeType = f.type === 'van' ? 'car' : f.type   // na FIPE, van fica junto com os carros
  const brands = c?.brands.filter((b) => b.types.includes(f.type)) ?? []
  const patch = (p: Partial<typeof empty>) => setF((s) => ({ ...s, ...p }))
  const vehicle = useVehicle(f, brands.find((b) => String(b.id) === f.brand)?.slug, patch)
  const regions = useMemo(() => c?.regions.filter((r) => String(r.municipality_id) === f.municipality_id) ?? [], [c, f.municipality_id])
  const muni = c?.municipalities.find((x) => String(x.id) === f.municipality_id)
  const toggle = (k: 'features' | 'history', v: string) => setF({ ...f, [k]: f[k].includes(v) ? f[k].filter((x) => x !== v) : [...f[k], v] })
  const body = () => ({
    type: f.type, condition: f.condition, car_brand_id: Number(f.brand), model: f.model, version: f.version || null, year_manufacture: Number(f.ym), year_model: Number(f.yy),
    km: Number(f.km.replace(/\D/g, '') || 0), fuel: f.fuel, transmission: moto ? null : f.transmission || null, body: f.body || null, color: f.color || null,
    doors: !moto && f.doors ? Number(f.doors) : null, engine_cc: f.engine_cc ? Number(f.engine_cc) : null, plate: f.plate || null, description: f.description,
    price_cents: parseMoney(f.price), negotiable: f.negotiable, accepts_trade: f.accepts_trade, accepts_financing: f.accepts_financing, features: f.features, history: f.history,
    fipe_code: f.fipe_code || null, fipe_year: f.fipe_year || null, municipality_id: Number(f.municipality_id), administrative_region_id: f.region ? Number(f.region) : null, neighborhood: f.neighborhood || null, lat: pin?.lat ?? null, lng: pin?.lng ?? null, show_exact_location: !!pin && exact,
  })
  const save = useMutation({
    mutationFn: () => (lid ? api<{ data: Mine }>(`/carangos/me/listings/${lid}`, { method: 'PATCH', body: body() }) : api<{ data: Mine }>('/carangos/me/listings', { method: 'POST', body: body() })),
    onSuccess: (r) => { void qc.invalidateQueries({ queryKey: ['cmine'] }); if (!lid) navigate(`/vender/${r.data.id}#fotos`, { replace: true }) },
  })
  const publish = useMutation({ mutationFn: () => api<{ data: Mine }>(`/carangos/me/listings/${lid}/publish`, { method: 'POST' }), onSuccess: () => { void qc.invalidateQueries({ queryKey: ['cmine'] }); navigate('/painel') } })
  const box = 'space-y-4 rounded-3xl bg-white p-5 ring-1 ring-black/5'
  const readyPhotos = m?.photos.filter((p) => p.status === 'ready').length ?? 0
  useEffect(() => { document.title = `${lid ? 'Editar' : 'Vender'} veículo | Carangos da Quebrada` }, [lid])

  return (
    <Gate>
      <div className="mx-auto max-w-3xl space-y-5 px-3 py-6 sm:px-4">
        <h1 className="text-3xl font-black">{lid ? 'Editar anúncio' : 'Vender meu veículo'}</h1>
        {m && <p className="text-sm">Situação: <b>{STATUS[m.status][0]}</b>{m.status === 'published' && <> · <Link to={m.url_path} className="underline">ver anúncio</Link></>}</p>}
        {m && <ListingStatusNote l={m} />}
        <form onSubmit={(e) => { e.preventDefault(); save.mutate() }} className="space-y-5">
          <section className={box}>
            <h2 className="text-lg font-black">1. Qual veículo?</h2>
            <div className="grid grid-cols-2 gap-2 sm:grid-cols-4">{c && (Object.entries(c.types) as [VehicleType, string][]).map(([k, v]) => <button type="button" key={k} onClick={() => setF({ ...f, type: k, brand: '', model: '', version: '', ym: '', yy: '', body: '', fipe_code: '', fipe_year: '' })} aria-pressed={f.type === k} className={`rounded-xl border-2 p-3 text-sm font-bold ${f.type === k ? 'border-ink bg-brand' : 'border-transparent bg-mist'}`}>{v}</button>)}</div>
            {adv?.verified && <div className="flex gap-2">{[['used', 'Usado'], ['new', '0 km']].map(([k, v]) => <button type="button" key={k} onClick={() => setF({ ...f, condition: k, km: k === 'new' ? '0' : f.km, ym: '', yy: '', fipe_code: '', fipe_year: '' })} aria-pressed={f.condition === k} className={`chip ${f.condition === k ? 'chip-active' : ''}`}>{v}</button>)}</div>}
            <div className="grid gap-3 sm:grid-cols-3">
              <VehicleFields f={f} brands={brands} v={vehicle} onChange={patch} />
              <label className="text-sm font-semibold">Quilometragem<input required inputMode="numeric" value={f.km} onChange={(e) => setF({ ...f, km: e.target.value })} placeholder="58.000" className="field mt-1" /></label>
            </div>
            <p className="text-xs text-neutral-500">Os modelos e as versões vêm da Tabela FIPE. O título do anúncio é montado sozinho (marca, modelo, versão e ano), igual nos grandes portais.</p>
          </section>

          <section className={box}>
            <h2 className="text-lg font-black">2. Detalhes</h2>
            <div className="grid gap-3 sm:grid-cols-3">
              <label className="text-sm font-semibold">Combustível<select value={f.fuel} onChange={(e) => setF({ ...f, fuel: e.target.value })} className="field mt-1">{c && Object.entries(c.fuels).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></label>
              {!moto && <label className="text-sm font-semibold">Câmbio<select value={f.transmission} onChange={(e) => setF({ ...f, transmission: e.target.value })} className="field mt-1">{c && Object.entries(c.transmissions).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></label>}
              <label className="text-sm font-semibold">{moto ? 'Estilo' : 'Carroceria'}<select value={f.body} onChange={(e) => setF({ ...f, body: e.target.value })} className="field mt-1"><option value="">—</option>{c && Object.entries(c.bodies[f.type] ?? {}).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></label>
              <label className="text-sm font-semibold">Cor<select value={f.color} onChange={(e) => setF({ ...f, color: e.target.value })} className="field mt-1"><option value="">—</option>{c && Object.entries(c.colors).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></label>
              {!moto ? <label className="text-sm font-semibold">Portas<select value={f.doors} onChange={(e) => setF({ ...f, doors: e.target.value })} className="field mt-1"><option value="">—</option>{[2, 3, 4, 5].map((d) => <option key={d}>{d}</option>)}</select></label>
                : <label className="text-sm font-semibold">Cilindrada (cc)<input inputMode="numeric" value={f.engine_cc} onChange={(e) => setF({ ...f, engine_cc: e.target.value.replace(/\D/g, '') })} placeholder="160" className="field mt-1" /></label>}
              <label className="text-sm font-semibold">Placa (não aparece)<input maxLength={8} value={f.plate} onChange={(e) => setF({ ...f, plate: e.target.value.toUpperCase() })} placeholder="ABC1D23" className="field mt-1" /></label>
            </div>
            <p className="text-xs text-neutral-500">A placa fica guardada com criptografia e só serve para a moderação achar anúncio clonado ou repetido. Na página aparece só o final.</p>
            {c && <fieldset><legend className="mb-1 text-sm font-semibold">Itens</legend><div className="flex flex-wrap gap-1.5">{Object.entries(c.features).filter(([k]) => moto ? ['abs_moto', 'injection', 'electric_start', 'trunk_moto', 'alarm'].includes(k) : !['abs_moto', 'injection', 'electric_start', 'trunk_moto'].includes(k)).map(([k, v]) => <button type="button" key={k} onClick={() => toggle('features', k)} aria-pressed={f.features.includes(k)} className={`chip ${f.features.includes(k) ? 'chip-active' : ''}`}>{v}</button>)}</div></fieldset>}
            {c && <fieldset><legend className="mb-1 text-sm font-semibold">Histórico (seja sincero: quem esconde leilão ou sinistro é suspenso)</legend><div className="flex flex-wrap gap-1.5">{Object.entries(c.history).map(([k, v]) => <button type="button" key={k} onClick={() => toggle('history', k)} aria-pressed={f.history.includes(k)} className={`chip ${f.history.includes(k) ? (c.history_warnings.includes(k) ? 'border-amber-700 bg-amber-200' : 'chip-active') : ''}`}>{v}</button>)}</div></fieldset>}
            <label className="block text-sm font-semibold">Descrição<textarea required minLength={20} maxLength={5000} rows={6} value={f.description} onChange={(e) => setF({ ...f, description: e.target.value })} placeholder="Conte o estado, revisões, o que foi trocado, se tem algum detalhe ou batida… Não coloque telefone nem link: o contato é pelo portal." className="field mt-1 min-h-36 py-2" /></label>
          </section>

          <section className={box}>
            <h2 className="text-lg font-black">3. Preço</h2>
            <div className="grid gap-3 sm:grid-cols-2">
              <label className="text-sm font-semibold">Preço (R$)<input required inputMode="decimal" value={f.price} onChange={(e) => setF({ ...f, price: e.target.value })} placeholder="55.000" className="field mt-1" /></label>
            </div>
            {c?.fipe_enabled && vehicle.price && <FipeSummary price={vehicle.price} priceCents={parseMoney(f.price)} onRemove={() => patch({ fipe_code: '', fipe_year: '' })} />}
            {c?.fipe_enabled && !vehicle.price && f.yy && <FipeField type={fipeType} yearModel={f.yy} isNew={f.condition === 'new'} code={f.fipe_code} priceCents={parseMoney(f.price)} onChange={(fipe_code, fipe_year) => setF({ ...f, fipe_code, fipe_year })} />}
            <div className="flex flex-wrap gap-4 text-sm">
              <label className="flex items-center gap-2"><input type="checkbox" className="size-4 accent-ink" checked={f.negotiable} onChange={(e) => setF({ ...f, negotiable: e.target.checked })} /> Aceito proposta</label>
              <label className="flex items-center gap-2"><input type="checkbox" className="size-4 accent-ink" checked={f.accepts_trade} onChange={(e) => setF({ ...f, accepts_trade: e.target.checked })} /> Aceito troca</label>
              {adv?.verified && <label className="flex items-center gap-2"><input type="checkbox" className="size-4 accent-ink" checked={f.accepts_financing} onChange={(e) => setF({ ...f, accepts_financing: e.target.checked })} /> Facilito financiamento</label>}
            </div>
          </section>

          <section className={box}>
            <h2 className="text-lg font-black">4. Onde o veículo está?</h2>
            <div className="grid gap-3 sm:grid-cols-3">
              <label className="text-sm font-semibold">Cidade<select required value={f.municipality_id} onChange={(e) => setF({ ...f, municipality_id: e.target.value, region: '' })} className="field mt-1"><option value="">Escolha</option>{c?.municipalities.map((x) => <option key={x.id} value={x.id}>{x.name} - {x.uf}</option>)}</select></label>
              {regions.length > 0 && <label className="text-sm font-semibold">Região<select value={f.region} onChange={(e) => setF({ ...f, region: e.target.value })} className="field mt-1"><option value="">Escolha</option>{regions.map((r) => <option key={r.id} value={r.id}>{r.name}</option>)}</select></label>}
              <label className="text-sm font-semibold">Bairro / setor<input maxLength={80} value={f.neighborhood} onChange={(e) => setF({ ...f, neighborhood: e.target.value })} className="field mt-1" /></label>
            </div>
            {adv?.kind === 'dealer'
              ? <p className="text-sm text-neutral-600">O mapa do anúncio mostra a sua loja, pelo link do Google Meu Negócio do <Link to="/painel/cadastro" className="underline">seu cadastro</Link>.{!adv.maps_url && ' Cadastre o link para o cliente achar a loja mais fácil.'}</p>
              : <>
                <p className="text-sm text-neutral-600">Marque onde o veículo está (opcional): toque em “Usar minha localização” ou toque no mapa.</p>
                <button type="button" onClick={locate} disabled={gps === 'busy'} className="btn-dark"><LocateFixed size={18} /> {gps === 'busy' ? 'Procurando…' : 'Usar minha localização'}</button>
                {gps && gps !== 'busy' && <p role="alert" className="text-sm text-red-700">{gps}</p>}
                <PinPicker value={pin} center={muni?.center_lat ? [Number(muni.center_lng), Number(muni.center_lat)] : null} onChange={setPin} />
                {pin && <label className="flex items-start gap-2 rounded-xl bg-mist p-3 text-sm"><input type="checkbox" className="mt-0.5 size-4 accent-ink" checked={exact} onChange={(e) => setExact(e.target.checked)} />
                  <span><b>Mostrar o local exato no anúncio</b>, com o botão “Como chegar”, para o comprador chegar mais fácil. Se for a sua casa, prefira marcar um ponto perto. Desmarcado, o anúncio mostra só uma área de ~800 m.</span></label>}
                <button type="button" hidden={!pin} onClick={() => { setPin(null); setExact(false) }} className="text-sm underline">Tirar a marcação</button>
              </>}
          </section>

          {save.error && <p role="alert" className="rounded-xl bg-red-50 p-3 text-sm text-red-800">{(save.error as Error).message}</p>}
          {save.isSuccess && lid && <p className="rounded bg-[#0aac23]/10 p-3 text-sm font-semibold">{m?.status === 'draft' ? 'Rascunho salvo. Para ir ao ar, falta tocar em Publicar anúncio, no fim da página.' : 'Alterações salvas.'}</p>}
          <button className="btn-dark" disabled={save.isPending}>{lid ? 'Salvar alterações' : 'Continuar para as fotos'}</button>
          {!lid && <p className="text-xs text-neutral-500">Peça, roda ou acessório? Anuncie no <a href={ECOSYSTEM.gambiras.url} className="underline">Gambiras da Quebrada</a>.</p>}
        </form>

        {lid && m && (
          <section id="fotos" className={box}>
            <h2 className="text-lg font-black">5. Fotos <span className="text-sm font-normal text-neutral-500">({readyPhotos} prontas, mínimo {c?.min_photos ?? 3})</span></h2>
            <PhotoUploader base={`/carangos/me/listings/${lid}`} queryKey={['cmine', lid]} photos={m.photos} />
          </section>
        )}
        {lid && m && ['draft', 'paused', 'expired', 'rejected'].includes(m.status) && (
          <div className="flex flex-wrap items-center gap-3">
            <button onClick={() => publish.mutate()} disabled={publish.isPending} className="btn-primary"><Send size={18} /> Publicar anúncio</button>
            <span className="text-sm text-neutral-600">Fica no ar por 60 dias. Se a moderação estiver ligada, alguns anúncios passam por uma conferência rápida antes de ir ao ar.</span>
            {publish.error && <p role="alert" className="w-full rounded bg-red-50 p-2 text-sm text-red-800">{(publish.error as Error).message}</p>}
          </div>
        )}
        {adv?.verified && <p className="flex items-center gap-1 text-sm text-neutral-600"><BadgeCheck size={16} className="text-[#0a7d1b]" /> Revenda conferida: seus veículos aparecem na sua página e na lista de revendas.</p>}
      </div>
    </Gate>
  )
}

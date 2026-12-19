import { useEffect, useMemo, useState, type FormEvent, type ReactNode } from 'react'
import { Link, Navigate, useNavigate, useParams } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { BadgeCheck, Building2, Eye, MessageSquareText, Pause, Pencil, Plus, RefreshCw, Send, Trash2 } from 'lucide-react'
import { api } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { PhotoUploader } from '@/components/PhotoUploader'
import { PinPicker } from '@/components/PinPicker'
import { brl, KIND_LABEL, priceLabel, useCatalog } from '@/lib'
import { LoginPage } from './InfoPages'
import type { Mine } from '@/types'

interface AdvertiserMe { name: string; kind: 'owner' | 'broker' | 'agency'; creci: string | null; creci_verified: boolean; whatsapp: boolean; phone: string | null; suspended: boolean }
const STATUS: Record<Mine['status'], [string, string]> = {
  draft: ['Rascunho', 'bg-neutral-200'], pending: ['Em análise', 'bg-amber-200'], published: ['No ar', 'bg-[#0aac23] text-white'], rejected: ['Recusado', 'bg-red-200'],
  paused: ['Pausado', 'bg-neutral-300'], closed: ['Encerrado', 'bg-neutral-800 text-white'], expired: ['Expirado', 'bg-neutral-300'],
}
const useAdvertiser = () => useQuery({ queryKey: ['advertiser'], queryFn: () => api<{ data: AdvertiserMe | null }>('/imoveis/me/advertiser') })

function Guard({ children }: { children: ReactNode }) {
  const token = useAuthStore((s) => s.token)
  const adv = useAdvertiser()
  if (!token) return <LoginPage />
  if (adv.isLoading) return <p className="p-10 text-center text-neutral-500">Carregando…</p>
  if (!adv.data?.data) return <Navigate to="/anunciar" replace />
  if (adv.data.data.suspended) return <p className="mx-auto max-w-lg p-10 text-center">Sua conta de anunciante está suspensa. Fale com a Daquebrada.</p>
  return <>{children}</>
}

function PanelShell({ title, children, action }: { title: string; children: ReactNode; action?: ReactNode }) {
  return (
    <div className="mx-auto max-w-6xl px-4 py-8">
      <div className="mb-6 flex flex-wrap items-center gap-3">
        <h1 className="text-3xl font-black">{title}</h1>
        <nav className="flex gap-1 text-sm font-semibold" aria-label="Painel">
          <Link to="/painel" className="rounded-lg px-3 py-1.5 hover:bg-mist">Anúncios</Link>
          <Link to="/painel/contatos" className="rounded-lg px-3 py-1.5 hover:bg-mist">Contatos</Link>
          <Link to="/painel/perfil" className="rounded-lg px-3 py-1.5 hover:bg-mist">Perfil</Link>
        </nav>
        <span className="ml-auto">{action}</span>
      </div>
      {children}
    </div>
  )
}

/** /anunciar — explica e faz o cadastro de anunciante. */
export function AdvertisePage() {
  const token = useAuthStore((s) => s.token)
  const adv = useAdvertiser()
  useEffect(() => { document.title = 'Anunciar imóvel | Imóveis da Quebrada' }, [])
  if (token && adv.data?.data) return <Navigate to="/painel/novo" replace />
  return (
    <div className="mx-auto grid max-w-6xl gap-10 px-4 py-10 lg:grid-cols-2">
      <div>
        <h1 className="text-4xl font-black leading-tight">Anuncie seu imóvel para quem vive na quebrada.</h1>
        <ul className="mt-6 space-y-3 text-lg">
          {['Proprietário, corretor ou imobiliária', 'Fotos otimizadas automaticamente (WebP): carregam rápido até no 4G', 'Contatos por mensagem e WhatsApp no seu painel', 'Anúncio conferido antes de ir ao ar: mais confiança para quem procura'].map((t) => <li key={t} className="flex gap-2"><BadgeCheck className="mt-1 shrink-0 text-[#0aac23]" /> {t}</li>)}
        </ul>
      </div>
      <div className="rounded-3xl bg-mist p-6">{token ? <AdvertiserForm onDone={() => void adv.refetch()} /> : <LoginPage />}</div>
    </div>
  )
}

function AdvertiserForm({ current, onDone }: { current?: AdvertiserMe | null; onDone: () => void }) {
  const c = useCatalog()
  const me = useAuthStore((s) => s.me)
  const [f, setF] = useState({ kind: current?.kind ?? 'owner', display_name: current?.name ?? me?.name ?? '', creci: current?.creci ?? '', phone: current?.phone ?? '', whatsapp: current?.whatsapp ?? true })
  const save = useMutation({ mutationFn: () => api('/imoveis/me/advertiser', { method: 'PUT', body: { ...f, creci: f.creci || null, phone: f.phone || null } }), onSuccess: onDone })
  const submit = (e: FormEvent) => { e.preventDefault(); save.mutate() }
  return (
    <form onSubmit={submit} className="space-y-4">
      <h2 className="text-xl font-black">{current ? 'Perfil de anunciante' : 'Quem está anunciando?'}</h2>
      <div className="grid grid-cols-3 gap-2">
        {c && Object.entries(c.advertiser_kinds).map(([k, v]) => <label key={k} className={`cursor-pointer rounded-xl border-2 p-3 text-center text-sm font-bold ${f.kind === k ? 'border-ink bg-white' : 'border-transparent bg-white/60'}`}><input type="radio" name="kind" className="sr-only" checked={f.kind === k} onChange={() => setF({ ...f, kind: k as AdvertiserMe['kind'] })} />{v}</label>)}
      </div>
      <label className="block text-sm font-semibold">Nome que aparece no anúncio<input required minLength={2} maxLength={80} value={f.display_name} onChange={(e) => setF({ ...f, display_name: e.target.value })} className="field mt-1" /></label>
      {f.kind !== 'owner' && <label className="block text-sm font-semibold">CRECI<input required maxLength={20} value={f.creci} onChange={(e) => setF({ ...f, creci: e.target.value })} placeholder="Ex.: 12345-F (DF)" className="field mt-1" /><span className="text-xs font-normal text-neutral-500">A moderação confere o número antes de mostrar o selo "conferido".</span></label>}
      <label className="block text-sm font-semibold">WhatsApp / telefone<input type="tel" value={f.phone} onChange={(e) => setF({ ...f, phone: e.target.value })} placeholder="(61) 99999-0000" className="field mt-1" /><span className="text-xs font-normal text-neutral-500">Não aparece na página: só abre a conversa quando alguém toca em "Conversar no WhatsApp".</span></label>
      <label className="flex items-center gap-2 text-sm"><input type="checkbox" className="size-4 accent-ink" checked={f.whatsapp} onChange={(e) => setF({ ...f, whatsapp: e.target.checked })} /> Receber contatos pelo WhatsApp</label>
      {save.error && <p role="alert" className="rounded bg-red-50 p-2 text-sm text-red-800">{(save.error as Error).message}</p>}
      <button className="btn-dark w-full" disabled={save.isPending}>{current ? 'Salvar' : 'Continuar'}</button>
    </form>
  )
}

export function ProfilePage() {
  const adv = useAdvertiser()
  const qc = useQueryClient()
  return <Guard><PanelShell title="Perfil"><div className="max-w-lg rounded-3xl bg-mist p-6"><AdvertiserForm current={adv.data?.data} onDone={() => void qc.invalidateQueries({ queryKey: ['advertiser'] })} /></div></PanelShell></Guard>
}

/** /painel — meus anúncios */
export function DashboardPage() {
  const q = useQuery({ queryKey: ['mine'], queryFn: () => api<{ data: Mine[] }>('/imoveis/me/listings') })
  const qc = useQueryClient()
  const act = useMutation({ mutationFn: ({ id, action, reason }: { id: number; action: string; reason?: string }) => api(`/imoveis/me/listings/${id}/${action}`, { method: 'POST', body: reason ? { reason } : undefined }), onSuccess: () => void qc.invalidateQueries({ queryKey: ['mine'] }) })
  const del = useMutation({ mutationFn: (id: number) => api(`/imoveis/me/listings/${id}`, { method: 'DELETE' }), onSuccess: () => void qc.invalidateQueries({ queryKey: ['mine'] }) })
  useEffect(() => { document.title = 'Meus anúncios | Imóveis da Quebrada' }, [])
  return (
    <Guard>
      <PanelShell title="Meus anúncios" action={<Link to="/painel/novo" className="btn-primary"><Plus size={18} /> Novo anúncio</Link>}>
        {(q.data?.data.length ?? 0) === 0 && !q.isLoading && <div className="rounded-3xl bg-mist p-10 text-center"><Building2 className="mx-auto" size={40} /><p className="mt-2 text-lg font-bold">Você ainda não tem anúncios.</p><Link to="/painel/novo" className="btn-dark mt-4">Anunciar meu primeiro imóvel</Link></div>}
        {(act.error || del.error) && <p role="alert" className="mb-3 rounded bg-red-50 p-2 text-sm text-red-800">{((act.error || del.error) as Error).message}</p>}
        <ul className="space-y-3">
          {q.data?.data.map((p) => (
            <li key={p.id} className="flex flex-wrap items-center gap-4 rounded-2xl border border-neutral-200 p-3">
              <div className="h-20 w-28 shrink-0 overflow-hidden rounded-lg bg-mist">{p.cover?.thumb && <img src={p.cover.thumb} alt="" className="size-full object-cover" />}</div>
              <div className="min-w-0 flex-1">
                <p className="flex flex-wrap items-center gap-2"><span className={`rounded px-2 py-0.5 text-xs font-bold ${STATUS[p.status][1]}`}>{STATUS[p.status][0]}</span>{p.featured && <span className="rounded bg-brand px-2 py-0.5 text-xs font-bold">Destaque</span>}<b className="truncate">{p.title}</b></p>
                <p className="text-sm text-neutral-600">{priceLabel(p.price_cents, p.purpose)} · {p.type_label} · {[p.neighborhood, p.municipality].filter(Boolean).join(', ')}</p>
                <p className="flex gap-3 text-xs text-neutral-500"><span className="flex items-center gap-1"><Eye size={12} /> {p.views}</span><span className="flex items-center gap-1"><MessageSquareText size={12} /> {p.leads_count}{p.unread_leads ? ` (${p.unread_leads} novos)` : ''}</span>{p.expires_at && p.status === 'published' && <span>Vence em {new Date(p.expires_at).toLocaleDateString('pt-BR')}</span>}</p>
                {p.status === 'rejected' && p.rejection_reason && <p className="mt-1 text-sm text-red-700">Motivo: {p.rejection_reason}</p>}
              </div>
              <div className="flex flex-wrap gap-1">
                <Link to={`/painel/anuncio/${p.id}`} className="btn-ghost min-h-10 border border-neutral-300 px-3 text-sm"><Pencil size={16} /> Editar</Link>
                {p.status === 'published' && <Link to={p.url_path} className="btn-ghost min-h-10 px-3 text-sm"><Eye size={16} /> Ver</Link>}
                {['draft', 'rejected', 'paused'].includes(p.status) && <button onClick={() => act.mutate({ id: p.id, action: 'submit' })} className="btn-primary min-h-10 px-3 text-sm"><Send size={16} /> {p.status === 'paused' ? 'Reativar' : 'Enviar para análise'}</button>}
                {p.status === 'published' && <button onClick={() => act.mutate({ id: p.id, action: 'pause' })} className="btn-ghost min-h-10 px-3 text-sm"><Pause size={16} /> Pausar</button>}
                {(p.status === 'expired' || (p.status === 'published' && p.expires_at && new Date(p.expires_at).getTime() - Date.now() < 7 * 864e5)) && <button onClick={() => act.mutate({ id: p.id, action: 'renew' })} className="btn-ghost min-h-10 px-3 text-sm"><RefreshCw size={16} /> Renovar</button>}
                {['published', 'paused', 'expired'].includes(p.status) && <button onClick={() => { const r = p.purpose === 'rent' ? 'rented' : 'sold'; if (confirm(`Marcar como ${r === 'rented' ? 'alugado' : 'vendido'} e encerrar o anúncio?`)) act.mutate({ id: p.id, action: 'close', reason: r }) }} className="btn-ghost min-h-10 px-3 text-sm">{p.purpose === 'rent' ? 'Alugado' : 'Vendido'}</button>}
                {['draft', 'rejected'].includes(p.status) && <button onClick={() => { if (confirm('Apagar este anúncio?')) del.mutate(p.id) }} className="btn-ghost min-h-10 px-3 text-sm text-red-700" aria-label="Apagar"><Trash2 size={16} /></button>}
              </div>
            </li>
          ))}
        </ul>
      </PanelShell>
    </Guard>
  )
}

type Form = Record<string, string | boolean | string[] | null>
const toCents = (v: string) => { const n = Number(v.replace(/\./g, '').replace(',', '.')); return Number.isFinite(n) && v.trim() ? Math.round(n * 100) : null }
const fromCents = (c: number | null | undefined) => (c ? (c / 100).toLocaleString('pt-BR', { maximumFractionDigits: 2 }) : '')

/** /painel/novo e /painel/anuncio/:id — editor do anúncio */
export function EditorPage() {
  const { id } = useParams()
  const listingId = id ? Number(id) : null
  const navigate = useNavigate()
  const qc = useQueryClient()
  const c = useCatalog()
  const q = useQuery({
    queryKey: ['mine', listingId], queryFn: () => api<{ data: Mine }>(`/imoveis/me/listings/${listingId}`), enabled: !!listingId,
    refetchInterval: (query) => (query.state.data?.data.photos.some((p) => p.status === 'processing') ? 2000 : false),
  })
  const m = q.data?.data
  const [f, setF] = useState<Form>({ purpose: 'rent', type: 'apartment', title: '', description: '', price: '', condo: '', iptu: '', area_m2: '', land_area_m2: '', bedrooms: '0', suites: '0', bathrooms: '1', parking: '0', furnished: false, pets: false, accepts_financing: false, amenities: [], municipality_id: '', administrative_region_id: '', neighborhood: '', street: '', number: '', complement: '', postal_code: '', show_exact_location: false })
  const [pin, setPin] = useState<{ lat: number; lng: number } | null>(null)
  useEffect(() => {
    if (!m) return
    setF({ purpose: m.purpose, type: m.type, title: m.title, description: m.description, price: fromCents(m.price_cents), condo: fromCents(m.condo_fee_cents), iptu: fromCents(m.iptu_cents),
      area_m2: m.area_m2 ? String(m.area_m2) : '', land_area_m2: m.land_area_m2 ? String(m.land_area_m2) : '', bedrooms: String(m.bedrooms), suites: String(m.suites), bathrooms: String(m.bathrooms), parking: String(m.parking),
      furnished: m.furnished, pets: m.pets, accepts_financing: m.accepts_financing, amenities: m.amenities ?? [], municipality_id: String(m.municipality_id), administrative_region_id: m.administrative_region_id ? String(m.administrative_region_id) : '',
      neighborhood: m.neighborhood ?? '', street: m.street ?? '', number: m.number ?? '', complement: m.complement ?? '', postal_code: m.postal_code ?? '', show_exact_location: m.show_exact_location })
    setPin(m.lat !== null && m.lng !== null ? { lat: m.lat, lng: m.lng } : null)
  }, [m?.id]) // eslint-disable-line react-hooks/exhaustive-deps
  const set = (k: string, v: Form[string]) => setF((s) => ({ ...s, [k]: v }))
  const s = (k: string) => (f[k] as string) ?? ''
  const regions = useMemo(() => c?.regions.filter((r) => String(r.municipality_id) === s('municipality_id')) ?? [], [c, f.municipality_id]) // eslint-disable-line react-hooks/exhaustive-deps
  const muni = c?.municipalities.find((x) => String(x.id) === s('municipality_id'))

  const body = () => ({
    purpose: f.purpose, type: f.type, title: s('title'), description: s('description'),
    price_cents: toCents(s('price')), condo_fee_cents: toCents(s('condo')), iptu_cents: toCents(s('iptu')),
    area_m2: s('area_m2') ? Number(s('area_m2')) : null, land_area_m2: s('land_area_m2') ? Number(s('land_area_m2')) : null,
    bedrooms: Number(s('bedrooms')), suites: Number(s('suites')), bathrooms: Number(s('bathrooms')), parking: Number(s('parking')),
    furnished: f.furnished, pets: f.pets, accepts_financing: f.accepts_financing, amenities: f.amenities,
    municipality_id: Number(s('municipality_id')), administrative_region_id: s('administrative_region_id') ? Number(s('administrative_region_id')) : null,
    neighborhood: s('neighborhood') || null, street: s('street') || null, number: s('number') || null, complement: s('complement') || null, postal_code: s('postal_code') || null,
    lat: pin?.lat ?? null, lng: pin?.lng ?? null, show_exact_location: f.show_exact_location,
  })
  const save = useMutation({
    mutationFn: () => (listingId ? api<{ data: Mine }>(`/imoveis/me/listings/${listingId}`, { method: 'PATCH', body: body() }) : api<{ data: Mine }>('/imoveis/me/listings', { method: 'POST', body: body() })),
    onSuccess: (r) => { void qc.invalidateQueries({ queryKey: ['mine'] }); if (!listingId) navigate(`/painel/anuncio/${r.data.id}#fotos`, { replace: true }) },
  })
  const submit = useMutation({ mutationFn: () => api(`/imoveis/me/listings/${listingId}/submit`, { method: 'POST' }), onSuccess: () => { void qc.invalidateQueries({ queryKey: ['mine'] }); navigate('/painel') } })
  const onSave = (e: FormEvent) => { e.preventDefault(); save.mutate() }
  const num = (k: string, label: string) => (
    <label className="text-sm font-semibold">{label}<select value={s(k)} onChange={(e) => set(k, e.target.value)} className="field mt-1">{Array.from({ length: 11 }, (_, i) => <option key={i} value={i}>{i}{i === 10 ? '+' : ''}</option>)}</select></label>
  )
  const box = 'space-y-4 rounded-3xl border border-neutral-200 p-5'

  return (
    <Guard>
      <PanelShell title={listingId ? 'Editar anúncio' : 'Novo anúncio'}>
        {m && <p className="mb-4 text-sm">Situação: <b>{STATUS[m.status][0]}</b>{m.status === 'published' && ' — mudar só preço, condomínio ou IPTU mantém o anúncio no ar; outras mudanças voltam para análise.'}{m.rejection_reason && <span className="text-red-700"> · Motivo da recusa: {m.rejection_reason}</span>}</p>}
        <form onSubmit={onSave} className="space-y-6">
          <section className={box}>
            <h2 className="text-lg font-black">1. O imóvel</h2>
            <div className="flex gap-2">{(['rent', 'sale'] as const).map((p) => <button type="button" key={p} onClick={() => set('purpose', p)} aria-pressed={f.purpose === p} className={`rounded-xl px-4 py-2 font-bold ${f.purpose === p ? 'bg-ink text-paper' : 'bg-mist'}`}>{p === 'rent' ? 'Alugar' : 'Vender'}</button>)}</div>
            <label className="block text-sm font-semibold">Tipo<select value={s('type')} onChange={(e) => set('type', e.target.value)} className="field mt-1">{c && Object.entries(c.types).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></label>
            <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">{num('bedrooms', 'Quartos')}{num('suites', 'Suítes')}{num('bathrooms', 'Banheiros')}{num('parking', 'Vagas')}</div>
            <div className="grid grid-cols-2 gap-3">
              <label className="text-sm font-semibold">Área útil (m²)<input inputMode="numeric" value={s('area_m2')} onChange={(e) => set('area_m2', e.target.value.replace(/\D/g, ''))} className="field mt-1" /></label>
              <label className="text-sm font-semibold">Área do terreno (m²)<input inputMode="numeric" value={s('land_area_m2')} onChange={(e) => set('land_area_m2', e.target.value.replace(/\D/g, ''))} className="field mt-1" /></label>
            </div>
            <div className="flex flex-wrap gap-4 text-sm">{[['furnished', 'Mobiliado'], ['pets', 'Aceita pets'], ['accepts_financing', 'Aceita financiamento']].map(([k, l]) => <label key={k} className="flex items-center gap-2"><input type="checkbox" className="size-4 accent-ink" checked={!!f[k]} onChange={(e) => set(k, e.target.checked)} /> {l}</label>)}</div>
            <fieldset><legend className="mb-2 text-sm font-semibold">Comodidades</legend><div className="flex flex-wrap gap-1.5">{c && Object.entries(c.amenities).map(([k, v]) => { const on = (f.amenities as string[]).includes(k); return <button type="button" key={k} aria-pressed={on} onClick={() => set('amenities', on ? (f.amenities as string[]).filter((x) => x !== k) : [...(f.amenities as string[]), k])} className={`rounded-full border px-3 py-1 text-xs ${on ? 'border-ink bg-ink text-paper' : 'border-neutral-300'}`}>{v}</button> })}</div></fieldset>
          </section>

          <section className={box}>
            <h2 className="text-lg font-black">2. Valores</h2>
            <div className="grid gap-3 sm:grid-cols-3">
              <label className="text-sm font-semibold">{f.purpose === 'rent' ? 'Aluguel por mês (R$)' : 'Preço de venda (R$)'}<input required inputMode="decimal" value={s('price')} onChange={(e) => set('price', e.target.value)} placeholder={f.purpose === 'rent' ? '1.500' : '350.000'} className="field mt-1" /></label>
              <label className="text-sm font-semibold">Condomínio por mês (R$)<input inputMode="decimal" value={s('condo')} onChange={(e) => set('condo', e.target.value)} className="field mt-1" /></label>
              <label className="text-sm font-semibold">IPTU por ano (R$)<input inputMode="decimal" value={s('iptu')} onChange={(e) => set('iptu', e.target.value)} className="field mt-1" /></label>
            </div>
            {toCents(s('price')) ? <p className="text-sm text-neutral-600">Vai aparecer como <b>{priceLabel(toCents(s('price'))!, f.purpose as 'rent' | 'sale')}</b>{toCents(s('condo')) ? ` + condomínio ${brl(toCents(s('condo'))!)}` : ''}</p> : null}
          </section>

          <section className={box}>
            <h2 className="text-lg font-black">3. Endereço</h2>
            <div className="grid gap-3 sm:grid-cols-2">
              <label className="text-sm font-semibold">Cidade<select required value={s('municipality_id')} onChange={(e) => { set('municipality_id', e.target.value); set('administrative_region_id', '') }} className="field mt-1"><option value="">Escolha</option>{c?.municipalities.map((x) => <option key={x.id} value={x.id}>{x.name} - {x.uf}</option>)}</select></label>
              {regions.length > 0 && <label className="text-sm font-semibold">Região administrativa<select value={s('administrative_region_id')} onChange={(e) => set('administrative_region_id', e.target.value)} className="field mt-1"><option value="">Escolha</option>{regions.map((r) => <option key={r.id} value={r.id}>{r.name}</option>)}</select></label>}
              <label className="text-sm font-semibold">Bairro / setor<input maxLength={80} value={s('neighborhood')} onChange={(e) => set('neighborhood', e.target.value)} className="field mt-1" /></label>
              <label className="text-sm font-semibold">CEP<input inputMode="numeric" maxLength={9} value={s('postal_code')} onChange={(e) => set('postal_code', e.target.value)} className="field mt-1" /></label>
              <label className="text-sm font-semibold">Rua / quadra<input maxLength={120} value={s('street')} onChange={(e) => set('street', e.target.value)} className="field mt-1" /></label>
              <div className="grid grid-cols-2 gap-3"><label className="text-sm font-semibold">Número<input maxLength={12} value={s('number')} onChange={(e) => set('number', e.target.value)} className="field mt-1" /></label><label className="text-sm font-semibold">Complemento<input maxLength={60} value={s('complement')} onChange={(e) => set('complement', e.target.value)} className="field mt-1" /></label></div>
            </div>
            <p className="text-sm font-semibold">Marque no mapa onde fica o imóvel</p>
            <PinPicker value={pin} center={muni?.center_lat ? [Number(muni.center_lng), Number(muni.center_lat)] : null} onChange={setPin} />
            <label className="flex items-start gap-2 text-sm"><input type="checkbox" className="mt-0.5 size-4 accent-ink" checked={!!f.show_exact_location} onChange={(e) => set('show_exact_location', e.target.checked)} /><span>Mostrar o endereço exato no anúncio. <span className="text-neutral-500">Desligado: aparece só o bairro e uma área aproximada de 300 m (mais segurança para você).</span></span></label>
          </section>

          <section className={box}>
            <h2 className="text-lg font-black">4. Título e descrição</h2>
            <label className="block text-sm font-semibold">Título<input required minLength={10} maxLength={120} value={s('title')} onChange={(e) => set('title', e.target.value)} placeholder="Ex.: Apartamento 2 quartos com varanda perto do metrô" className="field mt-1" /></label>
            <label className="block text-sm font-semibold">Descrição<textarea required maxLength={6000} rows={7} value={s('description')} onChange={(e) => set('description', e.target.value)} placeholder="Conte como é o imóvel, a vizinhança, o transporte, o que está incluso, regras (fiador, caução)…" className="field mt-1 min-h-40 py-2" /></label>
          </section>

          {save.error && <p role="alert" className="rounded bg-red-50 p-3 text-sm text-red-800">{(save.error as Error).message}</p>}
          {save.isSuccess && listingId && <p className="rounded bg-[#0aac23]/10 p-3 text-sm font-semibold">Alterações salvas.</p>}
          <button className="btn-dark" disabled={save.isPending}>{listingId ? 'Salvar alterações' : 'Salvar e enviar fotos'}</button>
        </form>

        {listingId && m && (
          <section id="fotos" className={`${box} mt-6`}>
            <h2 className="text-lg font-black">5. Fotos ({m.photos.filter((p) => p.status === 'ready').length})</h2>
            <PhotoUploader listingId={listingId} photos={m.photos} coverId={m.cover_photo_id} />
          </section>
        )}
        {listingId && m && ['draft', 'rejected', 'paused'].includes(m.status) && (
          <div className="mt-6 flex flex-wrap items-center gap-3">
            <button onClick={() => submit.mutate()} disabled={submit.isPending} className="btn-primary"><Send size={18} /> Enviar para análise</button>
            <span className="text-sm text-neutral-600">A moderação confere o anúncio antes de ir ao ar. Ele fica no ar por 60 dias e pode ser renovado.</span>
            {submit.error && <p role="alert" className="w-full rounded bg-red-50 p-2 text-sm text-red-800">{(submit.error as Error).message}</p>}
          </div>
        )}
      </PanelShell>
    </Guard>
  )
}

interface Lead { id: number; property_id: number; property_title: string; name: string; email: string | null; phone: string | null; message: string; read: boolean; created_at: string }

export function LeadsPage() {
  const q = useQuery({ queryKey: ['leads'], queryFn: () => api<{ data: Lead[]; meta: { whatsapp_clicks_30d: number } }>('/imoveis/me/leads') })
  const qc = useQueryClient()
  const read = useMutation({ mutationFn: (id: number) => api(`/imoveis/me/leads/${id}/read`, { method: 'POST' }), onSuccess: () => void qc.invalidateQueries({ queryKey: ['leads'] }) })
  useEffect(() => { document.title = 'Contatos recebidos | Imóveis da Quebrada' }, [])
  return (
    <Guard>
      <PanelShell title="Contatos recebidos">
        {q.data && <p className="mb-4 text-sm text-neutral-600">{q.data.meta.whatsapp_clicks_30d} clique(s) em "Conversar no WhatsApp" nos últimos 30 dias.</p>}
        {(q.data?.data.length ?? 0) === 0 && !q.isLoading && <p className="text-neutral-600">Nenhuma mensagem ainda.</p>}
        <ul className="space-y-3">
          {q.data?.data.map((l) => (
            <li key={l.id} className={`rounded-2xl border p-4 ${l.read ? 'border-neutral-200' : 'border-ink bg-brand/10'}`} onMouseEnter={() => !l.read && read.mutate(l.id)}>
              <p className="text-xs text-neutral-500">{new Date(l.created_at).toLocaleString('pt-BR')} · <Link to={`/painel/anuncio/${l.property_id}`} className="underline">{l.property_title}</Link></p>
              <p className="mt-1 font-bold">{l.name}</p>
              <p className="whitespace-pre-line">{l.message}</p>
              <p className="mt-2 flex flex-wrap gap-3 text-sm">
                {l.phone && <a href={`https://wa.me/${l.phone.length <= 11 ? '55' + l.phone : l.phone}`} target="_blank" rel="noopener noreferrer" className="font-semibold text-[#128C7E] underline">WhatsApp {l.phone}</a>}
                {l.phone && <a href={`tel:${l.phone}`} className="underline">Ligar</a>}
                {l.email && <a href={`mailto:${l.email}`} className="underline">{l.email}</a>}
              </p>
            </li>
          ))}
        </ul>
      </PanelShell>
    </Guard>
  )
}

export { KIND_LABEL }

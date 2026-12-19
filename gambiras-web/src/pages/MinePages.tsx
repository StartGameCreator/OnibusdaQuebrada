import { useEffect, useMemo, useState, type FormEvent, type ReactNode } from 'react'
import { Link, useNavigate, useParams } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowUpCircle, Eye, MessageCircle, Pause, Pencil, Plus, Send, Trash2 } from 'lucide-react'
import { api } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { PhotoUploader } from '@/components/PhotoUploader'
import { PinPicker } from '@/components/PinPicker'
import { CatIcon, priceText, useCatalog } from '@/lib'
import { ECOSYSTEM } from '@/ecosystem'
import { LoginPage } from './InfoPages'
import type { Deal, Mine, Seller } from '@/types'

const STATUS: Record<Mine['status'], [string, string]> = {
  review: ['Em análise', 'bg-amber-200'], active: ['No ar', 'bg-[#0aac23] text-white'], paused: ['Rascunho / pausado', 'bg-neutral-200'],
  sold: ['Negociado', 'bg-ink text-paper'], expired: ['Expirado', 'bg-neutral-300'], removed: ['Removido', 'bg-red-200'],
}
const useProfile = () => useQuery({ queryKey: ['gprofile'], queryFn: () => api<{ data: (Seller & { municipality_id: number | null; banned: boolean }) | null; meta: { unread_chats: number } }>('/gambiras/me/profile') })

/** Exige login e perfil (maior de 18 anos). */
function Gate({ children }: { children: ReactNode }) {
  const token = useAuthStore((s) => s.token)
  const p = useProfile()
  if (!token) return <LoginPage />
  if (p.isLoading) return <p className="p-10 text-center text-neutral-500">Carregando…</p>
  if (!p.data?.data) return <ProfileSetup />
  if (p.data.data.banned) return <p className="mx-auto max-w-lg p-10 text-center">Sua conta no Gambiras foi suspensa pela moderação.</p>
  return <>{children}</>
}

function ProfileSetup() {
  const c = useCatalog()
  const me = useAuthStore((s) => s.me)
  const qc = useQueryClient()
  const [f, setF] = useState({ display_name: me?.name ?? '', municipality_id: '', adult: false, accept_terms: false })
  const save = useMutation({ mutationFn: () => api('/gambiras/me/profile', { method: 'PUT', body: { ...f, municipality_id: f.municipality_id ? Number(f.municipality_id) : null } }), onSuccess: () => void qc.invalidateQueries({ queryKey: ['gprofile'] }) })
  const submit = (e: FormEvent) => { e.preventDefault(); save.mutate() }
  return (
    <form onSubmit={submit} className="mx-auto max-w-md space-y-4 px-4 py-10">
      <h1 className="text-3xl font-black">Bora começar</h1>
      <p className="text-neutral-600">Seu perfil aparece nos anúncios e nas conversas, com sua nota e seus negócios fechados.</p>
      <label className="block text-sm font-semibold">Nome que aparece<input required minLength={2} maxLength={60} value={f.display_name} onChange={(e) => setF({ ...f, display_name: e.target.value })} className="field mt-1" /></label>
      <label className="block text-sm font-semibold">Cidade<select value={f.municipality_id} onChange={(e) => setF({ ...f, municipality_id: e.target.value })} className="field mt-1"><option value="">Escolha</option>{c?.municipalities.map((m) => <option key={m.id} value={m.id}>{m.name} - {m.uf}</option>)}</select></label>
      <label className="flex items-start gap-2 text-sm"><input type="checkbox" required checked={f.adult} onChange={(e) => setF({ ...f, adult: e.target.checked })} className="mt-0.5 size-4 accent-ink" /> Tenho 18 anos ou mais.</label>
      <label className="flex items-start gap-2 text-sm"><input type="checkbox" required checked={f.accept_terms} onChange={(e) => setF({ ...f, accept_terms: e.target.checked })} className="mt-0.5 size-4 accent-ink" /> Li <Link to="/regras" className="underline">o que pode anunciar</Link> e as <Link to="/seguranca" className="underline">dicas de segurança</Link>. Golpe e produto proibido levam à suspensão da conta.</label>
      {save.error && <p role="alert" className="rounded bg-red-50 p-2 text-sm text-red-800">{(save.error as Error).message}</p>}
      <button className="btn-dark w-full" disabled={save.isPending}>Continuar</button>
    </form>
  )
}

export function MyListingsPage() {
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['gmine'], queryFn: () => api<{ data: Mine[] }>('/gambiras/me/listings') })
  const act = useMutation({ mutationFn: ({ id, a }: { id: number; a: string }) => api(`/gambiras/me/listings/${id}/${a}`, { method: 'POST' }), onSuccess: () => void qc.invalidateQueries({ queryKey: ['gmine'] }) })
  useEffect(() => { document.title = 'Meus anúncios | Gambiras da Quebrada' }, [])
  return (
    <Gate>
      <div className="mx-auto max-w-5xl px-3 py-6 sm:px-4">
        <div className="mb-4 flex items-center gap-3"><h1 className="mr-auto text-3xl font-black">Meus anúncios</h1><Link to="/chat" className="btn-ghost border border-neutral-300 bg-white"><MessageCircle size={18} /> Conversas</Link><Link to="/anunciar" className="btn-primary"><Plus size={18} /> Anunciar</Link></div>
        {act.error && <p role="alert" className="mb-3 rounded bg-red-50 p-2 text-sm text-red-800">{(act.error as Error).message}</p>}
        {(q.data?.data.length ?? 0) === 0 && !q.isLoading && <div className="rounded-3xl bg-white p-10 text-center"><p className="text-lg font-bold">Nada anunciado ainda.</p><Link to="/anunciar" className="btn-dark mt-4">Anunciar grátis</Link></div>}
        <ul className="space-y-3">
          {q.data?.data.map((l) => (
            <li key={l.id} className="flex flex-wrap items-center gap-4 rounded-2xl bg-white p-3 ring-1 ring-black/5">
              <div className="size-20 shrink-0 overflow-hidden rounded-xl bg-mist">{l.cover?.thumb && <img src={l.cover.thumb} alt="" className="size-full object-cover" />}</div>
              <div className="min-w-0 flex-1">
                <p className="flex flex-wrap items-center gap-2"><span className={`rounded px-2 py-0.5 text-xs font-bold ${STATUS[l.status][1]}`}>{STATUS[l.status][0]}</span><b className="truncate">{l.title}</b></p>
                <p className="text-sm">{priceText(l)} · {l.category?.name}</p>
                <p className="flex gap-3 text-xs text-neutral-500"><span className="flex items-center gap-1"><Eye size={12} />{l.views}</span><span className="flex items-center gap-1"><MessageCircle size={12} />{l.chats_count}</span>{l.expires_at && l.status === 'active' && <span>Vence {new Date(l.expires_at).toLocaleDateString('pt-BR')}</span>}</p>
                {l.status === 'review' && l.review_reasons && <p className="mt-1 text-xs text-amber-900">Em análise: {l.review_reasons.join('; ')}</p>}
                {l.status === 'removed' && l.removed_reason && <p className="mt-1 text-xs text-red-700">Motivo: {l.removed_reason}</p>}
              </div>
              <div className="flex flex-wrap gap-1">
                <Link to={`/anunciar/${l.id}`} className="btn-ghost min-h-10 border border-neutral-300 px-3 text-sm"><Pencil size={16} /> Editar</Link>
                {['paused', 'expired'].includes(l.status) && <button onClick={() => act.mutate({ id: l.id, a: 'publish' })} className="btn-primary min-h-10 px-3 text-sm"><Send size={16} /> Publicar</button>}
                {l.status === 'active' && <button disabled={!!l.can_bump_at && new Date(l.can_bump_at) > new Date()} title={l.can_bump_at && new Date(l.can_bump_at) > new Date() ? `Disponível em ${new Date(l.can_bump_at).toLocaleDateString('pt-BR')}` : 'Volta para o topo da busca'} onClick={() => act.mutate({ id: l.id, a: 'bump' })} className="btn-ghost min-h-10 px-3 text-sm"><ArrowUpCircle size={16} /> Subir</button>}
                {l.status === 'active' && <button onClick={() => act.mutate({ id: l.id, a: 'pause' })} className="btn-ghost min-h-10 px-3 text-sm"><Pause size={16} /> Pausar</button>}
                {['active', 'paused'].includes(l.status) && <button onClick={() => act.mutate({ id: l.id, a: 'sold' })} className="btn-ghost min-h-10 px-3 text-sm">Negociado</button>}
                <button onClick={() => { if (confirm('Apagar este anúncio?')) act.mutate({ id: l.id, a: 'remove' }) }} className="btn-ghost min-h-10 px-3 text-sm text-red-700" aria-label="Apagar"><Trash2 size={16} /></button>
              </div>
            </li>
          ))}
        </ul>
      </div>
    </Gate>
  )
}

/** /anunciar e /anunciar/:id */
export function EditorPage() {
  const { id } = useParams()
  const lid = id ? Number(id) : null
  const navigate = useNavigate()
  const qc = useQueryClient()
  const c = useCatalog()
  const profile = useProfile()
  const q = useQuery({ queryKey: ['gmine', lid], queryFn: () => api<{ data: Mine }>(`/gambiras/me/listings/${lid}`), enabled: !!lid, refetchInterval: (x) => (x.state.data?.data.photos.some((p) => p.status === 'processing') ? 2000 : false) })
  const m = q.data?.data
  const [f, setF] = useState({ cat: '', deal: 'sale' as Deal, title: '', description: '', price: '', negotiable: true, accepts_trade: false, trade_wishes: '', condition: 'good', delivery: ['meet'] as string[], municipality_id: '', region: '', neighborhood: '' })
  const [pin, setPin] = useState<{ lat: number; lng: number } | null>(null)
  useEffect(() => {
    if (m) {
      setF({ cat: String(m.gambira_category_id), deal: m.deal, title: m.title, description: m.description, price: m.price_cents ? (m.price_cents / 100).toLocaleString('pt-BR') : '', negotiable: m.negotiable, accepts_trade: m.accepts_trade, trade_wishes: m.trade_wishes ?? '', condition: m.condition ?? 'good', delivery: m.delivery, municipality_id: String(m.municipality_id), region: m.administrative_region_id ? String(m.administrative_region_id) : '', neighborhood: m.neighborhood ?? '' })
      setPin(m.lat !== null && m.lng !== null ? { lat: m.lat, lng: m.lng } : null)
    } else if (profile.data?.data?.municipality_id && !f.municipality_id) setF((s) => ({ ...s, municipality_id: String(profile.data!.data!.municipality_id) }))
  }, [m?.id, profile.data]) // eslint-disable-line react-hooks/exhaustive-deps
  const cat = c?.categories.find((k) => String(k.id) === f.cat)
  const deal: Deal = cat?.services ? 'service' : f.deal === 'service' ? 'sale' : f.deal
  const regions = useMemo(() => c?.regions.filter((r) => String(r.municipality_id) === f.municipality_id) ?? [], [c, f.municipality_id])
  const muni = c?.municipalities.find((x) => String(x.id) === f.municipality_id)
  const cents = () => { const v = Number(f.price.replace(/\./g, '').replace(',', '.')); return f.price.trim() && Number.isFinite(v) ? Math.round(v * 100) : null }
  const body = () => ({
    gambira_category_id: Number(f.cat), deal, title: f.title, description: f.description, price_cents: ['sale', 'service'].includes(deal) ? cents() : null,
    negotiable: f.negotiable, accepts_trade: deal === 'sale' ? f.accepts_trade : deal === 'trade', trade_wishes: deal === 'trade' || f.accepts_trade ? f.trade_wishes || null : null,
    condition: cat?.services ? null : f.condition, delivery: f.delivery, municipality_id: Number(f.municipality_id), administrative_region_id: f.region ? Number(f.region) : null, neighborhood: f.neighborhood || null, lat: pin?.lat ?? null, lng: pin?.lng ?? null,
  })
  const save = useMutation({
    mutationFn: () => (lid ? api<{ data: Mine }>(`/gambiras/me/listings/${lid}`, { method: 'PATCH', body: body() }) : api<{ data: Mine }>('/gambiras/me/listings', { method: 'POST', body: body() })),
    onSuccess: (r) => { void qc.invalidateQueries({ queryKey: ['gmine'] }); if (!lid) navigate(`/anunciar/${r.data.id}#fotos`, { replace: true }) },
  })
  const publish = useMutation({ mutationFn: () => api<{ data: Mine }>(`/gambiras/me/listings/${lid}/publish`, { method: 'POST' }), onSuccess: () => { void qc.invalidateQueries({ queryKey: ['gmine'] }); navigate('/meus-anuncios') } })
  const err = save.error as (Error & { code?: string }) | null
  const box = 'space-y-4 rounded-3xl bg-white p-5 ring-1 ring-black/5'
  useEffect(() => { document.title = `${lid ? 'Editar' : 'Novo'} anúncio | Gambiras da Quebrada` }, [lid])

  return (
    <Gate>
      <div className="mx-auto max-w-3xl space-y-5 px-3 py-6 sm:px-4">
        <h1 className="text-3xl font-black">{lid ? 'Editar anúncio' : 'Anunciar grátis'}</h1>
        {m && <p className="text-sm">Situação: <b>{STATUS[m.status][0]}</b></p>}
        <form onSubmit={(e) => { e.preventDefault(); save.mutate() }} className="space-y-5">
          <section className={box}>
            <h2 className="text-lg font-black">1. Categoria</h2>
            <div className="grid grid-cols-3 gap-2 sm:grid-cols-5">
              {c?.categories.map((k) => <button type="button" key={k.id} onClick={() => setF({ ...f, cat: String(k.id) })} aria-pressed={f.cat === String(k.id)} className={`flex flex-col items-center gap-1 rounded-xl border-2 p-2 text-center text-[11px] font-bold ${f.cat === String(k.id) ? 'border-ink bg-brand' : 'border-transparent bg-mist'}`}><CatIcon name={k.icon} size={20} />{k.name}</button>)}
            </div>
            <p className="text-xs text-neutral-500">Carro, moto e imóvel não entram aqui. Veículos: <a href={ECOSYSTEM.carangos.url} className="underline">Carangos da Quebrada</a>. Imóveis: <a href={ECOSYSTEM.imoveis.url} className="underline">Imóveis da Quebrada</a>.</p>
          </section>

          {!cat?.services && (
            <section className={box}>
              <h2 className="text-lg font-black">2. Que tipo de negócio?</h2>
              <div className="grid grid-cols-3 gap-2">
                {([['sale', 'Vender', 'Com preço'], ['trade', 'Gambira', 'Só troca'], ['donation', 'Doar', 'De graça']] as const).map(([v, t, s]) => <button type="button" key={v} onClick={() => setF({ ...f, deal: v })} aria-pressed={deal === v} className={`rounded-xl border-2 p-3 text-left ${deal === v ? 'border-ink bg-brand' : 'border-transparent bg-mist'}`}><b className="block">{t}</b><span className="text-xs">{s}</span></button>)}
              </div>
            </section>
          )}

          <section className={box}>
            <h2 className="text-lg font-black">{cat?.services ? '2' : '3'}. Sobre o {cat?.services ? 'serviço' : 'produto'}</h2>
            <label className="block text-sm font-semibold">Título<input required minLength={5} maxLength={80} value={f.title} onChange={(e) => setF({ ...f, title: e.target.value })} placeholder={cat?.services ? 'Ex.: Frete e pequenas mudanças em Ceilândia' : 'Ex.: PS4 slim 1TB com 2 controles'} className="field mt-1" /></label>
            <label className="block text-sm font-semibold">Descrição<textarea required minLength={10} maxLength={4000} rows={5} value={f.description} onChange={(e) => setF({ ...f, description: e.target.value })} placeholder="Conte o estado, o que acompanha, defeitos, por que está vendendo…" className="field mt-1 min-h-32 py-2" /></label>
            {!cat?.services && deal !== 'donation' && <label className="block text-sm font-semibold">Estado<select value={f.condition} onChange={(e) => setF({ ...f, condition: e.target.value })} className="field mt-1">{c && Object.entries(c.conditions).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></label>}
            {['sale', 'service'].includes(deal) && (
              <div className="grid gap-3 sm:grid-cols-2">
                <label className="block text-sm font-semibold">{deal === 'service' ? 'Preço (opcional)' : 'Preço (R$)'}<input required={deal === 'sale'} inputMode="decimal" value={f.price} onChange={(e) => setF({ ...f, price: e.target.value })} placeholder="350" className="field mt-1" /></label>
                <label className="flex items-center gap-2 self-end pb-3 text-sm"><input type="checkbox" className="size-4 accent-ink" checked={f.negotiable} onChange={(e) => setF({ ...f, negotiable: e.target.checked })} /> Aceito proposta</label>
              </div>
            )}
            {deal === 'sale' && <label className="flex items-center gap-2 text-sm font-semibold"><input type="checkbox" className="size-4 accent-ink" checked={f.accepts_trade} onChange={(e) => setF({ ...f, accepts_trade: e.target.checked })} /> Também topo gambira (troca)</label>}
            {(deal === 'trade' || (deal === 'sale' && f.accepts_trade)) && <label className="block text-sm font-semibold">O que você topa receber?<input required={deal === 'trade'} maxLength={300} value={f.trade_wishes} onChange={(e) => setF({ ...f, trade_wishes: e.target.value })} placeholder="Ex.: celular Android, bike aro 29, ferramentas" className="field mt-1" /></label>}
            <fieldset><legend className="mb-1 text-sm font-semibold">Entrega</legend><div className="flex flex-wrap gap-3 text-sm">{c && Object.entries(c.delivery).map(([k, v]) => <label key={k} className="flex items-center gap-2"><input type="checkbox" className="size-4 accent-ink" checked={f.delivery.includes(k)} onChange={() => setF({ ...f, delivery: f.delivery.includes(k) ? f.delivery.filter((x) => x !== k) : [...f.delivery, k] })} /> {v}</label>)}</div></fieldset>
          </section>

          <section className={box}>
            <h2 className="text-lg font-black">Onde?</h2>
            <div className="grid gap-3 sm:grid-cols-3">
              <label className="text-sm font-semibold">Cidade<select required value={f.municipality_id} onChange={(e) => setF({ ...f, municipality_id: e.target.value, region: '' })} className="field mt-1"><option value="">Escolha</option>{c?.municipalities.map((x) => <option key={x.id} value={x.id}>{x.name} - {x.uf}</option>)}</select></label>
              {regions.length > 0 && <label className="text-sm font-semibold">Região<select value={f.region} onChange={(e) => setF({ ...f, region: e.target.value })} className="field mt-1"><option value="">Escolha</option>{regions.map((r) => <option key={r.id} value={r.id}>{r.name}</option>)}</select></label>}
              <label className="text-sm font-semibold">Bairro / setor<input maxLength={80} value={f.neighborhood} onChange={(e) => setF({ ...f, neighborhood: e.target.value })} className="field mt-1" /></label>
            </div>
            <p className="text-sm text-neutral-600">Toque no mapa perto de onde você está (opcional). O anúncio mostra só uma área de ~500 m e sugere o terminal de ônibus mais perto como ponto de encontro.</p>
            <PinPicker value={pin} center={muni?.center_lat ? [Number(muni.center_lng), Number(muni.center_lat)] : null} onChange={setPin} />
          </section>

          {err && <p role="alert" className="rounded-xl bg-red-50 p-3 text-sm text-red-800">{err.message}{err.message.includes('Imóveis da Quebrada') && <> <a href={ECOSYSTEM.imoveis.url + '/anunciar'} className="font-bold underline">Anunciar lá</a></>}{err.message.includes('Carangos da Quebrada') && <> <a href={ECOSYSTEM.carangos.url + '/vender'} className="font-bold underline">Anunciar lá</a></>}</p>}
          {save.isSuccess && lid && <p className="rounded bg-[#0aac23]/10 p-3 text-sm font-semibold">Salvo.</p>}
          <button className="btn-dark" disabled={save.isPending || !f.cat}>{lid ? 'Salvar alterações' : 'Continuar para as fotos'}</button>
        </form>

        {lid && m && (
          <section id="fotos" className={box}>
            <h2 className="text-lg font-black">Fotos</h2>
            <PhotoUploader listingId={lid} photos={m.photos} />
          </section>
        )}
        {lid && m && ['paused', 'expired'].includes(m.status) && (
          <div className="flex flex-wrap items-center gap-3">
            <button onClick={() => publish.mutate()} disabled={publish.isPending} className="btn-primary"><Send size={18} /> Publicar anúncio</button>
            <span className="text-sm text-neutral-600">Fica no ar por 30 dias. Pode subir para o topo de graça a cada 7 dias.</span>
            {publish.error && <p role="alert" className="w-full rounded bg-red-50 p-2 text-sm text-red-800">{(publish.error as Error).message}</p>}
          </div>
        )}
      </div>
    </Gate>
  )
}

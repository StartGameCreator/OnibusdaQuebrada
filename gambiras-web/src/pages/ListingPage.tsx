import { useEffect, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router'
import { useMutation, useQuery } from '@tanstack/react-query'
import { BadgeCheck, Bus, ChevronRight, Flag, MapPin, MessageCircle, Package, Pencil, Repeat2, Share2, ShieldAlert, Star, Truck } from 'lucide-react'
import { api } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { Gallery } from '@/components/Gallery'
import { LocationMap } from '@/components/LocationMap'
import { FavoriteButton, ListingCard } from '@/components/ListingCard'
import { ago, CatIcon, priceText, useCatalog } from '@/lib'
import { ECOSYSTEM } from '@/ecosystem'
import type { Detail, Seller } from '@/types'

export function Stars({ value, count }: { value: number | null; count: number }) {
  if (!value) return <span className="text-xs text-neutral-500">Sem avaliações ainda</span>
  return <span className="inline-flex items-center gap-1 text-sm" aria-label={`Nota ${value} de 5, ${count} avaliações`}><Star size={14} className="fill-brand text-brand" /><b>{value.toLocaleString('pt-BR')}</b><span className="text-neutral-500">({count})</span></span>
}

export function SellerCard({ s }: { s: Seller }) {
  return (
    <Link to={`/perfil/${s.user_id}`} className="flex items-center gap-3 rounded-2xl bg-white p-4 ring-1 ring-black/5 hover:ring-ink">
      {s.photo_url ? <img src={s.photo_url} alt="" referrerPolicy="no-referrer" className="size-12 rounded-full object-cover" /> : <span className="grid size-12 place-items-center rounded-full bg-ink text-lg font-black text-brand">{s.name[0]}</span>}
      <span className="min-w-0 flex-1">
        <span className="block font-bold">{s.name}</span>
        <Stars value={s.rating} count={s.ratings_count} />
        <span className="block text-xs text-neutral-500">{s.deals_count} negócio(s) fechado(s) · na Gambiras desde {s.member_since}{s.city && ` · ${s.city}`}</span>
        {s.new_account && <span className="mt-1 inline-block rounded bg-amber-100 px-1.5 text-[11px] font-bold text-amber-900">Conta nova</span>}
      </span>
      <ChevronRight size={18} />
    </Link>
  )
}

export function ListingPage() {
  const { slugId = '' } = useParams()
  const id = Number(slugId.split('-').pop())
  const navigate = useNavigate()
  const token = useAuthStore((s) => s.token)
  const c = useCatalog()
  const q = useQuery({ queryKey: ['listing', id], queryFn: () => api<{ data: Detail }>(`/gambiras/${id}`), enabled: id > 0, retry: false })
  const l = q.data?.data
  const chat = useMutation({ mutationFn: () => api<{ data: { id: number } }>(`/gambiras/me/listings/${id}/chat`, { method: 'POST' }), onSuccess: (r) => navigate(`/chat/${r.data.id}`) })
  const [reporting, setReporting] = useState(false)
  const [reason, setReason] = useState('scam')
  const report = useMutation({ mutationFn: () => api(`/gambiras/${id}/report`, { method: 'POST', body: { reason } }) })
  useEffect(() => { if (l) document.title = `${l.title} · ${priceText(l)} | Gambiras da Quebrada` }, [l])

  if (q.isLoading) return <div className="mx-auto max-w-6xl animate-pulse px-4 py-6"><div className="h-[420px] rounded-2xl bg-white" /></div>
  if (q.error || !l) return <div className="mx-auto max-w-xl px-4 py-16 text-center"><h1 className="text-3xl font-black">Anúncio não encontrado</h1><Link to="/busca" className="btn-dark mt-6">Ver outros anúncios</Link></div>
  const startChat = () => { if (!token) { navigate('/entrar?volta=' + encodeURIComponent(location.pathname)); return } chat.mutate() }
  const where = [l.neighborhood, l.region && l.region !== l.neighborhood ? l.region : null, l.municipality].filter(Boolean).join(', ')

  return (
    <div className="mx-auto max-w-6xl px-3 py-4 sm:px-4 sm:py-6">
      <nav aria-label="Caminho" className="mb-3 flex flex-wrap items-center gap-1 text-sm text-neutral-500"><Link to="/" className="hover:underline">Início</Link><ChevronRight size={14} />{l.category && <Link to={`/categoria/${l.category.slug}`} className="hover:underline">{l.category.name}</Link>}</nav>
      {l.status !== 'active' && <p className="mb-3 rounded-xl bg-neutral-800 p-3 text-center font-bold text-white">{l.status === 'sold' ? 'Este anúncio já foi negociado.' : l.status === 'review' ? 'Anúncio em análise pela moderação (só você vê).' : 'Este anúncio não está no ar.'}</p>}
      <div className="grid gap-6 lg:grid-cols-[1fr_360px]">
        <div className="min-w-0 space-y-6">
          <Gallery photos={l.photos} title={l.title} />
          <section className="rounded-2xl bg-white p-5 ring-1 ring-black/5">
            <h2 className="mb-2 text-lg font-black">Descrição</h2>
            <p className="whitespace-pre-line leading-relaxed">{l.description}</p>
            <dl className="mt-4 grid grid-cols-2 gap-3 text-sm sm:grid-cols-3">
              {l.category && <div className="rounded-xl bg-mist p-3"><dt className="text-xs text-neutral-500">Categoria</dt><dd className="flex items-center gap-1 font-bold"><CatIcon name={l.category.icon} size={14} />{l.category.name}</dd></div>}
              {l.condition_label && <div className="rounded-xl bg-mist p-3"><dt className="text-xs text-neutral-500">Estado</dt><dd className="font-bold">{l.condition_label}</dd></div>}
              <div className="rounded-xl bg-mist p-3"><dt className="text-xs text-neutral-500">Entrega</dt><dd className="font-bold">{l.delivery.map((d) => c?.delivery[d] ?? d).join(', ') || 'Combinar'}</dd></div>
            </dl>
          </section>
          {l.accepts_trade && (
            <section className="rounded-2xl bg-brand p-5">
              <h2 className="flex items-center gap-2 text-lg font-black"><Repeat2 /> Topa gambira</h2>
              <p className="mt-1">{l.trade_wishes ? <>Aceita trocar por: <b>{l.trade_wishes}</b></> : 'O anunciante aceita propostas de troca.'}</p>
              <p className="mt-2 text-sm">No chat, toque em <b>Propor gambira</b> e escolha um anúncio seu para oferecer.</p>
            </section>
          )}
          {l.point && (
            <section className="rounded-2xl bg-white p-5 ring-1 ring-black/5">
              <h2 className="mb-1 flex items-center gap-2 text-lg font-black"><MapPin /> Onde está</h2>
              <p className="mb-3 text-sm text-neutral-600">{where}. Área aproximada: o endereço de ninguém aparece aqui.</p>
              <LocationMap point={{ ...l.point, exact: false }} />
            </section>
          )}
          {l.meeting_points.length > 0 && (
            <section className="rounded-2xl bg-ink p-5 text-paper">
              <h2 className="flex items-center gap-2 text-lg font-black"><Bus className="text-brand" /> Ponto de encontro seguro</h2>
              <p className="mt-1 text-sm text-neutral-300">Terminais de ônibus perto do anúncio: lugar movimentado, com gente e câmera, e fácil de chegar.</p>
              <ul className="mt-3 space-y-2">{l.meeting_points.map((m) => <li key={m.id} className="flex items-center justify-between gap-3 rounded-xl bg-white/10 p-3"><span><b className="block">{m.name}</b><span className="text-xs text-neutral-400">{m.address ?? ''} · {m.distance_km.toLocaleString('pt-BR')} km</span></span><a href={`${ECOSYSTEM.onibus.url}/mapa?lat=${m.lat}&lng=${m.lng}`} className="shrink-0 rounded-lg bg-brand px-3 py-1.5 text-sm font-bold text-ink">Como chegar</a></li>)}</ul>
            </section>
          )}
        </div>

        <aside className="space-y-4 lg:sticky lg:top-24 lg:self-start">
          <div className="rounded-2xl bg-white p-5 ring-1 ring-black/5">
            <div className="flex items-start justify-between gap-2">
              <p className={`text-3xl font-black tracking-tight ${l.deal === 'donation' ? 'text-[#0a7d1b]' : ''}`}>{priceText(l)}</p>
              <div className="flex gap-2"><button onClick={() => { void (navigator.share ? navigator.share({ title: l.title, url: location.href }) : navigator.clipboard?.writeText(location.href)) }} aria-label="Compartilhar" className="grid size-9 place-items-center rounded-full bg-white shadow ring-1 ring-black/10"><Share2 size={18} /></button><FavoriteButton id={l.id} initial={l.favorite} className="ring-1 ring-black/10" /></div>
            </div>
            {l.deal === 'sale' && l.negotiable && <p className="text-sm text-neutral-500">Aceita proposta</p>}
            <h1 className="mt-2 text-xl font-bold leading-snug">{l.title}</h1>
            <p className="mt-1 flex items-center gap-1 text-sm text-neutral-500"><MapPin size={14} /> {where} · {ago(l.published_at)}</p>
            {l.mine ? (
              <Link to={`/anunciar/${l.id}`} className="btn-dark mt-4 w-full"><Pencil size={18} /> Editar meu anúncio</Link>
            ) : l.status === 'active' && (
              <div className="mt-4 space-y-2">
                <button onClick={startChat} disabled={chat.isPending} className="btn w-full bg-ink text-brand hover:bg-neutral-800"><MessageCircle size={20} /> {l.deal === 'donation' ? 'Quero! Chamar no chat' : 'Chamar no chat'}</button>
                {l.accepts_trade && <button onClick={startChat} className="btn-primary w-full"><Repeat2 size={20} /> Propor gambira</button>}
                {chat.error && <p role="alert" className="rounded bg-red-50 p-2 text-sm text-red-800">{(chat.error as Error).message}</p>}
              </div>
            )}
            <ul className="mt-4 space-y-1 text-xs text-neutral-500">{l.delivery.includes('ship') && <li className="flex items-center gap-1"><Package size={12} /> Envia pelos Correios</li>}{l.delivery.includes('deliver') && <li className="flex items-center gap-1"><Truck size={12} /> Entrega na região</li>}</ul>
          </div>
          {l.seller && <SellerCard s={l.seller} />}
          <p className="flex gap-2 rounded-2xl border border-amber-300 bg-amber-50 p-3 text-xs text-amber-900"><ShieldAlert size={16} className="shrink-0" /><span>Converse só pelo chat do site, veja o produto antes de pagar e nunca faça Pix "pra segurar". <Link to="/seguranca" className="font-bold underline">Dicas</Link></span></p>
          <div className="text-sm text-neutral-500">
            <span>Código {l.id} · {l.views} visualizações</span>
            {!l.mine && (report.isSuccess ? <p className="text-[#0a7d1b]">Denúncia enviada. Obrigado!</p> : reporting ? (
              <p className="mt-1 flex flex-wrap items-center gap-2"><select value={reason} onChange={(e) => setReason(e.target.value)} className="rounded border border-neutral-300 px-1 py-0.5">{c && Object.entries(c.report_reasons).filter(([k]) => k !== 'harassment').map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select><button onClick={() => report.mutate()} className="font-semibold text-red-700 underline">Enviar</button></p>
            ) : <button onClick={() => setReporting(true)} className="mt-1 flex items-center gap-1 hover:text-red-700"><Flag size={14} /> Denunciar anúncio</button>)}
          </div>
        </aside>
      </div>
      {l.more_from_seller.length > 0 && (
        <section className="mt-10"><h2 className="mb-3 flex items-center gap-2 text-xl font-black"><BadgeCheck /> Mais deste anunciante</h2><div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">{l.more_from_seller.map((x) => <ListingCard key={x.id} c={x} />)}</div></section>
      )}
    </div>
  )
}

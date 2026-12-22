import { Suspense, lazy, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { AtSign, BellRing, CalendarPlus, Clock, MapPin, MessageCircle, Navigation, Users } from 'lucide-react'
import { api, googleLoginUrl } from '@/services/api'
import { DAYS, ago, brl, mins } from '@/services/format'
import { useMe } from '@/services/session'
import type { Post, ShopFull } from '@/services/types'
import { PostTile } from '@/components/Cards'
import { PostViewer, ReportButton } from '@/components/PostViewer'
import { Avatar, ErrorNote, Modal, Spinner, Stars } from '@/components/Ui'

// O mapa só é baixado quando a barbearia tem localização.
const ShopMap = lazy(() => import('@/components/ShopMap').then((m) => ({ default: m.ShopMap })))

export function ShopPage() {
  const { slug } = useParams()
  const { logged } = useMe()
  const qc = useQueryClient()
  const nav = useNavigate()
  const r = useQuery({ queryKey: ['bb-shop', slug], queryFn: () => api<{ data: ShopFull }>(`/barbeiros/barbearias/${slug}`) })
  const [post, setPost] = useState<Post | null>(null)
  const [queueOpen, setQueueOpen] = useState(false)
  const follow = useMutation({ mutationFn: (offers: boolean) => api(`/barbeiros/barbearias/${slug}/seguir`, { method: 'POST', body: { offers } }),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['bb-shop', slug] }) })
  const unfollow = useMutation({ mutationFn: () => api(`/barbeiros/barbearias/${slug}/seguir`, { method: 'DELETE' }), onSuccess: () => qc.invalidateQueries({ queryKey: ['bb-shop', slug] }) })
  if (r.isLoading) return <Spinner />
  if (r.error) return <div className="mx-auto max-w-3xl px-4 py-16"><ErrorNote error={r.error} /></div>
  const s = r.data!.data
  const byCat = Object.entries(s.categories).map(([k, l]) => [l, s.services.filter((x) => x.category === k)] as const).filter(([, l]) => l.length)
  const barbers = s.team.filter((t) => t.takes_bookings)

  return (
    <>
      <section className="relative bg-ink text-cream">
        <div className="absolute inset-0">{s.cover ? <img src={s.cover} alt="" className="h-full w-full object-cover opacity-40" /> : <div className="grain h-full" />}
          <div className="absolute inset-0 bg-gradient-to-t from-ink via-ink/60 to-ink/20" /></div>
        <div className="relative mx-auto max-w-7xl px-4 pb-10 pt-24 md:pt-36">
          <div className="flex flex-wrap items-end gap-5">
            {s.logo && <img src={s.logo} alt="" className="h-24 w-24 border-4 border-ink bg-white object-cover shadow-xl md:h-28 md:w-28" />}
            <div className="min-w-0 flex-1">
              <p className="kicker flex flex-wrap items-center gap-2 text-brand">{s.open_now ? 'Aberta agora' : 'Fechada agora'}{s.queue.open && <span className="flex items-center gap-1 text-cream"><Users className="h-3 w-3" />fila aberta</span>}</p>
              <h1 className="display mt-1 text-5xl font-bold leading-none md:text-6xl">{s.name}</h1>
              <p className="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-cream/75">
                <span className="flex items-center gap-1"><MapPin className="h-4 w-4" />{[s.address, s.neighborhood, s.city].filter(Boolean).join(' · ')}</span>
                {s.rating_count > 0 && <span className="flex items-center gap-1.5"><Stars value={s.rating_avg} />{s.rating_avg?.toFixed(1)} ({s.rating_count})</span>}
              </p>
            </div>
            <div className="flex w-full flex-wrap gap-2 md:w-auto">
              <Link to={`/b/${s.slug}/agendar`} className="btn-brass flex-1 md:flex-none"><CalendarPlus className="h-4 w-4" />Marcar horário</Link>
              {s.queue.open && <button type="button" onClick={() => setQueueOpen(true)} className="btn-line flex-1 text-cream md:flex-none"><Users className="h-4 w-4" />Entrar na fila{s.queue.waiting != null && ` · ${s.queue.waiting}`}</button>}
            </div>
          </div>
        </div>
        <div className="h-1.5 pole" aria-hidden />
      </section>

      <div className="mx-auto grid max-w-7xl gap-10 px-4 py-10 lg:grid-cols-[1fr_22rem]">
        <div className="space-y-12">
          {s.photos.length > 0 && <div className="-mx-4 flex snap-x gap-2 overflow-x-auto px-4 md:mx-0 md:grid md:grid-cols-3 md:px-0">{s.photos.slice(0, 6).map((p) => <img key={p.id} src={p.thumb} alt="" loading="lazy" className="aspect-[4/3] w-72 shrink-0 snap-start object-cover md:w-auto" />)}</div>}
          {s.about && <p className="max-w-2xl whitespace-pre-line text-lg leading-relaxed text-neutral-700">{s.about}</p>}

          <section aria-labelledby="servicos">
            <h2 id="servicos" className="display mb-4 text-3xl font-bold">Serviços</h2>
            <div className="space-y-6">
              {byCat.map(([cat, list]) => (
                <div key={cat}>
                  <p className="kicker mb-2 text-neutral-500">{cat}</p>
                  <ul className="card divide-y divide-line">{list.map((x) => (
                    <li key={x.id} className="flex items-center gap-4 p-4">
                      <div className="min-w-0 flex-1"><p className="font-semibold">{x.name}</p>{x.description && <p className="text-sm text-neutral-600">{x.description}</p>}
                        <p className="mt-0.5 flex items-center gap-1 text-xs text-neutral-500"><Clock className="h-3 w-3" />{mins(x.duration_min)}</p></div>
                      <p className="display text-xl font-semibold">{x.price_from && <span className="mr-1 text-xs font-normal normal-case text-neutral-500">a partir de</span>}{brl(x.price_cents)}</p>
                      <button type="button" onClick={() => nav(`/b/${s.slug}/agendar?s=${x.id}`)} className="btn-ink btn-sm">Marcar</button>
                    </li>))}</ul>
                </div>
              ))}
            </div>
          </section>

          {barbers.length > 0 && (
            <section aria-labelledby="equipe">
              <h2 id="equipe" className="display mb-4 text-3xl font-bold">Barbeiros</h2>
              <div className="grid grid-cols-2 gap-4 sm:grid-cols-3">{barbers.map((t) => (
                <Link key={t.id} to={`/b/${s.slug}/agendar?barbeiro=${t.id}`} className="group card overflow-hidden">
                  <div className="aspect-square overflow-hidden bg-coal">{t.photo ? <img src={t.photo} alt="" className="h-full w-full object-cover grayscale transition duration-500 group-hover:scale-105 group-hover:grayscale-0" />
                    : <div className="grain grid h-full place-items-center"><span className="display text-5xl font-bold text-cream/20">{t.name.slice(0, 1)}</span></div>}</div>
                  <div className="p-3"><p className="display text-lg font-semibold">{t.name}</p>{t.bio && <p className="line-clamp-2 text-xs text-neutral-600">{t.bio}</p>}</div>
                </Link>))}</div>
            </section>
          )}

          {s.feed.length > 0 && (
            <section aria-labelledby="cortes"><h2 id="cortes" className="display mb-4 text-3xl font-bold">Cortes daqui</h2>
              <div className="grid grid-cols-3 gap-1.5">{s.feed.map((p) => <PostTile key={p.id} p={p} onOpen={setPost} />)}</div></section>
          )}

          <section aria-labelledby="avaliacoes">
            <h2 id="avaliacoes" className="display mb-4 text-3xl font-bold">Avaliações</h2>
            {s.rating_count === 0 ? <p className="text-neutral-600">Ainda sem avaliações. Só quem foi atendido com horário marcado aqui pode avaliar.</p> : (
              <div className="grid gap-6 md:grid-cols-[12rem_1fr]">
                <div><p className="display text-6xl font-bold">{s.rating_avg?.toFixed(1)}</p><Stars value={s.rating_avg} size={18} /><p className="mt-1 text-sm text-neutral-500">{s.rating_count} avaliações</p>
                  <ul className="mt-3 space-y-1">{[5, 4, 3, 2, 1].map((n) => { const v = s.rating_dist[n] ?? 0; return (
                    <li key={n} className="flex items-center gap-2 text-xs"><span className="w-3">{n}</span><span className="h-1.5 flex-1 bg-line"><span className="block h-full bg-brand" style={{ width: `${(100 * v) / s.rating_count}%` }} /></span><span className="w-5 text-right text-neutral-500">{v}</span></li>) })}</ul></div>
                <ul className="space-y-4">{s.reviews.map((v) => (
                  <li key={v.id} className="border-b border-line pb-4">
                    <div className="flex items-center gap-2"><Avatar name={v.author.name} url={v.author.avatar_url} size={28} /><b className="text-sm">{v.author.name}</b><Stars value={v.rating} size={12} /><span className="text-xs text-neutral-500">{ago(v.at)}</span><span className="ml-auto"><ReportButton type="review" id={v.id} small /></span></div>
                    {v.comment && <p className="mt-2 text-sm">{v.comment}</p>}
                    {v.reply && <p className="mt-2 border-l-2 border-brand pl-3 text-sm text-neutral-600"><b className="text-ink">Resposta da barbearia:</b> {v.reply}</p>}
                  </li>))}</ul>
              </div>
            )}
          </section>
        </div>

        <aside className="space-y-5 lg:sticky lg:top-24 lg:self-start">
          <div className="card p-5">
            <p className="kicker text-neutral-500">Horário de funcionamento</p>
            <ul className="mt-3 space-y-1.5 text-sm">{DAYS.map(([k, l]) => { const h = s.hours[k] ?? []; return (
              <li key={k} className="flex justify-between"><span>{l}</span><span className={h.length ? 'font-medium' : 'text-neutral-400'}>{h.length ? h.map((x) => x.join('–')).join(', ') : 'Fechado'}</span></li>) })}</ul>
          </div>
          {(s.lat != null && s.lng != null) || s.google_maps_url ? (
            <div className="card overflow-hidden">
              {s.lat != null && s.lng != null && <Suspense fallback={<div className="h-56 bg-cream" />}><ShopMap lat={Number(s.lat)} lng={Number(s.lng)} name={s.name} /></Suspense>}
              <div className="flex flex-wrap gap-2 p-4">
                {s.lat != null && s.lng != null && <a href={`https://www.google.com/maps/dir/?api=1&destination=${Number(s.lat)},${Number(s.lng)}`} target="_blank" rel="noopener noreferrer nofollow" className="btn-ink btn-sm flex-1"><Navigation className="h-4 w-4" />Como chegar</a>}
                {s.google_maps_url && <a href={s.google_maps_url} target="_blank" rel="noopener noreferrer nofollow" className="btn-line btn-sm flex-1"><MapPin className="h-4 w-4" />Ver no Google</a>}
              </div>
            </div>
          ) : null}
          <div className="card space-y-2 p-5 text-sm">
            {s.whatsapp && <a href={`https://wa.me/${s.whatsapp.startsWith('55') ? s.whatsapp : `55${s.whatsapp}`}`} target="_blank" rel="noreferrer" className="flex items-center gap-2 hover:underline"><MessageCircle className="h-4 w-4" />WhatsApp da barbearia</a>}
            {s.instagram && <a href={`https://instagram.com/${s.instagram}`} target="_blank" rel="noreferrer" className="flex items-center gap-2 hover:underline"><AtSign className="h-4 w-4" />@{s.instagram}</a>}
            <p className="pt-2 text-xs text-neutral-500">Cancelamento pelo site até {s.booking.cancel_window_hours} h antes.{s.booking.deposit && ` Esta barbearia cobra sinal online (${s.booking.deposit.mode === 'full' ? 'valor total' : `${s.booking.deposit.bp / 100}%`}) para confirmar o horário.`}</p>
          </div>
          <div className="bg-ink p-5 text-cream">
            <p className="display flex items-center gap-2 text-lg font-semibold"><BellRing className="h-4 w-4 text-brand" />Ofertas desta barbearia</p>
            {!logged ? <><p className="mt-1 text-sm text-cream/70">Entre para seguir e receber descontos quando ela mandar.</p><a href={googleLoginUrl()} className="btn-brass btn-sm mt-3">Entrar</a></>
              : s.me?.following ? (
                <div className="mt-2 space-y-2 text-sm">
                  <label className="flex items-center gap-2"><input type="checkbox" checked={s.me.offers} onChange={(e) => follow.mutate(e.target.checked)} />Quero receber ofertas e cupons</label>
                  <button type="button" className="text-xs text-cream/60 underline" onClick={() => unfollow.mutate()}>Deixar de seguir</button>
                </div>
              ) : <><p className="mt-1 text-sm text-cream/70">Os avisos chegam aqui no site. Você sai quando quiser.</p><button type="button" className="btn-brass btn-sm mt-3" onClick={() => follow.mutate(true)}>Seguir e receber ofertas</button></>}
          </div>
        </aside>
      </div>
      <PostViewer post={post} onClose={() => setPost(null)} />
      <QueueJoin open={queueOpen} onClose={() => setQueueOpen(false)} shop={s} />
    </>
  )
}

function QueueJoin({ open, onClose, shop }: { open: boolean; onClose: () => void; shop: ShopFull }) {
  const { logged } = useMe()
  const nav = useNavigate()
  const [service, setService] = useState('')
  const [barber, setBarber] = useState('')
  const join = useMutation({ mutationFn: () => api<{ data: { token: string } }>(`/barbeiros/barbearias/${shop.slug}/fila`, { method: 'POST', body: { service_id: service || null, member_id: barber || null } }),
    onSuccess: (r) => nav(`/fila/${r.data.token}`) })
  return (
    <Modal open={open} onClose={onClose} title="Entrar na fila">
      {!logged ? <div className="space-y-3 text-sm"><p>Entre com a sua conta para pegar a senha e acompanhar a vez pelo celular.</p><a href={googleLoginUrl()} className="btn-brass w-full">Entrar com Google</a></div> : (
        <div className="space-y-3">
          <p className="text-sm text-neutral-600">{shop.queue.waiting ? `${shop.queue.waiting} ${shop.queue.waiting === 1 ? 'pessoa' : 'pessoas'} na sua frente agora.` : 'Ninguém na fila agora.'}</p>
          <label className="block text-sm font-semibold">Serviço<select value={service} onChange={(e) => setService(e.target.value)} className="field mt-1"><option value="">Decido na hora</option>{shop.services.map((x) => <option key={x.id} value={x.id}>{x.name} · {brl(x.price_cents)}</option>)}</select></label>
          <label className="block text-sm font-semibold">Barbeiro<select value={barber} onChange={(e) => setBarber(e.target.value)} className="field mt-1"><option value="">Quem estiver livre primeiro</option>{shop.team.map((x) => <option key={x.id} value={x.id}>{x.name}</option>)}</select></label>
          {join.error && <ErrorNote error={join.error} />}
          <button type="button" className="btn-brass w-full" disabled={join.isPending} onClick={() => join.mutate()}>Pegar minha senha</button>
        </div>
      )}
    </Modal>
  )
}

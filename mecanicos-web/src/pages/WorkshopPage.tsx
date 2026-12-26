import { lazy, Suspense, useEffect, useRef, useState } from 'react'
import { Link, useParams } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { BadgeCheck, CalendarCheck, ChevronLeft, ChevronRight, Facebook, Globe, Instagram, MapPin, Navigation, Phone, Share2, Youtube } from 'lucide-react'
import { api, ApiError } from '@/services/api'
import { useCatalog, useGoogleMark } from '@/services/catalog'
import { brl, DAYS, one, phone, todayKey, zip } from '@/services/format'
import type { Photo, Service, Workshop } from '@/services/types'
import { go, touch } from '@/services/visit'
import { NotFound } from '@/components/NotFound'
import { ReportButton, Reviews } from '@/components/Reviews'
import { InnerRating } from '@/components/Stars'
import { CategoryIcon, ErrorNote, Modal, Spinner, Zap } from '@/components/Ui'
import { VideoCard } from '@/components/VideoCard'
import { Cover, OpenTag } from '@/components/WorkshopCard'
import { useSeo } from '@/components/useSeo'

const WorkshopsMap = lazy(() => import('@/components/WorkshopsMap').then((m) => ({ default: m.WorkshopsMap })))
const EN: Record<string, string> = { mon: 'Monday', tue: 'Tuesday', wed: 'Wednesday', thu: 'Thursday', fri: 'Friday', sat: 'Saturday', sun: 'Sunday' }

/** Schema.org: a nota é só a do Da Quebrada (o Google proíbe publicar a dele). */
function schema(w: Workshop) {
  return {
    '@context': 'https://schema.org', '@type': 'AutoRepair', '@id': w.url, url: w.url, name: w.name, description: w.about ?? undefined, image: w.photos[0]?.url, telephone: w.phone ? `+55${w.phone}` : undefined,
    address: { '@type': 'PostalAddress', streetAddress: w.address, addressLocality: w.city, addressRegion: w.uf, postalCode: w.zip ?? undefined, addressCountry: 'BR' },
    geo: w.lat != null ? { '@type': 'GeoCoordinates', latitude: w.lat, longitude: w.lng } : undefined,
    openingHoursSpecification: DAYS.flatMap(([k]) => (w.hours?.[k] ?? []).map(([a, b]) => ({ '@type': 'OpeningHoursSpecification', dayOfWeek: EN[k], opens: a, closes: b === '24:00' ? '23:59' : b }))),
    aggregateRating: w.rating != null ? { '@type': 'AggregateRating', ratingValue: w.rating, reviewCount: w.reviews, bestRating: 5, worstRating: 1 } : undefined,
    makesOffer: w.services.length ? w.services.map((s) => ({ '@type': 'Offer', itemOffered: { '@type': 'Service', name: s.name, description: s.description ?? undefined } })) : undefined,
  }
}

export function priceText(s: Service): string | null {
  if (s.price_from_cents == null) return null
  return `a partir de ${brl(s.price_from_cents)}`
}

export function WorkshopPage() {
  const { slug = '' } = useParams()
  const cat = useCatalog()
  const r = useQuery({ queryKey: ['shop', slug], queryFn: () => api<{ data: Workshop }>(`/mecanicos/oficinas/${encodeURIComponent(slug)}`, { auth: false }), retry: (n, e) => !(e instanceof ApiError && e.status === 404) && n < 2 })
  const w = r.data?.data
  const seen = useRef('')
  useEffect(() => { if (w && seen.current !== w.slug) { seen.current = w.slug; touch(w.slug, 'views') } }, [w])
  const google = useGoogleMark(w?.slug, !!w?.has_google)
  const [zoom, setZoom] = useState<number | null>(null); const [kind, setKind] = useState('')
  const [copied, setCopied] = useState(false)
  const city = w?.city ? `${w.city}/${w.uf}` : ''
  const kindName = w?.category?.name ?? 'Oficina mecânica'
  useSeo({ title: w ? `${w.name}: ${kindName} em ${city} | Mecânicos da Quebrada` : 'Mecânicos da Quebrada', description: w ? (w.about?.replace(/\s+/g, ' ').slice(0, 200) ?? `${kindName} em ${city}. Veja serviços, fotos, horário, avaliações e agende.`) : undefined, path: `/oficina/${slug}`, image: w?.photos[0]?.url, jsonLd: w ? schema(w) : null })
  if (r.isLoading) return <Spinner />
  if (r.error instanceof ApiError && r.error.status === 404) return <NotFound />
  if (!w) return <div className="wrap max-w-xl py-24 text-center"><ErrorNote error={r.error} /><Link to="/oficinas" className="btn-dark mt-6">Ver outras oficinas</Link></div>

  const share = async () => {
    touch(w.slug, 'shares')
    const d = { title: w.name, text: `${w.name}, em ${city}`, url: w.url }
    if (navigator.share) { try { await navigator.share(d) } catch { /* a pessoa desistiu */ } return }
    try { await navigator.clipboard.writeText(w.url); setCopied(true); setTimeout(() => setCopied(false), 3000) } catch { window.prompt('Copie o link da oficina:', w.url) }
  }
  const kinds = Object.entries(cat?.photo_kinds ?? {}).filter(([k]) => w.photos.some((p) => p.kind === k))
  const photos = kind ? w.photos.filter((p) => p.kind === kind) : w.photos
  const main = w.videos.find((v) => v.is_main) ?? w.videos[0]
  const socials = ([['site', w.website, Globe, 'Site'], ['instagram', w.instagram, Instagram, w.instagram ? `@${w.instagram}` : ''], ['facebook', w.facebook, Facebook, 'Facebook'], ['youtube', w.youtube, Youtube, 'YouTube']] as const).filter(([, v]) => v)
  const book = w.booking && <Link to={`/oficina/${w.slug}/agendar`} className="btn-primary flex-1"><CalendarCheck className="size-5" aria-hidden />Agendar</Link>
  const zap = w.has_whatsapp && <a href={go(w.slug, 'whatsapp')} target="_blank" rel="noopener" className="btn-zap flex-1"><Zap />WhatsApp</a>
  const call = w.phone && <a href={`tel:+55${w.phone}`} onClick={() => touch(w.slug, 'calls')} className="btn-line flex-1"><Phone className="size-5" aria-hidden />Ligar</a>
  const label = (p: Photo) => p.caption ?? cat?.photo_kinds[p.kind] ?? 'Foto da oficina'
  const step = (n: number) => setZoom((z) => (z == null ? z : (z + n + photos.length) % photos.length))
  return (
    <article className="pb-24 lg:pb-14">
      <div className="relative h-64 sm:h-96"><Cover src={w.photos[0]?.url ?? null} icon={w.category?.icon} alt={`Foto de ${w.name}`} eager className="size-full" /><div className="absolute inset-0 bg-gradient-to-t from-ink/70 to-transparent" aria-hidden /></div>
      <div className="wrap grid gap-10 lg:grid-cols-[minmax(0,1fr)_360px]">
        <div className="min-w-0">
          <header className="surface relative -mt-16 p-5 sm:p-7">
            <div className="flex items-start gap-4">{w.logo && <img src={w.logo} alt="" className="size-16 shrink-0 rounded-2xl object-cover ring-1 ring-line sm:size-20" />}
              <div className="min-w-0">
                <p className="text-sm text-muted">{w.city_slug && <><Link to={`/oficinas/${w.city_slug}`} className="hover:underline">{w.city}</Link> · </>}{w.category && <Link to={`/especialidade/${w.category.slug}`} className="hover:underline">{w.category.name}</Link>}{w.sponsored && <span className="ml-2 rounded-full bg-brand px-2.5 py-0.5 text-xs font-bold text-ink">Patrocinado</span>}</p>
                <h1 className="display mt-1 text-4xl sm:text-5xl">{w.name}</h1>
                <p className="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2"><InnerRating w={w} long /><OpenTag open={w.open} /></p>
                {w.verified && <p className="mt-2 inline-flex items-center gap-1.5 text-sm font-bold text-ok"><BadgeCheck className="size-5" aria-hidden />Propriedade comercial verificada {w.google_verified_by === 'google' ? 'pelo Google' : 'pela equipe'}</p>}
              </div></div>
            <div className="mt-5 hidden gap-2 sm:flex">{book}{zap}{call}</div>
          </header>
          {w.about && <section className="mt-10"><h2 className="display text-3xl">Sobre a oficina</h2><p className="mt-3 max-w-prose whitespace-pre-line text-lg leading-relaxed">{w.about}</p></section>}
          <section className="mt-10"><h2 className="display text-3xl">Especialidades</h2><ul className="mt-4 flex flex-wrap gap-2">{w.categories.map((c) => <li key={c.slug}><Link to={`/especialidade/${c.slug}${w.city_slug ? `?cidade=${w.city_slug}` : ''}`} className="chip"><CategoryIcon icon={c.icon} className="size-4" />{c.name}</Link></li>)}</ul></section>
          {w.services.length > 0 && <section id="servicos" className="mt-10 scroll-mt-32"><h2 className="display text-3xl">Serviços</h2>
            <ul className="mt-4 divide-y divide-line">{w.services.map((s) => <li key={s.id} className="flex flex-wrap items-start gap-4 py-5 sm:flex-nowrap">
              {s.photo && <img src={s.photo} alt="" loading="lazy" className="size-20 shrink-0 rounded-xl object-cover" />}
              <div className="min-w-0 flex-1"><h3 className="text-lg font-bold">{s.name}</h3>{s.description && <p className="mt-1 max-w-prose whitespace-pre-line text-sm text-muted">{s.description}</p>}
                <p className="mt-1.5 text-sm">{[priceText(s) && <b key="p">{priceText(s)}</b>, s.estimated_time && `Leva ${s.estimated_time}`].filter(Boolean).map((x, i) => <span key={i}>{i > 0 && ' · '}{x}</span>)}</p>
                {s.needs_assessment && <p className="mt-0.5 text-sm text-muted">{s.price_from_cents != null ? 'Valor estimado: o preço final depende do diagnóstico na oficina.' : 'Precisa de avaliação na oficina.'}</p>}</div>
              {w.booking && s.bookable && <Link to={`/oficina/${w.slug}/agendar?servico=${s.id}`} className="btn-dark btn-sm shrink-0">Agendar</Link>}</li>)}</ul></section>}
          {w.photos.length > 0 && <section id="fotos" className="mt-10 scroll-mt-32"><h2 className="display text-3xl">Fotos</h2>
            {kinds.length > 1 && <div className="no-bar -mx-4 mt-4 flex gap-2 overflow-x-auto px-4 py-1"><button type="button" aria-pressed={!kind} onClick={() => setKind('')} className={`chip ${!kind ? 'chip-active' : ''}`}>Todas</button>{kinds.map(([k, l]) => <button key={k} type="button" aria-pressed={kind === k} onClick={() => setKind(k)} className={`chip ${kind === k ? 'chip-active' : ''}`}>{l}</button>)}</div>}
            <ul className="mt-4 grid grid-cols-2 gap-2 sm:grid-cols-3 md:grid-cols-4">{photos.map((f, i) => <li key={f.id} className={i === 0 && photos.length > 4 ? 'col-span-2 row-span-2' : ''}><button type="button" onClick={() => setZoom(i)} className="block size-full overflow-hidden rounded-xl" aria-label={`Ampliar: ${label(f)}`}><img src={i === 0 ? f.url : f.thumb} alt={label(f)} loading="lazy" className="aspect-square size-full object-cover transition-transform duration-300 hover:scale-[1.03]" /></button></li>)}</ul></section>}
          {main && <section id="videos" className="mt-10 scroll-mt-32"><h2 className="display text-3xl">Vídeos da oficina</h2>
            <div className="mt-4"><VideoCard v={main} big onPlay={() => touch(w.slug, 'videos', main.id)} /></div>
            {w.videos.length > 1 && <ul className="mt-6 grid gap-5 sm:grid-cols-2">{w.videos.filter((v) => v.id !== main.id).map((v) => <li key={v.id}><VideoCard v={v} onPlay={() => touch(w.slug, 'videos', v.id)} /></li>)}</ul>}</section>}
          <Reviews slug={w.slug} />
        </div>
        <aside className="space-y-5 lg:pt-8">
          <section className="surface p-5"><h2 className="display text-xl">Endereço</h2><p className="mt-2 text-sm">{w.full_address}{w.zip && `, CEP ${zip(w.zip)}`}</p>
            {w.lat != null && w.lng != null && <Suspense fallback={<div className="mt-3 h-56 rounded-2xl bg-line/50" />}><WorkshopsMap dots={[{ slug: w.slug, name: w.name, lat: w.lat, lng: w.lng }]} cooperative className="mt-3 h-56 w-full overflow-hidden rounded-2xl" label={`Mapa com a localização de ${w.name}`} /></Suspense>}
            <a href={go(w.slug, 'rota')} target="_blank" rel="noopener" className="btn-dark mt-3 w-full"><Navigation className="size-5" aria-hidden />Como chegar</a></section>
          <section className="surface p-5"><h2 className="display text-xl">No Google</h2>
            {google?.rating != null ? <><p className="mt-2 flex items-baseline gap-2"><span className="display text-4xl">{one(google.rating)}</span><span className="text-sm text-muted">de 5, com {google.count.toLocaleString('pt-BR')} avaliações no <span translate="no">Google Maps</span></span></p>{google.reviews_url && <a href={google.reviews_url} target="_blank" rel="noopener" className="mt-2 inline-flex min-h-10 items-center text-sm font-bold hover:underline">Ler as avaliações no Google</a>}</> : <p className="mt-2 text-sm text-muted">Veja no Google o perfil, as fotos e as avaliações de lá.</p>}
            <a href={go(w.slug, 'google')} target="_blank" rel="noopener" className="btn-line mt-3 w-full"><MapPin className="size-5" aria-hidden />Abrir no Google Maps</a></section>
          {w.hours && <section className="surface p-5"><h2 className="display text-xl">Horário</h2><dl className="mt-2 text-sm">{DAYS.map(([k, l]) => <div key={k} className={`flex justify-between gap-3 py-1 ${k === todayKey() ? 'font-bold' : ''}`}><dt>{l}</dt><dd className="text-right tabular-nums">{w.hours![k]?.length ? w.hours![k]!.map(([a, b]) => (a === '00:00' && b === '24:00' ? '24 horas' : `${a} às ${b}`)).join(' e ') : 'Fechado'}</dd></div>)}</dl></section>}
          {(w.phone || socials.length > 0) && <section className="surface p-5 text-sm"><h2 className="display text-xl">Contato</h2>
            {w.phone && <a href={`tel:+55${w.phone}`} onClick={() => touch(w.slug, 'calls')} className="mt-1 flex min-h-11 items-center gap-2 font-semibold hover:underline"><Phone className="size-4" aria-hidden />{phone(w.phone)}</a>}
            {socials.map(([k, , I, l]) => <a key={k} href={go(w.slug, k)} target="_blank" rel="noopener nofollow" className="flex min-h-11 items-center gap-2 font-semibold hover:underline"><I className="size-4" aria-hidden />{l}</a>)}</section>}
          <button type="button" onClick={() => void share()} className="btn-line w-full"><Share2 className="size-5" aria-hidden />{copied ? 'Link copiado' : 'Compartilhar'}</button>
          <div><ReportButton slug={w.slug} target="workshop" id={w.id} label="Denunciar esta oficina" /><p className="text-xs text-muted">Informações enviadas pela oficina. Combine o valor e o prazo antes de deixar o carro.</p></div>
        </aside>
      </div>
      <div className="no-print fixed inset-x-0 bottom-0 z-30 flex gap-2 border-t border-line bg-paper p-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] sm:hidden">{book}{zap || call}</div>
      <Modal open={zoom != null} onClose={() => setZoom(null)} title={zoom != null && photos[zoom] ? label(photos[zoom]) : ''} wide>{zoom != null && photos[zoom] && <div onKeyDown={(e) => { if (e.key === 'ArrowRight') step(1); if (e.key === 'ArrowLeft') step(-1) }}>
        <div className="relative"><img src={photos[zoom].url} alt={label(photos[zoom])} className="max-h-[68dvh] w-full rounded-2xl object-contain" />
          {photos.length > 1 && <><button type="button" aria-label="Foto anterior" onClick={() => step(-1)} className="absolute left-2 top-1/2 grid size-11 -translate-y-1/2 place-items-center rounded-full bg-ink/75 text-paper"><ChevronLeft /></button><button type="button" aria-label="Próxima foto" onClick={() => step(1)} className="absolute right-2 top-1/2 grid size-11 -translate-y-1/2 place-items-center rounded-full bg-ink/75 text-paper"><ChevronRight /></button></>}</div>
        <div className="mt-2 flex items-center justify-between text-sm text-muted"><span>{zoom + 1} de {photos.length}</span><ReportButton slug={w.slug} target="photo" id={photos[zoom].id} label="Denunciar foto" /></div></div>}</Modal>
    </article>
  )
}

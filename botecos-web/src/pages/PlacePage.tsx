import { lazy, Suspense, useEffect, useRef, useState } from 'react'
import { Link, useParams } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { Award, Facebook, Instagram, MapPin, Navigation, Phone, Star } from 'lucide-react'
import { API_URL, api } from '@/services/api'
import { brl, DAYS, phone, shareUrl, todayKey } from '@/services/format'
import type { Photo, PlaceFull } from '@/services/types'
import { Cover, OpenTag } from '@/components/PlaceCard'
import { ErrorNote, Modal, Spinner, Zap } from '@/components/Ui'
import { useSeo } from '@/components/useSeo'

const PointMap = lazy(() => import('@/components/PlacesMap').then((m) => ({ default: m.PointMap })))
const KINDS: Record<Photo['kind'], string> = { dish: 'Pratos', ambience: 'Ambiente', facade: 'Fachada' }

/** Link que conta o clique no servidor e leva ao WhatsApp, à rota ou à rede social. */
const go = (slug: string, to: string) => `${API_URL}/botecos/estabelecimentos/${slug}/ir/${to}`

function schema(p: PlaceFull) {
  const type = ({ 'bares-e-botecos': 'BarOrPub', lanchonetes: 'FastFoodRestaurant', hamburguerias: 'FastFoodRestaurant', pastelarias: 'FastFoodRestaurant', 'sorveterias-e-acai': 'IceCreamShop', 'docerias-e-cafeterias': 'CafeOrCoffeeShop', 'distribuidoras-e-conveniencias': 'ConvenienceStore' } as Record<string, string>)[p.category.slug] ?? 'Restaurant'
  const en = { mon: 'Monday', tue: 'Tuesday', wed: 'Wednesday', thu: 'Thursday', fri: 'Friday', sat: 'Saturday', sun: 'Sunday' } as Record<string, string>
  return {
    '@context': 'https://schema.org', '@type': type, '@id': p.url, url: p.url, name: p.name, description: p.about ?? undefined, image: p.cover ?? undefined, telephone: p.phone ? `+55${p.phone}` : undefined,
    address: { '@type': 'PostalAddress', streetAddress: [p.address, p.neighborhood].filter(Boolean).join(', '), addressLocality: p.city, addressRegion: p.uf, postalCode: p.zip ?? undefined, addressCountry: 'BR' },
    geo: p.lat != null ? { '@type': 'GeoCoordinates', latitude: p.lat, longitude: p.lng } : undefined,
    openingHoursSpecification: DAYS.flatMap(([k]) => (p.hours[k] ?? []).map(([a, b]) => ({ '@type': 'OpeningHoursSpecification', dayOfWeek: en[k], opens: a, closes: b === '24:00' ? '23:59' : b }))),
    hasMenu: p.menu.length && type !== 'ConvenienceStore' ? `${p.url}#cardapio` : undefined,
  }
}

export function PlacePage() {
  const { slug = '' } = useParams()
  const r = useQuery({ queryKey: ['place', slug], queryFn: () => api<{ data: PlaceFull }>(`/botecos/estabelecimentos/${slug}`, { auth: false }) })
  const p = r.data?.data
  const counted = useRef('')
  useEffect(() => {
    if (!p || counted.current === p.slug) return
    counted.current = p.slug
    void api(`/botecos/estabelecimentos/${p.slug}/visita`, { method: 'POST', auth: false }).catch(() => {})
  }, [p])
  const where = p ? [p.neighborhood, p.city && `${p.city}/${p.uf}`].filter(Boolean).join(', ') : ''
  useSeo({ title: p ? `${p.name} · ${p.category.name} em ${where} | Botecos da Quebrada` : 'Botecos da Quebrada', description: p ? (p.about?.replace(/\s+/g, ' ').slice(0, 200) ?? `${p.category.name} em ${where}. Veja cardápio, horário, mapa e WhatsApp.`) : undefined, path: `/estabelecimento/${slug}`, image: p?.cover, jsonLd: p ? schema(p) : null })
  const [zoom, setZoom] = useState<Photo | null>(null)
  if (r.isLoading) return <Spinner />
  if (r.error || !p) return <div className="wrap max-w-xl py-24 text-center"><ErrorNote error={r.error} /><Link to="/estabelecimentos" className="btn-dark mt-6">Ver outros lugares</Link></div>
  const sections = [...new Set(p.menu.map((m) => m.section))]
  const share = shareUrl(`Olha esse lugar no Botecos da Quebrada: ${p.name}, em ${where}`, p.url)
  const actions = <>{p.has_whatsapp && <a href={go(p.slug, 'whatsapp')} target="_blank" rel="noopener" className="btn-zap flex-1"><Zap />WhatsApp</a>}<a href={go(p.slug, 'rota')} target="_blank" rel="noopener" className="btn-dark flex-1"><Navigation className="size-5" aria-hidden />Como chegar</a></>
  return (
    <article className="pb-24 lg:pb-14">
      <div className="relative h-72 sm:h-96"><Cover src={p.cover} icon={p.category.icon} alt={`Foto de ${p.name}`} className="size-full" /><div className="absolute inset-0 bg-gradient-to-t from-ink/70 to-transparent" aria-hidden /></div>
      <div className="wrap grid gap-10 lg:grid-cols-[1fr_340px]">
        <div className="min-w-0">
          <header className="relative -mt-16 rounded-3xl border border-line bg-paper p-5 sm:p-7">
            <div className="flex items-start gap-4">{p.logo && <img src={p.logo} alt="" className="size-16 shrink-0 rounded-2xl border border-line object-cover sm:size-20" />}
              <div className="min-w-0"><p className="text-sm text-muted">{p.city_slug && <><Link to={`/${p.city_slug}`} className="hover:underline">{p.city}</Link> · </>}<Link to={`/categoria/${p.category.slug}${p.city_slug ? `?city=${p.city_slug}` : ''}`} className="hover:underline">{p.category.name}</Link>{p.featured && <span className="ml-2 rounded-full bg-brand px-2.5 py-0.5 text-xs font-bold text-ink">{p.featured}</span>}</p><h1 className="display mt-1 text-4xl sm:text-5xl">{p.name}</h1><p className="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm"><span className="inline-flex items-center gap-1 text-muted"><MapPin className="size-4" aria-hidden />{where}</span><OpenTag open={p.open} /></p></div></div>
            <div className="mt-5 hidden gap-2 sm:flex lg:hidden">{actions}</div>
          </header>
          {p.contest.map((c) => (
            <Link key={c.code} to={`/concurso/${c.edition.slug}`} className="mt-4 flex items-center gap-4 rounded-2xl bg-ink p-4 text-paper hover:bg-neutral-800">
              {c.awards.length ? <Award className="size-9 shrink-0 text-brand" aria-hidden /> : <Star className="size-9 shrink-0 text-brand" aria-hidden />}
              <span className="min-w-0"><b className="display block text-xl">{c.awards.length ? c.awards.map((a) => a.title).join(', ') : 'Participante do concurso'}</b><span className="text-sm text-paper/90">{c.edition.name}, com {c.dish}{c.position ? ` · ${c.position}º lugar geral` : ''}</span></span>
            </Link>
          ))}
          {p.about && <p className="mt-8 max-w-prose whitespace-pre-line text-lg leading-relaxed">{p.about}</p>}
          {p.photos.length > 0 && <section aria-label="Fotos" className="mt-8"><ul className="grid grid-cols-3 gap-2 sm:grid-cols-4">{p.photos.map((f, i) => <li key={f.id} className={i === 0 ? 'col-span-2 row-span-2' : ''}><button type="button" onClick={() => setZoom(f)} className="block size-full overflow-hidden rounded-xl" aria-label={`Ampliar foto: ${f.caption ?? KINDS[f.kind]}`}><img src={i === 0 ? f.url : f.thumb} alt={f.caption ?? KINDS[f.kind]} loading="lazy" className="aspect-square size-full object-cover" /></button></li>)}</ul></section>}
          <section id="cardapio" className="mt-10 scroll-mt-6"><h2 className="display text-3xl">Cardápio</h2>
            {!p.menu.length ? <p className="mt-2 text-muted">O cardápio ainda não foi publicado.{p.has_whatsapp && ' Pergunte pelo WhatsApp.'}</p> : sections.map((s) => (
              <div key={s} className="mt-6"><h3 className="border-b-2 border-ink pb-1 text-lg font-bold">{s}</h3><ul className="divide-y divide-line">{p.menu.filter((m) => m.section === s).map((m) => (
                <li key={m.id} className="flex items-center gap-4 py-3">{m.photo && <img src={m.photo} alt={m.name} loading="lazy" className="size-20 shrink-0 rounded-xl object-cover" />}<div className="min-w-0 flex-1"><p className="flex items-baseline justify-between gap-3 font-bold"><span>{m.name}</span>{m.price_cents != null && <span className="shrink-0 tabular-nums">{brl(m.price_cents)}</span>}</p>{m.description && <p className="text-sm text-muted">{m.description}</p>}</div></li>
              ))}</ul></div>
            ))}</section>
        </div>
        <aside className="space-y-6 lg:pt-8">
          <div className="hidden gap-2 lg:flex">{actions}</div>
          <section className="surface p-5"><h2 className="display text-xl">Horário</h2><dl className="mt-2 text-sm">{DAYS.map(([k, l]) => <div key={k} className={`flex justify-between gap-3 py-1 ${k === todayKey() ? 'font-bold' : ''}`}><dt>{l}</dt><dd className="text-right tabular-nums">{p.hours[k]?.length ? p.hours[k]!.map(([a, b]) => (a === '00:00' && b === '24:00' ? '24 horas' : `${a} às ${b}`)).join(' e ') : 'Fechado'}</dd></div>)}</dl></section>
          <section className="surface p-5"><h2 className="display text-xl">Endereço</h2><p className="mt-2 text-sm">{[p.address, p.neighborhood, p.city && `${p.city}/${p.uf}`, p.zip?.replace(/^(\d{5})(\d{3})$/, 'CEP $1-$2')].filter(Boolean).join(', ')}</p>
            {p.lat != null && p.lng != null && <Suspense fallback={<div className="mt-3 h-56 rounded-2xl bg-line/50" />}><PointMap lat={p.lat} lng={p.lng} label={`Mapa com a localização de ${p.name}`} className="mt-3 h-56" /></Suspense>}
            <div className="mt-3 flex flex-wrap gap-x-4"><a href={go(p.slug, 'rota')} target="_blank" rel="noopener" className="inline-flex min-h-11 items-center gap-1 text-sm font-bold hover:underline"><Navigation className="size-4" aria-hidden />Abrir rota no Google Maps</a>{p.has_google && <a href={go(p.slug, 'google')} target="_blank" rel="noopener" className="inline-flex min-h-11 items-center gap-1 text-sm font-bold hover:underline"><MapPin className="size-4" aria-hidden />Ver no Google</a>}</div></section>
          <section className="surface space-y-3 p-5 text-sm"><h2 className="display text-xl">Bom saber</h2>
            <p><b>Atende:</b> {[p.dine_in && 'no local', p.pickup && 'retirada', p.delivery && 'entrega'].filter(Boolean).join(', ') || 'pergunte ao estabelecimento'}{p.delivery && p.delivery_info && `. ${p.delivery_info}`}</p>
            {p.payments.length > 0 && <p><b>Aceita:</b> {p.payments.join(', ')}</p>}
            {p.phone && <a href={`tel:+55${p.phone}`} className="flex min-h-11 items-center gap-2 font-semibold hover:underline"><Phone className="size-4" aria-hidden />{phone(p.phone)}</a>}
            {p.instagram && <a href={go(p.slug, 'instagram')} target="_blank" rel="noopener nofollow" className="flex min-h-11 items-center gap-2 font-semibold hover:underline"><Instagram className="size-4" aria-hidden />@{p.instagram}</a>}
            {p.facebook && <a href={go(p.slug, 'facebook')} target="_blank" rel="noopener nofollow" className="flex min-h-11 items-center gap-2 font-semibold hover:underline"><Facebook className="size-4" aria-hidden />Facebook</a>}
          </section>
          <a href={share} target="_blank" rel="noopener" className="btn-line w-full"><Zap />Mandar para um amigo</a>
          <p className="text-xs text-muted">Informações enviadas pelo estabelecimento. Preços e horários podem mudar: confirme antes de sair de casa.</p>
        </aside>
      </div>
      <div className="no-print fixed inset-x-0 bottom-0 z-30 flex gap-2 border-t border-line bg-paper p-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] sm:hidden">{actions}</div>
      <Modal open={!!zoom} onClose={() => setZoom(null)} title={zoom?.caption ?? (zoom ? KINDS[zoom.kind] : '')} wide>{zoom && <img src={zoom.url} alt={zoom.caption ?? KINDS[zoom.kind]} className="max-h-[70dvh] w-full rounded-2xl object-contain" />}</Modal>
    </article>
  )
}

import { Link } from 'react-router'
import { BadgeCheck, Clock, Heart, MapPin, MessageCircle, Users } from 'lucide-react'
import type { Post, Product, ShopCard as Shop } from '@/services/types'
import { ago, brl } from '@/services/format'
import { Avatar, Stars } from './Ui'

export function ShopCard({ s }: { s: Shop }) {
  return (
    <Link to={`/b/${s.slug}`} className="group card flex flex-col overflow-hidden transition hover:-translate-y-0.5 hover:shadow-[0_18px_40px_-24px_rgb(0_0_0/0.5)]">
      <div className="relative aspect-[16/9] overflow-hidden bg-coal">
        {s.cover ? <img src={s.cover} alt="" loading="lazy" className="h-full w-full object-cover transition-transform duration-500 group-hover:scale-105" />
          : <div className="grain grid h-full place-items-center"><span className="display text-4xl font-bold text-cream/15">{s.name.slice(0, 2)}</span></div>}
        <div className="absolute left-3 top-3 flex gap-1.5">
          <span className={`kicker px-2 py-1 text-[10px] ${s.open_now ? 'bg-brand text-ink' : 'bg-ink/80 text-cream'}`}>{s.open_now ? 'Aberta agora' : 'Fechada'}</span>
          {s.queue_open && <span className="kicker flex items-center gap-1 bg-ink/80 px-2 py-1 text-[10px] text-brand"><Users className="h-3 w-3" />Fila aberta</span>}
        </div>
        {s.logo && <img src={s.logo} alt="" className="absolute -bottom-6 right-4 h-14 w-14 border-4 border-white bg-white object-cover shadow" />}
      </div>
      <div className="flex flex-1 flex-col p-4 pt-5">
        <h3 className="display text-xl font-semibold leading-tight">{s.name}</h3>
        <p className="mt-1 flex items-center gap-1 text-sm text-neutral-600"><MapPin className="h-3.5 w-3.5" aria-hidden />{[s.neighborhood, s.city].filter(Boolean).join(' · ') || 'Endereço na vitrine'}{s.km != null && <span className="ml-1 text-neutral-400">· {s.km.toLocaleString('pt-BR')} km</span>}</p>
        <div className="mt-auto flex items-center justify-between pt-4 text-sm">
          <span className="flex items-center gap-1.5">{s.rating_count ? <><Stars value={s.rating_avg} /><span className="text-neutral-500">({s.rating_count})</span></> : <span className="text-neutral-400">Sem avaliações ainda</span>}</span>
          {s.from_cents != null && <span className="text-neutral-600">a partir de <b className="text-ink">{brl(s.from_cents)}</b></span>}
        </div>
      </div>
    </Link>
  )
}

export function PostTile({ p, onOpen }: { p: Post; onOpen: (p: Post) => void }) {
  return (
    <button type="button" onClick={() => onOpen(p)} className="group relative block aspect-[4/5] w-full overflow-hidden bg-coal" aria-label={`Corte de ${p.author.name}${p.shop ? ` na ${p.shop.name}` : ''}`}>
      <img src={p.thumb} alt="" loading="lazy" className="h-full w-full object-cover transition-transform duration-500 group-hover:scale-105" />
      <div className="absolute inset-0 bg-gradient-to-t from-ink/85 via-transparent to-transparent opacity-90" />
      {p.verified && <span className="kicker absolute left-2 top-2 flex items-center gap-1 bg-brand px-1.5 py-0.5 text-[9px] text-ink"><BadgeCheck className="h-3 w-3" />Verificado</span>}
      <div className="absolute inset-x-0 bottom-0 flex items-end justify-between p-3 text-left text-cream">
        <span className="min-w-0"><span className="block truncate text-sm font-semibold">{p.shop?.name ?? p.author.name}</span>{p.barber && <span className="block truncate text-xs text-cream/70">por {p.barber}</span>}</span>
        <span className="flex shrink-0 items-center gap-2 text-xs"><span className="flex items-center gap-0.5"><Heart className={`h-3.5 w-3.5 ${p.liked ? 'fill-brand text-brand' : ''}`} />{p.likes}</span><span className="flex items-center gap-0.5"><MessageCircle className="h-3.5 w-3.5" />{p.comments}</span></span>
      </div>
    </button>
  )
}

export function PostByline({ p }: { p: Post }) {
  return (
    <div className="flex items-center gap-2.5">
      <Avatar name={p.author.name} url={p.author.avatar_url} size={34} />
      <div className="min-w-0 text-sm leading-tight">
        <p className="font-semibold">{p.author.name}{p.shop && <> na <Link to={`/b/${p.shop.slug}`} className="underline decoration-brand decoration-2 underline-offset-2">{p.shop.name}</Link></>}</p>
        <p className="flex items-center gap-1 text-xs text-neutral-500"><Clock className="h-3 w-3" aria-hidden />{ago(p.at)}{p.barber && <> · corte de {p.barber}</>}</p>
      </div>
    </div>
  )
}

export function ProductCard({ p }: { p: Product }) {
  return (
    <Link to={`/loja/${p.id}`} className="group card flex flex-col overflow-hidden">
      <div className="relative aspect-square overflow-hidden bg-cream">
        {p.image ? <img src={p.image} alt="" loading="lazy" className="h-full w-full object-contain p-3 transition-transform duration-500 group-hover:scale-105" />
          : <div className="grid h-full place-items-center text-neutral-300"><span className="display text-2xl">{p.brand ?? 'Produto'}</span></div>}
        {p.promo_cents != null && <span className="kicker absolute left-2 top-2 bg-pole px-2 py-1 text-[10px] text-white">Oferta</span>}
        {!p.in_stock && <span className="kicker absolute inset-x-0 bottom-0 bg-ink/80 py-1.5 text-center text-[10px] text-cream">Esgotado</span>}
      </div>
      <div className="flex flex-1 flex-col p-3">
        {p.brand && <p className="kicker text-[10px] text-neutral-500">{p.brand}</p>}
        <h3 className="mt-0.5 line-clamp-2 text-sm font-semibold leading-snug">{p.name}</h3>
        <p className="mt-auto pt-3">{p.promo_cents != null ? <><span className="mr-1.5 text-xs text-neutral-400 line-through">{brl(p.price_cents)}</span><b className="display text-lg">{brl(p.promo_cents)}</b></>
          : <b className="display text-lg">{p.price_cents != null ? brl(p.price_cents) : 'Ver preço na loja'}</b>}</p>
      </div>
    </Link>
  )
}

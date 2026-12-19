import { useEffect, type ReactNode } from 'react'
import { Link, useLocation } from 'react-router'
import { BadgeCheck, LogIn, Star } from 'lucide-react'
import { googleLoginUrl } from '@/services/api'
import { Photo } from './Photo'
import { brl } from '@/lib'
import type { WorkshopCard as WC } from '@/types'

export function Stars({ value, count }: { value: number; count?: number }) {
  return (
    <span className="inline-flex items-center gap-1 text-sm" aria-label={`${value.toFixed(1).replace('.', ',')} de 5${count != null ? `, ${count} avaliações` : ''}`}>
      <Star size={14} className="fill-star text-star" aria-hidden />
      <b className="tabular-nums">{value > 0 ? value.toFixed(1).replace('.', ',') : 'novo'}</b>
      {count != null && count > 0 && <span className="muted">({count})</span>}
    </span>
  )
}

export function Avatar({ url, name, size = 44 }: { url?: string | null; name: string; size?: number }) {
  const ini = name.split(/\s+/).filter(Boolean).slice(0, 2).map((w) => w[0]).join('').toUpperCase()
  return url ? <img src={url} alt="" width={size} height={size} referrerPolicy="no-referrer" className="shrink-0 rounded-full object-cover" style={{ width: size, height: size }} />
    : <span aria-hidden className="grid shrink-0 place-items-center rounded-full bg-ink font-black text-brand" style={{ width: size, height: size, fontSize: size * 0.38 }}>{ini || '?'}</span>
}

export function Page({ title, lead, children, wide = false, actions }: { title: string; lead?: string; children: ReactNode; wide?: boolean; actions?: ReactNode }) {
  useEffect(() => { document.title = `${title} | Marceneiros da Quebrada` }, [title])
  return (
    <div className={`mx-auto ${wide ? 'max-w-6xl' : 'max-w-3xl'} px-4 py-8`}>
      <div className="flex flex-wrap items-end justify-between gap-3"><div><h1 className="text-3xl font-black tracking-tight sm:text-4xl">{title}</h1>{lead && <p className="mt-2 muted">{lead}</p>}</div>{actions}</div>
      <div className="mt-6 space-y-5">{children}</div>
    </div>
  )
}

export const Box = ({ children, className = '', tour }: { children: ReactNode; className?: string; tour?: string }) => <section data-tour={tour} className={`surface p-5 ${className}`}>{children}</section>

export function Empty({ title, children }: { title: string; children?: ReactNode }) {
  return <div className="rounded-3xl border-2 border-dashed border-black/10 p-8 text-center dark:border-white/15"><p className="font-bold">{title}</p>{children && <div className="mt-2 text-sm muted">{children}</div>}</div>
}

export function ErrorNote({ error }: { error: unknown }) {
  if (!error) return null
  return <p role="alert" className="rounded-xl bg-red-50 p-3 text-sm text-red-800 dark:bg-red-950 dark:text-red-200">{(error as Error).message}</p>
}

export function Field({ label, hint, children, className = '' }: { label: string; hint?: string; children: ReactNode; className?: string }) {
  return <label className={`block ${className}`}><span className="label">{label}</span>{children}{hint && <span className="mt-1 block text-xs text-neutral-500">{hint}</span>}</label>
}

export function LoginHint({ text = 'Entre para continuar.' }: { text?: string }) {
  const { pathname, search } = useLocation()
  return (
    <div className="surface mx-auto max-w-md p-6 text-center">
      <p className="font-bold">{text}</p>
      <p className="mt-1 text-sm muted">Use a mesma conta Google dos outros sites da Daquebrada.</p>
      <a href={googleLoginUrl()} onClick={() => { try { sessionStorage.setItem('mcq-volta', pathname + search) } catch { /* */ } }} className="btn-dark mt-4 w-full"><LogIn size={18} /> Entrar com Google</a>
    </div>
  )
}

export function StatusPill({ status, labels }: { status: string; labels?: Record<string, string> }) {
  const tone: Record<string, string> = {
    active: 'bg-[#e6f4ea] text-ok', won: 'bg-[#e6f4ea] text-ok', confirmed: 'bg-[#e6f4ea] text-ok', done: 'bg-[#e6f4ea] text-ok',
    pending: 'bg-amber-100 text-amber-900', new: 'bg-brand text-ink', requested: 'bg-amber-100 text-amber-900', visit_scheduled: 'bg-sky-100 text-sky-900', quoted: 'bg-sky-100 text-sky-900', contacted: 'bg-sky-100 text-sky-900',
    suspended: 'bg-red-50 text-red-800', lost: 'bg-red-50 text-red-800', cancelled: 'bg-neutral-200 text-neutral-700', draft: 'bg-neutral-200 text-neutral-700',
  }
  const base: Record<string, string> = { active: 'Publicada', pending: 'Em análise', suspended: 'Suspensa', draft: 'Rascunho', requested: 'Pedida', confirmed: 'Confirmada', done: 'Realizada', cancelled: 'Cancelada' }
  return <span className={`inline-flex rounded-full px-2 py-0.5 text-xs font-bold ${tone[status] ?? 'bg-neutral-200 text-neutral-700'}`}>{labels?.[status] ?? base[status] ?? status}</span>
}

/** Cartão de vitrine (busca, destaques). */
export function WorkshopCard({ w }: { w: WC }) {
  return (
    <Link to={`/profissionais/${w.slug}`} className="surface group flex flex-col overflow-hidden transition-transform hover:-translate-y-0.5">
      <div className="relative">
        {w.cover ? <Photo photo={w.cover} sizes="(min-width: 1024px) 33vw, 100vw" className="aspect-[16/9]" /> : <div className="woodgrain aspect-[16/9]" aria-hidden />}
        {w.featured && <span className="absolute left-3 top-3 rounded-full bg-brand px-2 py-0.5 text-[11px] font-black uppercase tracking-wide text-ink">Destaque · Patrocinado</span>}
        <span className="absolute -bottom-6 left-4 grid size-14 place-items-center overflow-hidden rounded-2xl border-4 border-white bg-white shadow dark:border-neutral-800 dark:bg-neutral-800">
          {w.logo ? <Photo photo={w.logo} sizes="56px" className="size-full" /> : <span className="text-xl font-black text-wood">{w.trade_name[0]}</span>}
        </span>
      </div>
      <div className="flex flex-1 flex-col p-4 pt-8">
        <p className="flex items-center gap-1 font-black leading-tight group-hover:underline">{w.trade_name}{w.verified && <BadgeCheck size={16} className="shrink-0 text-ok" aria-label="Verificada" />}</p>
        <p className="text-xs muted">{w.kind_label}{w.city ? ` · ${w.neighborhood ? `${w.neighborhood}, ` : ''}${w.city.name}/${w.city.uf}` : ''}{w.distance_km != null ? ` · ${w.distance_km.toLocaleString('pt-BR')} km` : ''}</p>
        {w.tagline && <p className="mt-2 line-clamp-2 text-sm">{w.tagline}</p>}
        <div className="mt-2 flex flex-wrap gap-1">{w.specialties.slice(0, 3).map((s) => <span key={s.slug} className="rounded-full bg-wood-pale px-2 py-0.5 text-[11px] font-semibold text-wood dark:bg-wood/30 dark:text-wood-light">{s.name}</span>)}</div>
        <div className="mt-auto flex items-center justify-between pt-3 text-sm">
          <Stars value={w.rating} count={w.ratings} />
          {w.price_from_cents != null && <span className="text-xs muted">a partir de <b className="text-ink dark:text-paper">{brl(w.price_from_cents)}</b></span>}
        </div>
        {!w.accepting_orders && <p className="mt-2 text-xs font-semibold text-amber-800 dark:text-amber-300">Agenda cheia no momento</p>}
      </div>
    </Link>
  )
}

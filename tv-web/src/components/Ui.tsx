import { useEffect, useRef, type ReactNode } from 'react'
import { createPortal } from 'react-dom'
import { BookOpen, Camera, Film, Heart, Mic, Mountain, Music, Newspaper, PartyPopper, Shirt, Star, Store, Trophy, Tv, Users, Utensils, X, type LucideIcon } from 'lucide-react'
import { useCatalog } from '@/services/queries'

/** Ícones liberados para os canais (TvCatalog::ICONS). */
const ICONS: Record<string, LucideIcon> = { tv: Tv, newspaper: Newspaper, music: Music, party: PartyPopper, mountain: Mountain, utensils: Utensils, shirt: Shirt, mic: Mic, film: Film, trophy: Trophy, heart: Heart, book: BookOpen, star: Star, users: Users, camera: Camera, store: Store }
export function ChannelIcon({ icon, className = 'size-5' }: { icon?: string | null; className?: string }) {
  const I = ICONS[icon ?? ''] ?? Tv
  return <I className={className} aria-hidden />
}

export function Spinner({ label = 'Carregando…' }: { label?: string }) {
  return <div className="flex items-center justify-center gap-3 py-24 text-muted" role="status"><span className="size-6 animate-spin rounded-full border-[3px] border-line border-t-brand" aria-hidden />{label}</div>
}

export function ErrorNote({ error, retry }: { error: unknown; retry?: () => void }) {
  return <div className="wrap py-16 text-center" role="alert"><p className="text-lg font-semibold">{error instanceof Error && error.name !== 'TypeError' ? error.message : 'Não foi possível falar com a TV. Confira a internet.'}</p>{retry && <button type="button" onClick={retry} className="btn-primary mt-5">Tentar de novo</button>}</div>
}

export function Empty({ title, children }: { title: string; children?: ReactNode }) {
  return <div className="surface px-6 py-14 text-center"><p className="display text-2xl">{title}</p>{children && <div className="mx-auto mt-3 max-w-lg text-muted">{children}</div>}</div>
}

const RATING: Record<string, string> = { L: '#1E9E3E', 10: '#0F7FC4', 12: '#F0C419', 14: '#EF7D1A', 16: '#D9262B', 18: '#000' }
/** Classificação indicativa declarada por quem publicou. */
export function Rating({ value }: { value: string | null }) {
  const label = useCatalog()?.ratings[value ?? '']
  if (!value) return null
  return <span title={label} className="inline-grid h-6 min-w-6 place-items-center rounded px-1 text-xs font-black ring-1 ring-white/25" style={{ background: RATING[value], color: value === '12' ? '#171717' : '#fff' }}><span aria-hidden>{value}</span><span className="sr-only">Classificação: {label ?? value}</span></span>
}

export const LiveBadge = ({ className = '' }: { className?: string }) => <span className={`inline-flex items-center gap-1.5 whitespace-nowrap rounded bg-live px-2 py-0.5 text-sm font-bold text-white ${className}`}><span className="size-2 rounded-full bg-white motion-safe:animate-pulse" aria-hidden /> Ao vivo</span>

export function Modal({ onClose, title, children }: { onClose: () => void; title: string; children: ReactNode }) {
  const box = useRef<HTMLDivElement>(null)
  const close = useRef(onClose); close.current = onClose
  useEffect(() => {
    const before = document.activeElement as HTMLElement | null
    box.current?.focus()
    const k = (e: KeyboardEvent) => {
      if (e.key === 'Escape' || e.keyCode === 10009 || e.keyCode === 461) { e.preventDefault(); close.current() }
      if (e.key !== 'Tab' || !box.current) return
      const f = box.current.querySelectorAll<HTMLElement>('a[href], button:not([disabled]), input, select, textarea')
      const first = f[0], last = f[f.length - 1]
      if (e.shiftKey && (document.activeElement === first || document.activeElement === box.current)) { e.preventDefault(); last?.focus() }
      else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first?.focus() }
    }
    document.addEventListener('keydown', k)
    document.body.style.overflow = 'hidden'
    return () => { document.removeEventListener('keydown', k); document.body.style.overflow = ''; before?.focus() }
  }, [])
  return createPortal(
    <div className="fixed inset-0 z-50 flex items-end justify-center sm:items-center sm:p-4" role="dialog" aria-modal="true" aria-label={title}>
      <div className="absolute inset-0 bg-black/75" onClick={onClose} />
      <div ref={box} tabIndex={-1} className="relative max-h-[92dvh] w-full overflow-y-auto rounded-t-2xl bg-panel outline-none ring-1 ring-line sm:max-w-lg sm:rounded-2xl">
        <div className="sticky top-0 z-10 flex items-center justify-between border-b border-line bg-panel px-5 py-3"><h2 className="display text-xl">{title}</h2><button type="button" onClick={onClose} className="-mr-2 grid size-11 place-items-center rounded-lg hover:bg-white/10" aria-label="Fechar"><X className="size-5" /></button></div>
        <div className="p-5">{children}</div>
      </div>
    </div>, document.body)
}

import { useEffect, useRef, type ReactNode } from 'react'
import { createPortal } from 'react-dom'
import { Apple, Beef, CakeSlice, Coffee, CookingPot, Croissant, CupSoda, Fish, Gift, Hamburger, IceCreamCone, Minus, PawPrint, Pill, Pizza, Plus, Salad, Sandwich, ShoppingCart, Soup, Store, UtensilsCrossed, X, type LucideIcon } from 'lucide-react'
import { googleLoginUrl } from '@/services/api'

/** Ícones liberados para categorias (DlCatalog::ICONS). */
const ICONS: Record<string, LucideIcon> = { utensils: UtensilsCrossed, pizza: Pizza, burger: Hamburger, sandwich: Sandwich, soup: Soup, fish: Fish, pot: CookingPot, croissant: Croissant, cake: CakeSlice, icecream: IceCreamCone, beef: Beef, cart: ShoppingCart, apple: Apple, cup: CupSoda, store: Store, paw: PawPrint, pill: Pill, coffee: Coffee, salad: Salad, gift: Gift }
export function CategoryIcon({ icon, className = 'size-5' }: { icon?: string | null; className?: string }) {
  const I = ICONS[icon ?? ''] ?? UtensilsCrossed
  return <I className={className} aria-hidden />
}

export function Spinner({ label = 'Carregando…' }: { label?: string }) {
  return <div className="flex items-center justify-center gap-3 py-16 text-sm text-muted" role="status"><span className="size-5 animate-spin rounded-full border-[3px] border-line border-t-ink" aria-hidden />{label}</div>
}

export function ErrorNote({ error }: { error: unknown }) {
  return <p className="rounded-xl bg-alert/10 px-4 py-3 text-sm font-medium text-alert" role="alert">{error instanceof Error ? error.message : 'Algo deu errado. Tente de novo.'}</p>
}

export function Empty({ title, children }: { title: string; children?: ReactNode }) {
  return <div className="surface mt-3 px-6 py-12 text-center"><p className="display text-2xl">{title}</p>{children && <div className="mx-auto mt-3 max-w-md text-sm text-muted">{children}</div>}</div>
}

export function Section({ title, action, children, className = '' }: { title: string; action?: ReactNode; children: ReactNode; className?: string }) {
  return <section className={`wrap py-8 md:py-12 ${className}`}><div className="mb-5 flex flex-wrap items-end justify-between gap-3"><h2 className="display text-3xl md:text-4xl">{title}</h2>{action}</div>{children}</section>
}

export function Field({ label, hint, children, className = '' }: { label: string; hint?: ReactNode; children: ReactNode; className?: string }) {
  return <label className={`block text-sm ${className}`}><span className="mb-1.5 block font-bold">{label}</span>{children}{hint && <span className="mt-1 block text-xs text-muted">{hint}</span>}</label>
}

export function Modal({ open, onClose, title, children, wide = false }: { open: boolean; onClose: () => void; title: string; children: ReactNode; wide?: boolean }) {
  const box = useRef<HTMLDivElement>(null)
  const close = useRef(onClose); close.current = onClose
  useEffect(() => {
    if (!open) return
    const before = document.activeElement as HTMLElement | null
    box.current?.focus()
    const k = (e: KeyboardEvent) => { if (e.key === 'Escape') close.current() }
    document.addEventListener('keydown', k)
    document.body.style.overflow = 'hidden'
    return () => { document.removeEventListener('keydown', k); document.body.style.overflow = ''; before?.focus() }
  }, [open])
  if (!open) return null
  return createPortal(
    <div className="fixed inset-0 z-50 flex items-end justify-center sm:items-center sm:p-4" role="dialog" aria-modal="true" aria-label={title}>
      <div className="absolute inset-0 bg-ink/70" onClick={onClose} />
      <div ref={box} tabIndex={-1} className={`relative max-h-[92dvh] w-full overflow-y-auto rounded-t-3xl bg-paper outline-none sm:rounded-3xl ${wide ? 'sm:max-w-3xl' : 'sm:max-w-lg'}`}>
        <div className="sticky top-0 z-10 flex items-center justify-between border-b border-line bg-paper px-5 py-3"><h2 className="display text-xl">{title}</h2><button type="button" onClick={onClose} className="-mr-2 grid size-11 place-items-center rounded-full hover:bg-black/5" aria-label="Fechar"><X className="size-5" /></button></div>
        <div className="p-5">{children}</div>
      </div>
    </div>, document.body)
}

export function NeedLogin({ title, children }: { title: string; children?: ReactNode }) {
  return <section className="wrap max-w-lg py-20 text-center"><h1 className="display text-4xl">{title}</h1><div className="mt-3 text-muted">{children ?? 'Entre com a sua conta Google. É a mesma conta de todos os sites da Daquebrada.'}</div><a href={googleLoginUrl()} className="btn-dark mt-6">Entrar com Google</a></section>
}

/** Logo do WhatsApp (a biblioteca de ícones não traz marcas). */
export function Zap({ className = 'size-5' }: { className?: string }) {
  return <svg viewBox="0 0 24 24" className={className} fill="currentColor" aria-hidden><path d="M12 2a9.9 9.9 0 0 0-8.5 15L2 22l5.2-1.4A9.9 9.9 0 1 0 12 2zm0 18a8 8 0 0 1-4.2-1.2l-.3-.2-3.1.8.8-3-.2-.3A8 8 0 1 1 12 20zm4.6-6c-.3-.1-1.5-.7-1.7-.8s-.4-.1-.6.1l-.8 1c-.1.2-.3.2-.5.1a6.6 6.6 0 0 1-3.3-2.9c-.2-.4.2-.4.7-1.3a.4.4 0 0 0 0-.4l-.8-1.9c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 0 0-.7.3 3 3 0 0 0-.9 2.2c0 1.3.9 2.5 1.1 2.7s1.9 2.9 4.5 4c1.7.7 2.3.8 3.1.6.5-.1 1.5-.6 1.7-1.2s.2-1.1.2-1.2-.2-.2-.5-.3z" /></svg>
}

export function Stepper({ value, onChange, min = 1, max = 99, label, small = false }: { value: number; onChange: (n: number) => void; min?: number; max?: number; label: string; small?: boolean }) {
  const b = `grid ${small ? 'size-10' : 'size-12'} place-items-center rounded-xl hover:bg-black/5 disabled:opacity-30`
  return <div className="inline-flex shrink-0 items-center rounded-xl bg-white ring-1 ring-black/10"><button type="button" aria-label={`Diminuir ${label}`} disabled={value <= min} onClick={() => onChange(value - 1)} className={b}><Minus className="size-4" /></button><span className="min-w-6 text-center font-bold tabular-nums" aria-live="polite">{value}</span><button type="button" aria-label={`Aumentar ${label}`} disabled={value >= max} onClick={() => onChange(value + 1)} className={b}><Plus className="size-4" /></button></div>
}

export function Pager({ meta, page, onPage }: { meta?: { last: number }; page: number; onPage: (n: number) => void }) {
  if (!meta || meta.last < 2) return null
  return <nav aria-label="Páginas" className="mt-6 flex items-center justify-center gap-3"><button type="button" disabled={page <= 1} onClick={() => onPage(page - 1)} className="btn-line btn-sm">Anterior</button><span className="text-sm">{page} de {meta.last}</span><button type="button" disabled={page >= meta.last} onClick={() => onPage(page + 1)} className="btn-line btn-sm">Próxima</button></nav>
}

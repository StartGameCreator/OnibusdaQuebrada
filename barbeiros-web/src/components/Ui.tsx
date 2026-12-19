import type { ReactNode } from 'react'
import { useEffect } from 'react'
import { createPortal } from 'react-dom'
import { Star, X } from 'lucide-react'

export function Spinner({ label = 'Carregando…' }: { label?: string }) {
  return <div className="flex items-center justify-center gap-3 py-16 text-sm text-neutral-500" role="status"><span className="h-6 w-1.5 pole-anim" aria-hidden />{label}</div>
}

export function ErrorNote({ error }: { error: unknown }) {
  return <p className="border-l-4 border-alert bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{error instanceof Error ? error.message : 'Algo deu errado.'}</p>
}

export function Empty({ title, children }: { title: string; children?: ReactNode }) {
  return (
    <div className="card px-6 py-12 text-center">
      <div className="mx-auto mb-4 h-1.5 w-16 pole" aria-hidden />
      <p className="display text-xl font-semibold">{title}</p>
      {children && <div className="mx-auto mt-2 max-w-md text-sm text-neutral-600">{children}</div>}
    </div>
  )
}

export function Stars({ value, size = 14 }: { value: number | null; size?: number }) {
  const v = value ?? 0
  return (
    <span className="inline-flex" aria-label={`${v.toFixed(1)} de 5`}>
      {[1, 2, 3, 4, 5].map((i) => <Star key={i} width={size} height={size} className={i <= Math.round(v) ? 'fill-brand text-brand' : 'text-neutral-300'} aria-hidden />)}
    </span>
  )
}

export function SectionTitle({ kicker, title, action }: { kicker?: string; title: ReactNode; action?: ReactNode }) {
  return (
    <div className="mb-6 flex flex-wrap items-end justify-between gap-3">
      <div>{kicker && <p className="kicker text-neutral-500">{kicker}</p>}<h2 className="display mt-1 text-3xl font-bold leading-none md:text-4xl">{title}</h2></div>
      {action}
    </div>
  )
}

export function Modal({ open, onClose, title, children, wide = false }: { open: boolean; onClose: () => void; title: string; children: ReactNode; wide?: boolean }) {
  useEffect(() => {
    if (!open) return
    const k = (e: KeyboardEvent) => { if (e.key === 'Escape') onClose() }
    document.addEventListener('keydown', k)
    document.body.style.overflow = 'hidden'
    return () => { document.removeEventListener('keydown', k); document.body.style.overflow = '' }
  }, [open, onClose])
  if (!open) return null
  return createPortal(
    <div className="fixed inset-0 z-50 flex items-end justify-center sm:items-center" role="dialog" aria-modal="true" aria-label={title}>
      <div className="absolute inset-0 bg-ink/70 backdrop-blur-sm" onClick={onClose} />
      <div className={`relative max-h-[92dvh] w-full overflow-y-auto bg-bone shadow-2xl ${wide ? 'sm:max-w-3xl' : 'sm:max-w-lg'}`}>
        <div className="sticky top-0 z-10 flex items-center justify-between border-b border-line bg-bone px-5 py-3">
          <h2 className="display text-lg font-semibold">{title}</h2>
          <button type="button" onClick={onClose} className="p-1 hover:bg-black/5" aria-label="Fechar"><X className="h-5 w-5" /></button>
        </div>
        <div className="p-5">{children}</div>
      </div>
    </div>, document.body)
}

export function Avatar({ name, url, size = 32 }: { name: string; url: string | null | undefined; size?: number }) {
  return url
    ? <img src={url} alt="" width={size} height={size} referrerPolicy="no-referrer" className="shrink-0 rounded-full object-cover" style={{ width: size, height: size }} />
    : <span className="grid shrink-0 place-items-center rounded-full bg-brand text-xs font-bold text-ink" style={{ width: size, height: size }}>{name.slice(0, 1).toUpperCase()}</span>
}

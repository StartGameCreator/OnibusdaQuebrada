import type { ReactNode } from 'react'
import { Loader2 } from 'lucide-react'

export function Loading({ label = 'Carregando…' }: { label?: string }) {
  return (
    <div role="status" className="flex items-center justify-center gap-2 p-8 text-neutral-400">
      <Loader2 className="animate-spin" size={20} /> {label}
    </div>
  )
}

export function ErrorState({ error }: { error: unknown }) {
  return <p role="alert" className="surface m-4 p-4 text-sm text-alert">{error instanceof Error ? error.message : 'Algo deu errado.'}</p>
}

export function PageHeader({ title, subtitle, action }: { title: string; subtitle?: string; action?: ReactNode }) {
  return (
    <header className="flex items-end justify-between gap-3 px-4 pb-3 pt-5">
      <div>
        <h1 className="text-2xl font-extrabold tracking-tight">{title}</h1>
        {subtitle && <p className="text-sm text-neutral-400">{subtitle}</p>}
      </div>
      {action}
    </header>
  )
}

/** Barrinhas animadas quando a rádio está tocando. */
export function Equalizer({ active }: { active: boolean }) {
  return (
    <span className="inline-flex h-4 items-end gap-0.5" aria-hidden="true">
      {[0, 0.2, 0.4, 0.1].map((d, i) => (
        <span key={i} className={`w-1 rounded-sm bg-brand ${active ? 'eq-bar' : 'h-1'}`} style={active ? { height: '100%', animationDelay: `${d}s` } : undefined} />
      ))}
    </span>
  )
}

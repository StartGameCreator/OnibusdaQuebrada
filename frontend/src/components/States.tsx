import type { ReactNode } from 'react'
import { AlertTriangle, Loader2 } from 'lucide-react'

export function Loading({ label = 'Carregando…' }: { label?: string }) {
  return (
    <div role="status" className="flex items-center justify-center gap-2 p-8 text-neutral-500">
      <Loader2 className="animate-spin" size={20} /> {label}
    </div>
  )
}

export function ErrorState({ error, children }: { error: unknown; children?: ReactNode }) {
  const msg = error instanceof Error ? error.message : 'Algo deu errado.'
  return (
    <div role="alert" className="surface m-4 flex items-start gap-3 p-4 text-sm">
      <AlertTriangle className="mt-0.5 shrink-0 text-alert" size={18} />
      <div>
        <p>{msg}</p>
        {children}
      </div>
    </div>
  )
}

export function Empty({ title, children }: { title: string; children?: ReactNode }) {
  return (
    <div className="p-8 text-center text-neutral-500">
      <p className="font-semibold text-ink dark:text-paper">{title}</p>
      {children && <div className="mt-1 text-sm">{children}</div>}
    </div>
  )
}

export function PageHeader({ title, subtitle, action }: { title: string; subtitle?: string; action?: ReactNode }) {
  return (
    <header className="flex items-end justify-between gap-3 px-4 pb-3 pt-5">
      <div>
        <h1 className="text-2xl font-extrabold tracking-tight">{title}</h1>
        {subtitle && <p className="text-sm text-neutral-500 dark:text-neutral-400">{subtitle}</p>}
      </div>
      {action}
    </header>
  )
}

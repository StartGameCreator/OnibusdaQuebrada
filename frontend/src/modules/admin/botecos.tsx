import { useState, type ReactNode } from 'react'
import { API_URL } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { ErrorState } from '@/components/States'

/** Peças comuns das telas do Botecos (ADR-100) e do Mecânicos (ADR-102) no painel. */
export const A = '/admin/botecos'
export const box = 'rounded-xl bg-white p-4 ring-1 ring-black/5 dark:bg-neutral-900'
export const btn = 'inline-flex items-center justify-center gap-1 rounded-lg px-2.5 py-1.5 text-xs font-semibold disabled:opacity-50'
export const primary = `${btn} bg-neutral-900 text-white dark:bg-yellow-400 dark:text-black`
export const plain = `${btn} bg-neutral-100 dark:bg-neutral-800`
export const danger = `${btn} bg-red-50 text-red-700 dark:bg-red-950 dark:text-red-300`
export const input = 'w-full rounded-lg border border-neutral-300 bg-white px-2 py-1.5 text-sm dark:border-neutral-700 dark:bg-neutral-900'

export const day = (iso: string | null | undefined) => (iso ? iso.slice(0, 10).split('-').reverse().join('/') : '—')
export const when = (iso: string | null | undefined) => (iso ? new Date(iso).toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short', timeZone: 'America/Sao_Paulo' }) : '—')
export const score = (c: number | null | undefined) => (c == null ? '—' : (c / 100).toLocaleString('pt-BR', { minimumFractionDigits: 2 }))
export const brl = (c: number) => (c / 100).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' })
/** "12,50" → 1250; vazio → null; texto inválido → undefined. */
export function cents(v: string): number | null | undefined {
  const t = v.trim()
  if (!t) return null
  const n = Number(t.replace(/\./g, '').replace(',', '.'))
  return Number.isFinite(n) && n >= 0 ? Math.round(n * 100) : undefined
}

export function Field({ label, hint, children, className = '' }: { label: string; hint?: string; children: ReactNode; className?: string }) {
  return <label className={`block text-sm ${className}`}><span className="mb-1 block font-semibold">{label}</span>{children}{hint && <span className="mt-1 block text-xs text-neutral-500">{hint}</span>}</label>
}

export function Tabs<T extends string>({ tabs, tab, onTab }: { tabs: [T, string][]; tab: T; onTab: (t: T) => void }) {
  return (
    <div role="tablist" className="flex gap-1 overflow-x-auto">
      {tabs.map(([k, l]) => <button key={k} role="tab" aria-selected={tab === k} onClick={() => onTab(k)} className={`${btn} shrink-0 px-3 py-2 text-sm ${tab === k ? 'bg-neutral-900 text-white dark:bg-yellow-400 dark:text-black' : 'bg-white ring-1 ring-black/5 dark:bg-neutral-900'}`}>{l}</button>)}
    </div>
  )
}

/** Pede o motivo na própria linha (o lojista lê este texto). */
export function ReasonButton({ label, hint, busy, onSend, className = danger }: { label: ReactNode; hint: string; busy?: boolean; onSend: (reason: string) => void; className?: string }) {
  const [open, setOpen] = useState(false); const [text, setText] = useState('')
  if (!open) return <button disabled={busy} onClick={() => setOpen(true)} className={className}>{label}</button>
  return (
    <form className="flex w-full flex-wrap gap-2" onSubmit={(e) => { e.preventDefault(); onSend(text.trim()); setOpen(false); setText('') }}>
      <input autoFocus required minLength={5} maxLength={400} value={text} onChange={(e) => setText(e.target.value)} placeholder={hint} aria-label={hint} className={`${input} min-w-48 flex-1`} />
      <button className={danger}>Confirmar</button><button type="button" onClick={() => setOpen(false)} className={plain}>Cancelar</button>
    </form>
  )
}

/** Baixa o CSV com o login da pessoa. */
export function CsvButton({ path, name, prefix = 'botecos', children }: { path: string; name: string; prefix?: string; children: ReactNode }) {
  const [error, setError] = useState<Error | null>(null)
  const go = async () => {
    setError(null)
    try {
      const res = await fetch(`${API_URL}${path}`, { headers: { Authorization: `Bearer ${useAuthStore.getState().token}`, Accept: 'text/csv, application/json' } })
      if (!res.ok) throw new Error(((await res.json().catch(() => ({}))) as { message?: string }).message ?? 'Não foi possível gerar a planilha.')
      const a = Object.assign(document.createElement('a'), { href: URL.createObjectURL(await res.blob()), download: `${prefix}-${name}.csv` })
      a.click(); setTimeout(() => URL.revokeObjectURL(a.href), 5000)
    } catch (e) { setError(e as Error) }
  }
  return <><button onClick={() => void go()} className={plain}>{children}</button>{error && <ErrorState error={error} />}</>
}

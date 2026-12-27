import { Star } from 'lucide-react'
import { one } from '@/services/format'

/** Nota com uma estrela; o número sempre aparece, então a estrela é decoração. */
export function Rating({ value, count, className = '' }: { value: number | null; count?: number; className?: string }) {
  if (value == null) return <span className={`text-sm text-muted ${className}`}>Nova por aqui</span>
  return <span className={`inline-flex items-center gap-1 text-sm ${className}`}><Star className="size-4 fill-ink" strokeWidth={0} aria-hidden /><b>{one(value)}</b>{count != null && <span className="text-muted">({count})</span>}</span>
}

/** Cinco botões grandes para dar a nota. */
export function StarInput({ label, value, onChange }: { label: string; value: number; onChange: (n: number) => void }) {
  return <fieldset className="flex flex-wrap items-center justify-between gap-x-4"><legend className="float-left text-sm font-bold">{label}</legend><div className="flex">{[1, 2, 3, 4, 5].map((n) => <label key={n} className="cursor-pointer rounded-lg p-1.5 focus-within:outline-3 focus-within:outline-brand-strong"><input type="radio" className="sr-only" name={label} checked={value === n} onChange={() => onChange(n)} aria-label={`${n} de 5`} /><Star className={`size-7 ${n <= value ? 'fill-brand-strong text-brand-strong' : 'text-neutral-300'}`} aria-hidden /></label>)}</div></fieldset>
}

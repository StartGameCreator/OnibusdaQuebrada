import { useEffect, useRef, useState, type ReactNode } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { Camera } from 'lucide-react'
import { shrink } from '@/services/api'
import { cents, priceInput } from '@/services/format'
import type { Managed } from '@/services/types'
import { ErrorNote, Field } from '@/components/Ui'

export const base = (id: number) => `/delivery/painel/${id}`

/** Toda gravação do cadastro devolve a loja inteira: guarda no cache e as abas se atualizam. */
export function useSaved(id: number) {
  const qc = useQueryClient()
  return (r?: { data: Managed }) => { if (r?.data?.status) qc.setQueryData(['panel', String(id)], r); else void qc.invalidateQueries({ queryKey: ['panel', String(id)] }); for (const k of ['mine', 'store', 'home', 'store-modes']) void qc.invalidateQueries({ queryKey: [k] }) }
}

/** Botão de escolher foto (câmera ou galeria). */
export function PhotoButton({ label, busy, onPick, multiple = false, className = 'btn-line btn-sm' }: { label: string; busy: boolean; onPick: (f: File[]) => void; multiple?: boolean; className?: string }) {
  return <label className={`${className} cursor-pointer focus-within:outline-3 focus-within:outline-brand-strong ${busy ? 'pointer-events-none opacity-60' : ''}`}><Camera className="size-4" aria-hidden />{busy ? 'Enviando…' : label}<input type="file" accept="image/*" multiple={multiple} disabled={busy} className="sr-only" onChange={(e) => { const f = [...(e.target.files ?? [])]; e.target.value = ''; if (f.length) onPick(f) }} /></label>
}
export async function form(file: File, more: Record<string, string> = {}) {
  const f = new FormData(); f.set('photo', await shrink(file)); Object.entries(more).forEach(([k, v]) => f.set(k, v)); return f
}

export const Group = ({ title, hint, children }: { title: string; hint?: string; children: ReactNode }) => <fieldset className="surface grid gap-4 p-5 sm:grid-cols-2"><legend className="sr-only">{title}</legend><div className="sm:col-span-2"><h2 className="display text-xl">{title}</h2>{hint && <p className="mt-1 text-sm text-muted">{hint}</p>}</div>{children}</fieldset>

export function SaveBar({ busy, ok, error, dirty }: { busy: boolean; ok: boolean; error: unknown; dirty: boolean }) {
  return <div className="sticky bottom-0 z-10 -mx-4 border-t border-line bg-mist px-4 py-3">{!!error && <div className="mb-2"><ErrorNote error={error} /></div>}<div className="flex items-center gap-3"><button disabled={busy} className="btn-dark">{busy ? 'Salvando…' : 'Salvar'}</button><span role="status" className="text-sm text-muted">{ok && !dirty ? 'Salvo.' : dirty ? 'Há mudanças para salvar.' : ''}</span></div></div>
}

export const Check = ({ checked, onChange, children, disabled = false }: { checked: boolean; onChange: (v: boolean) => void; children: ReactNode; disabled?: boolean }) => <label className="flex min-h-10 items-center gap-2 text-sm font-semibold"><input type="checkbox" checked={checked} disabled={disabled} onChange={(e) => onChange(e.target.checked)} className="size-5 shrink-0 accent-ink" />{children}</label>

/** Campo de dinheiro: guarda centavos; texto inválido trava o envio do formulário. */
export function Money({ label, value, onChange, hint, required = false, className }: { label: string; value: number | null; onChange: (c: number | null) => void; hint?: ReactNode; required?: boolean; className?: string }) {
  const [t, setT] = useState(priceInput(value))
  const last = useRef(value)
  useEffect(() => { if (value !== last.current) { last.current = value; setT(priceInput(value)) } }, [value])
  return <Field label={label} hint={hint} className={className}><span className="flex items-center gap-2"><span className="text-sm text-muted">R$</span><input value={t} required={required} inputMode="decimal" className="field min-w-0" onChange={(e) => { setT(e.target.value); const c = cents(e.target.value); e.target.setCustomValidity(c === undefined ? 'Escreva um valor como 12,50.' : ''); if (c !== undefined) { last.current = c; onChange(c) } }} /></span></Field>
}
/** Porcentagem em pontos-base: 12,5 → 1250. */
export function Percent({ label, value, onChange, hint }: { label: string; value: number; onChange: (bp: number) => void; hint?: string }) {
  return <Field label={label} hint={hint}><span className="flex items-center gap-2"><input type="number" min="0.01" max="100" step="0.01" required value={value ? value / 100 : ''} onChange={(e) => onChange(Math.round(Number(e.target.value) * 100))} className="field" />%</span></Field>
}
export const Num = ({ label, value, onChange, min = 0, max, hint, required = false, step }: { label: string; value: number | null; onChange: (n: number | null) => void; min?: number; max?: number; hint?: ReactNode; required?: boolean; step?: string }) => <Field label={label} hint={hint}><input type="number" min={min} max={max} step={step} required={required} value={value ?? ''} onChange={(e) => onChange(e.target.value === '' ? null : Number(e.target.value))} className="field" /></Field>

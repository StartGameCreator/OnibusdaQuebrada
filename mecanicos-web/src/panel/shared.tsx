import type { ReactNode } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { Camera } from 'lucide-react'
import { shrink } from '@/services/api'
import type { Managed } from '@/services/types'
import { ErrorNote } from '@/components/Ui'

export const base = (id: number) => `/mecanicos/painel/${id}`

/** Toda gravação do cadastro devolve a oficina inteira: guarda no cache e as abas se atualizam. */
export function useSaved(id: number) {
  const qc = useQueryClient()
  return (r?: { data: Managed }) => { if (r?.data?.status) qc.setQueryData(['panel', String(id)], r); else void qc.invalidateQueries({ queryKey: ['panel', String(id)] }); for (const k of ['mine', 'shop', 'home']) void qc.invalidateQueries({ queryKey: [k] }) }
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
  return <div className="sticky bottom-0 z-10 -mx-4 border-t border-line bg-mist/95 px-4 py-3">{!!error && <div className="mb-2"><ErrorNote error={error} /></div>}<div className="flex items-center gap-3"><button disabled={busy} className="btn-dark">{busy ? 'Salvando…' : 'Salvar'}</button><span role="status" className="text-sm text-muted">{ok && !dirty ? 'Salvo.' : dirty ? 'Há mudanças para salvar.' : ''}</span></div></div>
}

export const Check = ({ checked, onChange, children, disabled = false }: { checked: boolean; onChange: (v: boolean) => void; children: ReactNode; disabled?: boolean }) => <label className="flex min-h-10 items-center gap-2 text-sm font-semibold"><input type="checkbox" checked={checked} disabled={disabled} onChange={(e) => onChange(e.target.checked)} className="size-5 shrink-0 accent-ink" />{children}</label>

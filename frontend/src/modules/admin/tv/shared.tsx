import { useRef, useState, type ReactNode } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowDown, ArrowUp, ImagePlus, Trash2 } from 'lucide-react'
import { api, apiUpload } from '@/services/api'
import { ErrorState } from '@/components/States'
import { danger, input, plain } from '@/modules/admin/botecos'

export const A = '/admin/tv'
export const line = 'divide-y divide-black/5 dark:divide-white/10'
export const soft = 'text-xs text-neutral-500'
export const sub = 'rounded-lg bg-neutral-50 p-3 dark:bg-neutral-950'

export interface Cat { id: number; name: string; slug: string; active: boolean; children?: Cat[] }
export interface Lists { status: Record<string, string>; stream_status: Record<string, string>; ratings: Record<string, string>; rights: Record<string, string>; icons: string[]; blocks: Record<string, string>; reasons: Record<string, string>; channels: Cat[] }
export interface Top { title: string; slug: string | null; channel: string | null; plays: number; views: number; completes: number; average_seconds: number | null }
export interface Overview { perms: string[]; sees_all: boolean; cards: Record<string, number>; top: Top[] | null; require_approval: boolean; media_hosts: string[]; upload: { types: string[]; max_gb: number } | null; timezone: string; today: string; lists: Lists }
export interface Meta { total: number; page: number; last: number }

/** "2027-01-04T20:00" (já no fuso da TV) → "04/01/2027 20:00" */
export const at = (v: string | null | undefined) => (v ? `${v.slice(8, 10)}/${v.slice(5, 7)}/${v.slice(0, 4)} ${v.slice(11, 16)}` : '')
export const clock = (s: number | null | undefined) => { if (!s) return ''; const h = Math.floor(s / 3600), m = Math.floor((s % 3600) / 60), x = String(s % 60).padStart(2, '0'); return h ? `${h}:${String(m).padStart(2, '0')}:${x}` : `${m}:${x}` }
export const addDays = (d: string, n: number) => new Date(Date.parse(`${d}T12:00:00Z`) + n * 86_400_000).toISOString().slice(0, 10)
export const num = (n: number) => n.toLocaleString('pt-BR')

/** Tudo da TV no painel fica sob a chave tv-admin: salvou, a tela inteira se atualiza. */
export function useAct<V, R = unknown>(fn: (v: V) => Promise<R>, onSuccess?: (r: R) => void) {
  const qc = useQueryClient()
  return useMutation({ mutationFn: fn, onSuccess: (r) => { void qc.invalidateQueries({ queryKey: ['tv-admin'] }); onSuccess?.(r) } })
}
export const send = <T,>(path: string, method: string, body?: unknown) => api<T>(`${A}/${path}`, { method, body })

export function Pager({ meta, onPage }: { meta?: Meta; onPage: (n: number) => void }) {
  if (!meta || meta.last <= 1) return null
  return <div className="mt-3 flex items-center gap-2 text-sm"><button disabled={meta.page <= 1} onClick={() => onPage(meta.page - 1)} className={plain}>Anterior</button> {meta.page} de {meta.last} <button disabled={meta.page >= meta.last} onClick={() => onPage(meta.page + 1)} className={plain}>Próxima</button></div>
}

export function CategorySelect({ channels, value, onChange, required, empty, onlyChannels = false }: { channels: Cat[]; value: number | null; onChange: (v: number | null) => void; required?: boolean; empty: string; onlyChannels?: boolean }) {
  return (
    <select required={required} value={value ?? ''} onChange={(e) => onChange(e.target.value ? Number(e.target.value) : null)} className={input}>
      <option value="">{empty}</option>
      {channels.map((c) => onlyChannels || !c.children?.length ? <option key={c.id} value={c.id}>{c.name}</option> : <optgroup key={c.id} label={c.name}><option value={c.id}>{c.name} (canal inteiro)</option>{c.children.map((x) => <option key={x.id} value={x.id}>{x.name}</option>)}</optgroup>)}
    </select>
  )
}

/** Mover para cima e para baixo: manda a lista inteira na nova ordem. */
export function Order({ ids, i, path, name }: { ids: number[]; i: number; path: string; name: string }) {
  const m = useAct((next: number[]) => send(path, 'PUT', { ids: next }))
  const move = (d: number) => { const n = [...ids]; const [x] = n.splice(i, 1); n.splice(i + d, 0, x!); m.mutate(n) }
  return <span className="inline-flex gap-1"><button type="button" disabled={i === 0 || m.isPending} onClick={() => move(-1)} aria-label={`Subir ${name}`} className={plain}><ArrowUp size={14} /></button><button type="button" disabled={i === ids.length - 1 || m.isPending} onClick={() => move(1)} aria-label={`Descer ${name}`} className={plain}><ArrowDown size={14} /></button></span>
}

/** Envia e troca a imagem na hora. O servidor confere, reduz e converte para WebP. */
export function ImageField({ type, id, url, own = !!url, label, hint, disabled }: { type: string; id: number; url: string | null; own?: boolean; label: string; hint?: string; disabled?: boolean }) {
  const file = useRef<HTMLInputElement>(null)
  const m = useAct((f: File | null) => {
    if (!f) return send(`imagens/${type}/${id}`, 'DELETE')
    const form = new FormData(); form.append('photo', f)
    return apiUpload(`${A}/imagens/${type}/${id}`, form)
  })
  return (
    <div className="text-sm">
      <p className="mb-1 font-semibold">{label}</p>
      <div className="flex flex-wrap items-center gap-3">
        {url ? <img src={url} alt="" className="aspect-video w-36 rounded-lg bg-neutral-100 object-cover dark:bg-neutral-800" /> : <span className="grid aspect-video w-36 place-items-center rounded-lg border border-dashed border-neutral-300 text-xs text-neutral-500 dark:border-neutral-700">Sem imagem</span>}
        <span className="flex flex-wrap gap-2">
          <input ref={file} type="file" accept="image/jpeg,image/png,image/webp" className="sr-only" tabIndex={-1} aria-hidden onChange={(e) => { const f = e.target.files?.[0]; if (f) m.mutate(f); e.target.value = '' }} />
          <button type="button" disabled={disabled || m.isPending} onClick={() => file.current?.click()} className={plain}><ImagePlus size={14} /> {m.isPending ? 'Enviando…' : own ? 'Trocar' : 'Enviar imagem'}</button>
          {own && <button type="button" disabled={disabled || m.isPending} onClick={() => m.mutate(null)} className={danger}><Trash2 size={14} /> Tirar</button>}
        </span>
      </div>
      {hint && <p className={`mt-1 ${soft}`}>{hint}</p>}
      {m.error && <ErrorState error={m.error} />}
    </div>
  )
}

/** Exclusão em dois toques, na própria linha. */
export function DeleteButton({ busy, onYes, label = 'Excluir', ask = 'Excluir mesmo?' }: { busy?: boolean; onYes: () => void; label?: ReactNode; ask?: string }) {
  const [on, setOn] = useState(false)
  return on ? <span className="inline-flex items-center gap-1 text-xs"><b>{ask}</b><button type="button" disabled={busy} onClick={() => { setOn(false); onYes() }} className={danger}>Sim</button><button type="button" onClick={() => setOn(false)} className={plain}>Não</button></span>
    : <button type="button" disabled={busy} onClick={() => setOn(true)} className={danger}><Trash2 size={14} /> {label}</button>
}

export interface ProgramRow { id: number; slug: string; title: string; subtitle: string | null; kind: 'single' | 'series'; rating: string; status: string; status_label: string; scheduled: boolean; featured: boolean; review_note: string | null; category: string | null; subcategory: string | null; publish_at: string | null; cover: string | null; author: string | null; mine: boolean; videos: number; episodes_review: number; suggested_at: string | null; can_publish: boolean }

/** Escolha de programa com busca pelo nome. */
export function ProgramPicker({ value, name, onPick }: { value: number | null; name: string | null; onPick: (p: ProgramRow | null) => void }) {
  const [q, setQ] = useState(''); const [open, setOpen] = useState(false)
  const r = useQuery({ queryKey: ['tv-admin', 'pick', q], enabled: open, queryFn: () => api<{ data: ProgramRow[] }>(`${A}/programas?q=${encodeURIComponent(q)}`) })
  if (value) return <div className="flex items-center gap-2 text-sm"><b className="min-w-0 truncate">{name ?? 'Programa escolhido'}</b><button type="button" onClick={() => onPick(null)} className={plain}>Trocar</button></div>
  return (
    <div>
      <input value={q} onFocus={() => setOpen(true)} onChange={(e) => { setQ(e.target.value); setOpen(true) }} placeholder="Digite o nome do programa" aria-label="Procurar programa" className={input} />
      {open && r.data && <ul className={`mt-1 max-h-52 overflow-y-auto rounded-lg ring-1 ring-black/10 dark:ring-white/10 ${line}`}>{r.data.data.length ? r.data.data.map((p) => <li key={p.id}><button type="button" onClick={() => { onPick(p); setOpen(false); setQ('') }} className="flex w-full items-center gap-2 px-2 py-1.5 text-left text-sm hover:bg-neutral-100 dark:hover:bg-neutral-800"><span className="min-w-0 flex-1 truncate">{p.title}</span><span className={soft}>{p.status_label}</span></button></li>) : <li className="px-2 py-1.5 text-sm text-neutral-500">Nenhum programa com esse nome.</li>}</ul>}
    </div>
  )
}

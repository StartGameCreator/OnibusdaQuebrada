import { useState, type ReactNode } from 'react'
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { api } from '@/services/api'
import { ECOSYSTEM } from '@/ecosystem'
import { cents, Field, input, plain } from '@/modules/admin/botecos'

/** Peças comuns do painel do Delivery Food (ADR-107). */
export const A = '/admin/delivery'
export const SITE = ECOSYSTEM.delivery.url
export const line = 'divide-y divide-black/5 dark:divide-white/10'
export const soft = 'text-xs text-neutral-500'
export const tag = 'rounded bg-neutral-100 px-1.5 py-0.5 text-[11px] font-bold dark:bg-neutral-800'
export const hot = 'rounded bg-yellow-400 px-1.5 py-0.5 text-[11px] font-bold text-black'

export interface Report { totals: Record<string, number>; series: { day: string; orders: number; sales_cents: number }[]; by_method: { label: string; cents: number }[]; by_area: { name: string; count: number }[]; products: { name: string; qty: number; cents: number }[]; customers: { total: number; returning: number; new: number }; times: { prep_min: number | null; total_min: number | null; late_bp: number | null }; visits: { views: number; carts: number; whatsapp: number; conversion_bp: number | null } }
export interface Lists { store_status: Record<string, string>; courier_status: Record<string, string>; order_status: Record<string, string>; payment_status: Record<string, string>; icons: string[]; reasons: Record<string, string>; docs: Record<string, string> }
export interface Overview { perms: string[]; stores: Record<string, number>; couriers: Record<string, number>; couriers_online: number; orders: Record<string, number>; open_reports: number; open_tickets: number; refunds_waiting: number; month: Report | null; lists: Lists }
export interface Shop { id: number; name: string; slug?: string }
interface Meta { total: number; page: number; last: number }

export function Pager({ meta, page, onPage }: { meta?: Meta; page: number; onPage: (n: number) => void }) {
  if (!meta || meta.last <= 1) return null
  return <div className="mt-3 flex items-center gap-2 text-sm"><button disabled={page <= 1} onClick={() => onPage(page - 1)} className={plain}>Anterior</button> {page} de {meta.last} <button disabled={page >= meta.last} onClick={() => onPage(page + 1)} className={plain}>Próxima</button></div>
}
/** Lista paginada com filtros: página volta para a primeira quando o filtro muda. */
export function useList<T>(path: string, filters: Record<string, string> = {}) {
  const f = new URLSearchParams(Object.entries(filters).filter(([, v]) => v)).toString()
  const [at, setAt] = useState({ f, page: 1 })
  const page = at.f === f ? at.page : 1
  const q = useQuery({ queryKey: ['dl-admin', path, f, page], queryFn: () => api<{ data: T[]; meta: Meta }>(`${A}/${path}?${f}${f && '&'}page=${page}`), placeholderData: keepPreviousData })
  return { ...q, rows: q.data?.data ?? [], pager: <Pager meta={q.data?.meta} page={page} onPage={(n) => setAt({ f, page: n })} /> }
}
/** Gravação qualquer da área: ao terminar, tudo da área se atualiza. */
export function useAct(onDone?: () => void) {
  const qc = useQueryClient()
  return useMutation({ mutationFn: (v: { path: string; method?: string; body?: unknown }) => api(`${A}/${v.path}`, { method: v.method ?? 'POST', body: v.body }), onSuccess: () => { void qc.invalidateQueries({ queryKey: ['dl-admin'] }); onDone?.() } })
}
export const Search = ({ value, onChange, label }: { value: string; onChange: (v: string) => void; label: string }) => <input value={value} onChange={(e) => onChange(e.target.value)} placeholder={label} aria-label={label} className={`${input} max-w-xs`} />
export const Pick = ({ value, onChange, options, all, label }: { value: string; onChange: (v: string) => void; options: Record<string, string>; all?: string; label: string }) => <select value={value} onChange={(e) => onChange(e.target.value)} aria-label={label} className={`${input} !w-auto`}>{all && <option value="">{all}</option>}{Object.entries(options).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select>
export const ShopLink = ({ s }: { s: Shop | null | undefined }) => (s ? s.slug ? <a href={`${SITE}/loja/${s.slug}`} target="_blank" rel="noopener" className="font-semibold underline">{s.name}</a> : <b>{s.name}</b> : <span>Loja apagada</span>)
export const None = ({ children }: { children: ReactNode }) => <p className="text-sm text-neutral-500">{children}</p>

/** Campo de dinheiro em centavos. Texto inválido trava o envio. */
export function Money({ label, value, onChange, required = false, hint }: { label: string; value: number | null | undefined; onChange: (c: number | null) => void; required?: boolean; hint?: string }) {
  const [t, setT] = useState(value == null ? '' : (value / 100).toFixed(2).replace('.', ','))
  return <Field label={label} hint={hint}><input value={t} required={required} inputMode="decimal" placeholder="R$" className={input} onChange={(e) => { setT(e.target.value); const c = cents(e.target.value); e.target.setCustomValidity(c === undefined ? 'Escreva um valor como 12,50.' : ''); if (c !== undefined) onChange(c) }} /></Field>
}
export const toLocal = (iso: string | null | undefined) => { if (!iso) return ''; const d = new Date(iso); return new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 16) }
export const fromLocal = (v: string) => (v ? new Date(v).toISOString() : null)
export const pct = (bp: number | null | undefined) => (bp == null ? '–' : `${(bp / 100).toLocaleString('pt-BR', { maximumFractionDigits: 2 })}%`)

import { useEffect, useState, type ReactNode } from 'react'
import { useQuery } from '@tanstack/react-query'
import QRCode from 'qrcode'
import { Printer, X } from 'lucide-react'
import { api, API_URL } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { usePanel } from '@/pages/PanelPages'

export type OpType = { id: number; key: string; name: string; stage: string | null; piece_step: string | null; position: number; default_minutes: number | null
  default_work_center_id: number | null; checklist: string[]; quality_kind: string | null; default_on: boolean; active: boolean }
export type PcpMeta = { types: OpType[]; settings: { workdays: number[]; day_start: string; day_minutes: number }; stages: Record<string, string>; piece_steps: Record<string, string>
  quality_kinds: Record<string, string>; statuses: Record<string, string>; nc_causes: Record<string, string>; machine_types: Record<string, string> }
export type Op = { id: number; production_order_id: number; operation_type_id: number | null; name: string; stage: string | null; piece_step: string | null; position: number
  status: 'pending' | 'in_progress' | 'paused' | 'done' | 'skipped'; status_label: string; assigned_user_id: number | null; assigned: string | null; work_center_id: number | null
  work_center: string | null; planned_start: string | null; planned_end: string | null; started_at: string | null; finished_at: string | null; estimated_minutes: number | null
  actual_minutes: number; checklist: { label: string; done: boolean }[]; depends_on: number[]; materials: { name: string; quantity: number; unit: string }[]; notes: string | null
  quality_kind: string | null; is_rework: boolean; nonconformity_id: number | null; photos?: number[]
  order?: { id: number; code: string; priority: number; released: boolean; due_on: string | null } | null }
export type PoRow = { id: number; code: string; stage: string; stage_label: string; priority: number; due_on: string | null; planned_start: string | null; planned_end: string | null
  late: boolean; released_at: string | null; validated: boolean; operations: number; done: number; actual_minutes: number; open_ncs: number
  current: { id: number; name: string; status: string } | null; order: { id: number; code: string; customer: string | null } | null; project: { id: number; title: string; code: string } | null }
export type Piece = { id: number; uid: string; qr: string; component_code: string; name: string; length_mm: number; width_mm: number; thickness_mm: number | null
  plan_sheet_index: number | null; last_step: string | null; last_step_label: string | null; status: string; material?: string | null }

export const PRIO: Record<number, [string, string]> = { 1: ['Urgente', 'border-alert text-alert'], 2: ['Alta', 'border-amber-500 text-amber-700 dark:text-amber-300'], 3: ['Normal', ''], 4: ['Baixa', 'opacity-70'], 5: ['Quando der', 'opacity-60'] }
export const OP_TONE: Record<string, string> = { pending: '', in_progress: 'border-sky-500 text-sky-700 dark:text-sky-300', paused: 'border-amber-500 text-amber-700 dark:text-amber-300',
  done: 'border-ok text-ok', skipped: 'opacity-60' }

export const mins = (m: number | null | undefined) => (m == null ? '—' : m < 60 ? `${m} min` : `${Math.floor(m / 60)} h${m % 60 ? ` ${m % 60}` : ''}`)
export const day = (iso: string | null) => (iso ? (/^\d{4}-\d{2}-\d{2}$/.test(iso) ? iso.split('-').reverse().join('/') : new Date(iso).toLocaleDateString('pt-BR')) : '')
export const when = (iso: string | null) => (iso ? new Date(iso).toLocaleString('pt-BR', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' }) : '')
export const isoDay = (d: Date) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`

export function usePcpMeta() {
  const { id } = usePanel()
  return useQuery({ queryKey: ['mc-pcp-meta', id], queryFn: () => api<{ data: PcpMeta }>(`/marceneiro/painel/${id}/pcp/config`), staleTime: 60_000 })
}

/** Painel lateral (no celular ocupa a tela). */
export function Side({ title, onClose, children, wide = false }: { title: string; onClose: () => void; children: ReactNode; wide?: boolean }) {
  useEffect(() => { const k = (e: KeyboardEvent) => { if (e.key === 'Escape') onClose() }; window.addEventListener('keydown', k); return () => window.removeEventListener('keydown', k) }, [onClose])
  return (
    <div className="fixed inset-0 z-50 flex justify-end bg-black/40" onClick={onClose}>
      <div role="dialog" aria-modal="true" aria-label={title} onClick={(e) => e.stopPropagation()} className={`h-full w-full ${wide ? 'max-w-3xl' : 'max-w-lg'} overflow-y-auto bg-mist p-5 shadow-2xl dark:bg-[#141210]`}>
        <div className="mb-3 flex items-center gap-2"><h3 className="min-w-0 truncate text-lg font-black">{title}</h3><button type="button" onClick={onClose} aria-label="Fechar" className="ml-auto rounded-lg p-2 hover:bg-black/5 dark:hover:bg-white/10"><X size={18} /></button></div>
        {children}
      </div>
    </div>
  )
}

/** Foto do disco privado: baixada com o token e mostrada por URL local. */
export function PrivatePhoto({ path, className = '' }: { path: string; className?: string }) {
  const [url, setUrl] = useState<string | null>(null)
  useEffect(() => {
    let u: string | null = null
    const token = useAuthStore.getState().token
    fetch(`${API_URL}${path}`, { headers: token ? { Authorization: `Bearer ${token}` } : {} }).then((r) => (r.ok ? r.blob() : null)).then((b) => { if (b) { u = URL.createObjectURL(b); setUrl(u) } }).catch(() => {})
    return () => { if (u) URL.revokeObjectURL(u) }
  }, [path])
  return url ? <a href={url} target="_blank" rel="noreferrer"><img src={url} alt="Foto da produção" className={`rounded-lg object-cover ${className}`} /></a> : <span className={`block animate-pulse rounded-lg bg-black/10 dark:bg-white/10 ${className}`} />
}

export function Qr({ text, size = '20mm' }: { text: string; size?: string }) {
  const [svg, setSvg] = useState('')
  useEffect(() => { QRCode.toString(text, { type: 'svg', margin: 0, errorCorrectionLevel: 'M' }).then(setSvg).catch(() => setSvg('')) }, [text])
  return <span className="block shrink-0" style={{ width: size, height: size }} aria-hidden dangerouslySetInnerHTML={{ __html: svg }} />
}

/** Etiquetas 60×40 mm com QR de rastreio (mc:pc:PC-…). */
export function PieceLabels({ pieces, order, customer, onClose }: { pieces: Piece[]; order: string; customer: string | null; onClose: () => void }) {
  return (
    <div className="fixed inset-0 z-[60] overflow-y-auto bg-black/50 p-4" onClick={onClose}>
      <style>{`@media print { @page { margin: 5mm; } body * { visibility: hidden !important; } .mc-labels, .mc-labels * { visibility: visible !important; } .mc-labels { position: absolute; left: 0; top: 0; background: #fff; padding: 0 !important; } .mc-labels-bar { display: none !important; } }`}</style>
      <div className="mc-labels mx-auto max-w-3xl rounded-2xl bg-white p-4 text-black" onClick={(e) => e.stopPropagation()}>
        <div className="mc-labels-bar mb-3 flex gap-2"><b className="text-lg">{pieces.length} etiqueta(s) de peça</b><button type="button" onClick={() => window.print()} className="btn-primary ml-auto min-h-10 text-sm"><Printer size={16} /> Imprimir</button>
          <button type="button" onClick={onClose} aria-label="Fechar" className="rounded-lg p-2 hover:bg-black/5"><X size={18} /></button></div>
        <div className="flex flex-wrap gap-2">{pieces.map((p) => (
          <div key={p.id} className="flex gap-2 border border-black p-2" style={{ width: '60mm', height: '40mm', breakInside: 'avoid' }}>
            <div className="flex min-w-0 flex-1 flex-col justify-between">
              <p className="truncate text-[11px] font-bold leading-tight">{p.name}</p>
              <p className="text-[10px] leading-tight">{p.length_mm} × {p.width_mm}{p.thickness_mm ? ` × ${p.thickness_mm}` : ''} mm</p>
              <p className="truncate text-[9px] leading-tight">{p.material ?? ''}{p.plan_sheet_index ? ` · chapa ${p.plan_sheet_index}` : ''}</p>
              <p className="truncate text-[9px] leading-tight">{order}{customer ? ` · ${customer}` : ''}</p>
              <p className="font-mono text-[11px] font-bold">{p.uid}</p>
            </div>
            <Qr text={p.qr} size="22mm" />
          </div>
        ))}</div>
      </div>
    </div>
  )
}

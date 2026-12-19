import { useQuery } from '@tanstack/react-query'
import { api } from '@/services/api'
import { usePanel } from '@/pages/PanelPages'

export type Crew = { id: number; name: string; kind: string; leader_user_id: number | null; leader: string | null; member_ids: number[]; members: string[]; external_members: string | null; active: boolean }
export type Vehicle = { id: number; name: string; plate: string | null; capacity_kg: number | null; capacity_m3: number | null; status: string; notes: string | null }
export type LogMeta = { kinds: Record<string, string>; statuses: Record<string, string>; occurrence_kinds: Record<string, string>; service_categories: Record<string, string>; ticket_statuses: Record<string, string>
  can_manage: boolean; vehicles: Vehicle[]; crews: Crew[]; people: { user_id: number; name: string | null; role: string }[]; work_centers: { id: number; name: string; has_rate: boolean }[] }

export type DeliveryRow = { id: number; code: string; kind: string; kind_label: string; status: string; status_label: string; scheduled_start: string | null; scheduled_end: string | null; route_date: string | null
  route_position: number | null; vehicle_id: number | null; vehicle: string | null; crew_id: number | null; crew: string | null; driver_user_id: number | null; driver: string | null; address: string | null
  lat: number | null; lng: number | null; contact_name: string | null; contact_phone: string | null; ticket_id: number | null; open_occurrences?: number
  order: { id: number; code: string; status: string; customer: string | null; project: string | null; project_id: number | null } | null; completed_at: string | null; received_by_name: string | null; customer_rating: number | null }

export type CheckItem = { label: string; done: boolean }
export type Job = DeliveryRow & { instructions: string | null; loading_checklist: CheckItem[]; tools_checklist: CheckItem[]; project: { id: number; title: string; viewer: string } | null
  manual: { ok?: boolean; steps?: { number: number; module_label: string; title: string; description: string; component_codes: string[]; hardware: { name: string; quantity: number }[]; tools: string[] }[]; safety?: string[] } | null; hardware: { name: string; quantity: number }[]
  pieces: { uid: string; name: string; length_mm: number; width_mm: number; thickness_mm: number | null; last_step: string | null }[]
  volumes: { code: string; description: string; pieces: number; loaded: boolean; delivered: boolean; damaged: boolean }[]
  occurrences: { id: number; kind: string; kind_label: string; description: string; parts_needed: { name: string; quantity: number }[]; status: string; ticket_id: number | null }[]
  photos: { id: number; kind: string }[]; completion_term: string | null; completion_hash: string | null; customer_comment: string | null; failure_reason: string | null; can_manage: boolean }

export const D_TONE: Record<string, string> = { scheduled: '', loading: 'border-sky-500 text-sky-700 dark:text-sky-300', in_transit: 'border-sky-500 text-sky-700 dark:text-sky-300',
  on_site: 'border-amber-500 text-amber-700 dark:text-amber-300', completed: 'border-ok text-ok', failed: 'border-alert text-alert', cancelled: 'opacity-60' }

export function useLogMeta() {
  const { id } = usePanel()
  return useQuery({ queryKey: ['mc-log-meta', id], queryFn: () => api<{ data: LogMeta }>(`/marceneiro/painel/${id}/entregas/meta`), staleTime: 60_000 })
}

/** "2026-12-18T09:00" para o input datetime-local a partir de ISO. */
export const toLocalInput = (iso: string | null) => {
  if (!iso) return ''
  const d = new Date(iso)
  const p = (n: number) => String(n).padStart(2, '0')
  return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}T${p(d.getHours())}:${p(d.getMinutes())}`
}

export const mapsLink = (r: { lat: number | null; lng: number | null; address: string | null }) =>
  r.lat != null && r.lng != null ? `https://www.google.com/maps/dir/?api=1&destination=${r.lat},${r.lng}` : r.address ? `https://www.google.com/maps/dir/?api=1&destination=${encodeURIComponent(r.address)}` : null

export type Week = Record<string, [string, string][]>
export interface Open { open: boolean; until: string | null; next_day: string | null; next_at: string | null }
export interface CategoryRef { slug: string; name: string; icon: string }
export interface Category extends CategoryRef { id: number }
export interface City { id: number; slug: string; name: string; uf: string; count: number; center: [number, number] | null }
export interface GoogleMark { rating: number | null; count: number; url: string | null; reviews_url: string | null }

export interface Catalog {
  categories: Category[]; cities: City[]; photo_kinds: Record<string, string>; video_kinds: Record<string, string>; resource_kinds: Record<string, string>; block_kinds: Record<string, string>; report_reasons: Record<string, string>
  criteria: Record<Criterion, string>; google_states: Record<GoogleState, string>; whatsapp_message: string; member_roles: Record<string, string>
  google: { ratings: boolean; search: boolean; maps_key: string | null; map_id: string | null }
}
export type Criterion = 'service' | 'quality' | 'deadline' | 'organization' | 'value'
export type GoogleState = 'none' | 'found' | 'claimed' | 'verified'

export interface Card {
  id: number; slug: string; name: string; category: CategoryRef | null; categories: CategoryRef[]; neighborhood: string | null; city: string | null; uf: string | null; city_slug: string | null; address: string; logo: string | null; cover: string | null
  open: Open | null; rating: number | null; reviews: number; verified: boolean; has_whatsapp: boolean; has_google: boolean; booking: boolean; lat: number | null; lng: number | null; km: number | null; sponsored: boolean; google?: GoogleMark
}
export interface Photo { id: number; kind: string; caption: string | null; placeholder: string | null; is_main: boolean; hidden: boolean; url: string; thumb: string }
export interface Video { id: number; title: string; description: string | null; kind: string; kind_label: string; is_main: boolean; hidden: boolean; vertical: boolean; embed_url: string; watch_url: string; thumbnail_url: string | null }
export interface Service {
  id: number; name: string; description: string | null; price_from_cents: number | null; needs_assessment: boolean; estimated_time: string | null; bookable: boolean; duration_min: number | null; active: boolean; hidden: boolean
  category_id: number | null; category: string | null; photo: string | null; needs: Record<string, number>
}
export interface Workshop extends Card {
  about: string | null; full_address: string; zip: string | null; phone: string | null; hours: Week | null; website: string | null; instagram: string | null; facebook: string | null; youtube: string | null
  google_state: GoogleState; google_verified_by: string | null; url: string; photos: Photo[]; videos: Video[]; services: Service[]
}
export interface Review {
  id: number; author: string; score: number; scores: Record<Criterion, number>; comment: string | null; verified_service: boolean; reply: string | null; replied_at: string | null; created_at: string; mine: boolean; hidden?: boolean; workshop?: { name: string; slug: string } | null
}
export interface ReviewMeta { total: number; page: number; last: number; average: number | null; criteria: Record<Criterion, number> | null }

export type BookingStatus = 'pending' | 'confirmed' | 'in_service' | 'done' | 'cancelled' | 'refused' | 'no_show'
export interface BookingEvent { action: string; actor: string; at: string; note?: string | null; by?: string | null }
interface BookingBase { id: number; code: string; status: BookingStatus; status_label: string; service: string; service_id: number | null; date: string; time: string; ends: string; reason: string | null; closed_by: string | null; vehicle: string; created_at: string }
export interface MyBooking extends BookingBase {
  token: string; workshop: { name: string; slug: string; live: boolean; address: string; phone: string | null; has_whatsapp: boolean }; can_change: boolean; cancel_hours: number; linked: boolean; anonymized: boolean; history: BookingEvent[]
}
export interface ShopBooking extends BookingBase { customer: string; phone: string | null; source: 'site' | 'panel'; sync_status: string; sync_note: string | null; external_at: string | null; resources: string[] }
export interface ShopBookingFull extends ShopBooking { whatsapp: string | null; email: string | null; plate: string | null; km: number | null; problem: string | null; notes: string | null; history: BookingEvent[] }
export interface Notice { id: number; title: string; body: string | null; link: string | null; read: boolean; at: string }

export interface Rules {
  step_min: number; buffer_min: number; min_notice_hours: number; max_days: number; capacity: number; cancel_hours: number; daily_limit: number | null; auto_confirm: boolean; week: Week | null; lunch: [string, string] | null
}
export interface Resource { id: number; kind: string; name: string; active: boolean }
export type Perm = 'profile' | 'content' | 'agenda' | 'bookings' | 'reviews' | 'metrics' | 'google' | 'team'
/** Painel: os campos depois de `resources` só vêm para quem edita o cadastro (perm `profile`). */
export interface Managed extends Card {
  perms: Perm[]; status: string; status_label: string; review_note: string | null; paused: boolean; timezone: string; url: string; services: Service[]; resources: Resource[]
  missing: string[]; category_ids: number[]; main_category_id: number | null; legal_name: string | null; responsible_name: string | null; document: string | null; email: string | null; phone: string | null; whatsapp: string | null; whatsapp_message: string | null
  about: string | null; street: string | null; address_number: string | null; complement: string | null; zip: string | null; municipality_id: number | null; website: string | null; instagram: string | null; facebook: string | null; youtube: string | null
  hours: Week | null; google_url: string | null; google_state: GoogleState; google_state_label: string; booking_enabled: boolean; rules: Rules; photos: Photo[]; videos: Video[]; featured_until: string | null
}

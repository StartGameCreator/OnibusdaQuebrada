export type VehicleType = 'car' | 'motorcycle' | 'truck' | 'van'
export interface Photo { id: number; status: 'processing' | 'ready' | 'failed'; position: number; caption: string | null; width: number | null; height: number | null; placeholder: string | null; srcset: string; url: string | null; thumb: string | null; error: string | null }
export interface Card {
  id: number; url_path: string; title: string; type: VehicleType; condition: 'used' | 'new'; brand: string | null; model: string; version: string | null
  year_manufacture: number; year_model: number; km: number; fuel: string; fuel_label: string; transmission: string | null; transmission_label: string | null
  price_cents: number; fipe_price_cents: number | null; fipe_month: string | null; negotiable: boolean; accepts_trade: boolean; accepts_financing: boolean
  neighborhood: string | null; region: string | null; municipality: string | null; uf: string | null; cover: Photo | null; photos_count: number
  dealer: boolean | null; seller_name: string | null; history_warnings: string[]; featured: boolean; published_at: string | null
}
export interface Advertiser {
  user_id: number; name: string; kind: 'private' | 'dealer'; kind_label: string; verified: boolean; url_path: string | null; address: string | null; hours: string | null
  city: string | null; whatsapp: boolean; member_since: string | null; new_account: boolean
  maps_url?: string | null; store_point?: { lat: number; lng: number } | null
}
export interface MeetingPoint { id: number; name: string; address: string | null; lat: number; lng: number; distance_km: number }
export interface Fipe { price_cents: number | null; reference_month: string | null; fipe_code: string | null; brand: string | null; model: string | null; year: number | null; zero_km: boolean; fuel: string | null }
export interface Detail extends Card {
  status: string; body: string | null; body_label: string | null; color: string | null; color_label: string | null; doors: number | null; engine_cc: number | null; plate_final: number | null
  features: { key: string; label: string }[]; history: { key: string; label: string; warning: boolean }[]
  description?: string; photos?: Photo[]; point?: { lat: number; lng: number; radius_m?: number; exact: boolean; store: boolean } | null; advertiser?: Advertiser | null
  meeting_points?: MeetingPoint[]; fipe?: Fipe | null; views?: number; similar?: Card[]; mine?: boolean; favorite?: boolean
}
export interface Brand { id: number; slug: string; name: string; types: VehicleType[]; popular: boolean }
export interface Catalog {
  types: Record<VehicleType, string>; conditions: Record<string, string>; fuels: Record<string, string>; transmissions: Record<string, string>
  bodies: Record<VehicleType, Record<string, string>>; colors: Record<string, string>; features: Record<string, string>; history: Record<string, string>
  history_warnings: string[]; report_reasons: Record<string, string>; advertiser_kinds: Record<string, string>; brands: Brand[]
  municipalities: { id: number; name: string; uf: string; center_lat: number | null; center_lng: number | null }[]; regions: { id: number; name: string; municipality_id: number }[]
  fipe_enabled: boolean; min_photos: number
  event_kinds: Record<string, string>; event_themes: Record<string, string>; event_when: Record<string, string>; event_report_reasons: Record<string, string>
}
export type Status = 'draft' | 'review' | 'published' | 'rejected' | 'paused' | 'sold' | 'expired'
export interface Mine extends Card {
  status: Status; car_brand_id: number; description: string; body: string | null; color: string | null; doors: number | null; engine_cc: number | null; plate: string | null; plate_final: number | null
  features: string[] | null; history: string[] | null; fipe_code: string | null; fipe_year: string | null; municipality_id: number; administrative_region_id: number | null; lat: number | null; lng: number | null
  show_exact_location?: boolean; review_reasons: string[] | null; rejection_reason: string | null; views: number; leads_count: number; photos: Photo[]; expires_at: string | null; featured_until: string | null; unread_leads: number
}
export interface MyAdvertiser extends Advertiser { phone: string | null; cnpj: string | null; cpf_masked?: string | null; municipality_id: number | null; suspended: boolean; pending_verification: boolean }
export interface Lead { id: number; listing_id: number; listing_title: string; name: string; email: string | null; phone: string | null; message: string; offer_cents: number | null; trade_vehicle: string | null; wants_financing: boolean; read: boolean; created_at: string }

// Agenda dos Antigos
export type EventStatus = 'pending' | 'published' | 'rejected' | 'cancelled'
export interface EventCard {
  id: number; url_path: string; kind: string; kind_label: string; title: string; summary: string; themes: { key: string; label: string }[]
  starts_at: string; ends_at: string | null; venue: string; region: string | null; municipality: string | null; uf: string | null
  free: boolean; entry_info: string | null; exhibitors_welcome: boolean; organizer: string; cover: Photo | null; status: EventStatus
  cancel_reason: string | null; going_count: number; featured: boolean; past: boolean; published_at: string | null
}
export interface EventUpdate { id: number; kind: 'info' | 'changed' | 'cancelled'; body: string; created_at: string }
export interface EventDetail extends EventCard {
  body: string; address: string | null; lat: number | null; lng: number | null; organizer_url: string | null; photos: Photo[]; updates: EventUpdate[]
  mine: boolean; going: boolean; exhibiting: boolean; more: EventCard[]
}
export interface MyEvent extends Omit<EventCard, 'themes'> {
  themes: string[]; body: string; address: string | null; municipality_id: number; administrative_region_id: number | null; lat: number | null; lng: number | null
  organizer_url: string | null; rejection_reason: string | null; views: number; photos: Photo[]; updates: EventUpdate[]; exhibitors_count: number
}
export interface FeedItem { type: 'event' | 'update'; at: string | null; event: EventCard; update: EventUpdate | null }

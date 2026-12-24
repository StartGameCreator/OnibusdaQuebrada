export type Category = 'car' | 'moto' | 'delivery' | 'xl' | 'freight'
export type PayMethod = 'cash' | 'pix' | 'card'
export type RideStatus = 'requested' | 'accepted' | 'arrived' | 'in_progress' | 'completed' | 'cancelled' | 'expired' | 'declined'

export interface Catalog {
  categories: { key: Category; name: string; description: string; vehicle_kinds: string[]; seats: number }[]
  vehicle_kinds: Record<string, string>
  docs: Record<string, string>
  payments: Record<PayMethod, string>
  cancel_reasons: { passenger: string[]; driver: string[] }
  rating_tags: { driver: string[]; passenger: string[] }
  google: boolean
  maps_browser_key?: string | null
  maps_map_id?: string | null
  checkout_enabled: boolean
  request_timeout_seconds: number
  ping_seconds: number
}

export interface Point { lat: number; lng: number; address: string }

export interface DriverCard { id: number; name: string; avatar: string | null; rating: number; ratings: number; rides: number; since: string | null; payments: PayMethod[] }
export interface VehicleBrief { kind: string; make: string; model: string; color: string; year: number; plate?: string; seats?: number; cargo_note?: string | null }

export interface RouteInfo { distance_m: number; duration_s: number; polyline: string | null; source: 'google' | 'estimate' }

export interface QuoteOption {
  driver: DriverCard; vehicle: VehicleBrief; pickup_km: number; pickup_min: number
  per_km_cents?: number; price_cents: number; discount_cents: number; final_cents: number
  promo: { id: number; title: string; merchant_name: string } | null
  live: { lat: number; lng: number }
}

export interface Promo {
  id: number; kind: 'store_coupon' | 'ride_discount'; title: string; description: string | null; merchant_name: string; merchant_url: string | null; merchant_address: string | null
  benefit: string | null; has_place: boolean; merchant_lat: number | null; merchant_lng: number | null; radius_m: number | null
  discount_percent: number | null; discount_cents: number | null; max_discount_cents: number | null; categories: Category[] | null; ends_at: string | null
  used?: boolean; drivers?: number | null; joined?: boolean
}

export interface Quote {
  category: Category; route: RouteInfo; helpers: number; city: { id: number; name: string; uf: string } | null
  options: QuoteOption[]; cheapest: number | null; fastest: number | null; promos: Promo[]
}

export interface RideMessage { id: number; from: 'passenger' | 'driver'; body: string; at: string }

export interface Ride {
  id: number; code: string; status: RideStatus; category: Category; category_label: string
  origin: Point; dest: Point; distance_m: number; duration_s: number; polyline: string | null
  driver: DriverCard | null; vehicle: VehicleBrief | null; driver_live: { lat: number; lng: number; heading: number | null; at: string | null } | null
  times: Record<'created' | 'accepted' | 'arrived' | 'started' | 'completed' | 'cancelled', string | null>
  price_cents?: number; discount_cents?: number; final_cents?: number; payment_method?: PayMethod; payment_label?: string
  pix?: { pix_key: string; pix_key_type: string; pix_name: string | null } | null
  notes?: string | null; delivery?: { what?: string; receiver_name?: string; receiver_phone?: string; size?: string } | null; helpers?: number
  promo?: { id: number; title: string; merchant_name: string } | null; expires_at?: string | null; cancelled_by?: string | null; cancel_reason?: string | null
  route_source?: string; rated?: string[]; pin?: string; share_token?: string
  passenger?: { name: string; avatar: string | null }
  messages?: RideMessage[]
  driver_name?: string
}

export interface Vehicle { id: number; kind: string; kind_label: string; plate: string; make: string; model: string; color: string; year: number; seats: number; cargo_note: string | null; categories: Category[]; status: string; active: boolean; review_note: string | null }
export interface Tariff { category: Category; base_cents: number; per_km_cents: number; per_min_cents: number; min_cents: number; helper_cents: number | null; active: boolean }
export interface DriverDoc { id: number; kind: string; vehicle_id: number | null; status: string; note: string | null; valid_until: string | null; sent_at: string | null }

export interface Driver {
  id: number; display_name: string; phone: string; status: 'draft' | 'pending' | 'approved' | 'rejected' | 'suspended'; review_note: string | null
  municipality: { id: number; name: string; uf: string } | null
  accepts_cash: boolean; accepts_pix: boolean; accepts_card: boolean; pix_key_masked: string | null; pix_key_type: string | null; pix_name: string | null
  is_online: boolean; online_since: string | null; online_vehicle_id: number | null; current_ride_id: number | null
  rating: number; ratings: number; rides_done: number; rides_cancelled: number
  vehicles: Vehicle[]; tariffs: Tariff[]; docs: DriverDoc[]
  checklist: Record<'profile' | 'vehicle' | 'cnh' | 'crlv' | 'criminal' | 'selfie' | 'tariff' | 'payment', boolean>
}

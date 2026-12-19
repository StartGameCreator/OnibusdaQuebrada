export interface Photo { id: number; status: string; url: string | null; srcset: string; thumb: string | null; width: number | null; height: number | null; placeholder: string | null; caption: string | null; error: string | null; position?: number; category_id?: number | null }

export interface Category { id: number; slug: string; name: string; icon: string | null; council: string | null; parent_id: number | null; pros?: number }
export interface Question { key: string; label: string; options?: string[]; text?: boolean }
export interface Area extends Category { questions: Question[]; pros: number; children: Category[] }
export interface Catalog {
  areas: Area[]; socials: Record<string, string>; councils: Record<string, string>; urgency: Record<string, string>; units: Record<string, string>; quote_price_types: Record<string, string>
  criteria: Record<string, string>; report_reasons: Record<string, string>; ufs: { uf: string; name: string; ibge_code: string | null; region: string | null }[]
}

export interface ProCard {
  id: number; slug: string; name: string; kind: 'person' | 'company'; headline: string | null; avatar: Photo | null; category: string | null; category_slug: string | null
  municipality: string | null; uf: string | null; region: string | null; rating: number; reviews: number; jobs_done: number; verified: boolean; licensed: string[]
  response_minutes: number | null; years_experience: number | null; serves_remote: boolean; badge: string | null; url_path: string; sponsored?: boolean; from_price?: number | null; neighborhood?: string | null; distance_km?: number | null; available_now?: boolean; presence?: 'online' | 'busy' | 'offline'
}

export interface Service { id: number; title: string; description: string | null; price_cents: number; price_type: 'fixed' | 'from'; unit: string; unit_label: string; duration_minutes: number | null; bookable: boolean; is_active: boolean; sort: number; pro_category_id: number | null; category: string | null }
export interface License { id: number; council: string; council_label: string; number: string; uf: string; status: 'pending' | 'verified' | 'rejected'; verified: boolean; note: string | null }
export interface Review { id: number; rating: number; criteria: Record<string, number>; comment: string | null; reply: string | null; would_hire_again: boolean; client: string; service: string | null; verified_hire: boolean; created_at: string; replied_at: string | null; status?: string }
export interface ReviewSummary { avg: number; count: number; criteria: { key: string; label: string; avg: number }[]; stars: { stars: number; count: number }[]; would_hire_again: number | null }

export interface ProDetail extends ProCard {
  bio: string | null; cover: Photo | null; status: string; categories: (Category & { area: string | null; needs_license: boolean })[]; service_radius_km: number; municipality_id: number | null
  services: Service[]; portfolio: Photo[]; availability: { weekday: number; start: string; end: string }[]; licenses: License[]; document: { verified: boolean; type: string | null }
  reviews_summary: ReviewSummary; latest_reviews: Review[]; member_since: string; last_active_at: string | null; views: number; whatsapp_available: boolean; favorite: boolean; mine: boolean; resume: Resume
  share: { url: string; text: string }; socials: { platform: string; label: string; url: string }[]; user_id: number
}

export interface Lead {
  id: number; title: string; description: string; answers: Record<string, string>; category: string | null; category_id: number; client_first_name: string; municipality: string | null; uf: string | null
  region: string | null; neighborhood: string | null; urgency: string; urgency_label: string; budget_cents: number | null; remote_ok: boolean; quotes_count: number; max_quotes: number; status: string
  direct: boolean; photos: Photo[]; created_at: string; expires_at: string; distance_km?: number | null; credit_cost?: number; new_quotes?: number; notified?: number
}

export interface Quote { id: number; pro_request_id: number; message: string; price_cents: number | null; price_type: string; price_label: string; duration_days: number | null; status: string; response_minutes: number | null; available_from: string | null; created_at: string; viewed: boolean }

export interface Order {
  id: number; source: 'quote' | 'service' | 'booking' | 'direct'; title: string; details: string | null; price_cents: number | null; status: 'requested' | 'accepted' | 'declined' | 'cancelled' | 'done'; status_label: string
  in_history?: boolean; pro_request_id: number | null; pro_service_id: number | null; starts_at: string | null; ends_at: string | null; accepted_at: string | null; pro_done: boolean; client_done: boolean; municipality: string | null
  cancel_reason: string | null; address: string | null; pro: ProCard | null; client_first_name: string | null; reviewed: boolean | null; created_at: string; thread_id?: number | null
}

export interface Billing { billing_enabled: boolean; plan: Plan | null; plan_expires_at: string | null; quotes_used: number; quotes_included: number | null; credits: number; support_contact: string | null }
export interface Plan { id: number; slug: string; name: string; price_cents: number; period_days: number; monthly_quotes: number | null; credits_included: number; max_services: number; max_portfolio: number; search_boost: boolean; badge: string | null; description: string | null; is_default: boolean }

export interface MyProfile extends ProCard {
  bio: string | null; cover: Photo | null; avatar_status: string | null; status: 'active' | 'paused' | 'suspended'; suspended_reason: string | null; categories: number[]; main_category_id: number | null
  municipality_id: number | null; administrative_region_id: number | null; service_radius_km: number; whatsapp: string | null; show_whatsapp: boolean; socials: Record<string, string>; whatsapp_clicks: number
  gps: { lat: number; lng: number; updated_at: string | null } | null; ibge: { state: { uf: string; name: string; ibge_code: string | null } | null; municipality_code: string | null }
  document: { type: string | null; last: string | null; status: 'none' | 'pending' | 'verified' | 'rejected'; note: string | null }
  licenses: License[]; needs_license: { category: string; council: string; ok: boolean }[]; portfolio: Photo[]; views: number
}
export interface Availability { available: boolean; busy: boolean; busy_since: string | null; busy_order_id: number | null; since: string | null; last_ping_at: string | null; accuracy_m: number | null; ping_seconds: number; stale_minutes: number; max_hours: number }
export interface Me { profile: MyProfile | null; billing: Billing; availability: Availability | null; counts: { leads: number; orders_pending: number; unread: number; client_requests_open: number } }

export interface ThreadItem { id: number; side: 'client' | 'pro'; subject: string; pro_request_id: number | null; pro_order_id: number | null; with: { name: string; avatar: Photo | null; url_path: string | null }; last: string | null; last_at: string | null; unread: boolean }
export interface Message { id: number; mine: boolean; kind: 'text' | 'system'; body: string; at: string }

// Currículo e linha do tempo (ADR-052)
export interface Credential {
  id: number; type: string; type_label: string; title: string; issuer: string | null; year: number; month: number | null; hours: number | null
  valid_until: string | null; expired: boolean; credential_code: string | null; description: string | null; verified: boolean; photo: Photo | null
}
export interface Experience {
  id: number; kind: string; kind_label: string; title: string; organization: string | null; municipality_id: number | null; municipality: string | null
  start_year: number; start_month: number | null; end_year: number | null; end_month: number | null; current: boolean; description: string | null
}
export interface ResumeCounts { credentials: number; credentials_verified: number; experiences: number; platform_jobs: number; career_since: number | null }
export interface Resume { credentials: Credential[]; experiences: Experience[]; counts: ResumeCounts }
export type TimelineItem =
  | { type: 'job'; group: 'platform'; id: number; at: string; title: string; subtitle: string | null; confirmed: boolean; source: string; hidden: boolean; rating: number | null; comment: string | null; would_hire_again: boolean | null }
  | { type: 'milestone' | 'joined' | 'verified' | 'license'; group: 'platform'; at: string; title: string; subtitle: string | null }
  | ({ type: 'experience'; group: 'career'; at: string } & Experience)
  | ({ type: 'credential'; group: 'credentials'; at: string } & Credential)


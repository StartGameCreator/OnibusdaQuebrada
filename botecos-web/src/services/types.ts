export type Week = Record<string, [string, string][]>
export interface Open { open: boolean; until: string | null; next_day: string | null; next_at: string | null }
export interface Category { id: number; slug: string; name: string; icon: string; count?: number }
/** Cidade atendida: id é o do município. */
export interface CityLink { id: number; slug: string; name: string; full_name: string; uf: string; center: [number, number] | null }
export interface PlaceCard {
  id: number; slug: string; name: string; category: { slug: string; name: string; icon: string }; neighborhood: string | null; region: string | null; city: string | null; uf: string | null
  logo: string | null; cover: string | null; open: Open | null; delivery: boolean; pickup: boolean; has_whatsapp: boolean; lat: number | null; lng: number | null; km: number | null; featured: string | null
}
export interface MenuItem { id: number; section: string; name: string; description: string | null; price_cents: number | null; photo: string | null; active: boolean }
export interface Photo { id: number; kind: 'facade' | 'ambience' | 'dish'; caption: string | null; placeholder: string | null; hidden: boolean; url: string; thumb: string }
export interface PlaceFull extends PlaceCard {
  about: string | null; address: string | null; zip: string | null; phone: string | null; instagram: string | null; facebook: string | null; has_google: boolean; hours: Week; payments: string[]; dine_in: boolean; delivery_info: string | null
  photos: Photo[]; menu: MenuItem[]; url: string; city_slug: string | null
  contest: { edition: { slug: string; name: string; year: number }; category: string | null; dish: string; code: string; photo: string | null; position: number | null; awards: { code: string; title: string }[] }[]
}
export interface Edition {
  id: number; slug: string; name: string; year: number; summary: string | null; phase: 'draft' | 'soon' | 'entries' | 'waiting' | 'visits' | 'counting' | 'finished'; accepts_entries: boolean; city: string | null; cities: { id: number; name: string; uf: string }[]; all_cities: boolean; cover: string | null
  entries_from: string; entries_until: string; visits_from: string; visits_until: string; results_at: string | null; ranking_public: boolean; categories: { id: number; name: string }[]
}
export interface Entry {
  id: number; code: string; category: string | null; category_id: number; dish: string; dish_description: string | null; dish_price_cents: number | null; photo: string | null
  place: { name: string; slug: string | null; neighborhood: string | null; city: string | null; municipality_id: number | null }
}
export interface RankRow extends Entry { position: number; category_position: number; city_position: number; score: number; awards: string[] }
export interface Sponsor { id: number; name: string; tier: string; tier_label: string; url: string | null; logo: string | null }
export interface Prize { id: number; title: string; kind_label: string; description: string | null; conditions: string | null; place_position: number | null; per_city: boolean; category: string | null; sponsor: string | null }
export interface EditionFull extends Edition {
  rules: string | null; min_visits: number; criteria: { key: string; label: string; items: string[]; weight: number }[]; tiebreakers: string[]; prizes: Prize[]; sponsors: Sponsor[]
  partial: boolean; ranking: RankRow[]; entries: Entry[]
}
export interface Managed extends PlaceCard {
  status: 'draft' | 'pending' | 'published' | 'rejected' | 'paused' | 'suspended'; status_label: string; review_note: string | null; missing: string[]; category_id: number; legal_name: string | null; responsible_name: string | null; email: string | null
  phone: string | null; whatsapp: string | null; about: string | null; municipality_id: number | null; administrative_region_id: number | null; address: string | null; zip: string | null; google_url: string | null; instagram: string | null; facebook: string | null
  hours: Week; payments: string[]; dine_in: boolean; delivery_info: string | null; photos: Photo[]; menu: MenuItem[]; plan: string | null; featured_until: string | null; url: string
}
export interface Catalog { cities: CityLink[]; categories: Category[]; payments: Record<string, string>; photo_kinds: Record<string, string>; plans: { id: number; name: string; description: string | null; price_cents: number; highlight: boolean }[] }

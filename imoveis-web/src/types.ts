export type Purpose = 'sale' | 'rent'
export interface Photo { id: number; status: 'processing' | 'ready' | 'failed'; position: number; caption: string | null; width: number | null; height: number | null; placeholder: string | null; srcset: string; url: string | null; thumb: string | null; error: string | null }
export interface MapPoint { lat: number; lng: number; exact: boolean; radius_m?: number }
export interface Card {
  id: number; slug: string; url_path: string; purpose: Purpose; type: string; type_label: string; title: string
  price_cents: number; condo_fee_cents: number | null; area_m2: number | null; bedrooms: number; suites: number; bathrooms: number; parking: number
  neighborhood: string | null; region: string | null; municipality: string | null; uf: string | null; featured: boolean
  photos: Photo[]; photos_count: number; cover: Photo | null; point: MapPoint | null; advertiser_kind: 'owner' | 'broker' | 'agency' | null; published_at: string | null
}
export interface Advertiser { name: string; kind: 'owner' | 'broker' | 'agency'; creci: string | null; creci_verified: boolean; whatsapp: boolean; member_since: string | null }
export interface Detail extends Card {
  description: string; iptu_cents: number | null; land_area_m2: number | null; furnished: boolean; pets: boolean; accepts_financing: boolean
  amenities: { key: string; label: string }[]; address: string | null; advertiser: Advertiser | null; views: number; updated_at: string; similar: Card[]; favorite: boolean
}
export interface Municipality { id: number; name: string; uf: string; center_lat: number | null; center_lng: number | null }
export interface Region { id: number; name: string; municipality_id: number }
export interface Catalog {
  purposes: Record<Purpose, string>; types: Record<string, string>; amenities: Record<string, string>; report_reasons: Record<string, string>
  advertiser_kinds: Record<string, string>; municipalities: Municipality[]; regions: Region[]
}
export interface SearchMeta { page: number; last_page: number; total: number; facets: { types: Record<string, number>; municipalities: { id: number; name: string; uf: string | null; n: number }[] } }
export interface Mine extends Card {
  description: string; iptu_cents: number | null; land_area_m2: number | null; furnished: boolean; pets: boolean; accepts_financing: boolean; amenities: string[] | null
  municipality_id: number; administrative_region_id: number | null; street: string | null; number: string | null; complement: string | null; postal_code: string | null
  lat: number | null; lng: number | null; show_exact_location: boolean; status: 'draft' | 'pending' | 'published' | 'rejected' | 'paused' | 'closed' | 'expired'
  rejection_reason: string | null; closed_reason: string | null; views: number; leads_count: number; cover_photo_id: number | null; expires_at: string | null; featured_until: string | null; unread_leads: number
}

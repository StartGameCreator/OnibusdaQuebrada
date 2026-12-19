export type Deal = 'sale' | 'trade' | 'donation' | 'service'
export interface Photo { id: number; status: 'processing' | 'ready' | 'failed'; position: number; caption: string | null; width: number | null; height: number | null; placeholder: string | null; srcset: string; url: string | null; thumb: string | null; error: string | null }
export interface Card {
  id: number; url_path: string; title: string; deal: Deal; deal_label: string; price_cents: number | null; negotiable: boolean; accepts_trade: boolean
  condition: string | null; condition_label: string | null; category: { slug: string; name: string; icon: string } | null
  neighborhood: string | null; region: string | null; municipality: string | null; uf: string | null; cover: Photo | null; photos_count: number; delivery: string[]; featured: boolean; published_at: string | null
}
export interface Seller { user_id: number; name: string; photo_url: string | null; city: string | null; rating: number | null; ratings_count: number; deals_count: number; member_since: string | null; new_account: boolean }
export interface MeetingPoint { id: number; name: string; address: string | null; lat: number; lng: number; distance_km: number }
export interface Detail extends Card {
  status: string; description: string; trade_wishes: string | null; photos: Photo[]; point: { lat: number; lng: number; radius_m: number } | null
  seller: Seller | null; meeting_points: MeetingPoint[]; views: number; mine: boolean; favorite: boolean; more_from_seller: Card[]
}
export interface Category { id: number; slug: string; name: string; icon: string; services: boolean }
export interface Catalog {
  categories: Category[]; deals: Record<Deal, string>; conditions: Record<string, string>; delivery: Record<string, string>; report_reasons: Record<string, string>
  municipalities: { id: number; name: string; uf: string; center_lat: number | null; center_lng: number | null }[]; regions: { id: number; name: string; municipality_id: number }[]
}
export interface Mine extends Card {
  status: 'review' | 'active' | 'paused' | 'sold' | 'expired' | 'removed'; description: string; trade_wishes: string | null; gambira_category_id: number
  municipality_id: number; administrative_region_id: number | null; lat: number | null; lng: number | null; review_reasons: string[] | null; removed_reason: string | null
  views: number; chats_count: number; photos: Photo[]; expires_at: string | null; bumped_at: string | null; can_bump_at: string | null
}
export interface ChatItem {
  id: number; role: 'buyer' | 'seller'; listing: { id: number; title: string; status: string; price_cents: number | null; deal: Deal; thumb: string | null }
  person: Seller | null; last: { kind: string; text: string; mine: boolean; at: string | null } | null; unread: number; deal_closed: boolean
}
export interface Message { id: number; chat_id: number; sender_id: number | null; kind: 'text' | 'offer' | 'trade' | 'system'; body: string | null; offer_cents: number | null; answer: 'accepted' | 'declined' | null; trade_listing: Card | null; created_at: string }

export interface ShopCard {
  id: number; slug: string; name: string; neighborhood: string | null; city: string | null; uf: string | null; logo: string | null; cover: string | null
  rating_avg: number | null; rating_count: number; open_now: boolean; km: number | null; queue_open: boolean; from_cents: number | null
}
export interface Service { id: number; name: string; description: string | null; category: string; category_label: string; duration_min: number; price_cents: number; price_from: boolean }
export interface TeamMember { id: number; name: string; bio: string | null; photo: string | null; role: string; takes_bookings: boolean }
export interface Review { id: number; rating: number; comment: string | null; reply: string | null; at: string; author: { name: string; avatar_url: string | null }; hidden?: boolean; barber?: string | null }
export type Week = Record<string, [string, string][]>
export interface ShopFull extends ShopCard {
  about: string | null; address: string | null; lat: number | null; lng: number | null; whatsapp: string | null; instagram: string | null; google_maps_url: string | null; status: string
  hours: Week; photos: { id: number; url: string; thumb: string; placeholder: string | null }[]; team: TeamMember[]; services: Service[]
  booking: { max_days: number; cancel_window_hours: number; deposit: { mode: string; bp: number; timeout_min: number } | null }
  queue: { enabled: boolean; open: boolean; waiting: number | null }; reviews: Review[]; rating_dist: Record<string, number>
  categories: Record<string, string>; me: { following: boolean; offers: boolean } | null; feed: Post[]
}
export interface Post {
  id: number; image: string; thumb: string; width: number; height: number; placeholder: string | null; caption: string | null; tags: string[]; verified: boolean
  likes: number; comments: number; liked: boolean; mine: boolean; at: string; author: { id: number; name: string; avatar_url: string | null }
  shop: { id: number; name: string; slug: string } | null; barber: string | null
}
export interface Product { id: number; name: string; summary: string | null; brand: string | null; url: string; image: string | null; price_cents: number | null; promo_cents: number | null; in_stock: boolean; featured: boolean; category_ids: number[] }
export interface Appointment {
  id: number; code: string; status: string; status_label: string; member_id: number; start: string; end: string
  services: { name: string; duration_min: number; price_cents: number }[]; subtotal_cents: number; discount_cents: number; total_cents: number
  deposit_cents: number; paid_cents: number; payment_expires_at: string | null; notes: string | null; source: string
  customer?: string; customer_phone?: string | null; has_account?: boolean
  shop?: { name: string; slug: string; logo: string | null; address: string | null }; barber?: string; reviewed?: boolean; can_cancel?: boolean; can_review?: boolean
}

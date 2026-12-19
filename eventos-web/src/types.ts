import type { EmbedVideo } from '@/components/LessonContent'

// Eventos da Quebrada (ADR-056)
export interface Photo {
  id: number; status: string; position: number; width: number | null; height: number | null; placeholder: string | null
  srcset: string; url: string | null; thumb: string | null; large: string | null; caption: string | null; likes: number; tags: number
  liked?: boolean; me?: boolean; error?: string | null; hidden?: boolean; hidden_reason?: string | null; downloads?: number; webp_bytes?: number | null; original_bytes?: number | null
  coverage?: { title: string; slug: string; happened_on: string | null }
}
export interface PartnerRef { name: string; slug: string }
export interface Coverage {
  id: number; slug: string; title: string; subtitle: string | null; venue: string | null; city: string | null; municipality_id: number | null
  happened_on: string | null; published_at: string | null; cover: Photo | null; has_video: boolean; video_thumb: string | null
  photos_count: number; likes: number; comments: number; views: number; featured: boolean; credit: string | null; partner: PartnerRef | null; url_path: string
  status?: string; review_note?: string | null
}
export interface EventCard {
  id: number; slug: string; title: string; status: string; cancelled: boolean; starts_at: string; ends_at: string | null; venue: string; city: string | null; municipality_id: number
  price_text: string | null; genres: { slug: string; name: string }[]; age_rating: string | null; flyer: Photo | null; featured: boolean; partner: PartnerRef | null; url_path: string
  review_note?: string | null
}
export interface Partner { id: number; slug: string; name: string; kind: string; kind_label: string; bio: string | null; instagram: string | null; city: string | null; avatar: Photo | null; url_path: string; user_id: number }
export interface CoverageDetail extends Coverage {
  body: string | null; embeds: Record<string, EmbedVideo>; video: EmbedVideo | null; comments_enabled: boolean; event: EventCard | null; partner_full: Partner | null
  liked: boolean; photos: Paged<Photo>; related: Coverage[]
}
export interface EventDetail extends EventCard {
  description: string | null; address: string | null; lat: number | null; lng: number | null; ticket_url: string | null; past: boolean; maps_url: string
  partner_full: Partner | null; coverages: Coverage[]; calendar: { start: string; end: string; tz: string }
}
export interface Paged<T> { data: T[]; meta: { page: number; last_page: number; total: number } }
export interface Catalog {
  genres: Record<string, string>; ages: Record<string, string>; removal_reasons: Record<string, string>; partner_kinds: Record<string, string>; ticket_hosts: string[]
  cities: { id: number; name: string; uf: string }[]
}
export interface Me {
  is_team: boolean; is_editor: boolean; can_create: boolean; my_photos: number
  partner: (Partner & { status: 'pending' | 'approved' | 'rejected' | 'suspended'; review_note: string | null; municipality_id: number | null }) | null
}
export interface Comment { id: number; body: string; at: string; mine: boolean; user?: { name: string; avatar: string | null } }

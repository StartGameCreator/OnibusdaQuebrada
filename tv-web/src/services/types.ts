export interface Ref { slug: string; name: string }
export interface Channel { id: number; slug: string; name: string; description: string | null; icon: string | null; in_menu: boolean; image: string | null; categories: (Ref & { id: number })[] }
export interface Catalog { slogan: string; timezone: string; ratings: Record<string, string>; report_reasons: Record<string, string>; channels: Channel[] }

export interface Card {
  id: number; slug: string; title: string; subtitle: string | null; kind: 'single' | 'series'; rating: string; category: Ref | null; subcategory: Ref | null
  cover: string | null; banner: string | null; sponsor: string | null; duration: number | null; episodes: number | null; published_at: string | null
}
export interface Episode { id: number; slug: string; title: string; description: string | null; number: number | null; season: number | null; cover: string | null; duration: number | null; published_at: string | null }
export interface EpisodeCard extends Episode { program: Card; position?: number; length?: number | null }
export interface Person { name: string; bio: string | null; photo: string | null }
export interface Program extends Card { description: string | null; hosts: Person[]; guests: Person[]; list: Episode[]; related: Card[]; next: string[] }

export interface Banner { title: string | null; subtitle: string | null; image: string; program: string | null; category: Ref | null; rating: string | null }
export interface Block { type: 'hero' | 'live' | 'featured' | 'category' | 'popular' | 'recent'; title: string; banners?: Banner[]; programs?: Card[]; link?: string }

export type SlotStatus = 'scheduled' | 'on_air' | 'ended' | 'cancelled'
export interface Slot {
  id: number; starts_at: string; ends_at: string; title: string; episode: string | null; description: string | null; category: Ref | null; rating: string | null
  status: SlotStatus; cover: string | null; program: string | null; episode_slug: string | null; offset: number | null
}
export type StreamStatus = 'scheduled' | 'live' | 'ended' | 'cancelled' | 'no_signal'
export interface Stream {
  id: number; title: string; description: string | null; status: StreamStatus; status_label: string; live: boolean; rating: string; category: Ref | null
  program: { slug: string; title: string } | null; starts_at: string; ends_at: string | null; cover: string | null
}
export type GuideItem = ({ kind: 'slot' } & Slot) | ({ kind: 'stream' } & Stream)
export interface Now { live: Stream[]; on_air: Slot | null; next: Slot[]; next_live: Stream[] }
export interface Play { token: string; provider: 'youtube' | 'mp4' | 'hls'; ref: string; live: boolean; duration: number | null; offset: number | null }

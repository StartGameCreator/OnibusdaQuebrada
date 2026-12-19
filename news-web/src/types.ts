export interface Category { slug: string; name: string; description?: string | null; color: string }

import type { VideoInfo } from '@/components/videoEmbed'

export interface Card {
  slug: string
  format: 'article' | 'video'
  video: VideoInfo | null
  title: string
  subtitle: string | null
  category: Category | null
  municipality: string | null
  municipality_id?: number | null
  uf?: string | null
  geo_scope?: 'municipal' | 'estadual' | 'nacional' | null
  cover_url: string | null
  cover_caption: string | null
  is_breaking: boolean
  is_sponsored: boolean
  published_at: string
  reading_minutes: number
}

export interface Article extends Card {
  body: string
  byline: string
  ai_assisted: boolean
  cover_credit: string | null
  source: { name: string; url: string | null } | null
  tags: string[]
  updated_at: string
  correction: { note: string; at: string | null } | null
  related: Card[]
}

export interface Related { slug: string; title: string }
export type Featured = Card & { related?: Related[] }

export interface Home {
  carousel: Card[]
  videos: Card[]
  breaking: Card[]
  featured: Featured[]
  latest: Card[]
  sections: { category: Category; articles: Card[] }[]
  most_read: Card[]
}

export interface Paged<T> { data: T[]; meta: { page: number; last_page: number; total: number } }

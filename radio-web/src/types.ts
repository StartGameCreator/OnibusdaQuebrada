export interface Song { title: string; artist: string; album?: string | null; art: string | null; text: string }

/** Câmera do estúdio (janela de vídeo do locutor). embed = player de fora (carrega ao tocar); hls/file = transmissão própria. */
export interface StudioVideo {
  provider: string
  label: string
  kind: 'embed' | 'hls' | 'file' | 'link'
  embed_url: string | null
  watch_url: string | null
  thumbnail_url: string | null
  src?: string
  title: string | null
}

/** Rádio de uma cidade (lista pública para o ouvinte escolher). */
export interface StationOption { slug: string; name: string; description: string | null; logo_url: string | null; city: string | null; uf: string | null; municipality_id: number | null; is_default: boolean }

export interface NowData {
  slug?: string | null
  city?: string | null
  uf?: string | null
  name: string
  description: string | null
  logo_url: string | null
  stream_url: string
  hls_url?: string | null
  site_url: string | null
  source: 'azuracast' | 'manual' | 'azuracast_unavailable'
  is_online: boolean | null
  live: { is_live: boolean; streamer_name: string | null }
  now_playing: (Song & { elapsed: number; duration: number; played_at: number; is_request: boolean }) | null
  playing_next: Song | null
  history: (Song & { played_at: number })[]
  listeners: number | null
  requests_enabled: boolean
  current_program: { id: number; name: string; host: string | null; starts_at: string; ends_at: string } | null
  video?: StudioVideo | null
}

export interface Program { id: number; name: string; host: string | null; weekday: number; starts_at: string; ends_at: string; description: string | null }
export interface ScheduleData {
  upcoming: { type: string | null; name: string; description: string | null; start: string | null; end: string | null; is_now: boolean }[]
  programs: Program[]
  current_program: NowData['current_program']
}

export interface Room { slug: string; name: string; description: string | null; emoji: string | null; is_locked: boolean; slow_mode_seconds: number; recent_messages?: number }

export interface ChatMessage {
  id: number
  room: string
  nickname: string
  color: string
  body: string | null
  hidden: boolean
  reply_to: { id: number; nickname: string | null; body: string | null } | null
  mine: boolean
  created_at: string
  author_id?: number
  original_body?: string
  hidden_reason?: string | null
}

export interface ChatProfile { nickname: string; color: string; rules_accepted: boolean; age_confirmed: boolean; muted_until: string | null; banned: boolean }
export interface ChatMe { profile: ChatProfile | null; is_moderator: boolean; min_age: number; colors: string[] }

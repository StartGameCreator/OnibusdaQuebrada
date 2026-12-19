/** Tipos do Messenger da Daquebrada (pasta idêntica em frontend/, radio-web/, news-web/, imoveis-web/, gambiras-web/, carangos-web/ e cultura-web/). */
export type AppKey = 'onibus_app' | 'radio_site' | 'news_site' | 'imoveis_site' | 'gambiras_site' | 'carangos_site' | 'cultura_site' | 'profissionais_site' | 'cursos_site' | 'eventos_site' | 'politica_site' | 'motorista_site' | 'marceneiro_site' | 'admin'
export interface Card { user_id: number; name: string; headline: string | null; city: string | null; photo_url: string | null }
export interface Listening { station: string; artist: string | null; title: string | null; program: string | null; is_live: boolean; streamer?: string | null }
export interface Presence { online: boolean | null; where: string | null; listening: Listening | null; status_text: string | null }
export interface ConnectionState { status: 'none' | 'pending' | 'accepted'; id: number | null; direction: 'sent' | 'received' | null }
export interface Person extends Card { connection: ConnectionState; presence: Presence | null }
export interface MyProfile extends Card {
  age_band: 'adult' | 'teen'; discoverable: boolean; show_photo: boolean; show_online: boolean; show_app: boolean; show_listening: boolean; status_text: string | null; banned: boolean
}
export interface Contact extends Card { presence: Presence }
export interface ConversationItem {
  id: number; person: Card; presence: Presence | null; can_send: boolean; unread: number; muted: boolean; archived: boolean
  last_message: { from_me: boolean; text: string | null; deleted: boolean; at: string | null } | null
}
export interface Message { id: number; conversation_id: number; sender_id: number; body: string | null; deleted: boolean; edited: boolean; created_at: string; pending?: boolean }
export interface Invitation { id: number; person: Card | null; created_at: string }
export interface Summary { active: boolean; unread: number; invitations: number }

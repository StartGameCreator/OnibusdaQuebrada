import { API_URL, api } from './api'

type Touch = 'views' | 'calls' | 'shares' | 'videos'
/** Conta o toque (só a soma do dia; robôs e repetições ficam de fora no servidor). Nunca atrapalha a navegação. */
export const touch = (slug: string, what: Touch, video?: number) => { void api(`/mecanicos/oficinas/${slug}/toque`, { method: 'POST', body: { what, video }, auth: false }).catch(() => {}) }

/** Link que conta o clique no servidor e leva ao WhatsApp, ao Google Maps, ao site ou à rede social. */
export const go = (slug: string, to: 'whatsapp' | 'rota' | 'google' | 'site' | 'instagram' | 'facebook' | 'youtube') => `${API_URL}/mecanicos/oficinas/${slug}/ir/${to}`

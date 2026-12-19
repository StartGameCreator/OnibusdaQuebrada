/**
 * Mesmas regras de backend/app/Domains/News/Services/VideoEmbed.php: aceita links do YouTube e
 * do Facebook (ou o <iframe> deles) e monta o endereço de incorporação a partir de domínios fixos.
 * Mantenha este arquivo idêntico em frontend/ e news-web/.
 */
export type Provider = 'youtube' | 'facebook'
export interface VideoRef { provider: Provider; ref: string }
export interface VideoInfo { provider: Provider; embed_url: string; thumbnail_url: string | null; watch_url: string; is_live: boolean }

const YT_ID = /^[A-Za-z0-9_-]{11}$/

export function parseVideo(input: string): VideoRef | null {
  let s = input.trim()
  if (!s) return null
  if (/<iframe/i.test(s)) {
    const m = s.match(/\ssrc=["']([^"']+)["']/i)
    if (!m) return null
    s = m[1].replace(/&amp;/g, '&')
  }
  if (s.startsWith('//')) s = 'https:' + s
  let u: URL
  try { u = new URL(s) } catch { return null }
  if (u.protocol !== 'https:' && u.protocol !== 'http:') return null
  const host = u.hostname.toLowerCase().replace(/^(www\.|m\.|mobile\.|web\.)/, '')
  const path = u.pathname

  if (['youtube.com', 'youtube-nocookie.com', 'music.youtube.com'].includes(host)) {
    const v = u.searchParams.get('v')
    if (path === '/watch' && v && YT_ID.test(v)) return { provider: 'youtube', ref: v }
    const m = path.match(/^\/(?:shorts|live|embed|v)\/([A-Za-z0-9_-]{11})(?:[/?]|$)/)
    return m ? { provider: 'youtube', ref: m[1] } : null
  }
  if (host === 'youtu.be') {
    const m = path.match(/^\/([A-Za-z0-9_-]{11})$/)
    return m ? { provider: 'youtube', ref: m[1] } : null
  }
  if (host === 'facebook.com') {
    if (path === '/plugins/video.php' && u.searchParams.get('href')) return parseVideo(u.searchParams.get('href')!)
    const v = u.searchParams.get('v')
    if (/^\/watch\/?$/.test(path) && v && /^\d+$/.test(v)) return { provider: 'facebook', ref: `https://www.facebook.com/watch/?v=${v}` }
    let m = path.match(/^\/([A-Za-z0-9.-]+)\/videos\/(?:[^/]+\/)?(\d+)\/?$/)
    if (m) return { provider: 'facebook', ref: `https://www.facebook.com/${m[1]}/videos/${m[2]}/` }
    m = path.match(/^\/reel\/(\d+)\/?$/)
    if (m) return { provider: 'facebook', ref: `https://www.facebook.com/reel/${m[1]}` }
    m = path.match(/^\/share\/v\/([A-Za-z0-9]+)\/?$/)
    if (m) return { provider: 'facebook', ref: `https://www.facebook.com/share/v/${m[1]}/` }
  }
  return null
}

export function videoInfo(v: VideoRef, isLive = false): VideoInfo {
  return v.provider === 'youtube'
    ? { provider: 'youtube', embed_url: `https://www.youtube-nocookie.com/embed/${encodeURIComponent(v.ref)}?rel=0&modestbranding=1&playsinline=1`, thumbnail_url: `https://i.ytimg.com/vi/${encodeURIComponent(v.ref)}/hqdefault.jpg`, watch_url: `https://www.youtube.com/watch?v=${encodeURIComponent(v.ref)}`, is_live: isLive }
    : { provider: 'facebook', embed_url: `https://www.facebook.com/plugins/video.php?href=${encodeURIComponent(v.ref)}&show_text=false`, thumbnail_url: null, watch_url: v.ref, is_live: isLive }
}

/** Aceita só endereços de incorporação montados por estas regras (defesa extra contra dados alterados). */
export function isTrustedEmbed(url: string): boolean {
  return url.startsWith('https://www.youtube-nocookie.com/embed/') || url.startsWith('https://www.facebook.com/plugins/video.php?')
}

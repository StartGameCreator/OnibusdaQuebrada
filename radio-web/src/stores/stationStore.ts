import { create } from 'zustand'

/**
 * Rádio da cidade escolhida pelo ouvinte. Vem do link (?radio=…) ou da última escolha salva;
 * sem escolha, o servidor toca a rádio padrão.
 */
const KEY = 'rdq-station'
const SLUG = /^[a-z0-9-]{1,80}$/

function initial(): string | null {
  try {
    const fromUrl = new URLSearchParams(window.location.search).get('radio')
    if (fromUrl && SLUG.test(fromUrl)) { localStorage.setItem(KEY, fromUrl); return fromUrl }
    const saved = localStorage.getItem(KEY)
    return saved && SLUG.test(saved) ? saved : null
  } catch { return null }
}

export const useStation = create<{ slug: string | null; choose: (slug: string | null) => void }>()((set) => ({
  slug: initial(),
  choose: (slug) => {
    try { if (slug) localStorage.setItem(KEY, slug); else localStorage.removeItem(KEY) } catch { /* sem armazenamento */ }
    set({ slug })
  },
}))

/** Acrescenta `radio=<slug>` às chamadas da API pública da rádio. */
export function withRadio(path: string, slug: string | null = useStation.getState().slug): string {
  if (!slug) return path
  return `${path}${path.includes('?') ? '&' : '?'}radio=${encodeURIComponent(slug)}`
}

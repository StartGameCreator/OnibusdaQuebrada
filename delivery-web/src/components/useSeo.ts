import { useEffect } from 'react'

const SITE = 'https://deliveryfood.daquebrada.app.br'
const set = (attr: 'name' | 'property', key: string, content: string) => {
  let m = document.head.querySelector<HTMLMetaElement>(`meta[${attr}="${key}"]`)
  if (!m) { m = document.createElement('meta'); m.setAttribute(attr, key); document.head.append(m) }
  m.content = content
}

/** Título, descrição, canônico, Open Graph e Schema.org da página. Robôs de rede social recebem a versão do servidor (/delivery/og). */
export function useSeo({ title, description, path, image, jsonLd, noindex = false }: { title: string; description?: string; path?: string; image?: string | null; jsonLd?: object | null; noindex?: boolean }) {
  const ld = jsonLd ? JSON.stringify(jsonLd).replace(/</g, '\\u003c') : ''
  useEffect(() => {
    document.title = title
    const url = SITE + (path ?? window.location.pathname)
    if (description) { set('name', 'description', description); set('property', 'og:description', description) }
    set('property', 'og:title', title); set('property', 'og:url', url); set('property', 'og:image', image || `${SITE}/og-image.png`)
    set('name', 'robots', noindex ? 'noindex, nofollow' : 'index, follow')
    document.head.querySelector<HTMLLinkElement>('link[rel="canonical"]')?.setAttribute('href', url)
    document.getElementById('ld-page')?.remove()
    if (ld) document.head.append(Object.assign(document.createElement('script'), { id: 'ld-page', type: 'application/ld+json', textContent: ld }))
    return () => document.getElementById('ld-page')?.remove()
  }, [title, description, path, image, ld, noindex])
}

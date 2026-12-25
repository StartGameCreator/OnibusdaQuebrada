// Logos em src/assets/brands/<slug da marca>.webp (origem e licença em CREDITOS.md).
const files = import.meta.glob<string>('./assets/brands/*.webp', { eager: true, query: '?url&no-inline', import: 'default' })

export const brandLogo = (slug: string): string | undefined => files[`./assets/brands/${slug}.webp`]

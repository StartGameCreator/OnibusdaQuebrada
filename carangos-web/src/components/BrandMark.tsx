import { brandLogo } from '@/brandLogos'

/** Logo da marca; sem arquivo de logo, mostra as iniciais. O nome fica sempre escrito ao lado, por isso é decorativo. */
export function BrandMark({ slug, name }: { slug: string; name: string }) {
  const logo = brandLogo(slug)
  if (logo) return <img src={logo} alt="" loading="lazy" decoding="async" className="h-11 w-20 max-w-full object-contain" />
  return <span className="grid size-11 place-items-center rounded-full bg-ink text-base font-black text-brand" aria-hidden="true">{name.slice(0, 2).toUpperCase()}</span>
}

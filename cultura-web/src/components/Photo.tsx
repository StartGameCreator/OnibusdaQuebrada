import { useState } from 'react'
import type { Photo as P } from '@/types'

/**
 * Foto WebP responsiva: o navegador escolhe 480/960/1600 px pelo srcset e mostra antes a
 * miniatura borrada (sem "pulo" de layout). Carregamento preguiçoso fora da primeira tela.
 */
export function Photo({ photo, sizes, alt = '', className = '', eager = false, fit = 'cover' }: { photo: P | null | undefined; sizes: string; alt?: string; className?: string; eager?: boolean; fit?: 'cover' | 'contain' }) {
  const [loaded, setLoaded] = useState(false)
  if (!photo?.url) return <div className={`grid place-items-center bg-neutral-200 text-xs text-neutral-500 ${className}`}>Sem foto</div>
  return (
    <div className={`relative overflow-hidden bg-neutral-200 ${className}`} style={photo.placeholder && !loaded ? { backgroundImage: `url(${photo.placeholder})`, backgroundSize: 'cover', backgroundPosition: 'center' } : undefined}>
      <img
        src={photo.url} srcSet={photo.srcset} sizes={sizes} alt={alt || photo.caption || ''}
        loading={eager ? 'eager' : 'lazy'} decoding="async" fetchPriority={eager ? 'high' : 'auto'}
        width={photo.width ?? undefined} height={photo.height ?? undefined}
        onLoad={() => setLoaded(true)}
        className={`size-full transition-opacity duration-300 ${fit === 'cover' ? 'object-cover' : 'object-contain'} ${loaded ? 'opacity-100' : 'opacity-0'}`}
      />
    </div>
  )
}

import { useState } from 'react'
import { Link2, Share2 } from 'lucide-react'

export function ShareButtons({ title, url }: { title: string; url: string }) {
  const [copied, setCopied] = useState(false)
  const native = typeof navigator !== 'undefined' && 'share' in navigator
  return (
    <div className="flex flex-wrap gap-2">
      {native && <button className="btn min-h-10 bg-mist px-3 text-sm dark:bg-neutral-800" onClick={() => void navigator.share({ title, url }).catch(() => {})}><Share2 size={16} /> Compartilhar</button>}
      <a className="btn min-h-10 bg-[#25D366] px-3 text-sm text-white" href={`https://wa.me/?text=${encodeURIComponent(`${title} ${url}`)}`} target="_blank" rel="noopener noreferrer">WhatsApp</a>
      <button className="btn min-h-10 bg-mist px-3 text-sm dark:bg-neutral-800" onClick={() => { void navigator.clipboard?.writeText(url); setCopied(true); setTimeout(() => setCopied(false), 2000) }}><Link2 size={16} /> {copied ? 'Link copiado' : 'Copiar link'}</button>
    </div>
  )
}

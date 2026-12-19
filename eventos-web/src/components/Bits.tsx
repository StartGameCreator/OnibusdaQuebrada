import { useState } from 'react'
import { Check, Link2, Share2 } from 'lucide-react'

/** Compartilhar no WhatsApp, Facebook, copiar link e o menu do celular. */
export function ShareButtons({ url, text }: { url: string; text: string }) {
  const [copied, setCopied] = useState(false)
  const btn = 'inline-flex min-h-10 items-center gap-1.5 rounded-full px-3 text-sm font-bold'
  return (
    <div className="flex flex-wrap items-center gap-2">
      <a href={`https://wa.me/?text=${encodeURIComponent(`${text} ${url}`)}`} target="_blank" rel="noopener noreferrer" className={`${btn} bg-[#25D366] text-ink`}>WhatsApp</a>
      <a href={`https://www.facebook.com/sharer/sharer.php?u=${encodeURIComponent(url)}`} target="_blank" rel="noopener noreferrer" className={`${btn} bg-[#1877F2] text-white`}>Facebook</a>
      <button onClick={() => { void navigator.clipboard?.writeText(url).then(() => { setCopied(true); setTimeout(() => setCopied(false), 2000) }) }} className={`${btn} border border-black/10 bg-white`}>{copied ? <><Check size={15} /> Copiado</> : <><Link2 size={15} /> Copiar link</>}</button>
      {'share' in navigator && <button onClick={() => void navigator.share({ title: text, url }).catch(() => {})} aria-label="Mais opções de compartilhamento" className={`${btn} border border-black/10 bg-white`}><Share2 size={15} /></button>}
    </div>
  )
}

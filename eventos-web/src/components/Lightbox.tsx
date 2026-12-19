import { useEffect, useRef, useState } from 'react'
import { Link } from 'react-router'
import { ChevronLeft, ChevronRight, Download, Flag, Heart, Loader2, Share2, UserCheck, UserPlus, X } from 'lucide-react'
import { API_URL, api } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import type { Photo } from '@/types'

/**
 * Foto em tela cheia: setas/teclado/arrastar para os lados, curtir, "Me achei!", baixar em alta (com
 * marca d'água), compartilhar e pedir remoção. O endereço da página guarda a foto aberta (?foto=ID).
 */
export function Lightbox({ photos, index, total, title, onIndex, onClose, onNeedMore, onChange }: {
  photos: Photo[]; index: number; total: number; title: string
  onIndex: (i: number) => void; onClose: () => void; onNeedMore?: () => void; onChange: (p: Photo) => void
}) {
  const token = useAuthStore((s) => s.token)
  const p = photos[index]
  const [busy, setBusy] = useState<string | null>(null)
  const [msg, setMsg] = useState<string | null>(null)
  const touch = useRef<number | null>(null)
  const dialog = useRef<HTMLDivElement>(null)
  const prev = () => index > 0 && onIndex(index - 1)
  const next = () => index < photos.length - 1 && onIndex(index + 1)

  useEffect(() => {
    document.body.style.overflow = 'hidden'
    dialog.current?.focus()
    const k = (e: KeyboardEvent) => { if (e.key === 'Escape') onClose(); if (e.key === 'ArrowLeft') prev(); if (e.key === 'ArrowRight') next() }
    document.addEventListener('keydown', k)
    return () => { document.body.style.overflow = ''; document.removeEventListener('keydown', k) }
  })
  useEffect(() => { setMsg(null); if (index >= photos.length - 4) onNeedMore?.() }, [index, photos.length, onNeedMore])
  // Pré-carrega a próxima
  useEffect(() => { const n = photos[index + 1]; if (n?.url) { const i = new Image(); i.srcset = n.srcset; i.src = n.url } }, [index, photos])
  if (!p) return null

  const act = async (kind: 'like' | 'tag') => {
    if (!token) { setMsg('Entre na sua conta para curtir e se marcar nas fotos.'); return }
    setBusy(kind)
    try {
      if (kind === 'like') {
        const r = await api<{ data: { liked: boolean; likes: number } }>('/eventos/curtir', { method: 'POST', body: { type: 'photo', id: p.id, on: !p.liked } })
        onChange({ ...p, liked: r.data.liked, likes: r.data.likes })
      } else {
        const r = await api<{ data: { tagged: boolean; tags: number } }>(`/eventos/fotos/${p.id}/me-achei`, { method: 'POST', body: { on: !p.me } })
        onChange({ ...p, me: r.data.tagged, tags: r.data.tags })
        setMsg(r.data.tagged ? 'Pronto! Esta foto está em “Minhas fotos”. Só você vê essa lista.' : 'Você saiu desta foto.')
      }
    } catch (e) { setMsg((e as Error).message) } finally { setBusy(null) }
  }
  const share = async () => {
    const url = `${window.location.origin}${window.location.pathname}?foto=${p.id}`
    if (typeof navigator.share === 'function') { await navigator.share({ title, url }).catch(() => {}) } else { await navigator.clipboard?.writeText(url); setMsg('Link da foto copiado.') }
  }
  const btn = 'inline-flex min-h-11 items-center gap-1.5 rounded-full px-3 text-sm font-bold transition'

  return (
    <div ref={dialog} tabIndex={-1} role="dialog" aria-modal="true" aria-label={`Foto ${index + 1} de ${total}: ${title}`} className="fixed inset-0 z-[80] flex flex-col bg-black/95 outline-none"
      onTouchStart={(e) => { touch.current = e.touches[0].clientX }} onTouchEnd={(e) => { if (touch.current === null) return; const dx = e.changedTouches[0].clientX - touch.current; touch.current = null; if (dx > 50) prev(); if (dx < -50) next() }}>
      <div className="flex items-center gap-2 px-3 py-2 text-white">
        <p className="min-w-0 flex-1 truncate text-sm"><b>{index + 1}</b> / {total} · {title}</p>
        <button onClick={onClose} aria-label="Fechar" className="rounded-full p-2 hover:bg-white/10"><X size={24} /></button>
      </div>
      <div className="relative flex min-h-0 flex-1 items-center justify-center">
        <img key={p.id} src={p.large ?? p.url ?? undefined} srcSet={p.srcset || undefined} sizes="100vw" alt={p.caption || `Foto ${index + 1}`}
          style={p.placeholder ? { backgroundImage: `url(${p.placeholder})`, backgroundSize: 'contain', backgroundRepeat: 'no-repeat', backgroundPosition: 'center' } : undefined}
          className="max-h-full max-w-full select-none object-contain" draggable={false} />
        {index > 0 && <button onClick={prev} aria-label="Foto anterior" className="absolute left-2 top-1/2 hidden -translate-y-1/2 rounded-full bg-black/60 p-3 text-white hover:bg-black/80 sm:block"><ChevronLeft size={28} /></button>}
        {index < photos.length - 1 && <button onClick={next} aria-label="Próxima foto" className="absolute right-2 top-1/2 hidden -translate-y-1/2 rounded-full bg-black/60 p-3 text-white hover:bg-black/80 sm:block"><ChevronRight size={28} /></button>}
      </div>
      {p.caption && <p className="px-4 pt-2 text-center text-sm text-neutral-300">{p.caption}</p>}
      <div className="flex flex-wrap items-center justify-center gap-2 px-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] pt-3">
        <button onClick={() => void act('like')} aria-pressed={!!p.liked} className={`${btn} ${p.liked ? 'bg-red-600 text-white' : 'bg-white/10 text-white hover:bg-white/20'}`}>{busy === 'like' ? <Loader2 size={18} className="animate-spin" /> : <Heart size={18} className={p.liked ? 'fill-white' : ''} />} {p.likes || ''}</button>
        <button onClick={() => void act('tag')} aria-pressed={!!p.me} className={`${btn} ${p.me ? 'bg-brand text-ink' : 'bg-white/10 text-white hover:bg-white/20'}`}>{busy === 'tag' ? <Loader2 size={18} className="animate-spin" /> : p.me ? <UserCheck size={18} /> : <UserPlus size={18} />} {p.me ? 'Sou eu!' : 'Me achei!'}</button>
        <a href={`${API_URL}/eventos/fotos/${p.id}/baixar`} className={`${btn} bg-white/10 text-white hover:bg-white/20`}><Download size={18} /> Baixar</a>
        <button onClick={() => void share()} className={`${btn} bg-white/10 text-white hover:bg-white/20`}><Share2 size={18} /> Compartilhar</button>
        <Link to={`/remocao?foto=${p.id}`} className={`${btn} text-neutral-400 hover:text-white`}><Flag size={16} /> Remover foto</Link>
      </div>
      {msg && <p role="status" className="pb-3 text-center text-sm text-brand">{msg}{!token && <> <Link to={`/entrar?volta=${encodeURIComponent(window.location.pathname + window.location.search)}`} className="font-bold underline">Entrar</Link></>}</p>}
    </div>
  )
}

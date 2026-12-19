import { useState, type ReactNode } from 'react'
import { Link } from 'react-router'
import { useMutation } from '@tanstack/react-query'
import { BadgeCheck, Flag, Music, Play } from 'lucide-react'
import { api } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { useCatalog, PLATFORM_COLOR } from '@/lib'
import type { Embed, LinkItem } from '@/types'

export function Avatar({ src, name, size = 44, className = '' }: { src: string | null | undefined; name: string; size?: number; className?: string }) {
  return src ? <img src={src} alt="" width={size} height={size} className={`shrink-0 rounded-full object-cover ${className}`} style={{ width: size, height: size }} />
    : <span aria-hidden="true" className={`grid shrink-0 place-items-center rounded-full bg-ink font-black text-brand ${className}`} style={{ width: size, height: size, fontSize: size * 0.4 }}>{name.slice(0, 1).toUpperCase()}</span>
}

export function Verified({ on }: { on: boolean }) {
  return on ? <BadgeCheck size={16} className="inline shrink-0 text-[#0a7d1b]" aria-label="Perfil verificado" /> : null
}

/** Player oficial só carrega quando a pessoa toca (privacidade e internet de quem só está olhando). */
export function Player({ embed, title, label }: { embed: Embed; title: string; label: string }) {
  const [on, setOn] = useState(false)
  const style = embed.ratio ? { aspectRatio: embed.ratio } : { height: embed.height ?? 152 }
  if (!on) {
    return (
      <button onClick={() => setOn(true)} style={style} className="group flex w-full items-center justify-center gap-3 rounded-2xl bg-ink text-paper">
        <span className="grid size-14 place-items-center rounded-full bg-brand text-ink transition-transform group-hover:scale-110"><Play size={26} className="ml-1" /></span>
        <span className="text-left"><b className="block">Tocar aqui</b><span className="text-xs text-neutral-400">Player do {label} (carrega ao tocar)</span></span>
      </button>
    )
  }
  return <iframe src={embed.src} title={title} style={style} className="w-full rounded-2xl border-0" loading="lazy" allow="autoplay; clipboard-write; encrypted-media; fullscreen; picture-in-picture" referrerPolicy="strict-origin-when-cross-origin" sandbox="allow-scripts allow-same-origin allow-popups allow-presentation" />
}

export function PlatformChip({ l }: { l: LinkItem }) {
  return (
    <a href={l.url} target="_blank" rel="noopener noreferrer nofollow" className="inline-flex min-h-10 items-center gap-2 rounded-full border border-black/10 bg-white px-3 text-sm font-bold hover:border-ink">
      <span className="size-2.5 rounded-full" style={{ background: PLATFORM_COLOR[l.platform] ?? '#171717' }} aria-hidden="true" />{l.label}
    </a>
  )
}

export function ReportButton({ type, id, small = false }: { type: 'profile' | 'post' | 'comment' | 'group' | 'show'; id: number; small?: boolean }) {
  const token = useAuthStore((s) => s.token)
  const c = useCatalog()
  const [open, setOpen] = useState(false)
  const [reason, setReason] = useState('spam')
  const [details, setDetails] = useState('')
  const m = useMutation({ mutationFn: () => api('/cultura/me/reports', { method: 'POST', body: { target_type: type, target_id: id, reason, details: details || null } }) })
  if (!token) return null
  if (m.isSuccess) return <span className="text-xs text-neutral-500">Denúncia enviada.</span>
  if (!open) return <button onClick={() => setOpen(true)} className={`inline-flex items-center gap-1 text-neutral-500 hover:text-ink ${small ? 'text-xs' : 'text-sm'}`} aria-label="Denunciar"><Flag size={small ? 12 : 14} />{!small && ' Denunciar'}</button>
  return (
    <form onSubmit={(e) => { e.preventDefault(); m.mutate() }} className="mt-2 w-full space-y-2 rounded-xl bg-mist p-3">
      <select value={reason} onChange={(e) => setReason(e.target.value)} className="field" aria-label="Motivo">{c && Object.entries(c.report_reasons).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select>
      <input maxLength={500} value={details} onChange={(e) => setDetails(e.target.value)} placeholder="Detalhes (opcional)" className="field" aria-label="Detalhes" />
      <div className="flex gap-2"><button className="btn-danger min-h-10 px-3 text-sm" disabled={m.isPending}>Enviar denúncia</button><button type="button" onClick={() => setOpen(false)} className="btn-ghost min-h-10 px-3 text-sm">Cancelar</button></div>
    </form>
  )
}

export function Empty({ title, children }: { title: string; children?: ReactNode }) {
  return <div className="rounded-3xl bg-white p-8 text-center ring-1 ring-black/5"><Music className="mx-auto text-neutral-300" size={36} /><p className="mt-2 text-lg font-bold">{title}</p>{children && <div className="mt-1 text-neutral-600">{children}</div>}</div>
}

export function LoginHint({ text = 'Entre para participar.' }: { text?: string }) {
  return <p className="text-sm text-neutral-600">{text} <Link to={`/entrar?volta=${encodeURIComponent(location.pathname)}`} className="font-bold underline">Entrar</Link></p>
}

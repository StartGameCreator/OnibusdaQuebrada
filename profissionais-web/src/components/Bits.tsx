import { useState, type ReactNode } from 'react'
import { Link, useLocation } from 'react-router'
import { useMutation } from '@tanstack/react-query'
import { BadgeCheck, Check, Flag, Link2, LogIn, Share2, ShieldCheck, X } from 'lucide-react'
import { api, googleLoginUrl } from '@/services/api'
import { Photo } from './Photo'
import { useCatalog } from '@/lib'
import type { Photo as P } from '@/types'

/** Estrelas com preenchimento parcial (4,6 → quase cinco). */
export function Stars({ value, size = 'text-base', label = true }: { value: number; size?: string; label?: boolean }) {
  return (
    <span className="inline-flex items-center gap-1" aria-label={`${value.toFixed(1).replace('.', ',')} de 5 estrelas`}>
      <span aria-hidden className={`stars ${size}`} style={{ ['--pct' as string]: `${Math.max(0, Math.min(100, (value / 5) * 100))}%` }}>★★★★★</span>
      {label && <b className="text-sm tabular-nums">{value.toFixed(1).replace('.', ',')}</b>}
    </span>
  )
}

export function Avatar({ photo, name, size = 56, className = '' }: { photo: P | null | undefined; name: string; size?: number; className?: string }) {
  const ini = name.split(/\s+/).filter(Boolean).slice(0, 2).map((w) => w[0]).join('').toUpperCase()
  return photo?.url
    ? <Photo photo={photo} sizes={`${size}px`} alt="" className={`shrink-0 rounded-full ${className}`} />
    : <span aria-hidden className={`grid shrink-0 place-items-center rounded-full bg-ink font-black text-brand ${className}`} style={{ width: size, height: size, fontSize: size * 0.36 }}>{ini || '?'}</span>
}

export function VerifiedBadge({ compact = false }: { compact?: boolean }) {
  return <span title="CPF ou CNPJ conferido pela equipe" className="inline-flex items-center gap-1 rounded-full bg-[#e6f4ea] px-2 py-0.5 text-xs font-bold text-ok"><BadgeCheck size={14} />{compact ? 'Conferido' : 'Documento conferido'}</span>
}
export function LicenseBadge({ council }: { council: string }) {
  return <span title={`Registro no ${council} conferido pela equipe`} className="inline-flex items-center gap-1 rounded-full bg-ink px-2 py-0.5 text-xs font-bold text-brand"><ShieldCheck size={13} />{council}</span>
}

export function Empty({ title, children }: { title: string; children?: ReactNode }) {
  return <div className="rounded-3xl border-2 border-dashed border-black/10 p-8 text-center"><p className="font-bold">{title}</p>{children && <div className="mt-2 text-sm text-neutral-600">{children}</div>}</div>
}

export function LoginHint({ text = 'Entre para continuar.' }: { text?: string }) {
  const { pathname, search } = useLocation()
  return (
    <div className="mx-auto max-w-md rounded-3xl bg-white p-6 text-center shadow-[var(--shadow-fluent)]">
      <p className="font-bold">{text}</p>
      <p className="mt-1 text-sm text-neutral-600">Use a mesma conta Google dos outros sites da Daquebrada.</p>
      <a href={googleLoginUrl()} onClick={() => { try { sessionStorage.setItem('pdq-volta', pathname + search) } catch { /* */ } }} className="btn-dark mt-4 w-full"><LogIn size={18} /> Entrar com Google</a>
    </div>
  )
}

export function Field({ label, hint, children, className = '' }: { label: string; hint?: string; children: ReactNode; className?: string }) {
  return <label className={`block ${className}`}><span className="label">{label}</span>{children}{hint && <span className="mt-1 block text-xs text-neutral-500">{hint}</span>}</label>
}

/** Denunciar (perfil, pedido, proposta, avaliação ou mensagem). */
export function ReportButton({ type, id, small = false }: { type: 'profile' | 'request' | 'quote' | 'review' | 'message'; id: number; small?: boolean }) {
  const c = useCatalog()
  const [open, setOpen] = useState(false)
  const [reason, setReason] = useState('')
  const [details, setDetails] = useState('')
  const send = useMutation({ mutationFn: () => api('/profissionais/reports', { method: 'POST', body: { type, id, reason, details: details || null } }) })
  return (
    <>
      <button onClick={() => setOpen(true)} className={`inline-flex items-center gap-1 text-neutral-500 hover:text-alert ${small ? 'text-xs' : 'text-sm'}`}><Flag size={small ? 12 : 14} /> Denunciar</button>
      {open && (
        <div role="dialog" aria-modal="true" aria-label="Denunciar" className="fixed inset-0 z-[70] grid place-items-center bg-black/50 p-4" onClick={() => setOpen(false)}>
          <div className="w-full max-w-md rounded-3xl bg-white p-5" onClick={(e) => e.stopPropagation()}>
            <div className="flex items-center justify-between"><h2 className="text-lg font-black">Denunciar</h2><button onClick={() => setOpen(false)} aria-label="Fechar" className="rounded-full p-1 hover:bg-black/5"><X size={18} /></button></div>
            {send.isSuccess ? <p className="mt-3 rounded-xl bg-[#e6f4ea] p-3 text-sm text-ok">Recebemos. A moderação vai analisar. Obrigado por ajudar a manter a quebrada segura.</p> : <>
              <div className="mt-3 space-y-1">{c && Object.entries(c.report_reasons).map(([k, v]) => <label key={k} className="flex items-center gap-2 text-sm"><input type="radio" name="reason" value={k} checked={reason === k} onChange={() => setReason(k)} className="accent-ink" /> {v}</label>)}</div>
              <textarea value={details} onChange={(e) => setDetails(e.target.value)} maxLength={500} rows={3} placeholder="O que aconteceu? (opcional)" className="field mt-3 min-h-20 py-2 text-sm" />
              {send.error && <p role="alert" className="mt-2 text-sm text-alert">{(send.error as Error).message}</p>}
              <button disabled={!reason || send.isPending} onClick={() => send.mutate()} className="btn-dark mt-3 w-full">Enviar denúncia</button>
            </>}
          </div>
        </div>
      )}
    </>
  )
}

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

export function Breadcrumb({ items }: { items: [string, string | null][] }) {
  return (
    <nav aria-label="Você está em" className="mb-3 text-sm text-neutral-600">
      {items.map(([label, to], i) => <span key={i}>{i > 0 && <span aria-hidden className="px-1">›</span>}{to ? <Link to={to} className="hover:underline">{label}</Link> : <span className="font-semibold text-ink">{label}</span>}</span>)}
    </nav>
  )
}

export function ErrorNote({ error }: { error: unknown }) {
  if (!error) return null
  return <p role="alert" className="rounded-xl bg-red-50 p-3 text-sm text-red-800">{(error as Error).message}</p>
}

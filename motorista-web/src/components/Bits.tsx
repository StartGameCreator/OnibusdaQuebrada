import { useEffect, type ReactNode } from 'react'
import { useLocation } from 'react-router'
import { LogIn } from 'lucide-react'
import { googleLoginUrl } from '@/services/api'

export function Stars({ value, small = false }: { value: number; small?: boolean }) {
  return (
    <span className="inline-flex items-center gap-1" aria-label={`${value.toFixed(1).replace('.', ',')} de 5 estrelas`}>
      <span aria-hidden className={`stars ${small ? 'text-xs' : 'text-sm'}`} style={{ ['--pct' as string]: `${Math.max(0, Math.min(100, (value / 5) * 100))}%` }}>★★★★★</span>
      <b className={`${small ? 'text-xs' : 'text-sm'} tabular-nums`}>{value > 0 ? value.toFixed(1).replace('.', ',') : 'novo'}</b>
    </span>
  )
}

export function Avatar({ url, name, size = 48 }: { url: string | null | undefined; name: string; size?: number }) {
  const ini = name.split(/\s+/).filter(Boolean).slice(0, 2).map((w) => w[0]).join('').toUpperCase()
  return url
    ? <img src={url} alt="" width={size} height={size} referrerPolicy="no-referrer" className="shrink-0 rounded-full object-cover" style={{ width: size, height: size }} />
    : <span aria-hidden className="grid shrink-0 place-items-center rounded-full bg-ink font-black text-brand" style={{ width: size, height: size, fontSize: size * 0.38 }}>{ini || '?'}</span>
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
      <a href={googleLoginUrl()} onClick={() => { try { sessionStorage.setItem('mdq-volta', pathname + search) } catch { /* */ } }} className="btn-dark mt-4 w-full"><LogIn size={18} /> Entrar com Google</a>
    </div>
  )
}

export function Field({ label, hint, children, className = '' }: { label: string; hint?: string; children: ReactNode; className?: string }) {
  return <label className={`block ${className}`}><span className="label">{label}</span>{children}{hint && <span className="mt-1 block text-xs text-neutral-500">{hint}</span>}</label>
}

export function ErrorNote({ error }: { error: unknown }) {
  if (!error) return null
  return <p role="alert" className="rounded-xl bg-red-50 p-3 text-sm text-red-800">{(error as Error).message}</p>
}

export function Page({ title, lead, children, wide = false }: { title: string; lead?: string; children: ReactNode; wide?: boolean }) {
  useEffect(() => { document.title = `${title} | Motorista da Quebrada` }, [title])
  return <div className={`mx-auto ${wide ? 'max-w-5xl' : 'max-w-3xl'} px-4 py-8`}><h1 className="text-3xl font-black tracking-tight sm:text-4xl">{title}</h1>{lead && <p className="mt-2 text-neutral-700">{lead}</p>}<div className="mt-6 space-y-5">{children}</div></div>
}

export const Box = ({ children, className = '' }: { children: ReactNode; className?: string }) => <section className={`rounded-3xl bg-white p-5 shadow-[var(--shadow-fluent)] ${className}`}>{children}</section>

export function StatusPill({ status }: { status: string }) {
  const map: Record<string, [string, string]> = {
    draft: ['Rascunho', 'bg-neutral-200'], pending: ['Em análise', 'bg-amber-100 text-amber-900'], approved: ['Aprovado', 'bg-[#e6f4ea] text-ok'],
    rejected: ['Recusado', 'bg-red-50 text-red-800'], suspended: ['Suspenso', 'bg-red-50 text-red-800'],
  }
  const [t, c] = map[status] ?? [status, 'bg-neutral-200']
  return <span className={`inline-flex rounded-full px-2 py-0.5 text-xs font-bold ${c}`}>{t}</span>
}

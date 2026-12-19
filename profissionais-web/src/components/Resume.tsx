import { useState, type ReactNode } from 'react'
import { useInfiniteQuery } from '@tanstack/react-query'
import { Award, BadgeCheck, Briefcase, CalendarClock, CheckCircle2, EyeOff, Flag, GraduationCap, HardHat, Loader2, ShieldCheck, Sparkles, Star, X } from 'lucide-react'
import type { LucideIcon } from 'lucide-react'
import { api } from '@/services/api'
import type { Credential, Experience, ResumeCounts, TimelineItem } from '@/types'

const MONTHS = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez']
export const ym = (y: number | null, m: number | null) => (y ? `${m ? `${MONTHS[m - 1]} ` : ''}${y}` : '')

/** "mar 2018 – atual · 6 anos e 9 meses" */
export function period(e: Pick<Experience, 'start_year' | 'start_month' | 'end_year' | 'end_month' | 'current'>) {
  const end = e.current ? 'atual' : e.end_year ? ym(e.end_year, e.end_month) : ''
  const now = new Date()
  const ey = e.current ? now.getFullYear() : e.end_year
  const em = e.current ? now.getMonth() + 1 : e.end_month ?? 12
  let months = ey ? (ey - e.start_year) * 12 + (em - (e.start_month ?? 1)) + 1 : 0
  months = Math.max(0, months)
  const y = Math.floor(months / 12), m = months % 12
  const dur = months ? [y && `${y} ano${y > 1 ? 's' : ''}`, m && `${m} ${m > 1 ? 'meses' : 'mês'}`].filter(Boolean).join(' e ') : ''
  return `${ym(e.start_year, e.start_month)}${end ? ` – ${end}` : ''}${dur ? ` · ${dur}` : ''}`
}

const CRED_ICON: Record<string, LucideIcon> = { certificate: GraduationCap, certification: BadgeCheck, diploma: GraduationCap, technical: GraduationCap, nr: HardHat, award: Award, other: Award }

/** Foto do certificado ampliada. */
function Viewer({ c, onClose }: { c: Credential; onClose: () => void }) {
  return (
    <div role="dialog" aria-modal="true" aria-label={c.title} className="fixed inset-0 z-[90] grid place-items-center bg-black/80 p-3" onClick={onClose}>
      <button onClick={onClose} aria-label="Fechar" className="absolute right-3 top-3 rounded-full bg-white p-2"><X size={20} /></button>
      {c.photo?.url && <img src={c.photo.url} srcSet={c.photo.srcset} sizes="95vw" alt={`Certificado: ${c.title}`} className="max-h-[88vh] max-w-full rounded-lg bg-white object-contain" onClick={(e) => e.stopPropagation()} />}
    </div>
  )
}

export function CredentialItem({ c, actions }: { c: Credential; actions?: ReactNode }) {
  const [open, setOpen] = useState(false)
  const Icon = CRED_ICON[c.type] ?? Award
  return (
    <li className="flex gap-3 py-3">
      {c.photo?.thumb ? (
        <button onClick={() => setOpen(true)} className="size-16 shrink-0 overflow-hidden rounded-xl bg-paper ring-1 ring-black/10" aria-label={`Ver certificado: ${c.title}`}>
          <img src={c.photo.thumb} alt="" className="size-full object-cover" loading="lazy" />
        </button>
      ) : <span className="grid size-16 shrink-0 place-items-center rounded-xl bg-brand/30"><Icon size={26} /></span>}
      <div className="min-w-0 flex-1">
        <p className="font-bold leading-tight">{c.title}</p>
        <p className="text-sm text-neutral-700">{[c.issuer, c.type_label].filter(Boolean).join(' · ')}</p>
        <p className="text-xs text-neutral-500">
          {ym(c.year, c.month)}{c.hours ? ` · ${c.hours} h` : ''}
          {c.valid_until && <span className={c.expired ? 'font-bold text-alert' : ''}> · {c.expired ? 'venceu em' : 'válido até'} {new Date(c.valid_until + 'T12:00').toLocaleDateString('pt-BR')}</span>}
          {c.credential_code && ` · código ${c.credential_code}`}
        </p>
        {c.description && <p className="mt-1 text-sm text-neutral-700">{c.description}</p>}
        <p className="mt-1">{c.verified
          ? <span className="inline-flex items-center gap-1 rounded-full bg-[#e6f4ea] px-2 py-0.5 text-xs font-bold text-ok"><ShieldCheck size={12} /> Conferido pela equipe</span>
          : <span className="text-xs text-neutral-500">Informado pelo profissional</span>}</p>
        {actions}
      </div>
      {open && <Viewer c={c} onClose={() => setOpen(false)} />}
    </li>
  )
}

export function ExperienceItem({ e, actions }: { e: Experience; actions?: ReactNode }) {
  return (
    <li className="flex gap-3 py-3">
      <span className={`grid size-12 shrink-0 place-items-center rounded-xl ${e.kind === 'education' ? 'bg-[#e8eefc]' : 'bg-black/5'}`}>{e.kind === 'education' ? <GraduationCap size={22} /> : <Briefcase size={22} />}</span>
      <div className="min-w-0 flex-1">
        <p className="font-bold leading-tight">{e.title}</p>
        <p className="text-sm text-neutral-700">{[e.organization, e.kind_label].filter(Boolean).join(' · ')}</p>
        <p className="text-xs text-neutral-500">{period(e)}{e.municipality ? ` · ${e.municipality}` : ''}</p>
        {e.description && <p className="mt-1 whitespace-pre-line text-sm text-neutral-700">{e.description}</p>}
        {actions}
      </div>
    </li>
  )
}

/** Resumo no topo do currículo. */
export function ResumeHighlights({ c }: { c: ResumeCounts }) {
  const since = c.career_since ? new Date().getFullYear() - c.career_since : 0
  const items = [
    since > 0 && `${since} ano${since > 1 ? 's' : ''} de profissão`,
    c.platform_jobs > 0 && `${c.platform_jobs} serviço${c.platform_jobs > 1 ? 's' : ''} feito${c.platform_jobs > 1 ? 's' : ''} aqui`,
    c.credentials > 0 && `${c.credentials} certificado${c.credentials > 1 ? 's' : ''}${c.credentials_verified ? ` (${c.credentials_verified} conferido${c.credentials_verified > 1 ? 's' : ''})` : ''}`,
  ].filter(Boolean) as string[]
  if (!items.length) return null
  return <p className="flex flex-wrap gap-x-3 gap-y-1 text-sm font-semibold text-neutral-700">{items.map((t) => <span key={t} className="inline-flex items-center gap-1"><Sparkles size={14} className="text-star" />{t}</span>)}</p>
}

const T_ICON: Record<string, LucideIcon> = { job: CheckCircle2, milestone: Flag, joined: Sparkles, verified: ShieldCheck, license: BadgeCheck, experience: Briefcase, credential: GraduationCap }
const T_COLOR: Record<string, string> = { job: '#16a34a', milestone: '#FFD500', joined: '#171717', verified: '#2563eb', license: '#2563eb', experience: '#6b7280', credential: '#7c3aed' }
const FILTERS = [['all', 'Tudo'], ['platform', 'Na plataforma'], ['career', 'Vida profissional'], ['credentials', 'Certificados']] as const

const when = (it: TimelineItem) => {
  if (it.type === 'experience') return period(it)
  if (it.type === 'credential') return ym(it.year, it.month)
  return new Date(it.at).toLocaleDateString('pt-BR', { day: '2-digit', month: 'short', year: 'numeric' })
}

/**
 * Linha do tempo: vida profissional + cada serviço concluído e confirmado pelo cliente na plataforma.
 * url: /profissionais/p/{slug}/timeline (público) ou /profissionais/me/timeline (painel, com ocultos).
 */
export function Timeline({ url, owner = false, onToggleJob }: { url: string; owner?: boolean; onToggleJob?: (id: number, show: boolean) => Promise<unknown> }) {
  const [filter, setFilter] = useState<(typeof FILTERS)[number][0]>('all')
  const q = useInfiniteQuery({
    queryKey: ['timeline', url, filter],
    queryFn: ({ pageParam }) => api<{ data: TimelineItem[]; meta: { page: number; last_page: number; total: number } }>(`${url}?filter=${filter}&page=${pageParam}`),
    initialPageParam: 1, getNextPageParam: (l) => (l.meta.page < l.meta.last_page ? l.meta.page + 1 : undefined),
  })
  const items = q.data?.pages.flatMap((p) => p.data) ?? []
  let lastYear = ''
  return (
    <div>
      <div className="mb-4 flex flex-wrap gap-2" role="group" aria-label="Filtrar linha do tempo">
        {FILTERS.map(([k, l]) => <button key={k} onClick={() => setFilter(k)} aria-pressed={filter === k} className={`chip ${filter === k ? 'chip-active' : ''}`}>{l}</button>)}
      </div>
      {q.isLoading ? <p className="text-sm text-neutral-500">Carregando…</p> : !items.length ? <p className="text-sm text-neutral-500">Nada por aqui ainda.</p> : (
        <ol className="relative ml-4 border-l-2 border-black/10">
          {items.map((it, i) => {
            const Icon = T_ICON[it.type] ?? CalendarClock
            const year = it.at.slice(0, 4)
            const showYear = year !== lastYear
            lastYear = year
            return [
              showYear && <li key={`y-${year}-${i}`} className="relative -ml-4 pb-3"><span className="rounded-full bg-ink px-2.5 py-0.5 text-xs font-black text-brand">{year}</span></li>,
              <li key={`${it.type}-${'id' in it ? it.id : i}-${it.at}`} className="relative pb-5 pl-7">
                <span className="absolute -left-[13px] top-0 grid size-6 place-items-center rounded-full ring-4 ring-mist" style={{ background: T_COLOR[it.type] }} aria-hidden>
                  <Icon size={13} className={it.type === 'milestone' ? 'text-ink' : 'text-white'} />
                </span>
                <div>
                  <p className="text-xs font-semibold text-neutral-500">{when(it)}</p>
                  {it.type === 'job' ? (
                    <div className={`rounded-2xl bg-white p-3 ring-1 ring-black/5 ${it.hidden ? 'opacity-60' : ''}`}>
                      <p className="font-bold">{it.title}</p>
                      <p className="text-xs text-neutral-600">{['Serviço confirmado pelo cliente', it.subtitle].filter(Boolean).join(' · ')}</p>
                      {it.rating && <p className="mt-1 inline-flex items-center gap-1 text-sm font-bold"><Star size={14} className="fill-star text-star" /> {it.rating}/5{it.would_hire_again ? ' · contrataria de novo' : ''}</p>}
                      {it.comment && <p className="mt-1 text-sm text-neutral-700">“{it.comment}”</p>}
                      {owner && onToggleJob && (
                        <button onClick={() => void onToggleJob(it.id, it.hidden).then(() => q.refetch())} className="mt-2 inline-flex items-center gap-1 text-xs font-bold underline">
                          <EyeOff size={12} /> {it.hidden ? 'Oculto do público · mostrar' : 'Ocultar do público'}
                        </button>
                      )}
                    </div>
                  ) : it.type === 'experience' ? (
                    <p><b>{it.title}</b>{it.organization ? ` · ${it.organization}` : ''}<span className="block text-xs text-neutral-600">{it.kind_label}{it.municipality ? ` · ${it.municipality}` : ''}</span></p>
                  ) : it.type === 'credential' ? (
                    <p><b>{it.title}</b>{it.issuer ? ` · ${it.issuer}` : ''}<span className="block text-xs text-neutral-600">{it.type_label}{it.hours ? ` · ${it.hours} h` : ''}{it.verified ? ' · conferido pela equipe' : ''}</span></p>
                  ) : (
                    <p className={it.type === 'milestone' ? 'font-black' : 'font-bold'}>{it.title}{it.subtitle && <span className="block text-xs font-normal text-neutral-600">{it.subtitle}</span>}</p>
                  )}
                </div>
              </li>,
            ]
          })}
        </ol>
      )}
      {q.hasNextPage && <button onClick={() => void q.fetchNextPage()} disabled={q.isFetchingNextPage} className="btn-ghost mt-2 border border-black/10">{q.isFetchingNextPage && <Loader2 size={16} className="animate-spin" />} Ver mais</button>}
    </div>
  )
}

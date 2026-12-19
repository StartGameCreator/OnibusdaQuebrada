import { useState } from 'react'
import { Award, BadgeCheck, Briefcase, Check, Copy, ExternalLink, FileBadge, GraduationCap, Landmark, Link2, Share2, X } from 'lucide-react'
import type { Activity, Credential, ResumeCounts } from '@/types'
import { Photo } from '@/components/Photo'

const MONTHS = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez']
const ym = (y: number | null, m: number | null) => (y ? `${m ? `${MONTHS[m - 1]} ` : ''}${y}` : '')

/** "mar 2019 – atual · 5 anos e 2 meses", como no LinkedIn. */
export function period(a: Pick<Activity, 'start_year' | 'start_month' | 'end_year' | 'end_month' | 'current'>): string {
  const start = ym(a.start_year, a.start_month)
  const end = a.current ? 'atual' : ym(a.end_year, a.end_month)
  const now = new Date()
  const ey = a.current ? now.getFullYear() : a.end_year ?? a.start_year
  const em = a.current ? now.getMonth() + 1 : a.end_month ?? (a.end_year ? 12 : a.start_month ?? 12)
  const months = (ey - a.start_year) * 12 + (em - (a.start_month ?? 1)) + 1
  const y = Math.floor(months / 12)
  const m = months % 12
  const dur = months > 1 && (a.start_month || y >= 1) ? [y ? `${y} ano${y > 1 ? 's' : ''}` : '', m && a.start_month ? `${m} ${m > 1 ? 'meses' : 'mês'}` : ''].filter(Boolean).join(' e ') : ''
  return [end && end !== start ? `${start} – ${end}` : start, dur].filter(Boolean).join(' · ')
}

const ICON: Record<string, typeof Award> = { formacao: GraduationCap, certificados: FileBadge, premios: Award, editais: Landmark }

/** Números do topo do perfil. */
export function ResumeHighlights({ c }: { c: ResumeCounts }) {
  const items = [[c.awards, 'prêmio', 'prêmios'], [c.grants, 'edital conquistado', 'editais conquistados'], [c.diplomas, 'diploma', 'diplomas'], [c.certificates, 'certificado', 'certificados'], [c.activities, 'atividade', 'atividades']] as const
  const shown = items.filter(([n]) => n > 0)
  if (!shown.length) return null
  return (
    <ul className="flex flex-wrap gap-2" aria-label="Destaques do currículo">
      {shown.map(([n, one, many]) => <li key={one} className="rounded-full bg-white px-3 py-1 text-sm ring-1 ring-black/10"><b>{n}</b> {n === 1 ? one : many}</li>)}
    </ul>
  )
}

function CredentialItem({ c }: { c: Credential }) {
  const [zoom, setZoom] = useState(false)
  return (
    <li className="flex gap-3 py-3">
      {c.image ? (
        <button onClick={() => setZoom(true)} className="size-14 shrink-0 overflow-hidden rounded-lg ring-1 ring-black/10" aria-label={`Ver documento: ${c.title}`}><Photo photo={c.image} sizes="56px" className="size-14" /></button>
      ) : <span aria-hidden className="grid size-14 shrink-0 place-items-center rounded-lg bg-mist text-neutral-500">{c.type === 'award' || c.type === 'recognition' ? <Award size={22} /> : c.type === 'grant' ? <Landmark size={22} /> : <GraduationCap size={22} />}</span>}
      <div className="min-w-0 flex-1">
        <p className="font-bold leading-snug">{c.title}{c.level && <span className="font-normal text-neutral-600"> · {c.level}</span>}</p>
        {c.issuer && <p className="text-sm">{c.issuer}</p>}
        <p className="text-sm text-neutral-500">{[ym(c.year, c.month), c.type_label].filter(Boolean).join(' · ')}</p>
        {c.description && <p className="mt-1 text-sm text-neutral-700">{c.description}</p>}
        <p className="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs">
          {c.verified ? <span className="inline-flex items-center gap-1 font-bold text-[#0a7d1b]"><BadgeCheck size={14} /> Conferido pela equipe</span> : <span className="text-neutral-500">Informado pelo artista</span>}
          {c.credential_code && <span className="text-neutral-600">Código: <span className="font-mono">{c.credential_code}</span></span>}
          {c.url && <a href={c.url} target="_blank" rel="noopener noreferrer nofollow" className="inline-flex items-center gap-1 font-bold underline">Ver comprovante <ExternalLink size={12} /></a>}
        </p>
      </div>
      {zoom && c.image && (
        <div role="dialog" aria-modal="true" aria-label={c.title} className="fixed inset-0 z-50 grid place-items-center bg-black/80 p-4" onClick={() => setZoom(false)}>
          <button className="absolute right-4 top-4 rounded-full bg-white p-2" aria-label="Fechar"><X size={18} /></button>
          <Photo photo={c.image} sizes="90vw" fit="contain" className="max-h-[85vh] w-full max-w-3xl" />
        </div>
      )}
    </li>
  )
}

/** Formação, certificados, prêmios e editais, em seções como no LinkedIn. */
export function CredentialSections({ sections }: { sections: { key: string; label: string; items: Credential[] }[] }) {
  const filled = sections.filter((s) => s.items.length)
  if (!filled.length) return null
  return (
    <>
      {filled.map((s) => {
        const Icon = ICON[s.key] ?? FileBadge
        return (
          <section key={s.key} className="rounded-2xl bg-white p-5 ring-1 ring-black/5" aria-labelledby={`sec-${s.key}`}>
            <h2 id={`sec-${s.key}`} className="flex items-center gap-2 text-lg font-black"><Icon size={20} /> {s.label}</h2>
            <ul className="divide-y divide-neutral-100">{s.items.map((c) => <CredentialItem key={c.id} c={c} />)}</ul>
          </section>
        )
      })}
    </>
  )
}

/** Trajetória (linha do tempo das atividades). */
export function ActivityTimeline({ items, limit = 6 }: { items: Activity[]; limit?: number }) {
  const [all, setAll] = useState(false)
  if (!items.length) return null
  const list = all ? items : items.slice(0, limit)
  return (
    <section className="rounded-2xl bg-white p-5 ring-1 ring-black/5" aria-labelledby="sec-trajetoria">
      <h2 id="sec-trajetoria" className="flex items-center gap-2 text-lg font-black"><Briefcase size={20} /> Trajetória</h2>
      <ol className="mt-2 border-l-2 border-neutral-200 pl-5">
        {list.map((a) => (
          <li key={a.id} className="relative pb-4 last:pb-0">
            <span aria-hidden className={`absolute -left-[27px] top-1.5 size-3 rounded-full ring-4 ring-white ${a.current ? 'bg-[#FF2E88]' : 'bg-ink'}`} />
            <p className="font-bold leading-snug">{a.title}</p>
            <p className="text-sm">{[a.role, a.organization].filter(Boolean).join(' · ')}</p>
            <p className="text-sm text-neutral-500">{[a.kind_label, period(a), a.place, a.municipality && `${a.municipality.name} - ${a.municipality.uf}`].filter(Boolean).join(' · ')}</p>
            {a.description && <p className="mt-1 whitespace-pre-line text-sm text-neutral-700">{a.description}</p>}
            {a.url && <a href={a.url} target="_blank" rel="noopener noreferrer nofollow" className="mt-1 inline-flex items-center gap-1 text-xs font-bold underline">Ver registro <ExternalLink size={12} /></a>}
          </li>
        ))}
      </ol>
      {items.length > limit && <button onClick={() => setAll(!all)} className="mt-3 text-sm font-bold underline">{all ? 'Mostrar menos' : `Ver todas as ${items.length} atividades`}</button>}
    </section>
  )
}

/** Compartilhar: WhatsApp, Facebook, copiar link e o menu do celular. As redes leem a prévia (Open Graph) do servidor. */
export function ShareButtons({ url, text, compact = false }: { url: string; text: string; compact?: boolean }) {
  const [copied, setCopied] = useState(false)
  const wa = `https://wa.me/?text=${encodeURIComponent(`${text} ${url}`)}`
  const fb = `https://www.facebook.com/sharer/sharer.php?u=${encodeURIComponent(url)}`
  const copy = async () => { try { await navigator.clipboard.writeText(url); setCopied(true); setTimeout(() => setCopied(false), 2000) } catch { /* sem permissão */ } }
  const btn = 'inline-flex min-h-10 items-center gap-1.5 rounded-full px-3 text-sm font-bold'
  return (
    <div className={`flex flex-wrap items-center gap-2 ${compact ? '' : 'rounded-2xl bg-white p-4 ring-1 ring-black/5'}`}>
      {!compact && <p className="w-full text-sm font-extrabold uppercase tracking-widest text-neutral-500">Compartilhar perfil</p>}
      <a href={wa} target="_blank" rel="noopener noreferrer" className={`${btn} bg-[#25D366] text-ink`}>WhatsApp</a>
      <a href={fb} target="_blank" rel="noopener noreferrer" className={`${btn} bg-[#1877F2] text-white`}>Facebook</a>
      <button onClick={() => void copy()} className={`${btn} border border-neutral-300 bg-white`}>{copied ? <><Check size={15} /> Copiado</> : <><Link2 size={15} /> Copiar link</>}</button>
      {'share' in navigator && <button onClick={() => void navigator.share({ title: text, url }).catch(() => {})} className={`${btn} border border-neutral-300 bg-white`} aria-label="Mais opções de compartilhamento"><Share2 size={15} /></button>}
      {!compact && <p className="w-full text-xs text-neutral-500"><Copy size={11} className="inline" /> A prévia mostra foto, nome, atuação, cidade e os prêmios e certificados do perfil.</p>}
    </div>
  )
}

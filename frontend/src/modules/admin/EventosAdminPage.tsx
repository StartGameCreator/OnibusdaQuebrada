import { useState, type ReactNode } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Camera, Check, ExternalLink, EyeOff, Eye, ImageOff, RotateCcw, Trash2, X } from 'lucide-react'
import { api } from '@/services/api'
import { ErrorState, Loading, PageHeader } from '@/components/States'
import { ECOSYSTEM } from '@/ecosystem'

interface Photo { id: number; thumb: string | null; url: string | null; large: string | null }
interface Card { id: number; slug: string; title: string; city: string | null; url_path: string; partner: { name: string } | null }
interface Overview {
  counts: Record<'partners' | 'coverages' | 'events' | 'removals' | 'comments' | 'published_coverages' | 'photos' | 'upcoming_events' | 'webp_saved_bytes', number>
  partners: { id: number; name: string; kind_label: string; bio: string | null; instagram: string | null; city: string | null; email: string | null; created_at: string; avatar: Photo | null }[]
  coverages: (Card & { subtitle: string | null; happened_on: string; photos_count: number; cover: Photo | null; credit: string | null; has_video: boolean; body: string | null })[]
  events: (Card & { starts_at: string; venue: string; flyer: Photo | null; price_text: string | null; ticket_url: string | null; description: string | null })[]
  removals: { id: number; reason_label: string; name: string; contact: string; message: string | null; created_at: string; photo: Photo | null; coverage: { slug: string; title: string } | null }[]
  comments: { id: number; body: string; status: string; reports: number; user: string | null; coverage: { slug: string; title: string } | null }[]
}

const box = 'rounded-xl bg-white p-4 ring-1 ring-black/5 dark:bg-neutral-900'
const btn = 'inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-xs font-semibold'
const dt = (iso: string) => new Date(iso).toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short' })

/** Painel → Eventos: parceiros, coberturas e eventos para aprovar, pedidos de remoção e comentários. */
export function EventosAdminPage() {
  const qc = useQueryClient()
  const site = ECOSYSTEM.eventos.url
  const q = useQuery({ queryKey: ['admin-eventos'], queryFn: () => api<{ data: Overview }>('/admin/eventos'), refetchInterval: 60_000 })
  const refresh = () => void qc.invalidateQueries({ queryKey: ['admin-eventos'] })
  const [notes, setNotes] = useState<Record<string, string>>({})
  const review = useMutation({ mutationFn: ({ type, id, decision, featured }: { type: string; id: number; decision: string; featured?: boolean }) => api(`/admin/eventos/${type}/${id}/decidir`, { method: 'POST', body: { decision, note: notes[`${type}${id}`] || null, featured } }), onSuccess: refresh })
  const removal = useMutation({ mutationFn: ({ id, decision }: { id: number; decision: string }) => api(`/admin/eventos/remocoes/${id}`, { method: 'POST', body: { decision } }), onSuccess: refresh })
  const comment = useMutation({ mutationFn: ({ id, status }: { id: number; status: string }) => api(`/admin/eventos/comentarios/${id}`, { method: 'POST', body: { status } }), onSuccess: refresh })
  const d = q.data?.data
  const note = (k: string) => <input value={notes[k] ?? ''} onChange={(e) => setNotes({ ...notes, [k]: e.target.value })} placeholder="Recado (opcional, aparece para quem enviou)" maxLength={300} className="min-w-0 flex-1 rounded-lg border border-neutral-300 px-2 py-1.5 text-xs dark:border-neutral-700 dark:bg-neutral-900" />
  const actions = (type: string, id: number, extra?: ReactNode) => (
    <div className="mt-2 flex flex-wrap items-center gap-1.5">
      {note(`${type}${id}`)}
      <button onClick={() => review.mutate({ type, id, decision: 'approve' })} className={`${btn} bg-green-700 text-white`}><Check size={14} /> Aprovar</button>
      {extra}
      <button onClick={() => review.mutate({ type, id, decision: 'reject' })} className={`${btn} border border-red-300 text-red-700`}><X size={14} /> Recusar</button>
    </div>
  )

  return (
    <div className="space-y-6">
      <PageHeader title="Eventos da Quebrada" subtitle="Coberturas de festas e agenda. Parceiros e repórteres passam por aqui; editores publicam direto pelo painel do site. Pedido de remoção tira a foto do ar na hora: aqui você confirma (apaga de vez) ou devolve." />
      {q.isLoading ? <Loading /> : q.isError ? <ErrorState error={q.error} /> : d && <>
        <div className="grid grid-cols-2 gap-3 md:grid-cols-4 xl:grid-cols-8">
          {([['Remoções', d.counts.removals, true], ['Coberturas p/ revisar', d.counts.coverages, true], ['Eventos p/ revisar', d.counts.events, true], ['Parceiros p/ aprovar', d.counts.partners, true], ['Comentários', d.counts.comments, true], ['Coberturas no ar', d.counts.published_coverages, false], ['Fotos no ar', d.counts.photos, false], ['Economia WebP', Math.round(d.counts.webp_saved_bytes / 1e6), false]] as [string, number, boolean][]).map(([l, v, alert], i) => (
            <div key={l} className={`rounded-xl p-3 ring-1 ring-black/5 ${alert && v > 0 ? 'bg-amber-50 dark:bg-amber-950' : 'bg-white dark:bg-neutral-900'}`}><p className="text-xs font-semibold text-neutral-500">{l}</p><p className="text-2xl font-black tabular-nums">{v.toLocaleString('pt-BR')}{i === 7 ? ' MB' : ''}</p></div>
          ))}
        </div>
        <a href={`${site}/painel`} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 text-sm font-semibold text-blue-700 hover:underline"><Camera size={14} /> Publicar cobertura ou evento (painel do site) <ExternalLink size={12} /></a>

        <section className={box}>
          <h2 className="mb-2 font-bold">Pedidos de remoção de foto ({d.removals.length})</h2>
          {!d.removals.length ? <p className="text-sm text-neutral-500">Nenhum pedido pendente.</p> : (
            <ul className="divide-y divide-neutral-100 dark:divide-neutral-800">{d.removals.map((r) => (
              <li key={r.id} className="flex flex-wrap items-start gap-3 py-3 text-sm">
                {r.photo?.thumb ? <a href={r.photo.large ?? r.photo.url ?? '#'} target="_blank" rel="noreferrer"><img src={r.photo.thumb} alt="Foto denunciada" className="h-20 w-20 rounded object-cover" /></a> : <span className="grid h-20 w-20 place-items-center rounded bg-neutral-100"><ImageOff size={18} /></span>}
                <div className="min-w-0 flex-1">
                  <p className="font-semibold">{r.reason_label}</p>
                  <p className="text-xs text-neutral-600 dark:text-neutral-400">{r.name} · {r.contact} · {dt(r.created_at)}</p>
                  {r.message && <p className="mt-1 text-neutral-700 dark:text-neutral-300">“{r.message}”</p>}
                  {r.coverage && <a href={`${site}/cobertura/${r.coverage.slug}`} target="_blank" rel="noreferrer" className="text-xs text-blue-700 hover:underline">{r.coverage.title}</a>}
                </div>
                <div className="flex gap-1.5">
                  <button onClick={() => removal.mutate({ id: r.id, decision: 'remove' })} className={`${btn} bg-red-700 text-white`}><Trash2 size={14} /> Apagar de vez</button>
                  <button onClick={() => { if (confirm('Devolver a foto ao ar? Use só se o pedido não procede (ex.: a pessoa não aparece).')) removal.mutate({ id: r.id, decision: 'restore' }) }} className={`${btn} border border-neutral-300`}><RotateCcw size={14} /> Devolver</button>
                </div>
              </li>
            ))}</ul>
          )}
        </section>

        <section className={box}>
          <h2 className="mb-2 font-bold">Coberturas para revisar ({d.coverages.length})</h2>
          {!d.coverages.length ? <p className="text-sm text-neutral-500">Nada na fila.</p> : (
            <ul className="divide-y divide-neutral-100 dark:divide-neutral-800">{d.coverages.map((c) => (
              <li key={c.id} className="py-3 text-sm">
                <div className="flex gap-3">
                  {c.cover?.thumb ? <img src={c.cover.thumb} alt="" className="h-16 w-24 rounded object-cover" /> : <span className="grid h-16 w-24 place-items-center rounded bg-neutral-100 dark:bg-neutral-800"><Camera size={18} /></span>}
                  <div className="min-w-0 flex-1">
                    <p className="font-semibold">{c.title}</p>
                    <p className="text-xs text-neutral-600 dark:text-neutral-400">{[c.happened_on, c.city, `${c.photos_count} fotos`, c.has_video && 'com vídeo', c.credit && `📷 ${c.credit}`].filter(Boolean).join(' · ')}</p>
                    {c.body && <p className="mt-1 line-clamp-2 text-neutral-600 dark:text-neutral-400">{c.body}</p>}
                    <a href={`${site}/painel/cobertura/${c.id}`} target="_blank" rel="noreferrer" className="mt-1 inline-flex items-center gap-1 text-xs font-semibold text-blue-700 hover:underline">Conferir as fotos antes de aprovar (painel do site, para editores) <ExternalLink size={11} /></a>
                  </div>
                </div>
                {actions('cobertura', c.id, <button onClick={() => review.mutate({ type: 'cobertura', id: c.id, decision: 'approve', featured: true })} className={`${btn} bg-yellow-400 text-neutral-900`}>Aprovar como destaque</button>)}
              </li>
            ))}</ul>
          )}
        </section>

        <section className={box}>
          <h2 className="mb-2 font-bold">Eventos para revisar ({d.events.length})</h2>
          {!d.events.length ? <p className="text-sm text-neutral-500">Nada na fila.</p> : (
            <ul className="divide-y divide-neutral-100 dark:divide-neutral-800">{d.events.map((e) => (
              <li key={e.id} className="py-3 text-sm">
                <div className="flex gap-3">
                  {e.flyer?.thumb ? <a href={e.flyer.large ?? '#'} target="_blank" rel="noreferrer"><img src={e.flyer.thumb} alt="Flyer" className="h-20 w-16 rounded object-cover" /></a> : <span className="grid h-20 w-16 place-items-center rounded bg-neutral-100 dark:bg-neutral-800">—</span>}
                  <div className="min-w-0 flex-1">
                    <p className="font-semibold">{e.title}</p>
                    <p className="text-xs text-neutral-600 dark:text-neutral-400">{dt(e.starts_at)} · {e.venue} · {e.city}{e.price_text ? ` · ${e.price_text}` : ''}{e.partner ? ` · ${e.partner.name}` : ''}</p>
                    {e.ticket_url && <a href={e.ticket_url} target="_blank" rel="noreferrer nofollow" className="text-xs text-blue-700 hover:underline">Ingresso: {new URL(e.ticket_url).host}</a>}
                    {e.description && <p className="mt-1 line-clamp-2 text-neutral-600 dark:text-neutral-400">{e.description}</p>}
                  </div>
                </div>
                {actions('evento', e.id)}
              </li>
            ))}</ul>
          )}
        </section>

        <section className={box}>
          <h2 className="mb-2 font-bold">Pedidos de parceria ({d.partners.length})</h2>
          {!d.partners.length ? <p className="text-sm text-neutral-500">Nenhum pedido.</p> : (
            <ul className="divide-y divide-neutral-100 dark:divide-neutral-800">{d.partners.map((p) => (
              <li key={p.id} className="py-3 text-sm">
                <p className="font-semibold">{p.name} <span className="font-normal text-neutral-500">· {p.kind_label}</span></p>
                <p className="text-xs text-neutral-600 dark:text-neutral-400">{[p.email, p.city, p.instagram && `@${p.instagram}`, dt(p.created_at)].filter(Boolean).join(' · ')}</p>
                {p.instagram && <a href={`https://instagram.com/${p.instagram}`} target="_blank" rel="noreferrer nofollow" className="text-xs text-blue-700 hover:underline">Ver o Instagram para conferir o trabalho</a>}
                {p.bio && <p className="mt-1 text-neutral-700 dark:text-neutral-300">{p.bio}</p>}
                {actions('parceiro', p.id)}
              </li>
            ))}</ul>
          )}
        </section>

        <section className={box}>
          <h2 className="mb-2 font-bold">Comentários denunciados ou ocultos ({d.comments.length})</h2>
          {!d.comments.length ? <p className="text-sm text-neutral-500">Nada por aqui.</p> : (
            <ul className="divide-y divide-neutral-100 dark:divide-neutral-800">{d.comments.map((c) => (
              <li key={c.id} className="flex flex-wrap items-center gap-3 py-2 text-sm">
                <div className="min-w-0 flex-1"><p>“{c.body}”</p><p className="text-xs text-neutral-500">{c.user} · {c.reports} denúncia(s) · {c.status === 'hidden' ? 'oculto' : 'visível'}{c.coverage ? ` · ${c.coverage.title}` : ''}</p></div>
                {c.status === 'visible' ? <button onClick={() => comment.mutate({ id: c.id, status: 'hidden' })} className={`${btn} border border-red-300 text-red-700`}><EyeOff size={14} /> Ocultar</button>
                  : <button onClick={() => comment.mutate({ id: c.id, status: 'visible' })} className={`${btn} border border-neutral-300`}><Eye size={14} /> Mostrar</button>}
              </li>
            ))}</ul>
          )}
        </section>
        {(review.error || removal.error || comment.error) && <p role="alert" className="text-sm text-red-700">{((review.error || removal.error || comment.error) as Error).message}</p>}
      </>}
    </div>
  )
}

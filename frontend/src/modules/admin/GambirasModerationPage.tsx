import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ExternalLink, ShieldAlert } from 'lucide-react'
import { api } from '@/services/api'
import { ErrorState, Loading, PageHeader } from '@/components/States'
import { ECOSYSTEM } from '@/ecosystem'

interface Q { id: number; title: string; url_path: string; deal_label: string; price_cents: number | null; description: string; review_reasons: string[] | null; photos: { id: number; thumb: string | null; url: string | null }[]; seller: { user_id: number; name: string; rating: number | null; deals_count: number; new_account: boolean } | null }
interface R { id: number; reason: string; details: string | null; created_at: string; gambira_listing_id: number | null; gambira_chat_id: number | null; listing_title: string | null; evidence: { from: string; kind: string; body: string | null; offer_cents: number | null; at: string }[] | null; reported: { user_id: number; name: string | null; banned: boolean; reports_total: number } | null }
const REASON: Record<string, string> = { scam: 'Golpe', prohibited: 'Proibido', wrong_category: 'Categoria / veículo / imóvel', offensive: 'Ofensivo', harassment: 'Assédio', other: 'Outro' }
const money = (c: number | null) => (c ? (c / 100).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' }) : '—')

/** Moderação do Gambiras: anúncios em análise (sinais de golpe/valor alto) e denúncias com o trecho do chat. */
export function GambirasModerationPage() {
  const qc = useQueryClient()
  const queue = useQuery({ queryKey: ['gmod-queue'], queryFn: () => api<{ data: Q[] }>('/admin/gambiras/queue') })
  const reports = useQuery({ queryKey: ['gmod-reports'], queryFn: () => api<{ data: R[] }>('/admin/gambiras/reports') })
  const [reason, setReason] = useState<Record<number, string>>({})
  const refresh = () => { void qc.invalidateQueries({ queryKey: ['gmod-queue'] }); void qc.invalidateQueries({ queryKey: ['gmod-reports'] }) }
  const decide = useMutation({ mutationFn: ({ id, action }: { id: number; action: string }) => api(`/admin/gambiras/listings/${id}/decide`, { method: 'POST', body: { action, reason: reason[id] } }), onSuccess: refresh })
  const resolve = useMutation({ mutationFn: (id: number) => api(`/admin/gambiras/reports/${id}/resolve`, { method: 'POST' }), onSuccess: refresh })
  const ban = useMutation({ mutationFn: ({ userId, banned }: { userId: number; banned: boolean }) => api(`/admin/gambiras/users/${userId}/ban`, { method: 'POST', body: { banned, reason: 'Violação das regras do Gambiras' } }), onSuccess: refresh })

  return (
    <div className="space-y-6">
      <PageHeader title="Gambiras: moderação" subtitle="Golpe e produto proibido primeiro. Cada decisão fica na auditoria." />
      {(decide.error || ban.error) && <p role="alert" className="rounded bg-red-50 p-2 text-sm text-red-800">{((decide.error || ban.error) as Error).message}</p>}
      <section>
        <h2 className="mb-2 text-lg font-bold">Em análise ({queue.data?.data.length ?? 0})</h2>
        {queue.isLoading ? <Loading /> : queue.error ? <ErrorState error={queue.error} /> : queue.data?.data.length === 0 ? <p className="surface p-4 text-neutral-500">Nada na fila.</p> : queue.data?.data.map((l) => (
          <article key={l.id} className="surface mb-3 space-y-2 p-4">
            <p className="flex flex-wrap items-center gap-2"><b>{l.title}</b><span className="text-sm">{l.deal_label} · {money(l.price_cents)}</span><a href={`${ECOSYSTEM.gambiras.url}${l.url_path}`} target="_blank" rel="noopener noreferrer" className="ml-auto text-sm underline"><ExternalLink size={14} className="inline" /> abrir</a></p>
            {l.review_reasons && <p className="text-sm text-amber-800">Motivos: {l.review_reasons.join('; ')}</p>}
            <div className="flex gap-2 overflow-x-auto">{l.photos.map((p) => p.thumb && <a key={p.id} href={p.url ?? '#'} target="_blank" rel="noopener noreferrer"><img src={p.thumb} alt="" className="h-20 w-20 shrink-0 rounded-lg object-cover" /></a>)}</div>
            <details><summary className="cursor-pointer text-sm font-semibold">Descrição</summary><p className="whitespace-pre-line text-sm">{l.description}</p></details>
            {l.seller && <p className="text-sm">Anunciante: <b>{l.seller.name}</b> · nota {l.seller.rating ?? '—'} · {l.seller.deals_count} negócios {l.seller.new_account && <span className="rounded bg-amber-100 px-1 text-xs">conta nova</span>}</p>}
            <div className="flex flex-wrap items-center gap-2">
              <button className="btn-primary min-h-10" onClick={() => decide.mutate({ id: l.id, action: 'approve' })}>Liberar</button>
              <input className="field max-w-sm" placeholder="Motivo (o anunciante vê)" value={reason[l.id] ?? ''} onChange={(e) => setReason({ ...reason, [l.id]: e.target.value })} />
              <button className="btn-danger min-h-10" disabled={!reason[l.id]} onClick={() => decide.mutate({ id: l.id, action: 'remove' })}>Tirar do ar</button>
              {l.seller && <button className="btn-ghost min-h-10 text-red-700" onClick={() => { if (confirm('Suspender a conta e tirar todos os anúncios?')) ban.mutate({ userId: l.seller!.user_id, banned: true }) }}>Suspender conta</button>}
            </div>
          </article>
        ))}
      </section>
      <section>
        <h2 className="mb-2 text-lg font-bold">Denúncias ({reports.data?.data.length ?? 0})</h2>
        {reports.data?.data.map((r) => (
          <article key={r.id} className="surface mb-3 space-y-2 p-4">
            <p className="flex flex-wrap items-center gap-2">{['scam', 'prohibited'].includes(r.reason) && <ShieldAlert size={16} className="text-red-600" />}<b>{REASON[r.reason] ?? r.reason}</b><span className="text-sm text-neutral-500">{r.listing_title} · {new Date(r.created_at).toLocaleString('pt-BR')}</span></p>
            {r.details && <p className="text-sm">“{r.details}”</p>}
            {r.reported && <p className="text-sm">Denunciado: <b>{r.reported.name}</b> · {r.reported.reports_total} denúncia(s) {r.reported.banned && <span className="rounded bg-red-100 px-1 text-xs text-red-800">suspenso</span>}</p>}
            {r.evidence && <ol className="max-h-64 space-y-1 overflow-y-auto rounded-xl bg-black/5 p-2 text-sm dark:bg-white/5">{r.evidence.map((m, i) => <li key={i} className={m.from === 'reported' ? 'text-red-800 dark:text-red-300' : m.from === 'system' ? 'text-xs italic text-neutral-500' : ''}><b>{m.from === 'reported' ? r.reported?.name : m.from === 'reporter' ? 'Quem denunciou' : 'Sistema'}:</b> {m.kind === 'offer' ? `proposta ${money(m.offer_cents)}` : m.kind === 'trade' ? 'proposta de gambira' : m.body}</li>)}</ol>}
            <div className="flex flex-wrap gap-2">
              {r.gambira_listing_id && <button className="btn-ghost min-h-10" onClick={() => { const why = prompt('Motivo para tirar o anúncio do ar:'); if (why) { setReason({ ...reason, [r.gambira_listing_id!]: why }); decide.mutate({ id: r.gambira_listing_id!, action: 'remove' }) } }}>Tirar anúncio do ar</button>}
              {r.reported && (r.reported.banned ? <button className="btn-ghost min-h-10" onClick={() => ban.mutate({ userId: r.reported!.user_id, banned: false })}>Reativar conta</button> : <button className="btn-danger min-h-10" onClick={() => { if (confirm('Suspender a conta?')) ban.mutate({ userId: r.reported!.user_id, banned: true }) }}>Suspender conta</button>)}
              <button className="btn-ghost min-h-10" onClick={() => resolve.mutate(r.id)}>Resolvida</button>
            </div>
          </article>
        ))}
      </section>
    </div>
  )
}

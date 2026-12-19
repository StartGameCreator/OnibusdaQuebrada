import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { BadgeCheck, ExternalLink, Star } from 'lucide-react'
import { api } from '@/services/api'
import { ErrorState, Loading, PageHeader } from '@/components/States'
import { ECOSYSTEM } from '@/ecosystem'

interface Photo { id: number; status: string; thumb: string | null; url: string | null }
interface Listing {
  id: number; title: string; status: string; purpose: 'sale' | 'rent'; type_label: string; price_cents: number; condo_fee_cents: number | null; area_m2: number | null
  bedrooms: number; bathrooms: number; parking: number; neighborhood: string | null; municipality: string | null; description: string; address: string
  photos: Photo[]; url_path: string; reports: number; submitted_at: string | null; featured_until: string | null
  advertiser: { user_id: number; name: string; kind: string; creci: string | null; creci_verified: boolean; suspended: boolean } | null
}
const KIND: Record<string, string> = { owner: 'Proprietário', broker: 'Corretor', agency: 'Imobiliária' }
const money = (c: number) => (c / 100).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL', maximumFractionDigits: 0 })

/** Moderação do Imóveis da Quebrada: confere anúncios antes de irem ao ar, destaques, CRECI e denúncias. */
export function RealEstateModerationPage() {
  const qc = useQueryClient()
  const [status, setStatus] = useState('pending')
  const q = useQuery({ queryKey: ['imoveis-mod', status], queryFn: () => api<{ data: Listing[] }>(`/admin/imoveis/listings?status=${status}`) })
  const reports = useQuery({ queryKey: ['imoveis-reports'], queryFn: () => api<{ data: { id: number; property_id: number; title: string; reason: string; details: string | null; created_at: string }[] }>('/admin/imoveis/reports') })
  const [reason, setReason] = useState<Record<number, string>>({})
  const refresh = () => { void qc.invalidateQueries({ queryKey: ['imoveis-mod'] }); void qc.invalidateQueries({ queryKey: ['imoveis-reports'] }) }
  const decide = useMutation({ mutationFn: ({ id, action, days }: { id: number; action: string; days?: number }) => api(`/admin/imoveis/listings/${id}/decide`, { method: 'POST', body: { action, reason: reason[id], days } }), onSuccess: refresh })
  const adv = useMutation({ mutationFn: ({ userId, body }: { userId: number; body: Record<string, boolean> }) => api(`/admin/imoveis/advertisers/${userId}`, { method: 'PATCH', body }), onSuccess: refresh })
  const resolve = useMutation({ mutationFn: (id: number) => api(`/admin/imoveis/reports/${id}/resolve`, { method: 'POST' }), onSuccess: refresh })

  return (
    <div className="space-y-4">
      <PageHeader title="Imóveis: moderação" subtitle="Confira fotos, preço, endereço e anunciante antes de liberar. Cada decisão fica na auditoria." />
      <div className="flex flex-wrap gap-2">{[['pending', 'Aguardando'], ['published', 'No ar'], ['rejected', 'Recusados'], ['paused', 'Pausados'], ['expired', 'Expirados'], ['closed', 'Encerrados']].map(([v, l]) => <button key={v} onClick={() => setStatus(v)} className={`chip ${status === v ? 'chip-active' : ''}`}>{l}</button>)}</div>
      {(decide.error || adv.error) && <p role="alert" className="rounded bg-red-50 p-2 text-sm text-red-800">{((decide.error || adv.error) as Error).message}</p>}

      {(reports.data?.data.length ?? 0) > 0 && (
        <section className="surface p-4">
          <h2 className="mb-2 font-bold">Denúncias abertas ({reports.data!.data.length})</h2>
          <ul className="divide-y divide-black/5 text-sm dark:divide-white/10">
            {reports.data!.data.map((r) => (
              <li key={r.id} className="flex flex-wrap items-center gap-2 py-2">
                <b>{r.reason}</b><span className="min-w-0 flex-1 truncate">{r.title} (#{r.property_id}){r.details && ` — “${r.details}”`}</span>
                <a className="underline" href={`${ECOSYSTEM.imoveis.url}/imovel/x-${r.property_id}`} target="_blank" rel="noopener noreferrer">Abrir</a>
                <button className="btn-ghost min-h-9 px-2 text-sm" onClick={() => resolve.mutate(r.id)}>Resolvida</button>
              </li>
            ))}
          </ul>
        </section>
      )}

      {q.isLoading ? <Loading /> : q.error ? <ErrorState error={q.error} /> : (q.data?.data.length ?? 0) === 0 ? <p className="surface p-6 text-center text-neutral-500">Nada aqui.</p> : q.data?.data.map((p) => (
        <article key={p.id} className="surface space-y-3 p-4">
          <header className="flex flex-wrap items-start gap-2">
            <div className="min-w-0 flex-1">
              <h2 className="font-bold">{p.title} <span className="text-sm font-normal text-neutral-500">#{p.id}</span></h2>
              <p className="text-sm">{p.type_label} · {p.purpose === 'rent' ? 'Aluguel' : 'Venda'} <b>{money(p.price_cents)}{p.purpose === 'rent' ? '/mês' : ''}</b>{p.condo_fee_cents ? ` + cond. ${money(p.condo_fee_cents)}` : ''} · {p.area_m2 ?? '?'} m² · {p.bedrooms} qts · {p.bathrooms} ban · {p.parking} vagas</p>
              <p className="text-sm text-neutral-500">{p.address || p.neighborhood} · {p.municipality}{p.reports > 0 && <span className="ml-2 rounded bg-red-100 px-1 text-red-800">{p.reports} denúncia(s)</span>}</p>
            </div>
            {p.status === 'published' && <a href={`${ECOSYSTEM.imoveis.url}${p.url_path}`} target="_blank" rel="noopener noreferrer" className="btn-ghost min-h-9 px-2 text-sm"><ExternalLink size={16} /> Ver no site</a>}
          </header>
          <div className="flex gap-2 overflow-x-auto">{p.photos.map((ph) => ph.thumb ? <a key={ph.id} href={ph.url ?? '#'} target="_blank" rel="noopener noreferrer"><img src={ph.thumb} alt="" className="h-24 w-32 shrink-0 rounded-lg object-cover" /></a> : <span key={ph.id} className="grid h-24 w-32 shrink-0 place-items-center rounded-lg bg-black/5 text-xs">{ph.status}</span>)}</div>
          <details><summary className="cursor-pointer text-sm font-semibold">Descrição</summary><p className="mt-1 whitespace-pre-line text-sm">{p.description}</p></details>
          {p.advertiser && (
            <p className="flex flex-wrap items-center gap-2 text-sm">
              Anunciante: <b>{p.advertiser.name}</b> · {KIND[p.advertiser.kind]}
              {p.advertiser.creci && <>· CRECI {p.advertiser.creci} {p.advertiser.creci_verified
                ? <span className="inline-flex items-center gap-0.5 text-green-700"><BadgeCheck size={14} /> conferido</span>
                : <button className="underline" onClick={() => adv.mutate({ userId: p.advertiser!.user_id, body: { verify_creci: true } })}>marcar como conferido</button>}</>}
              {p.advertiser.suspended ? <button className="underline" onClick={() => adv.mutate({ userId: p.advertiser!.user_id, body: { suspend: false } })}>reativar anunciante</button>
                : <button className="text-red-700 underline" onClick={() => { if (confirm('Suspender o anunciante e pausar todos os anúncios dele?')) adv.mutate({ userId: p.advertiser!.user_id, body: { suspend: true } }) }}>suspender anunciante</button>}
            </p>
          )}
          <div className="flex flex-wrap items-center gap-2">
            {p.status === 'pending' && <>
              <button className="btn-primary min-h-10" onClick={() => decide.mutate({ id: p.id, action: 'approve' })}>Aprovar</button>
              <input className="field max-w-sm" placeholder="Motivo da recusa (aparece para o anunciante)" value={reason[p.id] ?? ''} onChange={(e) => setReason({ ...reason, [p.id]: e.target.value })} />
              <button className="btn-danger min-h-10" disabled={!reason[p.id]} onClick={() => decide.mutate({ id: p.id, action: 'reject' })}>Recusar</button>
            </>}
            {p.status === 'published' && <>
              {[7, 15, 30].map((d) => <button key={d} className="btn-ghost min-h-10" onClick={() => decide.mutate({ id: p.id, action: 'feature', days: d })}><Star size={16} /> Destaque {d} dias</button>)}
              {p.featured_until && <button className="btn-ghost min-h-10" onClick={() => decide.mutate({ id: p.id, action: 'feature', days: 0 })}>Tirar destaque (até {new Date(p.featured_until).toLocaleDateString('pt-BR')})</button>}
              <input className="field max-w-xs" placeholder="Motivo para tirar do ar" value={reason[p.id] ?? ''} onChange={(e) => setReason({ ...reason, [p.id]: e.target.value })} />
              <button className="btn-danger min-h-10" disabled={!reason[p.id]} onClick={() => decide.mutate({ id: p.id, action: 'reject' })}>Tirar do ar</button>
            </>}
          </div>
        </article>
      ))}
    </div>
  )
}

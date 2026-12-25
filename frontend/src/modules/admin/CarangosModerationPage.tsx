import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { BadgeCheck, ExternalLink, ShieldAlert } from 'lucide-react'
import { api } from '@/services/api'
import { ErrorState, Loading, PageHeader } from '@/components/States'
import { ECOSYSTEM } from '@/ecosystem'

interface Adv { user_id: number; name: string; kind: string; kind_label: string; verified: boolean; cnpj: string | null; new_account: boolean; suspended: boolean; city: string | null; address_full?: string | null }
interface Q {
  id: number; title: string; url_path: string; price_cents: number; year_manufacture: number; year_model: number; km: number; description: string; review_reasons: string[]; history: string[]
  plate_final: number | null; plate_repeated: number; median_cents: number | null; reports: number; photos: { id: number; thumb: string | null; url: string | null }[]; advertiser: Adv | null; featured_until: string | null
}
interface Ev { id: number; title: string; url_path: string; kind_label: string; summary: string; body: string; starts_at: string; venue: string; address: string | null; municipality: string | null; organizer: string; organizer_url: string | null; status: string; reports: number; photos: { id: number; thumb: string | null; url: string | null }[]; featured_until: string | null }
interface ER { id: number; car_event_id: number; reason: string; details: string | null; created_at: string; title: string | null }
const EREASON: Record<string, string> = { fake: 'Falso / golpe', wrong_info: 'Data ou local errado', cancelled: 'Foi cancelado', illegal: 'Racha / ilegal', offensive: 'Ofensivo', other: 'Outro' }
interface R { id: number; car_listing_id: number; reason: string; details: string | null; created_at: string; title: string | null }
const REASON: Record<string, string> = { scam: 'Golpe / falso', wrong_info: 'Informação errada', hidden_history: 'Escondeu histórico', sold: 'Já vendido', duplicate: 'Repetido', offensive: 'Ofensivo', other: 'Outro' }
const money = (c: number | null) => (c ? (c / 100).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL', maximumFractionDigits: 0 }) : '—')
const cnpj = (c: string | null) => (c ? c.replace(/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})$/, '$1.$2.$3/$4-$5') : '—')

/** Moderação do Carangos: fila de análise, conferência de CNPJ das revendas, destaque e denúncias. */
export function CarangosModerationPage() {
  const qc = useQueryClient()
  const [status, setStatus] = useState('review')
  const queue = useQuery({ queryKey: ['cmod-queue', status], queryFn: () => api<{ data: Q[] }>(`/admin/carangos/queue?status=${status}`) })
  const dealers = useQuery({ queryKey: ['cmod-dealers'], queryFn: () => api<{ data: Adv[] }>('/admin/carangos/dealers') })
  const reports = useQuery({ queryKey: ['cmod-reports'], queryFn: () => api<{ data: R[] }>('/admin/carangos/reports') })
  const [reason, setReason] = useState<Record<number, string>>({})
  const [days, setDays] = useState<Record<number, string>>({})
  const refresh = () => { for (const k of ['cmod-queue', 'cmod-dealers', 'cmod-reports']) void qc.invalidateQueries({ queryKey: [k] }) }
  const decide = useMutation({ mutationFn: ({ id, action }: { id: number; action: string }) => api(`/admin/carangos/listings/${id}/decide`, { method: 'POST', body: { action, reason: reason[id], days: days[id] ? Number(days[id]) : 0 } }), onSuccess: refresh })
  const adv = useMutation({ mutationFn: ({ userId, body }: { userId: number; body: Record<string, unknown> }) => api(`/admin/carangos/advertisers/${userId}`, { method: 'PATCH', body }), onSuccess: refresh })
  const resolve = useMutation({ mutationFn: (id: number) => api(`/admin/carangos/reports/${id}/resolve`, { method: 'POST' }), onSuccess: refresh })
  const [evStatus, setEvStatus] = useState('pending')
  const events = useQuery({ queryKey: ['cmod-events', evStatus], queryFn: () => api<{ data: Ev[] }>(`/admin/carangos/events?status=${evStatus}`) })
  const evReports = useQuery({ queryKey: ['cmod-ereports'], queryFn: () => api<{ data: ER[] }>('/admin/carangos/event-reports') })
  const decideEv = useMutation({ mutationFn: ({ id, action }: { id: number; action: string }) => api(`/admin/carangos/events/${id}/decide`, { method: 'POST', body: { action, reason: reason[-id], days: days[-id] ? Number(days[-id]) : 0 } }), onSuccess: () => { void qc.invalidateQueries({ queryKey: ['cmod-events'] }) } })
  const resolveEv = useMutation({ mutationFn: (id: number) => api(`/admin/carangos/event-reports/${id}/resolve`, { method: 'POST' }), onSuccess: () => void qc.invalidateQueries({ queryKey: ['cmod-ereports'] }) })
  const err = (decide.error || adv.error || decideEv.error) as Error | null

  return (
    <div className="space-y-6">
      <PageHeader title="Carangos: moderação" subtitle="Primeiro anúncio, sinais de golpe, preço fora da curva e placa repetida caem aqui. Cada decisão fica na auditoria." />
      {err && <p role="alert" className="rounded bg-red-50 p-2 text-sm text-red-800">{err.message}</p>}

      <section>
        <h2 className="mb-2 text-lg font-bold">Revendas aguardando CNPJ ({dealers.data?.data.length ?? 0})</h2>
        {dealers.data?.data.length === 0 && <p className="surface p-4 text-neutral-500">Nenhuma.</p>}
        {dealers.data?.data.map((d) => (
          <article key={d.user_id} className="surface mb-2 flex flex-wrap items-center gap-3 p-4">
            <span className="mr-auto"><b>{d.name}</b> · CNPJ {cnpj(d.cnpj)} · {d.city ?? '—'}{d.address_full && ` · ${d.address_full}`}</span>
            <span className="text-xs text-neutral-500">Confira o CNPJ na Receita Federal (situação ativa, atividade de comércio de veículos, nome compatível) antes de liberar.</span>
            <button className="btn-primary min-h-10" onClick={() => adv.mutate({ userId: d.user_id, body: { verify_cnpj: true } })}><BadgeCheck size={16} /> CNPJ conferido</button>
          </article>
        ))}
      </section>

      <section>
        <div className="mb-2 flex flex-wrap items-center gap-2"><h2 className="mr-auto text-lg font-bold">Anúncios</h2>{[['review', 'Em análise'], ['published', 'No ar'], ['rejected', 'Recusados'], ['paused', 'Pausados']].map(([k, v]) => <button key={k} onClick={() => setStatus(k)} aria-pressed={status === k} className={`chip ${status === k ? 'chip-active' : ''}`}>{v}</button>)}</div>
        {queue.isLoading ? <Loading /> : queue.error ? <ErrorState error={queue.error} /> : queue.data?.data.length === 0 ? <p className="surface p-4 text-neutral-500">Nada aqui.</p> : queue.data?.data.map((l) => (
          <article key={l.id} className="surface mb-3 space-y-2 p-4">
            <p className="flex flex-wrap items-center gap-2"><b>{l.title}</b><span className="text-sm">{money(l.price_cents)} · {l.year_manufacture}/{l.year_model} · {l.km.toLocaleString('pt-BR')} km</span>{status === 'published' && <a href={`${ECOSYSTEM.carangos.url}${l.url_path}`} target="_blank" rel="noopener noreferrer" className="ml-auto text-sm underline"><ExternalLink size={14} className="inline" /> abrir</a>}</p>
            {l.review_reasons.length > 0 && <p className="text-sm text-amber-800">Motivos: {l.review_reasons.join('; ')}</p>}
            <p className="flex flex-wrap gap-3 text-sm">
              <span>Mediana de anúncios parecidos no portal: <b>{money(l.median_cents)}</b>{l.median_cents && ` (${Math.round((l.price_cents / l.median_cents) * 100)}%)`}</span>
              <span>Final da placa: {l.plate_final ?? '—'}</span>
              {l.plate_repeated > 0 && <span className="flex items-center gap-1 font-bold text-red-700"><ShieldAlert size={14} /> Placa em {l.plate_repeated} outro(s) anúncio(s)</span>}
              {l.reports > 0 && <span className="font-bold text-red-700">{l.reports} denúncia(s)</span>}
              {l.history.length > 0 && <span>Histórico: {l.history.join(', ')}</span>}
            </p>
            <div className="flex gap-2 overflow-x-auto">{l.photos.map((p) => p.thumb && <a key={p.id} href={p.url ?? '#'} target="_blank" rel="noopener noreferrer"><img src={p.thumb} alt="" className="h-20 w-28 shrink-0 rounded-lg object-cover" /></a>)}</div>
            <details><summary className="cursor-pointer text-sm font-semibold">Descrição</summary><p className="whitespace-pre-line text-sm">{l.description}</p></details>
            {l.advertiser && <p className="text-sm">Anunciante: <b>{l.advertiser.name}</b> · {l.advertiser.verified ? 'revenda conferida' : l.advertiser.kind_label}{l.advertiser.new_account && <span className="ml-1 rounded bg-amber-100 px-1 text-xs">conta nova</span>}{l.advertiser.suspended && <span className="ml-1 rounded bg-red-100 px-1 text-xs text-red-800">suspenso</span>}</p>}
            <div className="flex flex-wrap items-center gap-2">
              {l.id && status !== 'published' && <button className="btn-primary min-h-10" onClick={() => decide.mutate({ id: l.id, action: 'approve' })}>Liberar</button>}
              <input className="field max-w-sm" placeholder="Motivo (o anunciante vê)" value={reason[l.id] ?? ''} onChange={(e) => setReason({ ...reason, [l.id]: e.target.value })} />
              <button className="btn-danger min-h-10" disabled={!reason[l.id]} onClick={() => decide.mutate({ id: l.id, action: 'reject' })}>Recusar</button>
              {status === 'published' && <><input className="field w-24" inputMode="numeric" placeholder="dias" aria-label="Dias de destaque" value={days[l.id] ?? ''} onChange={(e) => setDays({ ...days, [l.id]: e.target.value.replace(/\D/g, '') })} /><button className="btn-ghost min-h-10" onClick={() => decide.mutate({ id: l.id, action: 'feature' })}>{days[l.id] && days[l.id] !== '0' ? 'Destacar' : 'Tirar destaque'}</button></>}
              {l.advertiser && !l.advertiser.suspended && <button className="btn-ghost min-h-10 text-red-700" onClick={() => { const why = prompt('Motivo da suspensão (todos os anúncios saem do ar):'); if (why) adv.mutate({ userId: l.advertiser!.user_id, body: { suspend: true, reason: why } }) }}>Suspender anunciante</button>}
            </div>
          </article>
        ))}
      </section>

      <section>
        <h2 className="mb-2 text-lg font-bold">Denúncias ({reports.data?.data.length ?? 0})</h2>
        {reports.data?.data.map((r) => (
          <article key={r.id} className="surface mb-2 flex flex-wrap items-center gap-2 p-4">
            {['scam', 'hidden_history'].includes(r.reason) && <ShieldAlert size={16} className="text-red-600" />}<b>{REASON[r.reason] ?? r.reason}</b>
            <span className="text-sm text-neutral-500">{r.title} · {new Date(r.created_at).toLocaleString('pt-BR')}</span>
            {r.details && <span className="w-full text-sm">“{r.details}”</span>}
            <a href={`${ECOSYSTEM.carangos.url}/veiculo/x-${r.car_listing_id}`} target="_blank" rel="noopener noreferrer" className="text-sm underline">abrir anúncio</a>
            <button className="btn-ghost ml-auto min-h-10" onClick={() => resolve.mutate(r.id)}>Resolvida</button>
          </article>
        ))}
      </section>

      <section>
        <div className="mb-2 flex flex-wrap items-center gap-2"><h2 className="mr-auto text-lg font-bold">Agenda dos Antigos</h2>{[['pending', 'Em análise'], ['published', 'Publicados'], ['rejected', 'Recusados'], ['cancelled', 'Cancelados']].map(([k, v]) => <button key={k} onClick={() => setEvStatus(k)} aria-pressed={evStatus === k} className={`chip ${evStatus === k ? 'chip-active' : ''}`}>{v}</button>)}</div>
        <p className="mb-2 text-sm text-neutral-500">Confira no perfil oficial do organizador se o evento existe e se não é racha ou manobra em via pública.</p>
        {events.isLoading ? <Loading /> : events.data?.data.length === 0 ? <p className="surface p-4 text-neutral-500">Nada aqui.</p> : events.data?.data.map((e) => (
          <article key={e.id} className="surface mb-3 space-y-2 p-4">
            <p className="flex flex-wrap items-center gap-2"><b>{e.title}</b><span className="text-sm">{e.kind_label} · {new Date(e.starts_at).toLocaleString('pt-BR', { timeZone: 'America/Sao_Paulo' })} · {e.venue}{e.address && `, ${e.address}`} · {e.municipality}</span><a href={`${ECOSYSTEM.carangos.url}${e.url_path}`} target="_blank" rel="noopener noreferrer" className="ml-auto text-sm underline"><ExternalLink size={14} className="inline" /> abrir</a></p>
            <p className="text-sm">Organizador: <b>{e.organizer}</b>{e.organizer_url && <> · <a href={e.organizer_url} target="_blank" rel="noopener noreferrer nofollow" className="underline">perfil oficial</a></>}{e.reports > 0 && <span className="ml-2 font-bold text-red-700">{e.reports} denúncia(s)</span>}</p>
            <p className="text-sm">{e.summary}</p>
            <div className="flex gap-2 overflow-x-auto">{e.photos.map((p) => p.thumb && <a key={p.id} href={p.url ?? '#'} target="_blank" rel="noopener noreferrer"><img src={p.thumb} alt="" className="h-20 w-20 shrink-0 rounded-lg object-cover" /></a>)}</div>
            <details><summary className="cursor-pointer text-sm font-semibold">Detalhes</summary><p className="whitespace-pre-line text-sm">{e.body}</p></details>
            <div className="flex flex-wrap items-center gap-2">
              {evStatus !== 'published' && evStatus !== 'cancelled' && <button className="btn-primary min-h-10" onClick={() => decideEv.mutate({ id: e.id, action: 'approve' })}>Publicar</button>}
              <input className="field max-w-sm" placeholder="Motivo (o organizador vê)" value={reason[-e.id] ?? ''} onChange={(x) => setReason({ ...reason, [-e.id]: x.target.value })} />
              <button className="btn-danger min-h-10" disabled={!reason[-e.id]} onClick={() => decideEv.mutate({ id: e.id, action: 'reject' })}>Recusar</button>
              {evStatus === 'published' && <><input className="field w-24" inputMode="numeric" placeholder="dias" aria-label="Dias de destaque" value={days[-e.id] ?? ''} onChange={(x) => setDays({ ...days, [-e.id]: x.target.value.replace(/\D/g, '') })} /><button className="btn-ghost min-h-10" onClick={() => decideEv.mutate({ id: e.id, action: 'feature' })}>{days[-e.id] && days[-e.id] !== '0' ? 'Destacar' : 'Tirar destaque'}</button></>}
            </div>
          </article>
        ))}
        {(evReports.data?.data.length ?? 0) > 0 && <h3 className="mb-2 mt-4 font-bold">Denúncias de eventos</h3>}
        {evReports.data?.data.map((r) => (
          <article key={r.id} className="surface mb-2 flex flex-wrap items-center gap-2 p-4">
            {['fake', 'illegal'].includes(r.reason) && <ShieldAlert size={16} className="text-red-600" />}<b>{EREASON[r.reason] ?? r.reason}</b><span className="text-sm text-neutral-500">{r.title} · {new Date(r.created_at).toLocaleString('pt-BR')}</span>
            {r.details && <span className="w-full text-sm">“{r.details}”</span>}
            <a href={`${ECOSYSTEM.carangos.url}/antigos/evento/e-${r.car_event_id}`} target="_blank" rel="noopener noreferrer" className="text-sm underline">abrir evento</a>
            <button className="btn-ghost ml-auto min-h-10" onClick={() => resolveEv.mutate(r.id)}>Resolvida</button>
          </article>
        ))}
      </section>
    </div>
  )
}

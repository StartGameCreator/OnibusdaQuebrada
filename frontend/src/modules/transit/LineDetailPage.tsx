import { useState } from 'react'
import { Link, useParams } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { AlertTriangle, ArrowLeft, MapPinned } from 'lucide-react'
import { api } from '@/services/api'
import { DemoBadge, ProvenanceNote } from '@/components/Badges'
import { Empty, ErrorState, Loading } from '@/components/States'
import type { LineDetail } from '@/types/api'
import { StopsList } from './StopsList'
import { FavoriteButton } from '@/modules/favorites/FavoriteButton'
import { AdSlot } from '@/modules/advertising/AdSlot'

export function LineDetailPage() {
  const { id } = useParams()
  const [variantId, setVariantId] = useState<number | null>(null)
  const q = useQuery({ queryKey: ['line', id], queryFn: () => api<{ data: LineDetail }>(`/lines/${id}`) })

  if (q.isLoading) return <Loading />
  if (q.error || !q.data) return <ErrorState error={q.error} />

  const line = q.data.data
  const variant = line.variants.find((v) => v.id === variantId) ?? line.variants[0]

  return (
    <article className="pb-6">
      <div className="bg-ink px-4 pb-5 pt-4 text-paper">
        <Link to="/linhas" className="btn-ghost -ml-3 min-h-10 px-3 text-paper" aria-label="Voltar">
          <ArrowLeft size={20} />
        </Link>
        <div className="mt-1 flex items-center gap-2">
          <span className="rounded-lg bg-brand px-2.5 py-1 text-lg font-extrabold text-ink">{line.code}</span>
          {line.is_demo && <DemoBadge />}
          <FavoriteButton type="line" refId={line.id} className="ml-auto text-paper" />
        </div>
        <h1 className="mt-2 text-xl font-bold">{line.name}</h1>
        <p className="text-sm text-neutral-300">{[line.company, line.municipality].filter(Boolean).join(' · ')}</p>
      </div>

      <div className="space-y-4 p-4">
        {line.notice && (
          <p role="note" className="flex gap-2 rounded-xl bg-alert/10 p-3 text-sm text-alert">
            <AlertTriangle size={18} className="shrink-0" /> {line.notice}
          </p>
        )}

        {line.variants.length > 1 && (
          <div role="tablist" aria-label="Sentido" className="grid grid-cols-2 gap-1 rounded-xl bg-black/5 p-1 dark:bg-white/10">
            {line.variants.map((v) => (
              <button
                key={v.id}
                role="tab"
                aria-selected={variant?.id === v.id}
                onClick={() => setVariantId(v.id)}
                className={`min-h-11 rounded-lg px-2 text-sm font-semibold ${variant?.id === v.id ? 'bg-white shadow dark:bg-neutral-800' : ''}`}
              >
                {v.direction_label}: {v.destination}
              </button>
            ))}
          </div>
        )}

        <Link to={`/mapa?linha=${line.id}`} className="btn-primary w-full">
          <MapPinned size={18} /> Ver trajeto e ônibus no mapa
        </Link>

        {variant && (
          <section className="surface p-4">
            <h2 className="font-bold">{variant.origin} → {variant.destination}</h2>
            {variant.itinerary_text && <p className="mt-2 whitespace-pre-line text-sm text-neutral-600 dark:text-neutral-300">{variant.itinerary_text}</p>}

            {variant.next_departures.length > 0 && (
              <div className="mt-3 rounded-xl bg-brand/20 p-3">
                <p className="text-xs font-semibold">Próximas partidas hoje{variant.schedules.some((s) => s.validation_status === 'pending') && ' (aguardando validação)'}</p>
                <p className="mt-1 text-lg font-extrabold tabular-nums">{variant.next_departures.join(' · ')}</p>
              </div>
            )}

            <StopsList stops={variant.stops} lineId={line.id} />
            <AdSlot placement="line_context" lineId={line.id} className="mt-3" />

            {variant.schedules.length === 0 ? (
              <Empty title="Horários ainda não cadastrados" />
            ) : (
              variant.schedules.map((s) => (
                <div key={s.calendar} className="mt-4">
                  <h3 className="text-sm font-semibold">
                    {s.calendar}
                    {s.validation_status === 'pending' && <span className="ml-2 text-xs font-normal text-delayed">(aguardando validação)</span>}
                  </h3>
                  <ul className="mt-2 flex flex-wrap gap-1.5">
                    {s.departures.map((t) => (
                      <li key={t} className="rounded-lg bg-mist px-2 py-1 text-sm tabular-nums dark:bg-neutral-700">{t}</li>
                    ))}
                  </ul>
                </div>
              ))
            )}
          </section>
        )}

        {(line.fare_info || line.accessibility_info) && (
          <section className="surface space-y-2 p-4 text-sm">
            {line.fare_info && <p><strong>Tarifa:</strong> {line.fare_info}</p>}
            {line.accessibility_info && <p><strong>Acessibilidade:</strong> {line.accessibility_info}</p>}
          </section>
        )}

        <ProvenanceNote p={line.provenance} />
        <p className="text-xs text-neutral-500">Horários são programados pela fonte indicada e podem sofrer alterações.</p>
      </div>
    </article>
  )
}

import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { api } from '@/services/api'
import { DemoBadge } from '@/components/Badges'
import { Empty, ErrorState, Loading } from '@/components/States'
import { useOccurrenceStream } from '@/modules/occurrences/useOccurrenceStream'
import type { Occurrence } from '@/types/api'

type Row = Occurrence & { reporter: string | null; company: string | null; dismissals: number; photos?: string[] }

/** Moderação: oficializar, descartar ou marcar como resolvida. */
export function OccurrencesAdminPage() {
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['admin', 'occurrences'], queryFn: () => api<{ data: Row[] }>('/admin/occurrences'), refetchInterval: 30_000 })
  useOccurrenceStream([['admin', 'occurrences']])

  const moderate = useMutation({
    mutationFn: ({ id, status }: { id: string; status: string }) => api(`/admin/occurrences/${id}`, { method: 'PATCH', body: { status } }),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['admin', 'occurrences'] }),
  })

  return (
    <div className="space-y-4">
      <h1 className="text-2xl font-extrabold">Ocorrências ativas</h1>
      {q.isLoading && <Loading />}
      {q.error && <ErrorState error={q.error} />}
      {moderate.error && <p role="alert" className="text-sm text-alert">{(moderate.error as Error).message}</p>}
      {q.data?.data.length === 0 && <Empty title="Nenhuma ocorrência ativa" />}
      <ul className="space-y-2">
        {q.data?.data.map((o) => (
          <li key={o.id} className="surface flex flex-wrap items-center justify-between gap-3 p-3">
            <div className="text-sm">
              <p className="font-semibold">{o.category_label} {o.is_demo && <DemoBadge />}</p>
              <p className="text-xs text-neutral-500">
                {o.source_label} · {o.confirmations} confirmação(ões), {o.dismissals} descarte(s) · relatado por {o.reporter ?? '—'}
                {o.company && ` (${o.company})`} · {new Date(o.created_at).toLocaleString('pt-BR')}
              </p>
              {o.description && <p className="mt-1">{o.description}</p>}
              {!!o.photos?.length && <div className="mt-1 flex gap-1">{o.photos.map((u) => <a key={u} href={u} target="_blank" rel="noopener noreferrer"><img src={u} alt="Foto da ocorrência" className="size-16 rounded-lg object-cover" /></a>)}</div>}
              <a className="text-xs underline" href={`https://www.openstreetmap.org/?mlat=${o.lat}&mlon=${o.lng}#map=17/${o.lat}/${o.lng}`} target="_blank" rel="noopener noreferrer">Ver no mapa</a>
            </div>
            <div className="flex gap-1">
              {!o.is_official && <button className="btn min-h-9 bg-alert px-3 text-sm text-white" onClick={() => moderate.mutate({ id: o.id, status: 'official' })}>Oficializar</button>}
              <button className="btn min-h-9 bg-live px-3 text-sm text-white" onClick={() => moderate.mutate({ id: o.id, status: 'resolved' })}>Resolvida</button>
              <button className="btn-ghost min-h-9 px-3 text-sm" onClick={() => moderate.mutate({ id: o.id, status: 'dismissed' })}>Descartar</button>
            </div>
          </li>
        ))}
      </ul>
    </div>
  )
}

import { useDeferredValue, useState } from 'react'
import { Link } from 'react-router'
import { useInfiniteQuery, useQuery } from '@tanstack/react-query'
import { ChevronRight, Search } from 'lucide-react'
import { api } from '@/services/api'
import { DemoBadge } from '@/components/Badges'
import { Empty, ErrorState, Loading, PageHeader } from '@/components/States'
import type { LineSummary, Municipality } from '@/types/api'
import { AdSlot } from '@/modules/advertising/AdSlot'

interface LinesResponse { data: LineSummary[]; meta: { total: number; current_page: number; last_page: number } }

export function LinesPage() {
  const [q, setQ] = useState('')
  const [municipality, setMunicipality] = useState('')
  const term = useDeferredValue(q.trim())

  const municipalities = useQuery({
    queryKey: ['municipalities'],
    queryFn: () => api<{ data: Municipality[] }>('/municipalities'),
    staleTime: 24 * 3600_000,
  })

  const lines = useInfiniteQuery({
    queryKey: ['lines', term, municipality],
    initialPageParam: 1,
    getNextPageParam: (last: LinesResponse) => (last.meta.current_page < last.meta.last_page ? last.meta.current_page + 1 : undefined),
    queryFn: ({ pageParam }) => {
      const p = new URLSearchParams({ page: String(pageParam) })
      if (term) p.set('q', term)
      if (municipality) p.set('municipality_id', municipality)
      return api<LinesResponse>(`/lines?${p}`)
    },
  })

  const list = lines.data?.pages.flatMap((p) => p.data)

  return (
    <>
      {/* Título, busca e município ficam fixos; só a lista rola. Fundo opaco para as linhas não aparecerem por trás. */}
      <div className="sticky top-0 z-20 bg-mist pb-3 pt-[env(safe-area-inset-top)] dark:bg-ink">
        <PageHeader title="Linhas e horários" subtitle="DF e Entorno" />
        <div className="space-y-2 px-4">
          <label className="relative block">
            <span className="sr-only">Buscar linha</span>
            <Search className="absolute left-3 top-1/2 -translate-y-1/2 text-neutral-400" size={18} />
            <input className="field pl-10" placeholder="Número ou nome da linha" value={q} onChange={(e) => { setQ(e.target.value); window.scrollTo(0, 0) }} inputMode="search" />
          </label>
          <select className="field" value={municipality} onChange={(e) => { setMunicipality(e.target.value); window.scrollTo(0, 0) }} aria-label="Município">
            <option value="">Todos os municípios</option>
            {municipalities.data?.data.map((m) => (
              <option key={m.id} value={m.id}>{m.name} ({m.uf})</option>
            ))}
          </select>
        </div>
      </div>
      <AdSlot placement="schedule_banner" className="mx-4 mb-3" />

      {lines.isLoading && <Loading />}
      {lines.error && <ErrorState error={lines.error} />}
      {list?.length === 0 && (
        <Empty title="Nenhuma linha encontrada">
          O catálogo é alimentado apenas por dados oficiais importados e validados. Novas linhas aparecem conforme as fontes forem integradas.
        </Empty>
      )}

      <ul className="space-y-2 px-4">
        {list?.map((l) => (
          <li key={l.id}>
            <Link to={`/linhas/${l.id}`} className="surface flex items-center gap-3 p-3">
              <span className="min-w-14 rounded-lg px-2 py-1.5 text-center text-sm font-bold" style={{ background: l.color ?? '#171717', color: l.color ? '#171717' : '#FFD500' }}>
                {l.code}
              </span>
              <span className="min-w-0 flex-1">
                <span className="block truncate font-semibold">{l.name}</span>
                <span className="block truncate text-xs text-neutral-500">
                  {[l.company, l.municipality].filter(Boolean).join(' · ')}
                </span>
                {l.is_demo && <DemoBadge />}
              </span>
              <ChevronRight size={18} className="text-neutral-400" />
            </Link>
          </li>
        ))}
      </ul>
      {lines.hasNextPage && (
        <div className="p-4">
          <button className="btn-ghost w-full" disabled={lines.isFetchingNextPage} onClick={() => lines.fetchNextPage()}>{lines.isFetchingNextPage ? 'Carregando…' : 'Ver mais linhas'}</button>
        </div>
      )}
    </>
  )
}

import { useDeferredValue, useState } from 'react'
import { Link } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { ChevronRight, Search } from 'lucide-react'
import { api } from '@/services/api'
import { DemoBadge } from '@/components/Badges'
import { Empty, ErrorState, Loading, PageHeader } from '@/components/States'
import type { LineSummary, Municipality } from '@/types/api'
import { AdSlot } from '@/modules/advertising/AdSlot'

export function LinesPage() {
  const [q, setQ] = useState('')
  const [municipality, setMunicipality] = useState('')
  const term = useDeferredValue(q.trim())

  const municipalities = useQuery({
    queryKey: ['municipalities'],
    queryFn: () => api<{ data: Municipality[] }>('/municipalities'),
    staleTime: 24 * 3600_000,
  })

  const lines = useQuery({
    queryKey: ['lines', term, municipality],
    queryFn: () => {
      const p = new URLSearchParams()
      if (term) p.set('q', term)
      if (municipality) p.set('municipality_id', municipality)
      return api<{ data: LineSummary[]; meta: { total: number } }>(`/lines?${p}`)
    },
  })

  return (
    <>
      <PageHeader title="Linhas e horários" subtitle="DF e Entorno" />
      <div className="space-y-2 px-4">
        <AdSlot placement="schedule_banner" />
        <label className="relative block">
          <span className="sr-only">Buscar linha</span>
          <Search className="absolute left-3 top-1/2 -translate-y-1/2 text-neutral-400" size={18} />
          <input className="field pl-10" placeholder="Número ou nome da linha" value={q} onChange={(e) => setQ(e.target.value)} inputMode="search" />
        </label>
        <select className="field" value={municipality} onChange={(e) => setMunicipality(e.target.value)} aria-label="Município">
          <option value="">Todos os municípios</option>
          {municipalities.data?.data.map((m) => (
            <option key={m.id} value={m.id}>{m.name} ({m.uf})</option>
          ))}
        </select>
      </div>

      {lines.isLoading && <Loading />}
      {lines.error && <ErrorState error={lines.error} />}
      {lines.data && lines.data.data.length === 0 && (
        <Empty title="Nenhuma linha encontrada">
          O catálogo é alimentado apenas por dados oficiais importados e validados. Novas linhas aparecem conforme as fontes forem integradas.
        </Empty>
      )}

      <ul className="mt-3 space-y-2 px-4">
        {lines.data?.data.map((l) => (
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
    </>
  )
}

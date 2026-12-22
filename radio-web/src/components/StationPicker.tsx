import { MapPin } from 'lucide-react'
import { useQueryClient } from '@tanstack/react-query'
import { useStations } from '@/hooks/useNowPlaying'
import { useStation } from '@/stores/stationStore'

/** "Rádio da sua cidade": aparece quando há mais de uma rádio no ar. */
export function StationPicker({ current }: { current?: string | null }) {
  const qc = useQueryClient()
  const list = useStations().data?.data ?? []
  const { slug, choose } = useStation()
  if (list.length < 2) return null
  const value = current ?? slug ?? list.find((s) => s.is_default)?.slug ?? ''

  return (
    <label className="flex items-center gap-2 px-4 text-sm">
      <MapPin size={16} className="shrink-0 text-brand" aria-hidden />
      <span className="shrink-0 text-neutral-300">Rádio da sua cidade:</span>
      <select
        className="field min-h-10 flex-1 sm:max-w-sm"
        value={value}
        onChange={(e) => {
          const next = e.target.value
          choose(next)
          // Link compartilhável já com a rádio escolhida
          const url = new URL(window.location.href)
          url.searchParams.set('radio', next)
          window.history.replaceState(null, '', url)
          void qc.invalidateQueries({ queryKey: ['schedule'] })
          void qc.invalidateQueries({ queryKey: ['requests'] })
        }}
      >
        {list.map((s) => <option key={s.slug} value={s.slug}>{s.name}{s.city ? ` · ${s.city}/${s.uf}` : ''}</option>)}
      </select>
    </label>
  )
}

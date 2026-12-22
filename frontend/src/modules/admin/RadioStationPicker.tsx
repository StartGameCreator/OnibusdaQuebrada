import { useEffect } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { MapPin, Star } from 'lucide-react'
import { api } from '@/services/api'
import { useRadioStation, type AdminStation } from './radioStation'

export function useAdminStations() {
  return useQuery({ queryKey: ['radio-stations'], queryFn: () => api<{ data: AdminStation[] }>('/admin/radio/stations') })
}

/** Escolha da rádio (cidade) que as telas da rádio estão editando. */
export function RadioStationPicker() {
  const qc = useQueryClient()
  const stations = useAdminStations().data?.data ?? []
  const { id, set } = useRadioStation()
  const current = stations.find((s) => s.id === id) ?? stations.find((s) => s.is_default) ?? stations[0]

  // Escolha antiga que não existe mais: volta para a padrão
  useEffect(() => { if (stations.length && current && current.id !== id) set(current.id) }, [stations, current, id, set])

  if (stations.length < 2) return null
  return (
    <nav className="flex gap-2 overflow-x-auto" aria-label="Rádio em edição">
      {stations.map((s) => (
        <button key={s.id} onClick={() => { set(s.id); qc.removeQueries({ queryKey: ['radio'] }) }}
          className={`chip shrink-0 ${current?.id === s.id ? 'chip-active' : ''}`}>
          {s.is_default ? <Star size={12} aria-label="Padrão" /> : <MapPin size={12} aria-hidden />}
          {s.name}{s.city ? ` · ${s.city}/${s.uf}` : ''}{!s.is_active && ' (desligada)'}
        </button>
      ))}
    </nav>
  )
}

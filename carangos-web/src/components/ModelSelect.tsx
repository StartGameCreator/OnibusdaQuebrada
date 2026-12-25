import { useQuery } from '@tanstack/react-query'
import { api } from '@/services/api'
import type { VehicleType } from '@/types'

interface Option { name: string; total: number }

/** Modelo da marca escolhida, sempre por lista: primeiro os que têm anúncio no portal, depois os outros da FIPE. */
export function ModelSelect({ brand, type, value, onChange, className = 'field', label }: { brand: string; type: VehicleType | null; value: string; onChange: (model: string) => void; className?: string; label?: string }) {
  const q = useQuery({ queryKey: ['models', brand, type], queryFn: () => api<{ models: Option[] }>(`/carangos/models?brand=${encodeURIComponent(brand)}${type ? `&type=${type}` : ''}`), enabled: !!brand, staleTime: 600_000 })
  const all = q.data?.models ?? []
  const listed = all.filter((m) => m.total > 0)
  const rest = all.filter((m) => m.total === 0)
  const first = !brand ? 'Escolha a marca' : q.isLoading ? 'Carregando…' : 'Todos os modelos'
  return (
    <select value={value} onChange={(e) => onChange(e.target.value)} disabled={!brand || q.isLoading} aria-label={label} className={`${className} disabled:bg-mist`}>
      <option value="">{first}</option>
      {value && !all.some((m) => m.name === value) && <option value={value}>{value}</option>}
      {listed.length > 0 && <optgroup label="Com anúncio agora">{listed.map((m) => <option key={m.name} value={m.name}>{m.name} ({m.total})</option>)}</optgroup>}
      {rest.length > 0 && <optgroup label={listed.length ? 'Outros modelos' : 'Modelos'}>{rest.map((m) => <option key={m.name} value={m.name}>{m.name}</option>)}</optgroup>}
    </select>
  )
}

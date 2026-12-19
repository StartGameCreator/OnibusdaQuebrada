import { useEffect, useState } from 'react'
import { useNavigate } from 'react-router'
import { MapPin } from 'lucide-react'
import { useStates, useTowns } from '@/hooks/useMunicipalities'
import { placePath, usePlace } from '@/stores/regionStore'

/**
 * Filtro do IBGE: estado → cidade. "Ver" leva à página do lugar; com `remember`, o lugar vira
 * "Sua região" (destaque na capa e atalho no topo).
 */
export function PlacePicker({ onDone, initialUf = '', initialId = '', remember = true, compact = false }: { onDone?: () => void; initialUf?: string; initialId?: string; remember?: boolean; compact?: boolean }) {
  const states = useStates().data?.data ?? []
  const { place, setPlace } = usePlace()
  const [uf, setUf] = useState(initialUf || place?.uf || '')
  const [id, setId] = useState(initialId || (place?.id ? String(place.id) : ''))
  const towns = useTowns(uf).data?.data ?? []
  const navigate = useNavigate()
  useEffect(() => { if (initialUf) setUf(initialUf) }, [initialUf])
  useEffect(() => { setId(initialId) }, [initialId])
  const go = () => {
    if (!uf) return
    const st = states.find((s) => s.uf === uf)
    const town = towns.find((t) => String(t.id) === id)
    const p = { uf, ufName: st?.name ?? uf, id: town?.id ?? null, name: town?.name ?? null }
    if (remember) setPlace(p)
    navigate(placePath(p))
    onDone?.()
  }
  return (
    <div className={`grid gap-2 ${compact ? 'sm:grid-cols-[110px_1fr_auto]' : 'sm:grid-cols-[1fr_1.4fr_auto]'}`}>
      <label className="sr-only" htmlFor="pp-uf">Estado</label>
      <select id="pp-uf" className="field" value={uf} onChange={(e) => { setUf(e.target.value); setId('') }}>
        <option value="">Estado</option>
        {states.map((s) => <option key={s.uf} value={s.uf}>{compact ? s.uf : `${s.name} (${s.uf})`}</option>)}
      </select>
      <label className="sr-only" htmlFor="pp-town">Cidade</label>
      <select id="pp-town" className="field" value={id} onChange={(e) => setId(e.target.value)} disabled={!uf}>
        <option value="">{uf ? 'Todo o estado' : 'Escolha o estado'}</option>
        {towns.map((t) => <option key={t.id} value={t.id}>{t.name}</option>)}
      </select>
      <button type="button" onClick={go} disabled={!uf} className="btn-primary min-h-11 disabled:opacity-50"><MapPin size={16} /> Ver</button>
    </div>
  )
}

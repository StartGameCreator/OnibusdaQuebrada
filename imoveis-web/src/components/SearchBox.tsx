import { useMemo, useState, type FormEvent } from 'react'
import { useNavigate } from 'react-router'
import { MapPin, Search } from 'lucide-react'
import { purposePath, useCatalog } from '@/lib'
import type { Purpose } from '@/types'

export interface Place { kind: 'municipality' | 'region'; id: number; label: string }

/** Lista de lugares (cidades + regiões administrativas) para o campo "Onde?". */
export function usePlaces(): Place[] {
  const c = useCatalog()
  return useMemo(() => {
    if (!c) return []
    const muni = Object.fromEntries(c.municipalities.map((m) => [m.id, m]))
    return [
      ...c.municipalities.map((m) => ({ kind: 'municipality' as const, id: m.id, label: `${m.name} - ${m.uf}` })),
      ...c.regions.map((r) => ({ kind: 'region' as const, id: r.id, label: `${r.name}, ${muni[r.municipality_id]?.name ?? ''}` })),
    ]
  }, [c])
}

const norm = (s: string) => s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase()

export function PlaceInput({ value, onPick, onText, placeholder = 'Cidade, região ou bairro' }: { value: string; onPick: (p: Place) => void; onText: (t: string) => void; placeholder?: string }) {
  const places = usePlaces()
  const [focus, setFocus] = useState(false)
  const [active, setActive] = useState(0)
  const matches = value.trim().length >= 2 ? places.filter((p) => norm(p.label).includes(norm(value.trim()))).slice(0, 8) : []
  return (
    <div className="relative">
      <MapPin size={18} className="absolute left-3 top-1/2 -translate-y-1/2 text-neutral-400" aria-hidden="true" />
      <input value={value} onChange={(e) => { onText(e.target.value); setActive(0) }} onFocus={() => setFocus(true)} onBlur={() => setTimeout(() => setFocus(false), 150)}
        onKeyDown={(e) => {
          if (!matches.length) return
          if (e.key === 'ArrowDown') { e.preventDefault(); setActive((a) => Math.min(a + 1, matches.length - 1)) }
          if (e.key === 'ArrowUp') { e.preventDefault(); setActive((a) => Math.max(a - 1, 0)) }
          if (e.key === 'Enter' && focus) { e.preventDefault(); onPick(matches[active]); setFocus(false) }
        }}
        role="combobox" aria-expanded={focus && matches.length > 0} aria-autocomplete="list" aria-controls="lugares" aria-label="Onde?"
        placeholder={placeholder} className="h-12 w-full rounded-xl border border-neutral-300 bg-white pl-10 pr-3 text-[15px] focus:border-ink focus:outline-none" />
      {focus && matches.length > 0 && (
        <ul id="lugares" role="listbox" className="absolute inset-x-0 top-full z-30 mt-1 overflow-hidden rounded-xl bg-white shadow-xl ring-1 ring-black/10">
          {matches.map((m, i) => (
            <li key={`${m.kind}${m.id}`} role="option" aria-selected={i === active}>
              <button type="button" onMouseDown={() => onPick(m)} className={`flex w-full items-center gap-2 px-3 py-2.5 text-left text-sm ${i === active ? 'bg-mist' : ''}`}>
                <MapPin size={14} className="text-neutral-400" />{m.label}<span className="ml-auto text-xs text-neutral-400">{m.kind === 'region' ? 'Região' : 'Cidade'}</span>
              </button>
            </li>
          ))}
        </ul>
      )}
    </div>
  )
}

/** Busca principal da capa: Comprar/Alugar, tipo e lugar. */
export function SearchBox() {
  const navigate = useNavigate()
  const c = useCatalog()
  const [purpose, setPurpose] = useState<Purpose>('sale')
  const [type, setType] = useState('')
  const [text, setText] = useState('')
  const [place, setPlace] = useState<Place | null>(null)
  const submit = (e: FormEvent) => {
    e.preventDefault()
    const p = new URLSearchParams()
    if (type) p.append('types', type)
    if (place) p.set(place.kind === 'region' ? 'region_id' : 'municipality_id', String(place.id))
    else if (text.trim()) p.set('q', text.trim())
    navigate(`${purposePath(purpose)}?${p}`)
  }
  return (
    <form onSubmit={submit} className="rounded-2xl bg-white p-3 text-ink shadow-2xl sm:p-4">
      <div role="tablist" aria-label="Finalidade" className="mb-3 flex gap-1">
        {(['sale', 'rent'] as Purpose[]).map((p) => (
          <button key={p} type="button" role="tab" aria-selected={purpose === p} onClick={() => setPurpose(p)}
            className={`rounded-lg px-4 py-2 text-sm font-extrabold ${purpose === p ? 'bg-ink text-paper' : 'text-neutral-600 hover:bg-mist'}`}>{p === 'sale' ? 'Comprar' : 'Alugar'}</button>
        ))}
      </div>
      <div className="grid gap-2 sm:grid-cols-[minmax(0,180px)_1fr_auto]">
        <select value={type} onChange={(e) => setType(e.target.value)} aria-label="Tipo de imóvel" className="h-12 rounded-xl border border-neutral-300 bg-white px-3 text-[15px]">
          <option value="">Todos os tipos</option>
          {c && Object.entries(c.types).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
        </select>
        <PlaceInput value={place?.label ?? text} onText={(t) => { setText(t); setPlace(null) }} onPick={(p) => { setPlace(p); setText(p.label) }} />
        <button className="btn-primary h-12 min-h-12"><Search size={18} /> Buscar</button>
      </div>
    </form>
  )
}

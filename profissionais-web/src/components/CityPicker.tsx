import { useEffect, useMemo, useState } from 'react'
import { MapPin, X } from 'lucide-react'
import { fold, useCatalog, useUfCities, type GeoCity } from '@/lib'

/**
 * Estado › Cidade com a lista oficial do IBGE: escolhe a UF e busca entre todos os municípios dela.
 * `current` mostra a cidade já gravada (nome e UF) antes de a lista carregar.
 */
export function CityPicker({ value, current, onChange, required = false, label = 'Cidade' }: {
  value: number | null; current?: { name: string; uf: string } | null; onChange: (id: number | null, city: GeoCity | null) => void; required?: boolean; label?: string
}) {
  const c = useCatalog()
  const [uf, setUf] = useState(current?.uf ?? '')
  const [q, setQ] = useState('')
  const [open, setOpen] = useState(false)
  useEffect(() => { if (current?.uf && !uf) setUf(current.uf) }, [current?.uf]) // eslint-disable-line react-hooks/exhaustive-deps
  const cities = useUfCities(uf)
  const chosen = cities?.find((m) => m.id === value)
  const shown = chosen ? chosen.name : value && current ? current.name : ''
  const matches = useMemo(() => { const n = fold(q.trim()); return (cities ?? []).filter((m) => !n || fold(m.name).includes(n)).slice(0, 40) }, [cities, q])
  return (
    <div className="text-sm font-semibold">
      <span>{label}{required && ' *'}</span>
      <div className="mt-1 flex gap-2">
        <select aria-label="Estado" value={uf} onChange={(e) => { setUf(e.target.value); setQ(''); onChange(null, null); setOpen(!!e.target.value) }} className="field w-24 shrink-0 px-2" required={required}>
          <option value="">UF</option>
          {c?.ufs.map((u) => <option key={u.uf} value={u.uf} title={u.name}>{u.uf}</option>)}
        </select>
        <div className="relative min-w-0 flex-1">
          {value && !open ? (
            <button type="button" onClick={() => { setOpen(true); setQ('') }} className="field flex w-full items-center justify-between gap-2 text-left">
              <span className="inline-flex min-w-0 items-center gap-1.5 truncate"><MapPin size={15} className="shrink-0" />{shown || 'Cidade escolhida'}</span>
              <X size={15} aria-label="Trocar cidade" className="shrink-0 text-neutral-500" />
            </button>
          ) : (
            <input value={q} onChange={(e) => { setQ(e.target.value); setOpen(true) }} onFocus={() => setOpen(true)} disabled={!uf} required={required && !value}
              placeholder={uf ? (cities ? `Buscar entre ${cities.length} cidades` : 'Carregando cidades…') : 'Escolha o estado'} className="field w-full" aria-label="Buscar cidade" role="combobox" aria-expanded={open} aria-controls="city-list" />
          )}
          {open && uf && (
            <ul id="city-list" role="listbox" className="absolute z-30 mt-1 max-h-64 w-full overflow-auto rounded-2xl bg-white py-1 font-normal shadow-xl ring-1 ring-black/10">
              {cities && !matches.length && <li className="px-3 py-2 text-neutral-500">Nenhuma cidade com esse nome em {uf}.</li>}
              {!cities && <li className="px-3 py-2 text-neutral-500">Carregando… (se não aparecer, a lista do IBGE ainda não foi importada para {uf})</li>}
              {matches.map((m) => (
                <li key={m.id} role="option" aria-selected={m.id === value}>
                  <button type="button" onClick={() => { onChange(m.id, m); setOpen(false); setQ('') }} className={`block w-full px-3 py-2 text-left hover:bg-brand/30 ${m.id === value ? 'font-bold' : ''}`}>{m.name}</button>
                </li>
              ))}
            </ul>
          )}
        </div>
      </div>
    </div>
  )
}

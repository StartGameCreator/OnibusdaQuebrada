import type { ReactNode } from 'react'
import { useCatalog } from '@/lib'
import type { SearchMeta } from '@/types'

export type F = Record<string, string | string[]>

const Count = ({ label, value, onChange }: { label: string; value: string; onChange: (v: string) => void }) => (
  <fieldset>
    <legend className="mb-1.5 text-sm font-bold">{label}</legend>
    <div className="flex gap-1.5">
      {['', '1', '2', '3', '4'].map((n) => (
        <button key={n} type="button" onClick={() => onChange(n)} aria-pressed={value === n}
          className={`min-w-11 rounded-full border px-3 py-1.5 text-sm font-semibold ${value === n ? 'border-ink bg-ink text-paper' : 'border-neutral-300 hover:border-ink'}`}>{n === '' ? 'Todos' : `${n}+`}</button>
      ))}
    </div>
  </fieldset>
)

const Block = ({ title, children }: { title: string; children: ReactNode }) => <section className="space-y-2 border-b border-neutral-200 pb-4"><h3 className="text-sm font-bold">{title}</h3>{children}</section>

/** Painel de filtros (lateral no desktop, tela cheia no celular). */
export function Filters({ f, set, facets }: { f: F; set: (k: string, v: string | string[] | null) => void; facets?: SearchMeta['facets'] }) {
  const c = useCatalog()
  const str = (k: string) => (typeof f[k] === 'string' ? (f[k] as string) : '')
  const arr = (k: string) => (Array.isArray(f[k]) ? (f[k] as string[]) : f[k] ? [f[k] as string] : [])
  const toggle = (k: string, v: string) => { const a = arr(k); set(k, a.includes(v) ? a.filter((x) => x !== v) : [...a, v]) }
  const purpose = str('purpose') || 'sale'
  const priceSteps = purpose === 'rent' ? [500, 800, 1000, 1500, 2000, 3000, 5000, 8000] : [100000, 150000, 200000, 300000, 400000, 600000, 800000, 1200000]
  if (!c) return null
  return (
    <div className="space-y-4">
      <Block title="Tipo de imóvel">
        <div className="flex flex-wrap gap-1.5">
          {Object.entries(c.types).map(([k, v]) => (
            <button key={k} type="button" onClick={() => toggle('types', k)} aria-pressed={arr('types').includes(k)}
              className={`rounded-full border px-3 py-1.5 text-sm ${arr('types').includes(k) ? 'border-ink bg-ink text-paper' : 'border-neutral-300 hover:border-ink'}`}>
              {v}{facets?.types?.[k] ? <span className="ml-1 opacity-60">{facets.types[k]}</span> : null}
            </button>
          ))}
        </div>
      </Block>
      <Block title={purpose === 'rent' ? 'Aluguel (R$/mês)' : 'Preço (R$)'}>
        <div className="grid grid-cols-2 gap-2">
          {(['price_min', 'price_max'] as const).map((k) => (
            <label key={k} className="text-xs text-neutral-500">{k === 'price_min' ? 'Mínimo' : 'Máximo'}
              <select value={str(k)} onChange={(e) => set(k, e.target.value || null)} className="mt-1 h-11 w-full rounded-lg border border-neutral-300 bg-white px-2 text-sm text-ink">
                <option value="">Sem limite</option>
                {priceSteps.map((v) => <option key={v} value={v}>{v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL', maximumFractionDigits: 0 })}</option>)}
              </select>
            </label>
          ))}
        </div>
      </Block>
      <div className="space-y-4 border-b border-neutral-200 pb-4">
        <Count label="Quartos" value={str('bedrooms')} onChange={(v) => set('bedrooms', v || null)} />
        <Count label="Banheiros" value={str('bathrooms')} onChange={(v) => set('bathrooms', v || null)} />
        <Count label="Vagas" value={str('parking')} onChange={(v) => set('parking', v || null)} />
      </div>
      <Block title="Área (m²)">
        <div className="grid grid-cols-2 gap-2">
          <input inputMode="numeric" placeholder="Mínima" value={str('area_min')} onChange={(e) => set('area_min', e.target.value.replace(/\D/g, '') || null)} className="h-11 rounded-lg border border-neutral-300 px-3 text-sm" aria-label="Área mínima" />
          <input inputMode="numeric" placeholder="Máxima" value={str('area_max')} onChange={(e) => set('area_max', e.target.value.replace(/\D/g, '') || null)} className="h-11 rounded-lg border border-neutral-300 px-3 text-sm" aria-label="Área máxima" />
        </div>
      </Block>
      <Block title="Características">
        {[['furnished', 'Mobiliado'], ['pets', 'Aceita pets'], ...(purpose === 'sale' ? [['financing', 'Aceita financiamento']] : []), ['with_photos', 'Só com fotos']].map(([k, l]) => (
          <label key={k} className="flex items-center gap-2 text-sm"><input type="checkbox" className="size-4 accent-ink" checked={str(k) === '1'} onChange={(e) => set(k, e.target.checked ? '1' : null)} /> {l}</label>
        ))}
      </Block>
      <Block title="Comodidades">
        <div className="flex flex-wrap gap-1.5">
          {Object.entries(c.amenities).map(([k, v]) => (
            <button key={k} type="button" onClick={() => toggle('amenities', k)} aria-pressed={arr('amenities').includes(k)}
              className={`rounded-full border px-3 py-1 text-xs ${arr('amenities').includes(k) ? 'border-ink bg-ink text-paper' : 'border-neutral-300 hover:border-ink'}`}>{v}</button>
          ))}
        </div>
      </Block>
    </div>
  )
}

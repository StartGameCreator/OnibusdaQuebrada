import { useState, type ReactNode } from 'react'
import { useQuery } from '@tanstack/react-query'
import { api } from '@/services/api'
import { filterOptions, yearsFor, type FipeOption } from '@/fipe'
import { brl } from '@/lib'
import type { Fipe } from '@/types'

export type FipeType = 'car' | 'motorcycle' | 'truck'
const HOUR = 3600_000

export const fipeYear = (p: Fipe) => (p.zero_km ? '0 km' : p.year)

/** Marca, modelo, ano e preço na Tabela FIPE. No anúncio, `only` deixa só os anos que servem para o veículo. */
export function FipePicker({ type, only, children }: { type: FipeType; only?: { yearModel: string; isNew: boolean }; children?: (p: Fipe, yearCode: string) => ReactNode }) {
  const [brand, setBrand] = useState('')
  const [model, setModel] = useState('')
  const [year, setYear] = useState('')
  const [text, setText] = useState('')
  const base = `/carangos/fipe/${type}/brands`
  const list = (path: string) => () => api<{ data: FipeOption[] }>(path)
  const brands = useQuery({ queryKey: ['fipe', type], queryFn: list(base), staleTime: HOUR, retry: false })
  const models = useQuery({ queryKey: ['fipe', type, brand], queryFn: list(`${base}/${brand}/models`), enabled: !!brand, staleTime: HOUR, retry: false })
  const yrs = useQuery({ queryKey: ['fipe', type, brand, model], queryFn: list(`${base}/${brand}/models/${model}/years`), enabled: !!model, staleTime: HOUR, retry: false })
  const all = yrs.data?.data ?? []
  const years = only ? yearsFor(all, only.yearModel, only.isNew) : all
  const chosen = years.some((y) => y.code === year) ? year : ''
  const price = useQuery({ queryKey: ['fipe', type, brand, model, chosen], queryFn: () => api<{ data: Fipe }>(`${base}/${brand}/models/${model}/years/${chosen}`), enabled: !!chosen, staleTime: HOUR, retry: false })
  const shown = filterOptions(models.data?.data ?? [], text)
  const err = (brands.error || models.error || yrs.error || price.error) as Error | null
  const p = price.data?.data
  const hint = (q: { isLoading: boolean }) => (q.isLoading ? 'Carregando…' : 'Escolha')

  return (
    <div className="space-y-3">
      <label className="block text-sm font-semibold">Marca<select value={brand} onChange={(e) => { setBrand(e.target.value); setModel(''); setYear(''); setText('') }} className="field mt-1"><option value="">{hint(brands)}</option>{brands.data?.data.map((b) => <option key={b.code} value={b.code}>{b.name}</option>)}</select></label>
      <label className="block text-sm font-semibold">Procurar modelo<input type="search" enterKeyHint="search" value={text} disabled={!models.data} onChange={(e) => { setText(e.target.value); setModel(''); setYear('') }} onKeyDown={(e) => { if (e.key === 'Enter') e.preventDefault() }} placeholder={type === 'motorcycle' ? 'Ex.: 160 fan' : 'Ex.: 1.0 flex'} className="field mt-1" /></label>
      <label className="block text-sm font-semibold">Modelo<select value={model} disabled={!models.data} onChange={(e) => { setModel(e.target.value); setYear('') }} className="field mt-1"><option value="">{models.data && text ? `Escolha (${shown.length})` : hint(models)}</option>{shown.map((m) => <option key={m.code} value={m.code}>{m.name}</option>)}</select></label>
      <label className="block text-sm font-semibold">Ano e combustível<select value={chosen} disabled={!yrs.data} onChange={(e) => setYear(e.target.value)} className="field mt-1"><option value="">{hint(yrs)}</option>{years.map((y) => <option key={y.code} value={y.code}>{y.name}</option>)}</select></label>
      {only && yrs.data && years.length === 0 && <p className="rounded bg-amber-50 p-2 text-sm text-amber-950">A FIPE não tem este modelo {only.isNew ? '0 km' : `no ano-modelo ${only.yearModel}`}. Confira o ano do veículo ou escolha outra versão.</p>}
      {err && <p role="alert" className="rounded bg-red-50 p-2 text-sm text-red-800">{err.message}</p>}
      <div aria-live="polite">
        {price.isLoading && <p className="text-sm">Consultando o preço…</p>}
        {p && !p.price_cents && <p className="text-sm">A FIPE não informou preço para esta versão.</p>}
        {p?.price_cents && (
          <div className="rounded-xl bg-brand p-4">
            <p className="text-sm font-semibold">{p.brand} {p.model} · {fipeYear(p)} · {p.fuel}</p>
            <p className="text-3xl font-black">{brl(p.price_cents)}</p>
            <p className="text-xs">Referência {p.reference_month} · código FIPE {p.fipe_code}</p>
            {children?.(p, chosen)}
          </div>
        )}
      </div>
      <p className="text-xs text-neutral-500">Fonte: Tabela FIPE, consultada por um serviço de terceiros.</p>
    </div>
  )
}

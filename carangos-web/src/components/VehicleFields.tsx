import { useEffect, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { api } from '@/services/api'
import { fipeDiff, fipeDiffText, fuelFromFipe, zeroKm, type FipeOption } from '@/fipe'
import { brl } from '@/lib'
import type { Brand, Fipe, VehicleType } from '@/types'

interface Version { code: string; brand: string; name: string }
interface Model { name: string; versions: Version[] }
export interface VehicleValues { type: VehicleType; condition: string; brand: string; model: string; version: string; ym: string; yy: string; fuel: string; fipe_code: string; fipe_year: string }
type Patch = Partial<VehicleValues>

const HOUR = 3600_000
const OTHER = '__other'
/** Troca de marca, modelo ou versão: o ano e a FIPE escolhidos antes não servem mais. */
const RESET: Patch = { ym: '', yy: '', fipe_code: '', fipe_year: '' }

/** Listas da FIPE para o veículo do anúncio e o valor da versão e do ano escolhidos. */
export function useVehicle(f: VehicleValues, brandSlug: string | undefined, onChange: (p: Patch) => void) {
  const fipeType = f.type === 'van' ? 'car' : f.type   // na FIPE, van fica junto com os carros
  const isNew = f.condition === 'new'
  const catalog = useQuery({ queryKey: ['model-versions', brandSlug, f.type], queryFn: () => api<{ catalog: Model[] }>(`/carangos/models?brand=${brandSlug}&type=${f.type}&versions=1`), enabled: !!brandSlug, staleTime: HOUR, retry: false })
  const models = catalog.data?.catalog ?? []
  const model = models.find((m) => m.name === f.model)
  const version = model?.versions.find((v) => v.name === f.version)
  const base = version ? `/carangos/fipe/${fipeType}/brands/${version.brand}/models/${version.code}/years` : ''
  const yearsQ = useQuery({ queryKey: ['fipe', fipeType, version?.brand, version?.code], queryFn: () => api<{ data: FipeOption[] }>(base), enabled: !!version, staleTime: HOUR, retry: false })
  const years = yearsQ.data?.data ?? []
  const chosen = version && years.some((y) => y.code === f.fipe_year) ? f.fipe_year : ''
  const priceQ = useQuery({ queryKey: ['fipe', fipeType, version?.brand, version?.code, chosen], queryFn: () => api<{ data: Fipe }>(`${base}/${chosen}`), enabled: !!chosen, staleTime: HOUR, retry: false })
  const price = chosen ? priceQ.data?.data : undefined
  // A escolha do ano liga o anúncio à FIPE: o código só vem junto com o preço
  useEffect(() => { if (price?.fipe_code && !f.fipe_code) onChange({ fipe_code: price.fipe_code }) }, [price?.fipe_code, f.fipe_code]) // eslint-disable-line react-hooks/exhaustive-deps
  return { loading: catalog.isLoading, models, model, version, years, yearsLoading: yearsQ.isLoading, isNew, price: price && price.fipe_code === f.fipe_code ? price : undefined }
}

/** Marca, modelo, versão e ano do anúncio, um depois do outro, por lista. Digitar é só para o que a lista não tem. */
export function VehicleFields({ f, brands, v, onChange }: { f: VehicleValues; brands: Brand[]; v: ReturnType<typeof useVehicle>; onChange: (p: Patch) => void }) {
  const [typing, setTyping] = useState<'' | 'model' | 'version'>('')
  const moto = f.type === 'motorcycle'
  const now = new Date().getFullYear()
  const noList = !v.loading && v.models.length === 0
  const typeModel = !!f.brand && !v.loading && (noList || typing === 'model' || (!!f.model && !v.model))
  const typeVersion = typeModel || typing === 'version' || (!!v.model && !!f.version && !v.version)
  const fipeYears = v.isNew ? [] : v.years.filter((y) => !zeroKm(y.code))
  const allYears = Array.from({ length: now + 2 - 1920 }, (_, i) => String(now + 1 - i))
  const setYear = (yy: string, extra: Patch = {}) => onChange({ yy, ym: f.ym === yy || Number(f.ym) === Number(yy) - 1 ? f.ym : '', fipe_code: '', fipe_year: '', ...extra })
  const pickFipeYear = (code: string) => {
    const y = fipeYears.find((o) => o.code === code)
    if (!y) return
    const fuel = fuelFromFipe(y.name)
    setYear(code.split('-')[0], { fipe_year: code, ...(fuel ? { fuel } : {}) })
  }
  const pickYear = (yy: string) => {
    const zero = v.isNew ? v.years.filter((y) => zeroKm(y.code)) : []
    const fuel = zero.length === 1 ? fuelFromFipe(zero[0].name) : null
    setYear(yy, zero.length === 1 ? { fipe_year: zero[0].code, ...(fuel ? { fuel } : {}) } : {})
  }
  const made = f.yy ? [f.yy, String(Number(f.yy) - 1)] : []
  const lbl = 'text-sm font-semibold'

  return (
    <>
      <label className={lbl}>Marca<select required value={f.brand} onChange={(e) => { setTyping(''); onChange({ brand: e.target.value, model: '', version: '', ...RESET }) }} className="field mt-1"><option value="">Escolha</option>{brands.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}</select></label>
      <div className="space-y-2">
        {!noList || !f.brand ? (
          <label className={`block ${lbl}`}>Modelo<select required value={typeModel ? OTHER : f.model} disabled={!f.brand || v.loading} onChange={(e) => { const other = e.target.value === OTHER; setTyping(other ? 'model' : ''); onChange({ model: other ? '' : e.target.value, version: '', ...RESET }) }} className="field mt-1 disabled:bg-mist">
            <option value="">{!f.brand ? 'Escolha a marca' : v.loading ? 'Carregando…' : 'Escolha'}</option>
            {v.loading && f.model && <option value={f.model}>{f.model}</option>}
            {v.models.map((m) => <option key={m.name} value={m.name}>{m.name}</option>)}
            <option value={OTHER}>Outro modelo (digitar)</option>
          </select></label>
        ) : <span className={`block ${lbl}`}>Modelo</span>}
        {typeModel && <input required maxLength={60} value={f.model} onChange={(e) => { setTyping('model'); onChange({ model: e.target.value }) }} placeholder={moto ? 'CG 160' : 'Onix'} aria-label="Digite o modelo" className="field" />}
      </div>
      <div className="space-y-2">
        {!typeModel ? (
          <label className={`block ${lbl}`}>Versão<select required={!f.yy} value={typeVersion ? OTHER : f.version} disabled={!v.model} onChange={(e) => { const other = e.target.value === OTHER; setTyping(other ? 'version' : ''); onChange({ version: other ? '' : e.target.value, ...RESET }) }} className="field mt-1 disabled:bg-mist">
            <option value="">{v.model ? 'Escolha' : 'Escolha o modelo'}</option>
            {v.loading && f.version && <option value={f.version}>{f.version}</option>}
            {v.model?.versions.map((x) => <option key={`${x.brand}-${x.code}`} value={x.name}>{x.name}</option>)}
            <option value={OTHER}>Outra versão ou não sei</option>
          </select></label>
        ) : <span className={`block ${lbl}`}>Versão</span>}
        {typeVersion && <input maxLength={80} value={f.version} onChange={(e) => { if (!typeModel) setTyping('version'); onChange({ version: e.target.value }) }} placeholder={moto ? 'Fan' : '1.0 LT Turbo'} aria-label="Digite a versão (opcional)" className="field" />}
      </div>
      {v.version && fipeYears.length > 0 ? (
        <label className={lbl}>Ano-modelo<select required value={f.fipe_year || (f.yy ? 'own' : '')} onChange={(e) => pickFipeYear(e.target.value)} className="field mt-1">
          <option value="" disabled>Escolha</option>
          {!f.fipe_year && f.yy && <option value="own">{f.yy}</option>}
          {f.fipe_year && !fipeYears.some((y) => y.code === f.fipe_year) && <option value={f.fipe_year}>{f.yy}</option>}
          {fipeYears.map((y) => <option key={y.code} value={y.code}>{y.name}</option>)}
        </select></label>
      ) : (
        <label className={lbl}>Ano-modelo<select required value={f.yy} disabled={v.yearsLoading || !f.model || (!typeVersion && !f.version && !f.yy)} onChange={(e) => pickYear(e.target.value)} className="field mt-1 disabled:bg-mist"><option value="">{v.yearsLoading ? 'Carregando…' : 'Escolha'}</option>{(v.isNew ? allYears.slice(0, 3) : allYears).map((y) => <option key={y}>{y}</option>)}{f.yy && v.isNew && !allYears.slice(0, 3).includes(f.yy) && <option>{f.yy}</option>}</select></label>
      )}
      <label className={lbl}>Ano de fabricação<select required value={f.ym} disabled={!f.yy} onChange={(e) => onChange({ ym: e.target.value })} className="field mt-1 disabled:bg-mist"><option value="">{f.yy ? 'Escolha' : 'Escolha o ano-modelo'}</option>{made.map((y) => <option key={y}>{y}</option>)}</select></label>
    </>
  )
}

/** Valor da FIPE da versão já escolhida em "Qual veículo?". */
export function FipeSummary({ price, priceCents, onRemove }: { price: Fipe; priceCents: number | null; onRemove: () => void }) {
  return (
    <div className="space-y-1 rounded-xl bg-mist p-4 text-sm">
      <p className="font-semibold">Tabela FIPE desta versão</p>
      {price.price_cents ? <p className="text-2xl font-black">{brl(price.price_cents)}</p> : <p>A FIPE não informou preço para esta versão.</p>}
      {price.price_cents && priceCents ? <p>Seu preço está <b>{fipeDiffText(fipeDiff(priceCents, price.price_cents))}</b>.</p> : null}
      <p className="text-neutral-600">Referência {price.reference_month}. O valor aparece no anúncio. <button type="button" onClick={onRemove} className="font-semibold underline">Não mostrar</button></p>
    </div>
  )
}

import { useState, type FormEvent } from 'react'
import { useNavigate } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { Bike, Car, Search } from 'lucide-react'
import { api } from '@/services/api'
import { useCatalog } from '@/lib'
import type { VehicleType } from '@/types'

const PRICES = [20000, 30000, 40000, 50000, 60000, 80000, 100000, 150000, 200000]

/** Busca da capa: Carros/Motos, marca, modelo (dos anúncios do portal), preço até e cidade. */
export function QuickSearch() {
  const c = useCatalog()
  const navigate = useNavigate()
  const [type, setType] = useState<VehicleType>('car')
  const [brand, setBrand] = useState('')
  const [model, setModel] = useState('')
  const [price, setPrice] = useState('')
  const [city, setCity] = useState('')
  const models = useQuery({ queryKey: ['models', brand, type], queryFn: () => api<{ data: Record<string, number> }>(`/carangos/models?brand=${brand}&type=${type}`), enabled: !!brand })
  const submit = (e: FormEvent) => {
    e.preventDefault()
    const p = new URLSearchParams({ type })
    if (brand) p.set('brand', brand)
    if (model.trim()) p.set('model', model.trim())
    if (price) p.set('price_max', price)
    if (city) p.set('municipality_id', city)
    navigate(`/comprar?${p}`)
  }
  const tabCls = (on: boolean) => `flex min-h-11 flex-1 items-center justify-center gap-2 rounded-t-xl font-extrabold ${on ? 'bg-white text-ink' : 'bg-ink/80 text-paper hover:bg-ink'}`
  return (
    <div className="w-full max-w-3xl">
      <div className="flex gap-1" role="tablist" aria-label="Tipo de veículo">
        <button type="button" role="tab" aria-selected={type === 'car'} onClick={() => { setType('car'); setBrand('') }} className={tabCls(type === 'car')}><Car size={18} /> Carros</button>
        <button type="button" role="tab" aria-selected={type === 'motorcycle'} onClick={() => { setType('motorcycle'); setBrand('') }} className={tabCls(type === 'motorcycle')}><Bike size={18} /> Motos</button>
      </div>
      <form onSubmit={submit} className="grid gap-2 rounded-b-2xl bg-white p-3 shadow-xl sm:grid-cols-2 lg:grid-cols-[1fr_1fr_1fr_1fr_auto]">
        <label className="text-xs font-bold text-neutral-500">Marca<select value={brand} onChange={(e) => { setBrand(e.target.value); setModel('') }} className="field mt-0.5 text-ink"><option value="">Todas</option>{c?.brands.filter((b) => b.types.includes(type)).map((b) => <option key={b.slug} value={b.slug}>{b.name}</option>)}</select></label>
        <label className="text-xs font-bold text-neutral-500">Modelo<input list="qs-models" value={model} onChange={(e) => setModel(e.target.value)} disabled={!brand} placeholder={brand ? 'Todos' : 'Escolha a marca'} className="field mt-0.5 text-ink disabled:bg-mist" /><datalist id="qs-models">{Object.keys(models.data?.data ?? {}).map((m) => <option key={m} value={m} />)}</datalist></label>
        <label className="text-xs font-bold text-neutral-500">Preço até<select value={price} onChange={(e) => setPrice(e.target.value)} className="field mt-0.5 text-ink"><option value="">Qualquer</option>{PRICES.map((p) => <option key={p} value={p}>{(p).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL', maximumFractionDigits: 0 })}</option>)}</select></label>
        <label className="text-xs font-bold text-neutral-500">Cidade<select value={city} onChange={(e) => setCity(e.target.value)} className="field mt-0.5 text-ink"><option value="">DF e Entorno</option>{c?.municipalities.map((m) => <option key={m.id} value={m.id}>{m.name} - {m.uf}</option>)}</select></label>
        <button className="btn-primary self-end sm:col-span-2 lg:col-span-1"><Search size={18} /> Ver ofertas</button>
      </form>
    </div>
  )
}

import { useEffect, useState } from 'react'
import { Link, useParams, useSearchParams } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { BadgeCheck, Clock, MapPin, Scale, Table2, X } from 'lucide-react'
import { api } from '@/services/api'
import { CarCard, CardSkeleton } from '@/components/CarCard'
import { FinancingSimulator } from '@/components/Financing'
import { Photo } from '@/components/Photo'
import { useCompare } from '@/stores/compareStore'
import { brl, km, useCatalog, years } from '@/lib'
import type { Advertiser, Card, Detail, Fipe } from '@/types'

export function FinancingPage() {
  useEffect(() => { document.title = 'Simular financiamento de veículo | Carangos da Quebrada' }, [])
  return (
    <div className="mx-auto max-w-3xl space-y-5 px-4 py-8">
      <h1 className="text-3xl font-black">Simular financiamento</h1>
      <p className="text-neutral-700">Coloque o valor do veículo, a entrada e a taxa mensal que o banco ou a financeira te ofereceu. A conta é feita aqui no seu celular e nada é enviado.</p>
      <FinancingSimulator />
      <section className="rounded-2xl bg-white p-5 text-sm ring-1 ring-black/5">
        <h2 className="text-lg font-black">Dicas antes de assinar</h2>
        <ul className="mt-2 list-disc space-y-1 pl-5">
          <li>Compare o <b>CET</b> (Custo Efetivo Total), não só a taxa de juros: ele inclui IOF, tarifas e seguros.</li>
          <li>Entrada maior e prazo menor quase sempre significam pagar bem menos juros no total.</li>
          <li>Desconfie de “crédito garantido” com depósito antecipado: banco de verdade não cobra para liberar empréstimo.</li>
        </ul>
      </section>
    </div>
  )
}

/** Tabela FIPE: consulta opcional (só aparece quando o servidor tem a integração configurada). */
export function FipePage() {
  const c = useCatalog()
  const [type, setType] = useState<'car' | 'motorcycle' | 'truck'>('car')
  const [brand, setBrand] = useState('')
  const [model, setModel] = useState('')
  const [year, setYear] = useState('')
  const on = !!c?.fipe_enabled
  const brands = useQuery({ queryKey: ['fipe', type], queryFn: () => api<{ data: { code: string; name: string }[] }>(`/carangos/fipe/${type}/brands`), enabled: on, staleTime: 3600_000 })
  const models = useQuery({ queryKey: ['fipe', type, brand], queryFn: () => api<{ data: { code: string; name: string }[] }>(`/carangos/fipe/${type}/brands/${brand}/models`), enabled: on && !!brand, staleTime: 3600_000 })
  const yrs = useQuery({ queryKey: ['fipe', type, brand, model], queryFn: () => api<{ data: { code: string; name: string }[] }>(`/carangos/fipe/${type}/brands/${brand}/models/${model}/years`), enabled: on && !!model, staleTime: 3600_000 })
  const price = useQuery({ queryKey: ['fipe', type, brand, model, year], queryFn: () => api<{ data: Fipe & { brand: string | null; fuel: string | null } }>(`/carangos/fipe/${type}/brands/${brand}/models/${model}/years/${year}`), enabled: on && !!year, staleTime: 3600_000 })
  useEffect(() => { document.title = 'Tabela FIPE | Carangos da Quebrada' }, [])
  const err = (brands.error || models.error || yrs.error || price.error) as Error | null
  const p = price.data?.data
  return (
    <div className="mx-auto max-w-3xl space-y-5 px-4 py-8">
      <h1 className="flex items-center gap-2 text-3xl font-black"><Table2 /> Tabela FIPE</h1>
      <p className="text-neutral-700">A FIPE mostra o preço médio de referência de cada versão por ano. Serve para saber se um anúncio está muito caro ou barato demais, não é o valor exato de um carro específico.</p>
      {c && !on && <p className="rounded-2xl bg-white p-5 ring-1 ring-black/5">A consulta à Tabela FIPE ainda não está ligada neste portal. Enquanto isso, consulte no site oficial da Fundação Instituto de Pesquisas Econômicas (veiculos.fipe.org.br).</p>}
      {on && (
        <div className="space-y-3 rounded-2xl bg-white p-5 ring-1 ring-black/5">
          <div className="flex gap-1.5">{([['car', 'Carros'], ['motorcycle', 'Motos'], ['truck', 'Caminhões']] as const).map(([k, v]) => <button key={k} onClick={() => { setType(k); setBrand(''); setModel(''); setYear('') }} aria-pressed={type === k} className={`chip ${type === k ? 'chip-active' : ''}`}>{v}</button>)}</div>
          <label className="block text-sm font-semibold">Marca<select value={brand} onChange={(e) => { setBrand(e.target.value); setModel(''); setYear('') }} className="field mt-1"><option value="">{brands.isLoading ? 'Carregando…' : 'Escolha'}</option>{brands.data?.data.map((b) => <option key={b.code} value={b.code}>{b.name}</option>)}</select></label>
          <label className="block text-sm font-semibold">Modelo<select value={model} disabled={!brand} onChange={(e) => { setModel(e.target.value); setYear('') }} className="field mt-1"><option value="">{models.isLoading ? 'Carregando…' : 'Escolha'}</option>{models.data?.data.map((b) => <option key={b.code} value={b.code}>{b.name}</option>)}</select></label>
          <label className="block text-sm font-semibold">Ano<select value={year} disabled={!model} onChange={(e) => setYear(e.target.value)} className="field mt-1"><option value="">{yrs.isLoading ? 'Carregando…' : 'Escolha'}</option>{yrs.data?.data.map((b) => <option key={b.code} value={b.code}>{b.name}</option>)}</select></label>
          {err && <p role="alert" className="rounded bg-red-50 p-2 text-sm text-red-800">{err.message}</p>}
          {p?.price_cents && (
            <div className="rounded-xl bg-brand p-4" aria-live="polite">
              <p className="text-sm font-semibold">{p.brand} {p.model} · {p.year} · {p.fuel}</p>
              <p className="text-3xl font-black">{brl(p.price_cents)}</p>
              <p className="text-xs">Referência {p.reference_month} · código FIPE {p.fipe_code}</p>
              <Link to={`/comprar?q=${encodeURIComponent(p.model?.split(' ')[0] ?? '')}`} className="mt-2 inline-block text-sm font-bold underline">Ver anúncios parecidos</Link>
            </div>
          )}
        </div>
      )}
    </div>
  )
}

export function ComparePage() {
  const [params] = useSearchParams()
  const stored = useCompare((s) => s.ids)
  const toggle = useCompare((s) => s.toggle)
  const ids = params.get('ids') ?? stored.join(',')
  const q = useQuery({ queryKey: ['compare', ids], queryFn: () => api<{ data: Detail[] }>(`/carangos/compare?ids=${ids}`), enabled: /^\d+(,\d+){0,2}$/.test(ids) })
  useEffect(() => { document.title = 'Comparar veículos | Carangos da Quebrada' }, [])
  const rows: Detail[] = q.data?.data ?? []
  const allFeatures = [...new Map<string, string>(rows.flatMap((r) => r.features.map((f) => [f.key, f.label] as const))).entries()]
  const line = (label: string, get: (d: Detail) => string | null | undefined) => (
    <tr key={label} className="border-t border-black/5"><th scope="row" className="sticky left-0 bg-white py-2 pr-3 text-left text-xs font-bold text-neutral-500">{label}</th>{rows.map((d) => <td key={d.id} className="px-2 py-2 text-sm">{get(d) || '—'}</td>)}</tr>
  )
  return (
    <div className="mx-auto max-w-6xl px-3 py-6 sm:px-4">
      <h1 className="mb-4 flex items-center gap-2 text-3xl font-black"><Scale /> Comparar</h1>
      {!ids && <p className="rounded-2xl bg-white p-6">Toque em <b>Comparar</b> nos anúncios (até 3) para ver lado a lado aqui. <Link to="/comprar" className="font-bold underline">Ver ofertas</Link></p>}
      {q.isLoading && <CardSkeleton />}
      {rows.length > 0 && (
        <div className="overflow-x-auto rounded-2xl bg-white p-4 ring-1 ring-black/5">
          <table className="w-full min-w-[640px] table-fixed">
            <thead><tr><th className="w-36" />{rows.map((d) => (
              <th key={d.id} scope="col" className="px-2 pb-3 text-left align-top">
                <Link to={d.url_path}><Photo photo={d.cover} sizes="240px" alt={d.title} className="aspect-[4/3] rounded-xl" /></Link>
                <p className="mt-2 text-sm font-black uppercase">{d.brand} {d.model}</p><p className="text-xs font-normal text-neutral-500">{d.version}</p>
                <p className="text-xl font-black">{brl(d.price_cents)}</p>
                {d.status !== 'published' && <p className="text-xs font-bold text-red-700">Vendido</p>}
                {stored.includes(d.id) && <button onClick={() => toggle(d.id)} className="mt-1 inline-flex items-center gap-1 text-xs font-normal underline"><X size={12} /> Tirar</button>}
              </th>
            ))}</tr></thead>
            <tbody>
              {line('Ano', (d) => years(d))}
              {line('Quilometragem', (d) => km(d.km))}
              {line('Câmbio', (d) => d.transmission_label)}
              {line('Combustível', (d) => d.fuel_label)}
              {line('Carroceria', (d) => d.body_label)}
              {line('Cor', (d) => d.color_label)}
              {line('Portas', (d) => (d.doors ? String(d.doors) : null))}
              {line('Onde', (d) => d.region || d.municipality)}
              {line('Vendedor', (d) => (d.dealer ? 'Revenda' : 'Particular'))}
              {line('Aceita troca', (d) => (d.accepts_trade ? 'Sim' : 'Não'))}
              {line('Histórico', (d) => d.history.map((h) => h.label).join(', '))}
              {allFeatures.map(([k, label]) => line(label, (d) => (d.features.some((f) => f.key === k) ? '✓' : '✗')))}
            </tbody>
          </table>
        </div>
      )}
    </div>
  )
}

export function DealersPage() {
  const q = useQuery({ queryKey: ['home'], queryFn: () => api<{ data: { dealers: (Advertiser & { stock: number })[] } }>('/carangos/home') })
  useEffect(() => { document.title = 'Revendas | Carangos da Quebrada' }, [])
  return (
    <div className="mx-auto max-w-5xl px-3 py-6 sm:px-4">
      <h1 className="text-3xl font-black">Revendas da quebrada</h1>
      <p className="mb-4 text-neutral-600">Lojas com CNPJ conferido pela moderação do Carangos.</p>
      {q.data && q.data.data.dealers.length === 0 && <p className="rounded-2xl bg-white p-6">Ainda não há revendas conferidas com estoque no ar. Tem uma loja? <Link to="/vender" className="font-bold underline">Cadastre o CNPJ</Link>.</p>}
      <div className="grid gap-3 sm:grid-cols-2">{q.data?.data.dealers.map((d) => <Link key={d.user_id} to={d.url_path!} className="rounded-2xl bg-white p-5 ring-1 ring-black/5 hover:ring-ink"><span className="flex items-center gap-1 text-lg font-black">{d.name}<BadgeCheck size={18} className="text-[#0a7d1b]" /></span>{d.address && <span className="flex items-center gap-1 text-sm"><MapPin size={14} /> {d.address}</span>}<span className="mt-2 block font-bold">{d.stock} veículo(s)</span></Link>)}</div>
    </div>
  )
}

export function DealerPage() {
  const { slugId = '' } = useParams()
  const id = Number(slugId.split('-').pop())
  const d = useQuery({ queryKey: ['dealer', id], queryFn: () => api<{ data: Advertiser & { stock: number } }>(`/carangos/dealers/${id}`), enabled: id > 0, retry: false })
  const s = useQuery({ queryKey: ['dealer-stock', id], queryFn: () => api<{ data: Card[]; meta: { total: number } }>(`/carangos/search?seller=${id}&per_page=60&sort=recent`), enabled: id > 0 })
  useEffect(() => { if (d.data) document.title = `${d.data.data.name} | Carangos da Quebrada` }, [d.data])
  if (d.error) return <div className="py-16 text-center"><h1 className="text-3xl font-black">Revenda não encontrada</h1><Link to="/revendas" className="btn-dark mt-6">Ver revendas</Link></div>
  const a = d.data?.data
  return (
    <div className="mx-auto max-w-7xl px-3 py-6 sm:px-4">
      {a && (
        <header className="mb-6 rounded-3xl bg-ink p-6 text-paper">
          <h1 className="flex items-center gap-2 text-3xl font-black">{a.name}<BadgeCheck className="text-brand" aria-label="CNPJ conferido" /></h1>
          <p className="text-neutral-300">Revenda com CNPJ conferido · na Carangos desde {a.member_since}</p>
          <div className="mt-3 flex flex-wrap gap-4 text-sm">{a.address && <span className="flex items-center gap-1"><MapPin size={16} className="text-brand" />{a.address}{a.city && `, ${a.city}`}</span>}{a.hours && <span className="flex items-center gap-1"><Clock size={16} className="text-brand" />{a.hours}</span>}<span className="font-bold text-brand">{a.stock} veículo(s) no estoque</span></div>
        </header>
      )}
      <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">{s.isLoading ? Array.from({ length: 4 }, (_, i) => <CardSkeleton key={i} />) : s.data?.data.map((c) => <CarCard key={c.id} c={c} />)}</div>
    </div>
  )
}

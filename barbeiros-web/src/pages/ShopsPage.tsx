import { useState } from 'react'
import { useSearchParams } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { LocateFixed, Search } from 'lucide-react'
import { api, qs } from '@/services/api'
import type { ShopCard as Shop } from '@/services/types'
import { ShopCard } from '@/components/Cards'
import { Empty, ErrorNote, Spinner } from '@/components/Ui'

const CATS: [string, string][] = [['', 'Todos'], ['corte', 'Corte'], ['barba', 'Barba'], ['combo', 'Combo'], ['quimica', 'Química'], ['estetica', 'Estética']]

export function ShopsPage() {
  const [sp, setSp] = useSearchParams()
  const [q, setQ] = useState(sp.get('q') ?? '')
  const params = { q: sp.get('q'), category: sp.get('category'), open_now: sp.get('open_now') === '1', queue: sp.get('fila') === '1', lat: sp.get('lat'), lng: sp.get('lng'),
    sort: sp.get('sort') }
  const r = useQuery({ queryKey: ['bb-shops', sp.toString()], queryFn: () => api<{ data: Shop[]; meta: { total: number } }>(`/barbeiros/barbearias${qs(params)}`, { auth: false }) })
  const set = (k: string, v: string | null) => { const n = new URLSearchParams(sp); if (v) n.set(k, v); else n.delete(k); setSp(n, { replace: true }) }
  const near = () => navigator.geolocation?.getCurrentPosition((p) => { const n = new URLSearchParams(sp); n.set('lat', p.coords.latitude.toFixed(4)); n.set('lng', p.coords.longitude.toFixed(4)); n.set('sort', 'near'); setSp(n) })
  return (
    <>
      <section className="grain bg-ink text-cream">
        <div className="mx-auto max-w-7xl px-4 py-10">
          <p className="kicker text-brand">Marketplace</p>
          <h1 className="display mt-1 text-5xl font-bold">Barbearias</h1>
          <form className="mt-6 flex max-w-2xl gap-2" onSubmit={(e) => { e.preventDefault(); set('q', q.trim() || null) }}>
            <label className="relative flex-1"><Search className="absolute left-3 top-3.5 h-4 w-4 text-cream/40" aria-hidden />
              <input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Nome da barbearia ou bairro" aria-label="Buscar" className="min-h-11 w-full border border-white/15 bg-white/5 pl-9 pr-3 text-cream outline-none focus:border-brand" /></label>
            <button type="submit" className="btn-brass">Buscar</button>
          </form>
        </div>
      </section>
      <div className="sticky top-[68px] z-30 border-b border-line bg-bone/95 backdrop-blur">
        <div className="mx-auto flex max-w-7xl gap-2 overflow-x-auto px-4 py-3">
          {CATS.map(([k, l]) => <button key={k} type="button" onClick={() => set('category', k || null)} className={`chip ${(sp.get('category') ?? '') === k ? 'chip-on' : ''}`}>{l}</button>)}
          <span className="mx-1 w-px shrink-0 bg-line" />
          <button type="button" onClick={() => set('open_now', sp.get('open_now') === '1' ? null : '1')} className={`chip ${sp.get('open_now') === '1' ? 'chip-on' : ''}`}>Aberta agora</button>
          <button type="button" onClick={() => set('fila', sp.get('fila') === '1' ? null : '1')} className={`chip ${sp.get('fila') === '1' ? 'chip-on' : ''}`}>Com fila aberta</button>
          <button type="button" onClick={near} className={`chip ${sp.get('lat') ? 'chip-on' : ''}`}><LocateFixed className="h-3.5 w-3.5" />Perto de mim</button>
          <select value={sp.get('sort') ?? ''} onChange={(e) => set('sort', e.target.value || null)} className="chip pr-2" aria-label="Ordenar">
            <option value="">Melhor avaliadas</option><option value="near">Mais perto</option><option value="new">Novas no app</option>
          </select>
        </div>
      </div>
      <section className="mx-auto max-w-7xl px-4 py-8">
        {r.isLoading ? <Spinner /> : r.error ? <ErrorNote error={r.error} /> : r.data!.data.length ? (
          <>
            <p className="mb-4 text-sm text-neutral-500">{r.data!.meta.total} {r.data!.meta.total === 1 ? 'barbearia' : 'barbearias'}</p>
            <div className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">{r.data!.data.map((s) => <ShopCard key={s.id} s={s} />)}</div>
          </>
        ) : <Empty title="Nenhuma barbearia com esses filtros">Tente tirar algum filtro ou buscar por outro bairro.</Empty>}
      </section>
    </>
  )
}

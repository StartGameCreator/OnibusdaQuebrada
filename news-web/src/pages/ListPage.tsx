import { useEffect, useState, type FormEvent } from 'react'
import { Link, Navigate, useParams, useSearchParams } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { Landmark, MapPin, PlayCircle, Search, X } from 'lucide-react'
import { api } from '@/services/api'
import { Feed, type FeedFilter } from '@/components/Feed'
import { MostRead, PautaCta, StatesGrid } from '@/components/Blocks'
import { AdBanner } from '@/components/Ads'
import { RadioWidget } from '@/components/Widgets'
import { PlacePicker } from '@/components/PlacePicker'
import { usePlaces, useStates, useTowns } from '@/hooks/useMunicipalities'
import { usePlace } from '@/stores/regionStore'
import type { Category, Home } from '@/types'

type Mode = 'category' | 'search' | 'videos' | 'latest' | 'place' | 'national' | 'states'
type Scope = 'municipal' | 'estadual' | 'nacional'
const SCOPES: [Scope | '', string][] = [['', 'Todas as esferas'], ['municipal', 'Municipal'], ['estadual', 'Estadual'], ['nacional', 'Nacional']]

/**
 * Listas em feed: editoria, estado/cidade (IBGE), nacional, últimas, vídeos e busca. Em todas dá para
 * filtrar por estado → cidade e por esfera (municipal, estadual, nacional), pelo endereço (?uf=&cidade=&esfera=).
 */
export function ListPage({ mode }: { mode: Mode }) {
  const { slug, uf: ufParam, id } = useParams()
  const [params, setParams] = useSearchParams()
  const q = params.get('q') ?? ''
  const tag = params.get('tag') ?? ''
  const uf = (mode === 'place' ? ufParam : params.get('uf'))?.toUpperCase() ?? ''
  const town = mode === 'place' ? id ?? '' : params.get('cidade') ?? ''
  const scope = (params.get('esfera') ?? '') as Scope | ''
  const [term, setTerm] = useState(q)
  const [total, setTotal] = useState<number | null>(null)
  useEffect(() => setTerm(q), [q])
  const set = (patch: Record<string, string | null>) => { const n = new URLSearchParams(params); for (const [k, v] of Object.entries(patch)) { if (v) n.set(k, v); else n.delete(k) } setParams(n, { replace: true }) }

  const cats = useQuery({ queryKey: ['categories'], queryFn: () => api<{ data: Category[] }>('/news/categories'), staleTime: 10 * 60_000 })
  const home = useQuery({ queryKey: ['home'], queryFn: () => api<{ data: Home }>('/news/home'), staleTime: 2 * 60_000 })
  const states = useStates().data?.data ?? []
  const towns = useTowns(uf || null).data?.data ?? []
  const places = usePlaces(mode === 'place' ? uf : null).data?.data
  const { place, setPlace } = usePlace()
  const cat = cats.data?.data.find((c) => c.slug === slug)
  const st = states.find((s) => s.uf === uf)
  const tw = towns.find((t) => String(t.id) === town)

  const geo: FeedFilter = { ...(town ? { municipality_id: Number(town) } : uf ? { uf } : {}), ...(scope ? { scope } : {}) }
  const filter: FeedFilter | null =
    mode === 'states' ? null
      : mode === 'category' ? { category: slug, ...geo }
        : mode === 'videos' ? { format: 'video', ...geo }
          : mode === 'place' ? geo
            : mode === 'national' ? { scope: 'nacional' }
              : mode === 'search' ? (q || tag ? { q: q || undefined, tag: tag || undefined, ...geo } : null)
                : geo
  const where = tw ? `${tw.name} - ${uf}` : st?.name ?? uf
  const title = mode === 'category' ? cat?.name ?? 'Editoria' : mode === 'videos' ? 'Vídeos' : mode === 'latest' ? 'Últimas notícias' : mode === 'place' ? where || 'Estado' : mode === 'national' ? 'Nacional' : mode === 'states' ? 'Notícias por estado' : 'Busca'
  const color = mode === 'category' ? cat?.color : undefined
  useEffect(() => { document.title = `${title}${mode !== 'place' && where ? ` · ${where}` : ''} | Notícias da Quebrada` }, [title, where, mode])
  const isHere = place && place.uf === uf && String(place.id ?? '') === town

  const geoBar = mode !== 'national' && mode !== 'states' && (
    <div className="mt-4 space-y-2 rounded-xl bg-mist p-3 dark:bg-neutral-900" role="group" aria-label="Filtrar por lugar (IBGE)">
      {mode === 'place' ? <PlacePicker initialUf={uf} initialId={town} remember={false} /> : (
        <div className="grid gap-2 sm:grid-cols-[1fr_1.4fr]">
          <select aria-label="Estado" className="field" value={uf} onChange={(e) => set({ uf: e.target.value || null, cidade: null })}>
            <option value="">Todos os estados</option>{states.map((s) => <option key={s.uf} value={s.uf}>{s.name} ({s.uf})</option>)}
          </select>
          <select aria-label="Cidade" className="field" value={town} disabled={!uf} onChange={(e) => set({ cidade: e.target.value || null })}>
            <option value="">{uf ? 'Todas as cidades' : 'Escolha o estado'}</option>{towns.map((t) => <option key={t.id} value={t.id}>{t.name}</option>)}
          </select>
        </div>
      )}
      {!town && (
        <div className="flex flex-wrap gap-1.5">
          {SCOPES.map(([k, l]) => <button key={k} onClick={() => set({ esfera: k || null })} aria-pressed={scope === k} className={`rounded-full px-3 py-1.5 text-sm font-bold ${scope === k ? 'bg-ink text-paper dark:bg-paper dark:text-ink' : 'bg-white ring-1 ring-black/10 dark:bg-neutral-800 dark:ring-white/10'}`}>{l}</button>)}
          {(uf || scope) && mode !== 'place' && <button onClick={() => set({ uf: null, cidade: null, esfera: null })} className="inline-flex items-center gap-1 rounded-full px-3 py-1.5 text-sm text-neutral-500 hover:underline"><X size={14} /> Limpar</button>}
        </div>
      )}
    </div>
  )

  return (
    <div className="grid gap-10 lg:grid-cols-[1fr_320px]">
      <div className="min-w-0">
        {mode === 'search' ? (
          <form role="search" onSubmit={(e: FormEvent) => { e.preventDefault(); set({ q: term.trim() || null, tag: null }) }} className="relative">
            <Search className="absolute left-3 top-3.5 text-neutral-400" size={18} aria-hidden="true" />
            <input className="field pl-10 text-lg" autoFocus placeholder="Buscar notícias" value={term} onChange={(e) => setTerm(e.target.value)} aria-label="Buscar notícias" />
            {tag && <p className="mt-2 text-sm">Matérias com a tag <b>#{tag}</b></p>}
            {filter && total !== null && <p className="mt-2 text-sm text-neutral-500">{total} resultado(s){where ? ` em ${where}` : ''}</p>}
          </form>
        ) : (
          <header className="border-b border-black/10 pb-4 dark:border-white/10">
            <p className="text-xs font-extrabold uppercase tracking-widest text-neutral-500">{mode === 'place' ? (tw ? `Município · ${st?.name ?? uf}` : 'Estado') : mode === 'category' ? 'Editoria' : 'Notícias da Quebrada'}</p>
            <h1 className="mt-1 flex items-center gap-3 text-4xl font-black tracking-tight sm:text-5xl">
              <span className="h-10 w-2 rounded-full" style={{ background: color ?? '#FFD500' }} aria-hidden="true" />
              {mode === 'videos' && <PlayCircle size={36} />}{mode === 'place' && <MapPin size={36} className="text-alert" />}{mode === 'national' && <Landmark size={36} />}{title}
            </h1>
            {mode === 'category' && cat?.description && <p className="mt-2 text-neutral-500">{cat.description}</p>}
            {mode === 'national' && <p className="mt-2 text-neutral-500">Notícias que valem para o Brasil todo.</p>}
            {mode === 'place' && !tw && places?.state_total !== undefined && <p className="mt-2 text-neutral-500">{places.state_total} matéria(s) de {st?.name ?? uf} nos últimos 12 meses.</p>}
            {mode === 'place' && uf && !isHere && (
              <button onClick={() => setPlace({ uf, ufName: st?.name ?? uf, id: tw?.id ?? null, name: tw?.name ?? null })} className="mt-3 rounded-lg bg-brand px-3 py-2 text-sm font-bold text-ink">Definir {where} como minha região</button>
            )}
            {geoBar}
            {mode === 'place' && !town && (places?.municipalities?.length ?? 0) > 0 && (
              <div className="mt-3">
                <p className="mb-1.5 text-xs font-bold uppercase tracking-wider text-neutral-500">Cidades com matérias</p>
                <ul className="flex flex-wrap gap-1.5">{places!.municipalities!.map((m) => <li key={m.id}><Link to={`/estado/${uf.toLowerCase()}/${m.id}`} className="inline-flex items-center gap-1 rounded-full bg-white px-3 py-1 text-sm font-semibold ring-1 ring-black/10 hover:ring-brand dark:bg-neutral-800 dark:ring-white/10">{m.name} <span className="text-xs text-neutral-500">{m.total}</span></Link></li>)}</ul>
              </div>
            )}
          </header>
        )}
        {mode === 'search' && geoBar}

        {mode === 'states' ? <div className="mt-6"><StatesGrid /><div className="mt-8 rounded-xl bg-mist p-4 dark:bg-neutral-900"><p className="mb-2 font-bold">Ou escolha direto o estado e a cidade</p><PlacePicker /></div></div>
          : filter && <Feed key={JSON.stringify(filter)} filter={filter} onTotal={setTotal}
            emptyText={mode === 'place' ? `Ainda não há matérias de ${where}.` : mode === 'search' ? 'Nenhuma matéria encontrada.' : 'Ainda não há matérias aqui.'} />}
        {mode === 'place' && <p className="mt-6 text-sm text-neutral-500">Sabe de algo que está acontecendo aí? <Link to="/envie-sua-pauta" className="font-bold underline">Envie sua pauta</Link>.</p>}
      </div>

      <aside className="space-y-8">
        <AdBanner />
        <MostRead items={home.data?.data.most_read ?? []} />
        <RadioWidget />
        <PautaCta />
      </aside>
    </div>
  )
}

/** Endereço antigo /regiao/{id} (lista só do DF e Entorno): manda para /estado/{uf}/{id}. */
export function LegacyRegion() {
  const { id } = useParams()
  const q = useQuery({ queryKey: ['municipalities'], queryFn: () => api<{ data: { id: number; uf: string }[] }>('/municipalities'), staleTime: 3_600_000 })
  if (q.isLoading) return null
  const m = q.data?.data.find((x) => String(x.id) === id)
  return <Navigate to={m ? `/estado/${m.uf.toLowerCase()}/${m.id}` : '/estados'} replace />
}

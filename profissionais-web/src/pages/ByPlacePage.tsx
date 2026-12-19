import { useEffect, useState } from 'react'
import { Link, useSearchParams } from 'react-router'
import { keepPreviousData, useInfiniteQuery } from '@tanstack/react-query'
import { Loader2, MapPinned, Search, X } from 'lucide-react'
import { api } from '@/services/api'
import { savedPlace, useCatalog, useUfCities } from '@/lib'
import { ProCard } from '@/components/ProCard'
import { PRESENCE, type Presence } from '@/components/Presence'
import type { ProCard as Card } from '@/types'

type Row = Card & { presence: Presence }
interface Resp { data: Row[]; meta: { counts: Record<Presence, number>; total: number; page: number; last_page: number } }
const ORDER: Presence[] = ['online', 'busy', 'offline']

/**
 * Busca por estado ou cidade (lista do IBGE). Resultado em 3 blocos, nesta ordem:
 * online (bolinha verde), em atendimento (amarela: online, mas cumprindo um serviço) e off-line (vermelha).
 */
export function ByPlacePage() {
  const cat = useCatalog()
  const [sp, setSp] = useSearchParams()
  const saved = savedPlace()
  const uf = sp.get('uf') ?? (sp.get('municipio') ? '' : saved?.uf ?? 'DF')
  const mun = sp.get('municipio') ?? ''
  const areaSlug = sp.get('area') ?? ''
  const category = sp.get('servico') ?? ''
  const q = sp.get('q') ?? ''
  const presence = (sp.get('situacao') ?? '') as Presence | ''
  const verified = sp.get('verificados') === '1'
  const [text, setText] = useState(q)
  const set = (patch: Record<string, string | null>) => {
    const n = new URLSearchParams(sp)
    for (const [k, v] of Object.entries(patch)) { if (v) n.set(k, v); else n.delete(k) }
    setSp(n, { replace: true })
  }
  const cities = useUfCities(uf)
  const area = cat?.areas.find((a) => a.slug === areaSlug)
  const ufName = cat?.ufs.find((u) => u.uf === uf)?.name ?? uf
  const city = cities?.find((c) => String(c.id) === mun)

  const params = new URLSearchParams()
  if (mun) params.set('municipality_id', mun); else if (uf) params.set('uf', uf)
  if (category || areaSlug) params.set('category', category || areaSlug)
  if (q) params.set('q', q)
  if (verified) params.set('verified', '1')
  if (presence) params.set('presence', presence)
  const qs = params.toString()

  const res = useInfiniteQuery({
    queryKey: ['by-place', qs], enabled: !!(uf || mun), placeholderData: keepPreviousData, refetchInterval: 60_000,
    queryFn: ({ pageParam }) => api<Resp>(`/profissionais/by-place?${qs}&page=${pageParam}`),
    initialPageParam: 1, getNextPageParam: (last) => (last.meta.page < last.meta.last_page ? last.meta.page + 1 : undefined),
  })
  const rows = res.data?.pages.flatMap((p) => p.data) ?? []
  const counts = res.data?.pages[0]?.meta.counts
  const place = city ? `${city.name} - ${uf}` : ufName

  useEffect(() => { document.title = `Profissionais em ${place || 'sua cidade'} | Profissionais da Quebrada` }, [place])

  const sel = 'min-h-11 w-full rounded-xl border border-black/15 bg-white px-3 text-sm font-semibold'
  return (
    <div className="mx-auto max-w-5xl px-3 py-6 sm:px-4">
      <h1 className="text-3xl font-black tracking-tight">Profissionais por estado ou cidade</h1>
      <p className="text-neutral-600">Primeiro quem está online, depois os indisponíveis (online, mas em atendimento) e, por último, quem está off-line.</p>

      <form role="search" aria-label="Buscar por estado ou cidade" onSubmit={(e) => { e.preventDefault(); set({ q: text.trim() || null }) }} className="mt-4 grid gap-2 rounded-3xl bg-white p-3 shadow-[var(--shadow-fluent)] sm:grid-cols-2 lg:grid-cols-4">
        <label className="text-xs font-bold text-neutral-600">Estado (IBGE)
          <select value={uf} onChange={(e) => set({ uf: e.target.value || null, municipio: null })} className={`${sel} mt-1`}>
            <option value="">Escolha</option>
            {cat?.ufs.map((u) => <option key={u.uf} value={u.uf}>{u.uf} · {u.name}</option>)}
          </select>
        </label>
        <label className="text-xs font-bold text-neutral-600">Cidade (IBGE)
          <select value={mun} onChange={(e) => set({ municipio: e.target.value || null, uf })} disabled={!uf} className={`${sel} mt-1 disabled:opacity-50`}>
            <option value="">Todo o estado</option>
            {cities?.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
          </select>
        </label>
        <label className="text-xs font-bold text-neutral-600">Área
          <select value={areaSlug} onChange={(e) => set({ area: e.target.value || null, servico: null })} className={`${sel} mt-1`}>
            <option value="">Todas</option>
            {cat?.areas.map((a) => <option key={a.slug} value={a.slug}>{a.name}</option>)}
          </select>
        </label>
        <label className="text-xs font-bold text-neutral-600">Serviço
          <select value={category} onChange={(e) => set({ servico: e.target.value || null })} disabled={!area} className={`${sel} mt-1 disabled:opacity-50`}>
            <option value="">{area ? 'Todos' : 'Escolha a área'}</option>
            {area?.children.map((c) => <option key={c.slug} value={c.slug}>{c.name}</option>)}
          </select>
        </label>
        <div className="flex items-center gap-2 rounded-xl border border-black/15 px-3 sm:col-span-2 lg:col-span-3"><Search size={18} className="text-neutral-500" /><input value={text} onChange={(e) => setText(e.target.value)} placeholder="Nome ou serviço (opcional)" aria-label="Nome ou serviço" className="min-h-11 w-full bg-transparent text-sm outline-none" />{q && <button type="button" aria-label="Limpar" onClick={() => { setText(''); set({ q: null }) }}><X size={16} /></button>}</div>
        <button className="min-h-11 rounded-xl bg-ink font-bold text-brand">Buscar</button>
      </form>

      {/* Filtro por situação, com os totais */}
      <div className="mt-4 flex flex-wrap items-center gap-2" role="group" aria-label="Situação">
        <button onClick={() => set({ situacao: null })} aria-pressed={!presence} className={`min-h-10 rounded-full px-3 text-sm font-bold ${!presence ? 'bg-ink text-brand' : 'bg-white ring-1 ring-black/10'}`}>Todos{counts ? ` (${(counts.online + counts.busy + counts.offline).toLocaleString('pt-BR')})` : ''}</button>
        {ORDER.map((k) => (
          <button key={k} onClick={() => set({ situacao: presence === k ? null : k })} aria-pressed={presence === k} className={`inline-flex min-h-10 items-center gap-1.5 rounded-full px-3 text-sm font-bold ${presence === k ? 'ring-2 ring-ink' : 'ring-1 ring-black/10'}`} style={{ background: PRESENCE[k].bg, color: PRESENCE[k].text }}>
            <span className="size-2.5 rounded-full" style={{ background: PRESENCE[k].color }} aria-hidden />{PRESENCE[k].label}{counts ? ` (${counts[k].toLocaleString('pt-BR')})` : ''}
          </button>
        ))}
        <label className="inline-flex min-h-10 items-center gap-2 rounded-full bg-white px-3 text-sm font-semibold ring-1 ring-black/10"><input type="checkbox" checked={verified} onChange={(e) => set({ verificados: e.target.checked ? '1' : null })} className="size-4 accent-ink" /> Só verificados</label>
        <Link to={`/mapa?${uf ? `uf=${uf}` : ''}${mun ? `&municipality_id=${mun}` : ''}`} className="ml-auto inline-flex min-h-10 items-center gap-1 rounded-full bg-white px-3 text-sm font-bold ring-1 ring-black/10"><MapPinned size={16} /> Ver no mapa</Link>
      </div>

      <div className="mt-5" aria-live="polite">
        {!uf && !mun ? <p className="rounded-3xl bg-white p-6 text-neutral-600">Escolha um estado para ver os profissionais.</p>
          : res.isLoading ? <div className="space-y-3">{[0, 1, 2].map((i) => <div key={i} className="h-28 animate-pulse rounded-3xl bg-white" />)}</div>
          : res.isError ? <p role="alert" className="rounded-3xl bg-red-50 p-4 text-red-800">{(res.error as Error).message}</p>
          : !rows.length ? (
            <div className="rounded-3xl bg-white p-6 text-neutral-700">
              <p className="font-bold">Nenhum profissional {presence ? `${PRESENCE[presence].label.toLowerCase()} ` : ''}cadastrado em {place} com esses filtros.</p>
              <p className="mt-1 text-sm">Tente outra cidade do estado, outra área ou deixe seu pedido: profissionais da região recebem.</p>
              <Link to="/pedir" className="mt-3 inline-flex min-h-10 items-center rounded-xl bg-ink px-4 font-bold text-brand">Pedir orçamento grátis</Link>
            </div>
          ) : (
            <ol className="space-y-3">
              {rows.map((p, i) => {
                const head = i === 0 || rows[i - 1].presence !== p.presence
                const k = p.presence
                return (
                  <li key={p.id}>
                    {head && (
                      <h2 className={`mb-2 flex items-center gap-2 text-lg font-black ${i ? 'mt-6' : ''}`}>
                        <span className="size-3.5 rounded-full" style={{ background: PRESENCE[k].color }} aria-hidden />
                        {PRESENCE[k].label}
                        <span className="text-sm font-semibold text-neutral-500">{counts ? `${counts[k].toLocaleString('pt-BR')} · ` : ''}{PRESENCE[k].hint}</span>
                      </h2>
                    )}
                    <ProCard p={p} wide />
                  </li>
                )
              })}
            </ol>
          )}
        {res.hasNextPage && <button onClick={() => void res.fetchNextPage()} disabled={res.isFetchingNextPage} className="mx-auto mt-5 flex min-h-11 items-center gap-2 rounded-xl bg-white px-5 font-bold ring-1 ring-black/10">{res.isFetchingNextPage && <Loader2 size={16} className="animate-spin" />} Carregar mais</button>}
      </div>
      <p className="mt-6 text-xs text-neutral-500">“Online” é quem ligou “Estou disponível” e está com sinal. “Indisponível” é quem está online, mas marcou que está em atendimento (ou tem um serviço aceito acontecendo agora). A lista se atualiza a cada minuto. Cidades e estados pelo cadastro do IBGE.</p>
    </div>
  )
}

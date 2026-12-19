import { useMemo, useState } from 'react'
import { useQuery, keepPreviousData } from '@tanstack/react-query'
import { useSearchParams } from 'react-router'
import { ChevronRight, X } from 'lucide-react'
import { api } from '@/services/api'
import { fold, useCatalog, useUfCities } from '@/lib'
import type { Facets } from '@/types'

/**
 * Filtro em cascata do catálogo: Segmento (padrão PNAB/MinC) › Atuação › Estado › Cidade › Região.
 * Estado e Cidade usam a lista oficial do IBGE (todas as UFs e todos os municípios da UF); quem tem
 * perfis aparece primeiro, com a quantidade, já considerando as outras escolhas.
 * Trocar uma etapa limpa as etapas que dependem dela.
 */
export function CascadeFilter() {
  const c = useCatalog()
  const [params, setParams] = useSearchParams()
  const qs = new URLSearchParams(params)
  qs.delete('page'); qs.delete('sort')
  const f = useQuery({ queryKey: ['facets', qs.toString()], queryFn: () => api<{ data: Facets }>(`/cultura/artists/facets?${qs}`), placeholderData: keepPreviousData }).data?.data
  const pick = (k: string, v: string | null, clear: string[] = []) => {
    const p = new URLSearchParams(params)
    if (v) p.set(k, v); else p.delete(k)
    for (const x of clear) p.delete(x)
    p.delete('page')
    setParams(p)
  }
  const segment = params.get('segment')
  const kind = params.get('kind')
  const uf = params.get('uf')
  const city = params.get('municipality_id')
  const region = params.get('region_id')
  const [cityQ, setCityQ] = useState('')
  const ibgeCities = useUfCities(uf)
  // Estados: todos os do IBGE, com a contagem de perfis (0 também aparece, para quem busca a própria UF)
  const ufs = useMemo(() => {
    const n = new Map((f?.ufs ?? []).map((u) => [u.uf, u.count]))
    return (c?.ufs ?? []).map((u) => ({ uf: u.uf, name: u.name, count: n.get(u.uf) ?? 0 })).sort((a, b) => b.count - a.count || a.name.localeCompare(b.name, 'pt-BR'))
  }, [c, f])
  // Cidades: com UF escolhida, todas as do IBGE daquela UF (busca sem acento); sem UF, só as que têm perfis
  const cities = useMemo(() => {
    const n = new Map((f?.municipalities ?? []).map((m) => [m.id, m.count]))
    const base = uf && ibgeCities ? ibgeCities.map((m) => ({ id: m.id, name: m.name, uf: m.uf, count: n.get(m.id) ?? 0 })) : (f?.municipalities ?? [])
    const t = fold(cityQ.trim())
    return base.filter((m) => !t || fold(m.name).includes(t) || String(m.id) === city).sort((a, b) => b.count - a.count || a.name.localeCompare(b.name, 'pt-BR'))
  }, [f, uf, ibgeCities, cityQ, city])
  const kinds = (f?.kinds ?? []).filter((k) => !segment || k.segment === segment || k.key === kind)
  const label = 'flex min-w-0 flex-1 flex-col text-[11px] font-extrabold uppercase tracking-widest text-neutral-500'
  const sel = 'field mt-1 min-h-11 text-sm font-semibold normal-case tracking-normal text-ink'
  const crumbs: [string, string, string[]][] = []
  if (segment) crumbs.push([c?.segments[segment] ?? segment, 'segment', ['kind']])
  if (kind) crumbs.push([c?.kinds[kind] ?? kind, 'kind', []])
  if (uf) crumbs.push([c?.ufs.find((x) => x.uf === uf)?.name ?? uf, 'uf', ['municipality_id', 'region_id']])
  if (city) crumbs.push([ibgeCities?.find((m) => String(m.id) === city)?.name ?? f?.municipalities.find((m) => String(m.id) === city)?.name ?? 'Cidade', 'municipality_id', ['region_id']])
  if (region) crumbs.push([f?.regions.find((r) => String(r.id) === region)?.name ?? 'Região', 'region_id', []])

  return (
    <section aria-label="Filtrar por perfil cultural e lugar" className="rounded-3xl bg-white p-4 ring-1 ring-black/5">
      <div className="flex flex-col gap-2 lg:flex-row">
        <label className={label}>1. Segmento cultural
          <select value={segment ?? ''} onChange={(e) => pick('segment', e.target.value || null, ['kind'])} className={sel}>
            <option value="">Todos os segmentos</option>
            {(f?.segments ?? []).map((s) => <option key={s.key} value={s.key}>{s.label} ({s.count})</option>)}
            {segment && !f?.segments.some((s) => s.key === segment) && <option value={segment}>{c?.segments[segment]}</option>}
          </select>
        </label>
        <ChevronRight className="mt-7 hidden shrink-0 text-neutral-300 lg:block" />
        <label className={label}>2. Atuação
          <select value={kind ?? ''} onChange={(e) => pick('kind', e.target.value || null)} className={sel}>
            <option value="">{segment ? 'Todas deste segmento' : 'Todas as atuações'}</option>
            {kinds.map((k) => <option key={k.key} value={k.key}>{k.label} ({k.count})</option>)}
          </select>
        </label>
        <ChevronRight className="mt-7 hidden shrink-0 text-neutral-300 lg:block" />
        <label className={label}>3. Estado
          <select value={uf ?? ''} onChange={(e) => pick('uf', e.target.value || null, ['municipality_id', 'region_id'])} className={sel}>
            <option value="">Todos os estados</option>
            {ufs.map((u) => <option key={u.uf} value={u.uf}>{u.name}{u.count ? ` (${u.count})` : ''}</option>)}
          </select>
        </label>
        <ChevronRight className="mt-7 hidden shrink-0 text-neutral-300 lg:block" />
        <label className={label}>4. Cidade
          {uf && (ibgeCities?.length ?? 0) > 30 && <input value={cityQ} onChange={(e) => setCityQ(e.target.value)} placeholder={`Buscar entre ${ibgeCities?.length} cidades`} aria-label="Buscar cidade" className="field mt-1 min-h-9 text-xs font-normal normal-case tracking-normal" />}
          <select value={city ?? ''} onChange={(e) => { setCityQ(''); pick('municipality_id', e.target.value || null, ['region_id']) }} className={sel}>
            <option value="">{uf ? 'Todas do estado' : 'Todas as cidades'}</option>
            {cities.map((m) => <option key={m.id} value={m.id}>{m.name}{!uf && ` - ${m.uf}`}{m.count ? ` (${m.count})` : ''}</option>)}
          </select>
        </label>
        {city && !!f?.regions.length && <>
          <ChevronRight className="mt-7 hidden shrink-0 text-neutral-300 lg:block" />
          <label className={label}>5. Região
            <select value={region ?? ''} onChange={(e) => pick('region_id', e.target.value || null)} className={sel}>
              <option value="">Todas as regiões</option>
              {f.regions.map((r) => <option key={r.id} value={r.id}>{r.name} ({r.count})</option>)}
            </select>
          </label>
        </>}
      </div>
      {crumbs.length > 0 && (
        <nav aria-label="Filtros escolhidos" className="mt-3 flex flex-wrap items-center gap-1.5 text-sm">
          {crumbs.map(([t, k, clear], i) => <span key={k} className="inline-flex items-center gap-1">{i > 0 && <ChevronRight size={14} className="text-neutral-400" />}<button onClick={() => pick(k, null, clear)} className="inline-flex items-center gap-1 rounded-full bg-ink px-3 py-1 font-bold text-brand" aria-label={`Tirar filtro ${t}`}>{t}<X size={12} /></button></span>)}
          <button onClick={() => { const p = new URLSearchParams(params); for (const k of ['segment', 'kind', 'uf', 'municipality_id', 'region_id', 'page']) p.delete(k); setParams(p) }} className="ml-1 text-xs underline">limpar</button>
        </nav>
      )}
      <p className="mt-2 text-xs text-neutral-500">Segmentos conforme a lista oficial do padrão de dados da Política Nacional Aldir Blanc (MinC). Estados e cidades pela lista oficial do IBGE. Os números são de perfis cadastrados aqui.</p>
    </section>
  )
}

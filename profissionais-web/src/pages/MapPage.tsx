import { useEffect, useMemo, useRef, useState } from 'react'
import { Link, useSearchParams } from 'react-router'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import maplibregl, { type GeoJSONSource, type Map as MlMap } from 'maplibre-gl'
import 'maplibre-gl/dist/maplibre-gl.css'
import { Crosshair, Loader2, MapPin, MessageCircle, RefreshCw, Search, X } from 'lucide-react'
import { api, API_URL } from '@/services/api'
import { useCatalog, useUfCities, ago } from '@/lib'
import { DF_CENTER, LABEL_FONT, mapStyle } from '@/mapStyle'
import { Avatar, Stars, VerifiedBadge } from '@/components/Bits'
import { readGps } from '@/components/IbgeLocation'
import type { ProCard } from '@/types'
import { PRESENCE, type Presence } from '@/components/Presence'

type OnlinePro = ProCard & { lat: number; lng: number; area: string | null; area_slug: string | null; online_since: string | null; whatsapp_available: boolean; distance_km: number | null; from_price: number | null; presence: Presence; approx_m: number | null; point_basis: 'live' | 'area' | 'city'; last_active_at: string | null }
interface Resp { data: OnlinePro[]; meta: { count: number; counts: Record<Presence, number>; refresh_seconds: number; max: number; offline_max: number } }
const ALL: Presence[] = ['online', 'busy', 'offline']

const RADII = [2, 5, 10, 25, 50]
const ONLINE = PRESENCE.online.color
const BUSY = PRESENCE.busy.color
const OFF = PRESENCE.offline.color

/** Espalha quem cai no mesmo ponto arredondado (~300 m), sem sair da área aproximada. */
const spread = (p: OnlinePro): [number, number] => { const k = p.point_basis === 'city' ? 0.004 : 0.0011; return [p.lng + (((p.id * 37) % 7) - 3) * k, p.lat + (((p.id * 53) % 7) - 3) * k] }

/**
 * Mapa de quem está online agora ("Estou disponível"). Busca por área/serviço, estado e município do
 * IBGE, nome/serviço, verificados e "perto de mim" com raio. Atualiza sozinho a cada 30 s.
 * A posição mostrada é aproximada (~1 km); a distância vem do servidor, calculada com o ponto real.
 */
export function MapPage() {
  const cat = useCatalog()
  const [sp, setSp] = useSearchParams()
  const f = {
    area: sp.get('area') ?? '', category: sp.get('servico') ?? '', uf: sp.get('uf') ?? '', municipality_id: sp.get('municipality_id') ?? '',
    q: sp.get('q') ?? '', verified: sp.get('verificados') === '1', radius: Number(sp.get('raio') ?? 10),
    status: (sp.get('situacao') ?? 'online,busy,offline').split(',').filter((x): x is Presence => (ALL as string[]).includes(x)),
  }
  const [view, setView] = useState<'map' | 'list'>('map')
  const set = (patch: Record<string, string | null>) => {
    const n = new URLSearchParams(sp)
    for (const [k, v] of Object.entries(patch)) { if (v) n.set(k, v); else n.delete(k) }
    setSp(n, { replace: true })
  }
  const cities = useUfCities(f.uf)
  const [me, setMe] = useState<{ lat: number; lng: number } | null>(null)
  const [gpsErr, setGpsErr] = useState('')
  const [locating, setLocating] = useState(false)
  const [text, setText] = useState(f.q)
  const [sel, setSel] = useState<number | null>(null)

  const area = cat?.areas.find((a) => a.slug === f.area)
  const qs = useMemo(() => {
    const p = new URLSearchParams()
    const c = f.category || f.area
    if (c) p.set('category', c)
    if (f.q) p.set('q', f.q)
    if (f.verified) p.set('verified', '1')
    p.set('status', (f.status.length ? f.status : ALL).join(','))
    if (me) { p.set('near_lat', me.lat.toFixed(3)); p.set('near_lng', me.lng.toFixed(3)); p.set('radius_km', String(f.radius)) }
    else if (f.municipality_id) { p.set('municipality_id', f.municipality_id); p.set('radius_km', String(f.radius)) }
    else if (f.uf) p.set('uf', f.uf)
    return p.toString()
  }, [f.category, f.area, f.q, f.verified, f.uf, f.municipality_id, f.radius, f.status.join(), me])

  const q = useQuery({ queryKey: ['online-map', qs], queryFn: () => api<Resp>(`/profissionais/online?${qs}`), placeholderData: keepPreviousData, refetchInterval: 30_000 })
  const list = useMemo(() => q.data?.data ?? [], [q.data])
  const counts = q.data?.meta.counts
  const toggle = (k: Presence) => { const n = f.status.includes(k) ? f.status.filter((x) => x !== k) : [...f.status, k]; set({ situacao: n.length && n.length < 3 ? ALL.filter((x) => n.includes(x)).join(',') : null }) }
  const picked = list.find((p) => p.id === sel) ?? null

  const nearMe = async () => {
    setGpsErr(''); setLocating(true)
    try { const g = await readGps(); setMe({ lat: g.lat, lng: g.lng }); set({ municipality_id: null }) } catch (e) { setGpsErr((e as Error).message) } finally { setLocating(false) }
  }

  // Mapa
  const el = useRef<HTMLDivElement>(null)
  const map = useRef<MlMap | null>(null)
  const [ready, setReady] = useState(false)
  useEffect(() => {
    if (!el.current) return
    const m = new maplibregl.Map({ container: el.current, style: mapStyle(), center: DF_CENTER, zoom: 9, attributionControl: { compact: true } })
    map.current = m
    m.addControl(new maplibregl.NavigationControl({ showCompass: false }), 'top-right')
    m.on('load', () => {
      m.addSource('pros', { type: 'geojson', data: { type: 'FeatureCollection', features: [] }, cluster: true, clusterRadius: 44, clusterMaxZoom: 14 })
      m.addSource('me', { type: 'geojson', data: { type: 'FeatureCollection', features: [] } })
      m.addLayer({ id: 'me-area', type: 'fill', source: 'me', filter: ['==', '$type', 'Polygon'], paint: { 'fill-color': '#2563eb', 'fill-opacity': 0.08 } })
      m.addLayer({ id: 'me-line', type: 'line', source: 'me', filter: ['==', '$type', 'Polygon'], paint: { 'line-color': '#2563eb', 'line-width': 2, 'line-dasharray': [2, 2] } })
      m.addLayer({ id: 'me-dot', type: 'circle', source: 'me', filter: ['==', '$type', 'Point'], paint: { 'circle-radius': 8, 'circle-color': '#2563eb', 'circle-stroke-color': '#fff', 'circle-stroke-width': 3 } })
      m.addLayer({ id: 'clusters', type: 'circle', source: 'pros', filter: ['has', 'point_count'], paint: { 'circle-color': '#171717', 'circle-radius': ['step', ['get', 'point_count'], 18, 10, 24, 50, 30], 'circle-stroke-color': ONLINE, 'circle-stroke-width': 3 } })
      m.addLayer({ id: 'cluster-count', type: 'symbol', source: 'pros', filter: ['has', 'point_count'], layout: { 'text-field': ['get', 'point_count_abbreviated'], 'text-font': LABEL_FONT, 'text-size': 13 }, paint: { 'text-color': '#ffffff' } })
      m.addLayer({ id: 'pro-halo', type: 'circle', source: 'pros', filter: ['!', ['has', 'point_count']], paint: { 'circle-radius': 15, 'circle-color': ['match', ['get', 'p'], 'busy', BUSY, 'offline', OFF, ONLINE], 'circle-opacity': ['match', ['get', 'p'], 'offline', 0, 0.2] } })
      m.addLayer({ id: 'pro', type: 'circle', source: 'pros', filter: ['!', ['has', 'point_count']], paint: { 'circle-radius': ['case', ['boolean', ['feature-state', 'sel'], false], 11, ['match', ['get', 'p'], 'offline', 6, 8]], 'circle-color': ['match', ['get', 'p'], 'busy', BUSY, 'offline', OFF, ONLINE], 'circle-stroke-color': '#fff', 'circle-stroke-width': 2 } })
      m.on('click', 'clusters', async (e) => {
        const ft = e.features?.[0]
        if (!ft) return
        const zoom = await (m.getSource('pros') as GeoJSONSource).getClusterExpansionZoom(ft.properties.cluster_id as number)
        m.easeTo({ center: (ft.geometry as GeoJSON.Point).coordinates as [number, number], zoom })
      })
      m.on('click', 'pro', (e) => { const id = Number(e.features?.[0]?.properties?.id); if (id) setSel(id) })
      for (const l of ['clusters', 'pro']) {
        m.on('mouseenter', l, () => { m.getCanvas().style.cursor = 'pointer' })
        m.on('mouseleave', l, () => { m.getCanvas().style.cursor = '' })
      }
      setReady(true)
    })
    return () => { m.remove(); map.current = null }
  }, [])

  // Pontos (a cada atualização) — e enquadra quando o filtro muda
  const lastFit = useRef('')
  useEffect(() => {
    const m = map.current
    if (!m || !ready || !q.data) return
    ;(m.getSource('pros') as GeoJSONSource).setData({ type: 'FeatureCollection', features: list.map((p) => ({ type: 'Feature', id: p.id, properties: { id: p.id, p: p.presence }, geometry: { type: 'Point', coordinates: spread(p) } })) })
    if (lastFit.current !== qs && !q.isPlaceholderData) {
      lastFit.current = qs
      const pts = list.map(spread)
      if (me) pts.push([me.lng, me.lat])
      if (pts.length === 1) m.easeTo({ center: pts[0], zoom: 13 })
      else if (pts.length > 1) {
        const b = pts.reduce((acc, c) => acc.extend(c), new maplibregl.LngLatBounds(pts[0], pts[0]))
        m.fitBounds(b, { padding: 60, maxZoom: 14 })
      }
    }
  }, [q.data, ready, qs, me, list, q.isPlaceholderData])

  // Destaque do selecionado
  useEffect(() => {
    const m = map.current
    if (!m || !ready) return
    for (const p of list) m.setFeatureState({ source: 'pros', id: p.id }, { sel: p.id === sel })
    if (picked) m.easeTo({ center: spread(picked), zoom: Math.max(m.getZoom(), 14) })
  }, [sel, ready, list, picked])

  // Minha posição + raio
  useEffect(() => {
    const m = map.current
    if (!m || !ready) return
    const src = m.getSource('me') as GeoJSONSource
    if (!me) { src.setData({ type: 'FeatureCollection', features: [] }); return }
    const r = f.radius * 1000
    const ring = Array.from({ length: 65 }, (_, k) => { const a = (k / 64) * 2 * Math.PI; return [me.lng + (r * Math.sin(a)) / (111320 * Math.cos((me.lat * Math.PI) / 180)), me.lat + (r * Math.cos(a)) / 111320] })
    src.setData({ type: 'FeatureCollection', features: [
      { type: 'Feature', properties: {}, geometry: { type: 'Polygon', coordinates: [ring] } },
      { type: 'Feature', properties: {}, geometry: { type: 'Point', coordinates: [me.lng, me.lat] } },
    ] })
  }, [me, f.radius, ready])

  useEffect(() => { document.title = 'Mapa dos profissionais: online, indisponível e off-line | Profissionais da Quebrada' }, [])

  const selCls = 'min-h-11 rounded-xl border border-black/15 bg-white px-3 text-sm font-semibold'
  return (
    <div className="mx-auto max-w-7xl px-3 py-5 sm:px-4">
      <div className="mb-4 flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="text-3xl font-black tracking-tight">Profissionais no mapa</h1>
          <p className="text-neutral-600">Verde: online e livre. Amarelo: indisponível (online, mas em atendimento). Vermelho: off-line. Posições aproximadas.</p>
        </div>
        <p className="flex items-center gap-1.5 text-sm text-neutral-600" aria-live="polite">{q.isFetching ? <Loader2 size={15} className="animate-spin" /> : <RefreshCw size={15} />}<b className="text-ink">{q.data?.meta.count ?? 0}</b> no filtro · atualiza a cada 30 s</p>
      </div>

      <form role="search" aria-label="Filtrar mapa" onSubmit={(e) => { e.preventDefault(); set({ q: text.trim() || null }) }} className="mb-3 grid gap-2 rounded-3xl bg-white p-3 shadow-[var(--shadow-fluent)] sm:grid-cols-2 lg:grid-cols-[1.3fr_1fr_1fr_0.8fr_1fr]">
        <div className="flex items-center gap-2 rounded-xl border border-black/15 px-3"><Search size={18} className="text-neutral-500" /><input value={text} onChange={(e) => setText(e.target.value)} placeholder="Nome ou serviço (ex.: eletricista)" aria-label="Buscar por nome ou serviço" className="min-h-11 w-full bg-transparent text-sm outline-none" /></div>
        <select aria-label="Área" value={f.area} onChange={(e) => set({ area: e.target.value || null, servico: null })} className={selCls}>
          <option value="">Todas as áreas</option>
          {cat?.areas.map((a) => <option key={a.slug} value={a.slug}>{a.name}</option>)}
        </select>
        <select aria-label="Serviço" value={f.category} onChange={(e) => set({ servico: e.target.value || null })} disabled={!area} className={`${selCls} disabled:opacity-50`}>
          <option value="">{area ? 'Todos os serviços' : 'Escolha a área'}</option>
          {area?.children.map((c) => <option key={c.slug} value={c.slug}>{c.name}</option>)}
        </select>
        <select aria-label="Estado (IBGE)" value={f.uf} onChange={(e) => { setMe(null); set({ uf: e.target.value || null, municipality_id: null }) }} className={selCls}>
          <option value="">Brasil</option>
          {cat?.ufs.map((u) => <option key={u.uf} value={u.uf}>{u.uf} · {u.name}</option>)}
        </select>
        <select aria-label="Município (IBGE)" value={f.municipality_id} onChange={(e) => { setMe(null); set({ municipality_id: e.target.value || null }) }} disabled={!f.uf} className={`${selCls} disabled:opacity-50`}>
          <option value="">{f.uf ? 'Todos os municípios' : 'Escolha o estado'}</option>
          {cities?.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
        </select>
        <div className="flex flex-wrap items-center gap-2 sm:col-span-2 lg:col-span-5" role="group" aria-label="Situação">
          {ALL.map((k) => { const on = f.status.length === 0 || f.status.includes(k); return (
            <button key={k} type="button" onClick={() => toggle(k)} aria-pressed={on} className={`inline-flex min-h-10 items-center gap-1.5 rounded-full px-3 text-sm font-bold ${on ? 'ring-2 ring-ink' : 'opacity-60 ring-1 ring-black/10'}`} style={{ background: on ? PRESENCE[k].bg : '#fff', color: PRESENCE[k].text }}>
              <span className="size-2.5 rounded-full" style={{ background: PRESENCE[k].color }} aria-hidden />{PRESENCE[k].label}{counts ? ` (${counts[k].toLocaleString('pt-BR')})` : ''}
            </button>
          ) })}
        </div>
        <div className="flex flex-wrap items-center gap-2 sm:col-span-2 lg:col-span-5">
          <button type="button" onClick={() => void (me ? setMe(null) : nearMe())} aria-pressed={!!me} className={`inline-flex min-h-10 items-center gap-1.5 rounded-full px-3 text-sm font-bold ${me ? 'bg-[#2563eb] text-white' : 'border border-black/15 bg-white'}`}>
            {locating ? <Loader2 size={16} className="animate-spin" /> : me ? <X size={16} /> : <Crosshair size={16} />} {me ? 'Perto de mim (ligado)' : 'Perto de mim'}
          </button>
          {(me || f.municipality_id) && <div className="flex items-center gap-1" role="group" aria-label="Raio">
            <span className="text-sm text-neutral-600">Raio:</span>
            {RADII.map((r) => <button key={r} type="button" onClick={() => set({ raio: String(r) })} aria-pressed={f.radius === r} className={`min-h-9 rounded-full px-2.5 text-sm font-bold ${f.radius === r ? 'bg-ink text-brand' : 'bg-black/5'}`}>{r} km</button>)}
          </div>}
          <label className="inline-flex min-h-10 items-center gap-2 rounded-full border border-black/15 px-3 text-sm font-semibold"><input type="checkbox" checked={f.verified} onChange={(e) => set({ verificados: e.target.checked ? '1' : null })} className="size-4 accent-ink" /> Só verificados</label>
          {f.q && <button type="button" onClick={() => { setText(''); set({ q: null }) }} className="inline-flex min-h-10 items-center gap-1 rounded-full bg-black/5 px-3 text-sm font-semibold">“{f.q}” <X size={14} /></button>}
          <button className="ml-auto min-h-10 rounded-xl bg-ink px-4 text-sm font-bold text-brand">Buscar</button>
        </div>
        {gpsErr && <p role="alert" className="text-sm text-alert sm:col-span-2 lg:col-span-5">{gpsErr}</p>}
      </form>

      <div className="mb-3 grid grid-cols-2 gap-1 rounded-xl bg-black/5 p-1 lg:hidden" role="tablist" aria-label="Ver como">
        {(['map', 'list'] as const).map((v) => <button key={v} role="tab" aria-selected={view === v} onClick={() => setView(v)} className={`min-h-10 rounded-lg text-sm font-bold ${view === v ? 'bg-white shadow' : ''}`}>{v === 'map' ? 'Mapa' : `Lista (${list.length})`}</button>)}
      </div>
      <div className="grid gap-4 lg:grid-cols-[1fr_360px]">
        <div className={`relative ${view === 'list' ? 'max-lg:hidden' : ''}`}>
          <div ref={el} className="h-[62vh] min-h-[380px] w-full overflow-hidden rounded-3xl bg-neutral-200" role="application" aria-label="Mapa dos profissionais" />
          {picked && <div className="absolute inset-x-2 bottom-2 sm:left-auto sm:right-3 sm:w-96"><Picked p={picked} onClose={() => setSel(null)} /></div>}
          {q.data && !list.length && <div className="pointer-events-none absolute inset-x-0 top-4 mx-auto w-fit rounded-full bg-white px-4 py-2 text-sm font-semibold shadow">Ninguém com esses filtros nesta área.</div>}
        </div>
        <section aria-label="Lista dos profissionais" className={`overflow-y-auto rounded-3xl bg-white p-2 shadow-[var(--shadow-fluent)] lg:max-h-[62vh] ${view === 'map' ? 'max-lg:hidden' : ''}`}>
          {q.isLoading ? <p className="p-4 text-sm text-neutral-500">Carregando…</p> : !list.length ? (
            <div className="p-4 text-sm text-neutral-600">
              <p className="font-bold text-ink">Ninguém com esses filtros aqui.</p>
              <p className="mt-1">Tente aumentar o raio, mudar a área ou deixe seu pedido: os profissionais da região recebem e respondem.</p>
              <Link to="/pedir" className="mt-3 inline-flex min-h-10 items-center rounded-xl bg-ink px-4 font-bold text-brand">Pedir orçamento grátis</Link>
            </div>
          ) : <ul>{list.map((p, i) => (
            <li key={p.id}>
              {(i === 0 || list[i - 1].presence !== p.presence) && <h2 className="flex items-center gap-2 px-2 pb-1 pt-3 text-sm font-black"><span className="size-2.5 rounded-full" style={{ background: PRESENCE[p.presence].color }} aria-hidden />{PRESENCE[p.presence].label}<span className="font-semibold text-neutral-500">{counts?.[p.presence] ?? ''}</span></h2>}
              <button onClick={() => { setSel(p.id); setView('map') }} aria-pressed={sel === p.id} className={`flex w-full items-center gap-3 rounded-2xl p-2 text-left hover:bg-black/5 ${sel === p.id ? 'bg-[#16a34a]/10' : ''}`}>
              <span className="relative"><Avatar photo={p.avatar} name={p.name} size={44} /><span className="absolute -bottom-0.5 -right-0.5 size-3.5 rounded-full border-2 border-white" style={{ background: PRESENCE[p.presence].color }} role="img" aria-label={PRESENCE[p.presence].label} /></span>
              <span className="min-w-0 flex-1">
                <span className="flex items-center gap-1 truncate font-bold">{p.name}{p.verified && <VerifiedBadge compact />}</span>
                <span className="block truncate text-xs text-neutral-600">{p.category ?? p.area}{p.neighborhood || p.municipality ? ` · ${p.neighborhood ?? p.municipality}` : ''}</span>
              </span>
              {p.distance_km !== null && <span className="shrink-0 text-xs font-bold">{p.distance_km < 1 ? '< 1' : p.distance_km.toLocaleString('pt-BR')} km</span>}
            </button></li>
          ))}</ul>}
        </section>
      </div>
      <p className="mt-3 flex items-start gap-1.5 text-xs text-neutral-500"><MapPin size={14} className="mt-0.5 shrink-0" /> Estados e municípios pelo cadastro do IBGE. O ponto de cada profissional é aproximado para proteger quem está trabalhando; a distância mostrada é calculada com a posição real. Combine tudo pelo perfil e desconfie de quem pedir pagamento adiantado.</p>
    </div>
  )
}

function Picked({ p, onClose }: { p: OnlinePro; onClose: () => void }) {
  return (
    <div className="rounded-3xl bg-white p-4 shadow-xl ring-1 ring-black/10">
      <div className="flex items-start gap-3">
        <Avatar photo={p.avatar} name={p.name} size={56} />
        <div className="min-w-0 flex-1">
          <p className="flex items-center gap-1 font-black">{p.name}{p.verified && <VerifiedBadge compact />}</p>
          <p className="truncate text-sm text-neutral-600">{p.category ?? p.area}</p>
          {p.reviews > 0 ? <Stars value={p.rating} size="text-sm" /> : <p className="text-xs text-neutral-500">Ainda sem avaliações</p>}
          <p className="mt-0.5 text-xs font-semibold" style={{ color: PRESENCE[p.presence].text }}>● {p.presence === 'online' ? 'Online e livre' : p.presence === 'busy' ? 'Indisponível: em atendimento' : `Off-line${p.last_active_at ? ` · ativo ${ago(p.last_active_at)}` : ''}`}{p.online_since ? ` (online ${ago(p.online_since)})` : ''}{p.distance_km !== null ? ` · ${p.distance_km.toLocaleString('pt-BR')} km de você` : ''}</p>
        </div>
        <button onClick={onClose} aria-label="Fechar" className="rounded-lg p-1 hover:bg-black/5"><X size={18} /></button>
      </div>
      {p.presence === 'offline' && <p className="mt-2 text-xs text-neutral-500">{p.point_basis === 'city' ? 'No mapa: centro da cidade.' : 'No mapa: região aproximada (~2 km).'} Deixe um pedido ou mande mensagem; ele responde quando entrar.</p>}
      <div className="mt-3 grid grid-cols-2 gap-2">
        <Link to={p.url_path} className="inline-flex min-h-11 items-center justify-center rounded-xl bg-ink font-bold text-brand">Ver perfil</Link>
        {p.whatsapp_available
          ? <a href={`${API_URL}/profissionais/p/${p.slug}/whatsapp`} target="_blank" rel="noopener noreferrer nofollow" className="inline-flex min-h-11 items-center justify-center gap-1.5 rounded-xl bg-[#25D366] font-extrabold"><MessageCircle size={18} /> WhatsApp</a>
          : <Link to={`/pedir?para=${p.slug}`} className="inline-flex min-h-11 items-center justify-center rounded-xl border-2 border-ink font-bold">Orçamento</Link>}
      </div>
    </div>
  )
}

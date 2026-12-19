import { useEffect, useMemo, useRef, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import maplibregl, { type Map as MlMap } from 'maplibre-gl'
import 'maplibre-gl/dist/maplibre-gl.css'
import { Download, Headphones, MapPin } from 'lucide-react'
import { api } from '@/services/api'
import { ErrorState, Loading, PageHeader } from '@/components/States'
import { DF_CENTER, mapStyle } from '@/modules/maps/mapStyle'

type Source = 'onibus_app' | 'radio_site' | 'news_site'
interface Row { key: string; sessions: number; hours: number }
interface Report {
  period: { from: string; to: string; source: Source | null; granularity: 'hour' | 'day' }
  live: { total: number; by_source: Record<Source, number> }
  totals: { sessions: number; hours: number; avg_minutes: number; logged_in_share: number; geo_share: number; peak: number }
  by_source: Row[]; by_platform: Row[]; by_via: Row[]
  by_account: { source: Source; logged_in: boolean; sessions: number }[]
  timeline: { t: string; sessions: number; peak: number }[]
  municipalities: { id: number | null; name: string; sessions: number; hours: number }[]
  regions: { id: number; name: string; sessions: number }[]
  cells: { lat: number; lng: number; sessions: number }[]
  min_cell_sessions: number
  programs: { id: number | null; name: string; sessions: number; hours: number }[]
}

// Cor segue a origem (ordem fixa, paleta validada para daltonismo); rótulos sempre visíveis.
const SOURCES: { key: Source; label: string; color: string }[] = [
  { key: 'onibus_app', label: 'App do Ônibus', color: '#257de0' },
  { key: 'radio_site', label: 'Site da rádio', color: '#f47230' },
  { key: 'news_site', label: 'Portal de notícias', color: '#00b894' },
]
const srcOf = (k: string) => SOURCES.find((s) => s.key === k)
const PLATFORM: Record<string, string> = { web: 'Navegador', pwa: 'App instalado (PWA)', android: 'App Android', ios: 'App iPhone' }
const VIA: Record<string, string> = {
  direct: 'Direto / favorito', onibus: 'Vindo do Ônibus', radio: 'Vindo da rádio', noticias: 'Vindo do portal', lojas: 'Vindo do Lojas da Quebrada',
  google: 'Google', facebook: 'Facebook', instagram: 'Instagram', whatsapp: 'WhatsApp', youtube: 'YouTube', tiktok: 'TikTok', x: 'X (Twitter)', other: 'Outros sites',
}

const tz = 'America/Sao_Paulo'
const localDay = (d = new Date()) => d.toLocaleDateString('en-CA', { timeZone: tz })
const daysAgo = (n: number) => localDay(new Date(Date.now() - n * 86_400_000))
const pct = (x: number) => `${Math.round(x * 100)}%`
const num = (x: number) => x.toLocaleString('pt-BR')

/** Audiência da rádio: onde estão os ouvintes (app do ônibus, site da rádio, portal) e de que região. */
export function RadioAudiencePage() {
  const [range, setRange] = useState<{ from: string; to: string }>({ from: localDay(), to: localDay() })
  const [source, setSource] = useState<Source | ''>('')
  const q = useQuery({
    queryKey: ['radio-audience', range, source],
    queryFn: () => api<{ data: Report }>(`/admin/radio/audience?${new URLSearchParams({ ...range, ...(source ? { source } : {}) })}`),
    refetchInterval: 120_000,
  })
  const live = useQuery({ queryKey: ['radio-audience-live'], queryFn: () => api<{ data: Report['live'] }>('/admin/radio/audience/live'), refetchInterval: 15_000 })
  const r = q.data?.data
  const presets = [
    { label: 'Hoje', from: localDay(), to: localDay() },
    { label: 'Ontem', from: daysAgo(1), to: daysAgo(1) },
    { label: '7 dias', from: daysAgo(6), to: localDay() },
    { label: '30 dias', from: daysAgo(29), to: localDay() },
  ]

  return (
    <div className="space-y-6">
      <PageHeader title="Audiência da rádio" subtitle="Anônima. Região só de quem permitiu a localização." action={r && <button className="btn-ghost" onClick={() => exportCsv(r)}><Download size={16} /> Baixar CSV</button>} />

      <div className="flex flex-wrap items-center gap-2" role="group" aria-label="Filtros">
        {presets.map((p) => (
          <button key={p.label} onClick={() => setRange({ from: p.from, to: p.to })} className={`chip ${range.from === p.from && range.to === p.to ? 'chip-active' : ''}`}>{p.label}</button>
        ))}
        <label className="chip gap-1">De <input type="date" value={range.from} max={range.to} onChange={(e) => e.target.value && setRange({ ...range, from: e.target.value })} className="bg-transparent" /></label>
        <label className="chip gap-1">Até <input type="date" value={range.to} min={range.from} max={localDay()} onChange={(e) => e.target.value && setRange({ ...range, to: e.target.value })} className="bg-transparent" /></label>
        <span className="mx-1 h-6 w-px bg-black/10 dark:bg-white/10" aria-hidden="true" />
        <button onClick={() => setSource('')} className={`chip ${source === '' ? 'chip-active' : ''}`}>Todas as origens</button>
        {SOURCES.map((s) => <button key={s.key} onClick={() => setSource(s.key)} className={`chip gap-1.5 ${source === s.key ? 'chip-active' : ''}`}><span className="size-2.5 rounded-full" style={{ background: s.color }} />{s.label}</button>)}
      </div>

      <LiveCard live={live.data?.data ?? r?.live} />

      {q.isLoading ? <Loading /> : q.error ? <ErrorState error={q.error} /> : r && (
        r.totals.sessions === 0 ? <p className="surface p-6 text-center text-neutral-500">Nenhuma audição registrada neste período.</p> : (
          <>
            <div className="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
              <Stat label="Audições" value={num(r.totals.sessions)} />
              <Stat label="Horas ouvidas" value={num(r.totals.hours)} />
              <Stat label="Tempo médio" value={`${num(r.totals.avg_minutes)} min`} />
              <Stat label="Pico simultâneo" value={num(r.totals.peak)} />
              <Stat label="Com conta logada" value={pct(r.totals.logged_in_share)} />
              <Stat label="Com localização" value={pct(r.totals.geo_share)} />
            </div>

            <section className="surface p-4" aria-labelledby="orig-h">
              <h2 id="orig-h" className="font-bold">Onde estão ouvindo</h2>
              <p className="text-sm text-neutral-500">Qual app ou site estava tocando a rádio. Entre parênteses: quantos tinham conta logada.</p>
              <Bars rows={r.by_source.map((x) => {
                const s = srcOf(x.key)
                const li = r.by_account.filter((a) => a.source === x.key && a.logged_in).reduce((n, a) => n + a.sessions, 0)
                return { label: `${s?.label ?? x.key} (${pct(x.sessions ? li / x.sessions : 0)} logados)`, value: x.sessions, extra: `${num(x.hours)} h`, color: s?.color }
              })} />
            </section>

            <section className="surface p-4" aria-labelledby="tl-h">
              <h2 id="tl-h" className="font-bold">Audições por {r.period.granularity === 'hour' ? 'hora' : 'dia'}</h2>
              <Timeline rows={r.timeline} hourly={r.period.granularity === 'hour'} />
            </section>

            <div className="grid gap-4 lg:grid-cols-2">
              <section className="surface p-4" aria-labelledby="via-h">
                <h2 id="via-h" className="font-bold">Como chegaram</h2>
                <p className="text-sm text-neutral-500">Link de campanha (utm_source) ou site anterior, sem guardar o endereço.</p>
                <Bars rows={r.by_via.map((x) => ({ label: VIA[x.key] ?? x.key, value: x.sessions, extra: `${num(x.hours)} h` }))} />
              </section>
              <section className="surface p-4" aria-labelledby="plat-h">
                <h2 id="plat-h" className="font-bold">Aparelho e app</h2>
                <Bars rows={r.by_platform.map((x) => ({ label: PLATFORM[x.key] ?? x.key, value: x.sessions, extra: `${num(x.hours)} h` }))} />
              </section>
            </div>

            <section className="surface space-y-3 p-4" aria-labelledby="map-h">
              <h2 id="map-h" className="flex items-center gap-2 font-bold"><MapPin size={18} /> Regiões dos ouvintes</h2>
              <p className="text-sm text-neutral-500">
                Só ouvintes que permitiram a localização ({pct(r.totals.geo_share)} das audições). Cada círculo é uma área de cerca de 1 km; áreas com menos de {r.min_cell_sessions} audições não aparecem, para ninguém ser identificado.
              </p>
              <AudienceMap cells={r.cells} />
              <div className="grid gap-4 lg:grid-cols-2">
                <SimpleTable title="Municípios" rows={r.municipalities.map((m) => [m.name, num(m.sessions), `${num(m.hours)} h`])} head={['Município', 'Audições', 'Horas']} />
                <SimpleTable title="Regiões administrativas do DF" rows={r.regions.map((m) => [m.name, num(m.sessions)])} head={['Região', 'Audições']}
                  empty="Sem dados. As regiões aparecem depois que o centro de cada uma for cadastrado em Pontos e regiões." />
              </div>
            </section>

            <section className="surface p-4" aria-labelledby="prog-h">
              <h2 id="prog-h" className="font-bold">Por programa</h2>
              <p className="text-sm text-neutral-500">Programa da grade no ar quando a pessoa deu play.</p>
              <Bars rows={r.programs.map((p) => ({ label: p.name, value: p.sessions, extra: `${num(p.hours)} h` }))} />
            </section>
          </>
        )
      )}
    </div>
  )
}

function LiveCard({ live }: { live?: Report['live'] }) {
  return (
    <section className="flex flex-wrap items-center gap-4 rounded-2xl bg-ink p-4 text-paper" aria-live="polite" aria-label="Ouvindo agora">
      <span className="flex items-center gap-3">
        <span className="relative flex size-3"><span className="absolute inline-flex size-full animate-ping rounded-full bg-live opacity-60 motion-reduce:animate-none" /><span className="relative inline-flex size-3 rounded-full bg-live" /></span>
        <Headphones className="text-brand" />
        <span><span className="block text-xs uppercase text-neutral-400">Ouvindo agora</span><span className="text-3xl font-extrabold tabular-nums">{live ? num(live.total) : '—'}</span></span>
      </span>
      <ul className="flex flex-wrap gap-2 text-sm">
        {SOURCES.map((s) => (
          <li key={s.key} className="flex items-center gap-2 rounded-full bg-white/10 px-3 py-1">
            <span className="size-2.5 rounded-full" style={{ background: s.color }} aria-hidden="true" /> {s.label}: <b className="tabular-nums">{live ? num(live.by_source[s.key] ?? 0) : '—'}</b>
          </li>
        ))}
      </ul>
      <span className="ml-auto text-xs text-neutral-400">Atualiza a cada 15 s. Conta quem deu play pelos nossos apps e sites; quem ouve por outros players aparece só no total do AzuraCast.</span>
    </section>
  )
}

function Stat({ label, value }: { label: string; value: string }) {
  return <div className="surface p-4"><p className="text-xs text-neutral-500">{label}</p><p className="text-2xl font-extrabold tabular-nums">{value}</p></div>
}

/** Barras horizontais com rótulo e valor sempre visíveis (a cor nunca é a única pista). */
function Bars({ rows }: { rows: { label: string; value: number; extra?: string; color?: string }[] }) {
  if (rows.length === 0) return <p className="mt-3 text-sm text-neutral-500">Sem dados no período.</p>
  const max = Math.max(...rows.map((r) => r.value), 1)
  const total = rows.reduce((n, r) => n + r.value, 0)
  return (
    <ul className="mt-3 space-y-2.5">
      {rows.map((r) => (
        <li key={r.label} title={`${r.label}: ${num(r.value)} audições${r.extra ? ` · ${r.extra}` : ''}`}>
          <div className="flex items-baseline justify-between gap-3 text-sm">
            <span className="flex min-w-0 items-center gap-2 truncate">{r.color && <span className="size-2.5 shrink-0 rounded-full" style={{ background: r.color }} aria-hidden="true" />}{r.label}</span>
            <span className="shrink-0 tabular-nums text-neutral-600 dark:text-neutral-300"><b>{num(r.value)}</b> · {pct(r.value / (total || 1))}{r.extra && ` · ${r.extra}`}</span>
          </div>
          <div className="mt-1 h-2 rounded-full bg-black/5 dark:bg-white/10"><div className="h-2 rounded-full" style={{ width: `${(r.value / max) * 100}%`, background: r.color ?? '#171717' }} /></div>
        </li>
      ))}
    </ul>
  )
}

/** Colunas por hora/dia com dica ao passar o mouse; o pico simultâneo vai na dica e na tabela. */
function Timeline({ rows, hourly }: { rows: Report['timeline']; hourly: boolean }) {
  const [hover, setHover] = useState<number | null>(null)
  if (rows.length === 0) return <p className="mt-3 text-sm text-neutral-500">Sem dados no período.</p>
  const max = Math.max(...rows.map((r) => r.sessions), 1)
  const label = (t: string) => hourly
    ? new Date(t).toLocaleString('pt-BR', { timeZone: tz, day: '2-digit', hour: '2-digit' }).replace(', ', ' ') + 'h'
    : new Date(`${t}T12:00:00`).toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit' })
  const h = hover !== null ? rows[hover] : null
  return (
    <div className="mt-3">
      <p className="h-5 text-sm text-neutral-600 dark:text-neutral-300">{h ? <><b>{label(h.t)}</b>: {num(h.sessions)} audições · pico de {num(h.peak)} ao mesmo tempo</> : `Máximo: ${num(max)} audições`}</p>
      <div className="mt-2 flex h-40 items-end gap-[2px] border-b border-black/10 dark:border-white/10" onMouseLeave={() => setHover(null)} role="img" aria-label="Audições ao longo do período; valores na tabela abaixo">
        {rows.map((r, i) => (
          <div key={r.t} className="flex h-full flex-1 items-end" onMouseEnter={() => setHover(i)} onFocus={() => setHover(i)} tabIndex={0} aria-label={`${label(r.t)}: ${r.sessions} audições`}>
            <div className={`w-full rounded-t ${hover === i ? 'bg-brand-strong' : 'bg-brand'}`} style={{ height: `${Math.max(2, (r.sessions / max) * 100)}%` }} />
          </div>
        ))}
      </div>
      <div className="mt-1 flex justify-between text-xs text-neutral-500"><span>{label(rows[0].t)}</span><span>{label(rows[rows.length - 1].t)}</span></div>
      <details className="mt-2 text-sm"><summary className="cursor-pointer text-neutral-500">Ver em tabela</summary>
        <SimpleTable title="" rows={rows.map((r) => [label(r.t), num(r.sessions), num(r.peak)])} head={[hourly ? 'Hora' : 'Dia', 'Audições', 'Pico simultâneo']} />
      </details>
    </div>
  )
}

function SimpleTable({ title, head, rows, empty = 'Sem dados no período.' }: { title: string; head: string[]; rows: string[][]; empty?: string }) {
  return (
    <div>
      {title && <h3 className="mb-1 text-sm font-semibold">{title}</h3>}
      {rows.length === 0 ? <p className="text-sm text-neutral-500">{empty}</p> : (
        <div className="max-h-72 overflow-auto rounded-xl border border-black/5 dark:border-white/10">
          <table className="w-full text-sm">
            <thead className="sticky top-0 bg-mist dark:bg-neutral-800"><tr>{head.map((h, i) => <th key={h} className={`px-3 py-2 font-semibold ${i ? 'text-right' : 'text-left'}`}>{h}</th>)}</tr></thead>
            <tbody>{rows.map((r, k) => <tr key={k} className="border-t border-black/5 dark:border-white/10">{r.map((c, i) => <td key={i} className={`px-3 py-1.5 ${i ? 'text-right tabular-nums' : ''}`}>{c}</td>)}</tr>)}</tbody>
          </table>
        </div>
      )}
    </div>
  )
}

/** Mapa das áreas aproximadas: círculo maior = mais audições. */
function AudienceMap({ cells }: { cells: Report['cells'] }) {
  const el = useRef<HTMLDivElement>(null)
  const map = useRef<MlMap | null>(null)
  const data = useMemo(() => ({
    type: 'FeatureCollection' as const,
    features: cells.map((c) => ({ type: 'Feature' as const, properties: { sessions: c.sessions }, geometry: { type: 'Point' as const, coordinates: [c.lng, c.lat] } })),
  }), [cells])
  const max = Math.max(1, ...cells.map((c) => c.sessions))

  useEffect(() => {
    if (!el.current || map.current) return
    const m = new maplibregl.Map({ container: el.current, style: mapStyle(), center: DF_CENTER, zoom: 9.5, attributionControl: { compact: true } })
    m.addControl(new maplibregl.NavigationControl({ showCompass: false }), 'top-right')
    map.current = m
    return () => { m.remove(); map.current = null }
  }, [])

  useEffect(() => {
    const m = map.current
    if (!m) return
    const apply = () => {
      const src = m.getSource('aud') as maplibregl.GeoJSONSource | undefined
      if (src) src.setData(data)
      else {
        m.addSource('aud', { type: 'geojson', data })
        m.addLayer({
          id: 'aud', type: 'circle', source: 'aud',
          paint: {
            'circle-color': '#257de0', 'circle-opacity': 0.55, 'circle-stroke-color': '#ffffff', 'circle-stroke-width': 2,
            'circle-radius': ['interpolate', ['linear'], ['get', 'sessions'], 1, 6, max, 28],
          },
        })
        const popup = new maplibregl.Popup({ closeButton: false, closeOnClick: false })
        m.on('mousemove', 'aud', (e) => {
          const f = e.features?.[0]
          if (!f) return
          m.getCanvas().style.cursor = 'pointer'
          popup.setLngLat(e.lngLat).setText(`${num(Number(f.properties?.sessions))} audições nesta área`).addTo(m)
        })
        m.on('mouseleave', 'aud', () => { m.getCanvas().style.cursor = ''; popup.remove() })
      }
    }
    if (m.isStyleLoaded()) apply()
    else m.once('load', apply)
  }, [data, max])

  return (
    <div className="relative">
      <div ref={el} className="h-96 w-full overflow-hidden rounded-xl" role="application" aria-label="Mapa das áreas aproximadas dos ouvintes" />
      {cells.length === 0 && <p className="absolute inset-x-0 top-4 mx-auto w-fit rounded-lg bg-white/90 px-3 py-2 text-sm shadow dark:bg-neutral-900/90">Ainda não há áreas com audições suficientes para mostrar.</p>}
    </div>
  )
}

function exportCsv(r: Report) {
  const lines = [
    ['secao', 'item', 'audicoes', 'horas'],
    ...r.by_source.map((x) => ['origem', srcOf(x.key)?.label ?? x.key, x.sessions, x.hours]),
    ...r.by_via.map((x) => ['chegada', VIA[x.key] ?? x.key, x.sessions, x.hours]),
    ...r.by_platform.map((x) => ['plataforma', PLATFORM[x.key] ?? x.key, x.sessions, x.hours]),
    ...r.municipalities.map((x) => ['municipio', x.name, x.sessions, x.hours]),
    ...r.regions.map((x) => ['regiao', x.name, x.sessions, '']),
    ...r.programs.map((x) => ['programa', x.name, x.sessions, x.hours]),
    ...r.timeline.map((x) => ['linha_do_tempo', x.t, x.sessions, `pico ${x.peak}`]),
  ]
  const csv = lines.map((l) => l.map((c) => `"${String(c).replace(/"/g, '""')}"`).join(';')).join('\n')
  const a = Object.assign(document.createElement('a'), { href: URL.createObjectURL(new Blob(['﻿' + csv], { type: 'text/csv' })), download: `audiencia-radio-${r.period.from}-a-${r.period.to}.csv` })
  a.click()
  URL.revokeObjectURL(a.href)
}

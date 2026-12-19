import { useEffect, useRef, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import maplibregl, { type GeoJSONSource, type Map as MlMap } from 'maplibre-gl'
import 'maplibre-gl/dist/maplibre-gl.css'
import { Accessibility, MessageSquare } from 'lucide-react'
import { api } from '@/services/api'
import { DemoBadge, FreshnessBadge } from '@/components/Badges'
import { ErrorState, Loading } from '@/components/States'
import { DF_CENTER, LABEL_FONT, mapStyle } from '@/modules/maps/mapStyle'
import { FRESHNESS_COLOR, timeAgo } from '@/modules/maps/freshness'
import { STATUS_COLOR } from '@/modules/occurrences/categories'
import { OccupancyBar } from '@/modules/fleet/VehiclesCatalogPage'
import { useNow } from '@/hooks/useNow'
import type { CompanyFleetVehicle, CompanyOccurrence } from '@/types/api'

const SHIFT: Record<string, string> = { dawn: 'Madrugada', morning: 'Manhã', afternoon: 'Tarde', night: 'Noite' }

/** Mapa e lista de todos os ônibus da empresa, com ocorrências de qualquer empresa no mapa. */
export function FleetTab({ companyId, onMessage }: { companyId: number; onMessage: (driverUserId: number) => void }) {
  const now = useNow(10_000)
  const fleet = useQuery({
    queryKey: ['company', companyId, 'fleet'],
    queryFn: () => api<{ data: CompanyFleetVehicle[]; summary: { vehicles: number; in_operation: number; app_users_onboard: number } }>(`/admin/companies/${companyId}/operations/fleet`),
    refetchInterval: 10_000,
  })
  const occurrences = useQuery({
    queryKey: ['company', companyId, 'occurrences'],
    queryFn: () => api<{ data: CompanyOccurrence[] }>(`/admin/companies/${companyId}/operations/occurrences`),
    refetchInterval: 30_000,
  })

  if (fleet.isLoading) return <Loading />
  if (fleet.error || !fleet.data) return <ErrorState error={fleet.error} />
  const { data, summary } = fleet.data

  return (
    <div className="space-y-4">
      <div className="grid grid-cols-3 gap-3">
        <Stat label="Ônibus da empresa" value={summary.vehicles} />
        <Stat label="Em operação" value={summary.in_operation} />
        <Stat label="Usuários do app a bordo" value={summary.app_users_onboard} />
      </div>

      <FleetMap vehicles={data} occurrences={occurrences.data?.data ?? []} />

      <div className="overflow-x-auto">
        <table className="w-full min-w-[820px] text-left text-sm">
          <thead className="text-xs uppercase text-neutral-500">
            <tr><th className="p-2">Ônibus</th><th className="p-2">Situação</th><th className="p-2">Operador</th><th className="p-2">Linha / destino</th><th className="p-2">A bordo (app)</th><th className="p-2">Último terminal</th><th className="p-2" /></tr>
          </thead>
          <tbody>
            {data.map((v) => (
              <tr key={v.id} className="border-t border-black/5 align-top dark:border-white/10">
                <td className="p-2">
                  <p className="font-semibold">{v.prefix} {v.is_accessible && <Accessibility size={13} className="inline" aria-label="Acessível" />} {v.is_demo && <DemoBadge />}</p>
                  <p className="font-mono text-xs text-neutral-500">{v.plate}</p>
                </td>
                <td className="p-2">
                  {v.operation?.position ? <FreshnessBadge value={v.operation.position.freshness} /> : v.operation ? <span className="text-xs text-delayed">Sem sinal</span> : <span className="text-xs text-neutral-500">{v.status === 'active' ? 'Parado / fora de operação' : v.status}</span>}
                  {v.operation?.position && <p className="mt-1 text-xs text-neutral-500">{timeAgo(v.operation.position.recorded_at, now)}{v.operation.position.speed_kmh != null && ` · ${Math.round(v.operation.position.speed_kmh)} km/h`}</p>}
                </td>
                <td className="p-2">{v.operation ? <>{v.operation.operator}<p className="text-xs text-neutral-500">{SHIFT[v.operation.shift] ?? v.operation.shift} · desde {new Date(v.operation.started_at).toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' })}</p></> : '—'}</td>
                <td className="p-2">{v.operation ? <><strong>{v.operation.line_code}</strong> → {v.operation.destination}</> : v.default_line_code ?? '—'}</td>
                <td className="p-2">{v.operation ? <OccupancyBar info={v.operation.onboard} /> : '—'}</td>
                <td className="p-2 text-xs">
                  {v.last_terminal ? <>{v.last_terminal.name}<br />entrada {fmt(v.last_terminal.arrived_at)}{v.last_terminal.departed_at && ` · saída ${fmt(v.last_terminal.departed_at)}`}</> : '—'}
                </td>
                <td className="p-2">
                  {v.operation && (
                    <button className="btn-ghost min-h-9 px-2 text-sm" onClick={() => onMessage(v.operation!.operator_id)} aria-label={`Mensagem para ${v.operation.operator}`}>
                      <MessageSquare size={16} /> Mensagem
                    </button>
                  )}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      <p className="text-xs text-neutral-500">"A bordo" conta usuários do app que confirmaram embarque — não é a lotação real do veículo.</p>
    </div>
  )
}

const fmt = (iso: string) => new Date(iso).toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' })

function Stat({ label, value }: { label: string; value: number }) {
  return (
    <div className="surface p-4">
      <p className="text-3xl font-extrabold tabular-nums">{value}</p>
      <p className="text-xs text-neutral-500">{label}</p>
    </div>
  )
}

function FleetMap({ vehicles, occurrences }: { vehicles: CompanyFleetVehicle[]; occurrences: CompanyOccurrence[] }) {
  const container = useRef<HTMLDivElement>(null)
  const map = useRef<MlMap | null>(null)
  const [ready, setReady] = useState(false)

  useEffect(() => {
    if (!container.current || map.current) return
    const m = new maplibregl.Map({ container: container.current, style: mapStyle(), center: DF_CENTER, zoom: 11, attributionControl: { compact: true } })
    m.addControl(new maplibregl.NavigationControl({ showCompass: false }), 'top-right')
    m.on('load', () => {
      for (const id of ['vehicles', 'occurrences']) m.addSource(id, { type: 'geojson', data: { type: 'FeatureCollection', features: [] } })
      m.addLayer({ id: 'occurrences', type: 'circle', source: 'occurrences', paint: { 'circle-radius': ['case', ['get', 'urgent'], 14, 10], 'circle-color': ['get', 'color'], 'circle-stroke-width': ['case', ['get', 'own'], 4, 2], 'circle-stroke-color': ['case', ['get', 'own'], '#FFD500', '#FFFFFF'] } })
      m.addLayer({ id: 'occurrences-icon', type: 'symbol', source: 'occurrences', layout: { 'text-field': '!', 'text-font': LABEL_FONT, 'text-size': 14, 'text-allow-overlap': true }, paint: { 'text-color': '#FFFFFF' } })
      m.addLayer({ id: 'vehicles', type: 'circle', source: 'vehicles', paint: { 'circle-radius': 13, 'circle-color': ['get', 'color'], 'circle-stroke-width': 3, 'circle-stroke-color': '#FFD500' } })
      m.addLayer({ id: 'vehicles-label', type: 'symbol', source: 'vehicles', layout: { 'text-field': ['get', 'label'], 'text-font': LABEL_FONT, 'text-size': 9, 'text-allow-overlap': true }, paint: { 'text-color': '#FFFFFF' } })
      const popup = (layer: string) =>
        m.on('click', layer, (e) => {
          const p = e.features?.[0]?.properties
          if (p) new maplibregl.Popup().setLngLat(e.lngLat).setText(p.popup).addTo(m)
        })
      popup('vehicles')
      popup('occurrences')
      setReady(true)
    })
    map.current = m
    return () => {
      m.remove()
      map.current = null
    }
  }, [])

  useEffect(() => {
    const m = map.current
    if (!ready || !m) return
    const pt = (lng: number, lat: number, props: Record<string, unknown>) => ({ type: 'Feature' as const, properties: props, geometry: { type: 'Point' as const, coordinates: [lng, lat] } })
    ;(m.getSource('vehicles') as GeoJSONSource).setData({
      type: 'FeatureCollection',
      features: vehicles.filter((v) => v.operation?.position).map((v) => {
        const o = v.operation!
        const p = o.position!
        return pt(p.lng, p.lat, {
          label: v.prefix,
          color: FRESHNESS_COLOR[p.freshness],
          popup: `${v.prefix} · ${o.line_code} → ${o.destination} · ${o.operator} · a bordo (app): ${o.onboard.label}`,
        })
      }),
    })
    ;(m.getSource('occurrences') as GeoJSONSource).setData({
      type: 'FeatureCollection',
      features: occurrences.map((o) => pt(o.lng, o.lat, {
        color: STATUS_COLOR[o.status] ?? '#D97706',
        urgent: o.urgent,
        own: o.own_company,
        popup: `${o.category_label} · ${o.source_label} · ${o.own_company ? `seu motorista ${o.reporter ?? ''}` : o.reported_by_company ?? 'outra empresa'}${o.description ? ` — ${o.description}` : ''}`,
      })),
    })
  }, [vehicles, occurrences, ready])

  return <div ref={container} className="h-[50vh] w-full overflow-hidden rounded-2xl" role="application" aria-label="Mapa da frota da empresa e ocorrências" />
}

import { AlertOctagon, Ban, Bus, CarFront, Construction, LifeBuoy, TrafficCone, TriangleAlert, type LucideIcon } from 'lucide-react'

/** Categorias que o motorista registra com um toque (as mais relevantes na via). */
export const DRIVER_CATEGORIES: Array<{ value: string; label: string; icon: LucideIcon }> = [
  { value: 'assistance', label: 'Preciso de assistência', icon: LifeBuoy },
  { value: 'accident', label: 'Acidente', icon: CarFront },
  { value: 'road_hazard', label: 'Queda ou obstáculo na pista', icon: TriangleAlert },
  { value: 'road_blocked', label: 'Via interditada', icon: Ban },
  { value: 'congestion', label: 'Congestionamento', icon: TrafficCone },
  { value: 'broken_bus', label: 'Ônibus quebrado', icon: Bus },
  { value: 'route_change', label: 'Desvio / alteração de itinerário', icon: Construction },
  { value: 'other', label: 'Outra situação', icon: AlertOctagon },
]

export const STATUS_COLOR: Record<string, string> = {
  official: '#DC2626',
  confirmed: '#EA580C',
  pending: '#D97706',
}

export const iconFor = (category: string): LucideIcon =>
  DRIVER_CATEGORIES.find((c) => c.value === category)?.icon ?? AlertOctagon

/** Limite de velocidade para registrar/confirmar (mesmo valor do backend). */
export const MAX_REPORT_SPEED_KMH = 5

export const formatDistance = (m: number | null | undefined) =>
  m == null ? '' : m < 1000 ? `${Math.round(m / 10) * 10} m` : `${(m / 1000).toFixed(1).replace('.', ',')} km`

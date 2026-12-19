import type { Freshness } from '@/types/api'

/** Mesma regra do backend (app/Domains/Tracking/Support/Freshness.php). */
export const FRESHNESS_LIMITS = { live: 30, delayed: 120 }

export function classifyFreshness(recordedAt: string | Date, offlineReplay = false, now: Date = new Date()): Freshness {
  const age = (now.getTime() - new Date(recordedAt).getTime()) / 1000
  if (age > FRESHNESS_LIMITS.delayed) return 'stale'
  if (offlineReplay) return 'offline_replay'
  return age <= FRESHNESS_LIMITS.live ? 'live' : 'delayed'
}

export const FRESHNESS_LABEL: Record<Freshness, string> = {
  live: 'Ao vivo',
  delayed: 'Atrasada',
  stale: 'Desatualizada',
  offline_replay: 'Sinal recuperado',
}

export const FRESHNESS_COLOR: Record<Freshness, string> = {
  live: '#16A34A',
  delayed: '#D97706',
  stale: '#737373',
  offline_replay: '#D97706',
}

/** "há 12 s", "há 3 min" */
export function timeAgo(iso: string, now: Date = new Date()): string {
  const s = Math.max(0, Math.round((now.getTime() - new Date(iso).getTime()) / 1000))
  if (s < 60) return `há ${s} s`
  const m = Math.round(s / 60)
  if (m < 60) return `há ${m} min`
  return `há ${Math.round(m / 60)} h`
}

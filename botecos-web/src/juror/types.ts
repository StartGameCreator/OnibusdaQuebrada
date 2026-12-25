import type { Edition, Entry, Open, Week } from '@/services/types'

export interface Criterion { key: string; label: string; items: { key: string; label: string }[] }
export interface Sheet { id: number; visited_at: string; submitted_at: string; score: number; scores: Record<string, number>; comment: string | null; photos: number; voided: boolean; void_reason: string | null }
export interface JurorVisit { id: number; status: 'assigned' | 'done'; scheduled_for: string | null; entry: Entry; place: { address: string | null; lat: number | null; lng: number | null; open: Open | null; hours: Week }; sheets: Sheet[] }
export interface JurorData { edition: Edition; juror: { id: number; name: string }; criteria: Criterion[]; visits: JurorVisit[] }

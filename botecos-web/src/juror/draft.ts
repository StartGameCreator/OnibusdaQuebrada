import type { Criterion } from './types'

/** Rascunho da ficha neste aparelho: o sinal cai dentro do bar e as notas não podem sumir. */
export interface Draft { scores: Record<string, number>; comment: string; at: string }
export const draftKey = (visit: number) => `bt-ficha-${visit}`
export function readDraft(visit: number): Draft | null {
  try { return JSON.parse(localStorage.getItem(draftKey(visit)) ?? 'null') as Draft | null } catch { return null }
}
export function writeDraft(visit: number, d: Draft) { try { localStorage.setItem(draftKey(visit), JSON.stringify(d)) } catch { /* armazenamento cheio ou bloqueado */ } }
export const dropDraft = (visit: number) => { try { localStorage.removeItem(draftKey(visit)) } catch { /* idem */ } }

/** Prévia da média de um critério (0 a 10). A nota oficial é sempre a calculada no servidor. */
export function preview(c: Criterion, scores: Record<string, number>): number | null {
  const v = c.items.map((i) => scores[i.key]).filter((x): x is number => x !== undefined)
  return v.length === c.items.length ? v.reduce((a, b) => a + b, 0) / v.length : null
}
/** Data e hora local no formato do campo datetime-local. */
export const localNow = () => { const d = new Date(); d.setMinutes(d.getMinutes() - d.getTimezoneOffset()); return d.toISOString().slice(0, 16) }

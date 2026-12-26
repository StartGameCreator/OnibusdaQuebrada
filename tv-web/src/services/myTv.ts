import { useEffect } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { create } from 'zustand'
import { persist } from 'zustand/middleware'
import { useAuthStore } from '@/stores/authStore'
import { api, qs } from './api'
import type { Card, EpisodeCard } from './types'

/**
 * Minha TV: continuar assistindo e minha lista. Sem conta, fica só neste aparelho; com conta, no servidor.
 * Ao entrar, o que estava no aparelho sobe para a conta e sai daqui.
 */
interface Seen { id: number; position: number; length: number | null; at: number }
interface Local { seen: Seen[]; list: string[]; put: (s: Seen) => void; drop: (id?: number) => void; toggle: (slug: string, on: boolean) => void; clear: () => void }
export const useLocalTv = create<Local>()(persist((set) => ({
  seen: [], list: [],
  put: (s) => set((x) => ({ seen: [s, ...x.seen.filter((y) => y.id !== s.id)].slice(0, 50) })),
  drop: (id) => set((x) => ({ seen: id ? x.seen.filter((y) => y.id !== id) : [] })),
  toggle: (slug, on) => set((x) => ({ list: on ? [slug, ...x.list.filter((y) => y !== slug)].slice(0, 60) : x.list.filter((y) => y !== slug) })),
  clear: () => set({ seen: [], list: [] }),
}), { name: 'tv-minha', partialize: ({ seen, list }) => ({ seen, list }) }))

interface MyTv { history: EpisodeCard[]; list: Card[] }

export function useMyTv() {
  const token = useAuthStore((s) => s.token)
  const { seen, list } = useLocalTv()
  const ids = seen.map((s) => s.id), key = token ? 'account' : `${ids.join(',')}|${list.join(',')}`
  const q = useQuery({
    queryKey: ['my-tv', token, key], staleTime: 30_000,
    queryFn: async (): Promise<MyTv> => {
      if (token) return (await api<{ data: MyTv }>('/tv/minha-tv')).data
      if (!ids.length && !list.length) return { history: [], list: [] }
      const { data } = await api<{ data: { episodes: EpisodeCard[]; programs: Card[] } }>(`/tv/cartoes${qs({ episodios: ids.join(','), programas: list.join(',') })}`, { auth: false })
      return { history: data.episodes, list: list.flatMap((s) => data.programs.find((p) => p.slug === s) ?? []) }
    },
  })
  const at = new Map(seen.map((s) => [s.id, s]))
  const history = (q.data?.history ?? []).map((e) => (token ? e : { ...e, position: at.get(e.id)?.position, length: at.get(e.id)?.length }))
  return { history, list: q.data?.list ?? [], loading: q.isLoading, error: q.error, logged: !!token }
}

/** Quase no fim conta como visto: recomeça do início. */
export const resumeAt = (e?: { position?: number; length?: number | null }) => (!e?.position || e.position < 15 || (e.length && e.position > e.length * 0.95) ? 0 : e.position)

export function savePosition(id: number, position: number, length: number | null) {
  if (position < 5) return
  const at = Math.floor(position), len = length ? Math.round(length) : null
  if (useAuthStore.getState().token) void api('/tv/minha-tv/historico', { method: 'PUT', body: { episode: id, position: at, duration: len } }).catch(() => {})
  else useLocalTv.getState().put({ id, position: at, length: len, at: Date.now() })
}

export function useMyTvActions() {
  const token = useAuthStore((s) => s.token)
  const local = useLocalTv()
  const qc = useQueryClient()
  const done = () => qc.invalidateQueries({ queryKey: ['my-tv'] })
  const save = useMutation({
    mutationFn: async ({ slug, on }: { slug: string; on: boolean }) => { if (token) await api(`/tv/minha-tv/lista/${slug}`, { method: on ? 'PUT' : 'DELETE' }); else local.toggle(slug, on) },
    onSuccess: done,
  })
  const forget = useMutation({ mutationFn: async (id?: number) => { if (token) await api(`/tv/minha-tv/historico${id ? `/${id}` : ''}`, { method: 'DELETE' }); else local.drop(id) }, onSuccess: done })
  return { save, forget }
}

/** Uma vez depois do login: leva para a conta o que estava no aparelho. Só apaga daqui o que a conta aceitou. */
export function useSyncLocalTv() {
  const token = useAuthStore((s) => s.token)
  const qc = useQueryClient()
  useEffect(() => {
    const { seen, list, drop, toggle } = useLocalTv.getState()
    if (!token || (!seen.length && !list.length)) return
    void (async () => {
      const gone = (e: unknown) => (e as { status?: number }).status === 404
      for (const s of [...seen].reverse()) await api('/tv/minha-tv/historico', { method: 'PUT', body: { episode: s.id, position: s.position, duration: s.length } }).then(() => drop(s.id), (e) => gone(e) && drop(s.id))
      for (const s of [...list].reverse()) await api(`/tv/minha-tv/lista/${s}`, { method: 'PUT' }).then(() => toggle(s, false), (e) => gone(e) && toggle(s, false))
      void qc.invalidateQueries({ queryKey: ['my-tv'] })
    })()
  }, [token, qc])
}

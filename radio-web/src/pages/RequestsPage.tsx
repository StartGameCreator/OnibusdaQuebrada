import { useEffect, useState } from 'react'
import { Link } from 'react-router'
import { useMutation, useQuery } from '@tanstack/react-query'
import { Search, Send } from 'lucide-react'
import { api, ApiError } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { useNowPlaying } from '@/hooks/useNowPlaying'
import { useStation, withRadio } from '@/stores/stationStore'
import { Loading, PageHeader } from '@/components/States'

interface Requestable { request_id: string; title: string; artist: string; art: string | null }

export function RequestsPage() {
  const { now } = useNowPlaying()
  const slug = useStation((s) => s.slug)
  const token = useAuthStore((s) => s.token)
  const [search, setSearch] = useState('')
  const [term, setTerm] = useState('')
  const [page, setPage] = useState(1)
  useEffect(() => { const t = setTimeout(() => { setTerm(search); setPage(1) }, 400); return () => clearTimeout(t) }, [search])

  const q = useQuery({
    queryKey: ['requests', slug, term, page],
    queryFn: () => api<{ data: Requestable[]; total: number }>(withRadio(`/radio-web/requests?${new URLSearchParams({ ...(term ? { search: term } : {}), page: String(page) })}`, slug)),
    enabled: !!now?.requests_enabled,
  })
  const send = useMutation({ mutationFn: (id: string) => api<{ message: string }>(withRadio(`/radio-web/requests/${encodeURIComponent(id)}`, slug), { method: 'POST' }) })

  if (!now) return <Loading />
  if (!now.requests_enabled) return (<><PageHeader title="Pedidos" /><p className="mx-4 rounded-2xl bg-white/5 p-4">Os pedidos de música estão fechados agora. Volte mais tarde ou mande um salve nas salas!</p></>)

  return (
    <>
      <PageHeader title="Peça sua música" subtitle="Até 4 pedidos por hora. A música entra na fila da programação." />
      <div className="space-y-3 px-4">
        {!token && <p className="rounded-2xl bg-white/5 p-3 text-sm"><Link to="/entrar" className="font-bold text-brand underline">Entre com Google</Link> para fazer pedidos.</p>}
        <label className="relative block">
          <Search className="absolute left-3 top-3.5 text-neutral-500" size={18} aria-hidden="true" />
          <input className="field pl-10" placeholder="Buscar música ou artista" value={search} onChange={(e) => setSearch(e.target.value)} />
        </label>
        {send.data && <p role="status" className="rounded-xl bg-live/20 p-3 text-sm">{send.data.message}</p>}
        {send.error && <p role="alert" className="rounded-xl bg-alert/20 p-3 text-sm">{(send.error as ApiError).message}</p>}
        {q.isLoading ? <Loading /> : (
          <>
            <ul className="divide-y divide-white/10 rounded-2xl bg-white/5">
              {q.data?.data.length === 0 && <li className="p-4 text-sm text-neutral-400">Nada encontrado.</li>}
              {q.data?.data.map((r) => (
                <li key={r.request_id} className="flex items-center gap-3 p-3">
                  <img src={r.art ?? '/icons/icon-192.png'} alt="" className="size-11 rounded-lg object-cover" loading="lazy" />
                  <span className="min-w-0 flex-1"><span className="block truncate font-semibold">{r.title}</span><span className="block truncate text-xs text-neutral-400">{r.artist}</span></span>
                  <button className="btn-primary min-h-10 px-3 text-sm" disabled={!token || send.isPending} onClick={() => send.mutate(r.request_id)}><Send size={14} /> Pedir</button>
                </li>
              ))}
            </ul>
            {q.data && q.data.total > 25 && (
              <div className="flex justify-between text-sm">
                <button className="btn-ghost min-h-10" disabled={page === 1} onClick={() => setPage(page - 1)}>Anterior</button>
                <span className="self-center text-neutral-400">Página {page} de {Math.ceil(q.data.total / 25)}</span>
                <button className="btn-ghost min-h-10" disabled={page * 25 >= q.data.total} onClick={() => setPage(page + 1)}>Próxima</button>
              </div>
            )}
          </>
        )}
      </div>
    </>
  )
}

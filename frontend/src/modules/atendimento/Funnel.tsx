import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ErrorState, Loading } from '@/components/States'
import { wa } from '@/services/wacrm'
import { inp, phoneFmt, when, type WaContact, type WaMe } from './common'
import { openConversation } from './Conversations'

type Row = WaContact & { conversation_id: number | null; last_message_at: string | null }

/** Funil de leads: cada contato numa etapa; o atendente move pelo seletor. */
export function Funnel({ me, onOpen }: { me: WaMe; onOpen: () => void }) {
  const qc = useQueryClient()
  const [q, setQ] = useState('')
  const r = useQuery({ queryKey: ['wa-contacts', q], queryFn: () => wa<{ data: Row[] }>(`/contacts${q.trim() ? `?q=${encodeURIComponent(q.trim())}` : ''}`) })
  const move = useMutation({ mutationFn: ([id, stage]: [number, string]) => wa(`/contacts/${id}`, { method: 'PATCH', body: { stage } }),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['wa-contacts'] }) })
  if (r.isLoading) return <Loading />
  if (r.error) return <ErrorState error={r.error} />
  const rows = r.data!.data
  return (
    <div className="space-y-3">
      <input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Buscar contato" className={`${inp} max-w-xs`} aria-label="Buscar contato" />
      {move.error && <ErrorState error={move.error} />}
      <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
        {Object.entries(me.stages).map(([k, label]) => {
          const col = rows.filter((x) => x.stage === k)
          return (
            <section key={k} className="rounded-xl bg-white/60 p-2 ring-1 ring-black/5 dark:bg-neutral-900/60" aria-label={label}>
              <h2 className="mb-2 flex items-center text-sm font-black">{label}<span className="ml-auto rounded-full bg-neutral-200 px-2 text-xs dark:bg-neutral-800">{col.length}</span></h2>
              <ul className="space-y-2">
                {col.map((x) => (
                  <li key={x.id} className="rounded-lg bg-white p-2 text-sm shadow-sm ring-1 ring-black/5 dark:bg-neutral-900">
                    <button type="button" className="block w-full text-left" disabled={!x.conversation_id} onClick={() => { openConversation.id = x.conversation_id; onOpen() }}>
                      <p className="font-semibold">{x.name}</p>
                      <p className="text-xs text-neutral-500">{phoneFmt(x.phone)} · {me.topics[x.topic] ?? x.topic} · {when(x.last_message_at)}</p>
                      {x.tags.length > 0 && <p className="mt-1 flex flex-wrap gap-1">{x.tags.map((t) => <span key={t} className="rounded-full bg-emerald-100 px-1.5 text-[11px] dark:bg-emerald-900/40">{t}</span>)}</p>}
                    </button>
                    <select value={x.stage} onChange={(e) => move.mutate([x.id, e.target.value])} className={`${inp} mt-1 py-1 text-xs`} aria-label={`Etapa de ${x.name}`}>
                      {Object.entries(me.stages).map(([sk, sl]) => <option key={sk} value={sk}>{sl}</option>)}
                    </select>
                  </li>
                ))}
                {!col.length && <li className="text-xs text-neutral-500">Vazio.</li>}
              </ul>
            </section>
          )
        })}
      </div>
    </div>
  )
}

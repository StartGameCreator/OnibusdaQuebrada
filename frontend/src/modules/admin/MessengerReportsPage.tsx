import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ShieldAlert } from 'lucide-react'
import { api } from '@/services/api'
import { ErrorState, Loading, PageHeader } from '@/components/States'

interface Report {
  id: number; reason: string; details: string | null; status: string; resolution: string | null; created_at: string
  reporter: { user_id: number; name: string | null }
  reported: { user_id: number; name: string | null; age_band: string | null; banned: boolean; reports_total: number }
  reported_message_id: number | null
  evidence: { id: number; from: 'reported' | 'reporter'; body: string | null; deleted: boolean; at: string }[]
}
const REASON: Record<string, string> = { harassment: 'Assédio ou ameaça', scam: 'Golpe', spam: 'Spam', minor_safety: 'Risco a menor', hate: 'Ódio', other: 'Outro' }

/** Denúncias do Messenger. A moderação vê só o trecho denunciado (últimas 20 mensagens até a denúncia). */
export function MessengerReportsPage() {
  const qc = useQueryClient()
  const [status, setStatus] = useState('open')
  const q = useQuery({ queryKey: ['msgr-reports', status], queryFn: () => api<{ data: Report[] }>(`/admin/messenger/reports?status=${status}`) })
  const [note, setNote] = useState<Record<number, string>>({})
  const resolve = useMutation({
    mutationFn: ({ id, action }: { id: number; action: string }) => api(`/admin/messenger/reports/${id}/resolve`, { method: 'POST', body: { action, note: note[id] || undefined } }),
    onSuccess: () => void qc.invalidateQueries({ queryKey: ['msgr-reports'] }),
  })
  const unban = useMutation({ mutationFn: (userId: number) => api(`/admin/messenger/users/${userId}/unban`, { method: 'POST' }), onSuccess: () => void qc.invalidateQueries({ queryKey: ['msgr-reports'] }) })

  return (
    <div className="space-y-4">
      <PageHeader title="Messenger: denúncias" subtitle="Denúncias de risco a menor aparecem primeiro. Cada decisão fica na auditoria." />
      <div className="flex gap-2">{[['open', 'Abertas'], ['actioned', 'Com ação'], ['dismissed', 'Arquivadas']].map(([v, l]) => <button key={v} onClick={() => setStatus(v)} className={`chip ${status === v ? 'chip-active' : ''}`}>{l}</button>)}</div>
      {q.isLoading ? <Loading /> : q.error ? <ErrorState error={q.error} /> : (q.data?.data.length ?? 0) === 0 ? <p className="surface p-6 text-center text-neutral-500">Nenhuma denúncia.</p> : q.data?.data.map((r) => (
        <article key={r.id} className="surface space-y-3 p-4">
          <header className="flex flex-wrap items-center gap-2">
            {r.reason === 'minor_safety' && <ShieldAlert className="text-red-600" size={18} />}
            <b>{REASON[r.reason] ?? r.reason}</b>
            <span className="text-sm text-neutral-500">· {new Date(r.created_at).toLocaleString('pt-BR')}</span>
            <span className="ml-auto text-sm">Denunciado: <b>{r.reported.name}</b> {r.reported.age_band === 'teen' && <span className="rounded bg-amber-100 px-1 text-xs">16–17</span>} · {r.reported.reports_total} denúncia(s) {r.reported.banned && <span className="rounded bg-red-100 px-1 text-xs text-red-800">suspenso</span>}</span>
          </header>
          {r.details && <p className="text-sm">“{r.details}” — {r.reporter.name}</p>}
          <ol className="max-h-80 space-y-1 overflow-y-auto rounded-xl bg-black/5 p-3 text-sm dark:bg-white/5">
            {r.evidence.map((m) => (
              <li key={m.id} className={`flex ${m.from === 'reported' ? '' : 'justify-end'}`}>
                <span className={`max-w-[80%] rounded-xl px-3 py-1.5 ${m.from === 'reported' ? 'bg-white ring-1 ring-black/10 dark:bg-neutral-800' : 'bg-neutral-200 dark:bg-neutral-700'} ${m.id === r.reported_message_id ? 'outline outline-2 outline-red-500' : ''}`}>
                  <span className="block text-[11px] text-neutral-500">{m.from === 'reported' ? r.reported.name : r.reporter.name} · {new Date(m.at).toLocaleString('pt-BR')}{m.deleted && ' · apagada pelo autor'}</span>
                  {m.body ?? <i className="text-neutral-400">texto já eliminado</i>}
                </span>
              </li>
            ))}
          </ol>
          {r.status === 'open' ? (
            <div className="flex flex-wrap items-center gap-2">
              <input className="field max-w-sm" placeholder="Anotação (opcional)" value={note[r.id] ?? ''} onChange={(e) => setNote({ ...note, [r.id]: e.target.value })} />
              <button className="btn-ghost" onClick={() => resolve.mutate({ id: r.id, action: 'dismiss' })}>Arquivar</button>
              <button className="btn-ghost" onClick={() => resolve.mutate({ id: r.id, action: 'warn' })}>Registrar advertência</button>
              <button className="btn-danger" onClick={() => { if (confirm(`Suspender ${r.reported.name} do Messenger?`)) resolve.mutate({ id: r.id, action: 'ban' }) }}>Suspender do Messenger</button>
            </div>
          ) : (
            <p className="text-sm text-neutral-500">Decisão: {r.resolution} {r.reported.banned && <button className="ml-2 underline" onClick={() => unban.mutate(r.reported.user_id)}>Reativar acesso</button>}</p>
          )}
        </article>
      ))}
    </div>
  )
}

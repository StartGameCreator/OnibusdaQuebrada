import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { api } from '@/services/api'
import { Empty, ErrorState, Loading } from '@/components/States'

interface ReportRow {
  id: number; reason: string; details: string | null; reporter: string | null; created_at: string
  message: { id: number; sender_name: string | null; original_body: string | null; reports_count: number; attachment: { kind: string; url: string } | null } | null
}
const REASONS: Record<string, string> = { harassment: 'Assédio/ofensa', spam: 'Spam', violence: 'Violência/ameaça', privacy: 'Dados pessoais', fake: 'Informação falsa', other: 'Outro' }

/** Fila de denúncias da rede de profissionais. */
export function ChatModerationPage() {
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['admin', 'chat-reports'], queryFn: () => api<{ data: ReportRow[] }>('/admin/chat-reports'), refetchInterval: 30_000 })
  const act = useMutation({
    mutationFn: ({ id, action, days }: { id: number; action: 'remove' | 'dismiss'; days?: number }) => api(`/admin/chat-reports/${id}`, { method: 'PATCH', body: { action, suspend_days: days ?? 0 } }),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['admin', 'chat-reports'] }),
  })

  if (q.isLoading) return <Loading />
  if (q.error) return <ErrorState error={q.error} />
  return (
    <div className="space-y-4">
      <h1 className="text-2xl font-extrabold">Moderação da rede</h1>
      {q.data?.data.length === 0 && <Empty title="Nenhuma denúncia aberta" />}
      <ul className="space-y-2">
        {q.data?.data.map((r) => (
          <li key={r.id} className="surface space-y-2 p-3 text-sm">
            <p><strong>{REASONS[r.reason] ?? r.reason}</strong> · denunciado por {r.reporter} · {r.message?.reports_count ?? 1} denúncia(s){r.details && ` — "${r.details}"`}</p>
            <blockquote className="rounded-lg bg-black/5 p-2 dark:bg-white/10"><strong>{r.message?.sender_name}:</strong> {r.message?.original_body ?? `[${r.message?.attachment?.kind ?? 'mídia'}]`}
              {r.message?.attachment && <a href={r.message.attachment.url} target="_blank" rel="noopener noreferrer" className="ml-2 underline">abrir anexo</a>}
            </blockquote>
            <div className="flex flex-wrap gap-1">
              <button className="btn min-h-9 bg-alert px-3 text-xs text-white" onClick={() => act.mutate({ id: r.id, action: 'remove' })}>Remover mensagem</button>
              <button className="btn min-h-9 bg-alert px-3 text-xs text-white" onClick={() => act.mutate({ id: r.id, action: 'remove', days: 7 })}>Remover e suspender 7 dias</button>
              <button className="btn-ghost min-h-9 px-3 text-xs" onClick={() => act.mutate({ id: r.id, action: 'dismiss' })}>Arquivar</button>
            </div>
          </li>
        ))}
      </ul>
    </div>
  )
}

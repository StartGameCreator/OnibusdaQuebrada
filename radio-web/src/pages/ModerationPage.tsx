import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Link } from 'react-router'
import { api, ApiError } from '@/services/api'
import { useChatMe } from '@/hooks/useMe'
import { Loading, PageHeader } from '@/components/States'
import type { ChatMessage } from '@/types'

interface ReportRow { message: ChatMessage | null; reasons: Record<string, number>; details: string[]; reported_at: string }
const REASON: Record<string, string> = { ofensa: 'Ofensa', assedio: 'Assédio', conteudo_sexual: 'Sexual', spam: 'Spam', golpe: 'Golpe', dados_pessoais: 'Dados pessoais', menor_em_risco: 'MENOR EM RISCO', outro: 'Outro' }

/** Fila de denúncias (perfis Moderador e Administrador da rádio). "Menor em risco" aparece primeiro. */
export function ModerationPage() {
  const me = useChatMe()
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['mod-reports'], queryFn: () => api<{ data: ReportRow[] }>('/radio-web/chat/moderation/reports'), enabled: !!me.data?.data.is_moderator, refetchInterval: 30_000 })
  const act = useMutation({
    mutationFn: ({ id, action, minutes }: { id: number; action: string; minutes?: number }) => api(`/radio-web/chat/moderation/messages/${id}`, { method: 'POST', body: { action, minutes } }),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['mod-reports'] }),
  })
  if (me.isLoading) return <Loading />
  if (!me.data?.data.is_moderator) return <p className="m-4">Área restrita à moderação. <Link to="/" className="underline">Voltar</Link></p>

  return (
    <>
      <PageHeader title="Moderação" subtitle="Denúncias abertas" />
      <div className="space-y-3 px-4">
        {act.error && <p role="alert" className="text-sm text-alert">{(act.error as ApiError).message}</p>}
        {q.isLoading ? <Loading /> : q.data?.data.length === 0 ? <p className="text-neutral-400">Nenhuma denúncia aberta. 🎉</p> : q.data?.data.map((r) => r.message && (
          <article key={r.message.id} className={`space-y-2 rounded-2xl p-4 ${r.reasons.menor_em_risco ? 'bg-alert/25' : 'bg-white/5'}`}>
            <p className="text-xs text-neutral-400">Sala /{r.message.room} · {new Date(r.message.created_at).toLocaleString('pt-BR')} · {r.message.hidden ? 'oculta' : 'visível'}</p>
            <p><b style={{ color: r.message.color }}>{r.message.nickname}</b>: {r.message.original_body ?? r.message.body}</p>
            <p className="flex flex-wrap gap-1 text-xs">{Object.entries(r.reasons).map(([k, n]) => <span key={k} className="rounded bg-white/10 px-2">{REASON[k] ?? k} ×{n}</span>)}</p>
            {r.details.length > 0 && <ul className="text-xs text-neutral-300">{r.details.map((d, i) => <li key={i}>“{d}”</li>)}</ul>}
            <div className="flex flex-wrap gap-2">
              <button className="btn min-h-10 bg-white/10 px-3 text-sm" onClick={() => act.mutate({ id: r.message!.id, action: 'dismiss' })}>Arquivar (sem ação)</button>
              <button className="btn min-h-10 bg-white/10 px-3 text-sm" onClick={() => act.mutate({ id: r.message!.id, action: r.message!.hidden ? 'restore' : 'hide' })}>{r.message.hidden ? 'Restaurar' : 'Ocultar'}</button>
              <button className="btn min-h-10 bg-white/10 px-3 text-sm" onClick={() => act.mutate({ id: r.message!.id, action: 'mute', minutes: 1440 })}>Silenciar 24 h</button>
              <button className="btn min-h-10 bg-alert px-3 text-sm text-white" onClick={() => act.mutate({ id: r.message!.id, action: 'ban' })}>Banir</button>
            </div>
          </article>
        ))}
        <p className="text-xs text-neutral-500">Indício de abuso ou exploração de criança ou adolescente: preserve os registros, bana a conta e comunique imediatamente o responsável legal da rádio para denúncia às autoridades (SaferNet / Polícia Federal / Disque 100).</p>
      </div>
    </>
  )
}

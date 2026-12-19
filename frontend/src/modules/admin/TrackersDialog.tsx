import { useState, type FormEvent } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Copy, X } from 'lucide-react'
import { api, ApiError } from '@/services/api'

interface Tracker { id: number; label: string; identifier: string | null; is_active: boolean; last_seen_at: string | null; accepted_samples: number; rejected_batches: number }

/** Rastreadores físicos de um veículo: cadastro, token (exibido uma vez), rotação e desativação. */
export function TrackersDialog({ vehicle, onClose }: { vehicle: { id: number; prefix: string }; onClose: () => void }) {
  const qc = useQueryClient()
  const key = ['admin', 'trackers', vehicle.id]
  const q = useQuery({ queryKey: key, queryFn: () => api<{ data: Tracker[] }>(`/admin/vehicles/${vehicle.id}/trackers`) })
  const [f, setF] = useState({ label: '', identifier: '' })
  const [secret, setSecret] = useState<{ token: string; endpoint?: string } | null>(null)
  const done = (r: { token: string; endpoint?: string }) => { setSecret(r); qc.invalidateQueries({ queryKey: key }) }
  const create = useMutation({ mutationFn: () => api<{ token: string; endpoint: string }>(`/admin/vehicles/${vehicle.id}/trackers`, { method: 'POST', body: { label: f.label, identifier: f.identifier || null } }), onSuccess: (r) => { setF({ label: '', identifier: '' }); done(r) } })
  const rotate = useMutation({ mutationFn: (id: number) => api<{ token: string }>(`/admin/trackers/${id}/rotate`, { method: 'POST' }), onSuccess: done })
  const disable = useMutation({ mutationFn: (id: number) => api(`/admin/trackers/${id}`, { method: 'DELETE' }), onSuccess: () => qc.invalidateQueries({ queryKey: key }) })
  const err = (create.error ?? rotate.error ?? disable.error) as ApiError | null

  return (
    <div role="dialog" aria-modal="true" aria-label={`Rastreadores do veículo ${vehicle.prefix}`} className="fixed inset-0 z-50 grid place-items-center bg-black/50 p-4">
      <div className="surface max-h-[90dvh] w-full max-w-lg space-y-3 overflow-y-auto bg-white p-4 dark:bg-neutral-900">
        <div className="flex items-center justify-between">
          <h2 className="font-bold">Rastreadores — {vehicle.prefix}</h2>
          <button aria-label="Fechar" onClick={onClose}><X /></button>
        </div>
        {secret && (
          <div className="space-y-1 rounded-xl bg-amber-100 p-3 text-sm text-amber-900">
            <p className="font-semibold">Copie o token agora — ele não será exibido de novo.</p>
            <button className="btn min-h-9 w-full bg-white px-2 font-mono text-xs" onClick={() => void navigator.clipboard?.writeText(secret.token)}><Copy size={14} /> <span className="truncate">{secret.token}</span></button>
            <p className="text-xs">Configure o aparelho para enviar <code>POST {secret.endpoint ?? '/api/v1/trackers/positions'}</code> com o cabeçalho <code>Authorization: Bearer &lt;token&gt;</code>. As posições só aparecem no mapa enquanto o motorista estiver com a operação iniciada no app.</p>
          </div>
        )}
        <ul className="space-y-2 text-sm">
          {q.data?.data.length === 0 && <li className="text-neutral-500">Nenhum rastreador cadastrado.</li>}
          {q.data?.data.map((t) => (
            <li key={t.id} className="flex flex-wrap items-center justify-between gap-2 border-t border-black/5 pt-2">
              <span><b>{t.label}</b>{t.identifier && <span className="font-mono text-xs"> · {t.identifier}</span>}{!t.is_active && <span className="text-xs text-alert"> · desativado</span>}
                <span className="block text-xs text-neutral-500">Último sinal: {t.last_seen_at ? new Date(t.last_seen_at).toLocaleString('pt-BR') : 'nunca'} · {t.accepted_samples} posições aceitas · {t.rejected_batches} lotes fora de operação</span></span>
              {t.is_active && <span className="flex gap-1">
                <button className="btn-ghost min-h-9 px-2 text-xs" onClick={() => rotate.mutate(t.id)}>Novo token</button>
                <button className="btn-ghost min-h-9 px-2 text-xs text-alert" onClick={() => disable.mutate(t.id)}>Desativar</button>
              </span>}
            </li>
          ))}
        </ul>
        <form onSubmit={(e: FormEvent) => { e.preventDefault(); create.mutate() }} className="space-y-2 border-t border-black/5 pt-3">
          <input className="field" required maxLength={80} placeholder="Nome (ex.: GPS embarcado dianteiro)" value={f.label} onChange={(e) => setF({ ...f, label: e.target.value })} />
          <input className="field" maxLength={64} placeholder="IMEI ou número de série (opcional)" value={f.identifier} onChange={(e) => setF({ ...f, identifier: e.target.value })} />
          <button className="btn-primary w-full" disabled={create.isPending}>Cadastrar rastreador</button>
        </form>
        {err && <p role="alert" className="text-sm text-alert">{err.message}</p>}
      </div>
    </div>
  )
}

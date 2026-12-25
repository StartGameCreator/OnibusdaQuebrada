import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ShieldCheck, ShieldOff } from 'lucide-react'
import { api, ApiError } from '@/services/api'
import { ErrorState, Loading, PageHeader } from '@/components/States'

interface Sector { key: string; label: string; help: string; enabled: boolean; waiting: number }

/** Liga e desliga a análise antes de ir ao ar, por setor — só superadmin. */
export function ModerationSettingsPage() {
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['admin-prepublish'], queryFn: () => api<{ data: Sector[] }>('/admin/moderacao-previa') })
  const save = useMutation({
    mutationFn: (body: { sector: string; enabled: boolean }) => api<{ data: Sector[]; meta: { released: number } }>('/admin/moderacao-previa', { method: 'PUT', body }),
    onSuccess: (r) => { qc.setQueryData(['admin-prepublish'], { data: r.data }); void qc.invalidateQueries({ queryKey: ['admin-pending'] }) },
  })
  if (q.isLoading) return <Loading />
  if (q.error) return <ErrorState error={q.error} />

  const toggle = (s: Sector) => {
    const msg = s.enabled
      ? `Desligar a moderação de "${s.label}"? Tudo vai direto ao ar${s.waiting ? ` e os ${s.waiting} que estão esperando serão liberados agora` : ''}.`
      : `Ligar de novo a moderação de "${s.label}"? Os próximos que tiverem sinal de risco vão esperar a sua aprovação.`
    if (window.confirm(msg)) save.mutate({ sector: s.key, enabled: !s.enabled })
  }

  return (
    <div className="space-y-4">
      <PageHeader title="Moderação antes de ir ao ar" subtitle="Desligada, o anúncio vai direto ao ar. Denúncias, filtros de texto, limites e regras de idade continuam valendo. Cada mudança fica na auditoria." />
      <div className="grid gap-3 lg:grid-cols-2">
        {q.data!.data.map((s) => (
          <section key={s.key} className="surface space-y-3 p-4">
            <div className="flex items-start justify-between gap-3">
              <div>
                <h2 className="flex items-center gap-2 font-bold">{s.enabled ? <ShieldCheck size={18} /> : <ShieldOff size={18} />} {s.label}</h2>
                <p className="text-xs text-neutral-500">{s.help}</p>
              </div>
              <span className={`shrink-0 rounded-full px-2 py-0.5 text-xs font-bold ${s.enabled ? 'bg-live/15 text-live' : 'bg-alert/15 text-alert'}`}>{s.enabled ? 'Ligada' : 'Desligada'}</span>
            </div>
            {s.enabled && s.waiting > 0 && <p className="text-sm">{s.waiting} esperando aprovação.</p>}
            <button type="button" className={s.enabled ? 'btn-primary w-full' : 'btn w-full bg-mist dark:bg-neutral-800'} disabled={save.isPending} onClick={() => toggle(s)}>
              {s.enabled ? 'Desligar moderação' : 'Ligar moderação'}
            </button>
          </section>
        ))}
      </div>
      {save.data && save.data.meta.released > 0 && <p className="text-sm text-live">{save.data.meta.released} liberado(s) e já no ar.</p>}
      {save.error && <p role="alert" className="text-sm text-alert">{(save.error as ApiError).message}</p>}
    </div>
  )
}

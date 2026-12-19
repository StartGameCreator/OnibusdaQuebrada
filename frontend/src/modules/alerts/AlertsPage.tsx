import { useMemo, useState, type FormEvent } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { BellPlus, BellRing, Trash2 } from 'lucide-react'
import { api, ApiError } from '@/services/api'
import { Empty, Loading, PageHeader } from '@/components/States'
import { enableNotifications, markHasAlerts, type PushResult } from '@/pwa/push'
import type { AppNotificationItem, PassengerAlertItem, TerminalOption } from '@/types/api'

const PUSH_MSG: Record<PushResult, string> = {
  subscribed: 'Pronto! Você receberá avisos no celular mesmo com o app fechado.',
  in_app_only: 'Notificações ativadas com o app aberto. Avisos com o app fechado dependem da configuração do servidor.',
  denied: 'Permissão negada. Você ainda verá os avisos dentro do app.',
  unsupported: 'Este navegador não oferece notificações. Os avisos aparecem dentro do app.',
}

/** "Meus alertas": avise quando o ônibus de um destino sair ou chegar a uma rodoviária. Sem cadastro. */
export function AlertsPage() {
  const qc = useQueryClient()
  const terminals = useQuery({ queryKey: ['terminals'], queryFn: () => api<{ data: TerminalOption[] }>('/terminals'), staleTime: 10 * 60_000 })
  const alerts = useQuery({ queryKey: ['passenger-alerts'], queryFn: () => api<{ data: PassengerAlertItem[] }>('/passenger-alerts', { device: true }) })
  const notifications = useQuery({
    queryKey: ['notifications'],
    queryFn: () => api<{ unread: number; data: AppNotificationItem[] }>('/notifications', { device: true }),
    refetchInterval: 30_000,
  })

  const [form, setForm] = useState({ terminal_id: '', event: 'departure' as 'departure' | 'arrival', target: '', repeat: false })
  const [pushMsg, setPushMsg] = useState<string | null>(null)

  const terminal = terminals.data?.data.find((t) => String(t.id) === form.terminal_id)
  // Opções de destino/linha conforme o terminal e o tipo de evento
  const targets = useMemo(() => {
    if (!terminal) return []
    const list = form.event === 'departure' ? terminal.departures : terminal.arrivals
    return list.map((x) => ({ value: `${x.line_id}|${x.destination}`, label: `${x.line_code} → ${x.destination}` }))
  }, [terminal, form.event])

  const create = useMutation({
    mutationFn: () => {
      const [lineId, destination] = form.target ? form.target.split('|') : [null, null]
      return api<{ message: string }>('/passenger-alerts', {
        method: 'POST', device: true,
        body: { terminal_id: Number(form.terminal_id), event: form.event, line_id: lineId ? Number(lineId) : null, destination, repeat: form.repeat },
      })
    },
    onSuccess: (res) => {
      markHasAlerts()
      setPushMsg(res.message)
      qc.invalidateQueries({ queryKey: ['passenger-alerts'] })
    },
  })
  const remove = useMutation({
    mutationFn: (id: number) => api(`/passenger-alerts/${id}`, { method: 'DELETE', device: true }),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['passenger-alerts'] }),
  })
  const read = useMutation({
    mutationFn: () => api('/notifications/read', { method: 'POST', device: true }),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['notifications'] }),
  })

  const submit = (e: FormEvent) => {
    e.preventDefault()
    create.mutate()
  }

  return (
    <>
      <PageHeader title="Meus alertas" subtitle="Saiba quando o ônibus sair ou chegar à rodoviária" />
      <div className="space-y-4 px-4">
        <form onSubmit={submit} className="surface space-y-3 p-4">
          <h2 className="flex items-center gap-2 font-bold"><BellPlus size={18} /> Novo alerta</h2>
          <label className="block"><span className="label">Rodoviária / terminal</span>
            <select className="field" required value={form.terminal_id} onChange={(e) => setForm({ ...form, terminal_id: e.target.value, target: '' })}>
              <option value="">Selecione</option>
              {terminals.data?.data.map((t) => <option key={t.id} value={t.id}>{t.name}{t.is_demo ? ' (demonstração)' : ''}</option>)}
            </select>
          </label>
          <div role="radiogroup" aria-label="Quando avisar" className="grid grid-cols-2 gap-2">
            {(['departure', 'arrival'] as const).map((ev) => (
              <button type="button" key={ev} role="radio" aria-checked={form.event === ev} onClick={() => setForm({ ...form, event: ev, target: '' })}
                className={`btn min-h-11 text-sm ${form.event === ev ? 'bg-brand text-ink' : 'bg-black/5 dark:bg-white/10'}`}>
                {ev === 'departure' ? 'Quando SAIR do terminal' : 'Quando CHEGAR ao terminal'}
              </button>
            ))}
          </div>
          <label className="block"><span className="label">Linha / destino</span>
            <select className="field" value={form.target} onChange={(e) => setForm({ ...form, target: e.target.value })} disabled={!terminal}>
              <option value="">Qualquer ônibus</option>
              {targets.map((t) => <option key={t.value} value={t.value}>{t.label}</option>)}
            </select>
          </label>
          <label className="flex items-center gap-2 text-sm">
            <input type="checkbox" checked={form.repeat} onChange={(e) => setForm({ ...form, repeat: e.target.checked })} />
            Avisar sempre (por 30 dias). Desmarcado: avisa só na próxima vez.
          </label>
          {create.error && <p role="alert" className="text-sm text-alert">{(create.error as ApiError).message}</p>}
          <button className="btn-primary w-full" disabled={!form.terminal_id || create.isPending}>Criar alerta</button>
        </form>

        <button className="btn-dark w-full" onClick={() => enableNotifications().then((r) => setPushMsg(PUSH_MSG[r]))}>
          <BellRing size={18} /> Ativar notificações no celular
        </button>
        {pushMsg && <p role="status" className="text-sm text-live">{pushMsg}</p>}

        <section>
          <h2 className="mb-2 font-bold">Alertas criados</h2>
          {alerts.isLoading && <Loading />}
          {alerts.data?.data.length === 0 && <Empty title="Nenhum alerta ainda" />}
          <ul className="space-y-2">
            {alerts.data?.data.map((a) => (
              <li key={a.id} className={`surface flex items-center gap-3 p-3 text-sm ${a.active ? '' : 'opacity-60'}`}>
                <div className="min-w-0 flex-1">
                  <p className="font-semibold">{a.event === 'departure' ? 'Saída de' : 'Chegada a'} {a.terminal}</p>
                  <p className="text-xs text-neutral-500">
                    {a.line_code ? `Linha ${a.line_code}` : 'Qualquer linha'}{a.destination ? ` → ${a.destination}` : ''} ·{' '}
                    {a.active ? (a.repeat ? 'sempre' : 'próxima vez') : 'concluído'}
                    {a.triggered_count > 0 && ` · avisado ${a.triggered_count}x`}
                  </p>
                </div>
                <button className="btn-ghost min-h-10 px-2 text-alert" onClick={() => remove.mutate(a.id)} aria-label="Apagar alerta"><Trash2 size={18} /></button>
              </li>
            ))}
          </ul>
        </section>

        <section>
          <div className="mb-2 flex items-center justify-between">
            <h2 className="font-bold">Avisos recebidos</h2>
            {!!notifications.data?.unread && <button className="text-sm underline" onClick={() => read.mutate()}>Marcar como lidos</button>}
          </div>
          {notifications.data?.data.length === 0 && <Empty title="Nenhum aviso recebido" />}
          <ul className="space-y-2">
            {notifications.data?.data.map((n) => (
              <li key={n.id} className={`surface p-3 text-sm ${n.read ? '' : 'ring-2 ring-brand'}`}>
                <p className="font-semibold">{n.title}</p>
                <p className="text-neutral-600 dark:text-neutral-300">{n.body}</p>
                <p className="text-xs text-neutral-500">{new Date(n.created_at).toLocaleString('pt-BR')}</p>
              </li>
            ))}
          </ul>
        </section>
        <p className="text-xs text-neutral-500">A saída e a chegada são detectadas pelo GPS do ônibus ao deixar ou entrar no terminal. Só funciona para ônibus que estão transmitindo localização.</p>
      </div>
    </>
  )
}

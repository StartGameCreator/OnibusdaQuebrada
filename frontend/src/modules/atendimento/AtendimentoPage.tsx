import { useState } from 'react'
import { Link } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowLeft, Circle, MessageCircle } from 'lucide-react'
import { ErrorState, Loading } from '@/components/States'
import { useWaEvents, wa, type WaEvent } from '@/services/wacrm'
import { CONN_LABEL, btn, type WaMe } from './common'
import { Conversations } from './Conversations'
import { Funnel } from './Funnel'
import { WaDashboard } from './WaDashboard'
import { WaSettings } from './WaSettings'

type Tab = 'conversas' | 'funil' | 'painel' | 'config'

/** WhatsApp CRM com IA (ADR-086): até 4 atendentes num número, robô com dados reais do ecossistema. */
export function AtendimentoPage() {
  const qc = useQueryClient()
  const [tab, setTab] = useState<Tab>('conversas')
  const [live, setLive] = useState(false)
  const me = useQuery({ queryKey: ['wa-me'], queryFn: () => wa<{ data: WaMe }>('/me'), retry: false })
  const conn = useQuery({ queryKey: ['wa-conn'], queryFn: () => wa<{ data: { status: string; detail: string; connector: string } }>('/connection'), enabled: !!me.data, refetchInterval: 60000 })
  const presence = useMutation({
    mutationFn: (online: boolean) => wa('/presence', { method: 'POST', body: { online } }),
    onSuccess: () => { void qc.invalidateQueries({ queryKey: ['wa-me'] }); void qc.invalidateQueries({ queryKey: ['wa-convs'] }) },
  })

  useWaEvents((e: WaEvent) => {
    if (e.event === 'ws.open') setLive(true)
    else if (e.event === 'ws.closed') setLive(false)
    else if (e.event === 'connection') void qc.invalidateQueries({ queryKey: ['wa-conn'] })
    else if (e.event === 'agents.updated') void qc.invalidateQueries({ queryKey: ['wa-agents'] })
    else if (e.event === 'contact.updated') void qc.invalidateQueries({ queryKey: ['wa-contacts'] })
    else if (e.event !== 'ping') {
      void qc.invalidateQueries({ queryKey: ['wa-convs'] })
      if (e.conversation_id) void qc.invalidateQueries({ queryKey: ['wa-conv', e.conversation_id] })
      if (e.event === 'message.new' && e.direction === 'in' && document.hidden && 'Notification' in window && Notification.permission === 'granted') {
        new Notification('Nova mensagem no WhatsApp', { body: 'Abra o atendimento para responder.', tag: 'wacrm' })
      }
    }
  }, !!me.data)

  if (me.isLoading) return <Loading label="Abrindo o atendimento…" />
  if (me.error) {
    return (
      <div className="mx-auto max-w-md p-6 text-center">
        <MessageCircle className="mx-auto h-10 w-10 text-emerald-600" aria-hidden />
        <h1 className="mt-2 text-xl font-black">Atendimento WhatsApp</h1>
        <div className="mt-3"><ErrorState error={me.error} /></div>
        <Link to="/" className="mt-4 inline-block text-sm underline">Voltar ao início</Link>
      </div>
    )
  }
  const m = me.data!.data
  const st = conn.data?.data.status ?? 'disconnected'
  const tabs: [Tab, string][] = [['conversas', 'Conversas'], ['funil', 'Funil'], ['painel', 'Indicadores'], ...(m.is_admin ? [['config', 'Configurações'] as [Tab, string]] : [])]

  return (
    <div className="flex h-dvh flex-col bg-neutral-100 text-neutral-900 dark:bg-neutral-950 dark:text-neutral-100">
      <header className="flex flex-wrap items-center gap-2 border-b border-black/5 bg-white px-3 py-2 dark:border-white/10 dark:bg-neutral-900">
        <Link to="/" aria-label="Voltar ao site" className="rounded p-1 hover:bg-black/5"><ArrowLeft className="h-4 w-4" /></Link>
        <MessageCircle className="h-5 w-5 text-emerald-600" aria-hidden />
        <h1 className="font-black">Atendimento WhatsApp</h1>
        <span className={`rounded-full px-2 py-0.5 text-xs font-semibold ${st === 'connected' ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-200' : 'bg-amber-100 text-amber-900 dark:bg-amber-900/40 dark:text-amber-100'}`}
          title={conn.data?.data.detail}>{CONN_LABEL[st] ?? st}{conn.data?.data.connector === 'simulator' ? ' (simulador)' : ''}</span>
        {!live && <span className="text-xs text-neutral-500">reconectando ao tempo real…</span>}
        <nav className="ml-auto flex gap-1" aria-label="Seções">
          {tabs.map(([k, l]) => <button key={k} type="button" onClick={() => setTab(k)} aria-current={tab === k}
            className={`${btn} ${tab === k ? 'bg-emerald-600 text-white' : 'hover:bg-black/5 dark:hover:bg-white/10'}`}>{l}</button>)}
        </nav>
        {m.agent ? (
          <button type="button" disabled={presence.isPending} onClick={() => presence.mutate(!m.agent!.online)}
            className={`${btn} ${m.agent.online ? 'bg-emerald-100 text-emerald-900 dark:bg-emerald-900/40 dark:text-emerald-100' : 'bg-neutral-200 dark:bg-neutral-800'}`}
            title="Online: recebe conversas da fila automaticamente">
            <Circle className={`h-2.5 w-2.5 ${m.agent.online ? 'fill-emerald-500 text-emerald-500' : 'text-neutral-400'}`} />
            {m.agent.online ? 'Online' : 'Ausente'}
          </button>
        ) : <span className="text-xs text-neutral-500">Administrador (sem atendimento)</span>}
      </header>
      <main className="min-h-0 flex-1">
        {tab === 'conversas' && <Conversations me={m} />}
        {tab === 'funil' && <div className="h-full overflow-auto p-3"><Funnel me={m} onOpen={() => setTab('conversas')} /></div>}
        {tab === 'painel' && <div className="h-full overflow-auto p-3"><WaDashboard /></div>}
        {tab === 'config' && m.is_admin && <div className="h-full overflow-auto p-3"><WaSettings me={m} /></div>}
      </main>
    </div>
  )
}

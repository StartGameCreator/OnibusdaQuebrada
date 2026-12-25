import { useState } from 'react'
import { Link } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowLeft, BarChart3, Circle, Headset, KanbanSquare, MessageCircle, MessagesSquare, Settings, Sun, Users, X } from 'lucide-react'
import { ErrorState, Loading } from '@/components/States'
import { showSystemNotification } from '@/pwa/push'
import { useWaEvents, wa, type WaEvent } from '@/services/wacrm'
import { CONN_LABEL, btn, btnDark, type WaMe } from './common'
import { ContactPanel } from './ContactPanel'
import { Contacts } from './Contacts'
import { Conversations } from './Conversations'
import { Deals } from './Deals'
import { Reports } from './Reports'
import { Today } from './Today'
import { WaSettings } from './WaSettings'
import { useWaNav, type Tab } from './nav'

/** Só avisa com a tela em segundo plano; na frente, a lista já se atualiza sozinha. */
const notify = (title: string, body: string, tag: string, url: string) => { if (document.hidden) void showSystemNotification(title, body, url, tag) }

const EVENTS: Record<string, string[]> = {
  connection: ['wa-conn', 'wa-today'], 'agents.updated': ['wa-agents', 'wa-goals'],
  'contact.updated': ['wa-contacts', 'wa-contact', 'wa-convs', 'wa-news'], 'deal.updated': ['wa-deals', 'wa-contact', 'wa-contacts', 'wa-today', 'wa-sales', 'wa-goals'],
  'task.updated': ['wa-tasks', 'wa-today', 'wa-contact', 'wa-deals'], 'task.due': ['wa-tasks', 'wa-today'],
}

/** CRM do WhatsApp (ADR-086 e ADR-096): atendimento em equipe, funil de vendas, tarefas e ficha do cliente. */
export function AtendimentoPage() {
  const qc = useQueryClient()
  const nav = useWaNav()
  const [live, setLive] = useState(false)
  const me = useQuery({ queryKey: ['wa-me'], queryFn: () => wa<{ data: WaMe }>('/me'), retry: false })
  const conn = useQuery({ queryKey: ['wa-conn'], queryFn: () => wa<{ data: { status: string; detail: string; connector: string } }>('/connection'), enabled: !!me.data, refetchInterval: 60000 })
  const reload = (...keys: string[]) => { for (const k of keys) void qc.invalidateQueries({ queryKey: [k] }) }
  const presence = useMutation({ mutationFn: (online: boolean) => wa('/presence', { method: 'POST', body: { online } }), onSuccess: () => reload('wa-me', 'wa-convs', 'wa-agents', 'wa-today') })
  // o administrador se cadastra como atendente com a própria conta, pela mesma rota da tela Atendentes
  const join = useMutation({ mutationFn: (u: WaMe['user']) => wa('/agents', { method: 'POST', body: { email: u.email, name: u.name } }), onSuccess: () => reload('wa-me', 'wa-agents', 'wa-today') })

  useWaEvents((e: WaEvent) => {
    if (e.event === 'ws.open') { setLive(true); return }
    if (e.event === 'ws.closed') { setLive(false); return }
    if (e.event === 'ping') return
    if (EVENTS[e.event]) reload(...EVENTS[e.event])
    else {
      reload('wa-convs', 'wa-today')
      if (e.conversation_id) void qc.invalidateQueries({ queryKey: ['wa-conv', e.conversation_id] })
    }
    if (e.event === 'message.new' && e.direction === 'in') notify('Nova mensagem no WhatsApp', 'Abra o atendimento para responder.', 'wacrm', `/atendimento?aba=conversas&conversa=${e.conversation_id}`)
    if (e.event === 'task.due' && (e.agent_id == null || e.agent_id === me.data?.data.agent?.id)) notify('Tarefa do atendimento', 'Chegou a hora de uma tarefa sua.', `wacrm-t${e.task_id}`, '/atendimento')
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
  const tab = nav.tab === 'config' && !m.is_admin ? 'hoje' : nav.tab
  const st = conn.data?.data.status
  const tabs: [Tab, string, typeof Sun][] = [['hoje', 'Hoje', Sun], ['conversas', 'Conversas', MessagesSquare], ['negocios', 'Negócios', KanbanSquare], ['contatos', 'Contatos', Users],
    ['indicadores', 'Números', BarChart3], ...(m.is_admin ? [['config', 'Ajustes', Settings] as [Tab, string, typeof Sun]] : [])]
  const inThread = tab === 'conversas' && nav.conversa !== null
  const pane = 'h-full overflow-auto p-3'

  return (
    <div className="flex h-dvh flex-col bg-neutral-100 text-neutral-900 dark:bg-neutral-950 dark:text-neutral-100">
      <header className={`${inThread ? 'hidden md:flex' : 'flex'} items-center gap-2 border-b border-black/5 bg-white px-3 py-2 dark:border-white/10 dark:bg-neutral-900`}>
        <Link to="/" aria-label="Voltar ao site" className="rounded-full p-2 hover:bg-black/5 dark:hover:bg-white/10"><ArrowLeft className="h-5 w-5" /></Link>
        <div className="min-w-0">
          <h1 className="truncate font-black leading-tight">Atendimento</h1>
          <p className="flex items-center gap-1.5 truncate text-xs text-neutral-600 dark:text-neutral-400" title={conn.data?.data.detail}>
            <span className={`h-2 w-2 shrink-0 rounded-full ${st === 'connected' ? 'bg-emerald-500' : 'bg-amber-500'}`} />
            {st ? CONN_LABEL[st] ?? st : 'Verificando…'}{conn.data?.data.connector === 'simulator' ? ' (simulador)' : ''}{live ? '' : ' · reconectando…'}</p>
        </div>
        <nav className="ml-4 hidden gap-1 md:flex" aria-label="Seções">
          {tabs.map(([k, l]) => <button key={k} type="button" onClick={() => nav.go({ aba: k })} aria-current={tab === k ? 'page' : undefined}
            className={`${btn} text-sm ${tab === k ? 'bg-emerald-600 text-white' : 'hover:bg-black/5 dark:hover:bg-white/10'}`}>{l}</button>)}
        </nav>
        <div className="ml-auto shrink-0">
          {m.agent ? (
            <button type="button" disabled={presence.isPending} onClick={() => presence.mutate(!m.agent!.online)} title="Online: recebe conversas da fila automaticamente"
              className={`${btn} min-h-10 px-3 ${m.agent.online ? 'bg-emerald-100 text-emerald-900 dark:bg-emerald-900/40 dark:text-emerald-100' : 'bg-neutral-200 dark:bg-neutral-800'}`}>
              <Circle className={`h-2.5 w-2.5 ${m.agent.online ? 'fill-emerald-500 text-emerald-500' : 'text-neutral-400'}`} />{m.agent.online ? 'Online' : 'Ausente'}</button>
          ) : <button type="button" disabled={join.isPending} onClick={() => join.mutate(m.user)} title="Cadastra você como atendente para responder os clientes" className={`${btnDark} min-h-10 px-3`}><Headset className="h-4 w-4" /> Quero atender</button>}
        </div>
      </header>
      {(join.error || presence.error) && <ErrorState error={join.error ?? presence.error} />}
      <main className="min-h-0 flex-1">
        {tab === 'hoje' && <div className={pane}><Today me={m} nav={nav} /></div>}
        {tab === 'conversas' && <Conversations me={m} sel={nav.conversa} onSel={(id) => nav.go({ conversa: id })} />}
        {tab === 'negocios' && <div className="h-full p-3"><Deals me={m} nav={nav} /></div>}
        {tab === 'contatos' && <div className={pane}><Contacts me={m} nav={nav} /></div>}
        {tab === 'indicadores' && <div className={pane}><Reports me={m} /></div>}
        {tab === 'config' && <div className={pane}><WaSettings me={m} /></div>}
      </main>
      <nav aria-label="Seções" className={`${inThread ? 'hidden' : 'flex'} border-t border-black/5 bg-white pb-[env(safe-area-inset-bottom)] md:hidden dark:border-white/10 dark:bg-neutral-900`}>
        {tabs.map(([k, l, I]) => <button key={k} type="button" onClick={() => nav.go({ aba: k })} aria-current={tab === k ? 'page' : undefined}
          className={`flex min-w-0 flex-1 flex-col items-center gap-0.5 py-2 text-[10px] font-semibold tracking-tight ${tab === k ? 'text-emerald-700 dark:text-emerald-400' : 'text-neutral-500'}`}><I className="h-5 w-5" aria-hidden />{l}</button>)}
      </nav>
      {nav.contato && (
        <aside aria-label="Ficha do cliente" className="fixed inset-0 z-40 overflow-y-auto bg-white p-4 sm:left-auto sm:w-[28rem] sm:shadow-2xl dark:bg-neutral-900">
          <button type="button" onClick={() => nav.go({ contato: null })} className="float-right rounded-full p-2 hover:bg-black/5 dark:hover:bg-white/10" aria-label="Fechar ficha"><X className="h-5 w-5" /></button>
          <ContactPanel id={nav.contato} me={m} onConversation={(id) => nav.go({ aba: 'conversas', conversa: id })} onErased={() => nav.go({ contato: null })} />
        </aside>)}
    </div>
  )
}

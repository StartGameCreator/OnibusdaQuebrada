import { useState, type ReactNode } from 'react'
import { useQuery } from '@tanstack/react-query'
import { AlarmClock, BellRing, CheckCircle2, Circle, Clock3, Plus } from 'lucide-react'
import { ErrorState, Loading } from '@/components/States'
import { wa } from '@/services/wacrm'
import { TaskForm } from './forms'
import { GoalsToday } from './Goals'
import { TaskList } from './Tasks'
import { ago, box, btnDark, chip, dayLabel, money, type WaConv, type WaDeal, type WaMe, type WaTask } from './common'
import type { useWaNav } from './nav'

interface TodayData {
  tasks: WaTask[]; waiting: WaConv[]; idle_deals: WaDeal[]; idle_total: number; late_deals: WaDeal[]; late_total: number
  setup: { whatsapp: boolean; agents: boolean; faq: boolean } | null
}
type Nav = ReturnType<typeof useWaNav>

function Block({ title, count, children, action }: { title: string; count?: number; children: ReactNode; action?: ReactNode }) {
  return <section className={box}><div className="mb-1 flex items-center gap-2"><h2 className="font-black">{title}</h2>
    {!!count && <span className="rounded-full bg-neutral-200 px-2 text-xs font-bold tabular-nums dark:bg-neutral-700">{count}</span>}<span className="ml-auto">{action}</span></div>{children}</section>
}

const none = (t: string) => <p className="text-sm text-neutral-500">{t}</p>

/** Primeira tela: o que precisa de ação agora, sem procurar em outras abas. */
export function Today({ me, nav }: { me: WaMe; nav: Nav }) {
  const [adding, setAdding] = useState(false)
  const [view, setView] = useState<'hoje' | 'open' | 'done'>('hoje')
  const [perm, setPerm] = useState(typeof Notification === 'undefined' ? 'denied' : Notification.permission)
  const r = useQuery({ queryKey: ['wa-today'], queryFn: () => wa<{ data: TodayData }>('/today'), refetchInterval: 60000 })
  const list = useQuery({ queryKey: ['wa-tasks', view], queryFn: () => wa<{ data: WaTask[] }>(`/tasks?status=${view}`), enabled: view !== 'hoje' })
  if (r.isLoading) return <Loading />
  if (r.error) return <ErrorState error={r.error} />
  const d = r.data!.data
  const tasks = view === 'hoje' ? d.tasks : list.data?.data ?? []
  const openContact = (id: number) => nav.go({ contato: id })
  const deal = (x: WaDeal, info: string) => (
    <li key={x.id}><button type="button" onClick={() => openContact(x.contact.id)} className="flex w-full items-baseline gap-2 py-2 text-left text-sm">
      <span className="min-w-0 flex-1"><b className="block truncate">{x.title}</b><span className="text-xs text-neutral-500">{x.contact.name} · {info}</span></span>
      <span className="shrink-0 font-semibold tabular-nums">{money(x.value_cents)}</span></button></li>)
  const steps: [boolean, string, string][] = d.setup ? [
    [d.setup.whatsapp, 'Conectar o número lendo o QR code', 'Sem isso, nenhuma mensagem chega.'],
    [d.setup.agents, 'Cadastrar quem vai atender', 'Só atendente cadastrado responde ao cliente.'],
    [d.setup.faq, 'Escrever as dúvidas frequentes', 'O robô responde com esses textos.'],
  ] : []

  return (
    <div className="mx-auto grid max-w-6xl gap-3 lg:grid-cols-2">
      {steps.some(([ok]) => !ok) && (
        <section className={`${box} lg:col-span-2`}>
          <h2 className="font-black">Falta para começar a atender</h2>
          <ul className="mt-2 grid gap-2 sm:grid-cols-3">{steps.map(([ok, t, why]) => <li key={t} className="flex gap-2 text-sm">
            {ok ? <CheckCircle2 className="h-5 w-5 shrink-0 text-emerald-600" aria-label="Feito" /> : <Circle className="h-5 w-5 shrink-0 text-amber-600" aria-label="Falta" />}
            <span><b className={ok ? 'font-normal text-neutral-500' : ''}>{t}</b>{!ok && <span className="block text-xs text-neutral-500">{why}</span>}</span></li>)}</ul>
          <button type="button" className={`${btnDark} mt-3 min-h-10`} onClick={() => nav.go({ aba: 'config' })}>Abrir configurações</button>
        </section>)}
      {perm === 'default' && (
        <button type="button" onClick={() => void Notification.requestPermission().then(setPerm)} className={`${box} flex items-center gap-3 text-left text-sm lg:col-span-2`}>
          <BellRing className="h-5 w-5 shrink-0 text-emerald-600" /><span><b>Ativar avisos neste aparelho</b><span className="block text-xs text-neutral-500">Mensagem nova e tarefa vencendo aparecem como notificação enquanto o atendimento estiver aberto.</span></span></button>)}

      <GoalsToday me={me} />

      <Block title="Esperando resposta" count={d.waiting.length}>
        {d.waiting.length ? <ul className="divide-y divide-black/5 dark:divide-white/10">{d.waiting.map((v) => (
          <li key={v.id}><button type="button" onClick={() => nav.go({ aba: 'conversas', conversa: v.id })} className="flex w-full items-baseline gap-2 py-2 text-left text-sm">
            <span className="min-w-0 flex-1"><b className="block truncate">{v.contact.name}</b><span className="block truncate text-xs text-neutral-500">{v.last?.body}</span></span>
            <span className="flex shrink-0 items-center gap-1 text-xs font-semibold text-amber-800 dark:text-amber-300"><Clock3 className="h-3.5 w-3.5" />{ago(v.last_message_at)}</span></button></li>))}</ul>
          : none('Ninguém esperando. Tudo respondido.')}
      </Block>

      <Block title="Tarefas" count={view === 'hoje' ? d.tasks.length : undefined}
        action={<button type="button" className={btnDark} onClick={() => setAdding(true)}><Plus className="h-3.5 w-3.5" /> Tarefa</button>}>
        <div className="my-2 flex gap-1">{([['hoje', 'Até hoje'], ['open', 'Todas'], ['done', 'Concluídas']] as const).map(([k, l]) => <button key={k} type="button" aria-pressed={view === k} onClick={() => setView(k)} className={chip(view === k)}>{l}</button>)}</div>
        {view !== 'hoje' && list.isLoading ? <Loading /> : list.error && view !== 'hoje' ? <ErrorState error={list.error} />
          : tasks.length ? <TaskList tasks={tasks} me={me} onContact={openContact} /> : none(view === 'hoje' ? 'Nada marcado para hoje.' : 'Nenhuma tarefa aqui.')}
      </Block>

      <Block title="Negócios sem próximo passo" count={d.idle_total}>
        {d.idle_total ? <ul className="divide-y divide-black/5 dark:divide-white/10">{d.idle_deals.map((x) => deal(x, `${x.stage_label} ${ago(x.stage_at)}`))}</ul>
          : none('Todo negócio aberto tem uma tarefa marcada.')}
      </Block>
      <Block title="Previsão vencida" count={d.late_total}>
        {d.late_total ? <ul className="divide-y divide-black/5 dark:divide-white/10">{d.late_deals.map((x) => deal(x, `devia fechar em ${dayLabel(x.expected_close!)}`))}</ul>
          : none('Nenhum negócio passou da data prevista.')}
      </Block>
      {adding && <TaskForm me={me} onClose={() => setAdding(false)} />}
      <p className="flex items-center gap-1 text-xs text-neutral-500 lg:col-span-2"><AlarmClock className="h-3.5 w-3.5" /> {me.agent ? 'Aqui aparece o que é seu e o que está sem responsável.' : 'Você é administrador: aqui aparece o de toda a equipe.'}</p>
    </div>
  )
}

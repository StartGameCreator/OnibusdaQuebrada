import { useState } from 'react'
import { useMutation, useQuery } from '@tanstack/react-query'
import { AlarmClock, CalendarDays, MessageCircle, Pencil, Plus, Search } from 'lucide-react'
import { ErrorState, Loading } from '@/components/States'
import { wa } from '@/services/wacrm'
import { CloseDeal, DealForm, TaskForm, filterSelect, useAgents, useRefresh } from './forms'
import { ago, btnDark, dayLabel, dueLabel, inp, inpBase, localDate, money, plural, type WaDeal, type WaMe } from './common'
import type { useWaNav } from './nav'

export interface Board { data: WaDeal[]; meta: { stages: { key: string; name: string; total: number; value_cents: number }[]; lost_reasons: string[] } }

const icon = 'rounded-full p-2 text-neutral-500 hover:bg-black/5 dark:hover:bg-white/10'

/** Muda a etapa. Ganho e perdido passam pela janela de fechamento. */
export function useMove(reasons: string[]) {
  const refresh = useRefresh()
  const [closing, setClosing] = useState<{ deal: WaDeal; stage: 'ganho' | 'perdido' } | null>(null)
  const m = useMutation({ mutationFn: ([id, stage]: [number, string]) => wa(`/deals/${id}/move`, { method: 'POST', body: { stage } }), onSuccess: refresh })
  return {
    move: (deal: WaDeal, stage: string) => {
      if (stage === deal.stage) return
      if (stage === 'ganho' || stage === 'perdido') setClosing({ deal, stage })
      else m.mutate([deal.id, stage])
    },
    error: m.error,
    sheet: closing && <CloseDeal {...closing} reasons={reasons} onClose={() => setClosing(null)} />,
  }
}

/** Funil de vendas: arrasta no computador; no celular, desliza as etapas e muda pelo seletor do cartão. */
export function Deals({ me, nav }: { me: WaMe; nav: ReturnType<typeof useWaNav> }) {
  const [q, setQ] = useState('')
  const [owner, setOwner] = useState('')
  const [topic, setTopic] = useState('')
  const [form, setForm] = useState<WaDeal | 'new' | null>(null)
  const [task, setTask] = useState<WaDeal | null>(null)
  const [over, setOver] = useState<string | null>(null)
  const agents = useAgents()
  const qs = new URLSearchParams({ ...(q.trim() ? { q: q.trim() } : {}), ...(owner ? { owner } : {}), ...(topic ? { topic } : {}) }).toString()
  const r = useQuery({ queryKey: ['wa-deals', qs], queryFn: () => wa<Board>(`/deals?${qs}`), placeholderData: (p) => p })
  const mv = useMove(r.data?.meta.lost_reasons ?? [])
  const today = localDate(new Date())
  const stages = r.data?.meta.stages ?? []
  const open = stages.filter((s) => s.key !== 'ganho' && s.key !== 'perdido')
  const total = open.reduce((a, s) => a + s.total, 0)

  return (
    <div className="flex h-full flex-col gap-3">
      <div className="flex items-center gap-3">
        <div><p className="text-xs text-neutral-500">Em aberto: {plural(total, 'negócio', 'negócios')}</p>
          <p className="text-xl font-black tabular-nums">{money(open.reduce((a, s) => a + s.value_cents, 0))}</p></div>
        <button type="button" className={`${btnDark} ml-auto min-h-11 px-4 text-sm`} onClick={() => setForm('new')}><Plus className="h-4 w-4" /> Negócio</button>
      </div>
      <div className="grid grid-cols-2 gap-2 sm:flex">
        <label className="relative col-span-2 sm:w-64"><Search className="absolute left-2 top-2.5 h-4 w-4 text-neutral-400" aria-hidden /><input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Cliente ou negócio" className={`${inp} pl-8`} aria-label="Buscar negócio" /></label>
        <select value={owner} onChange={(e) => setOwner(e.target.value)} className={filterSelect} aria-label="Responsável"><option value="">Toda a equipe</option><option value="none">Sem responsável</option>{agents.map((a) => <option key={a.id} value={a.id}>{a.name}</option>)}</select>
        <select value={topic} onChange={(e) => setTopic(e.target.value)} className={filterSelect} aria-label="Assunto"><option value="">Todos os assuntos</option>{Object.entries(me.topics).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select>
      </div>
      {(r.error || mv.error) && <ErrorState error={r.error ?? mv.error} />}
      {r.isLoading ? <Loading /> : (
        <div className="-mx-3 flex min-h-0 flex-1 snap-x snap-mandatory gap-3 overflow-x-auto px-3 pb-2 sm:snap-none">
          {stages.map((s) => (
            <section key={s.key} aria-label={s.name} onDragOver={(e) => { e.preventDefault(); setOver(s.key) }} onDragLeave={() => setOver(null)}
              onDrop={(e) => { e.preventDefault(); setOver(null); const d = r.data!.data.find((x) => x.id === Number(e.dataTransfer.getData('text/plain'))); if (d) mv.move(d, s.key) }}
              className={`flex w-[82vw] shrink-0 snap-center flex-col rounded-xl bg-white/60 p-2 ring-1 sm:w-72 dark:bg-neutral-900/60 ${over === s.key ? 'ring-2 ring-emerald-600' : 'ring-black/5 dark:ring-white/10'}`}>
              <h2 className="flex items-baseline gap-2 px-1 text-sm font-black">{s.name}<span className="font-semibold text-neutral-500">{s.total}</span><span className="ml-auto text-xs font-semibold tabular-nums text-neutral-500">{money(s.value_cents)}</span></h2>
              {(s.key === 'ganho' || s.key === 'perdido') && <p className="px-1 text-[11px] text-neutral-500">Últimos 30 dias</p>}
              <ul className="mt-2 min-h-24 flex-1 space-y-2 overflow-y-auto p-0.5">
                {r.data!.data.filter((d) => d.stage === s.key).map((d) => (
                  <li key={d.id} draggable onDragStart={(e) => e.dataTransfer.setData('text/plain', String(d.id))} className="rounded-lg bg-white p-3 text-sm shadow-sm ring-1 ring-black/5 sm:cursor-grab dark:bg-neutral-800 dark:ring-white/10">
                    <button type="button" className="block w-full text-left" onClick={() => nav.go({ contato: d.contact.id })}>
                      <span className="block font-bold">{d.title}</span><span className="block text-xs text-neutral-500">{d.contact.name}{d.agent ? ` · ${d.agent.name.split(' ')[0]}` : ' · sem responsável'}</span>
                      <span className="mt-1 block text-base font-black tabular-nums">{money(d.value_cents)}</span></button>
                    <p className="mt-1 space-y-0.5 text-xs text-neutral-500">
                      {d.status === 'open' ? <>
                        {d.expected_close && <span className={`flex items-center gap-1 ${d.expected_close < today ? 'font-bold text-red-700 dark:text-red-400' : ''}`}><CalendarDays className="h-3.5 w-3.5" /> {d.expected_close < today ? 'Devia fechar em' : 'Previsto para'} {dayLabel(d.expected_close)}</span>}
                        <span className={`flex items-center gap-1 ${d.next_task_at ? '' : 'text-amber-800 dark:text-amber-300'}`}><AlarmClock className="h-3.5 w-3.5" /> {d.next_task_at ? `Tarefa ${dueLabel(d.next_task_at)}` : 'Sem próximo passo'}</span>
                      </> : <span>{d.status === 'lost' ? `${d.lost_reason} · ` : ''}{ago(d.closed_at!)}</span>}
                    </p>
                    <div className="mt-1 flex items-center">
                      <select value={d.stage} onChange={(e) => mv.move(d, e.target.value)} className={`${inpBase} min-w-0 flex-1 text-xs`} aria-label={`Etapa de ${d.title}`}>{stages.map((x) => <option key={x.key} value={x.key}>{x.name}</option>)}</select>
                      {d.status === 'open' && <button type="button" className={icon} aria-label={`Marcar tarefa: ${d.title}`} title="Marcar tarefa" onClick={() => setTask(d)}><AlarmClock className="h-4 w-4" /></button>}
                      {d.conversation_id && <button type="button" className={icon} aria-label={`Abrir conversa com ${d.contact.name}`} title="Abrir conversa" onClick={() => nav.go({ aba: 'conversas', conversa: d.conversation_id })}><MessageCircle className="h-4 w-4" /></button>}
                      <button type="button" className={icon} aria-label={`Editar: ${d.title}`} title="Editar" onClick={() => setForm(d)}><Pencil className="h-4 w-4" /></button>
                    </div>
                  </li>))}
                {!s.total && <li className="px-1 py-4 text-center text-xs text-neutral-500">Nenhum negócio nesta etapa.</li>}
              </ul>
            </section>))}
        </div>)}
      {form && <DealForm me={me} deal={form === 'new' ? undefined : form} onClose={() => setForm(null)} />}
      {task && <TaskForm me={me} deal={task} onClose={() => setTask(null)} />}
      {mv.sheet}
    </div>
  )
}

import { useState } from 'react'
import { useMutation } from '@tanstack/react-query'
import { Check, Pencil } from 'lucide-react'
import { ErrorState } from '@/components/States'
import { wa } from '@/services/wacrm'
import { TaskForm, useRefresh } from './forms'
import { dueLabel, type WaMe, type WaTask } from './common'

export function TaskList({ tasks, me, onContact }: { tasks: WaTask[]; me: WaMe; onContact?: (id: number) => void }) {
  const refresh = useRefresh()
  const [edit, setEdit] = useState<WaTask | null>(null)
  const done = useMutation({ mutationFn: (t: WaTask) => wa(`/tasks/${t.id}`, { method: 'PATCH', body: { done: !t.done_at } }), onSuccess: refresh })
  return (
    <>
      {done.error && <ErrorState error={done.error} />}
      <ul className="divide-y divide-black/5 dark:divide-white/10">
        {tasks.map((t) => (
          <li key={t.id} className="flex items-start gap-3 py-2">
            <button type="button" disabled={done.isPending} onClick={() => done.mutate(t)} aria-label={t.done_at ? `Reabrir: ${t.title}` : `Concluir: ${t.title}`}
              className={`mt-0.5 grid h-7 w-7 shrink-0 place-items-center rounded-full border-2 ${t.done_at ? 'border-emerald-600 bg-emerald-600 text-white' : 'border-neutral-400 hover:border-emerald-600'}`}>{t.done_at && <Check className="h-4 w-4" />}</button>
            <div className="min-w-0 flex-1 text-sm">
              <p className={`font-semibold ${t.done_at ? 'text-neutral-500 line-through' : ''}`}>{t.title}</p>
              <p className="text-xs text-neutral-500">
                <span className={t.overdue ? 'font-bold text-red-700 dark:text-red-400' : ''}>{t.overdue ? 'Atrasada · ' : ''}{dueLabel(t.due_at)}</span>
                {t.contact && <> · {onContact ? <button type="button" className="underline" onClick={() => onContact(t.contact!.id)}>{t.contact.name}</button> : t.contact.name}</>}
                {t.deal && ` · ${t.deal.title}`}{t.agent ? ` · ${t.agent.name.split(' ')[0]}` : ' · sem responsável'}
              </p>
            </div>
            <button type="button" onClick={() => setEdit(t)} aria-label={`Editar: ${t.title}`} className="rounded-full p-2 text-neutral-500 hover:bg-black/5 dark:hover:bg-white/10"><Pencil className="h-4 w-4" /></button>
          </li>
        ))}
      </ul>
      {edit && <TaskForm me={me} task={edit} onClose={() => setEdit(null)} />}
    </>
  )
}

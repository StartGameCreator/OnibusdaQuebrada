import { useEffect, useState, type ReactNode } from 'react'
import { useMutation, useQuery } from '@tanstack/react-query'
import { CircleDollarSign, ListChecks, Megaphone, MessageCircle, Pencil, Plus, Star, StickyNote, Trophy, UserRound, XCircle } from 'lucide-react'
import { ErrorState, Loading } from '@/components/States'
import { wa } from '@/services/wacrm'
import { useMove, type Board } from './Deals'
import { DealForm, OwnerSelect, TaskForm, useRefresh } from './forms'
import { EcoPanel } from './EcoPanel'
import { TaskList } from './Tasks'
import { btnDark, btnLine, dueLabel, inp, inpBase, money, phoneFmt, type WaContactFull, type WaDeal, type WaMe } from './common'

const ICON: Record<string, typeof MessageCircle> = { conversation: MessageCircle, note: StickyNote, deal: CircleDollarSign, won: Trophy, lost: XCircle, task: ListChecks, survey: Star, news: Megaphone }
const H = ({ children, action }: { children: ReactNode; action?: ReactNode }) => <div className="mb-1 mt-5 flex items-center"><h3 className="font-black">{children}</h3><span className="ml-auto">{action}</span></div>

/** Ficha do cliente: a mesma ao lado da conversa, no funil e na lista de contatos. */
export function ContactPanel({ id, me, onConversation, onErased }: { id: number; me: WaMe; onConversation?: (id: number) => void; onErased?: () => void }) {
  const refresh = useRefresh()
  const [tag, setTag] = useState('')
  const [note, setNote] = useState('')
  const [deal, setDeal] = useState<WaDeal | 'new' | null>(null)
  const [task, setTask] = useState(false)
  const r = useQuery({ queryKey: ['wa-contact', id], queryFn: () => wa<{ data: WaContactFull }>(`/contacts/${id}`) })
  const board = useQuery({ queryKey: ['wa-deals', ''], queryFn: () => wa<Board>('/deals?') })
  const mv = useMove(board.data?.meta.lost_reasons ?? [])
  const patch = useMutation({ mutationFn: (b: object) => wa(`/contacts/${id}`, { method: 'PATCH', body: b }), onSuccess: refresh })
  const addNote = useMutation({ mutationFn: () => wa(`/contacts/${id}/notes`, { method: 'POST', body: { body: note } }), onSuccess: () => { setNote(''); refresh() } })
  const leave = useMutation({ mutationFn: () => wa(`/contacts/${id}/news`, { method: 'DELETE' }), onSuccess: refresh })
  const erase = useMutation({ mutationFn: () => wa(`/contacts/${id}`, { method: 'DELETE' }), onSuccess: () => { onErased?.(); refresh() } })
  if (r.isLoading) return <Loading />
  if (r.error) return <ErrorState error={r.error} />
  const c = r.data!.data
  return (
    <div className="text-sm">
      <h2 className="text-xl font-black">{c.name}</h2>
      <p className="text-neutral-500">{phoneFmt(c.phone)}{c.push_name && c.push_name !== c.name ? ` · no WhatsApp: ${c.push_name}` : ''}</p>
      {onConversation && (c.conversation_id
        ? <button type="button" className={`${btnDark} mt-2 min-h-10`} onClick={() => onConversation(c.conversation_id!)}><MessageCircle className="h-4 w-4" /> Abrir conversa</button>
        : <p className="mt-1 text-xs text-neutral-500">Ainda não escreveu para o atendimento. A conversa abre quando chegar a primeira mensagem.</p>)}
      <div className="mt-2 flex flex-wrap gap-1">
        {c.tags.map((t) => <button key={t} type="button" aria-label={`Remover etiqueta ${t}`} onClick={() => patch.mutate({ tags: c.tags.filter((x) => x !== t) })} className="rounded-full bg-emerald-100 px-2.5 py-1 text-xs dark:bg-emerald-900/40">{t} ×</button>)}
        <form onSubmit={(e) => { e.preventDefault(); if (tag.trim()) { patch.mutate({ tags: [...c.tags, tag] }); setTag('') } }}>
          <input value={tag} onChange={(e) => setTag(e.target.value)} placeholder="+ etiqueta" maxLength={24} className={`${inpBase} w-28 rounded-full py-1 text-xs`} aria-label="Nova etiqueta" /></form>
      </div>

      {c.news && <p className="mt-2 flex items-center gap-2 text-xs"><Megaphone className="h-4 w-4 shrink-0 text-emerald-600" aria-hidden />
        <span>Aceitou novidades em {new Date(c.news.since).toLocaleDateString('pt-BR')}{c.news.origin ? ` (${c.news.origin})` : ''}</span>
        <button type="button" disabled={leave.isPending} className="underline" onClick={() => leave.mutate()}>Tirar da lista</button></p>}
      {leave.error && <ErrorState error={leave.error} />}

      <H action={<button type="button" className={btnLine} onClick={() => setDeal('new')}><Plus className="h-3.5 w-3.5" /> Negócio</button>}>Negócios</H>
      {mv.error && <ErrorState error={mv.error} />}
      <ul className="space-y-2">{c.deals.map((d) => (
        <li key={d.id} className="rounded-lg p-2.5 ring-1 ring-black/10 dark:ring-white/15">
          <div className="flex items-start gap-2"><b className="min-w-0 flex-1">{d.title}</b><b className="shrink-0 tabular-nums">{money(d.value_cents)}</b>
            <button type="button" aria-label={`Editar: ${d.title}`} className="-m-1 rounded-full p-2 text-neutral-500" onClick={() => setDeal(d)}><Pencil className="h-3.5 w-3.5" /></button></div>
          <select value={d.stage} onChange={(e) => mv.move(d, e.target.value)} className={`${inp} mt-1 text-xs`} aria-label={`Etapa de ${d.title}`}>{Object.entries(me.stages).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select>
          {d.lost_reason && <p className="mt-1 text-xs text-neutral-500">Motivo: {d.lost_reason}</p>}
        </li>))}</ul>
      {!c.deals.length && <p className="text-xs text-neutral-500">Nenhum negócio ainda. Crie um quando o cliente mostrar interesse em comprar.</p>}

      <H action={<button type="button" className={btnLine} onClick={() => setTask(true)}><Plus className="h-3.5 w-3.5" /> Tarefa</button>}>Próximas tarefas</H>
      {c.tasks.length ? <TaskList tasks={c.tasks} me={me} /> : <p className="text-xs text-neutral-500">Nada marcado.</p>}

      <H>Pedidos e anúncios nos sites</H>
      <EcoPanel id={c.id} />

      <H>Dados do cliente</H>
      <Fields key={c.id} c={c} me={me} saving={patch.isPending} onSave={(b) => patch.mutate(b)} />
      {patch.error && <ErrorState error={patch.error} />}

      <H>Histórico</H>
      <form className="flex gap-1" onSubmit={(e) => { e.preventDefault(); if (note.trim()) addNote.mutate() }}>
        <input value={note} onChange={(e) => setNote(e.target.value)} maxLength={2000} className={inp} placeholder="Anotação interna (o cliente não vê)" aria-label="Nova anotação" />
        <button type="submit" className={btnLine} disabled={!note.trim() || addNote.isPending}>Anotar</button></form>
      {addNote.error && <ErrorState error={addNote.error} />}
      <ol className="mt-3 space-y-3">{c.timeline.map((t, i) => {
        const I = ICON[t.kind] ?? UserRound
        return <li key={i} className="flex gap-2.5"><I className={`mt-0.5 h-4 w-4 shrink-0 ${t.kind === 'won' ? 'text-emerald-600' : t.kind === 'lost' ? 'text-red-600' : 'text-neutral-400'}`} aria-hidden />
          <div className="min-w-0"><p className={`whitespace-pre-wrap break-words ${t.kind === 'note' ? 'rounded-lg bg-amber-50 px-2 py-1 dark:bg-amber-900/20' : ''}`}>{t.body}</p><p className="text-xs text-neutral-500">{dueLabel(t.at)}{t.author ? ` · ${t.author}` : ''}</p></div></li>
      })}</ol>

      {me.is_admin && <div className="mt-6 border-t border-black/10 pt-3 dark:border-white/10">
        <button type="button" disabled={erase.isPending} className="text-xs text-red-700 underline dark:text-red-400" onClick={() => { if (confirm(`Apagar tudo de ${c.name}? Conversas, negócios, tarefas e anotações somem para sempre.`)) erase.mutate() }}>Apagar todos os dados deste cliente (LGPD)</button>
        {erase.error && <ErrorState error={erase.error} />}</div>}
      {deal && <DealForm me={me} deal={deal === 'new' ? undefined : deal} contact={c} onClose={() => setDeal(null)} />}
      {task && <TaskForm me={me} contact={c} onClose={() => setTask(false)} />}
      {mv.sheet}
    </div>
  )
}

function Fields({ c, me, onSave, saving }: { c: WaContactFull; me: WaMe; onSave: (b: object) => void; saving: boolean }) {
  const pick = (x: WaContactFull) => ({ display_name: x.display_name, company: x.company, city: x.city, email: x.email })
  const [f, setF] = useState(pick(c))
  const saved = JSON.stringify(pick(c))
  useEffect(() => { setF(JSON.parse(saved)) }, [saved])
  const l = 'block min-w-0 text-xs font-semibold'
  const text = (k: keyof typeof f, label: string, type = 'text', hint = '') => <label className={l}>{label}<input type={type} value={f[k]} placeholder={hint} maxLength={type === 'email' ? 190 : 120} onChange={(e) => setF({ ...f, [k]: e.target.value })} className={inp} /></label>
  return (
    <form className="grid grid-cols-2 gap-2" onSubmit={(e) => { e.preventDefault(); onSave(f) }}>
      {text('display_name', 'Nome', 'text', c.push_name)}{text('company', 'Empresa')}{text('city', 'Cidade')}{text('email', 'E-mail', 'email')}
      <label className={l}>De onde veio<select value={c.source} onChange={(e) => onSave({ source: e.target.value })} className={inp}><option value="">Não sei</option>{Object.entries(me.sources).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></label>
      <label className={l}>Responsável<OwnerSelect value={c.owner_id} onChange={(v) => onSave({ owner_id: v })} /></label>
      {JSON.stringify(f) !== saved && <button type="submit" disabled={saving} className={`${btnDark} col-span-2 min-h-10`}>Salvar dados</button>}
      <label className="col-span-2 flex items-center gap-2 text-xs"><input type="checkbox" checked={c.opted_out} onChange={(e) => onSave({ opted_out: e.target.checked })} /> Não quer respostas do robô</label>
      <label className="col-span-2 flex items-center gap-2 text-xs"><input type="checkbox" checked={c.blocked} onChange={(e) => onSave({ blocked: e.target.checked })} /> Bloqueado (o CRM ignora as mensagens)</label>
    </form>
  )
}

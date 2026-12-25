import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ErrorState } from '@/components/States'
import { wa } from '@/services/wacrm'
import { Sheet } from './Sheet'
import { btnDark, btnLine, dueIn, inp, inpBase, localInput, moneyInput, parseMoney, phoneFmt, type WaAgent, type WaContact, type WaDeal, type WaMe, type WaTask } from './common'

type Ref = { id: number; name: string }
const label = 'block text-xs font-semibold [&>input]:mt-1.5 [&>select]:mt-1.5'
const big = 'min-h-11 px-4 text-sm'

/** Depois de mudar qualquer dado de venda, todas as telas que mostram esse dado se atualizam. */
export function useRefresh() {
  const qc = useQueryClient()
  return () => { for (const k of ['wa-contact', 'wa-contacts', 'wa-deals', 'wa-tasks', 'wa-today', 'wa-sales', 'wa-goals', 'wa-news']) void qc.invalidateQueries({ queryKey: [k] }) }
}

export function useAgents() {
  return useQuery({ queryKey: ['wa-agents'], queryFn: () => wa<{ data: WaAgent[]; meta: { max: number } }>('/agents'), staleTime: 30000 }).data?.data ?? []
}

export function OwnerSelect({ value, onChange }: { value: number | null; onChange: (v: number | null) => void }) {
  const agents = useAgents()
  return (
    <select value={value ?? ''} onChange={(e) => onChange(e.target.value ? Number(e.target.value) : null)} className={inp} aria-label="Responsável">
      <option value="">Ninguém ainda</option>
      {agents.filter((a) => a.active || a.id === value).map((a) => <option key={a.id} value={a.id}>{a.name}</option>)}
    </select>
  )
}

function ContactPicker({ value, onChange }: { value: Ref | null; onChange: (c: Ref | null) => void }) {
  const [q, setQ] = useState('')
  const [adding, setAdding] = useState(false)
  const r = useQuery({ queryKey: ['wa-contacts', 'pick', q.trim()], queryFn: () => wa<{ data: WaContact[] }>(`/contacts?q=${encodeURIComponent(q.trim())}`), enabled: !value })
  if (value) return <p className={`${inp} flex items-center`}><b className="truncate">{value.name}</b><button type="button" className="ml-auto text-xs underline" onClick={() => onChange(null)}>Trocar</button></p>
  return (
    <div>
      <input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Nome, empresa ou telefone" className={inp} aria-label="Buscar cliente" />
      <ul className="mt-1 max-h-40 overflow-y-auto rounded-lg ring-1 ring-black/10 dark:ring-white/10">
        {r.data?.data.slice(0, 20).map((c) => <li key={c.id}><button type="button" onClick={() => onChange(c)} className="block w-full px-3 py-2 text-left text-sm hover:bg-emerald-50 dark:hover:bg-emerald-900/30">
          {c.name} <span className="text-xs text-neutral-500">{phoneFmt(c.phone)}</span></button></li>)}
        <li><button type="button" onClick={() => setAdding(true)} className="block w-full px-3 py-2 text-left text-sm font-semibold text-emerald-700 dark:text-emerald-400">+ Cadastrar cliente novo</button></li>
      </ul>
      {adding && <ContactForm onClose={() => setAdding(false)} onSaved={(c) => { setAdding(false); onChange(c) }} />}
    </div>
  )
}

export function ContactForm({ onClose, onSaved }: { onClose: () => void; onSaved: (c: Ref) => void }) {
  const refresh = useRefresh()
  const [f, setF] = useState({ display_name: '', phone: '', company: '', city: '', email: '' })
  const save = useMutation({ mutationFn: () => wa<{ data: Ref }>('/contacts', { method: 'POST', body: f }), onSuccess: (r) => { refresh(); onSaved(r.data) } })
  const set = (k: keyof typeof f) => (e: { target: { value: string } }) => setF({ ...f, [k]: e.target.value })
  return (
    <Sheet title="Novo cliente" onClose={onClose}>
      {/* o React repassa o envio ao formulário de fora, mesmo com a janela na frente */}
      <form className="grid gap-3" onSubmit={(e) => { e.preventDefault(); e.stopPropagation(); save.mutate() }}>
        <label className={label}>Nome<input value={f.display_name} onChange={set('display_name')} required minLength={2} maxLength={120} className={inp} /></label>
        <label className={label}>Telefone com DDD<input value={f.phone} onChange={set('phone')} required minLength={10} inputMode="tel" autoComplete="off" placeholder="(61) 99999-9999" className={inp} /></label>
        <div className="grid grid-cols-2 gap-3">
          <label className={label}>Empresa<input value={f.company} onChange={set('company')} maxLength={120} className={inp} /></label>
          <label className={label}>Cidade<input value={f.city} onChange={set('city')} maxLength={120} className={inp} /></label></div>
        <label className={label}>E-mail<input value={f.email} onChange={set('email')} type="email" className={inp} /></label>
        <p className="text-xs text-neutral-500">Cadastrar não manda mensagem. A conversa abre quando a pessoa escrever para o número do atendimento.</p>
        {save.error && <ErrorState error={save.error} />}
        <button type="submit" disabled={save.isPending} className={`${btnDark} ${big}`}>Salvar cliente</button>
      </form>
    </Sheet>
  )
}

export function DealForm({ me, deal, contact, onClose }: { me: WaMe; deal?: WaDeal; contact?: Ref; onClose: () => void }) {
  const refresh = useRefresh()
  const [who, setWho] = useState<Ref | null>(deal?.contact ?? contact ?? null)
  const [title, setTitle] = useState(deal?.title ?? '')
  const [value, setValue] = useState(moneyInput(deal?.value_cents ?? null))
  const [topic, setTopic] = useState(deal?.topic ?? 'geral')
  const [owner, setOwner] = useState<number | null>(deal ? deal.agent?.id ?? null : me.agent?.id ?? null)
  const [close, setClose] = useState(deal?.expected_close ?? '')
  const cents = parseMoney(value)
  const save = useMutation({
    mutationFn: () => {
      const body = { title, value_cents: cents, topic, agent_id: owner, expected_close: close || null }
      return deal ? wa(`/deals/${deal.id}`, { method: 'PATCH', body }) : wa('/deals', { method: 'POST', body: { ...body, contact_id: who!.id } })
    },
    onSuccess: () => { refresh(); onClose() },
  })
  return (
    <Sheet title={deal ? 'Editar negócio' : 'Novo negócio'} onClose={onClose}>
      <form className="grid gap-3" onSubmit={(e) => { e.preventDefault(); if (who && cents !== undefined) save.mutate() }}>
        {!deal && !contact && <div className={label}>Cliente<ContactPicker value={who} onChange={setWho} /></div>}
        <label className={label}>O que o cliente quer<input value={title} onChange={(e) => setTitle(e.target.value)} required minLength={2} maxLength={120} placeholder="Ex.: cozinha planejada em L" className={inp} /></label>
        <div className="grid grid-cols-2 gap-3">
          <label className={label}>Valor (R$)<input value={value} onChange={(e) => setValue(e.target.value)} inputMode="decimal" placeholder="Deixe vazio se não sabe" className={inp} aria-invalid={cents === undefined} />
            {cents === undefined && <span className="font-normal text-red-700 dark:text-red-400">Use só números, como 1.500,00.</span>}</label>
          <label className={label}>Deve fechar em<input type="date" value={close} onChange={(e) => setClose(e.target.value)} className={inp} /></label>
          <label className={label}>Assunto<select value={topic} onChange={(e) => setTopic(e.target.value)} className={inp}>{Object.entries(me.topics).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select></label>
          <label className={label}>Responsável<OwnerSelect value={owner} onChange={setOwner} /></label>
        </div>
        {save.error && <ErrorState error={save.error} />}
        <button type="submit" disabled={!who || cents === undefined || save.isPending} className={`${btnDark} ${big}`}>{deal ? 'Salvar' : 'Criar negócio'}</button>
      </form>
    </Sheet>
  )
}

/** Fechar um negócio: ganho confere o valor final, perdido exige o motivo. */
export function CloseDeal({ deal, stage, reasons, onClose }: { deal: WaDeal; stage: 'ganho' | 'perdido'; reasons: string[]; onClose: () => void }) {
  const refresh = useRefresh()
  const [value, setValue] = useState(moneyInput(deal.value_cents))
  const [reason, setReason] = useState('')
  const cents = parseMoney(value)
  const save = useMutation({
    mutationFn: async () => {
      if (stage === 'ganho' && cents !== deal.value_cents) await wa(`/deals/${deal.id}`, { method: 'PATCH', body: { value_cents: cents } })
      await wa(`/deals/${deal.id}/move`, { method: 'POST', body: { stage, lost_reason: reason } })
    },
    onSuccess: () => { refresh(); onClose() },
  })
  const ok = stage === 'ganho' ? cents !== undefined : !!reason
  return (
    <Sheet title={stage === 'ganho' ? 'Negócio ganho 🎉' : 'Negócio perdido'} onClose={onClose}>
      <form className="grid gap-3" onSubmit={(e) => { e.preventDefault(); if (ok) save.mutate() }}>
        <p className="text-sm"><b>{deal.title}</b> · {deal.contact.name}</p>
        {stage === 'ganho'
          ? <label className={label}>Valor final (R$)<input value={value} onChange={(e) => setValue(e.target.value)} inputMode="decimal" className={inp} aria-invalid={cents === undefined} /></label>
          : <fieldset><legend className={label}>Por que não fechou?</legend><div className="mt-1 flex flex-wrap gap-2">{reasons.map((r) => <button key={r} type="button" aria-pressed={reason === r} onClick={() => setReason(r)}
            className={`rounded-full px-3 py-2 text-sm ${reason === r ? 'bg-emerald-600 text-white' : 'ring-1 ring-black/15 dark:ring-white/20'}`}>{r}</button>)}</div></fieldset>}
        {save.error && <ErrorState error={save.error} />}
        <button type="submit" disabled={!ok || save.isPending} className={`${btnDark} ${big}`}>Confirmar</button>
      </form>
    </Sheet>
  )
}

export function TaskForm({ me, task, contact, deal, onClose }: { me: WaMe; task?: WaTask; contact?: Ref; deal?: { id: number; title: string }; onClose: () => void }) {
  const refresh = useRefresh()
  const [title, setTitle] = useState(task?.title ?? '')
  const [kind, setKind] = useState(task?.kind ?? 'retorno')
  const [due, setDue] = useState(task ? localInput(new Date(task.due_at)) : dueIn('tomorrow'))
  const [owner, setOwner] = useState<number | null>(task ? task.agent?.id ?? null : me.agent?.id ?? null)
  const save = useMutation({
    mutationFn: () => {
      const body = { title: title || me.task_kinds[kind], kind, due_at: new Date(due).toISOString(), agent_id: owner }
      return task ? wa(`/tasks/${task.id}`, { method: 'PATCH', body }) : wa('/tasks', { method: 'POST', body: { ...body, contact_id: contact?.id ?? null, deal_id: deal?.id ?? null } })
    },
    onSuccess: () => { refresh(); onClose() },
  })
  const del = useMutation({ mutationFn: () => wa(`/tasks/${task!.id}`, { method: 'DELETE' }), onSuccess: () => { refresh(); onClose() } })
  const about = deal?.title ?? contact?.name ?? task?.deal?.title ?? task?.contact?.name
  return (
    <Sheet title={task ? 'Editar tarefa' : 'Nova tarefa'} onClose={onClose}>
      <form className="grid gap-3" onSubmit={(e) => { e.preventDefault(); if (due) save.mutate() }}>
        {about && <p className="text-sm">Sobre <b>{about}</b></p>}
        <label className={label}>Tipo<select value={kind} onChange={(e) => setKind(e.target.value)} className={inp}>{Object.entries(me.task_kinds).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select></label>
        <label className={label}>Detalhe (opcional)<input value={title} onChange={(e) => setTitle(e.target.value)} maxLength={200} placeholder="Ex.: confirmar a medida da parede" className={inp} /></label>
        <label className={label}>Quando<input type="datetime-local" required value={due} onChange={(e) => setDue(e.target.value)} className={inp} /></label>
        <div className="flex flex-wrap gap-2">{([['hour', 'Daqui a 1 hora'], ['tomorrow', 'Amanhã às 9h'], ['monday', 'Segunda às 9h']] as const).map(([k, l]) =>
          <button key={k} type="button" className={btnLine} onClick={() => setDue(dueIn(k))}>{l}</button>)}</div>
        <label className={label}>Quem faz<OwnerSelect value={owner} onChange={setOwner} /></label>
        <p className="text-xs text-neutral-500">É um lembrete para a equipe. O cliente não recebe nada.</p>
        {(save.error || del.error) && <ErrorState error={save.error ?? del.error} />}
        <div className="flex gap-2"><button type="submit" disabled={save.isPending} className={`${btnDark} ${big} flex-1`}>Salvar tarefa</button>
          {task && <button type="button" disabled={del.isPending} className={`${btnLine} ${big} text-red-700 dark:text-red-400`} onClick={() => del.mutate()}>Excluir</button>}</div>
      </form>
    </Sheet>
  )
}

export const filterSelect = `${inpBase} w-full min-w-0 sm:w-auto sm:max-w-52`

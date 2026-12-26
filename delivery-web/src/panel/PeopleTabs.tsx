import { useState, type FormEvent } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Trash2 } from 'lucide-react'
import { api } from '@/services/api'
import { useCatalog } from '@/services/catalog'
import { brl, date, one, plural } from '@/services/format'
import type { Managed, Review, StoreCouriers, Ticket } from '@/services/types'
import { Rating } from '@/components/Stars'
import { Empty, ErrorNote, Field, Pager, Spinner } from '@/components/Ui'
import { Messages } from '@/pages/OrderPage'
import { base, Money } from './shared'

export function CouriersTab({ s }: { s: Managed }) {
  const qc = useQueryClient()
  const key = ['couriers', String(s.id)]
  const url = `${base(s.id)}/entregadores`
  const r = useQuery({ queryKey: key, queryFn: () => api<{ data: StoreCouriers }>(url), refetchInterval: 30_000 })
  const [code, setCode] = useState('')
  const [pay, setPay] = useState<number | null>(null)
  const act = useMutation({ mutationFn: (v: { path?: string; method: string; body?: unknown }) => api<{ data: StoreCouriers }>(`${url}${v.path ?? ''}`, v), onSuccess: (d) => { qc.setQueryData(key, d); setCode('') } })
  const can = s.perms.includes('couriers')
  if (r.isLoading) return <Spinner />
  if (!r.data) return <ErrorNote error={r.error} />
  const d = r.data.data
  return (
    <div className="space-y-5">{act.error && <ErrorNote error={act.error} />}
      <section className="surface p-5"><h2 className="display text-xl">Entregadores da loja</h2>{!d.rows.length ? <Empty title="Nenhum entregador">Peça ao entregador o código dele, na Área do entregador, e adicione aqui.</Empty> : <ul className="divide-y divide-line">{d.rows.map((c) => <li key={c.id} className="flex flex-wrap items-center gap-3 py-3"><span className={`size-3 rounded-full ${c.online ? 'bg-ok' : 'bg-neutral-400'}`} role="img" aria-label={c.online ? 'Disponível' : 'Indisponível'} /><div className="min-w-0 flex-1"><b>{c.name}</b><p className="text-sm text-muted">{c.vehicle}{c.rating != null && ` · nota ${one(c.rating)}`}{c.pay_cents != null && ` · ${brl(c.pay_cents)} por entrega`}{c.status === 'invited' && ' · convite enviado'}</p></div>{can && <button type="button" disabled={act.isPending} onClick={() => act.mutate({ path: `/${c.id}`, method: 'DELETE' })} aria-label={`Tirar ${c.name}`} className="grid size-11 place-items-center rounded-lg hover:bg-black/5"><Trash2 className="size-4" /></button>}</li>)}</ul>}
        {can && <form onSubmit={(e: FormEvent) => { e.preventDefault(); act.mutate({ method: 'POST', body: { code, pay_cents: pay ?? 0 } }) }} className="mt-4 flex flex-wrap items-end gap-3 border-t border-line pt-4"><Field label="Código do entregador"><input required value={code} onChange={(e) => setCode(e.target.value.toUpperCase())} maxLength={20} className="field uppercase" /></Field><Money label="Quanto ganha por entrega" value={pay} onChange={setPay} required /><button disabled={act.isPending} className="btn-dark">Adicionar</button></form>}</section>
      {can && !!d.owed.length && <section className="surface p-5"><h2 className="display text-xl">Acerto com entregadores</h2><p className="text-sm text-muted">O pagamento é feito por fora. Marque aqui depois de pagar; o entregador confirma que recebeu.</p><ul className="mt-2 divide-y divide-line">{d.owed.map((o) => { const pix = d.rows.find((c) => c.courier_id === o.id)?.pix_key; return <li key={o.id} className="flex flex-wrap items-center gap-3 py-3"><div className="min-w-0 flex-1"><b>{o.name}</b><p className="text-sm">{plural(o.count, 'entrega', 'entregas')} · a pagar <b>{brl(o.open_cents)}</b>{!!o.paid_cents && ` · ${brl(o.paid_cents)} aguardando confirmação`}{pix && <span className="block text-muted">Pix: {pix}</span>}</p></div>{o.open_cents > 0 && <button type="button" disabled={act.isPending} onClick={() => act.mutate({ path: `/${o.id}/pago`, method: 'POST' })} className="btn-dark btn-sm">Já paguei</button>}</li> })}</ul></section>}
    </div>
  )
}

export function ReviewsTab({ s }: { s: Managed }) {
  const qc = useQueryClient()
  const cat = useCatalog()
  const [page, setPage] = useState(1)
  const [on, setOn] = useState<number | null>(null)
  const [t, setT] = useState('')
  const url = `${base(s.id)}/avaliacoes`
  const r = useQuery({ queryKey: ['store-reviews', String(s.id), page], queryFn: () => api<{ data: Review[]; meta: { total: number; last: number; average: number | null } }>(`${url}?page=${page}`) })
  const reply = useMutation({ mutationFn: (id: number) => api(`${url}/${id}/resposta`, { method: 'PUT', body: { reply: t.trim() || null } }), onSuccess: () => { setOn(null); for (const k of ['store-reviews', 'panel']) void qc.invalidateQueries({ queryKey: [k, String(s.id)] }) } })
  if (r.isLoading) return <Spinner />
  if (!r.data) return <ErrorNote error={r.error} />
  if (!r.data.data.length) return <Empty title="Nenhuma avaliação ainda">Só quem recebeu um pedido avalia.</Empty>
  return <div><p className="mb-3"><Rating value={r.data.meta.average} count={r.data.meta.total} /></p><ul className="surface divide-y divide-line px-5">{r.data.data.map((v) => <li key={v.id} className="space-y-2 py-4"><p className="flex flex-wrap items-center gap-x-3"><b>{v.author}</b><Rating value={v.score} /><span className="text-sm text-muted">{date(v.created_at)}{v.order && ` · ${v.order}`}{v.hidden && ' · retirada pela equipe'}</span></p><p className="text-sm text-muted">{Object.entries(v.scores).map(([k, n]) => `${cat?.store_criteria[k] ?? k} ${n}`).join(' · ')}</p>{v.comment && <p>{v.comment}</p>}{on === v.id ? <form onSubmit={(e) => { e.preventDefault(); reply.mutate(v.id) }} className="space-y-2"><textarea aria-label="Resposta" value={t} onChange={(e) => setT(e.target.value)} maxLength={1000} rows={2} className="field" />{reply.error && <ErrorNote error={reply.error} />}<div className="flex gap-2"><button disabled={reply.isPending} className="btn-dark btn-sm">Publicar resposta</button><button type="button" onClick={() => setOn(null)} className="btn-line btn-sm">Voltar</button></div></form> : <>{v.reply && <p className="rounded-xl bg-mist p-3 text-sm"><b>Sua resposta:</b> {v.reply}</p>}<button type="button" onClick={() => { setOn(v.id); setT(v.reply ?? ''); reply.reset() }} className="min-h-10 text-sm font-semibold underline">{v.reply ? 'Mudar resposta' : 'Responder'}</button></>}</li>)}</ul><Pager meta={r.data.meta} page={page} onPage={setPage} /></div>
}

interface Mate { id: number; name: string | null; email: string; role: string; role_label: string; status: 'invited' | 'active' }
const ROLE_HINT: Record<string, string> = { manager: 'Tudo, menos a equipe e a conta do Mercado Pago', attendant: 'Pedidos, atendimento e avaliações', cashier: 'Pedidos e pagamentos', kitchen: 'Só os itens para preparar', dispatch: 'Pedidos prontos e entregadores' }
export function TeamTab({ s }: { s: Managed }) {
  const qc = useQueryClient()
  const cat = useCatalog()
  const key = ['team', String(s.id)]
  const url = `${base(s.id)}/equipe`
  const r = useQuery({ queryKey: key, queryFn: () => api<{ data: Mate[] }>(url) })
  const [email, setEmail] = useState('')
  const [role, setRole] = useState('attendant')
  const act = useMutation({ mutationFn: (v: { path?: string; method: string; body?: unknown }) => api<{ data: Mate[] }>(`${url}${v.path ?? ''}`, v), onSuccess: (d) => { qc.setQueryData(key, d); setEmail('') } })
  if (r.isLoading) return <Spinner />
  if (!r.data) return <ErrorNote error={r.error} />
  return <section className="surface p-5"><h2 className="display text-xl">Equipe da loja</h2><ul className="divide-y divide-line">{r.data.data.map((m) => <li key={m.id} className="flex items-center gap-3 py-3"><div className="min-w-0 flex-1"><b>{m.name ?? m.email}</b><p className="truncate text-sm text-muted">{m.role_label}{m.name && ` · ${m.email}`}{m.status === 'invited' && ' · convite enviado'}</p></div>{m.role !== 'owner' && <button type="button" disabled={act.isPending} onClick={() => act.mutate({ path: `/${m.id}`, method: 'DELETE' })} aria-label={`Tirar ${m.name ?? m.email}`} className="grid size-11 place-items-center rounded-lg hover:bg-black/5"><Trash2 className="size-4" /></button>}</li>)}</ul>
    <form onSubmit={(e) => { e.preventDefault(); act.mutate({ method: 'POST', body: { email, role } }) }} className="mt-4 grid gap-3 border-t border-line pt-4 sm:grid-cols-[1.5fr_1fr_auto] sm:items-start"><Field label="E-mail da conta Google"><input required type="email" maxLength={190} value={email} onChange={(e) => setEmail(e.target.value)} className="field" /></Field><Field label="Função" hint={ROLE_HINT[role]}><select value={role} onChange={(e) => setRole(e.target.value)} className="field">{Object.entries(cat?.member_roles ?? {}).filter(([k]) => k !== 'owner').map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select></Field><button disabled={act.isPending} className="btn-dark sm:mt-6">Convidar</button></form><p className="mt-2 text-sm text-muted">O convite aparece em Painel da loja quando a pessoa entra com esse e-mail.</p>{act.error && <div className="mt-3"><ErrorNote error={act.error} /></div>}</section>
}

export function TicketsTab({ s }: { s: Managed }) {
  const qc = useQueryClient()
  const key = ['tickets', String(s.id)]
  const url = `${base(s.id)}/atendimento`
  const r = useQuery({ queryKey: key, queryFn: () => api<{ data: Ticket[] }>(url), refetchInterval: 20_000 })
  const [on, setOn] = useState<number | null>(null)
  const [t, setT] = useState('')
  const act = useMutation({ mutationFn: (v: { id: number; body?: string; close?: boolean }) => api(`${url}/${v.id}`, { method: 'POST', body: { body: v.body, close: !!v.close } }), onSuccess: () => { setT(''); for (const k of ['tickets', 'panel']) void qc.invalidateQueries({ queryKey: [k, String(s.id)] }) } })
  if (r.isLoading) return <Spinner />
  if (!r.data) return <ErrorNote error={r.error} />
  if (!r.data.data.length) return <Empty title="Nenhuma conversa">Quando um cliente pede ajuda com o pedido, a conversa aparece aqui.</Empty>
  return <ul className="space-y-3">{r.data.data.map((x) => <li key={x.id} className="surface p-4"><button type="button" aria-expanded={on === x.id} onClick={() => { setOn(on === x.id ? null : x.id); setT(''); act.reset() }} className="flex w-full flex-wrap items-center gap-3 text-left"><b>{x.subject_label}</b><span className="text-sm text-muted">{x.order} · {date(x.updated_at)}</span><span className={`ml-auto rounded-full px-3 py-1 text-xs font-bold ${x.status === 'open' ? 'bg-brand' : 'bg-neutral-200'}`}>{x.status === 'open' ? 'Responder' : x.status === 'answered' ? 'Respondido' : 'Encerrado'}</span></button>{on === x.id && <div className="mt-4 space-y-4 border-t border-line pt-4"><Messages list={x.messages} mine="store" />{x.status !== 'closed' && <form onSubmit={(e) => { e.preventDefault(); act.mutate({ id: x.id, body: t }) }} className="space-y-2"><textarea required aria-label="Resposta" minLength={2} maxLength={1500} rows={2} value={t} onChange={(e) => setT(e.target.value)} className="field" /><div className="flex gap-2"><button disabled={act.isPending} className="btn-dark btn-sm">Responder</button><button type="button" disabled={act.isPending} onClick={() => act.mutate({ id: x.id, close: true })} className="btn-line btn-sm">Encerrar</button></div></form>}{act.error && <ErrorNote error={act.error} />}</div>}</li>)}</ul>
}

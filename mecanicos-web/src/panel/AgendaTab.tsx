import { useRef, useState } from 'react'
import { Link, useSearchParams } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ChevronLeft, ChevronRight, CloudOff, Mail, Phone, Plus, RefreshCw } from 'lucide-react'
import { api, qs } from '@/services/api'
import { addDays, longDay, monthName, phone, plural, shortDay, today, weekDay, weekStart } from '@/services/format'
import type { BookingStatus, Managed, ShopBooking, ShopBookingFull } from '@/services/types'
import { SlotPicker, type Slot } from '@/components/SlotPicker'
import { Empty, ErrorNote, Field, Modal, Spinner, Zap } from '@/components/Ui'
import { BLANK, ClientFields, payload, type BookingForm } from '@/pages/BookingPage'
import { History, StatusPill } from '@/pages/TrackPage'
import { base } from './shared'

interface Meta { counts: Partial<Record<BookingStatus, number>>; conflicts: number; timezone: string; total?: number; page?: number; last?: number }
type Rows = { data: ShopBooking[]; meta: Meta }
const VIEWS = [['dia', 'Dia'], ['semana', 'Semana'], ['mes', 'Mês'], ['lista', 'Listas']] as const
const LISTS = [['upcoming', 'Próximos'], ['pending', 'Pendentes'], ['confirmed', 'Confirmados'], ['in_service', 'Em atendimento'], ['done', 'Concluídos'], ['cancelled', 'Cancelados'], ['refused', 'Recusados'], ['no_show', 'Não compareceram']] as const
const EDGE: Record<BookingStatus, string> = { pending: 'border-l-brand-strong', confirmed: 'border-l-ok', in_service: 'border-l-ink', done: 'border-l-neutral-400', cancelled: 'border-l-line', refused: 'border-l-line', no_show: 'border-l-line' }
const off = (b: ShopBooking) => ['cancelled', 'refused', 'no_show'].includes(b.status)

export function AgendaTab({ w }: { w: Managed }) {
  const [params, setParams] = useSearchParams()
  const now = today(w.timezone)
  const [view, setView] = useState<string>('semana'); const [day, setDay] = useState(now); const [list, setList] = useState<string>('upcoming'); const [page, setPage] = useState(1)
  const [creating, setCreating] = useState(false)
  const qc = useQueryClient()
  const month = `${day.slice(0, 7)}-01`
  const from = view === 'dia' ? day : view === 'semana' ? weekStart(day) : weekStart(month)
  const span = view === 'dia' ? 1 : view === 'semana' ? 7 : 42
  const days = Array.from({ length: span }, (_, i) => addDays(from, i))
  const u = `${base(w.id)}/agendamentos`
  const q = useQuery({ queryKey: ['agenda', w.id, view === 'lista' ? { list, page } : { from, span }], queryFn: () => api<Rows>(`${u}${view === 'lista' ? qs({ status: list, page }) : qs({ from, to: days[span - 1] })}`), refetchInterval: 60_000 })
  const sync = useMutation({ mutationFn: () => api(`${base(w.id)}/agenda/sincronizar`, { method: 'POST' }), onSettled: () => qc.invalidateQueries({ queryKey: ['agenda', w.id] }) })
  const id = Number(params.get('agendamento')) || null
  const open = (x: number | null) => setParams(x ? { aba: 'agenda', agendamento: String(x) } : { aba: 'agenda' }, { replace: true, preventScrollReset: true })
  const move = (n: number) => { if (view !== 'mes') { setDay(addDays(day, n * span)); return } const [y, m] = month.split('-').map(Number); const d = new Date(y!, m! - 1 + n, 1, 12); setDay(`${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-01`) }
  const rows = q.data?.data ?? [], meta = q.data?.meta
  const of = (d: string) => rows.filter((b) => b.date === d)
  const title = view === 'dia' ? longDay(day) : view === 'semana' ? `${shortDay(from)} a ${shortDay(days[6]!)}` : monthName(month)
  const item = (b: ShopBooking, full = false) => (
    <button type="button" onClick={() => open(b.id)} className={`w-full rounded-lg border-l-4 bg-white p-2.5 text-left text-sm ring-1 ring-black/5 hover:ring-ink ${EDGE[b.status]} ${off(b) ? 'opacity-55' : ''}`}>
      <span className="flex items-center justify-between gap-2"><b className="tabular-nums">{b.time} às {b.ends}</b>{b.sync_status === 'conflict' && <span className="rounded bg-alert px-1.5 text-xs font-bold text-white">Mudou no Google</span>}{['pending', 'error'].includes(b.sync_status) && <CloudOff className="size-4 text-muted" aria-label="Falta enviar ao Google Agenda" />}</span>
      <span className="block truncate">{b.customer}</span><span className="block truncate text-muted">{b.service}{full && b.vehicle && ` · ${b.vehicle}`}</span>{(full || b.status !== 'confirmed') && <span className="mt-1 block text-xs font-bold">{b.status_label}</span>}
    </button>
  )
  return (
    <div>
      <div className="flex flex-wrap items-center gap-2">
        <div role="group" aria-label="Ver agenda por" className="flex rounded-xl bg-white p-1 ring-1 ring-black/5">{VIEWS.map(([k, l]) => <button key={k} type="button" aria-pressed={view === k} onClick={() => setView(k)} className={`min-h-10 rounded-lg px-3 text-sm font-bold ${view === k ? 'bg-ink text-paper' : 'hover:bg-black/5'}`}>{l}</button>)}</div>
        <button type="button" aria-label="Atualizar e sincronizar" disabled={sync.isPending} onClick={() => sync.mutate()} className="grid size-11 place-items-center rounded-xl hover:bg-black/5"><RefreshCw className={`size-5 ${sync.isPending ? 'animate-spin' : ''}`} /></button>
        <button type="button" onClick={() => setCreating(true)} className="btn-dark btn-sm ml-auto"><Plus className="size-4" aria-hidden />Marcar cliente</button>
      </div>
      {!w.booking_enabled && w.perms.includes('agenda') && <p className="mt-4 rounded-xl bg-brand p-3 text-sm"><b>O site ainda não oferece horários.</b> Ligue em <Link to="?aba=regras" className="font-bold underline">Regras da agenda</Link>.</p>}
      {!!meta?.counts.pending && !(view === 'lista' && list === 'pending') && <button type="button" onClick={() => { setView('lista'); setList('pending'); setPage(1) }} className="mt-4 w-full rounded-xl bg-brand p-3 text-left text-sm font-bold hover:bg-brand-strong">{plural(meta.counts.pending, 'pedido espera', 'pedidos esperam')} a sua resposta. Ver agora</button>}
      {!!meta?.conflicts && <p className="mt-3 rounded-xl bg-alert/10 p-3 text-sm font-semibold text-alert">{plural(meta.conflicts, 'agendamento foi mudado', 'agendamentos foram mudados')} direto no Google Agenda. Abra os marcados com “Mudou no Google” e escolha qual horário vale.</p>}
      {view !== 'lista' ? <div className="mt-5 flex items-center gap-1"><button type="button" aria-label="Anterior" onClick={() => move(-1)} className="grid size-10 place-items-center rounded-full hover:bg-black/5"><ChevronLeft /></button><h2 className="display min-w-0 text-xl first-letter:uppercase">{title}</h2><button type="button" aria-label="Próximo" onClick={() => move(1)} className="grid size-10 place-items-center rounded-full hover:bg-black/5"><ChevronRight /></button>{day !== now && <button type="button" onClick={() => setDay(now)} className="btn-line btn-sm ml-2">Hoje</button>}</div>
        : <div className="no-bar -mx-4 mt-5 flex gap-2 overflow-x-auto px-4 py-1">{LISTS.map(([k, l]) => <button key={k} type="button" aria-pressed={list === k} onClick={() => { setList(k); setPage(1) }} className={`chip ${list === k ? 'chip-active' : ''}`}>{l}{k !== 'upcoming' && !!meta?.counts[k] && ` (${meta.counts[k]})`}</button>)}</div>}
      <div className="mt-4">
        {q.isLoading ? <Spinner /> : q.error ? <ErrorNote error={q.error} /> : view === 'lista' ? (!rows.length ? <Empty title="Nada por aqui" /> : <ul className="space-y-2">{rows.map((b, i) => <li key={b.id}>{b.date !== rows[i - 1]?.date && <p className="mb-1 mt-4 text-sm font-bold first-letter:uppercase">{longDay(b.date)}</p>}{item(b, true)}</li>)}</ul>)
          : view === 'dia' ? (!of(day).length ? <Empty title="Nenhum agendamento neste dia" /> : <ul className="space-y-2">{of(day).map((b) => <li key={b.id}>{item(b, true)}</li>)}</ul>)
            : view === 'semana' ? <ul className="grid gap-3 lg:grid-cols-7">{days.map((d) => <li key={d} className="min-w-0"><button type="button" onClick={() => { setView('dia'); setDay(d) }} className={`mb-2 flex w-full items-baseline gap-2 rounded-lg px-2 py-1 text-left text-sm hover:bg-black/5 ${d === now ? 'bg-ink text-paper hover:bg-ink' : ''}`}><span>{weekDay(d)}</span><b>{shortDay(d)}</b></button>{of(d).length ? <ul className="space-y-2">{of(d).map((b) => <li key={b.id}>{item(b)}</li>)}</ul> : <p className="px-2 text-sm text-muted" aria-label="Nenhum agendamento">Nada marcado</p>}</li>)}</ul>
              : <div><div aria-hidden className="grid grid-cols-7 text-center text-xs font-bold text-muted">{days.slice(0, 7).map((d) => <span key={d} className="py-1">{weekDay(d)}</span>)}</div><ul className="grid grid-cols-7 gap-1">{days.map((d) => { const n = of(d).filter((b) => !off(b)); const wait = n.filter((b) => b.status === 'pending').length; return <li key={d}><button type="button" aria-label={`${longDay(d)}: ${plural(n.length, 'agendamento', 'agendamentos')}`} onClick={() => { setView('dia'); setDay(d) }} className={`flex min-h-16 w-full flex-col items-start rounded-lg p-1.5 text-left sm:min-h-20 sm:p-2 ${d.slice(0, 7) === month.slice(0, 7) ? 'bg-white ring-1 ring-black/5 hover:ring-ink' : 'text-muted/70'}`}><span className={`text-sm tabular-nums ${d === now ? 'rounded bg-ink px-1.5 font-bold text-paper' : ''}`}>{Number(d.slice(8))}</span>{n.length > 0 && <span className={`mt-auto w-full truncate rounded px-1 text-xs font-bold ${wait ? 'bg-brand text-ink' : 'bg-mist text-ink'}`}>{n.length}<span className="max-sm:hidden"> {n.length === 1 ? 'marcado' : 'marcados'}</span></span>}</button></li> })}</ul></div>}
      </div>
      {view === 'lista' && (meta?.last ?? 1) > 1 && <nav aria-label="Páginas" className="mt-4 flex items-center gap-3"><button type="button" disabled={page <= 1} onClick={() => setPage(page - 1)} className="btn-line btn-sm">Anterior</button><span className="text-sm">{page} de {meta!.last}</span><button type="button" disabled={page >= meta!.last!} onClick={() => setPage(page + 1)} className="btn-line btn-sm">Próxima</button></nav>}
      <Modal open={!!id} onClose={() => open(null)} title="Agendamento" wide>{id && <Detail w={w} id={id} />}</Modal>
      <Modal open={creating} onClose={() => setCreating(false)} title="Marcar cliente" wide>{creating && <NewBooking w={w} onDone={(b) => { setCreating(false); setDay(b.date); open(b.id) }} />}</Modal>
    </div>
  )
}

const slotPath = (w: Managed, service: number, except?: number) => (from: string, days: number) => `${base(w.id)}/agendamentos/horarios${qs({ service_id: service, from, days, except })}`

type Act = 'confirm' | 'refuse' | 'start' | 'complete' | 'cancel' | 'no_show'
const NEXT: Partial<Record<BookingStatus, [Act, string, string][]>> = {
  pending: [['confirm', 'Confirmar', 'btn-dark'], ['refuse', 'Recusar', 'btn-line']],
  confirmed: [['start', 'Iniciar atendimento', 'btn-dark'], ['complete', 'Concluir', 'btn-line'], ['no_show', 'Não compareceu', 'btn-line'], ['cancel', 'Cancelar', 'btn-line text-alert']],
  in_service: [['complete', 'Concluir', 'btn-dark'], ['cancel', 'Cancelar', 'btn-line text-alert']],
}
const SYNC: Record<string, string> = { synced: 'No Google Agenda', pending: 'Sincronização com o Google pendente. Tentamos de novo sozinhos.', error: 'O Google recusou várias vezes. Confira a conexão na aba Google.' }

function Detail({ w, id }: { w: Managed; id: number }) {
  const qc = useQueryClient(); const u = `${base(w.id)}/agendamentos/${id}`
  const q = useQuery({ queryKey: ['agenda-one', w.id, id], queryFn: () => api<{ data: ShopBookingFull }>(u) })
  const [ask, setAsk] = useState<Act | null>(null); const [reason, setReason] = useState(''); const [moving, setMoving] = useState(false); const [slot, setSlot] = useState<Slot | null>(null)
  const act = useMutation({ mutationFn: (v: { path: string; body?: unknown }) => api<{ data: ShopBookingFull }>(`${u}/${v.path}`, { method: 'POST', body: v.body ?? {} }), onSuccess: (r) => { qc.setQueryData(['agenda-one', w.id, id], r); setAsk(null); setReason(''); setMoving(false); setSlot(null) }, onSettled: () => { void qc.invalidateQueries({ queryKey: ['agenda', w.id] }); void qc.invalidateQueries({ queryKey: ['slots'] }) } })
  if (q.isLoading) return <Spinner />
  if (q.error || !q.data) return <ErrorNote error={q.error} />
  const b = q.data.data
  const run = (a: Act) => { act.reset(); if (a === 'refuse' || a === 'cancel') setAsk(a); else act.mutate({ path: a }) }
  const zap = b.whatsapp ?? (b.phone && /^\d{2}9/.test(b.phone) ? b.phone : null)
  const hello = `Olá, ${b.customer.split(' ')[0]}! Aqui é da ${w.name}, sobre o seu agendamento de ${b.service} em ${shortDay(b.date)} às ${b.time}.`
  const link = 'inline-flex min-h-10 items-center gap-2 font-semibold underline'
  return (
    <div className="space-y-5">
      <div><StatusPill status={b.status} label={b.status_label} /><p className="display mt-3 text-2xl first-letter:uppercase">{longDay(b.date)}, {b.time} às {b.ends}</p><p className="mt-1"><b>{b.service}</b>{b.resources.length > 0 && <span className="text-muted"> · {b.resources.join(', ')}</span>}</p><p className="text-sm text-muted">Código {b.code}, {b.source === 'site' ? 'pedido pelo site' : 'marcado pela oficina'}</p></div>
      {b.sync_status === 'conflict' && <div className="rounded-xl bg-alert/10 p-4 text-sm"><b>Este agendamento foi {b.external_at ? 'mudado' : 'apagado'} no Google Agenda.</b> {b.external_at && `Lá está em ${shortDay(b.external_at)} às ${b.external_at.slice(11)}. `}Aqui continua valendo {shortDay(b.date)} às {b.time}.<div className="mt-3 flex flex-wrap gap-2">{b.external_at && <button type="button" disabled={act.isPending} onClick={() => act.mutate({ path: 'google', body: { keep: 'google' } })} className="btn-dark btn-sm">Usar o horário do Google</button>}<button type="button" disabled={act.isPending} onClick={() => act.mutate({ path: 'google', body: { keep: 'site' } })} className="btn-line btn-sm">Manter o horário daqui</button></div></div>}
      {act.error && <ErrorNote error={act.error} />}
      {ask ? <form onSubmit={(e) => { e.preventDefault(); act.mutate({ path: ask, body: { reason } }) }} className="space-y-3 rounded-xl bg-mist p-4"><Field label={ask === 'refuse' ? 'Por que não dá para atender?' : 'Por que está cancelando?'} hint="O cliente vê este texto."><textarea autoFocus required rows={2} maxLength={300} value={reason} onChange={(e) => setReason(e.target.value)} className="field" /></Field><div className="flex gap-2"><button disabled={act.isPending} className="btn btn-sm bg-alert text-white">{ask === 'refuse' ? 'Recusar pedido' : 'Cancelar agendamento'}</button><button type="button" onClick={() => setAsk(null)} className="btn-line btn-sm">Voltar</button></div></form>
        : moving && b.service_id ? <div className="space-y-4 rounded-xl bg-mist p-4"><SlotPicker id={`m-${b.id}`} tz={w.timezone} path={slotPath(w, b.service_id, b.id)} value={slot} onChange={setSlot} /><div className="flex gap-2"><button type="button" disabled={!slot || act.isPending} onClick={() => act.mutate({ path: 'remarcar', body: slot })} className="btn-dark btn-sm">{slot ? `Mudar para ${shortDay(slot.date)}, ${slot.time}` : 'Escolha um horário'}</button><button type="button" onClick={() => setMoving(false)} className="btn-line btn-sm">Voltar</button></div></div>
          : <div className="flex flex-wrap gap-2">{NEXT[b.status]?.map(([a, l, c]) => <button key={a} type="button" disabled={act.isPending} onClick={() => run(a)} className={`${c} btn-sm`}>{l}</button>)}{['pending', 'confirmed'].includes(b.status) && b.service_id && <button type="button" onClick={() => { act.reset(); setMoving(true) }} className="btn-line btn-sm">Remarcar</button>}</div>}
      <section className="border-t border-line pt-4"><h3 className="display text-lg">{b.customer}</h3><div className="flex flex-wrap gap-x-5 text-sm">{b.phone && <a href={`tel:+55${b.phone}`} className={link}><Phone className="size-4" aria-hidden />{phone(b.phone)}</a>}{zap && <a href={`https://wa.me/55${zap}?text=${encodeURIComponent(hello)}`} target="_blank" rel="noopener" className={link}><Zap className="size-4" />Abrir no WhatsApp</a>}{b.email && <a href={`mailto:${b.email}`} className={link}><Mail className="size-4" aria-hidden />{b.email}</a>}</div>
        <dl className="mt-2 space-y-1 text-sm"><div><dt className="inline font-bold">Veículo: </dt><dd className="inline">{[b.vehicle, b.plate, b.km != null && `${b.km.toLocaleString('pt-BR')} km`].filter(Boolean).join(' · ')}</dd></div>{b.problem && <div><dt className="font-bold">Problema</dt><dd className="whitespace-pre-line">{b.problem}</dd></div>}{b.notes && <div><dt className="font-bold">Observações</dt><dd className="whitespace-pre-line">{b.notes}</dd></div>}{b.reason && <div><dt className="font-bold">Motivo</dt><dd>{b.reason}</dd></div>}</dl></section>
      {SYNC[b.sync_status] && <p className="text-sm text-muted">{SYNC[b.sync_status]}</p>}
      <details><summary className="cursor-pointer font-bold">Histórico</summary><div className="mt-3"><History list={b.history} /></div></details>
    </div>
  )
}

/** Cliente que ligou ou passou na oficina. Confere os mesmos horários livres. */
function NewBooking({ w, onDone }: { w: Managed; onDone: (b: ShopBookingFull) => void }) {
  const qc = useQueryClient(); const key = useRef(crypto.randomUUID())
  const services = w.services.filter((s) => s.active && s.bookable)
  const [service, setService] = useState<number | null>(services.length === 1 ? services[0]!.id : null); const [slot, setSlot] = useState<Slot | null>(null); const [f, setF] = useState<BookingForm>(BLANK)
  const save = useMutation({ mutationFn: () => api<{ data: ShopBookingFull }>(`${base(w.id)}/agendamentos`, { method: 'POST', body: { ...payload(f), request_key: key.current, service_id: service, ...slot } }), onSuccess: (r) => { void qc.invalidateQueries({ queryKey: ['agenda', w.id] }); void qc.invalidateQueries({ queryKey: ['slots'] }); onDone(r.data) }, onError: () => qc.invalidateQueries({ queryKey: ['slots'] }) })
  if (!services.length) return <p>Cadastre em Serviços pelo menos um serviço agendável.</p>
  return (
    <form onSubmit={(e) => { e.preventDefault(); if (slot) save.mutate() }} className="space-y-5">
      <Field label="Serviço"><select required value={service ?? ''} onChange={(e) => { setService(Number(e.target.value) || null); setSlot(null) }} className="field"><option value="">Escolha</option>{services.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</select></Field>
      {service && <SlotPicker key={service} id={`n-${w.id}-${service}`} tz={w.timezone} path={slotPath(w, service)} value={slot} onChange={setSlot} />}
      <ClientFields f={f} set={(v) => setF((x) => ({ ...x, ...v }))} staff />
      {save.error && <ErrorNote error={save.error} />}
      <button disabled={!slot || save.isPending} className="btn-dark w-full">{slot ? `Marcar em ${shortDay(slot.date)} às ${slot.time}` : 'Escolha um horário'}</button>
    </form>
  )
}

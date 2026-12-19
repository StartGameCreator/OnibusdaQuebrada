import { useMemo, useState } from 'react'
import { Link } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { AlertTriangle, ChevronLeft, ChevronRight, Lock, Plus } from 'lucide-react'
import { api, qs } from '@/services/api'
import { addDays, brl, longDay, ymd } from '@/services/format'
import type { Appointment } from '@/services/types'
import { ErrorNote, Modal, Spinner } from '@/components/Ui'
import { can, usePanel } from './PanelLayout'

export function TodayPage() {
  const o = usePanel()
  const id = o.shop.id
  const tiles: [string, string, string][] = [
    ['Horários hoje', String(o.today.appointments), `agenda`], ['Atendidos', String(o.today.done), 'agenda'], ['Próximo', o.today.next ?? '—', 'agenda'],
    ['Na fila', String(o.today.queue_waiting), 'fila'], ...(o.today.sales_cents != null ? [['Vendido hoje', brl(o.today.sales_cents), 'caixa'] as [string, string, string]] : []),
  ]
  return (
    <div className="space-y-6">
      {o.missing.length > 0 && can(o, 'shop.edit') && (
        <div className="flex flex-wrap items-center gap-3 border-l-4 border-brand bg-white p-4">
          <AlertTriangle className="h-5 w-5 text-brand-strong" /><p className="flex-1 text-sm"><b>Para publicar no marketplace falta:</b> {o.missing.join(', ')}.</p>
          <Link to={`/painel/${id}/vitrine`} className="btn-ink btn-sm">Completar vitrine</Link>
        </div>)}
      {o.shop.status === 'draft' && !o.missing.length && can(o, 'shop.edit') && <p className="border-l-4 border-green-600 bg-white p-4 text-sm">Tudo pronto. <Link to={`/painel/${id}/vitrine`} className="font-semibold underline">Publique a vitrine</Link> para aparecer para os clientes.</p>}
      <div className="grid grid-cols-2 gap-px bg-line md:grid-cols-5">{tiles.map(([l, v, to]) => (
        <Link key={l} to={`/painel/${id}/${to}`} className="bg-white p-5 hover:bg-cream"><p className="kicker text-neutral-500">{l}</p><p className="display mt-2 text-4xl font-bold tabular-nums">{v}</p></Link>))}</div>
      {o.pending_reviews ? <p className="text-sm"><Link to={`/painel/${id}/avaliacoes`} className="font-semibold underline">{o.pending_reviews} avaliação(ões) sem resposta</Link></p> : null}
      <AgendaPage />
    </div>
  )
}

interface Agenda {
  date: string; shop_hours: [string, string][]; members: { id: number; name: string; photo: string | null; hours: [string, string][] }[]
  appointments: Appointment[]; blocks: { id: number; member_id: number | null; reason: string | null; start: string; end: string }[]
}

const toMin = (hhmm: string) => Number(hhmm.slice(0, 2)) * 60 + Number(hhmm.slice(3, 5))
const COLOR: Record<string, string> = { confirmed: 'bg-brand border-brand-strong', pending_payment: 'bg-red-100 border-pole', in_service: 'bg-ink text-cream border-ink', done: 'bg-neutral-200 border-neutral-400 text-neutral-600',
  cancelled: 'bg-white border-dashed border-neutral-300 text-neutral-400 line-through', no_show: 'bg-white border-dashed border-pole text-pole' }

export function AgendaPage() {
  const o = usePanel()
  const qc = useQueryClient()
  const [date, setDate] = useState(ymd(new Date()))
  const [sel, setSel] = useState<Appointment | null>(null)
  const [newAt, setNewAt] = useState<{ member: number; time: string } | null>(null)
  const [blockOpen, setBlockOpen] = useState(false)
  const r = useQuery({ queryKey: ['bb-agenda', o.shop.id, date], queryFn: () => api<{ data: Agenda }>(`/barbeiros/painel/${o.shop.id}/agenda?date=${date}`), refetchInterval: 60_000 })
  const a = r.data?.data
  const [from, to] = useMemo(() => {
    const all = [...(a?.shop_hours ?? []), ...(a?.members.flatMap((m) => m.hours) ?? [])]
    if (!all.length) return [8 * 60, 20 * 60]
    return [Math.min(...all.map((h) => toMin(h[0]))), Math.max(...all.map((h) => toMin(h[1])))]
  }, [a])
  const PX = 1.6
  const rows = Array.from({ length: Math.ceil((to - from) / 30) }, (_, i) => from + i * 30)
  return (
    <div>
      <div className="mb-4 flex flex-wrap items-center gap-2">
        <button type="button" className="btn-line btn-sm" onClick={() => setDate(ymd(addDays(new Date(`${date}T12:00`), -1)))} aria-label="Dia anterior"><ChevronLeft className="h-4 w-4" /></button>
        <input type="date" value={date} onChange={(e) => e.target.value && setDate(e.target.value)} className="field w-auto py-1.5" aria-label="Dia" />
        <button type="button" className="btn-line btn-sm" onClick={() => setDate(ymd(addDays(new Date(`${date}T12:00`), 1)))} aria-label="Próximo dia"><ChevronRight className="h-4 w-4" /></button>
        <p className="display ml-1 text-xl font-semibold">{longDay(date)}</p>
        <div className="ml-auto flex gap-2"><button type="button" className="btn-line btn-sm" onClick={() => setBlockOpen(true)}><Lock className="h-4 w-4" />Bloquear horário</button>
          <button type="button" className="btn-brass btn-sm" onClick={() => setNewAt({ member: a?.members[0]?.id ?? 0, time: '' })}><Plus className="h-4 w-4" />Encaixe</button></div>
      </div>
      {r.isLoading ? <Spinner /> : r.error ? <ErrorNote error={r.error} /> : !a!.members.length ? <p className="card p-6 text-sm text-neutral-600">Ninguém atende por agenda. Ative "atende por agendamento" em Equipe.</p> : (
        <div className="card overflow-x-auto">
          <div className="grid min-w-[640px]" style={{ gridTemplateColumns: `56px repeat(${a!.members.length}, minmax(160px, 1fr))` }}>
            <div className="sticky left-0 z-10 border-b border-line bg-white" />
            {a!.members.map((m) => <div key={m.id} className="display border-b border-l border-line px-3 py-2 text-sm font-semibold">{m.name}<span className="ml-2 font-sans text-[11px] font-normal normal-case text-neutral-500">{m.hours.map((h) => h.join('–')).join(', ') || 'folga'}</span></div>)}
            <div className="relative sticky left-0 z-10 bg-white" style={{ height: (to - from) * PX }}>
              {rows.map((t) => <span key={t} className="absolute right-2 -translate-y-1/2 text-[10px] tabular-nums text-neutral-400" style={{ top: (t - from) * PX }}>{t % 60 === 0 ? `${String(t / 60).padStart(2, '0')}:00` : ''}</span>)}
            </div>
            {a!.members.map((m) => (
              <div key={m.id} className="relative border-l border-line" style={{ height: (to - from) * PX }}>
                {rows.map((t) => <button key={t} type="button" aria-label={`Encaixe ${m.name} ${Math.floor(t / 60)}:${String(t % 60).padStart(2, '0')}`} onClick={() => setNewAt({ member: m.id, time: `${String(Math.floor(t / 60)).padStart(2, '0')}:${String(t % 60).padStart(2, '0')}` })}
                  className={`absolute inset-x-0 border-t ${t % 60 === 0 ? 'border-line' : 'border-line/40'} hover:bg-brand/10`} style={{ top: (t - from) * PX, height: 30 * PX }} />)}
                {m.hours.length === 0 && <div className="absolute inset-0 bg-[repeating-linear-gradient(-45deg,transparent_0_8px,rgb(0_0_0/0.04)_8px_16px)]" />}
                {a!.blocks.filter((b) => b.member_id === null || b.member_id === m.id).filter((b) => b.start.slice(0, 10) <= date && b.end.slice(0, 10) >= date).map((b) => {
                  const s = b.start.slice(0, 10) < date ? from : Math.max(from, toMin(b.start.slice(11)))
                  const e = b.end.slice(0, 10) > date ? to : Math.min(to, toMin(b.end.slice(11)))
                  return <div key={b.id} className="absolute inset-x-1 flex items-center justify-center bg-neutral-800/80 text-[11px] text-cream" style={{ top: (s - from) * PX, height: Math.max(12, (e - s) * PX) }}><Lock className="mr-1 h-3 w-3" />{b.reason ?? 'Bloqueado'}</div>
                })}
                {a!.appointments.filter((x) => x.member_id === m.id).map((x) => {
                  const s = toMin(x.start.slice(11)); const e = toMin(x.end.slice(11))
                  const h = Math.max(22, (e - s) * PX - 2); const names = x.services.map((y) => y.name).join(' + ')
                  return (
                    <button key={x.id} type="button" onClick={() => setSel(x)} title={`${x.start.slice(11)} ${x.customer} · ${names}`} className={`absolute inset-x-1 overflow-hidden border-l-4 px-2 text-left text-xs shadow-sm ${h < 40 ? 'flex items-center' : 'py-1'} ${COLOR[x.status] ?? 'bg-white'}`} style={{ top: (s - from) * PX + 1, height: h, zIndex: x.status === 'cancelled' ? 0 : 2 }}>
                      {h < 40
                        ? <span className="truncate"><b>{x.start.slice(11)} {x.customer}</b> · {names}</span>
                        : <><b>{x.start.slice(11)} {x.customer}</b><span className="block truncate">{names}</span></>}
                    </button>)
                })}
              </div>
            ))}
          </div>
        </div>
      )}
      <AppointmentDialog ap={sel} onClose={() => setSel(null)} onDone={() => { setSel(null); void qc.invalidateQueries({ queryKey: ['bb-agenda'] }); void qc.invalidateQueries({ queryKey: ['bb-panel'] }) }} />
      {newAt && <NewAppointment date={date} at={newAt} onClose={() => setNewAt(null)} members={a?.members ?? []} />}
      <BlockDialog open={blockOpen} onClose={() => setBlockOpen(false)} date={date} members={a?.members ?? []} />
    </div>
  )
}

function AppointmentDialog({ ap, onClose, onDone }: { ap: Appointment | null; onClose: () => void; onDone: () => void }) {
  const o = usePanel()
  const move = useMutation({ mutationFn: ([status, reason]: [string, string?]) => api(`/barbeiros/painel/${o.shop.id}/agenda/${ap!.id}/situacao`, { method: 'POST', body: { status, reason } }), onSuccess: onDone })
  if (!ap) return null
  const acts: [string, string, string][] = ({ confirmed: [['in_service', 'Começar atendimento', 'btn-ink'], ['no_show', 'Não veio', 'btn-line'], ['cancelled', 'Cancelar', 'btn-line']], in_service: [['done', 'Concluir', 'btn-brass']], pending_payment: [['cancelled', 'Cancelar', 'btn-line']] } as Record<string, [string, string, string][]>)[ap.status] ?? []
  return (
    <Modal open onClose={onClose} title={`${ap.start.slice(11)} · ${ap.customer}`}>
      <div className="space-y-2 text-sm">
        <p><b>{ap.status_label}</b> · código {ap.code}{ap.source === 'panel' && ' · marcado pela barbearia'}</p>
        <ul>{ap.services.map((s, i) => <li key={i} className="flex justify-between"><span>{s.name}</span><span>{brl(s.price_cents)}</span></li>)}</ul>
        {ap.discount_cents > 0 && <p className="flex justify-between text-green-700"><span>Desconto</span><span>−{brl(ap.discount_cents)}</span></p>}
        <p className="flex justify-between border-t border-line pt-1 font-semibold"><span>Total</span><span>{brl(ap.total_cents)}</span></p>
        {ap.paid_cents > 0 && <p className="text-green-700">Sinal pago online: {brl(ap.paid_cents)}</p>}
        {ap.customer_phone && <p>Telefone: {ap.customer_phone}</p>}
        {ap.notes && <p className="bg-cream p-2">“{ap.notes}”</p>}
      </div>
      {move.error && <div className="mt-3"><ErrorNote error={move.error} /></div>}
      <div className="mt-5 flex flex-wrap gap-2">
        {acts.map(([st, l, cls]) => <button key={st} type="button" className={`${cls} btn-sm`} disabled={move.isPending}
          onClick={() => { if (st === 'cancelled') { const why = prompt('Motivo do cancelamento (o cliente recebe o aviso):') ?? ''; move.mutate([st, why]) } else move.mutate([st]) }}>{l}</button>)}
        {['confirmed', 'in_service', 'done'].includes(ap.status) && can(o, 'cash.sell') && <Link to={`/painel/${o.shop.id}/caixa?atendimento=${ap.id}`} className="btn-brass btn-sm ml-auto">Lançar no caixa</Link>}
      </div>
    </Modal>
  )
}

function NewAppointment({ date, at, onClose, members }: { date: string; at: { member: number; time: string }; onClose: () => void; members: Agenda['members'] }) {
  const o = usePanel()
  const qc = useQueryClient()
  const [svc, setSvc] = useState<number[]>([])
  const [member, setMember] = useState(at.member || members[0]?.id)
  const [time, setTime] = useState(at.time)
  const [name, setName] = useState('')
  const [phone, setPhone] = useState('')
  const avail = useQuery({ queryKey: ['bb-staff-avail', svc, member, date], queryFn: () => api<{ data: { times: string[] }[] }>(`/barbeiros/painel/${o.shop.id}/agenda/horarios${qs({ service_ids: svc, member_id: member, date })}`), enabled: svc.length > 0 })
  const save = useMutation({ mutationFn: () => api(`/barbeiros/painel/${o.shop.id}/agenda`, { method: 'POST', body: { service_ids: svc, member_id: member, date, time, customer_name: name, customer_phone: phone || null } }),
    onSuccess: () => { void qc.invalidateQueries({ queryKey: ['bb-agenda'] }); onClose() } })
  const times = avail.data?.data[0]?.times ?? []
  return (
    <Modal open onClose={onClose} title="Marcar / encaixe">
      <div className="space-y-3">
        <label className="block text-sm font-semibold">Cliente<input value={name} onChange={(e) => setName(e.target.value)} maxLength={80} className="field mt-1" /></label>
        <label className="block text-sm font-semibold">Telefone (opcional)<input value={phone} onChange={(e) => setPhone(e.target.value)} inputMode="tel" className="field mt-1" /></label>
        <div><p className="text-sm font-semibold">Serviços</p><div className="mt-1 flex flex-wrap gap-1.5">{o.shop.services.map((s) => <button key={s.id} type="button" onClick={() => setSvc(svc.includes(s.id) ? svc.filter((x) => x !== s.id) : [...svc, s.id])} className={`chip ${svc.includes(s.id) ? 'chip-on' : ''}`}>{s.name}</button>)}</div></div>
        <label className="block text-sm font-semibold">Barbeiro<select value={member} onChange={(e) => setMember(Number(e.target.value))} className="field mt-1">{members.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}</select></label>
        {svc.length > 0 && <div><p className="text-sm font-semibold">Horário livre</p>{avail.isLoading ? <Spinner /> : <div className="mt-1 grid grid-cols-5 gap-1">{times.map((t) => <button key={t} type="button" onClick={() => setTime(t)} className={`border py-1.5 text-xs ${time === t ? 'border-brand bg-brand' : 'border-line'}`}>{t}</button>)}{!times.length && <p className="col-span-5 text-xs text-neutral-500">Sem horário livre neste dia.</p>}</div>}</div>}
        {save.error && <ErrorNote error={save.error} />}
        <button type="button" className="btn-brass w-full" disabled={!name.trim() || !svc.length || !time || save.isPending} onClick={() => save.mutate()}>Marcar {time && `às ${time}`}</button>
      </div>
    </Modal>
  )
}

function BlockDialog({ open, onClose, date, members }: { open: boolean; onClose: () => void; date: string; members: Agenda['members'] }) {
  const o = usePanel()
  const qc = useQueryClient()
  const [f, setF] = useState({ member: '', start: `${date}T12:00`, end: `${date}T13:00`, reason: 'Almoço' })
  const save = useMutation({ mutationFn: () => api(`/barbeiros/painel/${o.shop.id}/bloqueios`, { method: 'POST', body: { member_id: f.member ? Number(f.member) : null, starts_at: f.start.replace('T', ' '), ends_at: f.end.replace('T', ' '), reason: f.reason } }),
    onSuccess: () => { void qc.invalidateQueries({ queryKey: ['bb-agenda'] }); onClose() } })
  return (
    <Modal open={open} onClose={onClose} title="Bloquear horário">
      <div className="space-y-3">
        {can(o, 'agenda.all') && <label className="block text-sm font-semibold">De quem<select value={f.member} onChange={(e) => setF({ ...f, member: e.target.value })} className="field mt-1"><option value="">Barbearia toda (feriado, reforma…)</option>{members.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}</select></label>}
        <div className="grid grid-cols-2 gap-2"><label className="text-sm font-semibold">Início<input type="datetime-local" value={f.start} onChange={(e) => setF({ ...f, start: e.target.value })} className="field mt-1" /></label>
          <label className="text-sm font-semibold">Fim<input type="datetime-local" value={f.end} onChange={(e) => setF({ ...f, end: e.target.value })} className="field mt-1" /></label></div>
        <label className="block text-sm font-semibold">Motivo<input value={f.reason} onChange={(e) => setF({ ...f, reason: e.target.value })} maxLength={120} className="field mt-1" /></label>
        {save.error && <ErrorNote error={save.error} />}
        <button type="button" className="btn-ink w-full" disabled={save.isPending} onClick={() => save.mutate()}>Bloquear</button>
      </div>
    </Modal>
  )
}

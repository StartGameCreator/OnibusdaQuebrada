import { useState } from 'react'
import { Link, useParams, useSearchParams } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { CalendarClock, CircleCheckBig, MapPin, Phone } from 'lucide-react'
import { api, ApiError, googleLoginUrl, qs } from '@/services/api'
import { longDay, phone, when } from '@/services/format'
import { useMe } from '@/services/session'
import type { BookingEvent, BookingStatus, MyBooking } from '@/services/types'
import { go, touch } from '@/services/visit'
import { ReviewForm } from '@/components/Reviews'
import { SlotPicker, type Slot } from '@/components/SlotPicker'
import { ErrorNote, Field, Modal, Spinner, Zap } from '@/components/Ui'
import { useSeo } from '@/components/useSeo'

export const TONE: Record<BookingStatus, string> = { pending: 'bg-brand text-ink', confirmed: 'bg-ok text-white', in_service: 'bg-ink text-paper', done: 'bg-ink text-paper', cancelled: 'bg-line text-ink', refused: 'bg-alert text-white', no_show: 'bg-line text-ink' }
export function StatusPill({ status, label }: { status: BookingStatus; label: string }) { return <span className={`inline-flex rounded-full px-3 py-1 text-sm font-bold ${TONE[status]}`}>{label}</span> }

const ACTIONS: Record<string, string> = { created: 'Pedido feito', confirm: 'Confirmado', refuse: 'Recusado', rescheduled: 'Horário mudado', cancel: 'Cancelado', start: 'Atendimento iniciado', complete: 'Serviço concluído', no_show: 'Marcado como não compareceu' }
const ACTORS: Record<string, string> = { customer: 'cliente', workshop: 'oficina', system: 'sistema' }
export function History({ list }: { list: BookingEvent[] }) {
  return <ol className="space-y-2 text-sm">{list.map((e, i) => <li key={i}><b>{ACTIONS[e.action] ?? e.action}</b> <span className="text-muted">por {e.by ? `${e.by} (oficina)` : ACTORS[e.actor] ?? e.actor}, {when(e.at)}</span>{e.note && <span className="block text-muted">{e.note}</span>}</li>)}</ol>
}

const TEXT: Partial<Record<BookingStatus, string>> = { pending: 'A oficina recebeu o seu pedido e ainda vai confirmar. O horário está reservado para você enquanto isso.', confirmed: 'Tudo certo. É só levar o veículo no horário.', in_service: 'O veículo está em atendimento.', done: 'Serviço concluído. Conte como foi para ajudar outras pessoas.', refused: 'A oficina não pôde atender este pedido.', cancelled: 'Este agendamento foi cancelado.', no_show: 'A oficina marcou que você não compareceu.' }

/** /agendamento/:token — link pessoal; quem tem o link acompanha, remarca e cancela. */
export function TrackPage() {
  const { token = '' } = useParams()
  const [params] = useSearchParams()
  const { logged } = useMe()
  const qc = useQueryClient()
  const url = `/mecanicos/agendamentos/${encodeURIComponent(token)}`
  const r = useQuery({ queryKey: ['track', token], queryFn: () => api<{ data: MyBooking }>(url), refetchInterval: (q) => (['pending', 'confirmed', 'in_service'].includes(q.state.data?.data.status ?? '') ? 60_000 : false), retry: (n, e) => !(e instanceof ApiError && e.status === 404) && n < 2 })
  const [open, setOpen] = useState<'move' | 'cancel' | 'review' | null>(null); const [slot, setSlot] = useState<Slot | null>(null); const [reason, setReason] = useState('')
  const act = useMutation({ mutationFn: (v: { path: string; body?: unknown; method?: string }) => api<{ data: MyBooking }>(`${url}/${v.path}`, { method: v.method ?? 'POST', body: v.body ?? {} }), onSuccess: (x) => { qc.setQueryData(['track', token], x); void qc.invalidateQueries({ queryKey: ['account'] }); void qc.invalidateQueries({ queryKey: ['slots'] }); setOpen(null); setSlot(null) } })
  useSeo({ title: 'Meu agendamento | Mecânicos da Quebrada', noindex: true })
  if (r.isLoading) return <Spinner />
  if (!r.data) return <div className="wrap max-w-xl py-24 text-center"><ErrorNote error={r.error} /><Link to="/oficinas" className="btn-dark mt-6">Ver oficinas</Link></div>
  const b = r.data.data, w = b.workshop
  const show = (x: typeof open) => { act.reset(); setOpen(x) }
  const over = !['pending', 'confirmed', 'in_service'].includes(b.status)
  return (
    <div className="wrap max-w-2xl pb-16 pt-8">
      {params.get('novo') && b.status !== 'cancelled' && <p role="status" className="mb-5 flex items-center gap-2 rounded-2xl bg-ok p-4 font-bold text-white"><CircleCheckBig className="size-6 shrink-0" aria-hidden />{b.status === 'confirmed' ? 'Horário confirmado.' : 'Pedido enviado para a oficina.'} Guarde o link desta página para acompanhar.</p>}
      <section className="surface p-6 sm:p-8">
        <StatusPill status={b.status} label={b.status_label} />
        <h1 className="display mt-4 text-4xl first-letter:uppercase">{longDay(b.date)}, às {b.time}</h1>
        <p className="mt-2 text-lg"><b>{b.service}</b> em {w.live ? <Link to={`/oficina/${w.slug}`} className="font-bold underline">{w.name}</Link> : w.name}</p>
        {b.vehicle && <p className="text-muted">{b.vehicle}</p>}
        <p className="mt-4">{TEXT[b.status]}</p>{b.reason && <p className="mt-2 rounded-xl bg-mist p-3 text-sm"><b>Motivo:</b> {b.reason}</p>}
        <p className="mt-4 flex items-start gap-2 text-sm text-muted"><MapPin className="mt-0.5 size-4 shrink-0" aria-hidden />{w.address}</p>
        <p className="mt-1 text-sm text-muted">Código {b.code}</p>
        {act.error && !open && <div className="mt-4"><ErrorNote error={act.error} /></div>}
        <div className="mt-6 flex flex-wrap gap-2">
          {b.can_change && <><button type="button" onClick={() => show('move')} className="btn-dark"><CalendarClock className="size-5" aria-hidden />Mudar horário</button><button type="button" onClick={() => show('cancel')} className="btn-line">Cancelar</button></>}
          {w.live && w.has_whatsapp && !over && <a href={go(w.slug, 'whatsapp')} target="_blank" rel="noopener" className="btn-zap"><Zap />WhatsApp</a>}
          {w.phone && !over && <a href={`tel:+55${w.phone}`} onClick={() => touch(w.slug, 'calls')} className="btn-line"><Phone className="size-5" aria-hidden />{phone(w.phone)}</a>}
          {over && w.live && b.status !== 'done' && <Link to={`/oficina/${w.slug}/agendar`} className="btn-dark">Agendar de novo</Link>}
          {b.status === 'done' && w.live && (logged && b.linked ? <button type="button" onClick={() => show('review')} className="btn-dark">Avaliar a oficina</button> : <Link to={`/oficina/${w.slug}#avaliacoes`} className="btn-dark">Avaliar a oficina</Link>)}
        </div>
        {b.status === 'confirmed' && !b.can_change && <p className="mt-3 text-sm text-muted">Mudança pelo site só até {b.cancel_hours} h antes. Agora, fale direto com a oficina.</p>}
      </section>
      {!b.linked && !b.anonymized && <section className="surface mt-4 flex flex-wrap items-center justify-between gap-3 p-5 text-sm"><span className="max-w-sm"><b>Guarde na sua conta.</b> Assim você acha o agendamento sem o link, recebe os avisos no site e pode avaliar com o selo de serviço realizado.</span>{logged ? <button type="button" disabled={act.isPending} onClick={() => act.mutate({ path: 'guardar' })} className="btn-line btn-sm">Guardar na minha conta</button> : <a href={googleLoginUrl()} className="btn-line btn-sm">Entrar com Google</a>}</section>}
      <details className="surface mt-4 p-5"><summary className="cursor-pointer font-bold">Histórico</summary><div className="mt-3"><History list={b.history} /></div></details>
      {over && !b.anonymized && <p className="mt-5 text-center"><button type="button" disabled={act.isPending} onClick={() => window.confirm('Apagar seu nome, telefone, e-mail, placa e o que você escreveu neste agendamento? Não dá para desfazer.') && act.mutate({ path: 'dados', method: 'DELETE' })} className="min-h-10 text-sm text-muted underline">Apagar meus dados deste agendamento</button></p>}
      {b.anonymized && <p className="mt-5 text-center text-sm text-muted">Os dados pessoais deste agendamento foram apagados.</p>}

      <Modal open={open === 'move'} onClose={() => setOpen(null)} title="Mudar horário" wide><SlotPicker id={`t-${token}`} path={(from, days) => `${url}/horarios${qs({ from, days })}`} value={slot} onChange={setSlot} />{act.error && <div className="mt-3"><ErrorNote error={act.error} /></div>}<button type="button" disabled={!slot || act.isPending} onClick={() => act.mutate({ path: 'remarcar', body: slot })} className="btn-dark mt-4 w-full">{slot ? `Mudar para ${longDay(slot.date)}, ${slot.time}` : 'Escolha um horário'}</button></Modal>
      <Modal open={open === 'cancel'} onClose={() => setOpen(null)} title="Cancelar agendamento"><form onSubmit={(e) => { e.preventDefault(); act.mutate({ path: 'cancelar', body: { reason: reason || null } }) }} className="space-y-4"><Field label="Quer contar o motivo?" hint="Opcional. A oficina vê."><textarea rows={3} maxLength={300} value={reason} onChange={(e) => setReason(e.target.value)} className="field" /></Field>{act.error && <ErrorNote error={act.error} />}<button disabled={act.isPending} className="btn w-full bg-alert text-white">Cancelar agendamento</button></form></Modal>
      <Modal open={open === 'review'} onClose={() => setOpen(null)} title={`Avaliar ${w.name}`}><ReviewForm slug={w.slug} onDone={() => setOpen(null)} /></Modal>
    </div>
  )
}

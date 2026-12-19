import { useMemo, useState } from 'react'
import { Link, useParams, useSearchParams } from 'react-router'
import { useMutation, useQuery } from '@tanstack/react-query'
import { ArrowLeft, Check, Clock, Scissors } from 'lucide-react'
import { api, googleLoginUrl, qs } from '@/services/api'
import { addDays, brl, dayLabel, longDay, mins, ymd } from '@/services/format'
import { useMe } from '@/services/session'
import type { Appointment, ShopFull } from '@/services/types'
import { Avatar, ErrorNote, Spinner } from '@/components/Ui'

interface Avail { member_id: number; name: string; photo: string | null; times: string[] }

function Step({ n, title, done, children }: { n: number; title: string; done?: boolean; children: React.ReactNode }) {
  return (
    <section className="card p-5 md:p-6">
      <h2 className="display mb-4 flex items-center gap-3 text-xl font-semibold"><span className={`grid h-8 w-8 place-items-center text-sm ${done ? 'bg-brand text-ink' : 'bg-ink text-cream'}`}>{done ? <Check className="h-4 w-4" /> : n}</span>{title}</h2>
      {children}
    </section>
  )
}

export function BookingPage() {
  const { slug } = useParams()
  const [sp] = useSearchParams()
  const { logged } = useMe()
  const shop = useQuery({ queryKey: ['bb-shop', slug], queryFn: () => api<{ data: ShopFull }>(`/barbeiros/barbearias/${slug}`) })
  const [picked, setPicked] = useState<number[]>(() => sp.get('s') ? [Number(sp.get('s'))] : [])
  const [member, setMember] = useState<number | null>(() => sp.get('barbeiro') ? Number(sp.get('barbeiro')) : null)
  const [date, setDate] = useState(() => ymd(new Date()))
  const [slot, setSlot] = useState<{ time: string; member: number } | null>(null)
  const [coupon, setCoupon] = useState('')
  const [notes, setNotes] = useState('')
  const [offers, setOffers] = useState(false)
  const avail = useQuery({
    queryKey: ['bb-avail', slug, picked, member, date],
    queryFn: () => api<{ data: Avail[] }>(`/barbeiros/barbearias/${slug}/horarios${qs({ service_ids: picked, member_id: member, date })}`, { auth: false }),
    enabled: picked.length > 0,
  })
  const book = useMutation({ mutationFn: () => api<{ data: Appointment & { barber: string } }>(`/barbeiros/barbearias/${slug}/agendar`, { method: 'POST',
    body: { service_ids: picked, member_id: member ?? (slot && avail.data && avail.data.data.length === 1 ? slot.member : null), date, time: slot!.time, coupon: coupon || null, notes: notes || null, offers } }) })
  const pay = useMutation({ mutationFn: (id: number) => api<{ data: { url: string } }>(`/barbeiros/meus-horarios/${id}/pagar`, { method: 'POST' }), onSuccess: (r) => window.location.assign(r.data.url) })
  const s = shop.data?.data
  const chosen = useMemo(() => s?.services.filter((x) => picked.includes(x.id)) ?? [], [s, picked])
  const total = chosen.reduce((a, x) => a + x.price_cents, 0)
  const duration = chosen.reduce((a, x) => a + x.duration_min, 0)
  const days = useMemo(() => Array.from({ length: Math.min(s?.booking.max_days ?? 14, 21) + 1 }, (_, i) => ymd(addDays(new Date(), i))), [s])
  // horários de "qualquer barbeiro": junta os de todos, lembrando quem tem
  const times = useMemo(() => {
    const m = new Map<string, number>()
    for (const a of avail.data?.data ?? []) for (const t of a.times) if (!m.has(t)) m.set(t, a.member_id)
    return [...m.entries()].sort(([a], [b]) => a.localeCompare(b))
  }, [avail.data])

  if (shop.isLoading) return <Spinner />
  if (shop.error) return <div className="mx-auto max-w-3xl px-4 py-16"><ErrorNote error={shop.error} /></div>
  const done = book.data?.data
  if (done) {
    return (
      <section className="mx-auto max-w-xl px-4 py-16 text-center">
        <div className="mx-auto mb-6 h-2 w-24 pole" aria-hidden />
        <p className="kicker text-neutral-500">{done.status === 'pending_payment' ? 'Falta o sinal' : 'Horário confirmado'}</p>
        <h1 className="display mt-2 text-5xl font-bold">{longDay(done.start.slice(0, 10))}</h1>
        <p className="display text-3xl font-semibold text-brand-strong">{done.start.slice(11)} com {done.barber}</p>
        <p className="mt-4 text-neutral-600">{s!.name} · {done.services.map((x) => x.name).join(' + ')} · {brl(done.total_cents)}</p>
        {done.status === 'pending_payment' ? (
          <div className="mt-6 card p-5 text-left text-sm">
            <p>Para segurar o horário, pague o sinal de <b>{brl(done.deposit_cents)}</b> pelo Mercado Pago em até {s!.booking.deposit?.timeout_min ?? 30} minutos. Sem o pagamento, o horário volta a ficar livre.</p>
            {pay.error && <div className="mt-3"><ErrorNote error={pay.error} /></div>}
            <button type="button" className="btn-brass mt-4 w-full" disabled={pay.isPending} onClick={() => pay.mutate(done.id)}>Pagar sinal de {brl(done.deposit_cents)}</button>
          </div>
        ) : <p className="mt-2 text-sm text-neutral-500">O aviso também ficou em Avisos. Cancelamento pelo site até {s!.booking.cancel_window_hours} h antes.</p>}
        <div className="mt-8 flex justify-center gap-2"><Link to="/meus-horarios" className="btn-ink">Meus horários</Link><Link to={`/b/${slug}`} className="btn-line">Voltar à barbearia</Link></div>
      </section>
    )
  }
  const barbers = s!.team.filter((t) => t.takes_bookings)
  return (
    <div className="mx-auto max-w-3xl px-4 py-8">
      <Link to={`/b/${slug}`} className="inline-flex items-center gap-1 text-sm text-neutral-600 hover:text-ink"><ArrowLeft className="h-4 w-4" />{s!.name}</Link>
      <h1 className="display mt-2 text-4xl font-bold">Marcar horário</h1>
      <div className="mt-6 space-y-4">
        <Step n={1} title="O que você vai fazer" done={picked.length > 0}>
          <ul className="grid gap-2 sm:grid-cols-2">{s!.services.map((x) => { const on = picked.includes(x.id); return (
            <li key={x.id}><button type="button" aria-pressed={on} onClick={() => { setSlot(null); setPicked(on ? picked.filter((i) => i !== x.id) : picked.length < 4 ? [...picked, x.id] : picked) }}
              className={`flex w-full items-center gap-3 border p-3 text-left transition ${on ? 'border-ink bg-ink text-cream' : 'border-line bg-white hover:border-ink/40'}`}>
              <Scissors className={`h-4 w-4 shrink-0 ${on ? 'text-brand' : 'text-neutral-400'}`} />
              <span className="min-w-0 flex-1"><span className="block font-semibold">{x.name}</span><span className={`text-xs ${on ? 'text-cream/70' : 'text-neutral-500'}`}>{mins(x.duration_min)}</span></span>
              <span className="display font-semibold">{brl(x.price_cents)}</span></button></li>) })}</ul>
          {picked.length > 0 && <p className="mt-3 text-sm text-neutral-600">{mins(duration)} · {brl(total)}{chosen.some((x) => x.price_from) && ' (a partir de)'}</p>}
        </Step>

        <Step n={2} title="Com quem" done={picked.length > 0}>
          <div className="flex gap-2 overflow-x-auto pb-1">
            <button type="button" onClick={() => { setMember(null); setSlot(null) }} className={`flex shrink-0 flex-col items-center gap-1.5 border p-3 ${member === null ? 'border-ink bg-ink text-cream' : 'border-line bg-white'}`} style={{ width: 104 }}>
              <span className="grid h-12 w-12 place-items-center rounded-full bg-brand text-ink"><Scissors className="h-5 w-5" /></span><span className="text-center text-xs font-semibold">Qualquer barbeiro</span></button>
            {barbers.map((b) => <button key={b.id} type="button" onClick={() => { setMember(b.id); setSlot(null) }} style={{ width: 104 }}
              className={`flex shrink-0 flex-col items-center gap-1.5 border p-3 ${member === b.id ? 'border-ink bg-ink text-cream' : 'border-line bg-white'}`}><Avatar name={b.name} url={b.photo} size={48} /><span className="text-center text-xs font-semibold">{b.name}</span></button>)}
          </div>
        </Step>

        <Step n={3} title="Dia e horário" done={!!slot}>
          <div className="-mx-1 flex gap-1.5 overflow-x-auto px-1 pb-2">{days.map((d) => (
            <button key={d} type="button" onClick={() => { setDate(d); setSlot(null) }} aria-pressed={date === d}
              className={`shrink-0 border px-3 py-2 text-center text-xs uppercase ${date === d ? 'border-ink bg-ink text-cream' : 'border-line bg-white'}`}>{d === days[0] ? 'Hoje' : dayLabel(d)}</button>))}</div>
          {picked.length === 0 ? <p className="text-sm text-neutral-500">Escolha o serviço primeiro.</p> : avail.isLoading ? <Spinner label="Vendo a agenda…" /> : avail.error ? <ErrorNote error={avail.error} /> : times.length ? (
            <div className="mt-2 grid grid-cols-4 gap-1.5 sm:grid-cols-6">{times.map(([t, m]) => (
              <button key={t} type="button" onClick={() => setSlot({ time: t, member: m })} aria-pressed={slot?.time === t}
                className={`border py-2.5 text-sm font-semibold tabular-nums ${slot?.time === t ? 'border-brand bg-brand text-ink' : 'border-line bg-white hover:border-ink/40'}`}>{t}</button>))}</div>
          ) : <p className="mt-2 text-sm text-neutral-600">Sem horário livre neste dia{member ? ' com este barbeiro' : ''}. Tente outro dia.</p>}
        </Step>

        {slot && (
          <Step n={4} title="Confirmar">
            <div className="bg-cream p-4 text-sm">
              <p className="display text-2xl font-semibold">{longDay(date)} · {slot.time}</p>
              <p className="mt-1 flex items-center gap-1 text-neutral-600"><Clock className="h-3.5 w-3.5" />{mins(duration)} · {chosen.map((x) => x.name).join(' + ')}</p>
              <p className="mt-1">{member ? barbers.find((b) => b.id === member)?.name : 'O primeiro barbeiro livre nesse horário'}</p>
            </div>
            <div className="mt-4 grid gap-3 sm:grid-cols-2">
              <label className="text-sm font-semibold">Cupom (se tiver)<input value={coupon} onChange={(e) => setCoupon(e.target.value.toUpperCase())} maxLength={20} className="field mt-1 uppercase" /></label>
              <label className="text-sm font-semibold">Observação para o barbeiro<input value={notes} onChange={(e) => setNotes(e.target.value)} maxLength={300} className="field mt-1" placeholder="Ex.: degradê na 0" /></label>
            </div>
            <label className="mt-3 flex items-start gap-2 text-sm"><input type="checkbox" checked={offers} onChange={(e) => setOffers(e.target.checked)} className="mt-1" />Quero receber ofertas e cupons desta barbearia (posso sair quando quiser).</label>
            {s!.booking.deposit && <p className="mt-3 text-sm text-neutral-600">Esta barbearia pede sinal online para confirmar ({s!.booking.deposit.mode === 'full' ? 'valor total' : `${s!.booking.deposit.bp / 100}%`}), pago pelo Mercado Pago.</p>}
            {book.error && <div className="mt-3"><ErrorNote error={book.error} /></div>}
            {logged ? <button type="button" className="btn-brass mt-4 w-full" disabled={book.isPending} onClick={() => book.mutate()}>{book.isPending ? 'Marcando…' : `Confirmar · ${brl(total)}`}</button>
              : <a href={googleLoginUrl()} className="btn-brass mt-4 w-full">Entrar com Google para confirmar</a>}
          </Step>
        )}
      </div>
    </div>
  )
}

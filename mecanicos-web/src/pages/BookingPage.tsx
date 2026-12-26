import { useMemo, useRef, useState, type ReactNode } from 'react'
import { Link, useNavigate, useParams, useSearchParams } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowLeft, Check } from 'lucide-react'
import { api, ApiError, qs } from '@/services/api'
import { longDay } from '@/services/format'
import { useMe } from '@/services/session'
import type { MyBooking, Workshop } from '@/services/types'
import { NotFound } from '@/components/NotFound'
import { SlotPicker, type Slot } from '@/components/SlotPicker'
import { CategoryIcon, Empty, ErrorNote, Field, Spinner, Zap } from '@/components/Ui'
import { go } from '@/services/visit'
import { useSeo } from '@/components/useSeo'
import { priceText } from './WorkshopPage'

function Step({ n, title, done, children }: { n: number; title: string; done: boolean; children: ReactNode }) {
  return <section className="surface p-5 sm:p-6"><h2 className="display mb-4 flex items-center gap-3 text-xl"><span className={`grid size-8 shrink-0 place-items-center rounded-full text-sm ${done ? 'bg-brand text-ink' : 'bg-ink text-paper'}`}>{done ? <Check className="size-4" aria-label="Feito" /> : n}</span>{title}</h2>{children}</section>
}

const MAKES = ['Audi', 'BMW', 'BYD', 'Caoa Chery', 'Chevrolet', 'Citroën', 'Dafra', 'Fiat', 'Ford', 'GWM', 'Honda', 'Hyundai', 'Iveco', 'JAC', 'Jeep', 'Kawasaki', 'Kia', 'Land Rover', 'Mercedes-Benz', 'Mitsubishi', 'Nissan', 'Peugeot', 'RAM', 'Renault', 'Scania', 'Shineray', 'Suzuki', 'Toyota', 'Volkswagen', 'Volvo', 'Yamaha']
export const BLANK = { name: '', phone: '', whatsapp: '', email: '', vehicle_make: '', vehicle_model: '', vehicle_year: '', vehicle_plate: '', vehicle_km: '', problem: '', notes: '' }
export type BookingForm = typeof BLANK
/** Campos vazios viram null; números vão como número. */
export const payload = (f: BookingForm) => ({ ...Object.fromEntries(Object.entries(f).map(([k, v]) => [k, v.trim() || null])), vehicle_year: f.vehicle_year ? Number(f.vehicle_year) : null, vehicle_km: f.vehicle_km ? Number(f.vehicle_km.replace(/\D/g, '')) : null })

/** Contato e veículo: o mesmo formulário para o cliente e para a oficina, que marca por quem ligou. */
export function ClientFields({ f, set, staff = false }: { f: BookingForm; set: (v: Partial<BookingForm>) => void; staff?: boolean }) {
  const text = (k: keyof BookingForm, o: React.InputHTMLAttributes<HTMLInputElement> = {}) => <input {...o} value={f[k]} onChange={(e) => set({ [k]: e.target.value })} className="field" />
  return (
    <div className="grid gap-4 sm:grid-cols-2">
      <Field label="Nome">{text('name', { required: true, minLength: 2, maxLength: 100, autoComplete: staff ? 'off' : 'name' })}</Field>
      <Field label="Telefone">{text('phone', { required: true, inputMode: 'tel', maxLength: 25, placeholder: '(61) 99999-9999', autoComplete: staff ? 'off' : 'tel' })}</Field>
      <Field label="WhatsApp" hint="Só se for diferente do telefone.">{text('whatsapp', { inputMode: 'tel', maxLength: 25 })}</Field>
      <Field label="E-mail" hint="Opcional.">{text('email', { type: 'email', maxLength: 190, autoComplete: staff ? 'off' : 'email' })}</Field>
      <Field label="Marca do veículo">{text('vehicle_make', { required: true, maxLength: 40, list: 'marcas', placeholder: 'Fiat, Honda…' })}</Field><datalist id="marcas">{MAKES.map((m) => <option key={m} value={m} />)}</datalist>
      <Field label="Modelo">{text('vehicle_model', { required: true, maxLength: 60, placeholder: 'Uno, CG 160…' })}</Field>
      <Field label="Ano" hint="Opcional.">{text('vehicle_year', { inputMode: 'numeric', pattern: '\\d{4}', maxLength: 4, title: 'Quatro números' })}</Field>
      <div className="grid grid-cols-2 gap-3"><Field label="Placa" hint="Opcional.">{text('vehicle_plate', { maxLength: 8, autoCapitalize: 'characters', pattern: '[A-Za-z]{3}-?\\d[A-Za-z0-9]\\d{2}', title: 'Placa como ABC1D23 ou ABC-1234' })}</Field><Field label="Quilometragem" hint="Opcional.">{text('vehicle_km', { inputMode: 'numeric', maxLength: 9 })}</Field></div>
      <Field label={staff ? 'Problema ou serviço' : 'O que está acontecendo com o veículo?'} className="sm:col-span-2"><textarea rows={3} required={!staff} minLength={3} maxLength={1000} value={f.problem} onChange={(e) => set({ problem: e.target.value })} placeholder="Barulho ao frear, luz acesa no painel, revisão…" className="field" /></Field>
      <Field label="Observações" hint="Opcional." className="sm:col-span-2"><textarea rows={2} maxLength={600} value={f.notes} onChange={(e) => set({ notes: e.target.value })} className="field" /></Field>
    </div>
  )
}

/** /oficina/:slug/agendar */
export function BookingPage() {
  const { slug = '' } = useParams()
  const [params] = useSearchParams()
  const nav = useNavigate(); const qc = useQueryClient()
  const { me } = useMe()
  const r = useQuery({ queryKey: ['shop', slug], queryFn: () => api<{ data: Workshop }>(`/mecanicos/oficinas/${encodeURIComponent(slug)}`, { auth: false }) })
  const w = r.data?.data
  const services = useMemo(() => w?.services.filter((s) => s.bookable) ?? [], [w])
  const groups = useMemo(() => [...new Set(services.map((s) => s.category ?? 'Outros'))], [services])
  const [picked, setPicked] = useState<number | null>(Number(params.get('servico')) || null)
  const [group, setGroup] = useState<string | null>(null)
  const [slot, setSlot] = useState<Slot | null>(null)
  const [form, setForm] = useState<BookingForm>(BLANK); const [consent, setConsent] = useState(false)
  const [trap, setTrap] = useState('')
  const key = useRef(crypto.randomUUID())
  const s = services.find((x) => x.id === picked)
  const f = { ...form, name: form.name || me?.name || '', email: form.email || me?.email || '' }
  const touched = useRef({ name: false, email: false })
  const set = (v: Partial<BookingForm>) => { if ('name' in v) touched.current.name = true; if ('email' in v) touched.current.email = true; setForm((x) => ({ ...x, ...v })) }
  if (touched.current.name) f.name = form.name
  if (touched.current.email) f.email = form.email
  const send = useMutation({
    mutationFn: () => api<{ data: MyBooking }>(`/mecanicos/oficinas/${slug}/agendamentos`, { method: 'POST', body: { ...payload(f), request_key: key.current, service_id: picked, ...slot, consent, ...(trap ? { site: trap } : {}) } }),
    onSuccess: ({ data }) => { qc.setQueryData(['track', data.token], { data }); void qc.invalidateQueries({ queryKey: ['account'] }); void nav(`/agendamento/${data.token}?novo=1`, { replace: true }) },
    // Horário ocupado por outra pessoa enquanto preenchia: mostra os livres de novo
    onError: (e) => { if (e instanceof ApiError && e.status === 409) { setSlot(null); void qc.invalidateQueries({ queryKey: ['slots'] }); document.getElementById('horarios')?.scrollIntoView({ block: 'center' }) } },
  })
  useSeo({ title: w ? `Agendar em ${w.name} | Mecânicos da Quebrada` : 'Agendar serviço', noindex: true })
  if (r.isLoading) return <Spinner />
  if (r.error instanceof ApiError && r.error.status === 404) return <NotFound />
  if (!w) return <div className="wrap max-w-xl py-24"><ErrorNote error={r.error} /></div>
  const back = <Link to={`/oficina/${slug}`} className="inline-flex min-h-10 items-center gap-1 text-sm text-muted hover:underline"><ArrowLeft className="size-4" aria-hidden />{w.name}</Link>
  if (!w.booking || !services.length) return <div className="wrap max-w-2xl py-10">{back}<div className="mt-4"><Empty title="Esta oficina não agenda pelo site agora">{w.has_whatsapp ? <a href={go(slug, 'whatsapp')} target="_blank" rel="noopener" className="btn-zap mt-3"><Zap />Combinar pelo WhatsApp</a> : 'Veja o telefone na página da oficina.'}</Empty></div></div>
  const shown = groups.length > 1 ? services.filter((x) => (x.category ?? 'Outros') === (group ?? s?.category ?? (s ? 'Outros' : null))) : services
  const active = group ?? (s ? (s.category ?? 'Outros') : null)
  const base = groups.length > 1 ? 1 : 0
  return (
    <div className="wrap max-w-3xl pb-16 pt-6">
      {back}<h1 className="display text-4xl">Agendar serviço</h1>
      <form onSubmit={(e) => { e.preventDefault(); if (slot) send.mutate(); else document.getElementById('horarios')?.scrollIntoView({ block: 'center' }) }} className="mt-6 space-y-4">
        {groups.length > 1 && <Step n={1} title="Qual a especialidade?" done={!!active}><ul className="flex flex-wrap gap-2">{groups.map((g) => <li key={g}><button type="button" aria-pressed={active === g} onClick={() => { setGroup(g); if (g !== (s?.category ?? 'Outros')) { setPicked(null); setSlot(null) } }} className={`chip ${active === g ? 'chip-active' : ''}`}><CategoryIcon icon={w.categories.find((c) => c.name === g)?.icon} className="size-4" />{g}</button></li>)}</ul></Step>}
        {(groups.length === 1 || active) && <Step n={base + 1} title="Qual serviço?" done={!!s}><ul className="grid gap-2 sm:grid-cols-2">{shown.map((x) => <li key={x.id}><button type="button" aria-pressed={x.id === picked} onClick={() => { setPicked(x.id); setSlot(null) }} className={`h-full w-full rounded-xl p-4 text-left ring-1 ${x.id === picked ? 'bg-ink text-paper ring-ink' : 'bg-white ring-black/10 hover:ring-ink'}`}><b className="block">{x.name}</b><span className={`text-sm ${x.id === picked ? 'text-paper/80' : 'text-muted'}`}>{[priceText(x), x.estimated_time].filter(Boolean).join(' · ') || (x.needs_assessment ? 'Valor depois da avaliação' : '')}</span></button></li>)}</ul>
          {s?.needs_assessment && <p className="mt-3 text-sm text-muted">{s.price_from_cents != null ? 'O valor é uma estimativa. ' : ''}O preço final sai depois da avaliação na oficina.</p>}</Step>}
        {s && <div id="horarios"><Step n={base + 2} title="Dia e horário" done={!!slot}>{send.error instanceof ApiError && send.error.status === 409 && !slot && <div className="mb-4"><ErrorNote error={send.error} /></div>}<SlotPicker key={s.id} id={`${slug}-${s.id}`} path={(from, days) => `/mecanicos/oficinas/${slug}/horarios${qs({ service_id: s.id, from, days })}`} value={slot} onChange={setSlot} /></Step></div>}
        {slot && s && <>
          <Step n={base + 3} title="Você e o veículo" done={false}><ClientFields f={f} set={set} /></Step>
          <section className="surface space-y-4 p-5 sm:p-6">
            <h2 className="display text-xl">Confira e envie</h2><p><b>{s.name}</b> em {w.name}<br /><span className="first-letter:uppercase">{longDay(slot.date)}</span>, às <b>{slot.time}</b><br /><span className="text-sm text-muted">{w.full_address}</span></p>
            <label className="flex items-start gap-3 text-sm"><input type="checkbox" required checked={consent} onChange={(e) => setConsent(e.target.checked)} className="mt-0.5 size-5 shrink-0 accent-ink" /><span>Autorizo o uso destes dados para a oficina atender o meu pedido. <Link to="/privacidade" target="_blank" className="font-semibold underline">Como cuidamos dos seus dados</Link></span></label>
            <input type="text" tabIndex={-1} autoComplete="off" aria-hidden value={trap} onChange={(e) => setTrap(e.target.value)} className="absolute -left-[9999px]" />
            {send.error && <ErrorNote error={send.error} />}
            <button disabled={send.isPending} className="btn-dark w-full">{send.isPending ? 'Enviando…' : 'Enviar pedido'}</button>
          </section></>}
      </form>
    </div>
  )
}

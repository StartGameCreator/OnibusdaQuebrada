import { lazy, Suspense, useEffect, useRef, useState, type FormEvent } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { MapPin, Navigation, Phone, Store as StoreIcon } from 'lucide-react'
import { api, shrink, upload } from '@/services/api'
import { useCatalog } from '@/services/catalog'
import { brl, cityName, hour, km, phone, plural, when } from '@/services/format'
import { beep, useLive } from '@/services/live'
import { useMe } from '@/services/session'
import type { CourierData, CourierInfo, Job, Paged } from '@/services/types'
import { Rating } from '@/components/Stars'
import { Empty, ErrorNote, Field, Modal, NeedLogin, Pager, Spinner } from '@/components/Ui'
import { useSeo } from '@/components/useSeo'
import { Check } from '@/panel/shared'
import { PushCard } from './AccountPages'

const TrackMap = lazy(() => import('@/components/Maps').then((m) => ({ default: m.TrackMap })))
const EVERY = 15_000
type Data = { data: CourierData | null }

/** /entregador — uma mão, tela pequena. A posição só sai deste aparelho com a pessoa disponível e a página aberta. */
export function CourierPage() {
  const { logged } = useMe()
  const qc = useQueryClient()
  const r = useQuery({ queryKey: ['courier'], enabled: logged, queryFn: () => api<Data>('/delivery/entregador'), refetchInterval: (q) => (q.state.data?.data?.courier.online ? 8_000 : 30_000), refetchOnWindowFocus: true })
  useLive(['dl.offer', 'dl.order'], () => void qc.invalidateQueries({ queryKey: ['courier'] }))
  const act = useMutation({ mutationFn: (v: { path: string; body?: unknown }) => api<Data>(`/delivery/entregador${v.path}`, { method: 'POST', body: v.body ?? {} }), onSuccess: (d) => qc.setQueryData(['courier'], d) })
  const d = r.data?.data
  const online = !!d?.courier.online
  const gps = useTracking(online)
  const offers = d?.offers.length ?? 0
  const before = useRef(0)
  useEffect(() => { if (offers > before.current) beep(); before.current = offers }, [offers])
  const [edit, setEdit] = useState(false)
  useSeo({ title: 'Área do entregador | Delivery Food da Quebrada', noindex: true })
  if (!logged) return <NeedLogin title="Área do entregador">Entre com a sua conta Google para se cadastrar ou começar a entregar.</NeedLogin>
  if (r.isLoading) return <Spinner />
  if (r.error) return <div className="wrap max-w-xl py-16"><ErrorNote error={r.error} /></div>
  if (!d || edit) return <div className="wrap max-w-2xl pb-16 pt-8"><h1 className="display text-4xl">{d ? 'Meu cadastro' : 'Entregue no seu bairro'}</h1>{!d && <p className="mt-2 text-muted">Cadastre-se, envie os documentos e entregue para as lojas que adicionarem você.</p>}<ProfileForm value={d?.courier ?? null} onDone={(x) => { qc.setQueryData(['courier'], x); setEdit(false); void qc.invalidateQueries({ queryKey: ['account'] }) }} onCancel={d ? () => setEdit(false) : undefined} /></div>
  const c = d.courier
  const invites = d.links.filter((l) => l.status === 'invited')
  return (
    <div className="wrap max-w-2xl space-y-4 pb-24 pt-6">
      <div className="flex items-start justify-between gap-3"><div><h1 className="display text-3xl">Olá, {c.name.split(' ')[0]}</h1>{c.rating != null && <Rating value={c.rating} count={c.reviews} />}</div><button type="button" onClick={() => setEdit(true)} className="min-h-11 text-sm font-semibold underline">Meu cadastro</button></div>
      {c.can_work ? <Power online={online} busy={act.isPending} gps={gps} onSet={(body) => act.mutate({ path: '/disponivel', body })} working={d.jobs.length > 0} /> : <Onboard c={c} onSubmit={() => act.mutate({ path: '/enviar' })} busy={act.isPending} />}
      {act.error && <ErrorNote error={act.error} />}
      {invites.map((l) => <section key={l.id} className="rounded-2xl bg-brand p-5"><p><b>{l.store}</b> quer você como entregador. Paga <b>{brl(l.pay_cents)}</b> por entrega.</p><div className="mt-3 flex gap-2"><button type="button" disabled={act.isPending} onClick={() => act.mutate({ path: `/lojas/${l.id}`, body: { accept: true } })} className="btn-dark flex-1">Aceitar</button><button type="button" disabled={act.isPending} onClick={() => act.mutate({ path: `/lojas/${l.id}`, body: { accept: false } })} className="btn-line flex-1">Recusar</button></div></section>)}
      {d.offers.map((o) => <OfferCard key={o.id} o={o} busy={act.isPending} onAnswer={(accept) => act.mutate({ path: `/ofertas/${o.id}`, body: { accept } })} />)}
      {d.jobs.map((j) => <JobCard key={j.id} j={j} busy={act.isPending} onAct={(path, body) => act.mutate({ path: `/entregas/${j.id}/${path}`, body })} />)}
      {online && !d.jobs.length && !d.offers.length && <Empty title="Esperando entregas">Deixe esta tela aberta. Ela toca quando chega uma entrega.</Empty>}
      <section className="surface p-5"><h2 className="display text-xl">Ganhos</h2><dl className="mt-3 grid grid-cols-3 gap-2 text-center">{([['today', 'Hoje'], ['week', 'Semana'], ['month', 'Mês']] as const).map(([k, l]) => <div key={k} className="rounded-xl bg-mist p-3"><dt className="text-sm text-muted">{l}</dt><dd className="text-lg font-black">{brl(d.summary[k].cents)}</dd><dd className="text-xs text-muted">{plural(d.summary[k].count, 'entrega', 'entregas')}</dd></div>)}</dl>
        {!!d.owed.length && <ul className="mt-4 divide-y divide-line">{d.owed.map((o) => <li key={o.id} className="flex flex-wrap items-center gap-2 py-3 text-sm"><span className="min-w-0 flex-1"><b>{o.name}</b><span className="block text-muted">{o.open_cents > 0 && `A receber: ${brl(o.open_cents)}`}{o.open_cents > 0 && o.paid_cents > 0 && ' · '}{o.paid_cents > 0 && `A loja marcou ${brl(o.paid_cents)} como pago`}</span></span>{o.paid_cents > 0 && <button type="button" disabled={act.isPending} onClick={() => act.mutate({ path: `/recebimentos/${o.id}` })} className="btn-dark btn-sm">Recebi</button>}</li>)}</ul>}<p className="mt-3 text-xs text-muted">Quem paga é a loja, direto a você. O Delivery Food só registra.</p></section>
      <section className="surface p-5"><h2 className="display text-xl">Lojas</h2><p className="mt-1 text-sm">Passe este código à loja para ela adicionar você:</p><p className="my-2 select-all text-3xl font-black tracking-widest">{c.code}</p>{d.links.filter((l) => l.status === 'active').map((l) => <p key={l.id} className="border-t border-line py-2 text-sm"><b>{l.store}</b> · {brl(l.pay_cents)} por entrega</p>)}</section>
      <PushCard /><Past />
    </div>
  )
}

/** Lê a posição e envia no máximo a cada 15 s; avisa quando para. Desligar ou fechar a página encerra a leitura. */
function useTracking(on: boolean) {
  const [state, setState] = useState<{ at: number | null; error: string | null }>({ at: null, error: null })
  useEffect(() => {
    if (!on) { setState({ at: null, error: null }); return }
    if (!navigator.geolocation) { setState({ at: null, error: 'Este navegador não informa a localização.' }); return }
    let last: GeolocationPosition | null = null
    let sent = 0
    let lock: { release: () => Promise<void> } | null = null
    const awake = () => { if (document.visibilityState === 'visible') void (navigator as Navigator & { wakeLock?: { request: (t: 'screen') => Promise<{ release: () => Promise<void> }> } }).wakeLock?.request('screen').then((l) => { lock = l }).catch(() => {}) }
    const send = () => {
      if (!last || Date.now() - sent < EVERY || Date.now() - last.timestamp > 60_000) return
      sent = Date.now()
      api('/delivery/entregador/posicao', { method: 'POST', body: { lat: last.coords.latitude, lng: last.coords.longitude } }).then(() => setState({ at: Date.now(), error: null })).catch(() => setState((s) => ({ ...s, error: 'Sem conexão. A sua posição parou de atualizar.' })))
    }
    const id = navigator.geolocation.watchPosition((p) => { last = p; send() }, (e) => setState((s) => ({ ...s, error: e.code === 1 ? 'A localização está bloqueada neste navegador. Libere nas permissões do site.' : 'Sem sinal de GPS. A sua posição parou de atualizar.' })), { enableHighAccuracy: true, maximumAge: 5_000, timeout: 30_000 })
    const t = setInterval(send, 5_000)
    awake(); document.addEventListener('visibilitychange', awake)
    return () => { navigator.geolocation.clearWatch(id); clearInterval(t); document.removeEventListener('visibilitychange', awake); void lock?.release().catch(() => {}) }
  }, [on])
  return state
}

function Power({ online, busy, gps, onSet, working }: { online: boolean; busy: boolean; gps: { at: number | null; error: string | null }; onSet: (b: unknown) => void; working: boolean }) {
  const [find, setFind] = useState(false)
  const [err, setErr] = useState<string | null>(null)
  const start = () => {
    if (!navigator.geolocation) { setErr('Este navegador não informa a localização.'); return }
    setFind(true); setErr(null)
    navigator.geolocation.getCurrentPosition((p) => { setFind(false); onSet({ on: true, lat: p.coords.latitude, lng: p.coords.longitude }) }, (e) => { setFind(false); setErr(e.code === 1 ? 'Para ficar disponível, libere a localização nas permissões do site.' : 'Não consegui a sua localização. Vá para um lugar aberto e tente de novo.') }, { enableHighAccuracy: true, timeout: 20_000, maximumAge: 10_000 })
  }
  return <section className={`rounded-2xl p-5 ${online ? 'bg-ok text-white' : 'surface'}`}><div className="flex items-center justify-between gap-3"><div><h2 className="display text-2xl">{online ? 'Disponível' : 'Indisponível'}</h2><p className="text-sm">{online ? (gps.at ? `Posição enviada às ${hour(new Date(gps.at).toISOString())}` : 'Enviando a posição…') : 'Ligue para receber entregas. A sua localização é usada só enquanto estiver ligado.'}</p></div><button type="button" disabled={busy || find || (online && working)} onClick={() => (online ? onSet({ on: false }) : start())} className={online ? 'btn bg-white text-ink' : 'btn-dark'}>{find ? 'Localizando…' : online ? 'Desligar' : 'Ligar'}</button></div>
    {online && <p className="mt-3 text-sm">{working ? 'Termine a entrega antes de desligar.' : 'Mantenha esta página aberta: com ela fechada, o navegador para de enviar a posição.'}</p>}{(err ?? (online ? gps.error : null)) && <p role="alert" className="mt-3 rounded-xl bg-alert px-4 py-3 text-sm font-bold text-white">{err ?? gps.error}</p>}</section>
}

function OfferCard({ o, busy, onAnswer }: { o: CourierData['offers'][number]; busy: boolean; onAnswer: (a: boolean) => void }) {
  const [left, setLeft] = useState(() => new Date(o.expires_at).getTime() - Date.now())
  useEffect(() => { const t = setInterval(() => setLeft(new Date(o.expires_at).getTime() - Date.now()), 500); return () => clearInterval(t) }, [o.expires_at])
  if (left <= 0) return null
  return <section aria-label="Nova entrega" className="rounded-2xl bg-ink p-5 text-paper"><div className="flex items-start justify-between"><div><p className="text-sm text-neutral-300">Nova entrega</p><p className="text-3xl font-black text-brand">{brl(o.job.pay_cents)}</p></div><span className="grid size-14 place-items-center rounded-full bg-brand text-xl font-black text-ink">{Math.ceil(left / 1000)}</span></div><p className="mt-2"><b>{o.job.store.name}</b>{o.pickup_m != null && ` · a ${km(o.pickup_m / 1000)} de você`}</p><p className="text-sm text-neutral-300">{o.job.store.address}<br />Entregar em {o.job.neighborhood}{o.job.distance_m != null && `, ${km(o.job.distance_m / 1000)} da loja`}</p><div className="mt-4 flex gap-2"><button type="button" disabled={busy} onClick={() => onAnswer(true)} className="btn-primary flex-1">Aceitar</button><button type="button" disabled={busy} onClick={() => onAnswer(false)} className="btn flex-1 bg-white/10 text-paper">Recusar</button></div></section>
}

const route = (lat: number, lng: number) => `https://www.google.com/maps/dir/?api=1&destination=${lat},${lng}`

function JobCard({ j, busy, onAct }: { j: Job; busy: boolean; onAct: (path: string, body?: unknown) => void }) {
  const [code, setCode] = useState('')
  const [quit, setQuit] = useState<string | null>(null)
  const got = j.status === 'picked'
  const a = j.address
  const to = got ? (a?.lat != null ? { lat: a.lat, lng: a.lng! } : null) : j.store.lat != null ? { lat: j.store.lat, lng: j.store.lng! } : null
  return (
    <article className="surface space-y-4 border-2 border-ink p-5"><header className="flex items-center justify-between gap-3"><h2 className="display text-xl">{got ? 'Leve ao cliente' : j.ready ? 'Retire na loja' : 'A loja está preparando'}</h2><span className="text-right text-sm"><b>{j.code}</b><span className="block">{brl(j.pay_cents)}</span></span></header>
      {got ? <div className="flex gap-3"><MapPin className="mt-1 size-5 shrink-0" aria-hidden /><div><b className="text-lg">{a ? `${a.street}, ${a.number}` : j.neighborhood}</b>{a?.complement && <span className="block">{a.complement}</span>}<span className="block">{a?.neighborhood}, {a?.city}</span>{a?.reference && <span className="block text-sm text-muted">Referência: {a.reference}</span>}<span className="mt-1 block">{j.customer}</span></div></div> : <div className="flex gap-3"><StoreIcon className="mt-1 size-5 shrink-0" aria-hidden /><div><b className="text-lg">{j.store.name}</b><span className="block">{j.store.address}</span><span className="text-sm text-muted">Depois, entregar em {j.neighborhood}</span></div></div>}
      <div className="grid grid-cols-2 gap-2">{to && <a href={route(to.lat, to.lng)} target="_blank" rel="noopener noreferrer" className="btn-dark"><Navigation className="size-5" aria-hidden />Abrir rota</a>}{(got ? j.phone : j.store.phone) && <a href={`tel:+55${got ? j.phone : j.store.phone}`} className="btn-line"><Phone className="size-5" aria-hidden />Ligar</a>}</div>
      {to && <details><summary className="min-h-10 cursor-pointer text-sm font-semibold underline">Ver no mapa</summary><Suspense fallback={<Spinner />}><TrackMap points={[...(j.store.lat != null ? [{ kind: 'store' as const, label: j.store.name, lat: j.store.lat, lng: j.store.lng! }] : []), ...(a?.lat != null ? [{ kind: 'home' as const, label: 'Cliente', lat: a.lat, lng: a.lng! }] : [])]} className="h-56 w-full" /></Suspense></details>}
      {!!j.items?.length && <p className="text-sm"><b>Confira:</b> {j.items.join(', ')}</p>}{j.note && <p className="rounded-xl bg-brand/25 p-3 text-sm">{j.note}</p>}
      {got && (j.collect_cents ? <p className="rounded-xl bg-brand p-3 font-bold">Receber {brl(j.collect_cents)} · {j.pay_method_label}{!!j.change_for_cents && `. Troco para ${brl(j.change_for_cents)}`}</p> : <p className="rounded-xl bg-mist p-3 text-sm font-semibold">Já está pago. Não cobre nada.</p>)}
      {got ? <form onSubmit={(e) => { e.preventDefault(); onAct('concluir', { code }) }} className="space-y-3"><Field label="Código que o cliente vai dizer"><input required inputMode="numeric" pattern="\d{4}" maxLength={4} autoComplete="off" value={code} onChange={(e) => setCode(e.target.value)} className="field text-center text-3xl font-black tracking-[0.3em]" /></Field><button disabled={busy} className="btn-primary w-full">Entreguei</button></form>
        : quit === null ? <><button type="button" disabled={busy || !j.ready} onClick={() => onAct('retirar')} className="btn-primary w-full">{j.ready ? 'Peguei o pedido' : 'Aguarde ficar pronto'}</button><button type="button" onClick={() => setQuit('')} className="min-h-10 w-full text-sm font-semibold underline">Não posso fazer esta entrega</button></> : <div className="space-y-3"><Field label="O que houve? (opcional)"><input value={quit} maxLength={200} onChange={(e) => setQuit(e.target.value)} className="field" /></Field><div className="flex gap-2"><button type="button" disabled={busy} onClick={() => onAct('desistir', { reason: quit || null })} className="btn-dark flex-1">Devolver entrega</button><button type="button" onClick={() => setQuit(null)} className="btn-line flex-1">Voltar</button></div></div>}</article>
  )
}

function Onboard({ c, onSubmit, busy }: { c: CourierInfo; onSubmit: () => void; busy: boolean }) {
  const qc = useQueryClient()
  const send = useMutation({ mutationFn: async (v: { kind: string; file: File }) => { const f = new FormData(); f.set('file', await shrink(v.file)); return upload<Data>(`/delivery/entregador/documentos/${v.kind}`, f) }, onSuccess: (d) => qc.setQueryData(['courier'], d) })
  if (c.status === 'blocked') return <section className="surface p-5"><b>Cadastro bloqueado.</b> {c.review_note}</section>
  if (c.status === 'pending') return <section role="status" className="surface p-5"><b>Cadastro em análise.</b> A equipe confere os documentos e avisa você por aqui. As fotos são apagadas depois da decisão.</section>
  return <section className="surface space-y-4 p-5"><h2 className="display text-xl">Falta pouco</h2>{c.review_note && <p className="rounded-xl bg-alert/10 p-3 text-sm"><b>A equipe pediu um ajuste:</b> {c.review_note}</p>}<ul className="divide-y divide-line">{c.docs_needed.map((d) => { const ok = c.docs_sent.includes(d.key); return <li key={d.key} className="flex items-center justify-between gap-3 py-3"><span><b>{d.label}</b><span className={`block text-sm ${ok ? 'text-ok' : 'text-muted'}`}>{ok ? 'Enviado' : 'Falta enviar'}</span></span><label className="btn-line btn-sm cursor-pointer focus-within:outline-3 focus-within:outline-brand-strong">{send.isPending && send.variables.kind === d.key ? 'Enviando…' : ok ? 'Trocar' : 'Enviar foto'}<input type="file" accept="image/jpeg,image/png,image/webp,application/pdf" disabled={send.isPending} className="sr-only" onChange={(e) => { const f = e.target.files?.[0]; e.target.value = ''; if (f) send.mutate({ kind: d.key, file: f }) }} /></label></li> })}</ul>{send.error && <ErrorNote error={send.error} />}<button type="button" disabled={busy || !!c.docs_missing.length} onClick={onSubmit} className="btn-primary w-full">Enviar para análise</button><p className="text-sm text-muted">Os documentos ficam em área privada, só a equipe vê, e são apagados depois da análise.</p></section>
}

function ProfileForm({ value, onDone, onCancel }: { value: CourierInfo | null; onDone: (d: Data) => void; onCancel?: () => void }) {
  const cat = useCatalog()
  const [f, setF] = useState({ name: value?.name ?? '', phone: value ? phone(value.phone) : '', cpf: value?.cpf ?? '', vehicle: value?.vehicle ?? 'moto', vehicle_model: value?.vehicle_model ?? '', plate: value?.plate ?? '', pix_key: value?.pix_key ?? '', municipality_id: value?.municipality_id ?? 0, network: value?.network ?? false, adult: !!value })
  const set = (x: Partial<typeof f>) => setF({ ...f, ...x })
  const save = useMutation({ mutationFn: () => api<Data>('/delivery/entregador', { method: 'PUT', body: { ...f, vehicle_model: f.vehicle_model || null, plate: f.plate || null, pix_key: f.pix_key || null } }), onSuccess: onDone })
  const motor = ['moto', 'car'].includes(f.vehicle)
  const city = cat?.cities.find((c) => c.id === f.municipality_id)
  return <form onSubmit={(e: FormEvent) => { e.preventDefault(); save.mutate() }} className="surface mt-5 grid gap-4 p-5 sm:grid-cols-2"><Field label="Nome completo" hint="O cliente vê só o primeiro nome."><input required minLength={2} maxLength={80} value={f.name} onChange={(e) => set({ name: e.target.value })} className="field" /></Field><Field label="Celular com DDD"><input required type="tel" maxLength={20} value={f.phone} onChange={(e) => set({ phone: e.target.value })} className="field" /></Field><Field label="CPF"><input required inputMode="numeric" maxLength={14} value={f.cpf} onChange={(e) => set({ cpf: e.target.value })} className="field" /></Field><Field label="Cidade"><select required value={f.municipality_id || ''} onChange={(e) => set({ municipality_id: Number(e.target.value) })} className="field"><option value="">Escolha</option>{cat?.cities.map((c) => <option key={c.id} value={c.id}>{cityName(c)}</option>)}</select></Field><Field label="Como entrega"><select value={f.vehicle} onChange={(e) => set({ vehicle: e.target.value })} className="field">{Object.entries(cat?.vehicles ?? {}).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select></Field>{motor && <><Field label="Modelo do veículo"><input maxLength={60} value={f.vehicle_model} onChange={(e) => set({ vehicle_model: e.target.value })} className="field" /></Field><Field label="Placa"><input required maxLength={8} value={f.plate} onChange={(e) => set({ plate: e.target.value.toUpperCase() })} className="field uppercase" /></Field></>}<Field label="Chave Pix (opcional)" hint="Só as lojas que devem a você veem."><input maxLength={120} value={f.pix_key} onChange={(e) => set({ pix_key: e.target.value })} className="field" /></Field>
    <div className="sm:col-span-2">{city?.courier_network && <Check checked={f.network} onChange={(network) => set({ network })}>Receber entregas de qualquer loja da cidade, não só das que me adicionaram</Check>}{!value && <label className="flex min-h-10 items-center gap-2 text-sm font-semibold"><input type="checkbox" required checked={f.adult} onChange={(e) => set({ adult: e.target.checked })} className="size-5 accent-ink" />Tenho 18 anos ou mais</label>}</div>{save.error && <div className="sm:col-span-2"><ErrorNote error={save.error} /></div>}<div className="flex gap-2 sm:col-span-2"><button disabled={save.isPending} className="btn-dark">Salvar</button>{onCancel && <button type="button" onClick={onCancel} className="btn-line">Voltar</button>}</div></form>
}

function Past() {
  const [open, setOpen] = useState(false)
  const [page, setPage] = useState(1)
  const r = useQuery({ queryKey: ['courier-past', page], enabled: open, queryFn: () => api<Paged<Job>>(`/delivery/entregador/historico?page=${page}`) })
  return <><button type="button" onClick={() => setOpen(true)} className="btn-line w-full">Histórico de entregas</button><Modal open={open} onClose={() => setOpen(false)} title="Histórico de entregas">{r.isLoading ? <Spinner /> : r.error ? <ErrorNote error={r.error} /> : !r.data?.data.length ? <Empty title="Nenhuma entrega ainda" /> : <ul className="divide-y divide-line text-sm">{r.data.data.map((j) => <li key={j.id} className="flex justify-between gap-3 py-3"><span><b>{j.store.name}</b><span className="block text-muted">{j.done_at ? when(j.done_at) : j.status_label} · {j.neighborhood}</span></span><b>{brl(j.pay_cents)}</b></li>)}</ul>}<Pager meta={r.data?.meta} page={page} onPage={setPage} /></Modal></>
}

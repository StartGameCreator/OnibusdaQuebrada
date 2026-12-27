import { useEffect, useMemo, useRef, useState, type FormEvent, type ReactNode } from 'react'
import { useSearchParams } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Bike, Phone, Printer, Store as StoreIcon, Volume2, VolumeX } from 'lucide-react'
import { api, qs } from '@/services/api'
import { useCatalog } from '@/services/catalog'
import { brl, hour, km, phone, when } from '@/services/format'
import { beep } from '@/services/live'
import type { Managed, Paged, StoreCouriers, StoreOrder } from '@/services/types'
import { Empty, ErrorNote, Field, Modal, Pager, Spinner } from '@/components/Ui'
import { tone } from '@/pages/OrderPage'
import { base } from './shared'

const COLUMNS: [string, string[]][] = [['Novos', ['received']], ['Na cozinha', ['accepted', 'preparing']], ['Prontos', ['ready_pickup', 'awaiting_courier', 'courier_assigned']], ['Na rua', ['on_the_way']], ['Reembolso', ['refund_requested']]]
type Act = { id: number; path: string; body?: unknown }

export function OrdersTab({ s }: { s: Managed }) {
  const [params, setParams] = useSearchParams()
  const [old, setOld] = useState(false)
  const [sound, setSound] = useState(() => localStorage.getItem('dl-sound') !== 'off')
  const id = Number(params.get('pedido')) || null
  const open = (n: number | null) => { const p = new URLSearchParams(params); p.set('aba', 'pedidos'); if (n) p.set('pedido', String(n)); else p.delete('pedido'); setParams(p, { replace: true, preventScrollReset: true }) }
  const front = s.perms.includes('orders')
  return (
    <div>
      <div className="mb-4 flex flex-wrap items-center gap-2">{front && <><button type="button" aria-pressed={!old} onClick={() => setOld(false)} className={`chip ${old ? '' : 'chip-active'}`}>Em andamento</button><button type="button" aria-pressed={old} onClick={() => setOld(true)} className={`chip ${old ? 'chip-active' : ''}`}>Histórico</button></>}
        <button type="button" aria-pressed={sound} onClick={() => { const v = !sound; setSound(v); localStorage.setItem('dl-sound', v ? 'on' : 'off'); if (v) beep() }} className="chip ml-auto">{sound ? <Volume2 className="size-4" aria-hidden /> : <VolumeX className="size-4" aria-hidden />}{sound ? 'Som ligado' : 'Som desligado'}</button></div>
      {old ? <History s={s} onOpen={open} /> : <Board s={s} sound={sound} onOpen={open} />}
      <Modal open={!!id} onClose={() => open(null)} title="Pedido" wide>{id && <Detail key={id} s={s} id={id} />}</Modal>
    </div>
  )
}

function useAct(s: Managed) {
  const qc = useQueryClient()
  return useMutation({ mutationFn: (v: Act) => api<{ data: StoreOrder }>(`${base(s.id)}/pedidos/${v.id}/${v.path}`, { method: 'POST', body: v.body ?? {} }), onSettled: () => { for (const k of ['orders-board', 'order-detail', 'panel', 'orders-old']) void qc.invalidateQueries({ queryKey: [k, String(s.id)] }) } })
}

function Board({ s, sound, onOpen }: { s: Managed; sound: boolean; onOpen: (id: number) => void }) {
  const r = useQuery({ queryKey: ['orders-board', String(s.id)], queryFn: () => api<{ data: StoreOrder[] }>(`${base(s.id)}/pedidos`), refetchInterval: 10_000, refetchIntervalInBackground: true })
  const rows = useMemo(() => r.data?.data ?? [], [r.data])
  const fresh = rows.filter((o) => o.status === 'received').length
  const before = useRef<number | null>(null)
  // Toca quando chega pedido e repete a cada 20 s enquanto alguém não aceita
  useEffect(() => { if (sound && fresh > (before.current ?? fresh)) beep(); before.current = fresh }, [fresh, sound])
  useEffect(() => { if (!sound || !fresh) return; const t = setInterval(beep, 20_000); return () => clearInterval(t) }, [sound, fresh])
  const act = useAct(s)
  if (r.isLoading) return <Spinner />
  if (r.error) return <ErrorNote error={r.error} />
  if (!rows.length) return <Empty title="Nenhum pedido em andamento">{s.status === 'approved' ? 'Deixe esta tela aberta: ela se atualiza sozinha e toca quando chega pedido.' : 'Os pedidos aparecem aqui quando a loja entrar no ar.'}</Empty>
  return <>{act.error && <div className="mb-3"><ErrorNote error={act.error} /></div>}<div className="grid items-start gap-4 md:grid-cols-2 xl:grid-cols-3">{COLUMNS.map(([title, st]) => { const list = rows.filter((o) => st.includes(o.status)); return list.length > 0 && <section key={title} aria-label={title} className="rounded-2xl bg-black/5 p-3"><h2 className="mb-2 flex items-center justify-between px-1 font-extrabold">{title}<span className="rounded-full bg-ink px-2.5 py-0.5 text-sm text-paper">{list.length}</span></h2><ul className="space-y-3">{list.map((o) => <li key={o.id}><Ticket o={o} s={s} busy={act.isPending} onAct={act.mutate} onOpen={() => onOpen(o.id)} /></li>)}</ul></section> })}</div></>
}

function Ticket({ o, s, busy, onAct, onOpen }: { o: StoreOrder; s: Managed; busy: boolean; onAct: (a: Act) => void; onOpen: () => void }) {
  const late = o.expected_at && new Date(o.expected_at) < new Date() && o.status !== 'refund_requested'
  return (
    <article className="surface p-4 text-sm"><button type="button" onClick={onOpen} className="block w-full text-left"><span className="flex items-center justify-between gap-2"><b className="text-base">{o.code}</b><span className="text-muted">{hour(o.created_at)}</span></span>
      <span className="mt-1 flex flex-wrap items-center gap-2"><span className={`rounded-full px-2 py-0.5 text-xs font-bold ${tone(o.status)}`}>{o.status_label}</span><span className="inline-flex items-center gap-1 font-semibold">{o.kind === 'pickup' ? <StoreIcon className="size-4" aria-hidden /> : <Bike className="size-4" aria-hidden />}{o.kind === 'pickup' ? 'Retirada' : o.neighborhood ?? 'Entrega'}</span>{late && <span className="font-bold text-alert">Atrasado</span>}</span>
      <span className="mt-2 block space-y-1">{o.items.map((i, n) => <span key={n} className="block"><b>{i.qty}× {i.name}</b>{!!i.options?.length && <span className="block pl-4 text-muted">{i.options.map((x) => `${x.qty > 1 ? `${x.qty}× ` : ''}${x.name}`).join(', ')}</span>}{i.note && <span className="block pl-4 font-semibold">Obs.: {i.note}</span>}</span>)}</span>
      {o.note && <span className="mt-2 block rounded-lg bg-brand/25 p-2">{o.note}</span>}{o.total_cents != null && <span className="mt-2 block">{o.customer} · <b>{brl(o.total_cents)}</b> · {o.pay_method_label}</span>}{o.delivery?.courier && <span className="block">Entregador: {o.delivery.courier.name}</span>}</button>
      <Quick o={o} s={s} busy={busy} onAct={onAct} onOpen={onOpen} /></article>
  )
}

/** O próximo passo do pedido em um toque. */
function Quick({ o, s, busy, onAct, onOpen }: { o: StoreOrder; s: Managed; busy: boolean; onAct: (a: Act) => void; onOpen?: () => void }) {
  const [min, setMin] = useState(s.prep_max)
  const b = (l: string, path: string, body?: unknown) => <button type="button" disabled={busy} onClick={() => onAct({ id: o.id, path, body })} className="btn-primary btn-sm flex-1">{l}</button>
  if (o.can.accept) return <div className="mt-3 flex gap-2"><label className="flex items-center gap-1.5"><span className="sr-only">Minutos de preparo</span><input type="number" min={1} max={600} value={min} onChange={(e) => setMin(Number(e.target.value))} className="field min-h-10 w-20 px-2 py-1" />min</label>{b('Aceitar', 'aceitar', { prep_minutes: min })}</div>
  if (o.can.prepare) return <div className="mt-3 flex">{b('Começar preparo', 'preparar')}</div>
  if (o.can.ready) return <div className="mt-3 flex">{b(o.kind === 'pickup' ? 'Pronto para retirar' : 'Pedido pronto', 'pronto')}</div>
  if (onOpen && (o.can.assign || o.can.finish || o.can.refund || o.can.network)) return <div className="mt-3 flex"><button type="button" onClick={onOpen} className="btn-dark btn-sm flex-1">{o.can.finish ? 'Concluir com código' : o.can.assign || o.can.network ? 'Escolher entrega' : 'Responder reembolso'}</button></div>
  return null
}

function Detail({ s, id }: { s: Managed; id: number }) {
  const r = useQuery({ queryKey: ['order-detail', String(s.id), id], queryFn: () => api<{ data: StoreOrder }>(`${base(s.id)}/pedidos/${id}`), refetchInterval: 15_000 })
  const act = useAct(s)
  if (r.isLoading) return <Spinner />
  if (!r.data) return <ErrorNote error={r.error} />
  const o = r.data.data
  const a = o.address
  const run = (path: string, body?: unknown) => act.mutate({ id, path, body })
  return (
    <div className="space-y-5 text-sm" id="comanda">
      <div className="flex flex-wrap items-center justify-between gap-3"><div><b className="text-2xl">{o.code}</b><p className="text-muted">{when(o.created_at)}{o.expected_at && ` · previsão ${hour(o.expected_at)}`}</p></div><div className="flex items-center gap-2"><span className={`rounded-full px-3 py-1 font-bold ${tone(o.status)}`}>{o.status_label}</span><button type="button" onClick={() => window.print()} aria-label="Imprimir comanda" className="no-print grid size-11 place-items-center rounded-lg hover:bg-black/5"><Printer className="size-5" /></button></div></div>
      {o.close_reason && <p className="rounded-xl bg-mist p-3"><b>Motivo:</b> {o.close_reason}</p>}
      <div className="no-print"><Quick o={o} s={s} busy={act.isPending} onAct={act.mutate} /></div>
      <ul className="divide-y divide-line rounded-xl ring-1 ring-black/10">{(o.items_full ?? o.items).map((i, n) => <li key={n} className="flex justify-between gap-3 p-3"><span><b className="text-base">{i.qty}× {i.name}</b>{i.options?.map((x) => <span key={x.id} className="block pl-4">{x.group}: {x.qty > 1 && `${x.qty}× `}{x.name}</span>)}{i.note && <span className="block pl-4 font-bold">Obs.: {i.note}</span>}</span>{'total_cents' in i && <span className="shrink-0">{brl(i.total_cents as number)}</span>}</li>)}</ul>
      {o.note && <p className="rounded-xl bg-brand/25 p-3"><b>Recado:</b> {o.note}</p>}
      {o.total_cents != null && <div className="grid gap-4 sm:grid-cols-2">
        <section><h3 className="mb-1 font-extrabold">Cliente</h3><p>{o.customer}</p>{o.phone && <a href={`tel:+55${o.phone}`} className="inline-flex min-h-10 items-center gap-1.5 font-semibold underline"><Phone className="size-4" aria-hidden />{phone(o.phone)}</a>}{a && <p>{a.street}, {a.number}{a.complement && `, ${a.complement}`}<br />{a.neighborhood}, {a.city}/{a.uf}{a.reference && <><br />Referência: {a.reference}</>}{o.distance_m ? <><br />{km(o.distance_m / 1000)} da loja</> : null}</p>}{!a && o.kind === 'pickup' && <p>Retira na loja</p>}</section>
        <section><h3 className="mb-1 font-extrabold">Pagamento</h3><dl className="space-y-1"><Line l="Produtos" v={brl(o.subtotal_cents)} />{o.kind === 'delivery' && <Line l="Entrega" v={brl(o.delivery_cents)} />}{o.discounts?.map((d, n) => <Line key={n} l={d.label} v={`− ${brl(d.cents)}`} />)}<Line l="Total" v={brl(o.total_cents)} bold /></dl><p className="mt-1">{o.pay_method_label} · <b>{o.pay_status_label}</b>{!!o.change_for_cents && <><br />Levar troco para {brl(o.change_for_cents)}</>}</p></section></div>}
      {o.delivery && <p><b>Entrega:</b> {o.delivery.mode_label}{o.delivery.courier && ` · ${o.delivery.courier.name}, ${o.delivery.courier.vehicle}${o.delivery.courier.plate ? ` ${o.delivery.courier.plate}` : ''}`}{o.delivery.courier?.phone && ` · ${phone(o.delivery.courier.phone)}`}{o.delivery.operator && ` · ${o.delivery.operator}`}{o.delivery.tracking_url && <> · <a href={o.delivery.tracking_url} target="_blank" rel="noopener noreferrer" className="underline">rastreio</a></>}{o.delivery.mode === 'network' && o.delivery.status === 'searching' && ' · chamando entregadores'}</p>}
      <div className="no-print space-y-4">
        {(o.can.assign || o.can.network) && <Dispatch s={s} o={o} busy={act.isPending} onRun={run} />}
        {o.can.send && o.delivery?.mode !== 'network' && <button type="button" disabled={act.isPending} onClick={() => run('saiu')} className="btn-dark w-full">Saiu para entrega</button>}
        {o.can.finish && <Finish pickup={o.kind === 'pickup'} busy={act.isPending} onRun={run} />}
        {act.error && <ErrorNote error={act.error} />}
        {o.can.refund && <Fold title={o.status === 'refund_requested' ? 'Responder ao reembolso' : 'Devolver o valor'} open={o.status === 'refund_requested'}><ReasonForm label="Motivo" busy={act.isPending} buttons={[['Devolver pelo Mercado Pago', (reason) => run('reembolso', { accept: true, reason }), true], ...(o.status === 'refund_requested' && !o.close_reason ? [['Recusar', (reason: string) => run('reembolso', { accept: false, reason }), false] as Btn] : [])]} hint="A devolução sai da conta Mercado Pago da loja, no valor total." /></Fold>}
        {o.can.cancel && <Fold title="Cancelar pedido"><ReasonForm label="Motivo (o cliente vê)" busy={act.isPending} buttons={[['Cancelar pedido', (reason) => run('cancelar', { reason }), true]]} hint={o.pay_status === 'approved' ? 'O valor pago volta sozinho para o cliente.' : undefined} /></Fold>}
        {!!o.history?.length && <Fold title="Histórico"><ol className="space-y-1.5">{o.history.map((h, n) => <li key={n}><b>{h.status}</b> <span className="text-muted">{when(h.at)}{h.note && ` · ${h.note}`}</span></li>)}</ol></Fold>}
      </div>
    </div>
  )
}
const Line = ({ l, v, bold = false }: { l: string; v: string; bold?: boolean }) => <div className={`flex justify-between gap-3 ${bold ? 'text-base font-black' : ''}`}><dt>{l}</dt><dd>{v}</dd></div>
const Fold = ({ title, children, open = false }: { title: string; children: ReactNode; open?: boolean }) => <details open={open} className="rounded-xl ring-1 ring-black/10"><summary className="min-h-12 cursor-pointer px-4 py-3 font-bold">{title}</summary><div className="px-4 pb-4">{children}</div></details>

type Btn = [string, (reason: string) => void, boolean]
function ReasonForm({ label, busy, buttons, hint }: { label: string; busy: boolean; buttons: Btn[]; hint?: string }) {
  const [t, setT] = useState('')
  return <div className="space-y-3"><Field label={label} hint={hint}><input value={t} onChange={(e) => setT(e.target.value)} maxLength={200} className="field" /></Field><div className="flex flex-wrap gap-2">{buttons.map(([l, f, dark]) => <button key={l} type="button" disabled={busy || t.trim().length < 3} onClick={() => f(t.trim())} className={dark ? 'btn-dark btn-sm' : 'btn-line btn-sm'}>{l}</button>)}</div></div>
}

function Finish({ pickup, busy, onRun }: { pickup: boolean; busy: boolean; onRun: (p: string, b?: unknown) => void }) {
  const [code, setCode] = useState('')
  const [why, setWhy] = useState<string | null>(null)
  const submit = (e: FormEvent) => { e.preventDefault(); onRun('concluir', why === null ? { code } : { reason: why }) }
  return <form onSubmit={submit} className="rounded-xl bg-mist p-4">{why === null ? <Field label={`Código do cliente para concluir a ${pickup ? 'retirada' : 'entrega'}`}><input required inputMode="numeric" pattern="\d{4}" maxLength={4} autoComplete="off" value={code} onChange={(e) => setCode(e.target.value)} className="field max-w-40 text-center text-2xl font-black tracking-widest" /></Field> : <Field label="Por que concluir sem o código?" hint="Fica no histórico do pedido."><input required minLength={5} maxLength={200} value={why} onChange={(e) => setWhy(e.target.value)} className="field" /></Field>}
    <div className="mt-3 flex flex-wrap items-center gap-3"><button disabled={busy} className="btn-dark btn-sm">Concluir pedido</button><button type="button" onClick={() => setWhy(why === null ? '' : null)} className="min-h-10 font-semibold underline">{why === null ? 'Cliente sem o código' : 'Usar o código'}</button></div></form>
}

/** Quem leva: entregador da loja, rede do Delivery Food ou serviço de fora. */
function Dispatch({ s, o, busy, onRun }: { s: Managed; o: StoreOrder; busy: boolean; onRun: (p: string, b?: unknown) => void }) {
  const cat = useCatalog()
  const r = useQuery({ queryKey: ['couriers', String(s.id)], queryFn: () => api<{ data: StoreCouriers }>(`${base(s.id)}/entregadores`) })
  const [op, setOp] = useState('')
  const [link, setLink] = useState('')
  const own = r.data?.data.rows.filter((c) => c.status === 'active') ?? []
  return <section className="space-y-3 rounded-xl bg-mist p-4"><h3 className="font-extrabold">Quem vai entregar?</h3>
    {o.can.assign && (own.length ? <ul className="flex flex-wrap gap-2">{own.map((c) => <li key={c.id}><button type="button" disabled={busy || o.delivery?.courier?.id === c.courier_id} onClick={() => onRun('entregador', { courier_id: c.courier_id })} className="chip"><span className={`size-2.5 rounded-full ${c.online ? 'bg-ok' : 'bg-neutral-400'}`} aria-hidden />{c.name}{o.delivery?.courier?.id === c.courier_id ? ' (escolhido)' : c.online ? ' · disponível' : ''}</button></li>)}</ul> : <p>Nenhum entregador da loja ainda. Adicione na aba Entregadores.</p>)}
    {o.can.network && s.network_ready && <button type="button" disabled={busy} onClick={() => onRun('rede')} className="btn-line btn-sm mt-3">Chamar entregadores do Delivery Food</button>}
    {o.status === 'awaiting_courier' && <Fold title="Chamei outro serviço"><form onSubmit={(e) => { e.preventDefault(); onRun('entrega-externa', { operator: op, tracking_url: link || null }) }} className="space-y-3"><Field label="Nome do serviço"><input required maxLength={60} value={op} onChange={(e) => setOp(e.target.value)} className="field" /></Field><Field label="Link de rastreio (opcional)" hint={`Aceita ${cat?.tracking_hosts.join(', ')}.`}><input type="url" maxLength={400} value={link} onChange={(e) => setLink(e.target.value)} className="field" /></Field><button disabled={busy} className="btn-dark btn-sm">Registrar</button></form></Fold>}</section>
}

function History({ s, onOpen }: { s: Managed; onOpen: (id: number) => void }) {
  const [q, setQ] = useState('')
  const [term, setTerm] = useState('')
  const [page, setPage] = useState(1)
  const r = useQuery({ queryKey: ['orders-old', String(s.id), term, page], queryFn: () => api<Paged<StoreOrder>>(`${base(s.id)}/pedidos${qs({ filtro: 'historico', q: term, page })}`) })
  return <div><form onSubmit={(e) => { e.preventDefault(); setTerm(q); setPage(1) }} className="mb-3 flex max-w-md gap-2"><input value={q} onChange={(e) => setQ(e.target.value)} maxLength={20} placeholder="Código do pedido" aria-label="Código do pedido" className="field" /><button className="btn-dark">Buscar</button></form>
    {r.isLoading ? <Spinner /> : r.error ? <ErrorNote error={r.error} /> : !r.data!.data.length ? <Empty title="Nenhum pedido" /> : <ul className="surface divide-y divide-line">{r.data!.data.map((o) => <li key={o.id}><button type="button" onClick={() => onOpen(o.id)} className="flex w-full flex-wrap items-center gap-x-4 gap-y-1 p-4 text-left text-sm hover:bg-black/5"><b>{o.code}</b><span className={`rounded-full px-2.5 py-0.5 text-xs font-bold ${tone(o.status)}`}>{o.status_label}</span><span className="text-muted">{when(o.created_at)}</span><span className="ml-auto font-bold">{brl(o.total_cents)}</span></button></li>)}</ul>}<Pager meta={r.data?.meta} page={page} onPage={setPage} /></div>
}

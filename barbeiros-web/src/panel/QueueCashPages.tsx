import { useEffect, useMemo, useState } from 'react'
import { useSearchParams } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Ban, Minus, Plus, Trash2, UserPlus } from 'lucide-react'
import { api } from '@/services/api'
import { brl, money, ymd } from '@/services/format'
import type { Appointment } from '@/services/types'
import { Empty, ErrorNote, Spinner } from '@/components/Ui'
import { can, usePanel } from './PanelLayout'

interface Board { open: boolean; enabled: boolean; entries: { id: number; number: number; name: string; status: string; service: string | null; service_id: number | null; member_id: number | null; preferred_member_id: number | null; eta_min: number | null; since: string; has_account: boolean }[]; members: { id: number; name: string }[] }

export function QueuePage() {
  const o = usePanel()
  const qc = useQueryClient()
  const [name, setName] = useState('')
  const [service, setService] = useState('')
  const r = useQuery({ queryKey: ['bb-queue-board', o.shop.id], queryFn: () => api<{ data: Board }>(`/barbeiros/painel/${o.shop.id}/fila`), refetchInterval: 15_000 })
  const done = () => { void qc.invalidateQueries({ queryKey: ['bb-queue-board'] }); void qc.invalidateQueries({ queryKey: ['bb-panel'] }) }
  const toggle = useMutation({ mutationFn: (open: boolean) => api(`/barbeiros/painel/${o.shop.id}/fila/abrir`, { method: 'POST', body: { open } }), onSuccess: done })
  const add = useMutation({ mutationFn: () => api(`/barbeiros/painel/${o.shop.id}/fila`, { method: 'POST', body: { name, service_id: service || null } }), onSuccess: () => { setName(''); done() } })
  const act = useMutation({ mutationFn: ([id, a, m]: [number, string, number?]) => api(`/barbeiros/painel/${o.shop.id}/fila/${id}/${a}`, { method: 'POST', body: { member_id: m ?? null } }), onSuccess: done })
  if (r.isLoading) return <Spinner />
  if (r.error) return <ErrorNote error={r.error} />
  const b = r.data!.data
  if (!b.enabled) return <Empty title="Fila desligada">{can(o, 'shop.edit') ? 'Ligue a fila de quem chegou em Vitrine › Regras.' : 'Peça ao dono ou gerente para ligar a fila.'}</Empty>
  const waiting = b.entries.filter((e) => e.status === 'waiting')
  const active = b.entries.filter((e) => e.status !== 'waiting')
  const memberName = (id: number | null) => b.members.find((m) => m.id === id)?.name
  return (
    <div className="grid gap-6 lg:grid-cols-[1fr_22rem]">
      <div>
        <div className="mb-4 flex flex-wrap items-center gap-3">
          <h2 className="display text-3xl font-bold">Fila de hoje</h2>
          <button type="button" onClick={() => toggle.mutate(!b.open)} className={b.open ? 'btn-line btn-sm' : 'btn-brass btn-sm'} disabled={toggle.isPending}>{b.open ? 'Fechar a fila' : 'Abrir a fila'}</button>
          <span className={`kicker px-2 py-1 text-[10px] ${b.open ? 'bg-green-600 text-white' : 'bg-neutral-200'}`}>{b.open ? 'Aberta no site' : 'Fechada'}</span>
        </div>
        {active.length > 0 && <ul className="mb-4 space-y-2">{active.map((e) => (
          <li key={e.id} className="flex flex-wrap items-center gap-3 bg-ink p-4 text-cream">
            <span className="display text-4xl font-bold text-brand">{String(e.number).padStart(2, '0')}</span>
            <div className="min-w-0 flex-1"><p className="font-semibold">{e.name}</p><p className="text-xs text-cream/70">{e.status === 'called' ? 'Chamado' : 'Em atendimento'}{memberName(e.member_id) && ` · ${memberName(e.member_id)}`}{e.service && ` · ${e.service}`}</p></div>
            {e.status === 'called' && <button type="button" className="btn-brass btn-sm" onClick={() => act.mutate([e.id, 'start'])}>Começar</button>}
            {e.status === 'in_service' && <a href={`/painel/${o.shop.id}/caixa?fila=${e.id}`} className="btn-brass btn-sm">Concluir no caixa</a>}
            {e.status === 'in_service' && <button type="button" className="btn-line btn-sm text-cream" onClick={() => act.mutate([e.id, 'finish'])}>Só concluir</button>}
            {e.status === 'called' && <button type="button" className="text-xs text-cream/60 underline" onClick={() => act.mutate([e.id, 'left'])}>Não apareceu</button>}
          </li>))}</ul>}
        {waiting.length ? <ul className="card divide-y divide-line">{waiting.map((e, i) => (
          <li key={e.id} className="flex flex-wrap items-center gap-3 p-4">
            <span className="display w-12 text-3xl font-bold">{String(e.number).padStart(2, '0')}</span>
            <div className="min-w-0 flex-1"><p className="font-semibold">{e.name}{e.has_account && <span className="ml-2 text-xs font-normal text-neutral-500">pelo site</span>}</p>
              <p className="text-xs text-neutral-500">chegou {e.since}{e.service && ` · ${e.service}`}{e.preferred_member_id && ` · quer ${memberName(e.preferred_member_id)}`}{e.eta_min != null && ` · ~${e.eta_min} min`}</p></div>
            {i === 0 || e.preferred_member_id ? <button type="button" className="btn-ink btn-sm" onClick={() => act.mutate([e.id, 'call', e.preferred_member_id ?? undefined])}>Chamar</button>
              : <button type="button" className="btn-line btn-sm" onClick={() => act.mutate([e.id, 'call'])}>Chamar</button>}
            <button type="button" className="p-1 text-neutral-400 hover:text-alert" aria-label="Desistiu" onClick={() => act.mutate([e.id, 'left'])}><Ban className="h-4 w-4" /></button>
          </li>))}</ul> : <p className="card p-6 text-sm text-neutral-500">Ninguém esperando.</p>}
        {act.error && <div className="mt-3"><ErrorNote error={act.error} /></div>}
      </div>
      <aside className="card h-fit p-5">
        <p className="display flex items-center gap-2 text-lg font-semibold"><UserPlus className="h-4 w-4" />Chegou alguém</p>
        <form className="mt-3 space-y-2" onSubmit={(e) => { e.preventDefault(); if (name.trim()) add.mutate() }}>
          <input value={name} onChange={(e) => setName(e.target.value)} placeholder="Nome" maxLength={60} className="field" aria-label="Nome" />
          <select value={service} onChange={(e) => setService(e.target.value)} className="field" aria-label="Serviço"><option value="">Serviço (opcional)</option>{o.shop.services.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</select>
          {add.error && <ErrorNote error={add.error} />}
          <button type="submit" className="btn-brass w-full" disabled={!name.trim() || add.isPending || !b.open}>Colocar na fila</button>
          {!b.open && <p className="text-xs text-neutral-500">Abra a fila para colocar pessoas.</p>}
        </form>
      </aside>
    </div>
  )
}

interface CashDay {
  date: string; sales: { id: number; code: string; at: string; method: string; method_label: string; customer: string | null; total_cents: number; discount_cents: number; prepaid_cents: number; cancelled: boolean; cancel_reason: string | null; items: { name: string; qty: number; total_cents: number; member_id: number | null; commission_cents: number }[] }[]
  by_method: Record<string, number> | null; total_cents: number | null; expected_cash_cents: number | null; count: number; closing: { counted_cash_cents: number; difference_cents: number } | null; can_manage: boolean
  catalog: { services: { id: number; name: string; price_cents: number }[]; products: { id: number; name: string; price_cents: number; stock: number | null }[]; members: { id: number; display_name: string }[] }
  open_appointments: Appointment[]
}
interface Line { key: string; kind: 'service' | 'product'; service_id?: number; product_id?: number; name: string; unit_cents: number; qty: number; member_id: number | null }

export function CashPage() {
  const o = usePanel()
  const qc = useQueryClient()
  const [sp] = useSearchParams()
  const [date, setDate] = useState(ymd(new Date()))
  const r = useQuery({ queryKey: ['bb-cash', o.shop.id, date], queryFn: () => api<{ data: CashDay }>(`/barbeiros/painel/${o.shop.id}/caixa?date=${date}`) })
  const d = r.data?.data
  const [lines, setLines] = useState<Line[]>([])
  const [method, setMethod] = useState('pix')
  const [discount, setDiscount] = useState('')
  const [coupon, setCoupon] = useState('')
  const [customer, setCustomer] = useState('')
  const [apId, setApId] = useState<number | null>(null)
  const [queueId] = useState<number | null>(sp.get('fila') ? Number(sp.get('fila')) : null)
  const [counted, setCounted] = useState('')
  const me = o.me.member_id
  const fromAp = (a: Appointment) => {
    setApId(a.id); setCustomer(a.customer ?? '')
    setLines(a.services.map((s, i) => ({ key: `ap${a.id}-${i}`, kind: 'service', service_id: d?.catalog.services.find((c) => c.name === s.name)?.id, name: s.name, unit_cents: s.price_cents, qty: 1, member_id: a.member_id })))
  }
  useEffect(() => {
    const want = sp.get('atendimento')
    if (want && d && apId === null) { const a = d.open_appointments.find((x) => x.id === Number(want)); if (a) fromAp(a) }
  }, [d]) // eslint-disable-line react-hooks/exhaustive-deps
  const subtotal = lines.reduce((a, l) => a + l.unit_cents * l.qty, 0)
  const disc = money(discount)
  const ap = d?.open_appointments.find((a) => a.id === apId)
  const sell = useMutation({ mutationFn: () => api(`/barbeiros/painel/${o.shop.id}/caixa/vendas`, { method: 'POST', body: {
    items: lines.map((l) => ({ kind: l.kind, service_id: l.service_id, product_id: l.product_id, name: l.name, unit_cents: l.unit_cents, qty: l.qty, member_id: l.member_id })),
    method, discount_cents: disc || null, coupon: coupon || null, appointment_id: apId, queue_entry_id: queueId, customer_name: customer || null } }),
    onSuccess: () => { setLines([]); setDiscount(''); setCoupon(''); setCustomer(''); setApId(null); void qc.invalidateQueries({ queryKey: ['bb-cash'] }); void qc.invalidateQueries({ queryKey: ['bb-panel'] }) } })
  const cancel = useMutation({ mutationFn: ([id, reason]: [number, string]) => api(`/barbeiros/painel/${o.shop.id}/caixa/vendas/${id}/cancelar`, { method: 'POST', body: { reason } }), onSuccess: () => qc.invalidateQueries({ queryKey: ['bb-cash'] }) })
  const close = useMutation({ mutationFn: () => api(`/barbeiros/painel/${o.shop.id}/caixa/fechar`, { method: 'POST', body: { date, counted_cash_cents: money(counted) } }), onSuccess: () => qc.invalidateQueries({ queryKey: ['bb-cash'] }) })
  const add = (l: Omit<Line, 'key' | 'qty' | 'member_id'>) => setLines([...lines, { ...l, key: Math.random().toString(36).slice(2), qty: 1, member_id: o.me.role === 'barber' ? me : (lines.at(-1)?.member_id ?? me) }])
  const names = useMemo(() => Object.fromEntries((d?.catalog.members ?? []).map((m) => [m.id, m.display_name])), [d])
  if (r.isLoading) return <Spinner />
  if (r.error) return <ErrorNote error={r.error} />
  const today = date === ymd(new Date())
  return (
    <div className="grid gap-6 lg:grid-cols-[1.1fr_1fr]">
      <section className="card p-5">
        <h2 className="display text-2xl font-bold">Nova venda</h2>
        {d!.open_appointments.length > 0 && today && (
          <div className="mt-3"><p className="kicker text-neutral-500">Atendimentos de hoje ainda sem caixa</p>
            <div className="mt-2 flex flex-wrap gap-1.5">{d!.open_appointments.map((a) => <button key={a.id} type="button" onClick={() => fromAp(a)} className={`chip normal-case ${apId === a.id ? 'chip-on' : ''}`}>{a.start.slice(11)} {a.customer}</button>)}</div></div>)}
        <div className="mt-4"><p className="kicker text-neutral-500">Serviços</p><div className="mt-2 flex flex-wrap gap-1.5">{d!.catalog.services.map((s) => <button key={s.id} type="button" onClick={() => add({ kind: 'service', service_id: s.id, name: s.name, unit_cents: s.price_cents })} className="chip normal-case"><Plus className="h-3 w-3" />{s.name} · {brl(s.price_cents)}</button>)}</div></div>
        {d!.catalog.products.length > 0 && <div className="mt-3"><p className="kicker text-neutral-500">Produtos do balcão</p><div className="mt-2 flex flex-wrap gap-1.5">{d!.catalog.products.map((p) => <button key={p.id} type="button" disabled={p.stock !== null && p.stock <= 0} onClick={() => add({ kind: 'product', product_id: p.id, name: p.name, unit_cents: p.price_cents })} className="chip normal-case"><Plus className="h-3 w-3" />{p.name} · {brl(p.price_cents)}{p.stock !== null && ` (${p.stock})`}</button>)}</div></div>}
        <ul className="mt-4 divide-y divide-line border-y border-line">{lines.map((l, i) => (
          <li key={l.key} className="flex flex-wrap items-center gap-2 py-2 text-sm">
            <span className="min-w-0 flex-1 font-semibold">{l.name}</span>
            <select value={l.member_id ?? ''} onChange={(e) => setLines(lines.map((x, j) => j === i ? { ...x, member_id: e.target.value ? Number(e.target.value) : null } : x))} className="field w-auto py-1 text-xs" aria-label="Barbeiro" disabled={o.me.role === 'barber'}>
              <option value="">Sem barbeiro</option>{d!.catalog.members.map((m) => <option key={m.id} value={m.id}>{m.display_name}</option>)}</select>
            <span className="flex items-center"><button type="button" className="p-1" aria-label="Menos" onClick={() => setLines(lines.map((x, j) => j === i ? { ...x, qty: Math.max(1, x.qty - 1) } : x))}><Minus className="h-3 w-3" /></button><span className="w-5 text-center">{l.qty}</span>
              <button type="button" className="p-1" aria-label="Mais" onClick={() => setLines(lines.map((x, j) => j === i ? { ...x, qty: Math.min(50, x.qty + 1) } : x))}><Plus className="h-3 w-3" /></button></span>
            <span className="w-20 text-right tabular-nums">{brl(l.unit_cents * l.qty)}</span>
            <button type="button" className="p-1 text-neutral-400 hover:text-alert" aria-label="Tirar" onClick={() => setLines(lines.filter((_, j) => j !== i))}><Trash2 className="h-3.5 w-3.5" /></button>
          </li>))}
          {!lines.length && <li className="py-4 text-center text-sm text-neutral-500">Toque nos serviços e produtos acima.</li>}</ul>
        <div className="mt-4 grid gap-2 sm:grid-cols-3">
          <label className="text-xs font-semibold">Cliente<input value={customer} onChange={(e) => setCustomer(e.target.value)} maxLength={80} className="field mt-1" /></label>
          <label className="text-xs font-semibold">Desconto (R$)<input value={discount} onChange={(e) => setDiscount(e.target.value)} inputMode="decimal" placeholder="0,00" className="field mt-1" /></label>
          <label className="text-xs font-semibold">Cupom<input value={coupon} onChange={(e) => setCoupon(e.target.value.toUpperCase())} maxLength={20} className="field mt-1 uppercase" /></label>
        </div>
        <div className="mt-3 flex flex-wrap gap-1.5">{Object.entries(o.methods).filter(([k]) => k !== 'online').map(([k, l]) => <button key={k} type="button" onClick={() => setMethod(k)} className={`chip ${method === k ? 'chip-on' : ''}`}>{l}</button>)}</div>
        <div className="mt-4 flex items-end justify-between bg-ink p-4 text-cream">
          <div className="text-sm">{disc > 0 && <p className="text-cream/70">Subtotal {brl(subtotal)} · desconto {brl(disc)}</p>}{ap && ap.discount_cents > 0 && <p className="text-cream/70">Cupom do agendamento: −{brl(ap.discount_cents)}</p>}{ap && ap.paid_cents > 0 && <p className="text-brand">Sinal já pago online: {brl(ap.paid_cents)} (falta {brl(Math.max(0, subtotal - disc - ap.discount_cents - ap.paid_cents))})</p>}<p className="kicker text-cream/60">Total</p></div>
          <p className="display text-4xl font-bold">{brl(Math.max(0, subtotal - disc - (ap?.discount_cents ?? 0)))}</p>
        </div>
        {sell.error && <div className="mt-3"><ErrorNote error={sell.error} /></div>}
        <button type="button" className="btn-brass mt-3 w-full" disabled={!lines.length || sell.isPending} onClick={() => sell.mutate()}>Registrar venda</button>
        <p className="mt-2 text-xs text-neutral-500">Registro gerencial do caixa, sem valor fiscal.</p>
      </section>

      <section>
        <div className="flex items-center gap-2"><h2 className="display text-2xl font-bold">Vendas</h2><input type="date" value={date} onChange={(e) => e.target.value && setDate(e.target.value)} className="field ml-auto w-auto py-1.5" aria-label="Dia" /></div>
        {d!.can_manage && d!.by_method && (
          <div className="mt-3 grid grid-cols-2 gap-px bg-line sm:grid-cols-3">
            <div className="bg-ink p-4 text-cream"><p className="kicker text-cream/60">Total do dia</p><p className="display text-3xl font-bold">{brl(d!.total_cents)}</p><p className="text-xs text-cream/60">{d!.count} vendas</p></div>
            {Object.entries(d!.by_method).map(([k, v]) => <div key={k} className="bg-white p-4"><p className="kicker text-neutral-500">{o.methods[k] ?? k}</p><p className="display text-2xl font-semibold">{brl(v)}</p></div>)}
          </div>)}
        <ul className="mt-3 space-y-2">{d!.sales.map((s) => (
          <li key={s.id} className={`card p-3 text-sm ${s.cancelled ? 'opacity-50' : ''}`}>
            <div className="flex items-center gap-2"><b className="tabular-nums">{s.at}</b><span>{s.customer ?? 'Cliente'}</span><span className="text-xs text-neutral-500">{s.method_label}</span><b className="ml-auto">{brl(s.total_cents)}</b></div>
            <p className="text-xs text-neutral-600">{s.items.map((i) => `${i.qty > 1 ? `${i.qty}× ` : ''}${i.name}${i.member_id ? ` (${names[i.member_id]})` : ''}`).join(' · ')}</p>
            {s.cancelled ? <p className="text-xs text-alert">Cancelada: {s.cancel_reason}</p> : d!.can_manage && !d!.closing && <button type="button" className="mt-1 text-xs text-neutral-500 underline" onClick={() => { const why = prompt('Motivo do cancelamento:'); if (why) cancel.mutate([s.id, why]) }}>Cancelar venda</button>}
          </li>))}
          {!d!.sales.length && <li className="card p-4 text-sm text-neutral-500">Nenhuma venda neste dia.</li>}</ul>
        {cancel.error && <div className="mt-2"><ErrorNote error={cancel.error} /></div>}
        {d!.can_manage && (d!.closing ? (
          <p className="mt-4 border-l-4 border-green-600 bg-white p-4 text-sm">Caixa fechado. Dinheiro contado {brl(d!.closing.counted_cash_cents)} · diferença <b className={d!.closing.difference_cents ? 'text-alert' : ''}>{brl(d!.closing.difference_cents)}</b>.</p>
        ) : (
          <form className="card mt-4 flex flex-wrap items-end gap-2 p-4" onSubmit={(e) => { e.preventDefault(); close.mutate() }}>
            <label className="flex-1 text-xs font-semibold">Dinheiro na gaveta (esperado {brl(d!.expected_cash_cents)})<input value={counted} onChange={(e) => setCounted(e.target.value)} inputMode="decimal" placeholder="0,00" className="field mt-1" /></label>
            <button type="submit" className="btn-ink btn-sm" disabled={!counted || close.isPending}>Fechar o caixa</button>
            {close.error && <div className="w-full"><ErrorNote error={close.error} /></div>}
          </form>))}
        <Commissions />
      </section>
    </div>
  )
}

function Commissions() {
  const o = usePanel()
  const first = ymd(new Date(new Date().getFullYear(), new Date().getMonth(), 1))
  const [from, setFrom] = useState(first)
  const [to, setTo] = useState(ymd(new Date()))
  const r = useQuery({ queryKey: ['bb-comm', o.shop.id, from, to], queryFn: () => api<{ data: { member_id: number; name: string; services: number; products: number; net_cents: number; commission_cents: number }[] }>(`/barbeiros/painel/${o.shop.id}/comissoes?from=${from}&to=${to}`) })
  return (
    <div className="card mt-6 p-4">
      <div className="flex flex-wrap items-center gap-2"><h3 className="display text-xl font-semibold">Comissões</h3>
        <input type="date" value={from} onChange={(e) => setFrom(e.target.value)} className="field ml-auto w-auto py-1 text-xs" aria-label="De" /><input type="date" value={to} onChange={(e) => setTo(e.target.value)} className="field w-auto py-1 text-xs" aria-label="Até" /></div>
      {r.error ? <ErrorNote error={r.error} /> : (
        <table className="mt-3 w-full text-sm"><thead><tr className="kicker text-left text-[10px] text-neutral-500"><th className="py-1">Barbeiro</th><th className="text-right">Serv.</th><th className="text-right">Prod.</th><th className="text-right">Vendido</th><th className="text-right">Comissão</th></tr></thead>
          <tbody>{r.data?.data.map((c) => <tr key={c.member_id} className="border-t border-line"><td className="py-1.5 font-semibold">{c.name}</td><td className="text-right">{c.services}</td><td className="text-right">{c.products}</td><td className="text-right tabular-nums">{brl(c.net_cents)}</td><td className="text-right font-semibold tabular-nums">{brl(c.commission_cents)}</td></tr>)}</tbody></table>)}
      {r.data && !r.data.data.length && <p className="mt-2 text-sm text-neutral-500">Sem vendas com barbeiro no período.</p>}
      <p className="mt-2 text-xs text-neutral-500">Comissão sobre o valor com desconto, pelo percentual de cada barbeiro (ou do serviço). Vendas canceladas não contam.</p>
    </div>
  )
}

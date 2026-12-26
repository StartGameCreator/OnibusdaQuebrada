import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Check, ExternalLink, Eye, EyeOff, Pencil, Plus, Trash2 } from 'lucide-react'
import { API_URL, api } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { ErrorState, Loading } from '@/components/States'
import { box, brl, btn, danger, day, Field, input, plain, primary, ReasonButton, when } from '@/modules/admin/botecos'
import { A, hot, line, None, Pick, Search, ShopLink, SITE, soft, tag, useAct, useList, type Overview, type Shop } from './shared'
import { Balance } from './Commercial'

interface Row { id: number; slug: string; name: string; category: { name: string } | null; neighborhood: string | null; city: string | null; uf: string | null; status: string; status_label: string; paused: boolean; owner: string | null; submitted_at: string | null; plan: string | null; sold_count: number; featured_until: string | null; needs_license: boolean }

export function Stores({ d }: { d: Overview }) {
  const [status, setStatus] = useState(''); const [q, setQ] = useState(''); const [open, setOpen] = useState<number | null>(null)
  const [make, setMake] = useState<{ name: string; owner_email: string } | null>(null)
  const r = useList<Row>('lojas', { status, q })
  const edit = d.perms.includes('stores')
  const m = useAct()
  const decide = (id: number, decision: string, note: string | null = null) => m.mutate({ path: `lojas/${id}/decidir`, body: { decision, note } })
  return (
    <div className={box}>
      <div className="mb-3 flex flex-wrap gap-2"><Search value={q} onChange={setQ} label="Buscar por nome ou bairro" /><Pick value={status} onChange={setStatus} options={d.lists.store_status} all="Todas as situações" label="Situação" />{edit && <button onClick={() => setMake(make ? null : { name: '', owner_email: '' })} aria-expanded={!!make} className={`${primary} ml-auto`}><Plus size={14} /> Cadastrar loja</button>}</div>
      {make && <form onSubmit={(e) => { e.preventDefault(); m.mutate({ path: 'lojas', body: make }, { onSuccess: () => setMake(null) }) }} className="mb-3 flex flex-wrap items-end gap-2 rounded-lg bg-neutral-50 p-3 dark:bg-neutral-950"><Field label="Nome da loja"><input required minLength={2} maxLength={120} value={make.name} onChange={(e) => setMake({ ...make, name: e.target.value })} className={input} /></Field><Field label="E-mail do responsável"><input required type="email" maxLength={190} value={make.owner_email} onChange={(e) => setMake({ ...make, owner_email: e.target.value })} className={input} /></Field><button disabled={m.isPending} className={primary}>Criar rascunho</button><p className={`w-full ${soft}`}>O responsável precisa já ter entrado uma vez na Daquebrada com este e-mail.</p></form>}
      {m.error && <ErrorState error={m.error} />}
      {r.isLoading ? <Loading /> : r.error ? <ErrorState error={r.error} /> : !r.rows.length ? <None>Nenhuma loja.</None> : <ul className={line}>{r.rows.map((s) => (
        <li key={s.id} className="py-3 text-sm"><div className="flex flex-wrap items-center gap-2">
          <div className="min-w-0 flex-1"><p className="font-semibold">{s.name} <span className={`ml-1 ${['pending', 'reviewing'].includes(s.status) ? hot : tag}`}>{s.status_label}{s.paused && ', pausada'}</span>{s.needs_license && <span className={`ml-1 ${hot}`}>Falta conferir a licença</span>}</p><p className={soft}>{[s.category?.name, s.neighborhood, s.city && `${s.city}/${s.uf}`, s.owner && `conta de ${s.owner}`, s.plan && `plano ${s.plan}`, `${s.sold_count} pedidos`, s.featured_until && `destaque até ${day(s.featured_until)}`].filter(Boolean).join(' · ')}</p></div>
          {s.status === 'approved' && <a href={`${SITE}/loja/${s.slug}`} target="_blank" rel="noopener" className={plain}><ExternalLink size={14} /> Página</a>}
          <button onClick={() => setOpen(open === s.id ? null : s.id)} aria-expanded={open === s.id} className={plain}>{open === s.id ? 'Fechar' : 'Abrir'}</button>
          {edit && s.status === 'pending' && <button disabled={m.isPending} onClick={() => decide(s.id, 'review')} className={plain}>Pôr em análise</button>}
          {edit && ['pending', 'reviewing', 'rejected', 'suspended'].includes(s.status) && <button disabled={m.isPending} onClick={() => decide(s.id, 'approve')} className={`${btn} bg-green-700 text-white`}><Check size={14} /> {s.status === 'suspended' ? 'Liberar' : 'Aprovar'}</button>}
          {edit && ['pending', 'reviewing'].includes(s.status) && <ReasonButton label="Pedir ajuste" hint="O que precisa mudar? O lojista lê este texto." busy={m.isPending} onSend={(n) => decide(s.id, 'reject', n)} />}
          {edit && s.status === 'approved' && <ReasonButton label="Suspender" hint="Motivo da suspensão. O lojista lê este texto." busy={m.isPending} onSend={(n) => decide(s.id, 'suspend', n)} />}</div>
          {open === s.id && <div className="mt-3 space-y-3 rounded-lg bg-neutral-50 p-3 dark:bg-neutral-950">{edit && <StoreDetail id={s.id} act={m} onDeleted={() => setOpen(null)} />}{d.perms.includes('marketing') && <Feature s={s} />}{d.perms.includes('commercial') && <Balance id={s.id} />}</div>}</li>
      ))}</ul>}{r.pager}
    </div>
  )
}

interface Full { id: number; name: string; legal_name: string | null; responsible_name: string | null; document: string | null; email: string | null; phone: string | null; whatsapp: string | null; about: string | null; address: string | null; address_number: string | null; complement: string | null; neighborhood: string | null; zip: string | null; city: string | null; lat: number | null; lng: number | null; review_note: string | null; missing: string[]; needs_license: boolean; license_note: string | null; owner: { name: string; email: string } | null; categories: string[]; products: number; mp_ready: boolean; panel_url: string; twins: { id: number; name: string; status: string }[] }
function StoreDetail({ id, act, onDeleted }: { id: number; act: ReturnType<typeof useAct>; onDeleted: () => void }) {
  const r = useQuery({ queryKey: ['dl-admin', 'loja', id], queryFn: () => api<{ data: Full }>(`${A}/lojas/${id}`) })
  if (r.isLoading) return <Loading />
  if (r.error) return <ErrorState error={r.error} />
  const s = r.data!.data
  const rows: [string, string | null | undefined][] = [['Conta', s.owner && `${s.owner.name}, ${s.owner.email}`], ['Responsável', s.responsible_name], ['Razão social', s.legal_name], ['CPF ou CNPJ', s.document], ['E-mail', s.email], ['Telefone', s.phone], ['WhatsApp', s.whatsapp], ['Endereço', [s.address, s.address_number, s.complement, s.neighborhood, s.city, s.zip].filter(Boolean).join(', ')], ['Categorias', s.categories.join(', ')], ['Cardápio', `${s.products} produtos`], ['Mercado Pago', s.mp_ready ? 'conta conectada' : 'não conectado'], ['Licença', s.license_note], ['Descrição', s.about]]
  return <div className="space-y-3">{s.missing.length > 0 && <p className="text-xs text-red-700 dark:text-red-300">Falta: {s.missing.join(', ')}</p>}{s.twins.length > 0 && <p className="rounded bg-yellow-100 p-2 text-xs text-black">Mesmo CPF ou CNPJ de: {s.twins.map((x) => x.name).join(', ')}.</p>}
    <dl className="grid gap-x-4 gap-y-1 text-sm sm:grid-cols-2">{rows.filter(([, v]) => v).map(([k, v]) => <div key={k} className="min-w-0 break-words"><dt className="inline font-semibold">{k}: </dt><dd className="inline whitespace-pre-line">{v}</dd></div>)}</dl>
    <div className="flex flex-wrap items-center gap-2"><a className={plain} target="_blank" rel="noopener" href={s.panel_url}><Pencil size={14} /> Abrir o painel da loja</a>{s.lat != null && <a className={plain} target="_blank" rel="noopener" href={`https://www.openstreetmap.org/?mlat=${s.lat}&mlon=${s.lng}#map=18/${s.lat}/${s.lng}`}><ExternalLink size={14} /> Conferir no mapa</a>}
      {s.needs_license && <ReasonButton className={primary} label="Registrar licença conferida" hint="Número da licença e do responsável técnico" busy={act.isPending} onSend={(note) => act.mutate({ path: `lojas/${id}/licenca`, body: { ok: true, note } })} />}
      {!s.needs_license && s.license_note && <ReasonButton label="Licença não vale mais" hint="Motivo" busy={act.isPending} onSend={(note) => act.mutate({ path: `lojas/${id}/licenca`, body: { ok: false, note } })} />}
      <button disabled={act.isPending} onClick={() => window.confirm(`Apagar ${s.name}? A página sai do ar.`) && act.mutate({ path: `lojas/${id}`, method: 'DELETE' }, { onSuccess: onDeleted })} className={danger}><Trash2 size={14} /> Apagar loja</button></div></div>
}
function Feature({ s }: { s: Row }) {
  const [until, setUntil] = useState(s.featured_until ?? ''); const m = useAct()
  return <form onSubmit={(e) => { e.preventDefault(); m.mutate({ path: `lojas/${s.id}/destaque`, body: { until: until || null } }) }} className="flex flex-wrap items-end gap-2 border-t border-black/5 pt-3 dark:border-white/10"><Field label="Destaque patrocinado até"><input type="date" value={until} onChange={(e) => setUntil(e.target.value)} className={input} /></Field><button disabled={m.isPending} className={primary}>Salvar destaque</button><p className={`w-full ${soft}`}>Ligue só depois de receber: nada é cobrado por aqui. No site aparece com o selo Patrocinado.</p>{m.error && <ErrorState error={m.error} />}{m.isSuccess && <p role="status" className="text-xs">Salvo.</p>}</form>
}

async function openDoc(id: number) {
  const tab = window.open('', '_blank')
  const res = await fetch(`${API_URL}${A}/documentos/${id}`, { headers: { Authorization: `Bearer ${useAuthStore.getState().token}` } })
  if (!res.ok) { tab?.close(); throw new Error('Não foi possível abrir o documento.') }
  const url = URL.createObjectURL(await res.blob())
  if (tab) tab.location.href = url
  setTimeout(() => URL.revokeObjectURL(url), 60_000)
}

interface CourierRow { id: number; name: string; city: string | null; vehicle: string; plate: string | null; network: boolean; status: string; status_label: string; review_note: string | null; online: boolean; rating: number | null; done_count: number; docs: { id: number; label: string }[] }
export function Couriers({ d }: { d: Overview }) {
  const [status, setStatus] = useState(''); const [q, setQ] = useState(''); const [open, setOpen] = useState<number | null>(null); const [err, setErr] = useState<Error | null>(null)
  const r = useList<CourierRow>('entregadores', { status, q }); const m = useAct()
  const decide = (id: number, decision: string, note: string | null = null) => m.mutate({ path: `entregadores/${id}/decidir`, body: { decision, note } })
  return <div className={box}><div className="mb-3 flex flex-wrap gap-2"><Search value={q} onChange={setQ} label="Nome" /><Pick value={status} onChange={setStatus} options={d.lists.courier_status} all="Todas as situações" label="Situação" /></div>{(err ?? m.error) && <ErrorState error={err ?? m.error} />}
    {r.isLoading ? <Loading /> : r.error ? <ErrorState error={r.error} /> : !r.rows.length ? <None>Nenhum entregador.</None> : <ul className={line}>{r.rows.map((c) => <li key={c.id} className="py-3 text-sm"><div className="flex flex-wrap items-center gap-2"><div className="min-w-0 flex-1"><p className="font-semibold">{c.name} <span className={c.status === 'pending' ? hot : tag}>{c.status_label}</span>{c.online && <span className="ml-1 rounded bg-green-700 px-1.5 py-0.5 text-[11px] font-bold text-white">Disponível</span>}</p><p className={soft}>{[c.vehicle, c.plate, c.city, c.network ? 'entrega para qualquer loja' : 'só lojas que adicionaram', `${c.done_count} entregas`, c.rating && `nota ${c.rating.toLocaleString('pt-BR')}`].filter(Boolean).join(' · ')}</p>{c.review_note && <p className={soft}>{c.review_note}</p>}</div>
      {c.docs.map((x) => <button key={x.id} onClick={() => { setErr(null); openDoc(x.id).catch(setErr) }} className={plain}><Eye size={14} /> {x.label}</button>)}<button onClick={() => setOpen(open === c.id ? null : c.id)} aria-expanded={open === c.id} className={plain}>Contato</button>
      {c.status === 'pending' && <><button disabled={m.isPending} onClick={() => decide(c.id, 'approve')} className={`${btn} bg-green-700 text-white`}><Check size={14} /> Aprovar</button><ReasonButton label="Pedir ajuste" hint="O que precisa mudar? O entregador lê este texto." busy={m.isPending} onSend={(n) => decide(c.id, 'reject', n)} /></>}
      {c.status === 'approved' && <ReasonButton label="Bloquear" hint="Motivo do bloqueio" busy={m.isPending} onSend={(n) => decide(c.id, 'block', n)} />}{c.status === 'blocked' && <button disabled={m.isPending} onClick={() => decide(c.id, 'unblock')} className={plain}>Desbloquear</button>}</div>{open === c.id && <CourierContact id={c.id} />}</li>)}</ul>}{r.pager}<p className={`mt-3 ${soft}`}>Abrir documento e contato fica registrado na auditoria. As fotos são apagadas depois da decisão.</p></div>
}
function CourierContact({ id }: { id: number }) {
  const r = useQuery({ queryKey: ['dl-admin', 'entregador', id], queryFn: () => api<{ data: { cpf: string; phone: string; email: string | null; vehicle_model: string | null } }>(`${A}/entregadores/${id}`), staleTime: 60_000 })
  if (!r.data) return r.error ? <ErrorState error={r.error} /> : <Loading />
  const c = r.data.data
  return <p className="mt-2 rounded-lg bg-neutral-50 p-3 dark:bg-neutral-950">CPF {c.cpf} · {c.phone}{c.email && ` · ${c.email}`}{c.vehicle_model && ` · ${c.vehicle_model}`}</p>
}

interface OrderRow { id: number; code: string; store: Shop | null; status: string; status_label: string; kind: string; mode: string | null; pay_method_label: string; pay_status_label: string; total_cents: number; commission_cents: number; neighborhood: string | null; created_at: string; close_reason: string | null }
interface OrderFull extends OrderRow { subtotal_cents: number; delivery_cents: number; discounts: { label: string; cents: number }[] | null; items: { name: string; qty: number; total_cents: number }[]; courier: string | null; courier_pay_cents: number | null; payments: { id: number; status_label: string; amount_cents: number; mp_payment_id: string | null; last_error: string | null }[]; can_cancel: boolean; history: { status: string; actor: string; by: string | null; note: string | null; at: string }[] }
const ACTOR: Record<string, string> = { customer: 'cliente', store: 'loja', courier: 'entregador', staff: 'equipe', system: 'sistema' }
export function Orders({ d }: { d: Overview }) {
  const [status, setStatus] = useState(''); const [q, setQ] = useState(''); const [open, setOpen] = useState<number | null>(null)
  const r = useList<OrderRow>('pedidos', { status, q })
  return <div className={box}><div className="mb-3 flex flex-wrap gap-2"><Search value={q} onChange={setQ} label="Código ou loja" /><Pick value={status} onChange={setStatus} options={d.lists.order_status} all="Todas as situações" label="Situação" /></div>
    {r.isLoading ? <Loading /> : r.error ? <ErrorState error={r.error} /> : !r.rows.length ? <None>Nenhum pedido.</None> : <ul className={line}>{r.rows.map((o) => <li key={o.id} className="py-2 text-sm"><button onClick={() => setOpen(open === o.id ? null : o.id)} aria-expanded={open === o.id} className="flex w-full flex-wrap items-center gap-x-3 gap-y-1 text-left"><b>{o.code}</b><span className="min-w-0 flex-1">{o.store?.name ?? 'Loja apagada'}<span className={`block ${soft}`}>{[when(o.created_at), o.kind === 'pickup' ? 'retirada' : o.neighborhood, o.pay_method_label, o.pay_status_label].filter(Boolean).join(' · ')}</span></span><span className={o.status === 'refund_requested' ? hot : tag}>{o.status_label}</span><b className="tabular-nums">{brl(o.total_cents)}</b></button>{open === o.id && <OrderDetail id={o.id} />}</li>)}</ul>}{r.pager}<p className={`mt-3 ${soft}`}>Nome, telefone e endereço do cliente ficam só com a loja e o entregador do pedido.</p></div>
}
function OrderDetail({ id }: { id: number }) {
  const r = useQuery({ queryKey: ['dl-admin', 'pedido', id], queryFn: () => api<{ data: OrderFull }>(`${A}/pedidos/${id}`) }); const m = useAct()
  if (!r.data) return r.error ? <ErrorState error={r.error} /> : <Loading />
  const o = r.data.data
  return <div className="mt-2 grid gap-4 rounded-lg bg-neutral-50 p-3 dark:bg-neutral-950 md:grid-cols-2"><div><ul>{o.items.map((i, n) => <li key={n} className="flex justify-between gap-2"><span>{i.qty}× {i.name}</span><span>{brl(i.total_cents)}</span></li>)}</ul><p className={`mt-1 ${soft}`}>Entrega {brl(o.delivery_cents)}{o.discounts?.map((x) => ` · ${x.label} − ${brl(x.cents)}`)} · comissão {brl(o.commission_cents)}{o.mode && ` · ${o.mode}`}{o.courier && ` · ${o.courier}, ${brl(o.courier_pay_cents ?? 0)}`}</p>{o.payments.map((p) => <p key={p.id} className="mt-1">Mercado Pago {p.mp_payment_id ?? '(sem número)'}: <b>{p.status_label}</b>, {brl(p.amount_cents)}{p.last_error && <span className="block text-xs text-red-700">{p.last_error}</span>}</p>)}{o.close_reason && <p className="mt-1"><b>Motivo:</b> {o.close_reason}</p>}</div>
    <ol className="space-y-1">{o.history.map((h, n) => <li key={n}><b>{h.status}</b> <span className={soft}>{when(h.at)}, {h.by ?? ACTOR[h.actor] ?? h.actor}{h.note && `: ${h.note}`}</span></li>)}</ol>
    {o.can_cancel && <div className="md:col-span-2"><ReasonButton label="Cancelar pedido" hint="Motivo. Cliente e loja leem este texto." busy={m.isPending} onSend={(reason) => m.mutate({ path: `pedidos/${id}/cancelar`, body: { reason } })} /></div>}{m.error && <ErrorState error={m.error} />}</div>
}

interface Ticket { id: number; order: string | null; store: string | null; subject_label: string; status: string; updated_at: string; messages: { author: string; body: string; at: string }[] }
export function Tickets() {
  const [status, setStatus] = useState('open'); const [open, setOpen] = useState<number | null>(null); const [t, setT] = useState('')
  const r = useList<Ticket>('atendimento', { status }); const m = useAct(() => setT(''))
  return <div className={box}><div className="mb-3"><Pick value={status} onChange={setStatus} options={{ open: 'Esperando resposta', answered: 'Respondidos', closed: 'Encerrados' }} label="Situação" /></div>{(r.error ?? m.error) && <ErrorState error={r.error ?? m.error} />}{r.isLoading ? <Loading /> : !r.rows.length ? <None>Nenhuma conversa.</None> : <ul className={line}>{r.rows.map((x) => <li key={x.id} className="py-3 text-sm"><button onClick={() => { setOpen(open === x.id ? null : x.id); setT('') }} aria-expanded={open === x.id} className="flex w-full flex-wrap gap-2 text-left"><b>{x.subject_label}</b><span className={soft}>{x.order} · {x.store} · {when(x.updated_at)}</span></button>{open === x.id && <div className="mt-2 space-y-2 rounded-lg bg-neutral-50 p-3 dark:bg-neutral-950">{x.messages.map((g, n) => <p key={n} className="whitespace-pre-line"><b>{g.author === 'staff' ? 'Equipe' : g.author === 'store' ? 'Loja' : 'Cliente'}</b> <span className={soft}>{when(g.at)}</span><br />{g.body}</p>)}{x.status !== 'closed' && <form onSubmit={(e) => { e.preventDefault(); m.mutate({ path: `atendimento/${x.id}`, body: { body: t } }) }} className="flex flex-wrap gap-2"><textarea required minLength={2} maxLength={1500} rows={2} aria-label="Resposta" value={t} onChange={(e) => setT(e.target.value)} className={input} /><button disabled={m.isPending} className={primary}>Responder cliente e loja</button><button type="button" disabled={m.isPending} onClick={() => m.mutate({ path: `atendimento/${x.id}`, body: { close: true } })} className={plain}>Encerrar</button></form>}</div>}</li>)}</ul>}{r.pager}</div>
}

export function Reviews() {
  const [q, setQ] = useState(''); const [hidden, setHidden] = useState('')
  const r = useList<{ id: number; author: string; score: number; comment: string | null; reply: string | null; created_at: string; hidden: boolean; store: Shop }>('avaliacoes', { q, hidden }); const m = useAct()
  return <div className={box}><div className="mb-3 flex flex-wrap items-center gap-2"><Search value={q} onChange={setQ} label="Nome da loja" /><label className="flex items-center gap-1 text-sm"><input type="checkbox" checked={!!hidden} onChange={(e) => setHidden(e.target.checked ? '1' : '')} /> Só as fora do ar</label></div>{(r.error ?? m.error) && <ErrorState error={r.error ?? m.error} />}{r.isLoading ? <Loading /> : !r.rows.length ? <None>Nenhuma avaliação.</None> : <ul className={line}>{r.rows.map((x) => <li key={x.id} className={`flex flex-wrap items-start gap-3 py-3 text-sm ${x.hidden ? 'opacity-60' : ''}`}><div className="min-w-0 flex-1"><p><b>{x.score.toLocaleString('pt-BR')} de 5</b> por {x.author} <span className={soft}>{when(x.created_at)}</span></p><p className="whitespace-pre-line">{x.comment}</p>{x.reply && <p className="mt-1 border-l-2 border-yellow-400 pl-2">Resposta: {x.reply}</p>}<p className="text-xs"><ShopLink s={x.store} /></p></div><button disabled={m.isPending} onClick={() => m.mutate({ path: `conteudo/review/${x.id}/ocultar`, body: { on: !x.hidden } })} className={plain}>{x.hidden ? <><Eye size={14} /> Mostrar</> : <><EyeOff size={14} /> Tirar do ar</>}</button></li>)}</ul>}{r.pager}</div>
}

const TARGET: Record<string, string> = { store: 'Loja', review: 'Avaliação', product: 'Produto' }
export function Reports() {
  const [status, setStatus] = useState('open')
  const r = useList<{ id: number; target: string; target_id: number; note: string | null; snapshot: string | null; status: string; reason: string; store: Shop | null; created_at: string }>('denuncias', { status }); const m = useAct()
  return <div className={box}><div className="mb-3"><Pick value={status} onChange={setStatus} options={{ open: 'Abertas', accepted: 'Aceitas', dismissed: 'Recusadas' }} label="Situação" /></div>{(r.error ?? m.error) && <ErrorState error={r.error ?? m.error} />}{r.isLoading ? <Loading /> : !r.rows.length ? <None>Nenhuma denúncia.</None> : <ul className={line}>{r.rows.map((x) => <li key={x.id} className="flex flex-wrap items-start gap-3 py-3 text-sm"><div className="min-w-0 flex-1"><p><b>{TARGET[x.target] ?? x.target}: {x.reason}</b> <span className={soft}>{when(x.created_at)}</span></p>{x.snapshot && <blockquote className="mt-1 whitespace-pre-line border-l-2 border-neutral-300 pl-2">{x.snapshot}</blockquote>}{x.note && <p className="mt-1">Quem denunciou disse: {x.note}</p>}<p className="text-xs"><ShopLink s={x.store} /></p></div>{x.status === 'open' ? <div className="flex gap-2"><button disabled={m.isPending} onClick={() => m.mutate({ path: `denuncias/${x.id}`, body: { accept: true } })} className={danger}>{x.target === 'store' ? 'Procede' : 'Tirar do ar'}</button><button disabled={m.isPending} onClick={() => m.mutate({ path: `denuncias/${x.id}`, body: { accept: false } })} className={plain}>Não procede</button></div> : x.status === 'accepted' && x.target === 'product' && <button disabled={m.isPending} onClick={() => m.mutate({ path: `conteudo/product/${x.target_id}/ocultar`, body: { on: false } })} className={plain}><Eye size={14} /> Pôr o produto de volta</button>}</li>)}</ul>}{status === 'open' && r.rows.some((x) => x.target === 'store') && <p className={`mt-2 ${soft}`}>Aceitar a denúncia de uma loja não a tira do ar. Se for o caso, suspenda na aba Lojas.</p>}{r.pager}</div>
}

interface Person { id: number; name: string; email: string; since: string; orders: number; stores: { id: number; name: string; role: string }[] }
export function People({ isSuper }: { isSuper: boolean }) {
  const [tipo, setTipo] = useState('lojistas'); const [q, setQ] = useState(''); const [email, setEmail] = useState('')
  const r = useList<Person>('usuarios', { tipo, q }); const m = useAct(() => setEmail(''))
  return <div className={box}><div className="mb-3 flex flex-wrap gap-2"><Pick value={tipo} onChange={setTipo} options={{ lojistas: 'Lojistas e equipes', clientes: 'Clientes', entregadores: 'Entregadores', administradores: 'Administradores do Delivery' }} label="Quem" /><Search value={q} onChange={setQ} label="Nome ou e-mail" /></div>{tipo === 'administradores' && isSuper && <form onSubmit={(e) => { e.preventDefault(); m.mutate({ path: 'administradores', body: { email } }) }} className="mb-3 flex flex-wrap items-end gap-2"><Field label="Nomear administrador"><input required type="email" value={email} onChange={(e) => setEmail(e.target.value)} placeholder="E-mail da conta" className={input} /></Field><button disabled={m.isPending} className={primary}>Nomear</button></form>}{(r.error ?? m.error) && <ErrorState error={r.error ?? m.error} />}{r.isLoading ? <Loading /> : !r.rows.length ? <None>Ninguém por aqui.</None> : <ul className={line}>{r.rows.map((p) => <li key={p.id} className="flex flex-wrap items-center gap-2 py-2 text-sm"><div className="min-w-0 flex-1"><b>{p.name}</b> <span className={soft}>{p.email}, desde {day(p.since)}</span>{p.stores.length > 0 && <p className="text-xs">{p.stores.map((s) => `${s.name} (${s.role})`).join(', ')}</p>}{tipo === 'clientes' && <p className="text-xs">{p.orders} pedidos</p>}</div>{tipo === 'administradores' && isSuper && <button disabled={m.isPending} onClick={() => window.confirm(`Tirar o acesso de ${p.name}?`) && m.mutate({ path: `administradores/${p.id}`, method: 'DELETE' })} className={danger}>Tirar acesso</button>}</li>)}</ul>}{r.pager}<p className={`mt-3 ${soft}`}>A conta é a mesma de todo o ecossistema.</p></div>
}

export function Audit() {
  const r = useList<{ id: number; action: string; user: string; subject_id: number | null; context: Record<string, unknown> | null; at: string }>('auditoria')
  return <div className={box}>{r.isLoading ? <Loading /> : r.error ? <ErrorState error={r.error} /> : !r.rows.length ? <None>Nada registrado ainda.</None> : <ul className={line}>{r.rows.map((x) => <li key={x.id} className="py-2 text-sm"><b>{x.action.replaceAll('_', ' ')}</b> por {x.user}{x.subject_id && `, registro ${x.subject_id}`} <span className={soft}>{when(x.at)}</span>{x.context && Object.keys(x.context).length > 0 && <p className={`break-words ${soft}`}>{Object.entries(x.context).map(([k, v]) => `${k}: ${typeof v === 'object' ? JSON.stringify(v) : String(v)}`).join(' · ')}</p>}</li>)}</ul>}{r.pager}</div>
}

import { useState } from 'react'
import { Link, useParams, useSearchParams } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Bell, Box as BoxIcon, CalendarClock, ClipboardList, Factory, FileSignature, FileText, LifeBuoy, Printer, ShieldCheck, Truck, Wallet } from 'lucide-react'
import { api } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { brl, dateTime, day } from '@/lib'
import { Box, Empty, ErrorNote, Field, LoginHint, Page } from '@/components/Bits'

type PortalOrder = { id: number; code: string; status: string; status_label: string; total_cents: number; workshop: { id: number; name: string; slug: string } | null; project_id: number | null
  installments: { label: string; amount_cents: number; due_on: string | null; status: string }[]; production: { code: string; stage: string; stage_label: string; steps_done: number; steps_total: number; due_on: string | null } | null
  deliveries: { code: string; kind_label: string; status: string; status_label: string; scheduled_start: string | null; completed_at: string | null; completion_hash: string | null }[]
  contracts: { id: number; code: string; title: string; status: string; signed_at: string | null }[]; warranty: { ends_on: string; status: string } | null; open_tickets: number
  invoices: { model: string; number: number | null; access_key: string | null }[]; has_manual: boolean }
type Portal = { next: { kind: string; text: string; link: string }[]; orders: PortalOrder[]; projects: { id: number; code: string; title: string; status: string; workshop: { name: string } | null; has_3d: boolean }[]
  quotes: { id: number; number: string; version: number; status: string; total_cents: number; valid_until: string | null; project_id: number }[]; visits: { id: number; kind: string; status: string; starts_at: string; order_id: number | null }[]
  fiscal_note: string | null }

const INST: Record<string, [string, string]> = { paid: ['Pago', 'border-ok text-ok'], billed: ['A pagar', 'border-amber-500 text-amber-700 dark:text-amber-300'], pending: ['Na etapa', 'opacity-70'], cancelled: ['Cancelada', 'opacity-50'] }
const QST: Record<string, string> = { sent: 'Aguardando você', accepted: 'Aceito', changes_requested: 'Alteração pedida', rejected: 'Recusado', expired: 'Vencido' }
const STEPS = ['awaiting_payment', 'paid', 'in_production', 'finishing', 'ready', 'in_transit', 'assembling', 'completed']

/** Portal do cliente (ADR-081, seção 30): tudo dos seus móveis em um lugar. */
export function PortalPage() {
  const token = useAuthStore((s) => s.token)
  const [sp, setSp] = useSearchParams()
  const r = useQuery({ queryKey: ['mcq-portal'], queryFn: () => api<{ data: Portal }>('/marceneiro/meu-portal'), enabled: !!token })
  const contract = Number(sp.get('contrato')) || null
  if (!token) return <Page title="Meu portal"><LoginHint /></Page>
  const d = r.data?.data
  return (
    <Page title="Meu portal" lead="Projetos, orçamentos, contratos, pagamentos, fabricação, entrega, manuais e garantia dos seus móveis.">
      <ErrorNote error={r.error} />
      {d && d.next.length > 0 && <Box tour="portal-next"><h2 className="flex items-center gap-2 font-black"><Bell size={18} /> Precisa de você</h2>
        <ul className="mt-2 space-y-1">{d.next.map((n, i) => <li key={i}><Link to={n.link} className="underline">{n.text}</Link></li>)}</ul></Box>}
      {d && !d.orders.length && !d.projects.length && <Empty title="Nada por aqui ainda."><Link to="/busca" className="btn-primary mt-3">Encontrar marceneiro</Link></Empty>}
      {d?.orders.map((o) => <OrderCard key={o.id} o={o} onContract={(id) => setSp({ contrato: String(id) })} />)}
      {d && d.visits.length > 0 && <Box><h2 className="flex items-center gap-2 font-black"><CalendarClock size={18} /> Visitas e montagens marcadas</h2>
        <ul className="mt-2 text-sm">{d.visits.map((v) => <li key={v.id}>{dateTime(v.starts_at)} · {v.kind === 'assembly' ? 'Montagem' : 'Visita técnica'} · {v.status === 'confirmed' ? 'confirmada' : 'aguardando confirmação'}</li>)}</ul></Box>}
      {d && d.quotes.length > 0 && <Box><h2 className="flex items-center gap-2 font-black"><ClipboardList size={18} /> Orçamentos</h2>
        <ul className="mt-2 space-y-1 text-sm">{d.quotes.map((q) => <li key={q.id} className="flex flex-wrap items-center gap-2"><Link to={`/orcamentos/${q.id}`} className="font-bold underline">{q.number}{q.version > 1 ? ` v${q.version}` : ''}</Link>
          <span>{brl(q.total_cents)}</span><span className="chip">{QST[q.status] ?? q.status}</span>{q.valid_until && q.status === 'sent' && <span className="opacity-70">vale até {day(q.valid_until)}</span>}</li>)}</ul></Box>}
      {d && d.projects.length > 0 && <Box><h2 className="flex items-center gap-2 font-black"><BoxIcon size={18} /> Projetos</h2>
        <ul className="mt-2 grid gap-1 text-sm sm:grid-cols-2">{d.projects.map((p) => <li key={p.id}><Link to={`/meus-projetos/${p.id}`} className="underline">{p.title}</Link> <span className="opacity-70">{p.workshop?.name}{p.has_3d ? ' · ver em 3D' : ''}</span></li>)}</ul></Box>}
      {d?.fiscal_note && <p className="text-xs opacity-70">{d.fiscal_note}</p>}
      {contract && <ContractModal id={contract} onClose={() => setSp({})} />}
    </Page>
  )
}

function OrderCard({ o, onContract }: { o: PortalOrder; onContract: (id: number) => void }) {
  const idx = STEPS.indexOf(o.status)
  return (
    <Box className="space-y-3" tour="portal-order">
      <div className="flex flex-wrap items-start gap-2"><div className="min-w-0 flex-1"><Link to={`/minhas-compras/${o.id}`} className="text-lg font-black underline">Pedido {o.code}</Link><p className="text-sm opacity-70">{o.workshop?.name} · {brl(o.total_cents)}</p></div>
        <span className="chip">{o.status_label}</span></div>
      {idx >= 0 && <div className="flex gap-1" aria-label={`Etapa ${idx + 1} de ${STEPS.length}`}>{STEPS.map((s, i) => <span key={s} className={`h-2 flex-1 rounded-full ${i <= idx ? 'bg-wood' : 'bg-black/10 dark:bg-white/10'}`} />)}</div>}
      <div className="grid gap-3 md:grid-cols-2">
        {o.installments.length > 0 && <section className="min-w-0"><h3 className="flex items-center gap-1 text-sm font-black"><Wallet size={16} /> Parcelas</h3>
          <ul className="mt-1 space-y-0.5 text-sm">{o.installments.map((p, i) => <li key={i} className="flex flex-wrap items-center gap-2"><span className="min-w-0 flex-1">{p.label}{p.due_on ? ` · ${day(p.due_on)}` : ''}</span><b>{brl(p.amount_cents)}</b><span className={`chip ${INST[p.status]?.[1] ?? ''}`}>{INST[p.status]?.[0] ?? p.status}</span></li>)}</ul>
          {o.status === 'awaiting_payment' && <Link to={`/minhas-compras/${o.id}`} className="btn-primary mt-2 w-fit">Pagar</Link>}</section>}
        {o.production && <section className="min-w-0"><h3 className="flex items-center gap-1 text-sm font-black"><Factory size={16} /> Fabricação</h3>
          <p className="text-sm">{o.production.stage_label}{o.production.steps_total ? ` · ${o.production.steps_done} de ${o.production.steps_total} etapas` : ''}{o.production.due_on ? ` · previsão ${day(o.production.due_on)}` : ''}</p>
          {o.production.steps_total > 0 && <div className="mt-1 h-2 overflow-hidden rounded-full bg-black/10 dark:bg-white/10"><div className="h-full bg-wood" style={{ width: `${Math.round((o.production.steps_done * 100) / o.production.steps_total)}%` }} /></div>}</section>}
        {o.deliveries.length > 0 && <section className="min-w-0"><h3 className="flex items-center gap-1 text-sm font-black"><Truck size={16} /> Entrega e montagem</h3>
          <ul className="mt-1 text-sm">{o.deliveries.map((x) => <li key={x.code}>{x.kind_label}: {x.status_label}{x.scheduled_start && !x.completed_at ? ` · ${dateTime(x.scheduled_start)}` : ''}{x.completed_at ? ` em ${dateTime(x.completed_at)}` : ''}
            {x.completion_hash && <span className="block break-all text-xs opacity-60">Termo {x.completion_hash.slice(0, 16)}…</span>}</li>)}</ul></section>}
        {o.contracts.length > 0 && <section className="min-w-0"><h3 className="flex items-center gap-1 text-sm font-black"><FileSignature size={16} /> Contratos</h3>
          <ul className="mt-1 space-y-1 text-sm">{o.contracts.map((k) => <li key={k.id} className="flex flex-wrap items-center gap-2"><button type="button" onClick={() => onContract(k.id)} className="underline">{k.title}</button>
            <span className={`chip ${k.status === 'signed' ? 'border-ok text-ok' : 'border-amber-500 text-amber-700 dark:text-amber-300'}`}>{k.status === 'signed' ? `Aceito ${day(k.signed_at)}` : 'Aguardando seu aceite'}</span></li>)}</ul></section>}
        <section className="min-w-0"><h3 className="flex items-center gap-1 text-sm font-black"><FileText size={16} /> Documentos</h3>
          <ul className="mt-1 space-y-1 text-sm">
            {o.has_manual && <li><Link to={`/minhas-compras/${o.id}/manual`} className="underline">Manual de montagem e cuidados</Link></li>}
            {o.invoices.map((n, i) => <li key={i}>Nota {n.model === 'nfse' ? 'de serviço' : 'fiscal'} {n.number ?? ''} {n.access_key && <span className="break-all text-xs opacity-70">{n.access_key}</span>}</li>)}
            {!o.invoices.length && <li className="opacity-70">Nenhuma nota fiscal emitida para este pedido.</li>}</ul></section>
        <section className="min-w-0"><h3 className="flex items-center gap-1 text-sm font-black"><ShieldCheck size={16} /> Garantia e assistência</h3>
          <p className="text-sm">{o.warranty ? (o.warranty.status === 'active' ? `Garantia até ${day(o.warranty.ends_on)}` : 'Garantia encerrada') : 'A garantia começa quando o pedido é concluído.'}</p>
          {['ready', 'in_transit', 'assembling', 'completed'].includes(o.status) && <Link to={`/minhas-compras/${o.id}`} className="chip mt-1 w-fit"><LifeBuoy size={14} /> {o.open_tickets ? `${o.open_tickets} chamado(s) aberto(s)` : 'Pedir assistência ou avaliar'}</Link>}</section>
      </div>
    </Box>
  )
}

function ContractModal({ id, onClose }: { id: number; onClose: () => void }) {
  const qc = useQueryClient()
  const r = useQuery({ queryKey: ['mcq-contract', id], queryFn: () => api<{ data: { code: string; title: string; body: string; content_hash: string; status: string; company: string | null; signed: { name: string; document: string | null; at: string } | null } }>(`/marceneiro/meus-contratos/${id}`) })
  const [f, setF] = useState({ name: '', document: '', accept: false })
  const sign = useMutation({ mutationFn: () => api(`/marceneiro/meus-contratos/${id}/aceite`, { method: 'POST', body: f }), onSuccess: () => { void qc.invalidateQueries({ queryKey: ['mcq-contract', id] }); void qc.invalidateQueries({ queryKey: ['mcq-portal'] }) } })
  const k = r.data?.data
  return (
    <div className="fixed inset-0 z-50 flex justify-end bg-black/40" onClick={onClose}>
      <div role="dialog" aria-modal="true" aria-label="Contrato" onClick={(e) => e.stopPropagation()} className="h-full w-full max-w-2xl overflow-y-auto bg-mist p-5 shadow-2xl dark:bg-[#141210]">
        <div className="mb-3 flex items-center gap-2"><h3 className="min-w-0 truncate text-lg font-black">{k?.title ?? 'Contrato'}</h3><button type="button" onClick={onClose} className="chip ml-auto">Fechar</button></div>
        <ErrorNote error={r.error} />
        {k && <>
          <p className="text-sm opacity-70">{k.code} · {k.company}</p>
          <article className="surface mt-2 whitespace-pre-line p-4 text-sm leading-relaxed">{k.body}</article>
          <p className="mt-1 break-all text-xs opacity-60">Código do texto: {k.content_hash}</p>
          <button type="button" onClick={() => window.print()} className="chip mt-2"><Printer size={14} /> Imprimir ou salvar PDF</button>
          {k.signed ? <p className="mt-3 text-sm text-ok">Aceito por {k.signed.name}{k.signed.document ? ` (${k.signed.document})` : ''} em {dateTime(k.signed.at)}.</p>
            : k.status === 'sent' && <form onSubmit={(e) => { e.preventDefault(); sign.mutate() }} className="surface mt-3 space-y-2 p-4">
              <h4 className="font-black">Aceitar contrato</h4>
              <Field label="Nome completo"><input required minLength={3} maxLength={120} value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} className="field" /></Field>
              <Field label="CPF ou CNPJ" hint="Guardamos só mascarado."><input required inputMode="numeric" maxLength={20} value={f.document} onChange={(e) => setF({ ...f, document: e.target.value })} className="field" /></Field>
              <label className="flex items-start gap-2 text-sm"><input type="checkbox" checked={f.accept} onChange={(e) => setF({ ...f, accept: e.target.checked })} className="mt-0.5 h-5 w-5" /> Li e aceito este contrato. Fica registrado com data, hora e o código do texto.</label>
              <ErrorNote error={sign.error} /><button disabled={!f.accept || sign.isPending} className="btn-primary w-full">Aceitar</button>
            </form>}
        </>}
      </div>
    </div>
  )
}

type Manual = { order: string; project: string; pieces: number; care: string; hardware: { name: string; quantity: number }[]
  manual: { ok?: boolean; safety?: string[]; steps?: { number: number; module_label: string; title: string; description: string; hardware: { name: string; quantity: number }[] }[] } }

/** Manual de montagem e cuidados para o cliente (imprimível). */
export function PortalManualPage() {
  const { id } = useParams()
  const token = useAuthStore((s) => s.token)
  const r = useQuery({ queryKey: ['mcq-manual', id], queryFn: () => api<{ data: Manual }>(`/marceneiro/minhas-compras/${id}/manual`), enabled: !!token })
  if (!token) return <Page title="Manual"><LoginHint /></Page>
  const m = r.data?.data
  return (
    <Page title={m ? `Manual — ${m.project}` : 'Manual'} lead={m ? `Pedido ${m.order}${m.pieces ? ` · ${m.pieces} peças` : ''}` : undefined} actions={<button type="button" onClick={() => window.print()} className="chip"><Printer size={14} /> Imprimir</button>}>
      <ErrorNote error={r.error} />
      {m && <>
        {m.manual.safety?.length ? <Box><h2 className="font-black text-alert">Segurança</h2><ul className="mt-1 list-disc pl-5 text-sm">{m.manual.safety.map((s) => <li key={s}>{s}</li>)}</ul></Box> : null}
        <Box><h2 className="font-black">Etapas</h2><ol className="mt-2 space-y-2 text-sm">{(m.manual.steps ?? []).map((s) => <li key={s.number} className="break-inside-avoid"><b>{s.number}. {s.title}</b> <span className="text-xs opacity-70">{s.module_label}</span><p>{s.description}</p>
          {s.hardware.length > 0 && <p className="text-xs opacity-80">Ferragens: {s.hardware.map((h) => `${h.quantity}× ${h.name}`).join(', ')}</p>}</li>)}</ol></Box>
        {m.hardware.length > 0 && <Box><h2 className="font-black">Ferragens</h2><ul className="mt-1 text-sm">{m.hardware.map((h) => <li key={h.name}>{h.quantity}× {h.name}</li>)}</ul></Box>}
        <Box><h2 className="font-black">Cuidados</h2><p className="mt-1 text-sm">{m.care}</p></Box>
      </>}
    </Page>
  )
}

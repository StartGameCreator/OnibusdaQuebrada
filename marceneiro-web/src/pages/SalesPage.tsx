import { useState } from 'react'
import { Link, useSearchParams } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { CircleDollarSign, Link2, Unlink } from 'lucide-react'
import { api } from '@/services/api'
import { brl, can, dateTime } from '@/lib'
import { Box, Empty, ErrorNote } from '@/components/Bits'
import { usePanel } from './PanelPages'
import type { OrderV, PayAccount } from '@/types'

const COLS = ['awaiting_payment', 'paid', 'in_production', 'ready', 'in_transit', 'assembling', 'completed'] as const

/** Vendas da marcenaria (fase 4): conta Mercado Pago, pedidos por etapa e ações do pedido. */
export function PanelSales() {
  const { id, perms, w } = usePanel()
  const [sp] = useSearchParams()
  const qc = useQueryClient()
  const acc = useQuery({ queryKey: ['mcq-payacc', id], queryFn: () => api<{ data: PayAccount }>(`/marceneiro/painel/${id}/pagamentos/conta`), enabled: can(perms, 'finance.view') })
  const r = useQuery({ queryKey: ['mcq-sales', id], queryFn: () => api<{ data: OrderV[]; labels: Record<string, string> }>(`/marceneiro/painel/${id}/vendas`), refetchInterval: 60_000 })
  const [open, setOpen] = useState<number | null>(null)
  const connect = useMutation({ mutationFn: () => api<{ data: { url: string } }>(`/marceneiro/painel/${id}/pagamentos/conectar`, { method: 'POST' }), onSuccess: (x) => window.location.assign(x.data.url) })
  const disconnect = useMutation({ mutationFn: () => api(`/marceneiro/painel/${id}/pagamentos/conta`, { method: 'DELETE' }), onSuccess: () => qc.invalidateQueries({ queryKey: ['mcq-payacc', id] }) })
  const a = acc.data?.data
  const owner = w.me?.role === 'owner'
  const labels = r.data?.labels ?? {}
  return (
    <>
      <h2 className="text-xl font-black">Vendas</h2>
      {sp.get('mp') === 'ok' && <p className="rounded-xl bg-[#e6f4ea] p-3 text-sm text-ok">Conta do Mercado Pago ligada.</p>}
      {a && <Box>
        <h3 className="flex items-center gap-2 font-black"><CircleDollarSign size={18} /> Recebimento pelo site (Mercado Pago)</h3>
        <p className="mt-1 text-sm">{a.status === 'connected' ? <>Conta ligada{a.live_mode ? '' : ' (modo de teste)'} em {dateTime(a.connected_at)}.</> : a.status === 'expired' ? 'A ligação expirou: ligue de novo.' : 'Conta não ligada.'}</p>
        <p className="mt-1 text-xs muted">{a.checkout_enabled ? 'O cliente paga no Mercado Pago; o valor cai na sua conta já descontada a comissão da plataforma (split). O pedido só vira “pago” quando o Mercado Pago confirma para a plataforma.' : 'O pagamento pelo site ainda está desligado pela plataforma (em teste). Combine o pagamento direto com o cliente.'}{a.offline_allowed ? ' A baixa manual de pagamento feito fora do site está permitida; a comissão fica a faturar.' : ''}</p>
        {owner && a.configured && <div className="mt-3 flex gap-2">{a.status === 'connected'
          ? <button onClick={() => { if (confirm('Desligar a conta? O site deixa de receber por você.')) disconnect.mutate() }} className="btn-ghost min-h-9 text-sm"><Unlink size={14} /> Desligar</button>
          : <button onClick={() => connect.mutate()} className="btn-primary min-h-9 text-sm"><Link2 size={14} /> Ligar minha conta Mercado Pago</button>}</div>}
        {!a.configured && <p className="mt-2 text-xs text-amber-700">A plataforma ainda não configurou a aplicação do Mercado Pago.</p>}
        <ErrorNote error={connect.error ?? disconnect.error} />
      </Box>}
      <ErrorNote error={r.error} />
      {r.data && !r.data.data.length && <Empty title="Nenhuma venda ainda.">Quando o cliente aceita um orçamento, o pedido aparece aqui.</Empty>}
      {!!r.data?.data.length && <div className="flex gap-3 overflow-x-auto pb-2">
        {COLS.map((col) => { const items = r.data!.data.filter((o) => o.status === col); return (
          <section key={col} className="w-64 shrink-0 rounded-2xl bg-black/[0.03] p-2 dark:bg-white/5" aria-label={labels[col]}>
            <h3 className="px-1 pb-2 text-sm font-black">{labels[col]} <span className="muted">{items.length}</span></h3>
            <ul className="space-y-2">{items.map((o) => (
              <li key={o.id}><button onClick={() => setOpen(o.id)} className="surface w-full p-3 text-left text-sm"><b>{o.code}</b><p className="truncate">{o.project?.title}</p><p className="text-xs muted">{o.customer?.name} · {brl(o.total_cents)}</p></button></li>
            ))}</ul>
          </section>
        ) })}
      </div>}
      {r.data && r.data.data.some((o) => ['cancelled', 'refunded'].includes(o.status)) && <details className="surface p-3 text-sm"><summary className="cursor-pointer font-bold">Cancelados e estornados</summary>
        <ul>{r.data.data.filter((o) => ['cancelled', 'refunded'].includes(o.status)).map((o) => <li key={o.id}><button onClick={() => setOpen(o.id)} className="underline">{o.code}</button> — {o.status_label}</li>)}</ul></details>}
      {open && <OrderDrawer w={id} orderId={open} onClose={() => setOpen(null)} canMove={can(perms, 'production.manage')} owner={owner} manager={w.me?.role === 'manager'} offline={!!a?.offline_allowed} />}
    </>
  )
}

function OrderDrawer({ w, orderId, onClose, canMove, owner, manager, offline }: { w: number; orderId: number; onClose: () => void; canMove: boolean; owner: boolean; manager: boolean; offline: boolean }) {
  const qc = useQueryClient()
  const key = ['mcq-sale', w, orderId]
  const r = useQuery({ queryKey: key, queryFn: () => api<{ data: OrderV }>(`/marceneiro/painel/${w}/vendas/${orderId}`) })
  const done = () => { void qc.invalidateQueries({ queryKey: key }); void qc.invalidateQueries({ queryKey: ['mcq-sales', w] }) }
  const move = useMutation({ mutationFn: (status: string) => api(`/marceneiro/painel/${w}/vendas/${orderId}/situacao`, { method: 'POST', body: { status } }), onSuccess: done })
  const off = useMutation({ mutationFn: (method: string) => api(`/marceneiro/painel/${w}/vendas/${orderId}/baixa-manual`, { method: 'POST', body: { method } }), onSuccess: done })
  const refund = useMutation({ mutationFn: (reason: string) => api(`/marceneiro/painel/${w}/vendas/${orderId}/estorno`, { method: 'POST', body: { reason } }), onSuccess: done })
  const o = r.data?.data
  const LBL: Record<string, string> = { in_production: 'Iniciar produção', finishing: 'Ir para acabamento', ready: 'Marcar como pronto', in_transit: 'Saiu para entrega', assembling: 'Em montagem', completed: 'Concluir', cancelled: 'Cancelar pedido' }
  return (
    <div role="dialog" aria-modal="true" aria-label="Pedido" className="fixed inset-0 z-[70] flex justify-end bg-black/40" onClick={onClose}>
      <div className="h-full w-full max-w-lg overflow-y-auto bg-white p-5 dark:bg-neutral-900" onClick={(e) => e.stopPropagation()}>
        <button onClick={onClose} className="btn-ghost mb-3 min-h-9 text-sm">Fechar</button>
        {!o ? <p className="muted">Carregando…</p> : <div className="space-y-3 text-sm">
          <h3 className="text-xl font-black">{o.code} <span className="chip min-h-6 text-xs">{o.status_label}</span></h3>
          <p>{o.customer?.name} · {o.project && <Link to={`/painel/${w}/projetos/${o.project.id}`} className="underline">{o.project.title}</Link>}</p>
          {o.delivery_address && <p><b>Entrega:</b> {o.delivery_address}</p>}
          <table className="w-full"><tbody>{o.items.map((i, k) => <tr key={k} className="border-t border-black/5"><td className="py-1">{i.description}</td><td className="text-right tabular-nums">{brl(i.total_cents)}</td></tr>)}</tbody>
            <tfoot><tr className="border-t-2 font-black"><td>Total</td><td className="text-right">{brl(o.total_cents)}</td></tr><tr className="muted"><td>Comissão da plataforma</td><td className="text-right">−{brl(o.commission_cents ?? 0)}</td></tr></tfoot></table>
          {!!o.payments?.length && <div><b>Pagamentos</b><ul>{o.payments.map((p) => <li key={p.id}>{p.provider === 'offline' ? 'Baixa manual' : 'Mercado Pago'} · {p.status}{p.method ? ` · ${p.method}` : ''} · {brl(p.amount_cents)}{p.fee_cents ? ` · tarifa ${brl(p.fee_cents)}` : ''}{p.net_cents ? ` · líquido ${brl(p.net_cents)}` : ''}</li>)}</ul></div>}
          <ErrorNote error={move.error ?? off.error ?? refund.error} />
          {canMove && o.next.length > 0 && <div className="flex flex-wrap gap-2">{o.next.map((s) => <button key={s} onClick={() => { if (s !== 'cancelled' || confirm('Cancelar o pedido?')) move.mutate(s) }} className={s === 'cancelled' ? 'btn-ghost min-h-9 text-sm' : 'btn-primary min-h-9 text-sm'}>{LBL[s] ?? s}</button>)}</div>}
          {o.status === 'awaiting_payment' && offline && (owner || manager) && <div className="flex flex-wrap items-center gap-2"><span className="text-xs muted">Recebeu por fora?</span>{['pix', 'dinheiro', 'cartao', 'transferencia'].map((m) => <button key={m} onClick={() => { if (confirm(`Confirmar recebimento por ${m}? A comissão da plataforma fica a faturar.`)) off.mutate(m) }} className="btn-ghost min-h-9 text-xs">{m}</button>)}</div>}
          {o.status === 'paid' && owner && <button onClick={() => { const reason = prompt('Motivo do estorno (o cliente verá):'); if (reason !== null) refund.mutate(reason) }} className="btn-ghost min-h-9 text-sm">Estornar pagamento</button>}
          {o.status === 'paid' && <p className="text-xs muted">Para iniciar a produção, o projeto precisa estar validado e o plano de corte finalizado.</p>}
        </div>}
      </div>
    </div>
  )
}

import { useState } from 'react'
import { useSearchParams } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { api, qs } from '@/services/api'
import { brl, when } from '@/services/format'
import type { Managed, Payments } from '@/services/types'
import { Empty, ErrorNote, Pager, Spinner } from '@/components/Ui'
import { base } from './shared'

const KIND: Record<string, string> = { commission: 'Comissão', coupon_credit: 'Cupom pago pelo Delivery Food', reversal: 'Devolução', plan: 'Mensalidade', service: 'Serviço' }

/** Meus pagamentos: a conta Mercado Pago é da loja, autorizada por ela. Nenhuma senha ou token passa por aqui. */
export function PaymentsTab({ s }: { s: Managed }) {
  const qc = useQueryClient()
  const [params] = useSearchParams()
  const [page, setPage] = useState(1)
  const [off, setOff] = useState(false)
  const url = `${base(s.id)}/pagamentos`
  const r = useQuery({ queryKey: ['payments', String(s.id), page], queryFn: () => api<Payments>(`${url}${qs({ page })}`) })
  const connect = useMutation({ mutationFn: () => api<{ data: { url: string } }>(`${url}/conectar`, { method: 'POST' }), onSuccess: ({ data }) => window.location.assign(data.url) })
  const cut = useMutation({ mutationFn: () => api(`${url}/conta`, { method: 'DELETE' }), onSuccess: () => { setOff(false); for (const k of ['payments', 'panel']) void qc.invalidateQueries({ queryKey: [k, String(s.id)] }) } })
  if (r.isLoading) return <Spinner />
  if (!r.data) return <ErrorNote error={r.error} />
  const d = r.data.data
  const a = d.account
  const on = a?.status === 'connected'
  const back = params.get('mp')
  return (
    <div className="space-y-5">
      {back && <p role="status" className={`rounded-xl p-4 text-sm font-semibold ${back === 'ok' ? 'bg-ok/10 text-ok' : 'bg-alert/10 text-alert'}`}>{back === 'ok' ? 'Conta do Mercado Pago conectada.' : params.get('msg') ?? 'O Mercado Pago não autorizou a conexão. Tente de novo.'}</p>}
      <section className="surface p-5"><div className="flex flex-wrap items-center gap-3"><h2 className="display text-2xl">Mercado Pago da loja</h2><span className={`rounded-full px-3 py-1 text-sm font-bold ${on ? 'bg-ok text-white' : a?.status === 'expired' ? 'bg-alert text-white' : 'bg-neutral-200'}`}>{on ? 'Conectado' : a?.status === 'expired' ? 'Autorização vencida' : 'Não conectado'}</span></div>
        <p className="mt-2 max-w-2xl">O cliente paga direto na conta desta loja. O Delivery Food não recebe o dinheiro nem vê a sua senha.</p>
        {a && a.status !== 'disconnected' && <dl className="mt-4 grid gap-3 text-sm sm:grid-cols-3"><div><dt className="text-muted">Conta</dt><dd className="font-bold">{a.mp_user_id ?? '–'}{!a.live_mode && ' (teste)'}</dd></div><div><dt className="text-muted">Última autorização</dt><dd className="font-bold">{a.connected_at ? when(a.connected_at) : '–'}</dd></div><div><dt className="text-muted">Vale até</dt><dd className="font-bold">{a.expires_at ? when(a.expires_at) : '–'}</dd>{on && <dd className="text-muted">Renovamos antes de vencer.</dd>}</div></dl>}
        {!d.available ? <p className="mt-4 rounded-xl bg-mist p-3 text-sm">A conexão com o Mercado Pago ainda não foi ligada no Delivery Food. Por enquanto, receba na entrega: dinheiro, maquininha ou Pix da loja.</p>
          : <>{!d.checkout_enabled && <p className="mt-4 rounded-xl bg-brand/25 p-3 text-sm">Você já pode conectar a conta. O pagamento pelo site aparece para o cliente assim que a equipe terminar os testes.</p>}{d.can_connect ? <div className="mt-4 flex flex-wrap gap-2"><button type="button" disabled={connect.isPending} onClick={() => connect.mutate()} className={on ? 'btn-line' : 'btn-dark'}>{connect.isPending ? 'Abrindo…' : on ? 'Autorizar de novo' : 'Conectar Mercado Pago'}</button>{on && (off ? <><button type="button" disabled={cut.isPending} onClick={() => cut.mutate()} className="btn bg-alert text-white">Desconectar mesmo</button><button type="button" onClick={() => setOff(false)} className="btn-line">Voltar</button><p className="basis-full text-sm">O site para de oferecer pagamento online. O que já foi pago não muda, mas devolução só com a conta conectada.</p></> : <button type="button" onClick={() => setOff(true)} className="btn-line">Desconectar</button>)}</div> : <p className="mt-4 text-sm text-muted">Só o responsável pela loja conecta ou desconecta a conta.</p>}</>}
        {on && !d.online_payment && <p className="mt-3 text-sm font-semibold">Falta ligar “Pagamento pelo site” na aba Funcionamento.</p>}{!!(connect.error ?? cut.error) && <div className="mt-3"><ErrorNote error={connect.error ?? cut.error} /></div>}</section>
      <section className="surface p-5"><h2 className="display text-xl">Pagamentos pelo site</h2>{!d.rows.length ? <Empty title="Nenhum pagamento ainda" /> : <div className="mt-3 overflow-x-auto"><table className="w-full min-w-[34rem] text-left text-sm"><thead className="text-muted"><tr>{['Pedido', 'Quando', 'Situação', 'Meio', 'Valor'].map((h) => <th key={h} className="py-2 pr-3 font-semibold last:text-right">{h}</th>)}</tr></thead><tbody className="divide-y divide-line">{d.rows.map((p) => <tr key={p.id}><td className="py-2.5 pr-3 font-bold">{p.order ?? '–'}{p.mp_payment_id && <span className="block text-xs font-normal text-muted">MP {p.mp_payment_id}</span>}</td><td className="pr-3">{when(p.approved_at ?? p.created_at)}</td><td className="pr-3">{p.status_label}{p.last_error && <span className="block text-xs text-alert">{p.last_error}</span>}</td><td className="pr-3">{p.method ?? '–'}</td><td className="text-right font-bold">{brl(p.amount_cents)}</td></tr>)}</tbody></table></div>}<Pager meta={r.data.meta} page={page} onPage={setPage} /></section>
      <section className="surface p-5"><h2 className="display text-xl">Acerto com o Delivery Food</h2><p className="mt-1 text-sm text-muted">{d.ledger.open_cents === 0 ? 'Nada em aberto.' : d.ledger.open_cents > 0 ? <>A loja tem <b>{brl(d.ledger.open_cents)}</b> a acertar.</> : <>A loja tem <b>{brl(-d.ledger.open_cents)}</b> a receber.</>}</p>{!!d.ledger.rows.length && <ul className="mt-2 divide-y divide-line text-sm">{d.ledger.rows.map((l) => <li key={l.id} className="flex justify-between gap-3 py-2.5"><span><b>{KIND[l.kind] ?? l.kind}</b>{l.order && ` · ${l.order}`}<span className="block text-muted">{when(l.at)}{l.note && ` · ${l.note}`}{l.status !== 'open' && ' · acertado'}</span></span><span className="shrink-0 font-bold">{brl(l.amount_cents)}</span></li>)}</ul>}</section>
    </div>
  )
}

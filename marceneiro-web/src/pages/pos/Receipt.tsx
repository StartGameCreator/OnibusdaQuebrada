import { brl } from '@/lib'
import type { SaleResult } from './types'

const UNIT: Record<string, string> = { un: 'un', peca: 'pç', chapa: 'ch', m: 'm', m2: 'm²', m3: 'm³', kg: 'kg', kit: 'kit', hora: 'h', diaria: 'diária', corte: 'corte', furo: 'furo' }
const unitQty = (q: number, u: string) => `${q.toLocaleString('pt-BR', { maximumFractionDigits: 3 })} ${UNIT[u] ?? u}`
const when = (iso: string | null) => (iso ? new Date(iso).toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short' }) : '')

/**
 * Comprovante de venda do PDV para impressora térmica (58 ou 80 mm) pela impressão do navegador.
 * Sempre traz "DOCUMENTO SEM VALOR FISCAL" enquanto o módulo fiscal estiver desligado (seção 27 do prompt do ERP).
 */
export function Receipt({ sale, width }: { sale: SaleResult; width: 58 | 80 }) {
  const r = sale.receipt
  return (
    <div className="pos-receipt mx-auto bg-white p-3 font-mono text-[12px] leading-tight text-black" style={{ width: `${width}mm` }}>
      <style>{`@media print {
        @page { size: ${width}mm auto; margin: 2mm; }
        body * { visibility: hidden !important; }
        .pos-receipt, .pos-receipt * { visibility: visible !important; }
        .pos-receipt { position: absolute; left: 0; top: 0; width: ${width - 4}mm !important; padding: 0 !important; box-shadow: none !important; }
      }`}</style>
      <p className="text-center font-bold">{r?.trade_name ?? 'Venda de balcão'}</p>
      {r?.company && r.company !== r.trade_name && <p className="text-center">{r.company}</p>}
      {r?.document && <p className="text-center">CNPJ/CPF {r.document}</p>}
      {r?.address && <p className="text-center">{r.address}</p>}
      {r?.phone && <p className="text-center">Tel. {r.phone}</p>}
      {r?.header && <p className="mt-1 whitespace-pre-line text-center">{r.header}</p>}
      <p className="my-2 border-y border-dashed border-black py-1 text-center font-bold">{r?.fiscal_notice ?? 'DOCUMENTO SEM VALOR FISCAL'}</p>
      <p>Venda {sale.code}{sale.pending_sync ? ' (provisória — aguardando sincronizar)' : ''}</p>
      <p>{when(sale.completed_at)}{r?.register ? ` · ${r.register}` : ''}</p>
      {sale.operator && <p>Operador: {sale.operator}{sale.seller && sale.seller !== sale.operator ? ` · Vendedor: ${sale.seller}` : ''}</p>}
      {sale.customer && <p>Cliente: {sale.customer.name}</p>}
      <div className="my-2 border-t border-dashed border-black" />
      {sale.items.map((i, n) => (
        <div key={n} className="mb-1">
          <p>{i.description}</p>
          <p className="flex justify-between"><span>{unitQty(i.quantity, i.unit)} × {brl(i.unit_price_cents)}</span><span>{brl(i.total_cents + i.discount_cents)}</span></p>
          {i.discount_cents > 0 && <p className="flex justify-between"><span>desconto</span><span>−{brl(i.discount_cents)}</span></p>}
        </div>
      ))}
      <div className="my-2 border-t border-dashed border-black" />
      {sale.discount_cents > 0 && <p className="flex justify-between"><span>Descontos</span><span>−{brl(sale.discount_cents)}</span></p>}
      {sale.surcharge_cents > 0 && <p className="flex justify-between"><span>Acréscimo</span><span>{brl(sale.surcharge_cents)}</span></p>}
      <p className="flex justify-between text-[14px] font-bold"><span>TOTAL</span><span>{brl(sale.total_cents)}</span></p>
      {sale.payments.map((p, n) => (
        <p key={n} className="flex justify-between"><span>{p.label}{p.installments > 1 ? ` ${p.installments}x` : ''}{p.auth_code ? ` (aut. ${p.auth_code})` : ''}</span><span>{brl(p.amount_cents)}</span></p>
      ))}
      {sale.change_cents > 0 && <p className="flex justify-between"><span>Troco</span><span>{brl(sale.change_cents)}</span></p>}
      {!!sale.receivables?.length && <div className="mt-1"><p className="font-bold">Parcelas a pagar</p>{sale.receivables.map((x, n) => <p key={n} className="flex justify-between"><span>{x.due_on?.split('-').reverse().join('/')}</span><span>{brl(x.amount_cents)}</span></p>)}</div>}
      {sale.status === 'cancelled' && <p className="mt-2 text-center font-bold">VENDA CANCELADA{sale.cancel_reason ? ` — ${sale.cancel_reason}` : ''}</p>}
      {r?.footer && <p className="mt-2 whitespace-pre-line text-center">{r.footer}</p>}
      <p className="mt-2 text-center">Obrigado pela preferência!</p>
    </div>
  )
}

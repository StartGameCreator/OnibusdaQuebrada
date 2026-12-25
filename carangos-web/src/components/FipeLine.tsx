import { fipeDiff, fipeDiffText } from '@/fipe'
import { brl } from '@/lib'
import type { Card } from '@/types'

/** Valor FIPE do mês e quanto o preço está acima ou abaixo. Sem versão escolhida pelo vendedor, não mostra nada. */
export function FipeLine({ c, className = '' }: { c: Pick<Card, 'price_cents' | 'fipe_price_cents' | 'fipe_month'>; className?: string }) {
  if (!c.fipe_price_cents) return null
  const diff = fipeDiff(c.price_cents, c.fipe_price_cents)
  // Muito abaixo é sinal comum de golpe: destaca como atenção, não como oferta
  const tone = diff <= -25 ? 'bg-amber-100 text-amber-900' : diff < 0 ? 'bg-[#0aac23]/10 text-[#0a6b18]' : 'bg-mist text-ink'
  return (
    <div className={`flex flex-wrap items-center gap-x-2 gap-y-1 text-xs ${className}`}>
      <span className="text-neutral-600">FIPE <b className="text-ink">{brl(c.fipe_price_cents)}</b>{c.fipe_month && ` (${c.fipe_month})`}</span>
      <span className={`rounded px-1.5 py-0.5 font-bold ${tone}`}>{fipeDiffText(diff)}</span>
    </div>
  )
}

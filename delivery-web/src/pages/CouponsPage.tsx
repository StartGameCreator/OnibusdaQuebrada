import { useState } from 'react'
import { Link } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { Copy } from 'lucide-react'
import { api } from '@/services/api'
import { brl, date } from '@/services/format'
import type { Coupon } from '@/services/types'
import { Empty, ErrorNote, Spinner } from '@/components/Ui'
import { useSeo } from '@/components/useSeo'

export function CouponList({ list }: { list: Coupon[] }) {
  const [copied, setCopied] = useState<number | null>(null)
  return <ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">{list.map((c) => <li key={c.id} className="surface flex flex-col gap-2 border-l-8 border-brand p-4">
    <b className="text-lg leading-tight">{c.rule}</b><span className="text-sm">{c.title}</span>
    <span className="text-sm text-muted">{[c.store ? `Só em ${c.store.name}` : c.category ? `Lojas de ${c.category}` : 'Vale em todas as lojas', c.min_cents ? `a partir de ${brl(c.min_cents)}` : null, c.max_discount_cents ? `até ${brl(c.max_discount_cents)}` : null, c.first_order ? 'primeira compra' : null, c.ends_at ? `até ${date(c.ends_at)}` : null].filter(Boolean).join(' · ')}</span>
    <span className="mt-auto flex flex-wrap items-center gap-2 pt-1"><button type="button" onClick={() => { void navigator.clipboard?.writeText(c.code).then(() => { setCopied(c.id); setTimeout(() => setCopied(null), 2000) }) }} className="inline-flex min-h-10 items-center gap-2 rounded-lg border-2 border-dashed border-ink px-3 font-mono font-bold"><Copy className="size-4" aria-hidden /><span aria-live="polite">{copied === c.id ? 'Copiado' : c.code}</span></button>{c.store && <Link to={`/loja/${c.store.slug}`} className="text-sm font-bold underline">Ver loja</Link>}</span></li>)}</ul>
}

export function CouponsPage() {
  const r = useQuery({ queryKey: ['coupons'], queryFn: () => api<{ data: Coupon[] }>('/delivery/cupons', { auth: false }) })
  useSeo({ title: 'Cupons de desconto | Delivery Food da Quebrada', description: 'Cupons que valem agora nas lojas do Delivery Food da Quebrada.', path: '/cupons' })
  return <div className="wrap pb-16 pt-8"><h1 className="display text-4xl">Cupons</h1><p className="mb-6 mt-2 text-muted">Copie o código e use na sacola, antes de fechar o pedido.</p>{r.isLoading ? <Spinner /> : r.error ? <ErrorNote error={r.error} /> : r.data!.data.length ? <CouponList list={r.data!.data} /> : <Empty title="Nenhum cupom valendo agora"><Link to="/lojas?promocoes=1" className="font-bold underline">Ver lojas com promoção</Link></Empty>}</div>
}

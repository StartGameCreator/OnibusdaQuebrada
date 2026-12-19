import { useEffect } from 'react'
import { useParams } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { Star } from 'lucide-react'
import { api } from '@/services/api'
import { ListingCard } from '@/components/ListingCard'
import { SellerCard } from './ListingPage'
import type { Card, Seller } from '@/types'

/** Perfil público: selo de confiança, avaliações e anúncios no ar. */
export function SellerPage() {
  const { id } = useParams()
  const p = useQuery({ queryKey: ['seller', id], queryFn: () => api<{ data: { profile: Seller; reviews: { stars: number; comment: string | null; created_at: string; display_name: string }[] } }>(`/gambiras/sellers/${id}`) })
  const l = useQuery({ queryKey: ['seller-listings', id], queryFn: () => api<{ data: Card[] }>(`/gambiras/search?seller=${id}`) })
  const d = p.data?.data
  useEffect(() => { if (d) document.title = `${d.profile.name} | Gambiras da Quebrada` }, [d])
  if (p.error) return <p className="py-16 text-center">Perfil não encontrado.</p>
  if (!d) return null
  return (
    <div className="mx-auto max-w-6xl space-y-6 px-3 py-6 sm:px-4">
      <div className="max-w-md"><SellerCard s={d.profile} /></div>
      <section>
        <h2 className="mb-3 text-xl font-black">Anúncios no ar</h2>
        {l.data?.data.length === 0 && <p className="text-neutral-500">Nenhum anúncio no ar agora.</p>}
        <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">{l.data?.data.map((c) => <ListingCard key={c.id} c={c} />)}</div>
      </section>
      <section>
        <h2 className="mb-3 text-xl font-black">Avaliações</h2>
        {d.reviews.length === 0 && <p className="text-neutral-500">Ainda sem avaliações.</p>}
        <ul className="space-y-2">{d.reviews.map((r, i) => <li key={i} className="rounded-2xl bg-white p-4 ring-1 ring-black/5"><p className="flex items-center gap-1">{Array.from({ length: 5 }, (_, k) => <Star key={k} size={16} className={k < r.stars ? 'fill-brand text-brand' : 'text-neutral-300'} />)}<span className="ml-2 text-sm font-semibold">{r.display_name}</span><span className="ml-auto text-xs text-neutral-400">{new Date(r.created_at).toLocaleDateString('pt-BR')}</span></p>{r.comment && <p className="mt-1 text-sm">{r.comment}</p>}</li>)}</ul>
      </section>
    </div>
  )
}

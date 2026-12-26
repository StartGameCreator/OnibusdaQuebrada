import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { ApiError, api } from './api'
import { cartBody, type Cart } from './cart'
import type { Place } from './place'
import { useMe } from './session'
import type { Quote } from './types'

/** Total calculado pelo servidor para a sacola atual. O corpo é o mesmo usado para criar o pedido. */
export function useQuote(cart: Cart | null, place: Place | null) {
  const { logged } = useMe()
  const kind = cart?.kind ?? 'delivery'
  const where = kind !== 'delivery' || !place ? {} : logged && place.address_id ? { address_id: place.address_id } : { lat: place.lat, lng: place.lng, municipality_id: place.municipality_id, neighborhood: place.neighborhood }
  const body = cart ? { kind, items: cartBody(cart), coupon: cart.coupon || null, use_points: cart.use_points, ...where } : null
  const q = useQuery({ queryKey: ['quote', cart?.store.slug, body, logged], enabled: !!cart, queryFn: () => api<{ data: Quote }>(`/delivery/lojas/${cart!.store.slug}/cotacao`, { method: 'POST', body }), placeholderData: keepPreviousData, refetchInterval: 60_000, retry: (n, e) => n < 1 && !(e instanceof ApiError) })
  return { ...q, quote: q.error ? null : q.data?.data ?? null, body }
}

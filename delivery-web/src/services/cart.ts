import { create } from 'zustand'
import { persist } from 'zustand/middleware'
import type { Product } from './types'

export interface CartItem { key: string; product_id: number; name: string; photo: string | null; qty: number; options: Record<number, number>; labels: string[]; note: string; unit_cents: number }
export interface Cart { store: { slug: string; name: string }; items: CartItem[]; coupon: string; use_points: boolean; kind: 'delivery' | 'pickup' | null; request_key: string }

/**
 * Sacola guardada neste aparelho. Cada pedido é de uma loja só, então existe uma sacola ativa; o formato por loja já
 * permite várias no futuro. O preço daqui é só uma prévia: quem calcula é o servidor.
 */
interface CartState {
  carts: Record<string, Cart>; active: string | null
  add: (store: Cart['store'], item: Omit<CartItem, 'key'>, clearOther?: boolean) => boolean
  load: (store: Cart['store'], items: Omit<CartItem, 'key'>[]) => void
  qty: (key: string, qty: number) => void
  patch: (v: Partial<Pick<Cart, 'coupon' | 'use_points' | 'kind'>>) => void
  renew: () => void
  clear: () => void
}

const newKey = () => (typeof crypto !== 'undefined' && 'randomUUID' in crypto ? crypto.randomUUID() : `${Date.now()}-${Math.random().toString(36).slice(2, 12)}`)
const itemKey = (i: Omit<CartItem, 'key'>) => `${i.product_id}|${Object.entries(i.options).sort().map(([k, v]) => `${k}x${v}`).join(',')}|${i.note}`
const fresh = (store: Cart['store']): Cart => ({ store, items: [], coupon: '', use_points: false, kind: null, request_key: newKey() })

export const useCart = create<CartState>()(persist((set, get) => {
  /** Mudou a sacola, muda o número do pedido: só o toque repetido usa o mesmo. */
  const change = (f: (c: Cart) => Partial<Cart>) => set((s) => { const c = s.active ? s.carts[s.active] : null; return c ? { carts: { ...s.carts, [s.active!]: { ...c, ...f(c), request_key: newKey() } } } : {} })
  return {
    carts: {}, active: null,
    add: (store, item, clearOther = false) => {
      const { active, carts } = get()
      if (active && active !== store.slug && carts[active]?.items.length && !clearOther) return false
      const c = carts[store.slug] ?? fresh(store)
      const key = itemKey(item)
      const had = c.items.find((i) => i.key === key)
      const items = had ? c.items.map((i) => (i.key === key ? { ...i, qty: Math.min(99, i.qty + item.qty), unit_cents: item.unit_cents } : i)) : [...c.items, { ...item, key }]
      set({ carts: { [store.slug]: { ...c, store, items, request_key: newKey() } }, active: store.slug })
      return true
    },
    load: (store, items) => set({ carts: { [store.slug]: { ...fresh(store), items: items.map((i) => ({ ...i, key: itemKey(i) })) } }, active: store.slug }),
    qty: (key, qty) => change((c) => ({ items: qty > 0 ? c.items.map((i) => (i.key === key ? { ...i, qty: Math.min(99, qty) } : i)) : c.items.filter((i) => i.key !== key) })),
    patch: (v) => change(() => v),
    renew: () => change(() => ({})),
    clear: () => set({ carts: {}, active: null }),
  }
}, { name: 'dl-cart' }))

export const useActiveCart = () => useCart((s) => { const c = s.active ? s.carts[s.active] : null; return c?.items.length ? c : null })
export const cartCount = (c: Cart | null) => c?.items.reduce((n, i) => n + i.qty, 0) ?? 0
export const cartTotal = (c: Cart | null) => c?.items.reduce((n, i) => n + i.qty * i.unit_cents, 0) ?? 0
export const cartBody = (c: Cart) => c.items.map((i) => ({ product_id: i.product_id, qty: i.qty, options: i.options, note: i.note || null }))

/** Mesma conta do servidor (Engine/Pricing), só para mostrar o preço enquanto a pessoa escolhe. */
export function unitPrice(p: Pick<Product, 'price_cents' | 'promo_cents' | 'groups'>, picked: Record<number, number>): number {
  return p.groups.reduce((total, g) => {
    const on = g.options.filter((o) => picked[o.id])
    const n = on.reduce((s, o) => s + picked[o.id]!, 0)
    const sum = on.reduce((s, o) => s + picked[o.id]! * o.price_cents, 0)
    return total + (g.pricing === 'max' ? Math.max(0, ...on.map((o) => o.price_cents)) : g.pricing === 'average' ? (n ? Math.round(sum / n) : 0) : sum)
  }, p.promo_cents ?? p.price_cents)
}

import { useQuery } from '@tanstack/react-query'
import { Baby, Bike, BookOpen, Gamepad2, Gem, Guitar, Hammer, Laptop, Package, PawPrint, Refrigerator, Shirt, Smartphone, Sofa, Wrench, type LucideIcon } from 'lucide-react'
import { api } from '@/services/api'
import type { Card, Catalog } from '@/types'

export const brl = (cents: number) => (cents / 100).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL', maximumFractionDigits: cents % 100 ? 2 : 0 })

/** Preço como aparece no cartão: valor, "Gambira", "Doação" ou "A combinar". */
export function priceText(c: Pick<Card, 'deal' | 'price_cents'>): string {
  if (c.deal === 'donation') return 'Doação'
  if (c.deal === 'trade') return 'Gambira'
  if (c.price_cents) return brl(c.price_cents)
  return 'A combinar'
}

export function ago(iso: string | null): string {
  if (!iso) return ''
  const m = (Date.now() - new Date(iso).getTime()) / 60000
  if (m < 60) return `há ${Math.max(1, Math.floor(m))} min`
  if (m < 1440) return `há ${Math.floor(m / 60)} h`
  if (m < 2880) return 'ontem'
  return new Date(iso).toLocaleDateString('pt-BR', { day: '2-digit', month: 'short' })
}

export function useCatalog() {
  return useQuery({ queryKey: ['catalog'], queryFn: () => api<{ data: Catalog }>('/gambiras/catalog'), staleTime: 30 * 60_000 }).data?.data
}

// Só os ícones das categorias (importar a biblioteca inteira pesaria no site)
const ICONS: Record<string, LucideIcon> = { Baby, Bike, BookOpen, Gamepad2, Gem, Guitar, Hammer, Laptop, Package, PawPrint, Refrigerator, Shirt, Smartphone, Sofa, Wrench }

/** Ícone da categoria pelo nome gravado no banco (cai em "Package" se não existir). */
export function CatIcon({ name, size = 24, className = '' }: { name: string; size?: number; className?: string }) {
  const I = ICONS[name] ?? Package
  return <I size={size} className={className} aria-hidden="true" />
}

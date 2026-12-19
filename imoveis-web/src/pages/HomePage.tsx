import { useEffect } from 'react'
import { Link } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { ArrowRight, Building, Building2, ChevronRight, Home, KeyRound, LandPlot, ShieldCheck, Trees } from 'lucide-react'
import { api } from '@/services/api'
import { SearchBox } from '@/components/SearchBox'
import { CardSkeleton, PropertyCard } from '@/components/PropertyCard'
import type { Card } from '@/types'

interface HomeData { featured: Card[]; recent_sale: Card[]; recent_rent: Card[]; cities: { id: number; name: string; uf: string | null; n: number }[]; totals: { sale: number; rent: number } }

function Row({ title, items, more, loading }: { title: string; items: Card[]; more: string; loading?: boolean }) {
  if (!loading && items.length === 0) return null
  return (
    <section className="mx-auto max-w-7xl px-4">
      <div className="mb-4 flex items-end justify-between"><h2 className="text-2xl font-black tracking-tight">{title}</h2><Link to={more} className="flex items-center gap-1 text-sm font-bold hover:underline">Ver todos <ChevronRight size={16} /></Link></div>
      <div className="-mx-4 flex snap-x snap-mandatory gap-4 overflow-x-auto px-4 pb-2 [scrollbar-width:thin]">
        {(loading ? Array.from({ length: 4 }) : items).map((p, i) => <div key={(p as Card | undefined)?.id ?? i} className="w-[300px] shrink-0 snap-start sm:w-[340px]">{p ? <PropertyCard p={p as Card} /> : <CardSkeleton />}</div>)}
      </div>
    </section>
  )
}

const shortcuts = [
  { to: '/alugar?types=apartment', label: 'Apartamentos para alugar', icon: Building },
  { to: '/comprar?types=house&types=condo_house', label: 'Casas à venda', icon: Home },
  { to: '/alugar?types=kitnet', label: 'Kitnets e studios', icon: KeyRound },
  { to: '/comprar?types=land', label: 'Lotes e terrenos', icon: LandPlot },
  { to: '/comprar?types=farm', label: 'Chácaras', icon: Trees },
  { to: '/alugar?types=commercial', label: 'Salas e lojas', icon: Building2 },
]

export function HomePage() {
  const q = useQuery({ queryKey: ['home'], queryFn: () => api<{ data: HomeData }>('/imoveis/home') })
  const h = q.data?.data
  useEffect(() => { document.title = 'Imóveis da Quebrada — comprar e alugar no DF e Entorno' }, [])

  return (
    <div className="space-y-14 pb-6">
      <section className="relative overflow-hidden bg-ink text-paper">
        <div className="absolute inset-0 opacity-90" style={{ background: 'radial-gradient(1200px 500px at 85% -10%, #FFD500 0%, rgba(255,213,0,0.25) 35%, transparent 60%), radial-gradient(900px 400px at -10% 120%, #3a3a3a 0%, transparent 60%)' }} aria-hidden="true" />
        <div className="relative mx-auto max-w-7xl px-4 pb-14 pt-12 sm:pb-20 sm:pt-16">
          <p className="text-sm font-extrabold uppercase tracking-widest text-brand">DF e Entorno</p>
          <h1 className="mt-2 max-w-3xl text-4xl font-black leading-[1.05] tracking-tight sm:text-6xl">Seu próximo endereço está na quebrada.</h1>
          <p className="mt-3 max-w-2xl text-lg text-neutral-300">Casas, apartamentos, kitnets e lotes para comprar e alugar, direto com proprietários, corretores e imobiliárias.</p>
          {h && <p className="mt-2 text-sm text-neutral-400">{h.totals.sale.toLocaleString('pt-BR')} à venda · {h.totals.rent.toLocaleString('pt-BR')} para alugar</p>}
          <div className="mt-8 max-w-4xl"><SearchBox /></div>
        </div>
      </section>

      <section className="mx-auto max-w-7xl px-4" aria-label="Atalhos">
        <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
          {shortcuts.map(({ to, label, icon: Icon }) => (
            <li key={to}><Link to={to} className="flex h-full flex-col gap-2 rounded-2xl bg-mist p-4 font-bold hover:bg-brand"><Icon size={26} />{label}</Link></li>
          ))}
        </ul>
      </section>

      <Row title="Destaques" items={h?.featured ?? []} more="/comprar" loading={q.isLoading} />
      <Row title="Novos para alugar" items={h?.recent_rent ?? []} more="/alugar?sort=recent" loading={q.isLoading} />
      <Row title="Novos à venda" items={h?.recent_sale ?? []} more="/comprar?sort=recent" loading={q.isLoading} />

      {h && h.cities.length > 0 && (
        <section className="mx-auto max-w-7xl px-4">
          <h2 className="mb-4 text-2xl font-black tracking-tight">Imóveis por cidade</h2>
          <ul className="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-4">
            {h.cities.map((c) => (
              <li key={c.id}><Link to={`/comprar?municipality_id=${c.id}`} className="flex items-center justify-between rounded-xl border border-neutral-200 px-4 py-3 hover:border-ink"><span className="font-semibold">{c.name}{c.uf ? ` - ${c.uf}` : ''}</span><span className="text-sm text-neutral-500">{c.n}</span></Link></li>
            ))}
          </ul>
        </section>
      )}

      {q.isSuccess && h && h.totals.sale + h.totals.rent === 0 && (
        <section className="mx-auto max-w-3xl px-4 text-center">
          <h2 className="text-2xl font-black">Os primeiros anúncios estão chegando.</h2>
          <p className="mt-2 text-neutral-600">Tem um imóvel para vender ou alugar? Seja um dos primeiros a anunciar.</p>
        </section>
      )}

      <section className="mx-auto grid max-w-7xl gap-4 px-4 lg:grid-cols-2">
        <Link to="/anunciar" className="group flex items-center gap-5 rounded-3xl bg-brand p-6 sm:p-8">
          <Building2 size={48} className="shrink-0" />
          <span><span className="block text-2xl font-black">Anuncie seu imóvel</span><span className="mt-1 block">Proprietário, corretor ou imobiliária. Fotos otimizadas automaticamente e contatos direto no seu painel.</span><span className="mt-2 flex items-center gap-1 font-bold group-hover:underline">Começar <ArrowRight size={16} /></span></span>
        </Link>
        <Link to="/seguranca" className="group flex items-center gap-5 rounded-3xl bg-ink p-6 text-paper sm:p-8">
          <ShieldCheck size={48} className="shrink-0 text-brand" />
          <span><span className="block text-2xl font-black">Negócio seguro</span><span className="mt-1 block text-neutral-300">Todo anúncio passa por conferência antes de ir ao ar. Nunca pague sinal antes de visitar o imóvel.</span><span className="mt-2 flex items-center gap-1 font-bold text-brand group-hover:underline">Dicas contra golpes <ArrowRight size={16} /></span></span>
        </Link>
      </section>
    </div>
  )
}

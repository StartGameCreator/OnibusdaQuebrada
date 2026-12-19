import { useEffect, type ReactNode } from 'react'
import { Link } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { BadgeCheck, Calculator, ChevronRight, ClipboardCheck, Eye, MessageSquareLock, Plus, ShieldCheck, Table2 } from 'lucide-react'
import { api } from '@/services/api'
import { CarCard, CardSkeleton } from '@/components/CarCard'
import { QuickSearch } from '@/components/QuickSearch'
import { useCatalog } from '@/lib'
import { EventCard } from '@/components/EventCard'
import type { Advertiser, Card, EventCard as Ev } from '@/types'

interface Home { featured: Card[]; recent: Card[]; motorcycles: Card[]; cheap: Card[]; dealers: (Advertiser & { stock: number })[]; brand_counts: Record<string, number>; total: number }

const BODIES = [['suv', 'SUV'], ['hatch', 'Hatch'], ['sedan', 'Sedã'], ['pickup', 'Picape'], ['minivan', 'Minivan']] as const
const RANGES = [[0, 30000, 'Até R$ 30 mil'], [30000, 50000, 'R$ 30 a 50 mil'], [50000, 80000, 'R$ 50 a 80 mil'], [80000, 120000, 'R$ 80 a 120 mil'], [120000, 0, 'Acima de R$ 120 mil']] as const

function Row({ title, to, items, loading }: { title: string; to: string; items?: Card[]; loading: boolean }) {
  if (!loading && !items?.length) return null
  return (
    <section className="mx-auto max-w-7xl px-3 sm:px-4">
      <div className="mb-3 flex items-end justify-between"><h2 className="text-2xl font-black tracking-tight">{title}</h2><Link to={to} className="flex items-center text-sm font-bold hover:underline">Ver todos <ChevronRight size={16} /></Link></div>
      <div className="-mx-3 flex snap-x gap-3 overflow-x-auto px-3 pb-2 sm:mx-0 sm:grid sm:grid-cols-2 sm:overflow-visible sm:px-0 lg:grid-cols-4">
        {loading ? Array.from({ length: 4 }, (_, i) => <div key={i} className="w-[78vw] shrink-0 snap-start sm:w-auto"><CardSkeleton /></div>)
          : items!.slice(0, 8).map((c) => <div key={c.id} className="w-[78vw] shrink-0 snap-start sm:w-auto"><CarCard c={c} /></div>)}
      </div>
    </section>
  )
}

function Tool({ to, icon, title, text }: { to: string; icon: ReactNode; title: string; text: string }) {
  return <Link to={to} className="flex gap-3 rounded-2xl bg-white p-4 ring-1 ring-black/5 hover:ring-ink"><span className="grid size-11 shrink-0 place-items-center rounded-xl bg-brand">{icon}</span><span><b className="block">{title}</b><span className="text-sm text-neutral-600">{text}</span></span></Link>
}

export function HomePage() {
  const c = useCatalog()
  const q = useQuery({ queryKey: ['home'], queryFn: () => api<{ data: Home }>('/carangos/home') })
  const h = q.data?.data
  useEffect(() => { document.title = 'Carangos da Quebrada — carros, motos e utilitários no DF e Entorno' }, [])
  const popular = c?.brands.filter((b) => b.popular) ?? []
  const events = useQuery({ queryKey: ['events', 'home'], queryFn: () => api<{ data: Ev[] }>('/carangos/events?when=upcoming&per_page=4') })

  return (
    <div className="space-y-12 pb-6">
      <section className="relative overflow-hidden bg-brand">
        <svg aria-hidden="true" className="pointer-events-none absolute -right-24 bottom-0 hidden h-72 text-ink/10 lg:block" viewBox="0 0 32 32"><path d="M4.5 20.5v-3.2c0-.7.4-1.2 1-1.4l2.8-1 3-4.1c.4-.5.9-.8 1.5-.8h7.6c.6 0 1.1.3 1.5.7l3.3 4 2.4.8c.6.2 1 .8 1 1.4v3.6z" fill="currentColor" /></svg>
        <div className="relative mx-auto flex max-w-7xl flex-col gap-6 px-3 pb-10 pt-8 sm:px-4">
          <div>
            <h1 className="max-w-2xl text-4xl font-black leading-[1.05] tracking-tight sm:text-5xl">Seu próximo carango tá aqui na quebrada.</h1>
            <p className="mt-2 max-w-xl text-lg">Carros, motos e utilitários de particulares e revendas do DF e Entorno{h ? ` · ${h.total.toLocaleString('pt-BR')} ofertas no ar` : ''}.</p>
          </div>
          <QuickSearch />
        </div>
      </section>

      {popular.length > 0 && (
        <section className="mx-auto max-w-7xl px-3 sm:px-4">
          <h2 className="mb-3 text-2xl font-black tracking-tight">Marcas mais buscadas</h2>
          <div className="grid grid-cols-3 gap-2 sm:grid-cols-4 lg:grid-cols-6">
            {popular.map((b) => (
              <Link key={b.slug} to={`/comprar?brand=${b.slug}${b.types.includes('car') ? '' : '&type=motorcycle'}`} className="flex flex-col items-center justify-center gap-1 rounded-2xl bg-white p-3 text-center ring-1 ring-black/5 hover:ring-ink">
                <span className="grid size-11 place-items-center rounded-full bg-ink text-base font-black text-brand" aria-hidden="true">{b.name.slice(0, 2).toUpperCase()}</span>
                <span className="text-sm font-bold">{b.name}</span>
                <span className="text-[11px] text-neutral-500">{h?.brand_counts[String(b.id)] ? `${h.brand_counts[String(b.id)]} ofertas` : ' '}</span>
              </Link>
            ))}
          </div>
        </section>
      )}

      <section className="mx-auto grid max-w-7xl gap-6 px-3 sm:px-4 lg:grid-cols-2">
        <div>
          <h2 className="mb-3 text-xl font-black">Do seu jeito</h2>
          <div className="flex flex-wrap gap-2">{BODIES.map(([k, v]) => <Link key={k} to={`/comprar?type=car&body[]=${k}`} className="chip min-h-11 px-4 text-[15px] font-bold hover:border-ink">{v}</Link>)}<Link to="/comprar?type=car&transmission[]=automatic&transmission[]=cvt" className="chip min-h-11 px-4 text-[15px] font-bold hover:border-ink">Automático</Link><Link to="/comprar?trade=1" className="chip min-h-11 px-4 text-[15px] font-bold hover:border-ink">Aceita troca</Link></div>
        </div>
        <div>
          <h2 className="mb-3 text-xl font-black">Cabe no bolso</h2>
          <div className="flex flex-wrap gap-2">{RANGES.map(([a, b, t]) => <Link key={t} to={`/comprar?type=car${a ? `&price_min=${a}` : ''}${b ? `&price_max=${b}` : ''}`} className="chip min-h-11 px-4 text-[15px] font-bold hover:border-ink">{t}</Link>)}</div>
        </div>
      </section>

      <Row title="Destaques" to="/comprar" items={h?.featured} loading={q.isLoading} />
      <Row title="Carros que acabaram de chegar" to="/carros?sort=recent" items={h?.recent} loading={q.isLoading} />

      <section className="mx-auto max-w-7xl px-3 sm:px-4">
        <div className="grid items-center gap-6 rounded-3xl bg-ink p-6 text-paper sm:p-10 lg:grid-cols-[1.3fr_1fr]">
          <div>
            <h2 className="text-3xl font-black tracking-tight">Vender seu carango é de graça.</h2>
            <p className="mt-2 text-neutral-300">Anuncie com fotos, receba propostas no painel ou no WhatsApp sem expor seu número na página e marque como vendido quando fechar. Revenda com CNPJ conferido ganha página própria.</p>
            <Link to="/vender" className="btn-primary mt-5"><Plus size={18} /> Vender meu veículo</Link>
          </div>
          <ul className="space-y-3 text-sm">
            <li className="flex gap-3"><Eye className="shrink-0 text-brand" /> Número escondido: o comprador clica e o WhatsApp abre com a mensagem pronta.</li>
            <li className="flex gap-3"><MessageSquareLock className="shrink-0 text-brand" /> Propostas com valor, carro na troca e interesse em financiar chegam organizadas.</li>
            <li className="flex gap-3"><ShieldCheck className="shrink-0 text-brand" /> Placa completa nunca aparece: só o final, pra rodízio e IPVA.</li>
          </ul>
        </div>
      </section>

      <section className="mx-auto max-w-7xl px-3 sm:px-4">
        <div className="rounded-3xl bg-white p-5 ring-1 ring-black/5 sm:p-6">
          <div className="mb-3 flex flex-wrap items-end gap-2"><div className="mr-auto"><p className="text-xs font-extrabold uppercase tracking-[0.2em] text-neutral-500">Agenda dos Antigos</p><h2 className="text-2xl font-black tracking-tight">Próximos encontros de antigos</h2></div><Link to="/antigos/divulgar" className="text-sm font-bold underline">Divulgar evento</Link><Link to="/antigos" className="flex items-center text-sm font-bold hover:underline">Ver agenda <ChevronRight size={16} /></Link></div>
          {events.data && events.data.data.length === 0 ? <p className="text-neutral-600">Nenhum encontro marcado ainda. Organiza um? <Link to="/antigos/divulgar" className="font-bold underline">Divulgue de graça</Link>.</p>
            : <div className="grid gap-3 lg:grid-cols-2">{events.data?.data.map((e) => <EventCard key={e.id} e={e} compact />)}</div>}
        </div>
      </section>

      <Row title="Motos" to="/motos" items={h?.motorcycles} loading={q.isLoading} />
      <Row title="Mais em conta" to="/carros?sort=price_asc" items={h?.cheap} loading={q.isLoading} />

      {!!h?.dealers.length && (
        <section className="mx-auto max-w-7xl px-3 sm:px-4">
          <div className="mb-3 flex items-end justify-between"><h2 className="text-2xl font-black tracking-tight">Revendas da quebrada</h2><Link to="/revendas" className="flex items-center text-sm font-bold hover:underline">Ver todas <ChevronRight size={16} /></Link></div>
          <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            {h.dealers.map((d) => <Link key={d.user_id} to={d.url_path!} className="rounded-2xl bg-white p-4 ring-1 ring-black/5 hover:ring-ink"><span className="flex items-center gap-1 font-black">{d.name}<BadgeCheck size={16} className="text-[#0a7d1b]" /></span><span className="block text-sm text-neutral-600">{d.city}</span><span className="mt-2 block text-sm font-bold">{d.stock} veículo(s) no estoque</span></Link>)}
          </div>
        </section>
      )}

      <section className="mx-auto grid max-w-7xl gap-3 px-3 sm:grid-cols-3 sm:px-4">
        <Tool to="/financiamento" icon={<Calculator />} title="Simular financiamento" text="Veja parcela, juros e total com a taxa que o banco te ofereceu." />
        <Tool to="/tabela-fipe" icon={<Table2 />} title="Tabela FIPE" text="Preço médio de referência por marca, modelo e ano." />
        <Tool to="/compra-segura" icon={<ClipboardCheck />} title="Compra segura" text="Checklist antes de pagar: documento, vistoria e golpes comuns." />
      </section>
    </div>
  )
}

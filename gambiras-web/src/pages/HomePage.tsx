import { useEffect } from 'react'
import { Link } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { ArrowRight, Camera, ChevronRight, Gift, Handshake, MessageCircle, Repeat2, ShieldCheck, Wrench } from 'lucide-react'
import { api } from '@/services/api'
import { CardSkeleton, ListingCard } from '@/components/ListingCard'
import { CatIcon, useCatalog } from '@/lib'
import type { Card } from '@/types'

interface HomeData { recent: Card[]; trades: Card[]; donations: Card[]; services: Card[]; total: number }

function Row({ title, icon: Icon, items, more, tone = '' }: { title: string; icon: typeof Gift; items: Card[]; more: string; tone?: string }) {
  if (items.length === 0) return null
  return (
    <section className={`rounded-3xl p-4 sm:p-6 ${tone}`}>
      <div className="mb-3 flex items-end justify-between"><h2 className="flex items-center gap-2 text-xl font-black tracking-tight sm:text-2xl"><Icon /> {title}</h2><Link to={more} className="flex items-center gap-1 text-sm font-bold hover:underline">Ver todos <ChevronRight size={16} /></Link></div>
      <div className="-mx-4 flex snap-x gap-3 overflow-x-auto px-4 pb-1 [scrollbar-width:thin] sm:-mx-6 sm:px-6">
        {items.map((c) => <div key={c.id} className="w-44 shrink-0 snap-start sm:w-52"><ListingCard c={c} /></div>)}
      </div>
    </section>
  )
}

export function HomePage() {
  const c = useCatalog()
  const q = useQuery({ queryKey: ['home'], queryFn: () => api<{ data: HomeData }>('/gambiras/home') })
  const h = q.data?.data
  useEffect(() => { document.title = 'Gambiras da Quebrada — compra, vende, troca e desapega' }, [])

  return (
    <div className="mx-auto max-w-7xl space-y-8 px-3 py-6 sm:px-4">
      <section className="relative overflow-hidden rounded-3xl bg-ink p-6 text-paper sm:p-10">
        <div aria-hidden="true" className="absolute -right-10 -top-10 size-72 rounded-full bg-brand/20 blur-2xl" />
        <p className="text-sm font-extrabold uppercase tracking-widest text-brand">Classificados da quebrada</p>
        <h1 className="mt-2 max-w-3xl text-4xl font-black leading-[1.05] tracking-tight sm:text-6xl">O que pra você encosta, pra alguém aqui perto é <span className="text-brand">achado</span>.</h1>
        <p className="mt-3 max-w-2xl text-lg text-neutral-300">Vende, faz gambira (troca) ou desapega de graça. Com chat no site, proposta, avaliação e ponto de encontro seguro perto do terminal de ônibus.</p>
        <div className="mt-6 flex flex-wrap gap-2">
          <Link to="/anunciar" className="inline-flex min-h-12 items-center gap-2 rounded-xl bg-brand px-5 font-extrabold text-ink"><Camera size={20} /> Anunciar grátis</Link>
          <Link to="/busca?deal=trade" className="inline-flex min-h-12 items-center gap-2 rounded-xl border-2 border-brand px-5 font-extrabold text-brand"><Repeat2 size={20} /> Ver gambiras</Link>
        </div>
        {h && h.total > 0 && <p className="mt-4 text-sm text-neutral-400">{h.total.toLocaleString('pt-BR')} anúncios no ar agora</p>}
      </section>

      {c && (
        <section aria-labelledby="cat-h">
          <h2 id="cat-h" className="sr-only">Categorias</h2>
          <ul className="grid grid-cols-3 gap-2 sm:grid-cols-5 lg:grid-cols-8">
            {c.categories.map((k) => (
              <li key={k.slug}><Link to={`/categoria/${k.slug}`} className="flex h-full flex-col items-center gap-2 rounded-2xl bg-white p-3 text-center text-xs font-bold ring-1 ring-black/5 hover:bg-brand"><span className="grid size-11 place-items-center rounded-full bg-mist"><CatIcon name={k.icon} /></span>{k.name}</Link></li>
            ))}
          </ul>
        </section>
      )}

      <Row title="Gambiras da semana" icon={Repeat2} items={h?.trades ?? []} more="/busca?deal=trade" tone="bg-brand" />
      <Row title="Desapega: de graça" icon={Gift} items={h?.donations ?? []} more="/busca?deal=donation" tone="bg-[#0aac23]/10" />
      <Row title="Serviços da quebrada" icon={Wrench} items={h?.services ?? []} more="/busca?deal=service" tone="bg-[#6a4ce2]/10" />

      <section aria-labelledby="rec-h">
        <div className="mb-3 flex items-end justify-between"><h2 id="rec-h" className="text-2xl font-black tracking-tight">Acabou de entrar</h2><Link to="/busca" className="flex items-center gap-1 text-sm font-bold hover:underline">Ver tudo <ChevronRight size={16} /></Link></div>
        <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
          {q.isLoading ? Array.from({ length: 10 }).map((_, i) => <CardSkeleton key={i} />) : h?.recent.map((x) => <ListingCard key={x.id} c={x} />)}
        </div>
        {q.isSuccess && h?.total === 0 && <div className="rounded-3xl bg-white p-10 text-center"><p className="text-xl font-black">Os primeiros anúncios estão chegando.</p><p className="mt-1 text-neutral-600">Tem algo parado em casa? Seja o primeiro a anunciar.</p><Link to="/anunciar" className="btn-dark mt-4">Anunciar grátis</Link></div>}
      </section>

      <section aria-labelledby="como-h" className="rounded-3xl bg-white p-6 ring-1 ring-black/5">
        <h2 id="como-h" className="text-2xl font-black">Como funciona uma gambira</h2>
        <ol className="mt-4 grid gap-4 sm:grid-cols-4">
          {[[Camera, 'Anuncia', 'Foto do celular, título e o que você topa receber. Grátis.'], [MessageCircle, 'Conversa', 'Chat aqui no site, com proposta de preço ou de troca.'], [Handshake, 'Encontra', 'Em lugar movimentado: sugerimos o terminal de ônibus mais perto.'], [ShieldCheck, 'Avalia', 'Depois do negócio, um avalia o outro. Confiança conta.']]
            .map(([I, t, d], i) => { const Icon = I as typeof Camera; return <li key={i} className="flex gap-3"><span className="grid size-10 shrink-0 place-items-center rounded-full bg-brand"><Icon size={20} /></span><span><b className="block">{i + 1}. {t as string}</b><span className="text-sm text-neutral-600">{d as string}</span></span></li> })}
        </ol>
        <Link to="/seguranca" className="mt-4 inline-flex items-center gap-1 font-bold hover:underline">Dicas de negócio seguro <ArrowRight size={16} /></Link>
      </section>
    </div>
  )
}

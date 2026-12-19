import { useState } from 'react'
import { Link, useNavigate } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { ArrowRight, CalendarClock, Camera, LocateFixed, Scissors, ShoppingBag, Users } from 'lucide-react'
import { api } from '@/services/api'
import type { Post, Product, ShopCard as Shop } from '@/services/types'
import { PostTile, ProductCard, ShopCard } from '@/components/Cards'
import { PostViewer } from '@/components/PostViewer'
import { Empty, ErrorNote, SectionTitle, Spinner } from '@/components/Ui'

interface Home { shops: Shop[]; shops_total: number; products: Product[]; feed: Post[] }

function Hero() {
  const nav = useNavigate()
  const [q, setQ] = useState('')
  const [locating, setLocating] = useState(false)
  const near = () => {
    if (!('geolocation' in navigator)) { nav('/barbearias'); return }
    setLocating(true)
    navigator.geolocation.getCurrentPosition((p) => { setLocating(false); nav(`/barbearias?lat=${p.coords.latitude.toFixed(4)}&lng=${p.coords.longitude.toFixed(4)}`) },
      () => { setLocating(false); nav('/barbearias') }, { timeout: 8000, maximumAge: 300000 })
  }
  return (
    <section className="grain relative overflow-hidden bg-ink text-cream">
      <svg className="pointer-events-none absolute -right-24 top-1/2 hidden h-[34rem] w-[34rem] -translate-y-1/2 text-brand/10 lg:block" viewBox="0 0 200 200" aria-hidden>
        <g fill="none" stroke="currentColor" strokeWidth="5" strokeLinecap="round"><circle cx="62" cy="140" r="24" /><circle cx="138" cy="140" r="24" /><path d="M80 122 160 30M120 122 40 30" /></g>
      </svg>
      <div className="relative mx-auto grid max-w-7xl gap-12 px-4 py-16 md:py-24 lg:grid-cols-[1.2fr_1fr] lg:items-center">
        <div className="rise">
          <p className="kicker flex items-center gap-3 text-brand"><span className="h-px w-10 bg-brand" aria-hidden />Barbearias da quebrada · DF e Entorno</p>
          <h1 className="display mt-5 text-[3.2rem] font-bold leading-[0.92] sm:text-7xl lg:text-[5.5rem]">
            Corte na régua.<br /><span className="text-brand">Horário</span> na mão.
          </h1>
          <p className="mt-6 max-w-lg text-lg text-cream/75">Ache a barbearia perto de você, marque o horário com o seu barbeiro, entre na fila pelo celular e mostre o resultado no feed.</p>
          <form className="mt-8 flex max-w-xl flex-col gap-2 sm:flex-row" onSubmit={(e) => { e.preventDefault(); nav(`/barbearias${q.trim() ? `?q=${encodeURIComponent(q.trim())}` : ''}`) }}>
            <input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Barbearia ou bairro" aria-label="Barbearia ou bairro"
              className="min-h-12 flex-1 border border-white/15 bg-white/5 px-4 text-cream placeholder:text-cream/40 outline-none focus:border-brand" />
            <button type="submit" className="btn-brass min-h-12">Buscar</button>
          </form>
          <button type="button" onClick={near} className="mt-3 inline-flex items-center gap-2 text-sm text-cream/70 hover:text-brand"><LocateFixed className="h-4 w-4" />{locating ? 'Pegando sua localização…' : 'Barbearias perto de mim'}</button>
        </div>
        <div className="rise relative hidden lg:block" style={{ animationDelay: '120ms' }}>
          <div className="relative ml-auto w-80 border border-white/10 bg-coal p-6 shadow-2xl">
            <p className="kicker text-brand">Seu horário</p>
            <p className="display mt-2 text-3xl font-bold">Sáb · 10:30</p>
            <div className="mt-4 space-y-2 text-sm text-cream/80">
              <p className="flex justify-between"><span>Corte degradê</span><span>40 min</span></p>
              <p className="flex justify-between"><span>Barba na toalha quente</span><span>20 min</span></p>
            </div>
            <div className="mt-5 h-1.5 pole" aria-hidden />
            <p className="mt-4 text-xs text-cream/50">Exemplo de como o horário aparece para você.</p>
          </div>
          <div className="absolute -left-2 bottom-[-2rem] w-64 border border-white/10 bg-ink/95 p-5 shadow-2xl">
            <p className="kicker text-brand">Fila pelo celular</p>
            <p className="display mt-1 text-5xl font-bold">Nº 07</p>
            <p className="text-sm text-cream/70">Acompanhe a sua vez sem ficar na porta.</p>
          </div>
        </div>
      </div>
      <div className="h-2 pole" aria-hidden />
    </section>
  )
}

const STEPS = [
  { icon: Scissors, t: 'Escolha a barbearia', d: 'Fotos, barbeiros, serviços com preço e avaliações de quem foi atendido.' },
  { icon: CalendarClock, t: 'Marque ou entre na fila', d: 'Horário com o barbeiro que você quer, ou fila pelo celular quando ela estiver aberta.' },
  { icon: Camera, t: 'Poste o resultado', d: 'Seu corte no feed, com o selo de verificado quando foi feito com horário marcado aqui.' },
]

export function HomePage() {
  const q = useQuery({ queryKey: ['bb-home'], queryFn: () => api<{ data: Home }>('/barbeiros/inicio', { auth: true }) })
  const [post, setPost] = useState<Post | null>(null)
  const h = q.data?.data
  return (
    <>
      <Hero />
      <section className="border-b border-line bg-cream">
        <ol className="mx-auto grid max-w-7xl gap-px bg-line md:grid-cols-3">
          {STEPS.map((s, i) => { const Icon = s.icon; return (
            <li key={s.t} className="flex gap-4 bg-cream p-6 md:p-8"><span className="display text-4xl font-bold text-brand-strong">0{i + 1}</span>
              <div><p className="display flex items-center gap-2 text-lg font-semibold"><Icon className="h-4 w-4" aria-hidden />{s.t}</p><p className="mt-1 text-sm text-neutral-600">{s.d}</p></div></li>) })}
        </ol>
      </section>

      <section className="mx-auto max-w-7xl px-4 py-16">
        <SectionTitle kicker="Na sua quebrada" title="Barbearias" action={<Link to="/barbearias" className="btn-line btn-sm">Ver todas <ArrowRight className="h-4 w-4" /></Link>} />
        {q.isLoading ? <Spinner /> : q.error ? <ErrorNote error={q.error} /> : h!.shops.length ? (
          <div className="grid gap-5 sm:grid-cols-2 lg:grid-cols-4">{h!.shops.map((s) => <ShopCard key={s.id} s={s} />)}</div>
        ) : <Empty title="As primeiras barbearias estão chegando">Tem uma barbearia? <Link to="/para-barbearias" className="font-semibold underline">Cadastre grátis</Link> e apareça aqui.</Empty>}
      </section>

      <section className="grain bg-ink py-16 text-cream">
        <div className="mx-auto max-w-7xl px-4">
          <div className="mb-6 flex flex-wrap items-end justify-between gap-3">
            <div><p className="kicker text-brand">Feed de cortes</p><h2 className="display mt-1 text-3xl font-bold md:text-4xl">O corte da quebrada</h2></div>
            <div className="flex gap-2"><Link to="/feed/novo" className="btn-brass btn-sm"><Camera className="h-4 w-4" />Postar meu corte</Link><Link to="/feed" className="btn-line btn-sm text-cream">Ver o feed</Link></div>
          </div>
          {h && h.feed.length ? <div className="grid grid-cols-2 gap-1.5 sm:grid-cols-3 lg:grid-cols-6">{h.feed.slice(0, 6).map((p) => <PostTile key={p.id} p={p} onOpen={setPost} />)}</div>
            : !q.isLoading && <p className="border border-white/10 p-8 text-center text-cream/60">Ainda não tem corte no feed. Seja o primeiro a postar.</p>}
        </div>
      </section>

      {h && h.products.length > 0 && (
        <section className="mx-auto max-w-7xl px-4 py-16">
          <SectionTitle kicker="Loja Barbeiros" title="Barba, cabelo e cuidado" action={<Link to="/loja" className="btn-line btn-sm"><ShoppingBag className="h-4 w-4" />Ir para a loja</Link>} />
          <div className="grid grid-cols-2 gap-4 md:grid-cols-4">{h.products.slice(0, 4).map((p) => <ProductCard key={p.id} p={p} />)}</div>
        </section>
      )}

      <section className="mx-auto max-w-7xl px-4 pb-20 pt-4">
        <div className="relative overflow-hidden bg-brand p-8 md:p-12">
          <div className="pole-thin absolute inset-y-0 right-0 w-40 opacity-30" aria-hidden />
          <div className="relative grid gap-8 md:grid-cols-[1.4fr_1fr] md:items-center">
            <div>
              <p className="kicker">Para barbearias</p>
              <h2 className="display mt-2 text-4xl font-bold leading-none md:text-5xl">Sua cadeira cheia, sua agenda em ordem.</h2>
              <p className="mt-4 max-w-xl text-ink/75">Vitrine no marketplace, agenda online dos barbeiros, fila de quem chegou, caixa com comissão de cada barbeiro e campanhas para os seus clientes.</p>
            </div>
            <div className="flex flex-col gap-2 md:items-end"><Link to="/para-barbearias" className="btn-ink">Cadastrar minha barbearia <ArrowRight className="h-4 w-4" /></Link>
              <span className="flex items-center gap-1.5 text-sm text-ink/70"><Users className="h-4 w-4" />Equipe com dono, gerente, barbeiros e recepção</span></div>
          </div>
        </div>
      </section>
      <PostViewer post={post} onClose={() => setPost(null)} />
    </>
  )
}

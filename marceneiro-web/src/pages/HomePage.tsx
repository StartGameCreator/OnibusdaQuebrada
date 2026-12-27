import { useEffect, useState } from 'react'
import { Link, useNavigate } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { ArrowRight, Box as Cube, Hammer, MessageSquare, Ruler, Search, ShieldCheck, Star } from 'lucide-react'
import { api } from '@/services/api'
import { useCatalog } from '@/lib'
import { WorkshopCard } from '@/components/Bits'
import type { WorkshopCard as WC } from '@/types'

function Row({ title, items, more }: { title: string; items?: WC[]; more?: string }) {
  if (!items?.length) return null
  return (
    <section className="mx-auto max-w-7xl px-4 pt-10">
      <div className="mb-4 flex items-end justify-between"><h2 className="text-2xl font-black">{title}</h2>{more && <Link to={more} className="text-sm font-bold underline">Ver todos</Link>}</div>
      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">{items.slice(0, 8).map((w) => <WorkshopCard key={w.id} w={w} />)}</div>
    </section>
  )
}

export function HomePage() {
  const navigate = useNavigate()
  const catalog = useCatalog()
  const [q, setQ] = useState('')
  const h = useQuery({ queryKey: ['mcq-highlights'], queryFn: () => api<{ data: { featured: WC[]; top: WC[]; recent: WC[]; counts: { workshops: number } } }>('/marceneiro/destaques') }).data?.data
  useEffect(() => { document.title = 'Marceneiros da Quebrada — móveis planejados com profissionais da sua região' }, [])
  return (
    <>
      <section className="woodgrain relative overflow-hidden text-paper">
        <div className="mx-auto max-w-7xl px-4 py-14 sm:py-20">
          <p className="inline-flex rounded-full bg-brand px-3 py-1 text-xs font-black uppercase tracking-widest text-ink">Marketplace de marcenaria</p>
          <h1 className="mt-4 max-w-3xl text-4xl font-black leading-[1.05] tracking-tight sm:text-6xl">Do desenho ao móvel montado, com quem é da sua quebrada.</h1>
          <p className="mt-4 max-w-2xl text-lg text-white/85">Encontre marceneiros, projetistas e montadores perto de você. Veja trabalhos reais, converse, marque a visita técnica e receba orçamento.</p>
          <form onSubmit={(e) => { e.preventDefault(); navigate(`/busca${q.trim() ? `?q=${encodeURIComponent(q.trim())}` : ''}`) }} data-tour="home-search" className="mt-8 flex max-w-2xl gap-2 rounded-2xl bg-white p-2 text-ink shadow-xl" role="search">
            <label className="sr-only" htmlFor="q">O que você precisa?</label>
            <input id="q" value={q} onChange={(e) => setQ(e.target.value)} placeholder="Cozinha planejada, guarda-roupa, painel de TV…" className="min-h-12 min-w-0 flex-1 rounded-xl px-3 text-base outline-none" />
            <button className="btn-dark" aria-label="Buscar"><Search size={18} /> <span className="hidden sm:inline">Buscar</span></button>
          </form>
          <p data-tour="home-assistant" className="mt-3 text-sm text-white/85">Não sabe por onde começar? <Link to="/assistente" className="font-bold text-brand underline">Descreva o móvel no assistente</Link>.</p>
          {!!h?.counts.workshops && <p className="mt-3 text-sm text-white/80">{h.counts.workshops.toLocaleString('pt-BR')} vitrines publicadas</p>}
        </div>
      </section>

      {catalog && (
        <section className="mx-auto max-w-7xl px-4 pt-8" aria-label="Especialidades">
          <div className="flex gap-2 overflow-x-auto pb-2">
            {catalog.specialties.map((s) => <Link key={s.slug} to={`/busca?especialidade=${s.slug}`} className="chip hover:border-wood">{s.name}</Link>)}
          </div>
        </section>
      )}

      <Row title="Em destaque" items={h?.featured} more="/busca" />
      <Row title="Mais bem avaliados" items={h?.top} more="/busca?ordem=rating" />
      <Row title="Chegaram agora" items={h?.recent} more="/busca?ordem=recent" />
      {h && !h.recent.length && (
        <section className="mx-auto max-w-3xl px-4 pt-10 text-center"><p className="text-lg font-bold">Ainda não há vitrines publicadas.</p><p className="muted">Você trabalha com marcenaria? Seja o primeiro da sua região.</p><Link to="/seja-profissional" className="btn-primary mt-4">Criar minha vitrine</Link></section>
      )}

      <section className="mx-auto max-w-7xl px-4 pt-14">
        <h2 className="text-2xl font-black">Como funciona</h2>
        <ol className="mt-5 grid gap-4 md:grid-cols-4">
          {[
            [Search, 'Encontre', 'Filtre por cidade, especialidade, nota e preço inicial.'],
            [MessageSquare, 'Converse', 'Mande fotos e medidas aproximadas e tire dúvidas pelo chat.'],
            [Ruler, 'Visita técnica', 'Agende a medição nos horários livres do profissional.'],
            [ShieldCheck, 'Feche com segurança', 'Orçamento por escrito, garantia informada e avaliação real.'],
          ].map(([I, t, d], i) => { const Icon = I as typeof Search; return (
            <li key={i} className="surface p-5"><span className="grid size-11 place-items-center rounded-xl bg-brand text-ink"><Icon size={20} /></span><p className="mt-3 font-black">{i + 1}. {t as string}</p><p className="mt-1 text-sm muted">{d as string}</p></li>
          ) })}
        </ol>
      </section>

      <section className="mx-auto max-w-7xl px-4 pt-14">
        <div className="grid items-center gap-6 overflow-hidden rounded-3xl bg-ink p-8 text-paper md:grid-cols-[1.4fr_1fr]">
          <div>
            <p className="text-xs font-black uppercase tracking-widest text-brand">Para marcenarias</p>
            <h2 className="mt-2 text-3xl font-black">Sua vitrine, sua equipe e seus clientes num lugar só.</h2>
            <p className="mt-2 text-neutral-300">Portfólio com fotos e vídeos, pedidos de orçamento, agenda de visitas, CRM e equipe com permissões. Projeto paramétrico com 3D já disponível; plano de corte e orçamento automático estão em desenvolvimento.</p>
            <div className="mt-5 flex flex-wrap gap-2"><Link to="/seja-profissional" className="btn-primary">Criar minha vitrine <ArrowRight size={18} /></Link><Link to="/em-breve" className="btn border border-white/20 hover:bg-white/10">O que vem por aí</Link></div>
          </div>
          <ul className="grid grid-cols-2 gap-3 text-sm">
            {[[Star, 'Avaliações só de quem contratou'], [Hammer, 'Equipe com papéis'], [Cube, 'Projeto 3D paramétrico'], [Ruler, 'Plano de corte (em breve)']].map(([I, t], i) => { const Icon = I as typeof Star; return <li key={i} className="rounded-2xl bg-white/5 p-4"><Icon className="text-brand" size={20} /><p className="mt-2 font-semibold">{t as string}</p></li> })}
          </ul>
        </div>
      </section>
    </>
  )
}

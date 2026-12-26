import { Link } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { ArrowRight, CalendarCheck, MapPinned, MessageSquareText } from 'lucide-react'
import { api } from '@/services/api'
import { cityName, plural } from '@/services/format'
import type { Card, CategoryRef, City } from '@/services/types'
import { AdBanner } from '@/components/Ads'
import { Explorer } from '@/components/Explorer'
import { CategoryIcon, Section } from '@/components/Ui'
import { WorkshopGrid } from '@/components/WorkshopCard'
import { useSeo } from '@/components/useSeo'

interface Home { total: number; cities: City[]; categories: (CategoryRef & { count: number })[]; featured: Card[]; best: Card[]; recent: Card[] }

export function CategoryGrid({ list, query = '' }: { list: (CategoryRef & { count?: number })[]; query?: string }) {
  return <ul className="grid grid-cols-3 gap-2 sm:grid-cols-4 md:grid-cols-6 lg:grid-cols-8">{list.map((c) => <li key={c.slug}><Link to={`/especialidade/${c.slug}${query}`} className="flex h-full flex-col items-center gap-2 rounded-2xl bg-white p-3 text-center text-xs font-bold ring-1 ring-black/5 hover:bg-brand"><span className="grid size-11 place-items-center rounded-full bg-mist"><CategoryIcon icon={c.icon} /></span><span>{c.name}{!!c.count && <span className="font-semibold text-muted"> ({c.count})</span>}</span></Link></li>)}</ul>
}

export function HomePage() {
  const r = useQuery({ queryKey: ['home'], queryFn: () => api<{ data: Home }>('/mecanicos/inicio', { auth: false }) })
  useSeo({ title: 'Mecânicos da Quebrada: oficina de confiança perto de você', path: '/', description: 'Ache oficinas mecânicas no mapa, veja fotos, serviços e avaliações de clientes, fale no WhatsApp e agende o serviço online.',
    jsonLd: { '@context': 'https://schema.org', '@type': 'WebSite', name: 'Mecânicos da Quebrada', url: 'https://mecanicos.daquebrada.app.br/', potentialAction: { '@type': 'SearchAction', target: 'https://mecanicos.daquebrada.app.br/oficinas?q={busca}', 'query-input': 'required name=busca' } } })
  const d = r.data?.data
  return (
    <>
      <section className="bg-ink pb-24 text-paper"><div className="wrap pt-10 sm:pt-14">
        <h1 className="display max-w-3xl text-4xl sm:text-6xl">O carro parou? <span className="text-brand">A oficina está perto.</span></h1>
        <p className="mt-4 max-w-xl text-lg text-neutral-300">Veja no mapa quem conserta, o que os clientes acharam e marque o horário pelo celular.</p>
      </div></section>
      <section aria-label="Oficinas" className="wrap -mt-16"><div className="rounded-3xl bg-mist p-3 ring-1 ring-black/5 sm:p-5"><Explorer start="mapa" /></div></section>
      {d && <>
        {d.categories.length > 0 && <Section title="O que o carro precisa?"><CategoryGrid list={d.categories} /></Section>}
        {d.featured.length > 0 && <Section title="Em destaque"><WorkshopGrid list={d.featured} /></Section>}
        <AdBanner />
        {d.best.length > 0 && <Section title="Mais bem avaliadas" action={<Link to="/oficinas?ordem=nota" className="inline-flex min-h-11 items-center gap-1 font-bold hover:underline">Ver todas <ArrowRight className="size-4" aria-hidden /></Link>}><WorkshopGrid list={d.best} /></Section>}
        {d.recent.length > 0 && <Section title="Acabaram de chegar" action={<Link to="/oficinas" className="inline-flex min-h-11 items-center gap-1 font-bold hover:underline">Ver {d.total === 1 ? 'a oficina' : `as ${d.total} oficinas`} <ArrowRight className="size-4" aria-hidden /></Link>}><WorkshopGrid list={d.recent} /></Section>}
        {d.cities.length > 0 && <Section title="Oficinas por cidade"><ul className="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">{d.cities.map((c) => <li key={c.slug}><Link to={`/oficinas/${c.slug}`} className="surface flex min-h-16 items-center justify-between gap-3 px-5 font-bold hover:bg-brand"><span>{cityName(c)}<span className="block text-sm font-normal text-muted">{c.count ? plural(c.count, 'oficina', 'oficinas') : 'Cadastros abertos'}</span></span><ArrowRight className="size-5 shrink-0" aria-hidden /></Link></li>)}</ul></Section>}
      </>}
      <section className="wrap py-8"><div className="grid gap-8 rounded-3xl bg-brand p-6 sm:p-10 lg:grid-cols-[1.2fr_1fr] lg:items-center">
        <div><h2 className="display text-3xl md:text-4xl">Tem uma oficina? Encha a agenda.</h2><p className="mt-3 max-w-lg">Página própria com fotos e vídeos, avaliações de clientes e horário marcado direto no seu Google Agenda.</p><Link to="/cadastrar" className="btn-dark mt-6">Cadastrar minha oficina</Link></div>
        <ul className="space-y-3 font-semibold">{([[MapPinned, 'Apareça no mapa de quem procura por perto'], [CalendarCheck, 'Receba pedidos só nos horários que estão livres'], [MessageSquareText, 'Responda às avaliações dos seus clientes']] as const).map(([I, t]) => <li key={t} className="flex items-center gap-3"><span className="grid size-10 shrink-0 place-items-center rounded-xl bg-ink text-brand"><I className="size-5" aria-hidden /></span>{t}</li>)}</ul>
      </div></section>
    </>
  )
}

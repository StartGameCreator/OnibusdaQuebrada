import { ECOSYSTEM } from '@/ecosystem'
import { useEffect, useMemo, useState, type FormEvent } from 'react'
import { Link, useNavigate } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { ArrowRight, BadgeCheck, CalendarCheck, ChevronRight, HandCoins, MapPin, MessagesSquare, Quote as QuoteIcon, Search, Send, ShieldCheck, Sparkles, Star, Users, Wallet, MapPinned, GraduationCap } from 'lucide-react'
import { api } from '@/services/api'
import { ProCard } from '@/components/ProCard'
import { Avatar, Stars } from '@/components/Bits'
import { CityPicker } from '@/components/CityPicker'
import { areaIcon, brl, fold, savedPlace, savePlace, useCatalog, type SavedPlace } from '@/lib'
import type { ProCard as P, Review, Service } from '@/types'

interface Home { featured: P[]; reviews: (Review & { pro: P })[]; services: (Service & { pro: P })[]; stats: { pros: number; verified: number; reviews: number; jobs: number; requests_month: number } }

const POPULAR = ['eletricista', 'diarista', 'pedreiro', 'encanador', 'manicure', 'fretes-e-carretos', 'mecanico', 'reforco-escolar', 'fotografo', 'ar-condicionado']

/** Busca do topo: "do que você precisa" (com sugestões do catálogo) + cidade. */
function HeroSearch({ place, setPlace }: { place: SavedPlace | null; setPlace: (p: SavedPlace | null) => void }) {
  const c = useCatalog()
  const navigate = useNavigate()
  const [q, setQ] = useState('')
  const [focus, setFocus] = useState(false)
  const [pickCity, setPickCity] = useState(false)
  const all = useMemo(() => c?.areas.flatMap((a) => a.children.map((s) => ({ ...s, area: a.name }))) ?? [], [c])
  const hits = useMemo(() => { const t = fold(q.trim()); return t.length < 2 ? [] : all.filter((s) => fold(s.name).includes(t) || fold(s.area).includes(t)).slice(0, 7) }, [all, q])
  const go = (slug?: string) => {
    const p = new URLSearchParams()
    if (place) p.set('municipality_id', String(place.id))
    if (!slug && q.trim()) p.set('q', q.trim())
    navigate(slug ? `/servicos/${slug}?${p}` : `/buscar?${p}`)
  }
  const submit = (e: FormEvent) => { e.preventDefault(); const exact = all.find((s) => fold(s.name) === fold(q.trim())); go(exact?.slug ?? hits[0]?.slug) }
  return (
    <form onSubmit={submit} role="search" className="rounded-3xl bg-white p-2 text-ink shadow-2xl sm:flex sm:items-stretch sm:gap-2">
      <label className="relative block flex-1">
        <span className="sr-only">Do que você precisa?</span>
        <Search size={20} className="pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 text-neutral-500" aria-hidden />
        <input value={q} onChange={(e) => setQ(e.target.value)} onFocus={() => setFocus(true)} onBlur={() => setTimeout(() => setFocus(false), 150)}
          placeholder="Do que você precisa? Ex.: eletricista" className="h-14 w-full rounded-2xl bg-mist pl-12 pr-4 text-base font-semibold focus:outline-none" role="combobox" aria-expanded={focus && hits.length > 0} aria-controls="hero-hits" autoComplete="off" />
        {focus && hits.length > 0 && (
          <ul id="hero-hits" role="listbox" className="absolute inset-x-0 top-full z-20 mt-1 overflow-hidden rounded-2xl bg-white py-1 shadow-xl ring-1 ring-black/10">
            {hits.map((h) => <li key={h.slug} role="option" aria-selected="false"><button type="button" onMouseDown={() => go(h.slug)} className="flex w-full items-center justify-between px-4 py-2.5 text-left hover:bg-brand/30"><span className="font-semibold">{h.name}</span><span className="text-xs text-neutral-500">{h.area}</span></button></li>)}
          </ul>
        )}
      </label>
      <div className="mt-2 sm:mt-0 sm:w-64">
        {pickCity || !place ? (
          <div className="rounded-2xl bg-mist p-2 [&_.field]:min-h-10 [&_.field]:text-sm"><CityPicker label="Onde?" value={place?.id ?? null} current={place} onChange={(id, m) => { if (id && m) { const p = { id, name: m.name, uf: m.uf }; savePlace(p); setPlace(p); setPickCity(false) } }} /></div>
        ) : (
          <button type="button" onClick={() => setPickCity(true)} className="flex h-14 w-full items-center gap-2 rounded-2xl bg-mist px-4 text-left"><MapPin size={20} className="shrink-0" /><span className="min-w-0"><span className="block text-xs text-neutral-500">Perto de</span><span className="block truncate font-bold">{place.name} - {place.uf}</span></span></button>
        )}
      </div>
      <button className="btn-dark mt-2 h-14 w-full rounded-2xl text-base sm:mt-0 sm:w-auto sm:px-8">Encontrar</button>
    </form>
  )
}

export function HomePage() {
  const c = useCatalog()
  const [place, setPlace] = useState<SavedPlace | null>(savedPlace)
  const home = useQuery({ queryKey: ['home', place?.id ?? 0], queryFn: () => api<{ data: Home }>(`/profissionais/home${place ? `?municipality_id=${place.id}` : ''}`) }).data?.data
  useEffect(() => { document.title = 'Profissionais da Quebrada — orçamento grátis com quem é daqui' }, [])
  const popular = useMemo(() => { const all = c?.areas.flatMap((a) => a.children) ?? []; return POPULAR.map((s) => all.find((x) => x.slug === s)).filter(Boolean) as { slug: string; name: string }[] }, [c])
  const s = home?.stats

  return (
    <div>
      {/* Topo */}
      <section className="relative overflow-hidden bg-ink text-paper">
        <div aria-hidden className="pointer-events-none absolute -right-24 -top-24 size-[28rem] rounded-full bg-brand/20 blur-3xl" />
        <div aria-hidden className="pointer-events-none absolute -bottom-40 -left-20 size-[26rem] rounded-full bg-[#FF2E88]/15 blur-3xl" />
        <div className="relative mx-auto grid max-w-7xl gap-10 px-4 pb-14 pt-10 lg:grid-cols-[1.25fr_1fr] lg:items-center lg:pt-16">
          <div>
            <p className="mb-3 inline-flex items-center gap-2 rounded-full bg-white/10 px-3 py-1 text-xs font-bold uppercase tracking-widest text-brand"><Sparkles size={14} /> Marketplace de serviços da Daquebrada</p>
            <h1 className="text-4xl font-black leading-[1.05] tracking-tight sm:text-6xl">Quem resolve<br /><span className="text-brand">mora perto.</span></h1>
            <p className="mt-4 max-w-xl text-lg text-neutral-300">Pedreiro, diarista, mecânico, manicure, professor, fotógrafo, contador e muito mais. Peça orçamento grátis, compare propostas e contrate quem tem avaliação de verdade.</p>
            <div className="mt-6"><HeroSearch place={place} setPlace={setPlace} /></div>
            {popular.length > 0 && (
              <div className="mt-4 flex flex-wrap items-center gap-2">
                <span className="text-sm text-neutral-400">Mais pedidos:</span>
                {popular.slice(0, 8).map((p) => <Link key={p.slug} to={`/servicos/${p.slug}${place ? `?municipality_id=${place.id}` : ''}`} className="rounded-full border border-white/20 px-3 py-1 text-sm font-semibold hover:border-brand hover:text-brand">{p.name}</Link>)}
              </div>
            )}
          </div>
          {/* Ilustração do fluxo (decorativa) */}
          <div aria-hidden className="relative mx-auto hidden w-full max-w-sm lg:block">
            <div className="rotate-[-3deg] rounded-3xl bg-white p-5 text-ink shadow-2xl">
              <p className="text-xs font-extrabold uppercase tracking-widest text-neutral-500">Seu pedido</p>
              <p className="mt-1 text-lg font-black">Trocar a fiação da cozinha</p>
              <div className="mt-3 space-y-2">{[0.72, 0.55, 0.64].map((w, i) => <div key={i} className="h-2.5 rounded-full bg-mist" style={{ width: `${w * 100}%` }} />)}</div>
              <div className="mt-4 flex items-center gap-2 text-sm font-bold text-ok"><Send size={16} /> Enviado para profissionais da sua região</div>
            </div>
            {[0, 1, 2].map((i) => (
              <div key={i} className="relative mt-[-6px] rounded-2xl bg-brand p-4 text-ink shadow-xl" style={{ marginLeft: `${2 + i * 1.5}rem`, transform: `rotate(${2 - i * 2}deg)` }}>
                <div className="flex items-center gap-3"><span className="grid size-10 place-items-center rounded-full bg-ink font-black text-brand">{i + 1}</span><div className="flex-1"><p className="font-black">Proposta {i + 1}</p><div className="mt-1 h-2 w-24 rounded-full bg-ink/20" /></div><span className="text-lg">★★★★★</span></div>
              </div>
            ))}
            <p className="mt-4 text-center text-sm font-bold text-brand">Até 5 propostas. Você escolhe.</p>
          </div>
        </div>
      </section>

      {/* Números reais da plataforma */}
      {s && s.pros > 0 && (
        <section className="border-b border-black/5 bg-white">
          <dl className="mx-auto grid max-w-7xl grid-cols-2 gap-4 px-4 py-5 text-center sm:grid-cols-4">
            {[[s.pros, 'profissionais'], [s.verified, 'com documento conferido'], [s.jobs, 'serviços concluídos'], [s.reviews, 'avaliações de quem contratou']].filter(([n]) => Number(n) > 0).map(([n, l]) => (
              <div key={String(l)}><dt className="sr-only">{l}</dt><dd><span className="block text-2xl font-black tabular-nums">{Number(n).toLocaleString('pt-BR')}</span><span className="text-sm text-neutral-600">{l}</span></dd></div>
            ))}
          </dl>
        </section>
      )}

      <div className="mx-auto max-w-7xl space-y-16 px-4 py-12">
        {/* Mapa de quem está online */}
        <Link to="/mapa" className="flex flex-wrap items-center gap-4 rounded-3xl bg-ink p-5 text-white hover:bg-neutral-800 sm:p-6">
          <span className="grid size-14 place-items-center rounded-2xl bg-[#16a34a]"><MapPinned size={28} /></span>
          <span className="min-w-0 flex-1"><span className="block text-xl font-black">Quem está online perto de você?</span><span className="text-neutral-300">Veja no mapa ou em lista quem está online, indisponível ou off-line e chame na hora.</span></span>
          <span className="inline-flex min-h-11 items-center gap-1 rounded-xl bg-brand px-4 font-bold text-ink">Abrir mapa <ChevronRight size={18} /></span>
        </Link>

        <a href={ECOSYSTEM.cursos.url} className="flex flex-wrap items-center gap-4 rounded-3xl bg-brand p-5 text-ink hover:brightness-95 sm:p-6">
          <span className="grid size-14 place-items-center rounded-2xl bg-ink text-brand"><GraduationCap size={28} /></span>
          <span className="min-w-0 flex-1"><span className="block text-xl font-black">Cursos gratuitos da Quebrada</span><span>Aprenda uma profissão ou melhore a sua com aulas em vídeo.</span></span>
          <span className="inline-flex min-h-11 items-center gap-1 rounded-xl bg-ink px-4 font-bold text-brand">Ver cursos <ChevronRight size={18} /></span>
        </a>

        {/* Áreas */}
        <section aria-labelledby="areas">
          <div className="mb-5 flex items-end justify-between gap-4"><h2 id="areas" className="text-3xl font-black tracking-tight">O que você precisa resolver?</h2><Link to="/buscar" className="hidden shrink-0 items-center gap-1 font-bold hover:underline sm:flex">Ver todos <ChevronRight size={18} /></Link></div>
          <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
            {c?.areas.map((a) => {
              const Icon = areaIcon(a.icon)
              return (
                <Link key={a.slug} to={`/servicos/${a.slug}${place ? `?municipality_id=${place.id}` : ''}`} className="group flex flex-col gap-3 rounded-3xl bg-white p-4 shadow-[var(--shadow-fluent)] transition-all hover:-translate-y-0.5 hover:bg-brand">
                  <span className="grid size-12 place-items-center rounded-2xl bg-brand text-ink transition-colors group-hover:bg-ink group-hover:text-brand"><Icon size={24} /></span>
                  <span><span className="block font-black leading-tight">{a.name}</span><span className="mt-0.5 block text-xs text-neutral-600">{a.children.slice(0, 3).map((x) => x.name).join(', ')}…</span></span>
                  {a.pros > 0 && <span className="mt-auto text-xs font-bold text-neutral-500 group-hover:text-ink">{a.pros} profissiona{a.pros === 1 ? 'l' : 'is'}</span>}
                </Link>
              )
            })}
          </div>
        </section>

        {/* Como funciona */}
        <section aria-labelledby="como" className="rounded-[2rem] bg-brand p-6 sm:p-10">
          <h2 id="como" className="text-3xl font-black tracking-tight">Como funciona</h2>
          <ol className="mt-6 grid gap-4 md:grid-cols-3">
            {[
              [Send, 'Conte o que precisa', 'Em 2 minutos: o serviço, os detalhes e onde é. É grátis e você não precisa passar telefone.'],
              [MessagesSquare, 'Receba até 5 propostas', 'Profissionais da sua região respondem com preço e prazo. Compare perfis, avaliações e selos e converse antes de decidir.'],
              [Star, 'Contrate e avalie', 'Combine o pagamento direto com o profissional. Depois do serviço, sua avaliação ajuda o bairro inteiro.'],
            ].map(([Icon, t, d], i) => {
              const I = Icon as typeof Send
              return <li key={i} className="rounded-3xl bg-white p-5"><span className="flex items-center gap-3"><span className="grid size-10 place-items-center rounded-full bg-ink font-black text-brand">{i + 1}</span><I size={22} /></span><p className="mt-3 text-lg font-black">{t as string}</p><p className="mt-1 text-sm text-neutral-700">{d as string}</p></li>
            })}
          </ol>
          <div className="mt-6 flex flex-wrap gap-3"><Link to="/pedir" className="btn-dark"><Send size={18} /> Pedir orçamento grátis</Link><Link to="/como-funciona" className="btn-ghost border border-ink/20">Saiba mais</Link></div>
        </section>

        {/* Destaques */}
        {!!home?.featured.length && (
          <section aria-labelledby="destaques">
            <div className="mb-5 flex items-end justify-between gap-4"><div><h2 id="destaques" className="text-3xl font-black tracking-tight">Profissionais {place ? `perto de ${place.name}` : 'em destaque'}</h2><p className="text-neutral-600">Ordenados por avaliação, serviços feitos e selos.</p></div><Link to={`/buscar${place ? `?municipality_id=${place.id}` : ''}`} className="hidden shrink-0 items-center gap-1 font-bold hover:underline sm:flex">Ver mais <ChevronRight size={18} /></Link></div>
            <div className="grid gap-3 md:grid-cols-2">{home.featured.slice(0, 6).map((p) => <ProCard key={p.id} p={p} />)}</div>
          </section>
        )}

        {/* Serviços com preço */}
        {!!home?.services.length && (
          <section aria-labelledby="precos">
            <h2 id="precos" className="mb-1 text-3xl font-black tracking-tight">Serviços com preço na hora</h2>
            <p className="mb-5 text-neutral-600">Sem esperar orçamento: o profissional já diz quanto custa. Alguns têm agenda online.</p>
            <div className="-mx-4 flex snap-x gap-3 overflow-x-auto px-4 pb-2">
              {home.services.map((sv) => (
                <Link key={sv.id} to={`${sv.pro.url_path}#servicos`} className="w-64 shrink-0 snap-start rounded-3xl bg-white p-4 shadow-[var(--shadow-fluent)] hover:-translate-y-0.5">
                  <p className="text-xs font-bold uppercase tracking-wide text-neutral-500">{sv.category ?? sv.pro.category}</p>
                  <p className="mt-1 line-clamp-2 min-h-12 font-black leading-snug">{sv.title}</p>
                  <p className="mt-2 text-2xl font-black">{sv.price_type === 'from' && <span className="text-sm font-semibold text-neutral-500">a partir de </span>}{brl(sv.price_cents)}<span className="text-sm font-semibold text-neutral-500"> {sv.unit_label}</span></p>
                  {sv.bookable && <p className="mt-1 inline-flex items-center gap-1 text-xs font-bold text-ok"><CalendarCheck size={14} /> Agenda online</p>}
                  <div className="mt-3 flex items-center gap-2 border-t border-black/5 pt-3"><Avatar photo={sv.pro.avatar} name={sv.pro.name} size={32} className="size-8" /><span className="min-w-0 flex-1 truncate text-sm font-semibold">{sv.pro.name}</span>{sv.pro.reviews > 0 && <Stars value={sv.pro.rating} size="text-xs" />}</div>
                </Link>
              ))}
            </div>
          </section>
        )}

        {/* Avaliações reais */}
        {!!home?.reviews.length && (
          <section aria-labelledby="avaliacoes">
            <h2 id="avaliacoes" className="mb-1 text-3xl font-black tracking-tight">Quem contratou, recomenda</h2>
            <p className="mb-5 text-neutral-600">Só avalia quem contratou pela plataforma e confirmou que o serviço foi feito.</p>
            <div className="grid gap-3 md:grid-cols-3">
              {home.reviews.map((r) => (
                <figure key={r.id} className="flex flex-col rounded-3xl bg-white p-5 shadow-[var(--shadow-fluent)]">
                  <QuoteIcon size={22} className="text-brand-strong" aria-hidden />
                  <blockquote className="mt-2 line-clamp-5 flex-1 text-[15px]">{r.comment}</blockquote>
                  <figcaption className="mt-4 flex items-center gap-2 border-t border-black/5 pt-3 text-sm">
                    <Stars value={r.rating} size="text-sm" label={false} /><span className="font-semibold">{r.client}</span><span className="text-neutral-500">sobre</span>
                    <Link to={r.pro.url_path} className="truncate font-bold underline">{r.pro.name}</Link>
                  </figcaption>
                </figure>
              ))}
            </div>
          </section>
        )}

        {/* Confiança */}
        <section aria-labelledby="confianca">
          <h2 id="confianca" className="mb-5 text-3xl font-black tracking-tight">Feito para contratar com tranquilidade</h2>
          <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            {[
              [BadgeCheck, 'Documento conferido', 'O selo verde quer dizer que a equipe conferiu o CPF ou CNPJ do profissional.'],
              [ShieldCheck, 'Registro profissional', 'Advocacia, engenharia, saúde, contabilidade e outras áreas regulamentadas só aparecem com o registro no conselho conferido.'],
              [Users, 'Avaliação de verdade', 'Só avalia quem contratou e confirmou o serviço. O profissional pode responder, mas não apaga.'],
              [Wallet, 'Sem taxa no meio', 'A plataforma não cobra do cliente nem segura seu dinheiro. Nunca pague taxa ou sinal adiantado para estranhos.'],
            ].map(([Icon, t, d]) => { const I = Icon as typeof Wallet; return <div key={t as string} className="rounded-3xl bg-white p-5 shadow-[var(--shadow-fluent)]"><I size={26} /><p className="mt-3 font-black">{t as string}</p><p className="mt-1 text-sm text-neutral-600">{d as string}</p></div> })}
          </div>
          <Link to="/seguranca" className="mt-4 inline-flex items-center gap-1 font-bold hover:underline">Dicas para contratar com segurança <ArrowRight size={16} /></Link>
        </section>

        {/* Profissionais */}
        <section className="overflow-hidden rounded-[2rem] bg-ink text-paper">
          <div className="grid gap-8 p-6 sm:p-10 lg:grid-cols-2 lg:items-center">
            <div>
              <p className="text-xs font-extrabold uppercase tracking-widest text-brand">Para profissionais</p>
              <h2 className="mt-2 text-3xl font-black tracking-tight sm:text-4xl">Seu trabalho merece ser encontrado.</h2>
              <p className="mt-3 text-neutral-300">Receba pedidos de clientes da sua região, mande propostas, mostre seu portfólio, publique preços e deixe a agenda online. Começar é grátis.</p>
              <div className="mt-6 flex flex-wrap gap-3"><Link to="/seja-profissional" className="btn-primary"><HandCoins size={18} /> Quero ser profissional</Link><Link to="/regras" className="btn-ghost border border-white/20 text-paper hover:bg-white/10">Regras</Link></div>
            </div>
            <ul className="grid gap-3 sm:grid-cols-2">
              {['Pedidos novos avisados na hora', 'Perfil com selo e portfólio', 'Preços fixos e agenda online', 'Conversa com o cliente sem expor seu número', 'Avaliações que viram reputação', 'Você combina preço e pagamento'].map((t) => (
                <li key={t} className="flex items-start gap-2 rounded-2xl bg-white/5 p-4 text-sm font-semibold"><BadgeCheck size={18} className="mt-0.5 shrink-0 text-brand" />{t}</li>
              ))}
            </ul>
          </div>
        </section>
      </div>
    </div>
  )
}

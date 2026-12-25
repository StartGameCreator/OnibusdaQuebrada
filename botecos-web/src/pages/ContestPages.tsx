import { useState } from 'react'
import { Link, useParams, useSearchParams } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { Printer, Trophy } from 'lucide-react'
import { API_URL, api } from '@/services/api'
import { brl, day, score, shareUrl, shortDay } from '@/services/format'
import { usePageVisit } from '@/services/visit'
import type { Edition, EditionFull, Entry, RankRow } from '@/services/types'
import { Sponsors } from '@/components/Ads'
import { RankList } from '@/components/Podium'
import { LogoMark } from '@/components/Logo'
import { Empty, ErrorNote, Section, Spinner, Zap } from '@/components/Ui'
import { useSeo } from '@/components/useSeo'
import { phaseText } from '@/pages/HomePage'
import { useCatalog } from '@/pages/SearchPage'

export function ContestListPage() {
  const r = useQuery({ queryKey: ['editions'], queryFn: () => api<{ data: Edition[] }>('/botecos/concurso', { auth: false }) })
  useSeo({ title: 'Concurso de comida de boteco | Botecos da Quebrada', description: 'Edições do concurso de comida de boteco da quebrada: participantes, regulamento, prêmios e resultados.', path: '/concurso' })
  return (
    <div className="wrap pb-16 pt-8">
      <h1 className="display text-4xl md:text-5xl">O concurso da quebrada</h1><p className="mt-3 max-w-prose text-lg text-muted">Os botecos inscrevem um prato, os jurados visitam cada casa pessoalmente e dão nota para o lugar, a organização, o atendimento e o cardápio.</p>
      <div className="mt-8">{r.isLoading ? <Spinner /> : r.error ? <ErrorNote error={r.error} /> : !r.data!.data.length ? <Empty title="A primeira edição está no forno">Quando o regulamento sair, ele aparece aqui. Enquanto isso, <Link to="/cadastrar" className="font-bold underline">cadastre o seu estabelecimento</Link>: só participa quem está no guia.</Empty>
        : <ul className="grid gap-5 md:grid-cols-2">{r.data!.data.map((e) => <li key={e.id}><Link to={`/concurso/${e.slug}`} className="surface group block overflow-hidden hover:border-ink">{e.cover ? <img src={e.cover} alt="" className="aspect-[16/7] w-full object-cover" /> : <span className="bg-ink grid aspect-[16/7] place-items-center text-brand" aria-hidden><Trophy className="size-16" strokeWidth={1.5} /></span>}<span className="block p-5"><span className="text-sm font-bold text-muted">{phaseText(e)}</span><span className="display mt-1 block text-2xl group-hover:underline">{e.name}</span><span className="text-sm text-muted">{[e.year, e.city].filter(Boolean).join(' · ')}</span></span></Link></li>)}</ul>}</div>
    </div>
  )
}

/** Prato inscrito, com a casa e o lugar. */
export function Dish({ e }: { e: Entry }) {
  const inner = <>{e.photo ? <img src={e.photo} alt={e.dish} loading="lazy" className="aspect-[4/3] w-full object-cover" /> : <span className="bg-ink block aspect-[4/3]" aria-hidden />}<span className="block p-4"><span className="flex justify-between gap-2"><b className="display text-xl">{e.dish}</b>{e.dish_price_cents != null && <span className="shrink-0 font-bold">{brl(e.dish_price_cents)}</span>}</span><span className="block text-sm font-semibold">{e.place.name}</span><span className="block text-sm text-muted">{[e.place.neighborhood, e.place.city, e.category].filter(Boolean).join(' · ')}</span>{e.dish_description && <span className="mt-1 line-clamp-3 block text-sm text-muted">{e.dish_description}</span>}</span></>
  return e.place.slug ? <Link to={`/estabelecimento/${e.place.slug}`} className="surface block h-full overflow-hidden hover:border-ink">{inner}</Link> : <div className="surface h-full overflow-hidden">{inner}</div>
}

export function ContestPage() {
  const { slug = '' } = useParams()
  const [cat, setCat] = useState<number | null>(null)
  const [params, setParams] = useSearchParams()
  const cities = useCatalog()?.cities
  usePageVisit({ page: 'concurso' })
  const r = useQuery({ queryKey: ['edition', slug], queryFn: () => api<{ data: EditionFull }>(`/botecos/concurso/${slug}`, { auth: false }) })
  const e = r.data?.data
  useSeo({ title: `${e?.name ?? 'Concurso'} | Botecos da Quebrada`, description: e?.summary ?? 'Concurso de comida de boteco da quebrada: participantes, regulamento, prêmios e resultado.', path: `/concurso/${slug}`, image: e?.cover })
  if (r.isLoading) return <Spinner />
  if (r.error || !e) return <div className="wrap max-w-xl py-24 text-center"><ErrorNote error={r.error} /><Link to="/concurso" className="btn-dark mt-6">Ver as edições</Link></div>
  const today = new Date().toLocaleDateString('sv-SE')
  const steps: [string, string, boolean, boolean][] = [
    ['Inscrições', `${shortDay(e.entries_from)} a ${shortDay(e.entries_until)}`, today > e.entries_until, e.phase === 'entries'],
    ['Visitas dos jurados', `${shortDay(e.visits_from)} a ${shortDay(e.visits_until)}`, today > e.visits_until, e.phase === 'visits'],
    ['Resultado', e.results_at ? day(e.results_at) : 'depois das visitas', e.phase === 'finished', e.phase === 'counting'],
  ]
  // A cidade fica no endereço (?cidade=luziania): cada uma pode divulgar a própria classificação
  const city = e.cities.find((c) => c.id === cities?.find((x) => x.slug === params.get('cidade'))?.id)
  const setCity = (id: number | null) => { const s = cities?.find((c) => c.id === id)?.slug; setParams(s ? { cidade: s } : {}, { replace: true, preventScrollReset: true }) }
  const inFilter = (x: Entry) => (!cat || x.category_id === cat) && (!city || x.place.municipality_id === city.id)
  const ranking = e.ranking.filter(inFilter)
  const entries = e.entries.filter(inFilter)
  // Dentro do filtro, a posição é a ordem da mesma classificação geral (empate continua empate)
  const position = (r: RankRow) => 1 + ranking.filter((x) => x.position < r.position).length
  const leaders: [string, RankRow][] = cat || city ? [] : [
    ...(e.cities.length > 1 ? e.cities.flatMap((c) => e.ranking.filter((x) => x.city_position === 1 && x.place.municipality_id === c.id).map((x): [string, RankRow] => [c.name, x])) : []),
    ...(e.categories.length > 1 ? e.categories.flatMap((c) => e.ranking.filter((x) => x.category_position === 1 && x.category_id === c.id).map((x): [string, RankRow] => [c.name, x])) : []),
  ]
  const scope = [e.categories.find((c) => c.id === cat)?.name, city?.name].filter(Boolean).join(' em ')
  const weighted = e.criteria.some((c) => c.weight !== 1)
  return (
    <>
      <section className="relative bg-ink text-paper">
        {e.cover && <img src={e.cover} alt="" className="absolute inset-0 size-full object-cover opacity-30" />}
        <div className="wrap relative py-10 md:py-14"><p className="font-bold text-brand">{[phaseText(e), e.city].filter(Boolean).join(' · ')}</p><h1 className="display mt-2 max-w-4xl text-5xl md:text-7xl">{e.name}</h1>{e.summary && <p className="mt-4 max-w-2xl text-lg">{e.summary}</p>}
          <div className="mt-7 flex flex-wrap gap-2">{e.accepts_entries && <Link to="/painel" className="btn-primary">Inscrever meu estabelecimento</Link>}{e.rules && <a href="#regulamento" className="btn-line">Ler o regulamento</a>}<a href={shareUrl(`${e.name}: vem ver os participantes`, `https://botecos.daquebrada.app.br/concurso/${e.slug}`)} target="_blank" rel="noopener" className="btn-line"><Zap />Compartilhar</a></div></div>
      </section>
      <section aria-label="Calendário" className="bg-brand"><ol className="wrap grid gap-4 py-6 sm:grid-cols-3">{steps.map(([t, w, past, now]) => <li key={t} aria-current={now ? 'step' : undefined} className={now ? 'rounded-2xl bg-ink px-5 py-3 text-paper' : 'px-1 py-3'}><b className={`display text-xl ${now ? 'text-brand' : ''}`}>{t}</b><p className="text-sm">{w}{past ? ', encerrado' : now ? ', acontecendo agora' : ''}</p></li>)}</ol></section>
      {e.cities.length > 1 && <div role="group" aria-label="Cidade" className="wrap no-bar flex gap-2 overflow-x-auto pt-8"><button type="button" aria-pressed={!city} onClick={() => setCity(null)} className={`chip ${city ? '' : 'chip-active'}`}>Região inteira</button>{e.cities.map((c) => <button key={c.id} type="button" aria-pressed={city?.id === c.id} onClick={() => setCity(c.id)} className={`chip ${city?.id === c.id ? 'chip-active' : ''}`}>{c.name} ({e.entries.filter((x) => x.place.municipality_id === c.id).length})</button>)}</div>}
      {e.categories.length > 1 && (e.entries.length > 0) && <div role="group" aria-label="Categoria" className={`wrap no-bar flex gap-2 overflow-x-auto ${e.cities.length > 1 ? 'pt-3' : 'pt-8'}`}><button type="button" aria-pressed={!cat} onClick={() => setCat(null)} className={`chip ${cat ? '' : 'chip-active'}`}>Todas as categorias</button>{e.categories.map((c) => <button key={c.id} type="button" aria-pressed={cat === c.id} onClick={() => setCat(c.id)} className={`chip ${cat === c.id ? 'chip-active' : ''}`}>{c.name}</button>)}</div>}
      {e.ranking_public ? <Section title={`Classificação ${e.partial ? 'parcial' : 'final'}${scope ? `: ${scope}` : ''}`}>{ranking.length ? <div className="surface px-4 sm:px-6"><RankList rows={ranking} place={position} /></div> : <Empty title={e.partial ? 'As primeiras notas ainda não chegaram' : 'Sem classificados neste filtro'} />}{e.partial && ranking.length > 0 && <p className="mt-3 text-sm text-muted">A ordem muda conforme os jurados fazem as visitas.</p>}
        {leaders.length > 0 && <><h3 className="display mt-10 text-2xl">{e.partial ? 'Quem está na frente' : 'Os primeiros de cada cidade e categoria'}</h3><ul className="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">{leaders.map(([l, x], i) => <li key={`${l}-${i}`} className="surface p-4"><p className="text-sm font-bold text-muted">{l}</p><p className="display mt-1 text-lg">{x.place.name}</p><p className="text-sm text-muted">{x.dish}, média {score(x.score)}</p></li>)}</ul></>}</Section>
        : ['visits', 'counting'].includes(e.phase) && <Section title="Classificação"><Empty title="As notas ainda são segredo">Pela regra desta edição, a classificação só sai com o resultado final.</Empty></Section>}
      <Section title={entries.length ? `Quem está na disputa (${entries.length})` : 'Quem está na disputa'}>{entries.length ? <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">{entries.map((x) => <li key={x.id}><Dish e={x} /></li>)}</ul> : <Empty title="Nenhum participante confirmado ainda">{e.accepts_entries && 'As inscrições estão abertas. Quem chega primeiro aparece primeiro.'}</Empty>}</Section>
      {e.prizes.length > 0 && <section className="wrap py-4"><div className="rounded-3xl bg-ink p-6 text-paper sm:p-10"><h2 className="display text-3xl md:text-4xl">O que está em jogo</h2><ul className="mt-6 grid gap-x-10 gap-y-6 md:grid-cols-2">{e.prizes.map((p) => <li key={p.id} className="border-t border-paper/20 pt-4"><p className="font-bold text-brand">{p.place_position ? `${p.place_position}º lugar${p.per_city ? ' de cada município' : p.category ? ` em ${p.category}` : ' geral'}` : 'Prêmio especial'}</p><h3 className="display text-2xl">{p.title}</h3>{p.description && <p className="mt-1 text-paper/85">{p.description}</p>}{p.sponsor && <p className="mt-1 text-sm font-semibold">Patrocínio: {p.sponsor}</p>}{p.conditions && <p className="mt-1 text-sm text-paper/75">{p.conditions}</p>}</li>)}</ul></div></section>}
      <Section title="Como a nota é feita"><p className="max-w-prose">Cada jurado visita a casa pessoalmente e dá nota de 0 a 10 para cada item. A ficha, os pesos e a conta são os mesmos em todas as cidades. O sistema calcula a média; ninguém digita o resultado. O público vê só a média geral.</p>
        <ul className="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">{e.criteria.map((c) => <li key={c.key} className="surface p-5"><h3 className="display text-xl">{c.label}</h3>{weighted && <p className="text-sm font-bold text-muted">peso {c.weight}</p>}<p className="mt-2 text-sm text-muted">{c.items.join(', ')}</p></li>)}</ul>
        {e.tiebreakers.length > 0 && <p className="mt-4 text-sm text-muted">Em caso de empate, nesta ordem: {e.tiebreakers.map((t) => t.toLowerCase()).join('; ')}.</p>}</Section>
      {e.rules && <Section title="Regulamento"><div id="regulamento" className="max-w-prose scroll-mt-8 whitespace-pre-line leading-relaxed">{e.rules}</div></Section>}
      <Sponsors list={e.sponsors} />
    </>
  )
}

interface Certificate { code: string; kind: 'award' | 'participation'; title: string | null; position: number | null; position_in: string | null; place: string; place_slug: string | null; city: string | null; dish: string; category: string | null; edition: string; year: number; edition_slug: string; issued_at: string | null }

/** Certificado que qualquer pessoa confere pelo código, com impressão em uma folha. */
export function CertificatePage() {
  const { code = '' } = useParams()
  const r = useQuery({ queryKey: ['cert', code], queryFn: () => api<{ data: Certificate }>(`/botecos/certificados/${code}`, { auth: false }) })
  const c = r.data?.data
  useSeo({ title: c ? `Certificado de ${c.place} | Botecos da Quebrada` : 'Certificado | Botecos da Quebrada', noindex: true })
  if (r.isLoading) return <Spinner />
  if (r.error || !c) return <div className="wrap max-w-xl py-24"><ErrorNote error={r.error} /></div>
  const url = `https://botecos.daquebrada.app.br/certificado/${c.code}`
  return (
    <div className="wrap max-w-4xl pb-16 pt-8 print:max-w-none print:p-0">
      <div className="bg-ink rounded-3xl p-3 sm:p-5 print:[print-color-adjust:exact]"><div className="rounded-2xl border-4 border-brand bg-white px-6 py-10 text-center sm:px-14 sm:py-14">
        <span className="inline-block"><LogoMark size={64} /></span><p className="font-bold text-muted">{c.edition} · {c.year}</p>
        <h1 className="display mt-5 text-3xl sm:text-4xl">{c.kind === 'award' ? 'Certificado de prêmio' : 'Certificado de participação'}</h1>
        <p className="mt-6 text-muted">A organização certifica que</p><p className="display mt-1 text-4xl text-ink sm:text-6xl">{c.place}</p>{c.city && <p className="mt-1 text-sm text-muted">{c.city}</p>}
        <p className="mx-auto mt-6 max-w-xl text-lg">{c.kind === 'award' ? <>recebeu o prêmio <b>{c.title}</b>{c.position ? `, pelo ${c.position}º lugar${c.position_in ? ` em ${c.position_in}` : ' geral'},` : ''} com o prato <b>{c.dish}</b>.</> : <>participou do concurso com o prato <b>{c.dish}</b>{c.category ? `, na categoria ${c.category}` : ''}.</>}</p>
        <p className="mt-10 text-sm text-muted">{c.issued_at && `Emitido em ${day(c.issued_at)}. `}Confira em botecos.daquebrada.app.br/certificado/{c.code}</p>
      </div></div>
      <div className="no-print mt-6 flex flex-wrap justify-center gap-2"><button type="button" onClick={() => window.print()} className="btn-dark"><Printer className="size-5" aria-hidden />Imprimir ou salvar em PDF</button><a href={`${API_URL}/botecos/selo/${c.code}.svg`} target="_blank" rel="noopener" className="btn-line">Abrir selo digital</a><a href={shareUrl(c.kind === 'award' ? `${c.place} ganhou ${c.title} no ${c.edition}!` : `${c.place} está no ${c.edition}!`, url)} target="_blank" rel="noopener" className="btn-line"><Zap />Compartilhar</a></div>
      <p className="no-print mt-4 text-center text-sm"><Link to={`/concurso/${c.edition_slug}`} className="font-bold underline">Ver o concurso</Link></p>
    </div>
  )
}

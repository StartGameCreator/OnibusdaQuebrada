import { useEffect, useRef, useState, type KeyboardEvent } from 'react'
import { Link } from 'react-router'
import { ArrowRight, ArrowUpRight, BadgeCheck, Briefcase, ChevronDown, HandCoins, Home, MapPinOff, Megaphone, Music, Store } from 'lucide-react'
import { CtaBand, MoreLink, Orbit } from '@/components/Blocks'
import { VideoFrame } from '@/components/VideoFrame'
import { googleLoginUrl } from '@/services/api'
import { CATEGORIES, SERVICES, SITE_COUNT, byCategory, type CategoryId, type Service } from '@/services/catalog'
import { usePresentationVideos, type PresentationVideo } from '@/services/presentation'
import { useMe } from '@/services/session'

const service = (id: string): Service => SERVICES.find((s) => s.id === id)!

/** Um dia contado como uma linha de ônibus: cada parada é um serviço. */
const DAY = [
  { time: '6h', title: 'Antes de sair', text: 'Confere o horário da linha sem sair de casa.', id: 'onibus' },
  { time: '7h', title: 'No caminho', text: 'Lê o que aconteceu na sua cidade.', id: 'noticias' },
  { time: '12h', title: 'Hora do almoço', text: 'Vê o cardápio de quem está aberto por perto.', id: 'botecos' },
  { time: '15h', title: 'Precisa de alguém', text: 'Pede orçamento a um profissional da região.', id: 'profissionais' },
  { time: '18h', title: 'Cuidando de si', text: 'Marca horário na barbearia do bairro.', id: 'barbeiros' },
  { time: '21h', title: 'Descanso', text: 'Assiste a quem faz cultura na quebrada.', id: 'tv' },
]

const PROFILES = [
  { icon: Home, title: 'Moro na quebrada', text: 'Quero me deslocar, me informar e comprar perto de casa.', ids: ['onibus', 'noticias', 'gambiras'] },
  { icon: Briefcase, title: 'Trabalho por conta', text: 'Quero receber pedidos e aprender uma profissão.', ids: ['profissionais', 'motorista', 'cursos'] },
  { icon: Store, title: 'Tenho um negócio', text: 'Quero ser encontrado e organizar o atendimento.', ids: ['lojas', 'delivery', 'botecos', 'barbeiros', 'mecanicos', 'marceneiro'] },
  { icon: Music, title: 'Faço cultura', text: 'Quero mostrar meu trabalho e divulgar minha agenda.', ids: ['cultura', 'eventos', 'tv'] },
]

const TRUST = [
  { icon: HandCoins, title: 'Sem promessa de dinheiro fácil', text: 'Criar a conta é grátis. Ninguém precisa investir nem indicar outras pessoas para usar.' },
  { icon: BadgeCheck, title: 'Sem informação inventada', text: 'Se um dado não chegou ou está atrasado, a gente avisa. Não mostramos posição antiga de ônibus como se fosse agora.' },
  { icon: MapPinOff, title: 'Sem vigiar você', text: 'Sua localização só é usada quando você pede. O mapa do ônibus mostra o veículo, nunca quem dirige.' },
  { icon: Megaphone, title: 'Sem propaganda escondida', text: 'Todo anúncio é identificado como publicidade ou patrocinado.' },
]

const FAQ = [
  { q: 'O que é a Daquebrada?', a: 'É uma rede de sites para quem vive nas periferias do DF e Entorno. Cada site resolve uma coisa: ônibus, notícias, compra e venda, trabalho, cultura. Todos fazem parte do mesmo ecossistema.' },
  { q: 'Preciso pagar para usar?', a: 'Não. Criar a conta é grátis, e dá para ver a maior parte do conteúdo sem entrar. Quando um serviço para negócios tiver custo, o valor aparece antes de você contratar.' },
  { q: 'Preciso instalar algum aplicativo?', a: 'Não. Tudo abre no navegador do celular, do computador ou da televisão.' },
  { q: 'Preciso de um cadastro em cada site?', a: 'Não. Você entra com a sua conta Google e usa a mesma conta nos sites da Daquebrada. O Lojas da Quebrada é o marketplace do ecossistema e tem site próprio.' },
  { q: 'Funciona na minha cidade?', a: 'O foco é o DF e Entorno, e cada site mostra as cidades que já atende. Se a sua ainda não aparece em um deles, os outros continuam valendo.' },
  { q: 'Tenho um negócio. Por onde começo?', a: 'Se você vende produtos, pelo Lojas da Quebrada. Bar, barbearia, oficina e marcenaria têm site próprio. Quem presta outros serviços se cadastra no Profissionais. Para aparecer para mais gente, veja Anuncie na Daquebrada.' },
]

const TITLE = 'Conheça a Daquebrada: a quebrada inteira num lugar só'

export function PresentationPage() {
  const { logged } = useMe()
  const { videos, loading } = usePresentationVideos()
  const stories = ['historia-1', 'historia-2', 'historia-3'].flatMap((k) => (videos[k] ? [{ key: k, video: videos[k] }] : []))

  useEffect(() => {
    const canonical = document.querySelector<HTMLLinkElement>('link[rel=canonical]')
    const before = document.title
    document.title = TITLE
    canonical?.setAttribute('href', 'https://daquebrada.app.br/conheca')
    return () => { document.title = before === TITLE ? 'Daquebrada — tudo da quebrada num lugar só' : before; canonical?.setAttribute('href', 'https://daquebrada.app.br/') }
  }, [])

  return (
    <>
      <section className="mx-auto grid max-w-6xl items-center gap-10 px-5 pb-16 pt-8 md:pb-20 md:pt-14 lg:grid-cols-[1fr_1.15fr] lg:gap-14">
        <div>
          <h1 className="fade-up text-[2.6rem] font-semibold leading-[1.05] tracking-tight md:text-6xl">A quebrada inteira, num lugar só.</h1>
          <p className="fade-up mt-6 max-w-xl text-lg leading-relaxed text-neutral-600" style={{ animationDelay: '60ms' }}>
            Ônibus, notícia, trabalho, compra e venda, cultura e lazer. São {SITE_COUNT} sites feitos para o DF e Entorno, para usar pelo celular.
          </p>
          <div className="fade-up mt-8 flex flex-wrap gap-3" style={{ animationDelay: '120ms' }}>
            {logged
              ? <Link to="/conta" className={DARK}>Abrir meus serviços <ArrowRight className="h-4 w-4" aria-hidden /></Link>
              : <a href={googleLoginUrl()} className={DARK}>Criar conta grátis <ArrowRight className="h-4 w-4" aria-hidden /></a>}
            <a href="#areas" className="inline-flex items-center gap-2 rounded-full border border-ink/15 bg-white px-6 py-3.5 font-semibold transition hover:border-ink/40">Ver o que tem</a>
          </div>
          <p className="fade-up mt-4 text-sm text-neutral-500" style={{ animationDelay: '160ms' }}>{logged ? 'Sua conta vale em todos os sites da Daquebrada.' : 'Você entra com a conta Google. Não precisa criar senha.'}</p>
        </div>
        {loading
          ? <div className="hidden aspect-video animate-pulse md:block rounded-3xl bg-black/5" aria-hidden />
          : videos.abertura
            ? <VideoFrame video={videos.abertura} title="Conheça a Daquebrada" />
            : <div className="hidden md:block"><Orbit /></div>}
      </section>

      <DayLine />

      <Areas videos={videos} />

      <section className="border-y border-line bg-white">
        <div className="mx-auto max-w-6xl px-5 py-16 md:py-24">
          <h2 className={H2}>Por onde você começa?</h2>
          <div className="mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
            {PROFILES.map((p) => { const Icon = p.icon; return (
              <div key={p.title} className="flex flex-col rounded-3xl bg-cream p-6">
                <Icon className="h-7 w-7" aria-hidden />
                <h3 className="mt-5 text-xl font-semibold tracking-tight">{p.title}</h3>
                <p className="mt-2 text-neutral-600">{p.text}</p>
                <ul className="mt-5 border-t border-line">
                  {p.ids.map(service).map((s) => (
                    <li key={s.id} className="border-b border-line last:border-0">
                      <a href={s.url} className="group flex min-h-11 items-center justify-between gap-2 py-2 font-semibold">{short(s)}<ArrowUpRight className="h-4 w-4 text-neutral-400 transition-colors group-hover:text-ink" aria-hidden /></a>
                    </li>
                  ))}
                </ul>
              </div>) })}
          </div>
        </div>
      </section>

      <section className="mx-auto max-w-6xl px-5 py-16 md:py-24">
        <div className={videos.conta ? 'grid items-center gap-10 lg:grid-cols-2 lg:gap-14' : ''}>
          <div>
            <h2 className={H2}>Entre uma vez e use tudo.</h2>
            <ol className={`mt-8 grid gap-6 ${videos.conta ? '' : 'md:grid-cols-3'}`}>
              {['Toque em Criar conta grátis e escolha a sua conta Google.', 'Em Minha conta, toque no serviço que você quer usar.', 'O site abre já conectado, sem outro cadastro.'].map((t, i) => (
                <li key={t} className="flex gap-4"><span className="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-brand font-bold">{i + 1}</span><p className="pt-1 text-lg leading-snug">{t}</p></li>
              ))}
            </ol>
            <p className="mt-8"><MoreLink to="/conta-unica">Como a conta é protegida</MoreLink></p>
          </div>
          {videos.conta && <VideoFrame video={videos.conta} title="Como criar a sua conta" />}
        </div>
      </section>

      {stories.length > 0 && (
        <section className="mx-auto max-w-6xl px-5 pb-16 md:pb-24">
          <h2 className={H2}>Quem já usa conta como é.</h2>
          <div className="mt-10 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
            {stories.map(({ key, video }) => (
              <figure key={key}>
                <VideoFrame video={video} title={video.caption ?? 'História de quem usa'} />
              </figure>
            ))}
          </div>
        </section>
      )}

      <section className="bg-ink text-paper">
        <div className="mx-auto grid max-w-6xl gap-10 px-5 py-16 md:py-24 lg:grid-cols-[1fr_1.6fr]">
          <h2 className={H2}>O que você não vai encontrar aqui.</h2>
          <dl className="grid gap-x-10 gap-y-9 sm:grid-cols-2">
            {TRUST.map((t) => { const Icon = t.icon; return (
              <div key={t.title}>
                <dt className="text-lg font-semibold"><Icon className="mb-3 h-6 w-6 text-brand" aria-hidden />{t.title}</dt>
                <dd className="mt-2 leading-relaxed text-neutral-300">{t.text}</dd>
              </div>) })}
          </dl>
        </div>
      </section>

      <section className="mx-auto grid max-w-6xl gap-8 px-5 py-16 md:py-24 lg:grid-cols-[1fr_1.6fr]">
        <h2 className={H2}>Perguntas de quem está chegando</h2>
        <div className="border-t border-line">
          {FAQ.map((f) => (
            <details key={f.q} className="group border-b border-line">
              <summary className="flex min-h-14 cursor-pointer list-none items-center justify-between gap-4 py-4 text-lg font-semibold [&::-webkit-details-marker]:hidden">{f.q}<ChevronDown className="h-5 w-5 shrink-0 transition-transform group-open:rotate-180" aria-hidden /></summary>
              <p className="max-w-2xl pb-6 leading-relaxed text-neutral-600">{f.a}</p>
            </details>
          ))}
        </div>
      </section>

      <CtaBand title="Vem para a Daquebrada." text="Crie sua conta e comece pelo serviço de que você precisa hoje.">
        {logged
          ? <Link to="/conta" className={DARK}>Abrir meus serviços</Link>
          : <a href={googleLoginUrl()} className={DARK}>Criar conta grátis</a>}
        <a href={service('anuncie').url} className="inline-flex items-center gap-2 rounded-full bg-white/70 px-6 py-3.5 font-semibold hover:bg-white">Anunciar meu negócio</a>
      </CtaBand>
    </>
  )
}

const DARK = 'inline-flex items-center gap-2 rounded-full bg-ink px-6 py-3.5 font-semibold text-paper transition hover:bg-neutral-800'
const H2 = 'max-w-2xl text-3xl font-semibold leading-tight tracking-tight md:text-5xl'
const short = (s: Service) => s.name.replace(/ da Quebrada$/, '')

function DayLine() {
  return (
    <section className="border-y border-line bg-white">
      <div className="mx-auto max-w-6xl px-5 py-16 md:py-24">
        <h2 className={H2}>Um dia na quebrada, parada por parada.</h2>
        <ol className="mt-12 grid lg:grid-cols-6">
          {DAY.map((d, i) => {
            const s = service(d.id)
            const Icon = s.icon
            return (
              <li key={d.id} className="relative flex gap-5 pb-9 last:pb-0 lg:block lg:pb-0 lg:pr-4">
                {i < DAY.length - 1 && <span className="absolute bottom-0 left-[1.375rem] top-0 w-1 bg-brand lg:bottom-auto lg:left-0 lg:right-0 lg:top-[1.25rem] lg:h-1 lg:w-full" aria-hidden />}
                <span className="relative grid h-12 w-12 shrink-0 place-items-center rounded-full border-4 border-brand bg-white"><Icon className="h-5 w-5" aria-hidden /></span>
                <div className="lg:mt-5">
                  <p className="font-semibold tabular-nums text-neutral-500">{d.time}</p>
                  <h3 className="text-lg font-semibold leading-snug">{d.title}</h3>
                  <p className="mt-1.5 text-neutral-600">{d.text}</p>
                  <a href={s.url} className="mt-2 inline-flex min-h-11 items-center gap-1 font-semibold underline decoration-brand decoration-2 underline-offset-4 hover:decoration-ink">{short(s)}</a>
                </div>
              </li>
            )
          })}
        </ol>
      </div>
    </section>
  )
}

/** As seis áreas em abas: vídeo (quando houver) de um lado, serviços do outro. */
function Areas({ videos }: { videos: Record<string, PresentationVideo> }) {
  const [active, setActive] = useState<CategoryId>('mobilidade')
  const tabs = useRef<Record<string, HTMLButtonElement | null>>({})
  const c = CATEGORIES.find((x) => x.id === active)!
  const video = videos[active]

  const onKey = (e: KeyboardEvent) => {
    const step = { ArrowRight: 1, ArrowLeft: -1 }[e.key]
    if (!step) return
    e.preventDefault()
    const next = CATEGORIES[(CATEGORIES.findIndex((x) => x.id === active) + step + CATEGORIES.length) % CATEGORIES.length]!
    setActive(next.id)
    tabs.current[next.id]?.focus()
  }

  return (
    <section id="areas" className="mx-auto max-w-6xl scroll-mt-20 px-5 py-16 md:py-24">
      <h2 className={H2}>Seis áreas para o dia a dia.</h2>
      <div role="tablist" aria-label="Áreas" onKeyDown={onKey} className="mt-8 grid grid-cols-2 gap-2 sm:flex sm:flex-wrap">
        {CATEGORIES.map((x) => { const Icon = x.icon; const on = x.id === active; return (
          <button key={x.id} ref={(el) => { tabs.current[x.id] = el }} type="button" role="tab" id={`aba-${x.id}`} aria-selected={on} aria-controls="painel-area" tabIndex={on ? 0 : -1} onClick={() => setActive(x.id)}
            className={`flex min-h-12 items-center gap-2 rounded-2xl border px-3 text-left text-sm font-semibold leading-tight transition-colors sm:rounded-full sm:px-4 ${on ? 'border-ink bg-ink text-paper' : 'border-line bg-white hover:border-ink/40'}`}>
            <Icon className="h-4 w-4 shrink-0" aria-hidden />{x.name}
          </button>) })}
      </div>
      <div role="tabpanel" id="painel-area" aria-labelledby={`aba-${active}`} className="mt-8 grid items-start gap-8 lg:grid-cols-[1.15fr_1fr] lg:gap-12">
        {video
          ? <VideoFrame key={active} video={video} title={c.title} />
          : <AreaArt services={byCategory(active)} />}
        <div>
          <h3 className="text-2xl font-semibold leading-tight tracking-tight md:text-3xl">{c.title}</h3>
          <p className="mt-3 text-lg leading-relaxed text-neutral-600">{c.text}</p>
          <ul className="mt-6 border-t border-line">
            {byCategory(active).map((s) => { const Icon = s.icon; return (
              <li key={s.id} className="border-b border-line">
                <a href={s.url} className="group flex items-center gap-4 py-3.5">
                  <Icon className="h-5 w-5 shrink-0" aria-hidden />
                  <span className="min-w-0 flex-1"><span className="block font-semibold">{s.name}</span><span className="block text-sm text-neutral-600">{s.tagline}</span></span>
                  <ArrowUpRight className="h-4 w-4 shrink-0 text-neutral-400 transition-colors group-hover:text-ink" aria-hidden />
                </a>
              </li>) })}
          </ul>
        </div>
      </div>
    </section>
  )
}

/** Enquanto a área não tem vídeo: os ícones dos serviços dela, sem parecer um player vazio. */
function AreaArt({ services }: { services: Service[] }) {
  return (
    <div className="flex aspect-video flex-wrap content-center items-center justify-center gap-4 rounded-3xl bg-brand p-6 sm:gap-6" aria-hidden>
      {services.map((s, i) => { const Icon = s.icon; return (
        <span key={s.id} className={`grid h-16 w-16 place-items-center rounded-2xl bg-white shadow-[0_12px_24px_-12px_rgb(0_0_0/0.35)] sm:h-24 sm:w-24 sm:rounded-3xl ${i % 2 ? 'rotate-3' : '-rotate-3'}`}><Icon className="h-7 w-7 sm:h-10 sm:w-10" /></span>) })}
    </div>
  )
}

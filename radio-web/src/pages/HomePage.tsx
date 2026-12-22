import { Link } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { Bus, CalendarClock, Headphones, ListMusic, Loader2, MessagesSquare, Newspaper, Pause, Play, Radio, ShoppingBag } from 'lucide-react'
import { api } from '@/services/api'
import { usePlayer } from '@/stores/playerStore'
import { useNowPlaying } from '@/hooks/useNowPlaying'
import { Equalizer, Loading } from '@/components/States'
import { StudioCam } from '@/components/StudioCam'
import { StationPicker } from '@/components/StationPicker'
import { NewsSection, PromosSection, SponsorBanner, StoresSection } from '@/components/HomeSections'
import { ECOSYSTEM } from '@/ecosystem'
import type { Room } from '@/types'

const time = (unix: number) => new Date(unix * 1000).toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' })

export function HomePage() {
  const { now, isLoading } = useNowPlaying()
  const { playing, loading, toggle } = usePlayer()
  const rooms = useQuery({ queryKey: ['rooms'], queryFn: () => api<{ data: Room[] }>('/radio-web/chat/rooms'), refetchInterval: 60_000 })

  if (isLoading) return <Loading />
  if (!now) return <p className="surface m-4 p-6 text-center">A Rádio da Quebrada está sendo preparada. Volte em breve!</p>
  const song = now.now_playing

  return (
    <div className="space-y-10 pb-6 lg:space-y-14 lg:pt-4">
      <div className="space-y-4 lg:space-y-6">
      <StationPicker current={now.slug} />
      <StudioCam now={now} />
      <div className="grid gap-4 px-4 lg:grid-cols-[1.6fr_1fr]">
      <section aria-label="No ar" className="hero-gradient glow relative overflow-hidden rounded-3xl p-5 sm:p-8">
        <div className="flex items-center justify-between text-xs font-semibold uppercase tracking-wider">
          {now.live.is_live
            ? <span className="flex items-center gap-1 rounded-full bg-hype px-2 py-1"><Radio size={12} /> Ao vivo com {now.live.streamer_name}</span>
            : <span className="text-neutral-300">{now.current_program?.name ?? 'No ar agora'}</span>}
          {now.listeners != null && <span className="flex items-center gap-1 text-neutral-300"><Headphones size={14} /> {now.listeners} ouvindo</span>}
        </div>

        <div className="mt-5 flex items-center gap-4">
          <img src={song?.art ?? '/icons/icon-512.png'} alt="" className="size-28 shrink-0 rounded-2xl object-cover shadow-2xl sm:size-44" />
          <div className="min-w-0">
            <p className="text-xs text-neutral-300">{song?.is_request ? 'Pedido da galera' : 'Tocando agora'}</p>
            <h1 className="text-2xl font-extrabold leading-tight sm:text-4xl">{song?.title || now.name}</h1>
            <p className="truncate text-neutral-300">{song?.artist}</p>
            {song && song.duration > 0 && (
              <div className="mt-3 h-1 w-full overflow-hidden rounded bg-white/15" aria-hidden="true">
                <div className="h-full bg-brand" style={{ width: `${Math.min(100, (song.elapsed / song.duration) * 100)}%` }} />
              </div>
            )}
          </div>
        </div>

        <button onClick={toggle} className="btn-primary mt-6 w-full text-lg sm:w-auto sm:px-10" aria-label={playing ? 'Pausar a rádio' : 'Ouvir a rádio'}>
          {loading ? <Loader2 className="animate-spin" /> : playing ? <><Pause /> Pausar</> : <><Play /> Ouvir agora</>}
          <Equalizer active={playing} />
        </button>
        {now.is_online === false && <p className="mt-2 text-center text-sm text-brand">A rádio está fora do ar neste momento. Já estamos verificando.</p>}
        {now.playing_next && <p className="mt-3 text-center text-xs text-neutral-300">Depois: <b>{now.playing_next.text}</b></p>}
      </section>

      <aside aria-label="Atalhos" className="grid grid-cols-2 gap-3 lg:grid-cols-1 lg:grid-rows-[auto_auto_1fr]">
        <Link to="/salas" className="rounded-2xl bg-white/5 p-4 hover:bg-white/10">
          <MessagesSquare className="text-brand" />
          <p className="mt-2 font-bold">Salas de bate-papo</p>
          <p className="text-xs text-neutral-400">Resenha ao vivo com quem está ouvindo</p>
        </Link>
        <Link to="/pedidos" className="rounded-2xl bg-white/5 p-4 hover:bg-white/10">
          <ListMusic className="text-hype" />
          <p className="mt-2 font-bold">Peça sua música</p>
          <p className="text-xs text-neutral-400">{now.requests_enabled ? 'Escolha da nossa biblioteca' : 'Pedidos fechados agora'}</p>
        </Link>
        <Link to="/programacao" className="col-span-2 flex items-center gap-3 rounded-2xl bg-white/5 p-4 hover:bg-white/10 lg:col-span-1">
          <CalendarClock className="shrink-0 text-wave" />
          <span><span className="block font-bold">Programação</span><span className="block text-xs text-neutral-400">{now.current_program ? `Agora: ${now.current_program.name}` : 'Veja o que vem por aí'}</span></span>
        </Link>
      </aside>
      </div>
      </div>

      <SponsorBanner />
      <NewsSection />
      <PromosSection />

      {rooms.data && rooms.data.data.length > 0 && (
        <section aria-labelledby="salas-h" className="px-4">
          <div className="mb-4 flex items-end justify-between"><h2 id="salas-h" className="flex items-center gap-2 text-2xl font-extrabold tracking-tight"><MessagesSquare className="text-brand" size={22} /> Salas agitadas</h2><Link to="/salas" className="text-sm font-semibold text-brand">Todas as salas</Link></div>
          <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
            {[...rooms.data.data].sort((a, b) => (b.recent_messages ?? 0) - (a.recent_messages ?? 0)).slice(0, 6).map((r) => (
              <li key={r.slug}>
                <Link to={`/salas/${r.slug}`} className="flex h-full flex-col rounded-2xl bg-white/5 p-3 hover:bg-white/10">
                  <span className="text-2xl">{r.emoji ?? '💬'}</span>
                  <span className="font-semibold">{r.name}</span>
                  <span className="text-xs text-neutral-400">{r.recent_messages ? `${r.recent_messages} msgs agora` : 'tranquila'}</span>
                </Link>
              </li>
            ))}
          </ul>
        </section>
      )}

      <StoresSection />

      <div className="grid gap-6 px-4 lg:grid-cols-[1.6fr_1fr]">
      {now.history.length > 0 && (
        <section aria-labelledby="hist-h">
          <h2 id="hist-h" className="mb-4 flex items-center gap-2 text-2xl font-extrabold tracking-tight"><ListMusic className="text-hype" size={22} /> Tocou há pouco</h2>
          <ul className="divide-y divide-white/10 rounded-2xl bg-white/5">
            {now.history.map((h, i) => (
              <li key={i} className="flex items-center gap-3 p-3">
                <img src={h.art ?? '/icons/icon-192.png'} alt="" className="size-10 rounded-lg object-cover" loading="lazy" />
                <span className="min-w-0 flex-1"><span className="block truncate font-semibold">{h.title}</span><span className="block truncate text-xs text-neutral-400">{h.artist}</span></span>
                <span className="text-xs tabular-nums text-neutral-500">{time(h.played_at)}</span>
              </li>
            ))}
          </ul>
        </section>
      )}

      <section aria-labelledby="eco-h">
        <h2 id="eco-h" className="mb-4 text-2xl font-extrabold tracking-tight">Daquebrada</h2>
        <ul className="grid gap-3">
          {([[ShoppingBag, ECOSYSTEM.lojas], [Bus, ECOSYSTEM.onibus], [Newspaper, ECOSYSTEM.noticias]] as const).map(([Icon, e]) => (
            <li key={e.url}>
              <a href={e.url} className="flex items-center gap-3 rounded-2xl bg-white/5 p-4 hover:bg-white/10">
                <Icon className="shrink-0 text-brand" />
                <span><span className="block font-bold">{e.name}</span><span className="block text-xs text-neutral-400">{e.tagline}</span></span>
              </a>
            </li>
          ))}
        </ul>
        {now.description && <p className="mt-4 text-sm text-neutral-400">{now.description}</p>}
      </section>
      </div>
    </div>
  )
}

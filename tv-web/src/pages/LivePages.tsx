import { useEffect, useState } from 'react'
import { Link, useParams } from 'react-router'
import { useQueryClient } from '@tanstack/react-query'
import { CalendarClock, Play } from 'lucide-react'
import { ReportButton, ShareButton } from '@/components/Actions'
import { NotFound } from '@/components/NotFound'
import { Art, LiveBadge, NowCard, TimeBadge } from '@/components/Row'
import { Empty, ErrorNote, Rating, Spinner } from '@/components/Ui'
import { useSeo } from '@/components/useSeo'
import { Player } from '@/player/Player'
import { ApiError } from '@/services/api'
import { when } from '@/services/format'
import { useNow, useStream, useTz } from '@/services/queries'
import { GRID } from './ChannelPage'

export function LiveListPage() {
  useSeo({ title: 'Ao vivo | TV da Quebrada', description: 'Transmissões ao vivo da TV da Quebrada: o que está no ar agora e as próximas.', path: '/ao-vivo' })
  const q = useNow(), tz = useTz()
  if (q.isLoading) return <Spinner />
  if (!q.data) return <ErrorNote error={q.error} retry={() => void q.refetch()} />
  const { live, next_live: next } = q.data
  return (
    <div className="wrap space-y-10 pt-8">
      <h1 className="display text-4xl sm:text-5xl">Ao vivo</h1>
      {live.length ? <ul className={GRID}>{live.map((s) => <NowCard key={s.id} spot={`vivo:${s.id}`} to={`/ao-vivo/${s.id}`} art={s.cover} title={s.title} channel={s.category} badge={<LiveBadge />} note={s.category?.name ?? 'Transmissão ao vivo'} />)}</ul>
        : <Empty title="Nenhuma transmissão ao vivo agora"><p>Quando uma transmissão começar, ela aparece aqui e no início.</p><Link to="/programacao" data-first className="btn-primary mt-5"><CalendarClock size={18} /> Ver a programação</Link></Empty>}
      {next.length > 0 && <section><h2 className="display mb-4 text-2xl">Próximas transmissões</h2><ul className={GRID}>{next.map((s) => <NowCard key={s.id} spot={`vivo:${s.id}`} to={`/ao-vivo/${s.id}`} art={s.cover} title={s.title} channel={s.category} badge={<TimeBadge>Programado</TimeBadge>} note={when(s.starts_at, tz)} />)}</ul></section>}
    </div>
  )
}

export function LivePage() {
  const id = Number(useParams().id)
  const q = useStream(id), tz = useTz(), qc = useQueryClient()
  const [on, setOn] = useState(false)
  const s = q.data
  const live = !!s?.live
  useSeo({ title: s ? `${s.title} | TV da Quebrada` : 'Ao vivo | TV da Quebrada', description: s?.description ?? undefined, path: `/ao-vivo/${id}`, image: s?.cover })
  // Acabou ou perdeu o sinal: o player sai da tela e a página diz o que houve
  useEffect(() => { if (s && !live) { setOn(false); void qc.invalidateQueries({ queryKey: ['now'] }) } }, [live])   // eslint-disable-line react-hooks/exhaustive-deps
  if (!Number.isInteger(id) || (q.error instanceof ApiError && q.error.status === 404)) return <NotFound title="Transmissão não encontrada" />
  if (q.isLoading) return <Spinner />
  if (!s) return <ErrorNote error={q.error} retry={() => void q.refetch()} />
  const late = s.status === 'scheduled' && Date.parse(s.starts_at) < Date.now()
  return (
    <div className="wrap max-w-[90rem] pt-3">
      {on && live ? <Player what={{ stream: s.id }} title={s.title} subtitle={s.category?.name} art={s.cover} />
        : <div className="relative overflow-hidden rounded-xl"><Art src={s.cover} title={s.title} channel={s.category} eager className="max-h-[70dvh] w-full" />
          <div className="absolute inset-0 grid place-items-center bg-night/70 p-5 text-center"><div>
            {live ? <button type="button" data-first autoFocus onClick={() => setOn(true)} className="btn-primary text-lg"><Play size={22} fill="currentColor" /> Assistir ao vivo</button>
              : <><p className="display text-2xl sm:text-4xl">{s.status === 'scheduled' ? (late ? 'Aguardando o início da transmissão' : 'Próxima transmissão') : s.status === 'no_signal' ? 'Sem sinal no momento' : s.status === 'cancelled' ? 'Transmissão cancelada' : 'Transmissão encerrada'}</p>
                <p className="mt-2 text-white/85">{s.status === 'scheduled' ? `Programada para ${when(s.starts_at, tz)}. Esta tela avisa quando começar.` : s.status === 'no_signal' ? 'Estamos conferindo a cada 30 segundos. Volta assim que o sinal voltar.' : s.program ? 'Veja o programa quando quiser.' : 'Confira o que vem na programação.'}</p>
                {(s.status === 'ended' || s.status === 'cancelled') && <Link to={s.program ? `/programa/${s.program.slug}` : '/programacao'} data-first className="btn-primary mt-5">{s.program ? 'Ver o programa' : 'Ver a programação'}</Link>}</>}
          </div></div></div>}
      <div className="py-6">
        <p className="flex items-center gap-3">{live ? <LiveBadge /> : <span className="text-muted">{s.status_label}</span>}<Rating value={s.rating} />{s.category && <Link to={`/${s.category.slug}`} className="underline underline-offset-4">{s.category.name}</Link>}</p>
        <h1 className="display mt-3 text-3xl sm:text-4xl">{s.title}</h1>
        {s.description && <p className="mt-4 max-w-[70ch] whitespace-pre-line text-lg text-white/90">{s.description}</p>}
        <div className="mt-6 flex flex-wrap gap-3"><ShareButton title={`${s.title} na TV da Quebrada`} path={`/ao-vivo/${s.id}`} />{s.program && <Link to={`/programa/${s.program.slug}`} className="btn-soft">{s.program.title}</Link>}</div>
        <div className="mt-3"><ReportButton target={{ stream: s.id }} title={s.title} /></div>
      </div>
    </div>
  )
}

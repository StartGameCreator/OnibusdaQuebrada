import { Loader2, Pause, Play, Radio, Volume2 } from 'lucide-react'
import { PageHeader, Loading } from '@/components/States'
import { useRadioStore } from './radioStore'
import { useRadio } from './useRadio'
import { AdSlot } from '@/modules/advertising/AdSlot'

const WEEKDAYS = ['Domingo', 'Segunda', 'Terça', 'Quarta', 'Quinta', 'Sexta', 'Sábado']

/** Rádio web Ônibus da Quebrada. Nunca toca sozinha: só após o toque em "Ouvir". */
export function RadioPage() {
  const { isLoading } = useRadio()
  const { station, playing, loading, error, volume, nowPlaying, play, pause, setVolume } = useRadioStore()

  if (isLoading) return <Loading />

  if (!station) {
    return (
      <>
        <PageHeader title="Rádio" subtitle="Rádio web Ônibus da Quebrada" />
        <div className="mx-4 rounded-3xl bg-ink p-6 text-center text-paper">
          <Radio size={40} className="mx-auto text-brand" />
          <h2 className="mt-3 text-lg font-bold">Em breve no ar</h2>
          <p className="mt-1 text-sm text-neutral-300">Música, notícias de trânsito e informação sobre mobilidade urbana na sua quebrada.</p>
        </div>
      </>
    )
  }

  const today = new Date().getDay()
  const todays = station.programs.filter((p) => p.weekday === today)

  return (
    <>
      <PageHeader title="Rádio" subtitle={station.name} />
      <div className="space-y-4 px-4">
        <section className="rounded-3xl bg-ink p-5 text-paper">
          <div className="flex items-center gap-4">
            <img src={nowPlaying?.art ?? station.logo_url ?? '/icons/icon-192.png'} alt="" className="size-20 rounded-2xl object-cover" />
            <div className="min-w-0">
              {(nowPlaying?.live || station.current_program) && <span className="rounded bg-alert px-1.5 py-0.5 text-[10px] font-bold uppercase">Ao vivo</span>}
              <p className="mt-1 truncate text-lg font-bold">{nowPlaying?.title ?? station.current_program?.name ?? station.name}</p>
              <p className="truncate text-sm text-neutral-300">{nowPlaying?.artist ?? nowPlaying?.streamer ?? station.current_program?.host ?? station.description}</p>
            </div>
          </div>
          <div className="mt-4 flex items-center gap-3">
            <button onClick={() => (playing ? pause() : play())} className="btn-primary size-16 rounded-full p-0" aria-label={playing ? 'Pausar rádio' : 'Ouvir rádio'}>
              {loading ? <Loader2 className="animate-spin" /> : playing ? <Pause size={28} /> : <Play size={28} />}
            </button>
            <label className="flex flex-1 items-center gap-2 text-sm">
              <Volume2 size={18} className="shrink-0" />
              <input type="range" min={0} max={1} step={0.05} value={volume} onChange={(e) => setVolume(Number(e.target.value))} className="w-full accent-[#FFD500]" aria-label="Volume" />
            </label>
          </div>
          {error && <p role="alert" className="mt-2 text-sm text-alert">{error}</p>}
          <p className="mt-3 text-xs text-neutral-400">Em segundo plano, a reprodução depende do navegador e do sistema do celular.</p>
        </section>

        <AdSlot placement="radio" />

        <section className="surface p-4">
          <h2 className="font-bold">Programação de hoje ({WEEKDAYS[today]})</h2>
          {todays.length === 0 ? <p className="mt-1 text-sm text-neutral-500">Programação musical contínua.</p> : (
            <ul className="mt-2 space-y-1 text-sm">
              {todays.map((p) => (
                <li key={p.id} className={station.current_program?.id === p.id ? 'font-bold' : ''}>
                  <span className="tabular-nums">{p.starts_at.slice(0, 5)}–{p.ends_at.slice(0, 5)}</span> · {p.name}{p.host ? ` com ${p.host}` : ''}
                </li>
              ))}
            </ul>
          )}
        </section>
      </div>
    </>
  )
}

import { useQuery } from '@tanstack/react-query'
import { useEffect } from 'react'
import { AlertTriangle, Bus, Loader2, Pause, Play } from 'lucide-react'
import { useRadioPlayer } from '@/stores/radioPlayer'
import { ECOSYSTEM } from '@/ecosystem'
import { api } from '@/services/api'

interface Occurrence { id: string; category_label: string; description: string | null; source_label: string; is_official: boolean }
interface RadioNow { stream_url: string | null; name: string; live: { is_live: boolean; streamer_name: string | null }; now_playing: { title: string; artist: string } | null; is_online: boolean | null }

/** Trânsito agora: ocorrências ativas registradas por motoristas e fiscais no Ônibus da Quebrada. */
export function TrafficWidget() {
  const q = useQuery({ queryKey: ['occurrences'], queryFn: () => api<{ data: Occurrence[] }>('/occurrences'), refetchInterval: 120_000 })
  const items = (q.data?.data ?? []).slice(0, 4)
  return (
    <section className="rounded-2xl border border-black/10 p-4 dark:border-white/10" aria-labelledby="transito-h">
      <h2 id="transito-h" className="flex items-center gap-2 font-extrabold"><AlertTriangle size={18} className="text-alert" /> Trânsito agora</h2>
      {items.length === 0 ? <p className="mt-2 text-sm text-neutral-500">Nenhuma ocorrência ativa nas vias acompanhadas.</p> : (
        <ul className="mt-2 divide-y divide-black/5 text-sm dark:divide-white/10">
          {items.map((o) => (
            <li key={o.id} className="py-2">
              <b>{o.category_label}</b>{o.description && ` — ${o.description}`}
              <span className="block text-xs text-neutral-500">{o.source_label}</span>
            </li>
          ))}
        </ul>
      )}
      <a href="https://onibus.daquebrada.app.br/ocorrencias" className="mt-3 flex items-center gap-1 text-sm font-semibold underline"><Bus size={14} /> Ver no mapa do Ônibus da Quebrada</a>
    </section>
  )
}

/** No ar na Rádio da Quebrada, com play: ouvir enquanto lê as notícias. */
export function RadioWidget() {
  const q = useRadioNow()
  const r = q.data?.data
  const { playing, loading, toggle, setSrc } = useRadioPlayer()
  useEffect(() => { setSrc(r?.stream_url ?? null) }, [r?.stream_url, setSrc])
  if (!r) return null
  return (
    <section aria-label="Rádio da Quebrada" className="flex items-center gap-3 rounded-2xl bg-ink p-4 text-paper">
      <button onClick={toggle} disabled={!r.stream_url} aria-label={playing ? 'Pausar a rádio' : 'Ouvir a Rádio da Quebrada'}
        className="grid size-12 shrink-0 place-items-center rounded-full bg-brand text-ink disabled:opacity-50">
        {loading ? <Loader2 className="animate-spin" /> : playing ? <Pause /> : <Play className="ml-0.5" />}
      </button>
      <a href={`${ECOSYSTEM.radio.url}/?utm_source=politica`} className="min-w-0">
        <span className="block text-xs uppercase text-neutral-400">{r.live.is_live ? `Ao vivo · ${r.live.streamer_name ?? ''}` : playing ? 'Você está ouvindo' : 'No ar na Rádio da Quebrada'}</span>
        <span className="block truncate font-bold">{r.now_playing ? `${r.now_playing.artist} — ${r.now_playing.title}` : r.name}</span>
      </a>
    </section>
  )
}

export function useRadioNow() {
  return useQuery({ queryKey: ['radio-now'], queryFn: () => api<{ data: RadioNow | null }>('/radio-web/now'), refetchInterval: 30_000 })
}

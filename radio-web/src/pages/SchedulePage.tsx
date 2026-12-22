import { useQuery } from '@tanstack/react-query'
import { api } from '@/services/api'
import { useStation, withRadio } from '@/stores/stationStore'
import { Loading, PageHeader } from '@/components/States'
import type { ScheduleData } from '@/types'

const WEEKDAYS = ['Domingo', 'Segunda', 'Terça', 'Quarta', 'Quinta', 'Sexta', 'Sábado']
const hm = (iso: string | null) => (iso ? new Date(iso).toLocaleString('pt-BR', { weekday: 'short', hour: '2-digit', minute: '2-digit' }) : '')

export function SchedulePage() {
  const slug = useStation((s) => s.slug)
  const q = useQuery({ queryKey: ['schedule', slug], queryFn: () => api<{ data: ScheduleData | null }>(withRadio('/radio-web/schedule', slug)), refetchInterval: 120_000 })
  const today = new Date().getDay()
  if (q.isLoading) return <Loading />
  const d = q.data?.data
  if (!d) return <PageHeader title="Programação" subtitle="Em breve" />

  return (
    <>
      <PageHeader title="Programação" subtitle="Horários de Brasília" />
      <div className="space-y-6 px-4">
        {d.upcoming.length > 0 && (
          <section>
            <h2 className="mb-2 font-bold">Agora e a seguir</h2>
            <ul className="space-y-2">
              {d.upcoming.map((e, i) => (
                <li key={i} className={`rounded-2xl p-3 ${e.is_now ? 'bg-brand text-ink' : 'bg-white/5'}`}>
                  <p className="text-xs font-semibold uppercase">{e.is_now ? 'No ar' : hm(e.start)}{e.type === 'streamer' && ' · ao vivo'}</p>
                  <p className="font-bold">{e.name}</p>
                  {e.description && <p className="text-sm opacity-80">{e.description}</p>}
                </li>
              ))}
            </ul>
          </section>
        )}
        <section>
          <h2 className="mb-2 font-bold">Grade da semana</h2>
          {d.programs.length === 0 ? <p className="text-sm text-neutral-400">Programação musical contínua, 24 horas.</p> : (
            [0, 1, 2, 3, 4, 5, 6].map((wd) => {
              const items = d.programs.filter((p) => p.weekday === wd)
              if (!items.length) return null
              return (
                <div key={wd} className="mb-4">
                  <h3 className={`mb-1 text-sm font-semibold ${wd === today ? 'text-brand' : 'text-neutral-400'}`}>{WEEKDAYS[wd]}{wd === today && ' (hoje)'}</h3>
                  <ul className="divide-y divide-white/10 rounded-2xl bg-white/5">
                    {items.map((p) => (
                      <li key={p.id} className={`p-3 ${d.current_program?.id === p.id ? 'border-l-4 border-hype' : ''}`}>
                        <span className="tabular-nums text-sm text-neutral-400">{p.starts_at.slice(0, 5)}–{p.ends_at.slice(0, 5)}</span>
                        <p className="font-semibold">{p.name}{p.host && <span className="font-normal text-neutral-400"> com {p.host}</span>}</p>
                        {p.description && <p className="text-sm text-neutral-400">{p.description}</p>}
                      </li>
                    ))}
                  </ul>
                </div>
              )
            })
          )}
        </section>
      </div>
    </>
  )
}

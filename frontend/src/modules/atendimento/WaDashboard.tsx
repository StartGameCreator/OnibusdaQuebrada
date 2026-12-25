import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { ErrorState, Loading } from '@/components/States'
import { wa } from '@/services/wacrm'
import { STATUS_LABEL, box, intentLabel, plural } from './common'

interface Dash {
  days: number; conversations: number; resolved_by_bot: number; bot_resolution_pct: number | null; first_response_median_s: number | null
  by_topic: { topic: string; label: string; total: number }[]; agent_messages: { agent: string; total: number }[]
  intents: { intent: string; total: number }[]; open_now: Record<string, number>; whatsapp: string
  survey: { sent: number; answered: number; average: number | null; scores: { score: number; total: number }[]; agents: { agent: string; average: number; total: number }[] }
}

const dur = (s: number | null) => s == null ? '—' : s < 60 ? `${Math.round(s)} s` : s < 3600 ? `${Math.round(s / 60)} min` : `${(s / 3600).toLocaleString('pt-BR', { maximumFractionDigits: 1 })} h`

export function Bars({ rows }: { rows: { label: string; total: number }[] }) {
  const max = Math.max(1, ...rows.map((r) => r.total))
  if (!rows.length) return <p className="text-sm text-neutral-500">Sem dados no período.</p>
  return (
    <ul className="space-y-1.5">
      {rows.map((r) => (
        <li key={r.label} className="text-sm">
          <div className="flex"><span className="truncate">{r.label}</span><span className="ml-auto tabular-nums">{r.total}</span></div>
          <div className="mt-0.5 h-2 rounded-full bg-neutral-100 dark:bg-neutral-800"><div className="h-2 rounded-full bg-emerald-600" style={{ width: `${(100 * r.total) / max}%` }} /></div>
        </li>
      ))}
    </ul>
  )
}

export function ServiceReport() {
  const [days, setDays] = useState(7)
  const r = useQuery({ queryKey: ['wa-dash', days], queryFn: () => wa<{ data: Dash }>(`/dashboard?days=${days}`) })
  if (r.isLoading) return <Loading />
  if (r.error) return <ErrorState error={r.error} />
  const d = r.data!.data
  const tiles: [string, string][] = [
    ['Conversas no período', String(d.conversations)],
    ['Resolvidas só pelo robô', d.bot_resolution_pct == null ? '—' : `${d.bot_resolution_pct}% (${d.resolved_by_bot})`],
    ['Tempo até a 1ª resposta humana (mediana)', dur(d.first_response_median_s)],
    ['Abertas agora', Object.entries(d.open_now).map(([k, n]) => `${STATUS_LABEL[k] ?? k}: ${n}`).join(' · ') || '0'],
  ]
  return (
    <div className="space-y-3">
      <div className="flex gap-1">{[1, 7, 30, 90].map((n) => <button key={n} type="button" onClick={() => setDays(n)} aria-pressed={days === n}
        className={`rounded-full px-3 py-1 text-xs font-semibold ${days === n ? 'bg-emerald-600 text-white' : 'bg-white ring-1 ring-black/10 dark:bg-neutral-900'}`}>{n === 1 ? 'Hoje' : `${n} dias`}</button>)}</div>
      <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        {tiles.map(([l, v]) => <div key={l} className={box}><p className="text-xs text-neutral-500">{l}</p><p className={`mt-1 font-black tabular-nums ${v.length > 14 ? 'text-base' : 'text-2xl'}`}>{v}</p></div>)}
      </div>
      <div className="grid gap-3 lg:grid-cols-3">
        <div className={box}><h2 className="mb-2 font-bold">Conversas por assunto</h2><Bars rows={d.by_topic.map((x) => ({ label: x.label, total: x.total }))} /></div>
        <div className={box}><h2 className="mb-2 font-bold">Mensagens por atendente</h2><Bars rows={d.agent_messages.map((x) => ({ label: x.agent, total: x.total }))} /></div>
        <div className={box}><h2 className="mb-2 font-bold">O que o robô entendeu</h2><Bars rows={d.intents.map((x) => ({ label: intentLabel(x.intent), total: x.total }))} /></div>
        <div className={`${box} lg:col-span-3`}><h2 className="mb-2 font-bold">Satisfação dos clientes</h2>
          {!d.survey.sent ? <p className="text-sm text-neutral-500">Nenhuma pesquisa enviada no período. O administrador liga em Ajustes, Robô e distribuição.</p> : (
            <div className="grid gap-4 sm:grid-cols-3">
              <div><p className="text-3xl font-black tabular-nums">{d.survey.average == null ? '—' : d.survey.average.toLocaleString('pt-BR', { minimumFractionDigits: 1 })}<span className="text-base font-normal text-neutral-500"> de 5</span></p>
                <p className="text-xs text-neutral-500">{plural(d.survey.answered, 'resposta', 'respostas')} de {plural(d.survey.sent, 'pesquisa enviada', 'pesquisas enviadas')}</p></div>
              <Bars rows={d.survey.answered ? d.survey.scores.map((x) => ({ label: `Nota ${x.score}`, total: x.total })) : []} />
              <ul className="text-sm">{d.survey.agents.map((a) => <li key={a.agent} className="flex border-t border-black/5 py-1.5 first:border-0 dark:border-white/10"><span className="truncate">{a.agent}</span>
                <span className="ml-auto shrink-0 tabular-nums"><b>{a.average.toLocaleString('pt-BR', { minimumFractionDigits: 1 })}</b> <span className="text-xs text-neutral-500">({plural(a.total, 'nota', 'notas')})</span></span></li>)}</ul>
            </div>)}</div>
      </div>
    </div>
  )
}

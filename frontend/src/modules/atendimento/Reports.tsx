import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { ErrorState, Loading } from '@/components/States'
import { wa } from '@/services/wacrm'
import { GoalsReport } from './Goals'
import { Bars, ServiceReport } from './WaDashboard'
import { box, chip, money, plural, type WaMe } from './common'

interface Rep {
  created: number; won: number; won_cents: number; won_without_value: number; lost: number; win_rate_pct: number | null; avg_ticket_cents: number | null
  cycle_days_median: number | null; open: number; open_cents: number; open_without_value: number
  stages: { stage: string; label: string; total: number; value_cents: number }[]; lost_reasons: { reason: string; total: number }[]
  agents: { agent: string; won: number; lost: number; won_cents: number }[]
}

export function Reports({ me }: { me: WaMe }) {
  const [view, setView] = useState<'vendas' | 'atendimento'>('vendas')
  return (
    <div className="mx-auto max-w-6xl space-y-3">
      <div className="flex gap-1">{([['vendas', 'Vendas'], ['atendimento', 'Atendimento']] as const).map(([k, l]) => <button key={k} type="button" aria-pressed={view === k} onClick={() => setView(k)} className={chip(view === k)}>{l}</button>)}</div>
      {view === 'vendas' ? <><GoalsReport me={me} /><SalesReport /></> : <ServiceReport />}
    </div>
  )
}

function SalesReport() {
  const [days, setDays] = useState(30)
  const r = useQuery({ queryKey: ['wa-sales', days], queryFn: () => wa<{ data: Rep }>(`/sales-report?days=${days}`), placeholderData: (p) => p })
  if (r.isLoading) return <Loading />
  if (r.error) return <ErrorState error={r.error} />
  const d = r.data!.data
  const noValue = (n: number) => n ? `${n} sem valor informado` : ''
  const tiles: [string, string, string][] = [
    ['Vendido no período', money(d.won_cents), [plural(d.won, 'negócio ganho', 'negócios ganhos'), noValue(d.won_without_value)].filter(Boolean).join(', ')],
    ['Em aberto agora', money(d.open_cents), [plural(d.open, 'negócio', 'negócios'), noValue(d.open_without_value)].filter(Boolean).join(', ')],
    ['Fechamento', d.win_rate_pct == null ? '—' : `${d.win_rate_pct}%`, `${plural(d.won, 'ganho', 'ganhos')} e ${plural(d.lost, 'perdido', 'perdidos')}`],
    ['Valor médio da venda', d.avg_ticket_cents == null ? '—' : money(d.avg_ticket_cents), d.cycle_days_median == null ? 'Nenhuma venda no período' : d.cycle_days_median < 1 ? 'Metade fecha em menos de 1 dia' : `Metade fecha em até ${plural(d.cycle_days_median, 'dia', 'dias')}`],
  ]
  return (
    <div className="space-y-3">
      <div className="flex gap-1">{[7, 30, 90, 365].map((n) => <button key={n} type="button" onClick={() => setDays(n)} aria-pressed={days === n} className={chip(days === n)}>{n === 365 ? '1 ano' : `${n} dias`}</button>)}</div>
      <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">{tiles.map(([l, v, s]) => <div key={l} className={box}><p className="text-xs text-neutral-500">{l}</p><p className="mt-1 text-lg font-black tabular-nums sm:text-2xl">{v}</p><p className="text-xs text-neutral-500">{s}</p></div>)}</div>
      <div className="grid gap-3 lg:grid-cols-3">
        <div className={box}><h2 className="mb-2 font-bold">Negócios abertos por etapa</h2><Bars rows={d.stages.map((x) => ({ label: `${x.label} · ${money(x.value_cents)}`, total: x.total }))} /></div>
        <div className={box}><h2 className="mb-2 font-bold">Por que perdemos</h2><Bars rows={d.lost_reasons.map((x) => ({ label: x.reason, total: x.total }))} /></div>
        <div className={box}><h2 className="mb-2 font-bold">Resultado por pessoa</h2>
          {d.agents.length ? <table className="w-full text-sm"><thead><tr className="text-left text-xs text-neutral-500"><th className="font-normal">Pessoa</th><th className="text-right font-normal">Ganhos</th><th className="text-right font-normal">Perdidos</th><th className="text-right font-normal">Vendido</th></tr></thead>
            <tbody>{d.agents.map((a) => <tr key={a.agent} className="border-t border-black/5 dark:border-white/10"><td className="py-1.5">{a.agent}</td><td className="text-right tabular-nums">{a.won}</td><td className="text-right tabular-nums">{a.lost}</td><td className="text-right font-semibold tabular-nums">{money(a.won_cents)}</td></tr>)}</tbody></table>
            : <p className="text-sm text-neutral-500">Sem dados no período.</p>}</div>
      </div>
    </div>
  )
}

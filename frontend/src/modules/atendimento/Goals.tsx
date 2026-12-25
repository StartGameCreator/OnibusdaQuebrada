import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ErrorState } from '@/components/States'
import { wa } from '@/services/wacrm'
import { Sheet } from './Sheet'
import { box, btnDark, btnLine, goalText, inp, money, moneyInput, parseMoney, plural, type WaGoal, type WaGoals, type WaMe } from './common'

const useGoals = () => useQuery({ queryKey: ['wa-goals'], queryFn: () => wa<{ data: WaGoals }>('/goals') })
const monthName = (ymd: string) => new Date(`${ymd}T12:00:00`).toLocaleDateString('pt-BR', { month: 'long' })

function Meter({ label, g, daysLeft, strong }: { label: string; g: WaGoal; daysLeft: number; strong?: boolean }) {
  const hit = g.pct != null && g.pct >= 100
  return (
    <div>
      <div className="flex flex-wrap items-baseline gap-x-2 text-sm"><span className={`min-w-0 truncate ${strong ? 'font-bold' : ''}`}>{label}</span>
        <span className="ml-auto shrink-0 tabular-nums"><b>{money(g.won_cents)}</b>{g.goal_cents ? <span className="text-neutral-500"> de {money(g.goal_cents)}</span> : null}</span></div>
      {g.goal_cents ? (
        <div role="progressbar" aria-label={`Meta: ${label}`} aria-valuemin={0} aria-valuemax={100} aria-valuenow={Math.min(100, g.pct ?? 0)} aria-valuetext={`${g.pct}%`}
          className={`mt-1 overflow-hidden rounded-full bg-neutral-200 dark:bg-neutral-700 ${strong ? 'h-3' : 'h-2'}`}>
          <div className="h-full rounded-full bg-emerald-600" style={{ width: `${Math.min(100, g.pct ?? 0)}%` }} /></div>) : null}
      <p className={`mt-0.5 text-xs ${hit ? 'font-semibold text-emerald-700 dark:text-emerald-400' : 'text-neutral-500'}`}>{goalText(g, daysLeft)}{g.won_without_value ? ` · ${plural(g.won_without_value, 'venda sem valor não somou', 'vendas sem valor não somaram')}` : ''}</p>
    </div>
  )
}

/** Hoje: só aparece quando há meta definida, com a da equipe e a de quem está usando. */
export function GoalsToday({ me }: { me: WaMe }) {
  const g = useGoals().data?.data
  const mine = g?.agents.find((a) => a.id === me.agent?.id && a.goal_cents)
  if (!g || (!g.team.goal_cents && !mine)) return null
  return (
    <section className={`${box} grid gap-3 sm:grid-cols-2 lg:col-span-2`}>
      <h2 className="font-black sm:col-span-2">Meta de {monthName(g.month)}</h2>
      {g.team.goal_cents ? <Meter strong label="Equipe" g={g.team} daysLeft={g.days_left} /> : null}
      {mine ? <Meter strong label="Você" g={mine} daysLeft={g.days_left} /> : null}
    </section>
  )
}

/** Números › Vendas: a equipe toda e, para o administrador, o botão de definir. */
export function GoalsReport({ me }: { me: WaMe }) {
  const r = useGoals()
  const [edit, setEdit] = useState(false)
  if (r.error) return <ErrorState error={r.error} />
  const g = r.data?.data
  if (!g) return null
  const any = !!g.team.goal_cents || g.agents.some((a) => a.goal_cents)
  if (!any && !me.is_admin) return null
  return (
    <section className={box}>
      <div className="mb-2 flex items-center gap-2"><h2 className="font-bold">Meta de {monthName(g.month)}</h2>
        {me.is_admin && <button type="button" className={`${btnLine} ml-auto`} onClick={() => setEdit(true)}>{any ? 'Mudar metas' : 'Definir metas'}</button>}</div>
      {any ? <div className="space-y-3"><Meter strong label="Equipe" g={g.team} daysLeft={g.days_left} />
        {g.agents.length > 0 && <div className="grid gap-3 sm:grid-cols-2">{g.agents.map((a) => <Meter key={a.id} label={a.name} g={a} daysLeft={g.days_left} />)}</div>}</div>
        : <p className="text-sm text-neutral-500">Diga quanto a equipe quer vender por mês. O andamento aparece aqui e na tela Hoje, contando só os negócios marcados como ganhos.</p>}
      {edit && <GoalsForm g={g} onClose={() => setEdit(false)} />}
    </section>
  )
}

function GoalsForm({ g, onClose }: { g: WaGoals; onClose: () => void }) {
  const qc = useQueryClient()
  const [team, setTeam] = useState(moneyInput(g.team.goal_cents))
  const [per, setPer] = useState<Record<number, string>>(Object.fromEntries(g.agents.map((a) => [a.id, moneyInput(a.goal_cents)])))
  const bad = [team, ...Object.values(per)].some((v) => parseMoney(v) === undefined)
  const save = useMutation({
    mutationFn: () => wa('/goals', { method: 'PUT', body: { team_cents: parseMoney(team), agents: Object.fromEntries(Object.entries(per).map(([k, v]) => [k, parseMoney(v)])) } }),
    onSuccess: () => { void qc.invalidateQueries({ queryKey: ['wa-goals'] }); onClose() },
  })
  const l = 'block text-xs font-semibold [&>input]:mt-1.5'
  return (
    <Sheet title="Metas de venda por mês" onClose={onClose}>
      <form className="grid gap-3" onSubmit={(e) => { e.preventDefault(); if (!bad) save.mutate() }}>
        <p className="text-sm text-neutral-500">Valem todo mês até você mudar. Deixe vazio para não ter meta.</p>
        <label className={l}>Equipe toda (R$)<input value={team} onChange={(e) => setTeam(e.target.value)} inputMode="decimal" className={inp} aria-invalid={parseMoney(team) === undefined} /></label>
        {g.agents.map((a) => <label key={a.id} className={l}>{a.name} (R$)<input value={per[a.id]} onChange={(e) => setPer({ ...per, [a.id]: e.target.value })} inputMode="decimal" className={inp} aria-invalid={parseMoney(per[a.id]) === undefined} /></label>)}
        {bad && <p className="text-xs text-red-700 dark:text-red-400">Use só números, como 10.000,00.</p>}
        {save.error && <ErrorState error={save.error} />}
        <button type="submit" disabled={bad || save.isPending} className={`${btnDark} min-h-11 px-4 text-sm`}>Salvar metas</button>
      </form>
    </Sheet>
  )
}

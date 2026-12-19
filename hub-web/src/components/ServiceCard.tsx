import { ArrowUpRight, Check } from 'lucide-react'
import type { Service } from '@/services/catalog'
import { useHandoff, useMe } from '@/services/session'

/** Um serviço na página da área: o que é, o que dá para fazer e o caminho até ele. */
export function ServiceCard({ s }: { s: Service }) {
  const { logged } = useMe()
  const handoff = useHandoff()
  const Icon = s.icon
  const busy = handoff.isPending && handoff.variables === s.app
  const connected = logged && !!s.app
  return (
    <article className="soft-card group grid gap-6 p-7 transition-shadow duration-300 hover:shadow-[0_1px_2px_rgb(0_0_0/0.04),0_24px_48px_-24px_rgb(0_0_0/0.25)] md:grid-cols-[1fr_auto] md:items-center md:p-9">
      <div className="flex gap-5">
        <span className="grid h-14 w-14 shrink-0 place-items-center rounded-2xl bg-brand transition-transform duration-300 group-hover:-rotate-6"><Icon className="h-6 w-6" aria-hidden /></span>
        <div className="min-w-0">
          <div className="flex flex-wrap items-center gap-2">
            <h3 className="text-2xl font-semibold tracking-tight">{s.name}</h3>
            {s.badge && <span className="rounded-full border border-ink/15 px-2.5 py-0.5 text-xs font-semibold">{s.badge}</span>}
          </div>
          <p className="mt-1 text-neutral-600">{s.tagline}</p>
          <ul className="mt-4 flex flex-wrap gap-x-5 gap-y-2 text-sm text-neutral-700">
            {s.features.map((f) => <li key={f} className="flex items-center gap-1.5"><Check className="h-4 w-4 text-neutral-400" aria-hidden />{f}</li>)}
          </ul>
        </div>
      </div>
      <div className="flex flex-col gap-2 md:w-52">
        {connected
          ? <button type="button" onClick={() => handoff.mutate(s.app!)} disabled={handoff.isPending} className="inline-flex items-center justify-center gap-2 rounded-full bg-ink px-5 py-3 text-sm font-semibold text-paper hover:bg-neutral-800 disabled:opacity-60">{busy ? 'Abrindo…' : 'Entrar conectado'}<ArrowUpRight className="h-4 w-4" aria-hidden /></button>
          : <a href={s.url} className="inline-flex items-center justify-center gap-2 rounded-full bg-ink px-5 py-3 text-sm font-semibold text-paper hover:bg-neutral-800">{s.cta ?? 'Acessar'}<ArrowUpRight className="h-4 w-4" aria-hidden /></a>}
        {connected && <a href={s.url} className="text-center text-xs text-neutral-500 underline-offset-4 hover:underline">abrir sem conectar</a>}
        {handoff.error && handoff.variables === s.app && <p className="text-center text-xs text-alert">{(handoff.error as Error).message}</p>}
      </div>
    </article>
  )
}

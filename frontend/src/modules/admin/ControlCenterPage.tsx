import { useMemo, useState } from 'react'
import { CircleCheck, ExternalLink, Search } from 'lucide-react'
import { useAuthStore } from '@/stores/authStore'
import { Empty, ErrorState } from '@/components/States'
import { AdminLink } from './AdminLink'
import { GROUPS, searchCatalog, sectorsFor, tabUrl } from './catalog'
import { usePending } from './usePending'

const num = (n: number) => n.toLocaleString('pt-BR')

/** Painel de controle único: busca, o que está esperando a equipe e todas as funções por setor. */
export function ControlCenterPage() {
  const roles = useAuthStore((s) => s.me?.roles)
  const sectors = useMemo(() => sectorsFor(roles ?? []), [roles])
  const [q, setQ] = useState('')
  const hits = useMemo(() => searchCatalog(sectors, q), [sectors, q])
  const pending = usePending()

  return (
    <div className="space-y-8">
      <header className="space-y-4">
        <h1 className="text-2xl font-extrabold">Painel de controle</h1>
        <label className="relative block max-w-2xl">
          <span className="sr-only">Buscar função</span>
          <Search size={20} className="pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 text-neutral-500" />
          <input type="search" value={q} onChange={(e) => setQ(e.target.value)} placeholder="O que você quer fazer? Ex.: playlists, faturas, aprovar motorista" className="field pl-12" />
        </label>
      </header>

      {q.trim() ? (
        <section aria-label="Resultado da busca" aria-live="polite">
          {hits.length === 0 ? <Empty title="Nenhuma função encontrada">Tente outra palavra ou veja os setores no menu.</Empty> : (
            <ul className="surface divide-y divide-black/5 dark:divide-white/10">
              {hits.map((h) => (
                <li key={h.to + h.label}>
                  <AdminLink to={h.to} className="block px-4 py-3 hover:bg-black/5 dark:hover:bg-white/10">
                    <span className="font-semibold">{h.label}</span> <span className="block text-xs text-neutral-500 dark:text-neutral-400">{h.where}</span>
                  </AdminLink>
                </li>
              ))}
            </ul>
          )}
        </section>
      ) : (
        <>
          <section aria-labelledby="fila">
            <h2 id="fila" className="mb-3 text-lg font-bold">Esperando você</h2>
            {pending.isError ? <ErrorState error={pending.error} /> : pending.isLoading ? <p role="status" className="text-sm text-neutral-500">Contando as pendências…</p>
              : pending.items.length === 0 ? <p className="flex items-center gap-2 text-sm"><CircleCheck size={18} className="text-live" /> Nada pendente agora.</p> : (
                <ul className="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                  {pending.items.map((p) => (
                    <li key={p.key}>
                      <AdminLink to={p.to} className="flex h-full items-center gap-3 rounded-xl bg-brand px-4 py-3 text-ink hover:bg-brand-strong">
                        <span className="min-w-8 text-2xl font-extrabold tabular-nums">{num(p.count)}</span>
                        <span className="text-sm font-medium">{p.label}</span>
                      </AdminLink>
                    </li>
                  ))}
                </ul>
              )}
          </section>

          {GROUPS.map((g) => {
            const list = sectors.filter((s) => s.group === g)
            if (!list.length) return null
            return (
              <section key={g} aria-label={g}>
                <h2 className="mb-3 text-lg font-bold">{g}</h2>
                <div className="gap-4 lg:columns-2 2xl:columns-3">
                  {list.map((sec) => (
                    <article key={sec.key} id={sec.key} className="surface mb-4 break-inside-avoid p-4">
                      <header className="mb-2 flex items-center gap-2">
                        <sec.icon size={20} aria-hidden />
                        <h3 className="font-bold">{sec.label}</h3>
                        {!!pending.bySector[sec.key] && <span className="rounded-full bg-brand px-2 text-xs font-bold text-ink">{num(pending.bySector[sec.key]!)} pendente{pending.bySector[sec.key] === 1 ? '' : 's'}</span>}
                        {sec.site && <a href={sec.site} target="_blank" rel="noopener" className="ml-auto inline-flex min-h-9 shrink-0 items-center gap-1 text-xs underline">Abrir site <ExternalLink size={12} /></a>}
                      </header>
                      <ul className="space-y-1">
                        {sec.screens.map((s) => (
                          <li key={s.to}>
                            <AdminLink to={s.to} className="flex min-h-10 items-center gap-1 text-sm font-semibold hover:underline">{s.label}</AdminLink>
                            {!!s.tabs?.length && (
                              <ul className="mb-2 flex flex-wrap gap-1.5">
                                {s.tabs.map((t) => <li key={t.aba}><AdminLink to={tabUrl(s, t)} className="inline-flex min-h-8 items-center rounded-lg bg-black/5 px-2.5 text-xs hover:bg-black/10 dark:bg-white/10 dark:hover:bg-white/20">{t.label}</AdminLink></li>)}
                              </ul>
                            )}
                          </li>
                        ))}
                      </ul>
                    </article>
                  ))}
                </div>
              </section>
            )
          })}
        </>
      )}
    </div>
  )
}

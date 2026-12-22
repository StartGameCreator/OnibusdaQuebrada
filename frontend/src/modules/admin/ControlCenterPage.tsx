import { useMemo, useState, type ReactNode } from 'react'
import { Link, useSearchParams } from 'react-router'
import { ArrowLeft, CircleCheck, Globe, Search, type LucideIcon } from 'lucide-react'
import { useAuthStore } from '@/stores/authStore'
import { Empty, ErrorState } from '@/components/States'
import { AdminLink } from './AdminLink'
import { directScreen, isExternal, searchCatalog, sectorsFor, tabUrl, type Sector } from './catalog'
import { usePending } from './usePending'

const num = (n: number) => n.toLocaleString('pt-BR')

/** Mosaico de 4 por fila, no computador e no celular (mesmo desenho do mosaico do rodapé dos sites). */
function Mosaic({ label, children }: { label: string; children: ReactNode }) {
  return <ul aria-label={label} className="grid max-w-4xl grid-cols-4 gap-2 sm:gap-3">{children}</ul>
}

function Tile({ to, icon: Icon, label, count = 0 }: { to: string; icon: LucideIcon; label: string; count?: number }) {
  return (
    <li className="relative">
      <AdminLink to={to} className="surface flex h-full min-h-24 flex-col items-center justify-center gap-1.5 px-1 py-2 text-center text-[11px] font-semibold leading-tight hover:bg-brand hover:text-ink sm:min-h-32 sm:gap-2.5 sm:px-3 sm:text-sm dark:hover:bg-brand dark:hover:text-ink">
        <span className="grid size-10 shrink-0 place-items-center rounded-xl bg-ink text-brand sm:size-12"><Icon aria-hidden className="size-5 sm:size-6" /></span>
        <span lang="pt-BR" className="w-full hyphens-auto break-words">{label}</span>
        {count > 0 && <span className="sr-only">{num(count)} pendente{count === 1 ? '' : 's'}</span>}
      </AdminLink>
      {count > 0 && <span aria-hidden className="pointer-events-none absolute right-1 top-1 min-w-6 rounded-full bg-alert px-1.5 text-center text-xs font-bold leading-6 text-white">{count > 99 ? '99+' : count}</span>}
    </li>
  )
}

/** Um setor aberto: o que está pendente nele e todas as telas e abas em mosaico. */
function SectorView({ sector, pending }: { sector: Sector; pending: ReturnType<typeof usePending> }) {
  const items = pending.items.filter((p) => p.sector === sector.key)
  return (
    <div className="space-y-6 pb-20 md:pb-0">
      <header className="flex items-center gap-2">
        <Link to="/admin" aria-label="Voltar aos setores" className="btn-ghost -ml-3 min-h-11 px-3"><ArrowLeft size={20} /></Link>
        <h1 className="text-2xl font-extrabold">{sector.label}</h1>
      </header>
      {items.length > 0 && (
        <ul aria-label="Pendências" className="max-w-4xl space-y-2">
          {items.map((p) => (
            <li key={p.key}>
              <AdminLink to={p.to} className="flex min-h-12 items-center gap-3 rounded-xl bg-brand px-4 py-2 text-ink hover:bg-brand-strong">
                <span className="text-xl font-extrabold tabular-nums">{num(p.count)}</span> <span className="text-sm font-medium">{p.label}</span>
              </AdminLink>
            </li>
          ))}
        </ul>
      )}
      <Mosaic label={`Telas de ${sector.label}`}>
        {sector.screens.map((s) => <Tile key={s.to} to={s.to} icon={s.icon} label={s.label} />)}
        {sector.site && <Tile to={sector.site} icon={Globe} label="Abrir site" />}
      </Mosaic>
      {sector.screens.filter((s) => s.tabs?.length).map((s) => (
        <section key={s.to}>
          <h2 className="mb-3 text-lg font-bold">{s.label}</h2>
          <Mosaic label={s.label}>{s.tabs!.map((t) => <Tile key={t.aba} to={tabUrl(s, t)} icon={t.icon} label={t.label} />)}</Mosaic>
        </section>
      ))}
    </div>
  )
}

/** Painel de controle único: busca e mosaico dos setores; tocar num setor (?setor=) mostra as funções dele. */
export function ControlCenterPage() {
  const roles = useAuthStore((s) => s.me?.roles)
  const sectors = useMemo(() => sectorsFor(roles ?? []), [roles])
  const [params] = useSearchParams()
  const [q, setQ] = useState('')
  const hits = useMemo(() => searchCatalog(sectors, q), [sectors, q])
  const pending = usePending()
  const total = pending.items.reduce((n, p) => n + p.count, 0)

  const open = sectors.find((s) => s.key === params.get('setor'))
  if (open) return <SectorView sector={open} pending={pending} />

  return (
    <div className="space-y-6 pb-20 md:pb-0">
      <header className="space-y-4">
        <h1 className="text-2xl font-extrabold">Painel de controle</h1>
        <label className="relative block max-w-4xl">
          <span className="sr-only">Buscar função</span>
          <Search size={20} className="pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 text-neutral-500" />
          <input type="search" value={q} onChange={(e) => setQ(e.target.value)} placeholder="Buscar função. Ex.: faturas" className="field pl-12" />
        </label>
      </header>

      {q.trim() ? (
        <section aria-label="Resultado da busca" aria-live="polite">
          {hits.length === 0 ? <Empty title="Nenhuma função encontrada">Tente outra palavra ou abra um setor.</Empty> : (
            <ul className="surface max-w-4xl divide-y divide-black/5 dark:divide-white/10">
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
          {pending.isError ? <ErrorState error={pending.error} /> : pending.isSuccess && (
            <p className="flex items-center gap-2 text-sm">
              {total === 0 ? <><CircleCheck size={18} className="text-live" /> Nada pendente agora.</> : `${num(total)} ${total === 1 ? 'pendência' : 'pendências'} esperando a equipe.`}
            </p>
          )}
          <Mosaic label="Setores">
            {sectors.map((s) => {
              const only = directScreen(s)
              return <Tile key={s.key} to={only && !isExternal(only.to) ? only.to : `/admin?setor=${s.key}`} icon={s.icon} label={s.short} count={pending.bySector[s.key]} />
            })}
          </Mosaic>
        </>
      )}
    </div>
  )
}

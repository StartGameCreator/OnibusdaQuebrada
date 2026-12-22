import { useEffect, useMemo, useState } from 'react'
import { NavLink, useLocation } from 'react-router'
import { ChevronDown, LayoutDashboard, Search } from 'lucide-react'
import { useAuthStore } from '@/stores/authStore'
import { AdminLink } from './AdminLink'
import { GROUPS, isExternal, searchCatalog, sectorsFor, type Sector } from './catalog'
import { usePending } from './usePending'

/** Tela do catálogo que corresponde ao endereço (a mais específica: /admin/radio/motor antes de /admin/radio). */
function currentScreen(sectors: Sector[], path: string) {
  let best = { sector: '', to: '' }
  for (const sec of sectors) {
    for (const s of sec.screens) {
      if ((path === s.to || path.startsWith(`${s.to}/`)) && s.to.length > best.to.length) best = { sector: sec.key, to: s.to }
    }
  }
  return best
}

const row = 'flex min-h-10 items-center gap-2 rounded-xl px-3 text-sm'
const hover = 'hover:bg-black/5 dark:hover:bg-white/10'

/** Menu do painel por setor: abre o setor da tela atual, com busca em todas as funções. */
export function AdminMenu({ onNavigate }: { onNavigate?: () => void }) {
  const roles = useAuthStore((s) => s.me?.roles)
  const sectors = useMemo(() => sectorsFor(roles ?? []), [roles])
  const { pathname } = useLocation()
  const current = currentScreen(sectors, pathname)
  const [open, setOpen] = useState(current.sector)
  const [q, setQ] = useState('')
  const { bySector } = usePending()
  useEffect(() => { if (current.sector) setOpen(current.sector) }, [current.sector])
  const hits = useMemo(() => searchCatalog(sectors, q), [sectors, q])
  const go = () => { setQ(''); onNavigate?.() }

  return (
    <nav aria-label="Painel de controle">
      <label className="relative mb-2 block">
        <span className="sr-only">Buscar no menu</span>
        <Search size={16} className="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-neutral-500" />
        <input type="search" value={q} onChange={(e) => setQ(e.target.value)} placeholder="Buscar função" className="field min-h-11 pl-9" />
      </label>
      {q.trim() ? (
        <ul>
          {hits.length === 0 && <li className="px-3 py-2 text-sm text-neutral-500">Nada encontrado.</li>}
          {hits.map((h) => (
            <li key={h.to + h.label}>
              <AdminLink to={h.to} onClick={go} className={`block rounded-xl px-3 py-2 text-sm ${hover}`}>
                {h.label} <span className="block text-xs text-neutral-500 dark:text-neutral-400">{h.where}</span>
              </AdminLink>
            </li>
          ))}
        </ul>
      ) : (
        <>
          <NavLink to="/admin" end onClick={go} className={({ isActive }) => `${row} font-semibold ${isActive ? 'bg-brand text-ink' : hover}`}>
            <LayoutDashboard size={18} /> Visão geral
          </NavLink>
          {GROUPS.map((g) => {
            const list = sectors.filter((s) => s.group === g)
            if (!list.length) return null
            return (
              <div key={g} className="mt-4">
                <p className="px-3 pb-1 text-xs font-semibold text-neutral-500 dark:text-neutral-400">{g}</p>
                {list.map((sec) => {
                  const isOpen = open === sec.key
                  return (
                    <div key={sec.key}>
                      <button type="button" aria-expanded={isOpen} onClick={() => setOpen(isOpen ? '' : sec.key)} className={`${row} w-full text-left font-medium ${hover}`}>
                        <sec.icon size={18} className="shrink-0" /> <span className="min-w-0 flex-1">{sec.label}</span>
                        {!!bySector[sec.key] && <span className="rounded-full bg-brand px-1.5 text-xs font-bold text-ink" title="Pendências">{bySector[sec.key]!.toLocaleString('pt-BR')}</span>}
                        <ChevronDown size={16} className={`shrink-0 opacity-60 ${isOpen ? 'rotate-180' : ''}`} />
                      </button>
                      {isOpen && (
                        <ul className="mb-1 ml-5 border-l border-black/10 pl-2 dark:border-white/15">
                          {sec.screens.map((s) => (
                            <li key={s.to}>
                              <AdminLink to={s.to} onClick={go} className={`${row} py-1 ${!isExternal(s.to) && s.to === current.to ? 'bg-brand font-semibold text-ink' : hover}`}>{s.label}</AdminLink>
                            </li>
                          ))}
                          {sec.site && <li><AdminLink to={sec.site} onClick={go} className={`${row} py-1 text-neutral-600 dark:text-neutral-300 ${hover}`}>Abrir site</AdminLink></li>}
                        </ul>
                      )}
                    </div>
                  )
                })}
              </div>
            )
          })}
        </>
      )}
    </nav>
  )
}

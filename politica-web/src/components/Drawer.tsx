import { useEffect, useRef, useState, type FormEvent } from 'react'
import { Link, NavLink, useNavigate } from 'react-router'
import { Building2, Bus, Car, ChevronDown, Clock, ExternalLink, Home, Info, MapPin, Megaphone, Music, Newspaper, PlayCircle, Radio, Repeat2, Rss, Search, Send, ShoppingBag, Wrench, X, GraduationCap, PartyPopper, Landmark, CarTaxiFront, Hammer } from 'lucide-react'
import { LogoMark } from './Logo'
import { AdminAccess } from './AdminAccess'
import { ECOSYSTEM } from '@/ecosystem'
import { placeLabel, placePath, usePlace } from '@/stores/regionStore'
import { PlacePicker } from './PlacePicker'
import { useUi } from '@/stores/uiStore'
import type { Category } from '@/types'

const eco = [
  { ...ECOSYSTEM.noticias, icon: Newspaper },
  { ...ECOSYSTEM.onibus, icon: Bus },
  { ...ECOSYSTEM.radio, icon: Radio },
  { ...ECOSYSTEM.imoveis, icon: Building2 },
  { ...ECOSYSTEM.gambiras, icon: Repeat2 },
  { ...ECOSYSTEM.carangos, icon: Car },
  { ...ECOSYSTEM.cultura, icon: Music },
  { ...ECOSYSTEM.profissionais, icon: Wrench }, { ...ECOSYSTEM.cursos, icon: GraduationCap }, { ...ECOSYSTEM.eventos, icon: PartyPopper }, { ...ECOSYSTEM.motorista, icon: CarTaxiFront }, { ...ECOSYSTEM.marceneiro, icon: Hammer },
  { ...ECOSYSTEM.anuncie, icon: Megaphone },
]

/**
 * Menu lateral do portal (desliza da esquerda para a direita): busca, capa, últimas, vídeos,
 * editorias, "Sua quebrada" e os sites do ecossistema Daquebrada. Acessível: foco preso,
 * Esc fecha, foco volta ao botão que abriu e sem animação para quem prefere menos movimento.
 */
export function Drawer({ open, onClose, categories }: { open: boolean; onClose: () => void; categories: Category[] }) {
  const panel = useRef<HTMLDivElement>(null)
  const opener = useRef<Element | null>(null)
  const navigate = useNavigate()
  const [q, setQ] = useState('')
  const [regionsOpen, setRegionsOpen] = useState(false)
  const { place, setPlace } = usePlace()
  const regionPicker = useUi((s) => s.regionPicker)
  useEffect(() => { if (open && regionPicker) setRegionsOpen(true) }, [open, regionPicker])

  useEffect(() => {
    if (!open) return
    opener.current = document.activeElement
    document.body.style.overflow = 'hidden'
    panel.current?.querySelector<HTMLElement>('input, button, a')?.focus()
    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') onClose()
      if (e.key !== 'Tab' || !panel.current) return
      const f = panel.current.querySelectorAll<HTMLElement>('a[href], button:not([disabled]), input')
      if (!f.length) return
      const first = f[0], last = f[f.length - 1]
      if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus() }
      else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus() }
    }
    document.addEventListener('keydown', onKey)
    return () => {
      document.body.style.overflow = ''
      document.removeEventListener('keydown', onKey)
      ;(opener.current as HTMLElement | null)?.focus?.()
    }
  }, [open, onClose])

  const search = (e: FormEvent) => { e.preventDefault(); if (q.trim()) { navigate(`/busca?q=${encodeURIComponent(q.trim())}`); onClose() } }
  const item = 'flex min-h-11 items-center gap-3 rounded-lg px-3 text-[15px] font-semibold transition-colors'
  const active = ({ isActive }: { isActive: boolean }) => `${item} ${isActive ? 'bg-brand text-ink' : 'hover:bg-black/5 dark:hover:bg-white/10'}`
  const heading = 'px-3 pb-1 pt-4 text-[11px] font-extrabold uppercase tracking-widest text-neutral-500'

  return (
    <div className={`fixed inset-0 z-[60] ${open ? '' : 'pointer-events-none'}`} aria-hidden={!open}>
      <div className={`absolute inset-0 bg-black/55 transition-opacity duration-300 motion-reduce:transition-none ${open ? 'opacity-100' : 'opacity-0'}`} onClick={onClose} />
      <div
        ref={panel}
        role="dialog"
        aria-modal="true"
        aria-label="Menu Política da Quebrada"
        inert={!open ? true : undefined}
        className={`absolute inset-y-0 left-0 flex w-[88vw] max-w-[360px] flex-col overflow-y-auto bg-paper text-ink shadow-2xl transition-transform duration-300 ease-out motion-reduce:transition-none dark:bg-neutral-950 dark:text-paper ${open ? 'translate-x-0' : '-translate-x-full'}`}
      >
        <div className="flex items-center justify-between bg-brand px-4 pb-3 pt-[max(0.75rem,env(safe-area-inset-top))] text-ink">
          <span className="flex items-center gap-2 font-extrabold"><LogoMark size={28} /> Menu</span>
          <button onClick={onClose} aria-label="Fechar menu" className="rounded-full p-2 hover:bg-black/10"><X size={22} /></button>
        </div>

        <AdminAccess />

        <form onSubmit={search} role="search" className="relative px-4 pt-4">
          <Search size={16} className="absolute left-7 top-[1.95rem] text-neutral-400" aria-hidden="true" />
          <input className="field min-h-11 pl-9" placeholder="Buscar no portal" value={q} onChange={(e) => setQ(e.target.value)} aria-label="Buscar no portal" />
        </form>

        <nav aria-label="Portal" className="px-2">
          <p className={heading}>Política da Quebrada</p>
          <NavLink to="/" end onClick={onClose} className={active}><Home size={18} /> Capa</NavLink>
          <NavLink to="/ultimas" onClick={onClose} className={active}><Clock size={18} /> Últimas notícias</NavLink>
          <NavLink to="/videos" onClick={onClose} className={active}><PlayCircle size={18} /> Vídeos</NavLink>
          <NavLink to="/estados" onClick={onClose} className={active}><MapPin size={18} /> Política por estado</NavLink>
          <NavLink to="/nacional" onClick={onClose} className={active}><Landmark size={18} /> Nacional (Congresso e governo)</NavLink>
          <NavLink to="/envie-sua-pauta" onClick={onClose} className={active}><Send size={18} /> Envie sua pauta</NavLink>
        </nav>

        {categories.length > 0 && (
          <nav aria-label="Editorias" className="px-2">
            <p className={heading}>Editorias</p>
            {categories.map((c) => (
              <NavLink key={c.slug} to={`/editoria/${c.slug}`} onClick={onClose} className={active}>
                <span className="size-2.5 shrink-0 rounded-full" style={{ background: c.color }} aria-hidden="true" /> {c.name}
              </NavLink>
            ))}
          </nav>
        )}

        <div className="px-2">
          <p className={heading}>Sua região (IBGE)</p>
          <button onClick={() => setRegionsOpen(!regionsOpen)} aria-expanded={regionsOpen} className={`${item} w-full hover:bg-black/5 dark:hover:bg-white/10`}>
            <MapPin size={18} className="text-alert" /> <span className="flex-1 text-left">{place ? placeLabel(place) : 'Escolher estado e cidade'}</span>
            <ChevronDown size={16} className={`transition-transform ${regionsOpen ? 'rotate-180' : ''}`} />
          </button>
          {regionsOpen && (
            <div className="mb-2 space-y-2 px-3 pt-1">
              <PlacePicker onDone={onClose} compact />
              {place && <div className="flex gap-3 text-sm"><Link to={placePath(place)} onClick={onClose} className="font-bold underline">Abrir {placeLabel(place)}</Link><button onClick={() => setPlace(null)} className="text-neutral-500 underline">Limpar</button></div>}
            </div>
          )}
        </div>

        <nav aria-label="Ecossistema Daquebrada" className="mt-2 bg-ink px-2 pb-3 text-paper">
          <p className={`${heading} text-neutral-400`}>Ecossistema Daquebrada</p>
          <a href={ECOSYSTEM.lojas.url} rel="noopener" className="mx-1 mb-1 flex items-center gap-3 rounded-xl bg-brand p-3 text-ink hover:bg-brand-strong">
            <span className="grid size-10 shrink-0 place-items-center rounded-lg bg-ink text-brand"><ShoppingBag size={20} /></span>
            <span className="min-w-0 flex-1">
              <span className="flex items-center gap-2 font-extrabold">{ECOSYSTEM.lojas.name}<span className="rounded bg-ink px-1.5 text-[10px] uppercase text-brand">{ECOSYSTEM.lojas.badge}</span></span>
              <span className="block text-xs">{ECOSYSTEM.lojas.tagline}</span>
            </span>
            <ExternalLink size={14} />
          </a>
          {eco.map(({ name, url, tagline, icon: Icon }) => (
            <a key={url} href={url} className={`${item} min-h-14 hover:bg-white/10`} rel="noopener">
              <span className="grid size-9 shrink-0 place-items-center rounded-lg bg-brand text-ink"><Icon size={18} /></span>
              <span className="min-w-0 flex-1"><span className="block">{name}</span><span className="block truncate text-xs font-normal text-neutral-400">{tagline}</span></span>
              <ExternalLink size={14} className="text-neutral-500" />
            </a>
          ))}
        </nav>

        <div className="space-y-2 px-5 py-5 text-sm text-neutral-500">
          <Link to="/expediente" onClick={onClose} className="flex items-center gap-2 hover:underline"><Info size={14} /> Expediente e política editorial</Link>
          <Link to="/privacidade" onClick={onClose} className="flex items-center gap-2 hover:underline"><Newspaper size={14} /> Privacidade</Link>
          <a href="https://api.daquebrada.app.br/api/v1/news/feed.xml?portal=politica" className="flex items-center gap-2 hover:underline"><Rss size={14} /> RSS</a>
          <p className="pt-2 text-xs">Daquebrada · daquebrada.app.br</p>
        </div>
      </div>
    </div>
  )
}

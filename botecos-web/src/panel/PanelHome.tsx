import { Link } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { ChevronRight, ClipboardCheck, Plus } from 'lucide-react'
import { api } from '@/services/api'
import { useMe } from '@/services/session'
import type { PlaceCard as P } from '@/services/types'
import { Cover } from '@/components/PlaceCard'
import { Empty, ErrorNote, NeedLogin, Spinner } from '@/components/Ui'
import { useSeo } from '@/components/useSeo'

export const STATUS_STYLE: Record<string, string> = { published: 'bg-ok text-white', pending: 'bg-brand text-ink', rejected: 'bg-alert text-white', suspended: 'bg-alert text-white', draft: 'bg-line text-ink', paused: 'bg-line text-ink' }

export default function PanelHome() {
  const { logged } = useMe()
  useSeo({ title: 'Meu painel | Botecos da Quebrada', noindex: true })
  const r = useQuery({ queryKey: ['mine'], queryFn: () => api<{ data: { places: (P & { status: string; status_label: string })[]; juror: boolean } }>('/botecos/painel'), enabled: logged })
  if (!logged) return <NeedLogin title="Meu estabelecimento" />
  if (r.isLoading) return <Spinner />
  if (r.error) return <div className="wrap py-16"><ErrorNote error={r.error} /></div>
  const { places, juror } = r.data!.data
  return (
    <div className="wrap max-w-3xl pb-16 pt-8">
      <div className="flex flex-wrap items-center justify-between gap-3"><h1 className="display text-4xl">Meus estabelecimentos</h1><Link to="/cadastrar" className="btn-dark btn-sm"><Plus className="size-4" aria-hidden />Cadastrar outro</Link></div>
      {juror && <Link to="/jurado" className="mt-6 flex items-center gap-3 rounded-2xl bg-ink p-4 font-bold text-paper"><ClipboardCheck className="size-6 text-brand" aria-hidden />Você é jurado do concurso. Abrir as minhas visitas<ChevronRight className="ml-auto size-5" aria-hidden /></Link>}
      <ul className="mt-6 space-y-3">{places.map((p) => <li key={p.id}><Link to={`/painel/${p.id}`} className="surface flex items-center gap-4 overflow-hidden pr-4 hover:shadow-lg"><Cover src={p.cover} icon={p.category.icon} alt="" className="h-24 w-28 shrink-0" /><span className="min-w-0 flex-1"><span className="display block truncate text-xl">{p.name}</span><span className="block truncate text-sm text-muted">{[p.category.name, p.neighborhood].filter(Boolean).join(' · ')}</span><span className={`mt-1 inline-block rounded-full px-2.5 py-0.5 text-xs font-bold ${STATUS_STYLE[p.status]}`}>{p.status_label}</span></span><ChevronRight className="size-5 shrink-0" aria-hidden /></Link></li>)}</ul>
      {!places.length && <div className="mt-6"><Empty title="Nenhum estabelecimento nesta conta"><Link to="/cadastrar" className="btn-dark mt-3">Cadastrar agora</Link></Empty></div>}
    </div>
  )
}

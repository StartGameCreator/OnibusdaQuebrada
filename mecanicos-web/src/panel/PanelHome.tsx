import { Link } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ChevronRight, Plus } from 'lucide-react'
import { api } from '@/services/api'
import { useMe } from '@/services/session'
import type { Card } from '@/services/types'
import { area, Cover } from '@/components/WorkshopCard'
import { Empty, ErrorNote, NeedLogin, Spinner } from '@/components/Ui'
import { useSeo } from '@/components/useSeo'

export const STATUS_STYLE: Record<string, string> = { approved: 'bg-ok text-white', pending: 'bg-brand text-ink', reviewing: 'bg-brand text-ink', rejected: 'bg-alert text-white', suspended: 'bg-alert text-white', draft: 'bg-line text-ink' }
interface Mine { workshops: (Card & { status: string; status_label: string; paused: boolean; role: string })[]; invites: { id: number; workshop: string; role: string }[] }

export default function PanelHome() {
  const { logged } = useMe()
  const qc = useQueryClient()
  useSeo({ title: 'Minhas oficinas | Mecânicos da Quebrada', noindex: true })
  const r = useQuery({ queryKey: ['mine'], queryFn: () => api<{ data: Mine }>('/mecanicos/painel'), enabled: logged })
  const answer = useMutation({ mutationFn: (v: { id: number; accept: boolean }) => api<{ data: Mine }>(`/mecanicos/convites/${v.id}`, { method: 'POST', body: { accept: v.accept } }), onSuccess: (x) => qc.setQueryData(['mine'], x) })
  if (!logged) return <NeedLogin title="Painel da oficina" />
  if (r.isLoading) return <Spinner />
  if (r.error) return <div className="wrap py-16"><ErrorNote error={r.error} /></div>
  const { workshops, invites } = r.data!.data
  return (
    <div className="wrap max-w-3xl pb-16 pt-8">
      <div className="flex flex-wrap items-center justify-between gap-3"><h1 className="display text-4xl">Minhas oficinas</h1><Link to="/cadastrar" className="btn-dark btn-sm"><Plus className="size-4" aria-hidden />Cadastrar oficina</Link></div>
      {invites.map((i) => <div key={i.id} className="mt-5 flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-brand p-4"><span><b>{i.workshop}</b> convidou você para a equipe como {i.role.toLowerCase()}.</span><span className="flex gap-2"><button type="button" disabled={answer.isPending} onClick={() => answer.mutate({ id: i.id, accept: true })} className="btn-dark btn-sm">Aceitar</button><button type="button" disabled={answer.isPending} onClick={() => answer.mutate({ id: i.id, accept: false })} className="btn-line btn-sm">Recusar</button></span></div>)}
      {answer.error && <div className="mt-3"><ErrorNote error={answer.error} /></div>}
      <ul className="mt-6 space-y-3">{workshops.map((w) => <li key={w.id}><Link to={`/painel/${w.id}`} className="surface flex items-center gap-4 overflow-hidden pr-4 hover:shadow-lg"><Cover src={w.cover} icon={w.category?.icon} alt="" className="h-24 w-28 shrink-0" /><span className="min-w-0 flex-1"><span className="display block truncate text-xl">{w.name}</span><span className="block truncate text-sm text-muted">{[area(w), w.role].filter(Boolean).join(' · ')}</span><span className={`mt-1 inline-block rounded-full px-2.5 py-0.5 text-xs font-bold ${STATUS_STYLE[w.status]}`}>{w.paused && w.status === 'approved' ? 'Pausada' : w.status_label}</span></span><ChevronRight className="size-5 shrink-0" aria-hidden /></Link></li>)}</ul>
      {!workshops.length && !invites.length && <div className="mt-6"><Empty title="Nenhuma oficina nesta conta">Cadastre a sua ou peça ao responsável para convidar você pelo e-mail desta conta.<br /><Link to="/cadastrar" className="btn-dark mt-4">Cadastrar agora</Link></Empty></div>}
    </div>
  )
}

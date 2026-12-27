import { Link } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ChevronRight, Plus } from 'lucide-react'
import { api } from '@/services/api'
import { useMe } from '@/services/session'
import type { Managed, Open } from '@/services/types'
import { Photo } from '@/components/StoreCard'
import { Empty, ErrorNote, NeedLogin, Spinner } from '@/components/Ui'
import { useSeo } from '@/components/useSeo'

export const STATUS_STYLE: Record<Managed['status'], string> = { draft: 'bg-neutral-200', pending: 'bg-brand', reviewing: 'bg-brand', approved: 'bg-ok text-white', rejected: 'bg-alert text-white', suspended: 'bg-alert text-white' }
interface Mine { stores: { id: number; name: string; slug: string; logo: string | null; city: string | null; status: Managed['status']; status_label: string; open: Open; role: string }[]; invites: { id: number; store: string; role: string }[] }

export default function PanelHome() {
  const { logged } = useMe()
  const qc = useQueryClient()
  const r = useQuery({ queryKey: ['mine'], enabled: logged, queryFn: () => api<{ data: Mine }>('/delivery/painel') })
  const answer = useMutation({ mutationFn: (v: { id: number; accept: boolean }) => api<{ data: Mine }>(`/delivery/convites/${v.id}`, { method: 'POST', body: { accept: v.accept } }), onSuccess: (d) => { qc.setQueryData(['mine'], d); void qc.invalidateQueries({ queryKey: ['account'] }) } })
  useSeo({ title: 'Painel da loja | Delivery Food da Quebrada', noindex: true })
  if (!logged) return <NeedLogin title="Painel da loja" />
  if (r.isLoading) return <Spinner />
  const d = r.data?.data
  return (
    <div className="wrap max-w-3xl pb-16 pt-8"><div className="mb-5 flex flex-wrap items-center justify-between gap-3"><h1 className="display text-4xl">Minhas lojas</h1><Link to="/cadastrar" className="btn-dark btn-sm"><Plus className="size-4" aria-hidden />Nova loja</Link></div>
      {!!(r.error ?? answer.error) && <ErrorNote error={r.error ?? answer.error} />}
      {d?.invites.map((i) => <section key={i.id} className="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-brand p-5"><p><b>{i.store}</b> convidou você para a equipe como <b>{i.role}</b>.</p><div className="flex gap-2"><button type="button" disabled={answer.isPending} onClick={() => answer.mutate({ id: i.id, accept: true })} className="btn-dark btn-sm">Aceitar</button><button type="button" disabled={answer.isPending} onClick={() => answer.mutate({ id: i.id, accept: false })} className="btn-line btn-sm">Recusar</button></div></section>)}
      {d && !d.stores.length && <Empty title="Nenhuma loja ainda"><Link to="/cadastrar" className="btn-dark mt-2">Cadastrar minha loja</Link></Empty>}
      <ul className="space-y-3">{d?.stores.map((s) => <li key={s.id}><Link to={`/painel/${s.id}`} className="surface flex items-center gap-4 p-4 hover:shadow-lg"><Photo src={s.logo} className="size-14 shrink-0 rounded-xl" /><span className="min-w-0 flex-1"><b className="block text-lg">{s.name}</b><span className="text-sm text-muted">{[s.city, s.role].filter(Boolean).join(' · ')}</span></span><span className={`rounded-full px-3 py-1 text-xs font-bold ${STATUS_STYLE[s.status]}`}>{s.status === 'approved' ? (s.open.ok ? 'Aberta' : 'Fechada') : s.status_label}</span><ChevronRight className="size-5 shrink-0" aria-hidden /></Link></li>)}</ul></div>
  )
}

import { useState } from 'react'
import { Link, useParams, useSearchParams } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ExternalLink } from 'lucide-react'
import { api } from '@/services/api'
import { useMe } from '@/services/session'
import type { Managed } from '@/services/types'
import { ErrorNote, NeedLogin, Spinner } from '@/components/Ui'
import { useSeo } from '@/components/useSeo'
import { STATUS_STYLE } from './PanelHome'
import { DataTab, HoursTab } from './DataTabs'
import { MenuTab, PhotosTab } from './ContentTabs'
import { ContestTab, NumbersTab } from './ResultTabs'

export const base = (id: number) => `/botecos/painel/${id}`
/** Toda gravação do cadastro devolve o estabelecimento inteiro: guarda no cache e as abas se atualizam. */
export function useSaved(id: number) {
  const qc = useQueryClient()
  return (r?: { data: Managed }) => { if (r?.data?.status) qc.setQueryData(['panel', String(id)], r); else void qc.invalidateQueries({ queryKey: ['panel', String(id)] }); void qc.invalidateQueries({ queryKey: ['mine'] }); void qc.invalidateQueries({ queryKey: ['place'] }) }
}

const TABS = [['dados', 'Dados'], ['horario', 'Horário'], ['fotos', 'Fotos'], ['cardapio', 'Cardápio'], ['concurso', 'Concurso'], ['numeros', 'Números']] as const

export default function PlacePanel() {
  const { id = '' } = useParams()
  const { logged } = useMe()
  const [params, setParams] = useSearchParams()
  const tab = TABS.find(([k]) => k === params.get('aba'))?.[0] ?? 'dados'
  const r = useQuery({ queryKey: ['panel', id], queryFn: () => api<{ data: Managed }>(`/botecos/painel/${id}`), enabled: logged, refetchOnWindowFocus: false })
  useSeo({ title: `${r.data?.data.name ?? 'Painel'} | Botecos da Quebrada`, noindex: true })
  if (!logged) return <NeedLogin title="Meu estabelecimento" />
  if (r.isLoading) return <Spinner />
  if (r.error) return <div className="wrap max-w-xl py-20"><ErrorNote error={r.error} /><Link to="/painel" className="btn-line mt-5">Voltar</Link></div>
  const p = r.data!.data
  return (
    <div className="wrap max-w-4xl pb-20 pt-8">
      <div className="flex flex-wrap items-center gap-3"><div className="min-w-0 basis-full sm:flex-1 sm:basis-0"><Link to="/painel" className="text-sm text-muted hover:underline">Meus estabelecimentos</Link><h1 className="display text-4xl">{p.name}</h1></div>
        <span className={`rounded-full px-3 py-1 text-sm font-bold ${STATUS_STYLE[p.status]}`}>{p.status_label}</span>{p.status === 'published' && <Link to={`/estabelecimento/${p.slug}`} className="btn-line btn-sm"><ExternalLink className="size-4" aria-hidden />Ver página</Link>}</div>
      <StatusCard p={p} />
      <div role="tablist" aria-label="Seções do cadastro" className="no-bar -mx-4 mt-6 flex gap-1 overflow-x-auto border-b border-line px-4">{TABS.map(([k, l]) => <button key={k} role="tab" type="button" aria-selected={tab === k} onClick={() => setParams({ aba: k }, { replace: true, preventScrollReset: true })} className={`min-h-11 shrink-0 border-b-[3px] px-3 text-sm font-bold ${tab === k ? 'border-ink text-ink' : 'border-transparent text-muted hover:text-ink'}`}>{l}</button>)}</div>
      <div role="tabpanel" className="pt-6">
        {tab === 'dados' && <DataTab key={p.id} p={p} />}{tab === 'horario' && <HoursTab key={p.id} p={p} />}{tab === 'fotos' && <PhotosTab p={p} />}{tab === 'cardapio' && <MenuTab p={p} />}{tab === 'concurso' && <ContestTab p={p} />}{tab === 'numeros' && <NumbersTab p={p} />}
      </div>
    </div>
  )
}

function StatusCard({ p }: { p: Managed }) {
  const saved = useSaved(p.id)
  const [sent, setSent] = useState(false)
  const act = useMutation({ mutationFn: (v: { path: string; body?: unknown }) => api<{ data: Managed }>(`${base(p.id)}/${v.path}`, { method: 'POST', body: v.body ?? {} }), onSuccess: (r) => { saved(r); setSent(true) } })
  const err = act.error && <div className="mt-3"><ErrorNote error={act.error} /></div>
  const card = 'surface mt-5 p-5 text-sm'
  if (p.status === 'draft' || p.status === 'rejected') return (
    <section className={card}>
      {p.status === 'rejected' && <p className="mb-3 rounded-xl bg-alert/10 p-3"><b>A equipe pediu um ajuste:</b> {p.review_note}</p>}
      {p.missing.length ? <><b>Falta pouco para publicar.</b> Complete: {p.missing.join(', ')}.</> : <div className="flex flex-wrap items-center justify-between gap-3"><span><b>Tudo pronto.</b> Fotos e cardápio ajudam bastante, mas dá para colocar depois.</span><button type="button" disabled={act.isPending} onClick={() => act.mutate({ path: 'enviar' })} className="btn-dark">Enviar para publicação</button></div>}{err}
    </section>
  )
  if (p.status === 'pending') return <section className={card} role={sent ? 'status' : undefined}><b>Cadastro enviado.</b> A equipe vai conferir e publicar. Você pode continuar melhorando as fotos e o cardápio.</section>
  if (p.status === 'suspended') return <section className={card}><b>Suspenso pela equipe.</b> {p.review_note}</section>
  return <section className={`${card} flex flex-wrap items-center justify-between gap-3`}><span>{p.status === 'paused' ? <><b>Sua página está fora do ar</b> porque você pausou.</> : <><b>Sua página está no ar.</b>{p.featured_until && ` ${p.featured ?? 'Destaque'} até ${new Date(p.featured_until).toLocaleDateString('pt-BR')}.`}</>}</span><button type="button" disabled={act.isPending} onClick={() => act.mutate({ path: 'pausar', body: { on: p.status === 'published' } })} className="btn-line btn-sm">{p.status === 'paused' ? 'Voltar ao ar' : 'Pausar página'}</button>{err}</section>
}

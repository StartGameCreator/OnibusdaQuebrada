import { Link, useParams, useSearchParams } from 'react-router'
import { useMutation, useQuery } from '@tanstack/react-query'
import { ExternalLink } from 'lucide-react'
import { api } from '@/services/api'
import { useMe } from '@/services/session'
import type { Managed, Perm } from '@/services/types'
import { ErrorNote, NeedLogin, Spinner } from '@/components/Ui'
import { useSeo } from '@/components/useSeo'
import { STATUS_STYLE } from './PanelHome'
import { base, useSaved } from './shared'
import { AgendaTab } from './AgendaTab'
import { AgendaSetup } from './AgendaSetup'
import { PhotosTab, ServicesTab, VideosTab } from './ContentTabs'
import { DataTab, HoursTab } from './DataTabs'
import { GoogleTab } from './GoogleTab'
import { NumbersTab } from './NumbersTab'
import { ReviewsTab, TeamTab } from './PeopleTabs'

const TABS: [string, string, Perm][] = [['agenda', 'Agenda', 'bookings'], ['dados', 'Dados', 'profile'], ['horario', 'Horário', 'profile'], ['servicos', 'Serviços', 'content'], ['fotos', 'Fotos', 'content'], ['videos', 'Vídeos', 'content'],
  ['regras', 'Regras da agenda', 'agenda'], ['avaliacoes', 'Avaliações', 'reviews'], ['numeros', 'Números', 'metrics'], ['google', 'Google', 'google'], ['equipe', 'Equipe', 'team']]

export default function WorkshopPanel() {
  const { id = '' } = useParams()
  const { logged } = useMe()
  const [params, setParams] = useSearchParams()
  const r = useQuery({ queryKey: ['panel', id], queryFn: () => api<{ data: Managed }>(`/mecanicos/painel/${id}`), enabled: logged })
  useSeo({ title: `${r.data?.data.name ?? 'Painel'} | Mecânicos da Quebrada`, noindex: true })
  if (!logged) return <NeedLogin title="Painel da oficina" />
  if (r.isLoading) return <Spinner />
  if (r.error) return <div className="wrap max-w-xl py-20"><ErrorNote error={r.error} /><Link to="/painel" className="btn-line mt-5">Voltar</Link></div>
  const w = r.data!.data
  const tabs = TABS.filter(([, , p]) => w.perms.includes(p))
  const first = w.status === 'draft' && w.perms.includes('profile') ? 'dados' : tabs[0]?.[0]
  const tab = tabs.find(([k]) => k === params.get('aba'))?.[0] ?? first
  return (
    <div className="wrap max-w-5xl pb-20 pt-8">
      <div className="flex flex-wrap items-center gap-3"><div className="min-w-0 basis-full sm:flex-1 sm:basis-0"><Link to="/painel" className="text-sm text-muted hover:underline">Minhas oficinas</Link><h1 className="display text-4xl">{w.name}</h1></div>
        <span className={`rounded-full px-3 py-1 text-sm font-bold ${STATUS_STYLE[w.status]}`}>{w.paused && w.status === 'approved' ? 'Pausada' : w.status_label}</span>{w.status === 'approved' && !w.paused && <Link to={`/oficina/${w.slug}`} className="btn-line btn-sm"><ExternalLink className="size-4" aria-hidden />Ver página</Link>}</div>
      {w.perms.includes('profile') && <StatusCard w={w} />}
      <div role="tablist" aria-label="Seções do painel" className="no-bar -mx-4 mt-6 flex gap-1 overflow-x-auto border-b border-line px-4">{tabs.map(([k, l]) => <button key={k} ref={tab === k ? (el) => { if (el?.parentElement) el.parentElement.scrollLeft = el.offsetLeft - el.parentElement.offsetLeft - 60 } : undefined} role="tab" type="button" aria-selected={tab === k} onClick={() => setParams({ aba: k }, { replace: true, preventScrollReset: true })} className={`min-h-11 shrink-0 border-b-[3px] px-3 text-sm font-bold ${tab === k ? 'border-ink text-ink' : 'border-transparent text-muted hover:text-ink'}`}>{l}</button>)}</div>
      <div role="tabpanel" className="pt-6">
        {tab === 'agenda' && <AgendaTab w={w} />}{tab === 'dados' && <DataTab key={w.id} w={w} />}{tab === 'horario' && <HoursTab key={w.id} w={w} />}{tab === 'servicos' && <ServicesTab w={w} />}{tab === 'fotos' && <PhotosTab w={w} />}{tab === 'videos' && <VideosTab w={w} />}
        {tab === 'regras' && <AgendaSetup w={w} />}{tab === 'avaliacoes' && <ReviewsTab w={w} />}{tab === 'numeros' && <NumbersTab w={w} />}{tab === 'google' && <GoogleTab w={w} />}{tab === 'equipe' && <TeamTab w={w} />}
      </div>
    </div>
  )
}

function StatusCard({ w }: { w: Managed }) {
  const saved = useSaved(w.id)
  const act = useMutation({ mutationFn: (v: { path: string; body?: unknown }) => api<{ data: Managed }>(`${base(w.id)}/${v.path}`, { method: 'POST', body: v.body ?? {} }), onSuccess: saved })
  const err = act.error && <div className="mt-3 basis-full"><ErrorNote error={act.error} /></div>
  const card = 'surface mt-5 p-5 text-sm'
  if (w.status === 'draft' || w.status === 'rejected') return (
    <section className={card}>
      {w.status === 'rejected' && <p className="mb-3 rounded-xl bg-alert/10 p-3"><b>A equipe pediu um ajuste:</b> {w.review_note}</p>}
      {w.missing.length ? <><b>Rascunho salvo.</b> Para enviar, falta: {w.missing.join(', ')}.</> : <div className="flex flex-wrap items-center justify-between gap-3"><span><b>Tudo pronto para enviar.</b> Fotos e serviços ajudam bastante, mas dá para colocar depois.</span><button type="button" disabled={act.isPending} onClick={() => act.mutate({ path: 'enviar' })} className="btn-dark">Enviar para análise</button></div>}{err}
    </section>
  )
  if (w.status === 'pending' || w.status === 'reviewing') return <section className={card} role="status"><b>{w.status === 'pending' ? 'Cadastro enviado.' : 'Cadastro em análise.'}</b> A equipe confere e publica. Enquanto isso, continue completando fotos, serviços e a agenda.</section>
  if (w.status === 'suspended') return <section className={card}><b>Suspensa pela equipe.</b> {w.review_note}</section>
  return <section className={`${card} flex flex-wrap items-center justify-between gap-3`}><span>{w.paused ? <><b>Sua página está fora do ar</b> porque você pausou.</> : <><b>Sua página está no ar.</b>{w.featured_until && ` Destaque até ${new Date(w.featured_until).toLocaleDateString('pt-BR')}.`}</>}</span><button type="button" disabled={act.isPending} onClick={() => act.mutate({ path: 'pausar', body: { on: !w.paused } })} className="btn-line btn-sm">{w.paused ? 'Voltar ao ar' : 'Pausar página'}</button>{err}</section>
}

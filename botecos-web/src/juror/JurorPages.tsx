import { Link, useParams } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Check, ChevronRight, Navigation } from 'lucide-react'
import { api } from '@/services/api'
import { useMe } from '@/services/session'
import { day, score, shortDay } from '@/services/format'
import type { Edition } from '@/services/types'
import { OpenTag } from '@/components/PlaceCard'
import { Empty, ErrorNote, NeedLogin, Spinner } from '@/components/Ui'
import { useSeo } from '@/components/useSeo'
import { draftKey } from './draft'
import type { JurorData, JurorVisit } from './types'

export function JurorHome() {
  const { logged, me } = useMe(); const qc = useQueryClient()
  useSeo({ title: 'Área do jurado | Botecos da Quebrada', noindex: true })
  const r = useQuery({ queryKey: ['juror'], queryFn: () => api<{ data: { editions: (Edition & { visits: number; done: number })[]; invites: { id: number; edition: string }[] } }>('/botecos/jurado'), enabled: logged })
  const accept = useMutation({ mutationFn: (id: number) => api(`/botecos/jurado/convites/${id}/aceitar`, { method: 'POST' }), onSuccess: () => { void qc.invalidateQueries({ queryKey: ['juror'] }); void qc.invalidateQueries({ queryKey: ['mine'] }) } })
  if (!logged) return <NeedLogin title="Área do jurado">Entre com a conta Google do e-mail que a organização convidou.</NeedLogin>
  if (r.isLoading) return <Spinner />
  if (r.error) return <div className="wrap py-16"><ErrorNote error={r.error} /></div>
  const { editions, invites } = r.data!.data
  return (
    <div className="wrap max-w-2xl pb-16 pt-8">
      <h1 className="display text-4xl">Área do jurado</h1>
      {accept.error && <div className="mt-4"><ErrorNote error={accept.error} /></div>}
      {invites.map((i) => <section key={i.id} className="mt-6 rounded-2xl bg-ink p-5 text-paper"><h2 className="display text-2xl">Você foi convidado para o júri</h2><p className="mt-1">{i.edition}</p><p className="mt-3 text-sm text-paper/85">As visitas são presenciais, as notas são suas e ficam em segredo, e a ficha enviada não pode ser alterada.</p><button type="button" disabled={accept.isPending} onClick={() => accept.mutate(i.id)} className="btn-primary mt-4">Aceitar o convite</button></section>)}
      <ul className="mt-6 space-y-3">{editions.map((e) => <li key={e.id}><Link to={`/jurado/${e.id}`} className="surface flex items-center gap-3 p-5 hover:border-ink"><span className="min-w-0 flex-1"><b className="display block text-xl">{e.name}</b><span className="text-sm text-muted">{e.done} de {e.visits} visitas feitas · {shortDay(e.visits_from)} a {shortDay(e.visits_until)}</span></span><ChevronRight className="size-5" aria-hidden /></Link></li>)}</ul>
      {!editions.length && !invites.length && <div className="mt-6"><Empty title="Nenhum convite nesta conta">Você entrou como {me?.email ?? 'esta conta'}. Se a organização convidou outro e-mail, saia e entre com ele.</Empty></div>}
    </div>
  )
}

export const useJuror = (edition: string) => { const { logged } = useMe(); return useQuery({ queryKey: ['juror', edition], queryFn: () => api<{ data: JurorData }>(`/botecos/jurado/${edition}`), enabled: logged, staleTime: 30_000 }) }
export const validSheet = (v: JurorVisit) => v.sheets.find((s) => !s.voided)

export function JurorEdition() {
  const { edition = '' } = useParams(); const { logged } = useMe()
  const r = useJuror(edition)
  useSeo({ title: 'Minhas visitas | Botecos da Quebrada', noindex: true })
  if (!logged) return <NeedLogin title="Área do jurado">Entre com a conta Google do e-mail que a organização convidou.</NeedLogin>
  if (r.isLoading) return <Spinner />
  if (r.error) return <div className="wrap py-16"><ErrorNote error={r.error} /></div>
  const { edition: e, visits } = r.data!.data; const left = visits.filter((v) => v.status !== 'done'); const done = visits.filter((v) => v.status === 'done'); const open = e.phase === 'visits'
  return (
    <div className="wrap max-w-2xl pb-16 pt-8">
      <Link to="/jurado" className="text-sm text-muted hover:underline">Área do jurado</Link><h1 className="display text-3xl sm:text-4xl">{e.name}</h1>
      <p className="mt-2 text-muted">{done.length} de {visits.length} visitas feitas. {open ? `Você tem até ${day(e.visits_until)}.` : ['entries', 'waiting', 'soon'].includes(e.phase) ? `As fichas abrem em ${day(e.visits_from)}.` : 'O período de visitas terminou.'}</p>
      <div className="mt-3 h-2.5 overflow-hidden rounded-full bg-line" role="progressbar" aria-label="Visitas feitas" aria-valuenow={done.length} aria-valuemin={0} aria-valuemax={visits.length}><span className="block h-full bg-ok" style={{ width: `${visits.length ? (done.length / visits.length) * 100 : 0}%` }} /></div>
      {!visits.length && <div className="mt-6"><Empty title="Nenhuma visita marcada">A organização ainda vai distribuir as visitas.</Empty></div>}
      {left.length > 0 && <h2 className="display mt-8 text-2xl">Para visitar</h2>}
      <ul className="mt-3 space-y-3">{left.map((v) => { const voided = v.sheets.find((s) => s.voided); const draft = !!localStorage.getItem(draftKey(v.id)); return (
        <li key={v.id} className="surface p-5"><p className="text-sm text-muted">{[v.scheduled_for && `marcada para ${shortDay(v.scheduled_for)}`, v.entry.category].filter(Boolean).join(' · ')}</p><h3 className="display text-2xl">{v.entry.place.name}</h3><p>Prato: <b>{v.entry.dish}</b></p><p className="mt-1 text-sm text-muted">{[v.place.address, v.entry.place.neighborhood].filter(Boolean).join(', ')}</p><OpenTag open={v.place.open} />
          {voided && <p className="mt-2 rounded-xl bg-alert/10 p-3 text-sm">A organização anulou a ficha anterior: {voided.void_reason}. É preciso refazer.</p>}
          <div className="mt-4 flex flex-wrap gap-2">{open && <Link to={`/jurado/${edition}/${v.id}`} className="btn-dark flex-1">{draft ? 'Continuar a ficha' : 'Avaliar'}</Link>}<a href={`https://www.google.com/maps/dir/?api=1&destination=${encodeURIComponent(v.place.lat != null ? `${v.place.lat},${v.place.lng}` : [v.place.address, v.entry.place.neighborhood, v.entry.place.city].filter(Boolean).join(', '))}`} target="_blank" rel="noopener" className="btn-line flex-1"><Navigation className="size-4" aria-hidden />Como chegar</a></div></li>
      ) })}</ul>
      {done.length > 0 && <><h2 className="display mt-10 text-2xl">Já avaliados</h2><ul className="surface mt-3 divide-y divide-line px-5">{done.map((v) => <li key={v.id} className="flex items-center gap-3 py-3"><Check className="size-5 text-ok" aria-hidden /><span className="min-w-0 flex-1"><b className="block truncate">{v.entry.place.name}</b><span className="text-sm text-muted">{v.entry.dish}</span></span><b className="display text-xl tabular-nums">{score(validSheet(v)?.score)}</b></li>)}</ul><p className="mt-2 text-sm text-muted">Só você e a organização veem as suas notas.</p></>}
    </div>
  )
}

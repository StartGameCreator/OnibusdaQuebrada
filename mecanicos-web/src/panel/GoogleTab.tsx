import { useEffect, useRef, useState } from 'react'
import { useSearchParams } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { BadgeCheck, CalendarDays, MapPin, Search } from 'lucide-react'
import { api } from '@/services/api'
import { useCatalog } from '@/services/catalog'
import { when } from '@/services/format'
import type { Managed } from '@/services/types'
import { ErrorNote, Field, Spinner } from '@/components/Ui'
import { base, useSaved } from './shared'

interface Conn { email: string | null; status: string; calendar_id: string | null; calendar_name: string | null; last_sync_at: string | null; last_error: string | null }
interface State { calendar_enabled: boolean; business_enabled: boolean; calendar: Conn | null; business: Conn | null; state: string; logs: { action: string; ok: boolean; message: string | null; at: string }[] }
interface Place { place_id: string; name: string; address: string; maps_url: string | null; phone?: string | null; website?: string | null; category?: string | null }

const RETURNS: Record<string, string> = { cancelado: 'Você cancelou a autorização no Google. Nada foi conectado.', erro: 'O Google não concluiu a conexão. Tente de novo.', sem_permissao_offline: 'O Google não deu a permissão para manter a agenda ligada. Tente de novo e aceite todos os itens.', escopo_negado: 'Faltou marcar uma das permissões na tela do Google. Sem elas a agenda não funciona. Tente de novo e deixe todas marcadas.' }

export function GoogleTab({ w }: { w: Managed }) {
  const [params, setParams] = useSearchParams()
  const qc = useQueryClient(); const u = `${base(w.id)}/google`, key = ['google-panel', w.id]
  const q = useQuery({ queryKey: key, queryFn: () => api<{ data: State }>(u) })
  const refresh = () => void qc.invalidateQueries({ queryKey: key })
  const [notice, setNotice] = useState<string | null>(null)
  const finish = useMutation({ mutationFn: (k: string) => api<{ data: { purpose: string } }>(`${u}/concluir`, { method: 'POST', body: { key: k } }), onSuccess: (r) => { setNotice(r.data.purpose === 'calendar' ? 'Google Agenda autorizado. Agora escolha qual agenda usar.' : 'Conta do Perfil da Empresa conectada.'); refresh() } })
  const once = useRef(false)
  // Volta do Google: a chave só vale para quem começou, uma vez, e sai do endereço na hora
  useEffect(() => {
    const g = params.get('google')
    if (!g || once.current) return
    once.current = true
    const k = params.get('chave')
    setParams({ aba: 'google' }, { replace: true })
    if (g === 'concluir' && k) finish.mutate(k); else setNotice(RETURNS[g] ?? RETURNS.erro!)
  }, [params])   // eslint-disable-line react-hooks/exhaustive-deps
  const connect = useMutation({ mutationFn: (purpose: string) => api<{ data: { url: string } }>(`${u}/conectar`, { method: 'POST', body: { purpose } }), onSuccess: (r) => { if (r.data.url.startsWith('https://accounts.google.com/')) window.location.assign(r.data.url) } })
  const cut = useMutation({ mutationFn: (purpose: string) => api<{ data: State }>(`${u}/${purpose}`, { method: 'DELETE' }), onSuccess: (r) => qc.setQueryData(key, r) })
  const sync = useMutation({ mutationFn: () => api<{ data: { ok: boolean; sent: number; pending: number } }>(`${base(w.id)}/agenda/sincronizar`, { method: 'POST' }), onSettled: refresh })
  if (q.isLoading) return <Spinner />
  if (q.error || !q.data) return <ErrorNote error={q.error} />
  const d = q.data.data, c = d.calendar
  const status = !c ? null : c.status === 'reconnect' ? ['A autorização venceu ou foi retirada. Conecte de novo.', 'bg-alert text-white'] : !c.calendar_id ? ['Falta escolher a agenda', 'bg-brand text-ink'] : c.last_error ? ['Conectado, com falha na última sincronização', 'bg-brand text-ink'] : ['Conectado', 'bg-ok text-white']
  const error = finish.error ?? connect.error ?? cut.error ?? sync.error
  return (
    <div className="space-y-5">
      {notice && <p role="status" className="rounded-2xl bg-brand p-4 font-semibold">{notice}</p>}
      {error && <ErrorNote error={error} />}
      <section className="surface p-5 sm:p-6">
        <div className="flex flex-wrap items-center gap-3"><CalendarDays className="size-6" aria-hidden /><h2 className="display text-2xl">Google Agenda</h2>{status && <span className={`rounded-full px-3 py-1 text-sm font-bold ${status[1]}`}>{status[0]}</span>}</div>
        <p className="mt-2 max-w-prose text-sm text-muted">Os compromissos da agenda escolhida bloqueiam o horário no site, e cada agendamento confirmado vira um evento lá. Se o Google sair do ar, os pedidos continuam chegando aqui e vão para a agenda depois.</p>
        {!d.calendar_enabled && !c ? <p className="mt-4 rounded-xl bg-mist p-4 text-sm">A conexão com o Google Agenda ainda não foi ligada pela equipe do site. A agenda daqui funciona normalmente sem ela.</p>
          : !c || c.status === 'reconnect' ? <button type="button" disabled={connect.isPending || finish.isPending} onClick={() => connect.mutate('calendar')} className="btn-dark mt-4">{finish.isPending ? 'Concluindo…' : c ? 'Conectar de novo' : 'Conectar Google Agenda'}</button>
            : <><CalendarPicker key={c.calendar_id ?? ''} id={w.id} current={c.calendar_id} onDone={(r) => { setNotice(null); qc.setQueryData(key, r) }} />
              <p className="mt-3 text-sm text-muted">Conta {c.email}. {c.last_sync_at ? `Última sincronização: ${when(c.last_sync_at)}.` : 'Ainda não sincronizou.'} {c.last_error}</p>
              {c.calendar_id && <button type="button" disabled={sync.isPending} onClick={() => sync.mutate()} className="btn-line btn-sm mt-3 mr-2">{sync.isPending ? 'Sincronizando…' : 'Sincronizar agora'}</button>}</>}
        {c && <button type="button" disabled={cut.isPending} onClick={() => window.confirm('Desconectar o Google Agenda? Os agendamentos continuam aqui e os eventos já criados ficam na sua agenda.') && cut.mutate('calendar')} className="btn-line btn-sm mt-3">Desconectar</button>}
        {sync.data && <p role="status" className="mt-2 text-sm">{sync.data.data.ok ? 'Sincronizado.' : 'O Google não respondeu agora. Tentamos de novo sozinhos.'}{sync.data.data.pending > 0 && ` ${sync.data.data.pending} agendamentos esperando envio.`}</p>}
        {d.logs.length > 0 && <details className="mt-4 text-sm"><summary className="cursor-pointer font-semibold">Registro das sincronizações</summary><ul className="mt-2 divide-y divide-line">{d.logs.map((l, i) => <li key={i} className="flex flex-wrap gap-x-3 py-2"><span className={l.ok ? 'text-ok' : 'text-alert'}>{l.ok ? 'Certo' : 'Falhou'}</span><span>{LOG[l.action] ?? l.action}</span><span className="text-muted">{l.message} {when(l.at)}</span></li>)}</ul></details>}
      </section>
      <PlaceSection w={w} state={d} busy={connect.isPending || cut.isPending} connect={() => connect.mutate('business')} cut={() => cut.mutate('business')} />
    </div>
  )
}
const LOG: Record<string, string> = { push: 'Envio para o Google', pull: 'Leitura do Google', pull_full: 'Leitura completa do Google', delete: 'Evento apagado no Google', calendars: 'Lista de agendas', verify: 'Conferência de propriedade' }

function CalendarPicker({ id, current, onDone }: { id: number; current: string | null; onDone: (r: { data: State }) => void }) {
  const [v, setV] = useState(current ?? '')
  const q = useQuery({ queryKey: ['calendars', id], queryFn: () => api<{ data: { id: string; name: string; primary?: boolean }[] }>(`${base(id)}/google/agendas`), staleTime: 60_000, retry: false })
  const save = useMutation({ mutationFn: () => api<{ data: State }>(`${base(id)}/google/agendas`, { method: 'PUT', body: { calendar_id: v } }), onSuccess: onDone })
  if (q.isLoading) return <p className="mt-4 text-sm text-muted">Buscando as suas agendas…</p>
  if (q.error) return <div className="mt-4"><ErrorNote error={q.error} /></div>
  return <form onSubmit={(e) => { e.preventDefault(); save.mutate() }} className="mt-4 flex flex-wrap items-end gap-3"><Field label="Agenda usada pela oficina" className="w-72"><select required value={v} onChange={(e) => setV(e.target.value)} className="field"><option value="">Escolha</option>{q.data!.data.map((c) => <option key={c.id} value={c.id}>{c.name}{c.primary ? ' (principal)' : ''}</option>)}</select></Field>{v !== (current ?? '') && <button disabled={save.isPending} className="btn-dark">Usar esta agenda</button>}{save.error && <ErrorNote error={save.error} />}</form>
}

/** Vínculo com o lugar no Google. Escolher na busca nunca vale como prova de propriedade. */
function PlaceSection({ w, state, busy, connect, cut }: { w: Managed; state: State; busy: boolean; connect: () => void; cut: () => void }) {
  const saved = useSaved(w.id); const cat = useCatalog(); const u = `${base(w.id)}/google`
  const [q, setQ] = useState([w.name, w.city].filter(Boolean).join(' '))
  const find = useMutation({ mutationFn: () => api<{ data: Place[] }>(`${u}/buscar?q=${encodeURIComponent(q)}`) })
  const act = useMutation({ mutationFn: (v: { path: string; method: string; body?: unknown }) => api<{ data: Managed }>(`${u}/${v.path}`, { method: v.method, body: v.body ?? {} }), onSuccess: (r) => { saved(r); find.reset() } })
  const linked = w.google_state !== 'none'
  const place = useQuery({ queryKey: ['google-place', w.id, w.google_state === 'none'], enabled: linked && !!cat?.google.search, queryFn: () => api<{ data: Place | null }>(`${u}/local`), staleTime: 5 * 60_000, gcTime: 0, retry: false }).data?.data
  return (
    <section className="surface p-5 sm:p-6">
      <div className="flex flex-wrap items-center gap-3"><MapPin className="size-6" aria-hidden /><h2 className="display text-2xl">Perfil da Empresa no Google</h2><span className={`inline-flex items-center gap-1 rounded-full px-3 py-1 text-sm font-bold ${w.google_state === 'verified' ? 'bg-ok text-white' : 'bg-line'}`}>{w.google_state === 'verified' && <BadgeCheck className="size-4" aria-hidden />}{w.google_state_label}</span></div>
      <p className="mt-2 max-w-prose text-sm text-muted">Ligar a oficina ao lugar certo leva o cliente para o seu perfil no Google. A nota de lá vem direto do Google e não pode ser editada aqui.</p>
      {act.error && <div className="mt-3"><ErrorNote error={act.error} /></div>}
      {linked ? <>
        {place && <dl className="mt-4 grid gap-x-6 gap-y-1 rounded-xl bg-mist p-4 text-sm sm:grid-cols-2">{([['Nome', w.name, place.name], ['Endereço', w.address, place.address], ['Telefone', w.phone, place.phone], ['Site', w.website, place.website]] as const).map(([l, a, b]) => <div key={l} className="py-1"><dt className="font-bold">{l}</dt><dd>Aqui: {a || 'vazio'}</dd><dd>No <span translate="no">Google Maps</span>: {b || 'vazio'}</dd></div>)}</dl>}
        <div className="mt-4 flex flex-wrap gap-2">
          {w.google_state === 'found' && <button type="button" disabled={act.isPending} onClick={() => act.mutate({ path: 'reivindicar', method: 'POST' })} className="btn-dark">Sou o responsável por este lugar</button>}
          <button type="button" disabled={act.isPending} onClick={() => window.confirm('Desfazer o vínculo com este lugar do Google?') && act.mutate({ path: 'local', method: 'PUT', body: { place_id: null } })} className="btn-line">Escolher outro lugar</button></div>
        {w.google_state === 'claimed' && <div className="mt-5 border-t border-line pt-4"><h3 className="font-bold">Provar que a oficina é sua</h3>{state.business_enabled ? <><p className="mt-1 text-sm text-muted">Conecte a conta Google que administra o Perfil da Empresa. O próprio Google diz se o perfil é verificado.</p><div className="mt-3 flex flex-wrap gap-2">{state.business ? <><button type="button" disabled={act.isPending} onClick={() => act.mutate({ path: 'verificar', method: 'POST' })} className="btn-dark">Conferir no Google</button><button type="button" disabled={busy} onClick={cut} className="btn-line">Desconectar {state.business.email}</button></> : <button type="button" disabled={busy} onClick={connect} className="btn-dark">Conectar Perfil da Empresa</button>}</div>{act.isSuccess && act.variables?.path === 'verificar' && <p role="status" className="mt-2 text-sm">Esta conta administra o lugar, mas o Google ainda não marca o perfil como verificado.</p>}</> : <p className="mt-1 text-sm text-muted">A conferência automática pelo Google ainda não está ligada. A equipe do site pode conferir um documento, como o cartão CNPJ com o mesmo endereço.</p>}</div>}
      </> : cat?.google.search ? <>
        <form onSubmit={(e) => { e.preventDefault(); find.mutate() }} className="mt-4 flex flex-wrap items-end gap-3"><Field label="Procure a sua oficina" className="min-w-60 flex-1"><input required minLength={3} maxLength={160} value={q} onChange={(e) => setQ(e.target.value)} className="field" /></Field><button disabled={find.isPending} className="btn-dark"><Search className="size-5" aria-hidden />{find.isPending ? 'Buscando…' : 'Buscar'}</button></form>
        {find.error && <div className="mt-3"><ErrorNote error={find.error} /></div>}
        {find.data && (find.data.data.length ? <><ul className="mt-3 divide-y divide-line">{find.data.data.map((p) => <li key={p.place_id} className="flex flex-wrap items-center gap-3 py-3"><span className="min-w-0 flex-1"><b className="block">{p.name}</b><span className="text-sm text-muted">{p.address}</span></span><button type="button" disabled={act.isPending} onClick={() => act.mutate({ path: 'local', method: 'PUT', body: { place_id: p.place_id } })} className="btn-line btn-sm">É esta</button></li>)}</ul><p translate="no" className="text-xs text-[#5E5E5E]">Google Maps</p></> : <p className="mt-3 text-sm">Nenhum lugar encontrado. Tente o nome como está na fachada.</p>)}
      </> : <p className="mt-4 rounded-xl bg-mist p-4 text-sm">A busca no Google ainda não foi ligada pela equipe do site. O cadastro funciona sem ela.</p>}
    </section>
  )
}

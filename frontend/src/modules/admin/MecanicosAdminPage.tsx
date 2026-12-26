import { useState } from 'react'
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowDown, ArrowUp, Check, Download, ExternalLink, Eye, EyeOff, Pencil, Plus, Trash2, X } from 'lucide-react'
import { Link } from 'react-router'
import { api } from '@/services/api'
import { ErrorState, Loading, PageHeader } from '@/components/States'
import { ECOSYSTEM } from '@/ecosystem'
import { useTab } from '@/modules/admin/useTab'
import { box, btn, CsvButton, danger, day, Field, input, plain, primary, ReasonButton, Tabs, when } from '@/modules/admin/botecos'

const A = '/admin/mecanicos'
const SITE = ECOSYSTEM.mecanicos.url
const line = 'divide-y divide-black/5 dark:divide-white/10'
const soft = 'text-xs text-neutral-500'

interface Lists { status: Record<string, string>; booking_status: Record<string, string>; icons: string[]; reasons: Record<string, string>; google_states: Record<string, string> }
interface Overview { perms: string[]; workshops: Record<string, number>; mechanics: number; clients: number; bookings: Record<string, number>; reviews: number; photos: number; videos: number; open_reports: number; metrics_30d: Record<string, number>; lists: Lists }
interface Meta { total: number; page: number; last: number }
interface Shop { id: number; name: string; slug: string }
type Paged<T> = { data: T[]; meta: Meta }

type Aba = 'resumo' | 'oficinas' | 'conteudo' | 'denuncias' | 'agendamentos' | 'categorias' | 'usuarios' | 'publicidade' | 'integracoes' | 'auditoria'
const TABS: [Aba, string, string[]][] = [['resumo', 'Indicadores', []], ['oficinas', 'Oficinas', ['workshops', 'highlights']], ['conteudo', 'Fotos, vídeos, serviços e avaliações', ['moderation']], ['denuncias', 'Denúncias', ['moderation']], ['agendamentos', 'Agendamentos', ['bookings']], ['categorias', 'Especialidades e cidades', ['catalog']], ['usuarios', 'Usuários', ['people']], ['publicidade', 'Publicidade', ['highlights']], ['integracoes', 'Integrações', ['integrations']], ['auditoria', 'Auditoria', ['audit']]]

/** Mecânicos da Quebrada (ADR-102). O servidor diz o que cada papel pode; aqui só se esconde o que não abre. */
export function MecanicosAdminPage() {
  const [tab, setTab] = useTab<Aba>('resumo', TABS.map((t) => t[0]))
  const o = useQuery({ queryKey: ['me-admin'], queryFn: () => api<{ data: Overview }>(A) })
  if (o.isLoading) return <Loading />
  if (o.error) return <ErrorState error={o.error} />
  const d = o.data!.data
  const tabs = TABS.filter(([, , need]) => !need.length || need.some((p) => d.perms.includes(p)))
  const current = tabs.some((t) => t[0] === tab) ? tab : 'resumo'
  return (
    <div className="space-y-4">
      <PageHeader title="Mecânicos da Quebrada" subtitle="Oficinas mecânicas: cadastros, moderação, agenda e números." action={<div className="flex flex-wrap justify-end gap-2">
        {d.perms.includes('reports') && <CsvButton path={`${A}/relatorio.csv`} prefix="mecanicos" name="30-dias"><Download size={14} /> Planilha de 30 dias</CsvButton>}
        <a href={SITE} target="_blank" rel="noopener" className={plain}><ExternalLink size={14} /> Abrir site</a></div>} />
      <Tabs tabs={tabs.map(([k, l]) => [k, l])} tab={current} onTab={setTab} />
      {current === 'resumo' && <Summary d={d} />}
      {current === 'oficinas' && <Workshops d={d} />}
      {current === 'conteudo' && <Content />}
      {current === 'denuncias' && <Reports />}
      {current === 'agendamentos' && <Bookings statuses={d.lists.booking_status} />}
      {current === 'categorias' && <><Categories icons={d.lists.icons} /><Cities /></>}
      {current === 'usuarios' && <People isSuper={d.perms.includes('audit')} />}
      {current === 'publicidade' && <Advertising />}
      {current === 'integracoes' && <Integrations />}
      {current === 'auditoria' && <Audit />}
    </div>
  )
}

function Summary({ d }: { d: Overview }) {
  const sum = (x: Record<string, number>) => Object.values(x).reduce((a, b) => a + b, 0)
  const w = d.workshops, b = d.bookings, m = d.metrics_30d
  const cards: [string, number][] = [
    ['Oficinas cadastradas', sum(w)], ['Aprovadas', w.approved ?? 0], ['Pendentes ou em análise', (w.pending ?? 0) + (w.reviewing ?? 0)], ['Suspensas', w.suspended ?? 0],
    ['Mecânicos com acesso', d.mechanics], ['Clientes com conta', d.clients], ['Agendamentos', sum(b)], ['Atendimentos concluídos', b.done ?? 0],
    ['Avaliações no ar', d.reviews], ['Vídeos', d.videos], ['Fotos', d.photos], ['Denúncias abertas', d.open_reports],
    ['Visitas às oficinas (30 dias)', m.views ?? 0], ['Toques no WhatsApp (30 dias)', m.whatsapp ?? 0], ['Ligações (30 dias)', m.calls ?? 0], ['Toques no mapa (30 dias)', m.maps ?? 0],
  ]
  return <div className="grid grid-cols-2 gap-3 md:grid-cols-4">{cards.map(([l, v]) => <div key={l} className={box}><p className="text-2xl font-black tabular-nums">{v.toLocaleString('pt-BR')}</p><p className={soft}>{l}</p></div>)}</div>
}

function Pager({ meta, page, onPage }: { meta?: Meta; page: number; onPage: (n: number) => void }) {
  if (!meta || meta.last <= 1) return null
  return <div className="mt-3 flex items-center gap-2 text-sm"><button disabled={page <= 1} onClick={() => onPage(page - 1)} className={plain}>Anterior</button> {page} de {meta.last} <button disabled={page >= meta.last} onClick={() => onPage(page + 1)} className={plain}>Próxima</button></div>
}
/** Lista paginada com filtros: página volta para a primeira quando o filtro muda. */
function useList<T>(key: string, path: string, filters: Record<string, string>) {
  const f = new URLSearchParams(Object.entries(filters).filter(([, v]) => v)).toString()
  const [at, setAt] = useState({ f, page: 1 })
  const page = at.f === f ? at.page : 1
  const q = useQuery({ queryKey: ['me-admin', key, f, page], queryFn: () => api<Paged<T>>(`${A}/${path}?${f}${f && '&'}page=${page}`), placeholderData: keepPreviousData })
  return { ...q, rows: q.data?.data ?? [], pager: <Pager meta={q.data?.meta} page={page} onPage={(n) => setAt({ f, page: n })} /> }
}
const Search = ({ value, onChange, label }: { value: string; onChange: (v: string) => void; label: string }) => <input value={value} onChange={(e) => onChange(e.target.value)} placeholder={label} aria-label={label} className={`${input} max-w-xs`} />
const ShopLink = ({ w }: { w: Shop | null }) => (w ? <a href={`${SITE}/oficina/${w.slug}`} target="_blank" rel="noopener" className="font-semibold underline">{w.name}</a> : <span>Oficina apagada</span>)

// ------------------------------------------------------------------ oficinas

interface Row { id: number; slug: string; name: string; category: { name: string } | null; neighborhood: string | null; city: string | null; uf: string | null; rating: number | null; reviews: number; status: string; status_label: string; paused: boolean; owner: string | null; submitted_at: string | null; google_state: string; featured_until: string | null }

function Workshops({ d }: { d: Overview }) {
  const qc = useQueryClient()
  const [status, setStatus] = useState(''); const [q, setQ] = useState(''); const [open, setOpen] = useState<number | null>(null); const [creating, setCreating] = useState(false)
  const r = useList<Row>('oficinas', 'oficinas', { status, q })
  const edit = d.perms.includes('workshops')
  const done = () => void qc.invalidateQueries({ queryKey: ['me-admin'] })
  const dec = useMutation({ mutationFn: (v: { id: number; decision: string; note?: string }) => api(`${A}/oficinas/${v.id}/decidir`, { method: 'POST', body: { decision: v.decision, note: v.note ?? null } }), onSuccess: done })
  return (
    <div className={box}>
      <div className="mb-3 flex flex-wrap gap-2">
        <Search value={q} onChange={setQ} label="Buscar por nome ou bairro" />
        <select value={status} onChange={(e) => setStatus(e.target.value)} aria-label="Situação" className={`${input} !w-auto`}><option value="">Todas as situações</option>{Object.entries(d.lists.status).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select>
        {edit && <button onClick={() => setCreating(!creating)} aria-expanded={creating} className={`${primary} ml-auto`}><Plus size={14} /> Cadastrar oficina</button>}
      </div>
      {creating && <CreateForm onDone={done} />}
      {dec.error && <ErrorState error={dec.error} />}
      {r.isLoading ? <Loading /> : r.error ? <ErrorState error={r.error} /> : !r.rows.length ? <p className="text-sm text-neutral-500">Nenhuma oficina.</p> : (
        <ul className={line}>{r.rows.map((w) => (
          <li key={w.id} className="py-3 text-sm">
            <div className="flex flex-wrap items-center gap-2">
              <div className="min-w-0 flex-1"><p className="font-semibold">{w.name} <span className={`ml-1 rounded px-1.5 py-0.5 text-[11px] font-bold ${['pending', 'reviewing'].includes(w.status) ? 'bg-yellow-400 text-black' : 'bg-neutral-100 dark:bg-neutral-800'}`}>{w.status_label}{w.paused && ', fora do ar pelo dono'}</span></p>
                <p className={soft}>{[w.category?.name, w.neighborhood, w.city && `${w.city}/${w.uf}`, w.owner && `conta de ${w.owner}`, w.google_state !== 'none' && d.lists.google_states[w.google_state], w.featured_until && `destaque até ${day(w.featured_until)}`].filter(Boolean).join(' · ')}</p></div>
              {w.status === 'approved' && !w.paused && <a href={`${SITE}/oficina/${w.slug}`} target="_blank" rel="noopener" className={plain}><ExternalLink size={14} /> Página</a>}
              <button onClick={() => setOpen(open === w.id ? null : w.id)} aria-expanded={open === w.id} className={plain}>{open === w.id ? 'Fechar' : 'Abrir'}</button>
              {edit && w.status === 'pending' && <button disabled={dec.isPending} onClick={() => dec.mutate({ id: w.id, decision: 'review' })} className={plain}>Pôr em análise</button>}
              {edit && ['pending', 'reviewing', 'rejected', 'suspended'].includes(w.status) && <button disabled={dec.isPending} onClick={() => dec.mutate({ id: w.id, decision: 'approve' })} className={`${btn} bg-green-700 text-white`}><Check size={14} /> {w.status === 'suspended' ? 'Liberar' : 'Aprovar'}</button>}
              {edit && ['pending', 'reviewing'].includes(w.status) && <ReasonButton label="Rejeitar" hint="O que precisa mudar? O mecânico lê este texto." busy={dec.isPending} onSend={(note) => dec.mutate({ id: w.id, decision: 'reject', note })} />}
              {edit && w.status === 'approved' && <ReasonButton label="Suspender" hint="Motivo da suspensão. O mecânico lê este texto." busy={dec.isPending} onSend={(note) => dec.mutate({ id: w.id, decision: 'suspend', note })} />}
            </div>
            {open === w.id && <div className="mt-3 space-y-3 rounded-lg bg-neutral-50 p-3 dark:bg-neutral-950">{edit && <Detail id={w.id} onDone={done} onDeleted={() => { setOpen(null); done() }} />}{d.perms.includes('highlights') && <Feature w={w} onDone={done} />}</div>}
          </li>
        ))}</ul>
      )}
      {r.pager}
    </div>
  )
}

function CreateForm({ onDone }: { onDone: () => void }) {
  const [name, setName] = useState(''); const [email, setEmail] = useState('')
  const m = useMutation({ mutationFn: () => api<{ data: { id: number } }>(`${A}/oficinas`, { method: 'POST', body: { name, owner_email: email } }), onSuccess: () => { setName(''); setEmail(''); onDone() } })
  return (
    <form onSubmit={(e) => { e.preventDefault(); m.mutate() }} className="mb-3 flex flex-wrap items-end gap-2 rounded-lg bg-neutral-50 p-3 dark:bg-neutral-950">
      <Field label="Nome da oficina"><input required minLength={2} maxLength={120} value={name} onChange={(e) => setName(e.target.value)} className={input} /></Field>
      <Field label="E-mail do responsável"><input required type="email" maxLength={190} value={email} onChange={(e) => setEmail(e.target.value)} className={input} /></Field>
      <button disabled={m.isPending} className={primary}>Criar rascunho</button>
      <p className={`w-full ${soft}`}>O responsável precisa já ter entrado uma vez na Daquebrada com este e-mail. A oficina nasce como rascunho na conta dele.</p>
      {m.error && <ErrorState error={m.error} />}{m.data && <p role="status" className="w-full text-sm">Criada. <a className="font-semibold underline" target="_blank" rel="noopener" href={`${SITE}/painel/${m.data.data.id}`}>Preencher o cadastro</a></p>}
    </form>
  )
}

interface Full { id: number; name: string; legal_name: string | null; responsible_name: string | null; document: string | null; email: string | null; phone: string | null; whatsapp: string | null; about: string | null; address: string; complement: string | null; neighborhood: string | null; zip: string | null; city: string | null; uf: string | null; website: string | null; google_url: string | null; google_state: string; google_state_label: string; google_verified_by: string | null; review_note: string | null; missing: string[]; lat: number | null; lng: number | null; owner: { name: string; email: string } | null; lookalikes: (Shop & { status?: string; address?: string | null })[]; panel_url: string; photos: { id: number; thumb: string; caption: string | null }[]; videos: { id: number }[]; services: { id: number }[] }
function Detail({ id, onDone, onDeleted }: { id: number; onDone: () => void; onDeleted: () => void }) {
  const r = useQuery({ queryKey: ['me-admin', 'oficina', id], queryFn: () => api<{ data: Full }>(`${A}/oficinas/${id}`) })
  const own = useMutation({ mutationFn: (v: { verified: boolean; evidence: string }) => api(`${A}/oficinas/${id}/propriedade`, { method: 'POST', body: v }), onSuccess: onDone })
  const del = useMutation({ mutationFn: () => api(`${A}/oficinas/${id}`, { method: 'DELETE' }), onSuccess: onDeleted })
  if (r.isLoading) return <Loading />
  if (r.error) return <ErrorState error={r.error} />
  const w = r.data!.data
  const rows: [string, string | null | undefined][] = [['Conta', w.owner && `${w.owner.name}, ${w.owner.email}`], ['Responsável', w.responsible_name], ['Razão social', w.legal_name], ['CPF ou CNPJ', w.document], ['E-mail', w.email], ['Telefone', w.phone], ['WhatsApp', w.whatsapp], ['Endereço', [w.address, w.complement, w.neighborhood, w.city && `${w.city}/${w.uf}`, w.zip].filter(Boolean).join(', ')], ['Site', w.website], ['Google', w.google_state_label + (w.google_verified_by === 'staff' ? ' (conferida pela equipe)' : '')], ['Descrição', w.about], ['Conteúdo', `${w.photos.length} fotos, ${w.videos.length} vídeos, ${w.services.length} serviços`]]
  return (
    <div className="space-y-3">
      {w.missing.length > 0 && <p className="text-xs text-red-700 dark:text-red-300">Falta: {w.missing.join(', ')}</p>}
      {w.lookalikes.length > 0 && <p className="rounded bg-yellow-100 p-2 text-xs text-black">Parecida com: {w.lookalikes.map((x) => x.name).join(', ')}. Confira se não é a mesma oficina antes de aprovar.</p>}
      <dl className="grid gap-x-4 gap-y-1 text-sm sm:grid-cols-2">{rows.filter(([, v]) => v).map(([k, v]) => <div key={k} className="min-w-0 break-words"><dt className="inline font-semibold">{k}: </dt><dd className="inline whitespace-pre-line">{v}</dd></div>)}</dl>
      {w.photos.length > 0 && <div className="flex flex-wrap gap-2">{w.photos.slice(0, 8).map((f) => <img key={f.id} src={f.thumb} alt={f.caption ?? 'Foto da oficina'} loading="lazy" className="h-20 w-28 rounded object-cover" />)}</div>}
      <div className="flex flex-wrap items-center gap-2">
        <a className={plain} target="_blank" rel="noopener" href={w.panel_url}><Pencil size={14} /> Editar dados, fotos, vídeos e serviços</a>
        <a className={plain} target="_blank" rel="noopener" href={w.google_url ?? `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(w.lat != null ? `${w.lat},${w.lng}` : `${w.address}, ${w.city}`)}`}><ExternalLink size={14} /> Conferir no mapa</a>
        {w.google_state !== 'verified' ? w.google_state !== 'none' && <ReasonButton className={plain} label="Marcar propriedade como verificada" hint="O que foi conferido? Ex.: cartão CNPJ com o mesmo endereço" busy={own.isPending} onSend={(evidence) => own.mutate({ verified: true, evidence })} /> : <ReasonButton className={plain} label="Tirar a verificação" hint="Motivo" busy={own.isPending} onSend={(evidence) => own.mutate({ verified: false, evidence })} />}
        <button disabled={del.isPending} onClick={() => window.confirm(`Apagar ${w.name}? A página sai do ar e os agendamentos futuros são cancelados.`) && del.mutate()} className={danger}><Trash2 size={14} /> Apagar oficina</button>
      </div>
      {(own.error ?? del.error) && <ErrorState error={own.error ?? del.error} />}
    </div>
  )
}

function Feature({ w, onDone }: { w: Row; onDone: () => void }) {
  const [until, setUntil] = useState(w.featured_until ?? '')
  const m = useMutation({ mutationFn: () => api(`${A}/oficinas/${w.id}/destaque`, { method: 'POST', body: { until: until || null } }), onSuccess: onDone })
  return <form onSubmit={(e) => { e.preventDefault(); m.mutate() }} className="flex flex-wrap items-end gap-2 border-t border-black/5 pt-3 dark:border-white/10"><Field label="Destaque patrocinado até"><input type="date" value={until} onChange={(e) => setUntil(e.target.value)} className={input} /></Field><button disabled={m.isPending} className={primary}>Salvar destaque</button><p className={`w-full ${soft}`}>Ligue só depois de receber: nada é cobrado por aqui. No site aparece com o selo Patrocinado.</p>{m.error && <ErrorState error={m.error} />}{m.isSuccess && <p role="status" className="text-xs">Salvo.</p>}</form>
}

// ------------------------------------------------------------------ moderação

const TYPES = { fotos: 'Fotos', videos: 'Vídeos', servicos: 'Serviços', avaliacoes: 'Avaliações' }
interface Item { id: number; hidden: boolean; workshop: Shop; thumb?: string; url?: string; kind_label?: string; caption?: string | null; title?: string; description?: string | null; thumbnail_url?: string | null; watch_url?: string; name?: string; category?: string | null; price_from_cents?: number | null; author?: string; score?: number; comment?: string | null; reply?: string | null; created_at?: string }
function Content() {
  const qc = useQueryClient()
  const [type, setType] = useState<keyof typeof TYPES>('fotos'); const [q, setQ] = useState(''); const [hidden, setHidden] = useState('')
  const r = useList<Item>(`conteudo-${type}`, `conteudo/${type}`, { q, hidden })
  const hide = useMutation({ mutationFn: (v: { id: number; on: boolean }) => api(`${A}/conteudo/${type}/${v.id}/ocultar`, { method: 'POST', body: { on: v.on } }), onSuccess: () => qc.invalidateQueries({ queryKey: ['me-admin'] }) })
  const items = r.isPlaceholderData ? [] : r.rows
  const act = (x: Item) => <button disabled={hide.isPending} onClick={() => hide.mutate({ id: x.id, on: !x.hidden })} className={plain}>{x.hidden ? <><Eye size={14} /> Mostrar</> : <><EyeOff size={14} /> Tirar do ar</>}</button>
  return (
    <div className={box}>
      <div className="mb-3 flex flex-wrap items-center gap-2">
        <select value={type} onChange={(e) => setType(e.target.value as keyof typeof TYPES)} aria-label="Conteúdo" className={`${input} !w-auto`}>{Object.entries(TYPES).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select>
        <Search value={q} onChange={setQ} label="Nome da oficina" />
        <label className="flex items-center gap-1 text-sm"><input type="checkbox" checked={!!hidden} onChange={(e) => setHidden(e.target.checked ? '1' : '')} /> Só o que está fora do ar</label>
      </div>
      {(r.error ?? hide.error) && <ErrorState error={r.error ?? hide.error} />}
      {r.isLoading || r.isPlaceholderData ? <Loading /> : !items.length ? <p className="text-sm text-neutral-500">Nada por aqui.</p>
        : type === 'fotos' || type === 'videos' ? <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">{items.map((x) => <li key={x.id} className="space-y-1 text-xs"><a href={x.url ?? x.watch_url} target="_blank" rel="noopener"><img src={x.thumb ?? x.thumbnail_url ?? ''} alt={x.caption ?? x.title ?? ''} loading="lazy" className={`aspect-[4/3] w-full rounded bg-neutral-200 object-cover ${x.hidden ? 'opacity-30' : ''}`} /></a><p><b>{x.title ?? x.kind_label}</b> {x.title ? x.kind_label : x.caption}</p><p><ShopLink w={x.workshop} /></p>{act(x)}</li>)}</ul>
          : <ul className={line}>{items.map((x) => <li key={x.id} className={`flex flex-wrap items-start gap-3 py-3 text-sm ${x.hidden ? 'opacity-60' : ''}`}><div className="min-w-0 flex-1">{type === 'servicos' ? <p><b>{x.name}</b> <span className={soft}>{x.category}</span></p> : <p><b>{x.score?.toLocaleString('pt-BR')} de 5</b> por {x.author} <span className={soft}>{when(x.created_at)}</span></p>}<p className="whitespace-pre-line">{x.description ?? x.comment}</p>{x.reply && <p className="mt-1 border-l-2 border-yellow-400 pl-2">Resposta: {x.reply}</p>}<p className="text-xs"><ShopLink w={x.workshop} /></p></div>{act(x)}</li>)}</ul>}
      {r.pager}
    </div>
  )
}

const TARGET: Record<string, string> = { workshop: 'Oficina', review: 'Avaliação', photo: 'Foto', video: 'Vídeo' }
function Reports() {
  const qc = useQueryClient(); const [status, setStatus] = useState('open')
  const r = useList<{ id: number; target: string; note: string | null; snapshot: string | null; status: string; reason: string; workshop: Shop | null; created_at: string }>('denuncias', 'denuncias', { status })
  const m = useMutation({ mutationFn: (v: { id: number; accept: boolean }) => api(`${A}/denuncias/${v.id}`, { method: 'POST', body: { accept: v.accept } }), onSuccess: () => qc.invalidateQueries({ queryKey: ['me-admin'] }) })
  return (
    <div className={box}>
      <select value={status} onChange={(e) => setStatus(e.target.value)} aria-label="Situação" className={`${input} mb-3 !w-auto`}><option value="open">Abertas</option><option value="accepted">Aceitas</option><option value="dismissed">Recusadas</option></select>
      {(r.error ?? m.error) && <ErrorState error={r.error ?? m.error} />}
      {r.isLoading ? <Loading /> : !r.rows.length ? <p className="text-sm text-neutral-500">Nenhuma denúncia.</p> : <ul className={line}>{r.rows.map((x) => (
        <li key={x.id} className="flex flex-wrap items-start gap-3 py-3 text-sm"><div className="min-w-0 flex-1"><p><b>{TARGET[x.target]}: {x.reason}</b> <span className={soft}>{when(x.created_at)}</span></p>{x.snapshot && <blockquote className="mt-1 whitespace-pre-line border-l-2 border-neutral-300 pl-2">{x.snapshot}</blockquote>}{x.note && <p className="mt-1">Quem denunciou disse: {x.note}</p>}<p className="text-xs"><ShopLink w={x.workshop} /></p></div>
          {x.status === 'open' && <div className="flex gap-2"><button disabled={m.isPending} onClick={() => m.mutate({ id: x.id, accept: true })} className={danger}>{x.target === 'workshop' ? 'Procede' : 'Tirar do ar'}</button><button disabled={m.isPending} onClick={() => m.mutate({ id: x.id, accept: false })} className={plain}>Não procede</button></div>}</li>
      ))}</ul>}
      {status === 'open' && r.rows.some((x) => x.target === 'workshop') && <p className={`mt-2 ${soft}`}>Aceitar a denúncia de uma oficina não a tira do ar. Se for o caso, suspenda na aba Oficinas.</p>}
      {r.pager}
    </div>
  )
}

const SYNC: Record<string, string> = { synced: 'no Google', pending: 'envio ao Google pendente', error: 'falha no Google', conflict: 'mudado no Google' }
function Bookings({ statuses }: { statuses: Record<string, string> }) {
  const [status, setStatus] = useState(''); const [q, setQ] = useState('')
  const r = useList<{ id: number; code: string; workshop: Shop | null; service: string; status: string; status_label: string; starts_at: string; source: string; sync_status: string }>('agendamentos', 'agendamentos', { status, q })
  return (
    <div className={box}>
      <div className="mb-3 flex flex-wrap gap-2"><Search value={q} onChange={setQ} label="Código ou oficina" /><select value={status} onChange={(e) => setStatus(e.target.value)} aria-label="Situação" className={`${input} !w-auto`}><option value="">Todas as situações</option>{Object.entries(statuses).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></div>
      {r.isLoading ? <Loading /> : r.error ? <ErrorState error={r.error} /> : !r.rows.length ? <p className="text-sm text-neutral-500">Nenhum agendamento.</p> : <ul className={line}>{r.rows.map((b) => <li key={b.id} className="flex flex-wrap items-center gap-x-4 gap-y-1 py-2 text-sm"><span className="w-32 tabular-nums">{day(b.starts_at)} {b.starts_at.slice(11)}</span><span className="min-w-0 flex-1"><b>{b.service}</b> em <ShopLink w={b.workshop} /></span><span className={soft}>{b.code}, {b.source === 'site' ? 'pelo site' : 'pela oficina'}{SYNC[b.sync_status] && `, ${SYNC[b.sync_status]}`}</span><span className="rounded bg-neutral-100 px-1.5 py-0.5 text-[11px] font-bold dark:bg-neutral-800">{b.status_label}</span></li>)}</ul>}
      {r.pager}<p className={`mt-3 ${soft}`}>Nome, telefone e veículo do cliente ficam só com a oficina.</p>
    </div>
  )
}

// ------------------------------------------------------------------ especialidades e cidades

interface Category { id: number; name: string; icon: string; active: boolean; workshops_count: number }
function Categories({ icons }: { icons: string[] }) {
  const qc = useQueryClient(); const key = ['me-admin', 'categorias']
  const r = useQuery({ queryKey: key, queryFn: () => api<{ data: Category[] }>(`${A}/categorias`) })
  const blank = { id: 0, name: '', icon: icons[0] ?? 'cog', active: true }
  const [f, setF] = useState(blank)
  const m = useMutation({ mutationFn: (v: { path: string; method: string; body?: unknown }) => api<{ data: Category[] }>(`${A}/categorias${v.path}`, { method: v.method, body: v.body }), onSuccess: (x) => { qc.setQueryData(key, x); setF(blank) } })
  const list = r.data?.data ?? []
  const move = (i: number, by: number) => { const ids = list.map((c) => c.id); [ids[i], ids[i + by]] = [ids[i + by]!, ids[i]!]; m.mutate({ path: '/ordem', method: 'PUT', body: { ids } }) }
  return (
    <section className={box}>
      <h2 className="mb-2 font-bold">Especialidades</h2>
      {(r.error ?? m.error) && <ErrorState error={r.error ?? m.error} />}
      <form onSubmit={(e) => { e.preventDefault(); m.mutate({ path: f.id ? `/${f.id}` : '', method: f.id ? 'PUT' : 'POST', body: { name: f.name, icon: f.icon, active: f.active } }) }} className="mb-3 flex flex-wrap items-end gap-2">
        <Field label={f.id ? 'Editar especialidade' : 'Nova especialidade'}><input required minLength={2} maxLength={60} value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} className={input} /></Field>
        <Field label="Ícone"><select value={f.icon} onChange={(e) => setF({ ...f, icon: e.target.value })} className={input}>{icons.map((i) => <option key={i}>{i}</option>)}</select></Field>
        <label className="flex items-center gap-1 pb-2 text-sm"><input type="checkbox" checked={f.active} onChange={(e) => setF({ ...f, active: e.target.checked })} /> Aparece no site</label>
        <button disabled={m.isPending} className={primary}>{f.id ? 'Salvar' : <><Plus size={14} /> Criar</>}</button>{f.id > 0 && <button type="button" onClick={() => setF(blank)} className={plain}><X size={14} /> Cancelar</button>}
      </form>
      {r.isLoading ? <Loading /> : <ul className={line}>{list.map((c, i) => (
        <li key={c.id} className="flex items-center gap-1 py-1.5 text-sm"><span className={`flex-1 ${c.active ? '' : 'text-neutral-400 line-through'}`}>{c.name}</span><span className={`${soft} mr-2`}>{c.workshops_count} {c.workshops_count === 1 ? 'oficina' : 'oficinas'}</span>
          <button aria-label={`Subir ${c.name}`} disabled={!i || m.isPending} onClick={() => move(i, -1)} className={plain}><ArrowUp size={14} /></button><button aria-label={`Descer ${c.name}`} disabled={i === list.length - 1 || m.isPending} onClick={() => move(i, 1)} className={plain}><ArrowDown size={14} /></button>
          <button aria-label={`Editar ${c.name}`} onClick={() => setF({ id: c.id, name: c.name, icon: c.icon, active: c.active })} className={plain}><Pencil size={14} /></button><button aria-label={`Apagar ${c.name}`} disabled={m.isPending} onClick={() => window.confirm(`Apagar ${c.name}?`) && m.mutate({ path: `/${c.id}`, method: 'DELETE' })} className={plain}><Trash2 size={14} /></button></li>
      ))}</ul>}
    </section>
  )
}

interface CityRow { id: number; municipality_id: number; name: string; uf: string; slug: string; intro: string | null; active: boolean; position: number; workshops: number }
function Cities() {
  const qc = useQueryClient(); const key = ['me-admin', 'cidades']
  const r = useQuery({ queryKey: key, queryFn: () => api<{ data: CityRow[] }>(`${A}/cidades`) })
  const [edit, setEdit] = useState<CityRow | null>(null); const [uf, setUf] = useState('GO'); const [add, setAdd] = useState('')
  const munis = useQuery({ queryKey: ['geo-m', uf], staleTime: Infinity, enabled: /^[A-Z]{2}$/.test(uf), queryFn: () => api<{ data: { id: number; name: string }[] }>(`/geo/states/${uf}/municipalities`) }).data?.data ?? []
  const m = useMutation({ mutationFn: (v: { id?: number; body: unknown }) => api<{ data: CityRow[] }>(`${A}/cidades${v.id ? `/${v.id}` : ''}`, { method: v.id ? 'PUT' : 'POST', body: v.body }), onSuccess: (x) => { qc.setQueryData(key, x); setEdit(null); setAdd('') } })
  return (
    <section className={`${box} space-y-3`}>
      <div><h2 className="font-bold">Cidades com página própria</h2><p className={soft}>Cada cidade ligada ganha a página {SITE.replace('https://', '')}/oficinas/nome-da-cidade e entra no menu e no Google. Oficina de outra cidade também pode se cadastrar.</p></div>
      {(r.error ?? m.error) && <ErrorState error={r.error ?? m.error} />}
      {r.isLoading ? <Loading /> : <ul className={line}>{r.data?.data.map((c) => <li key={c.id} className="py-2 text-sm"><div className="flex items-center gap-2"><span className={`flex-1 ${c.active ? '' : 'text-neutral-400'}`}><b>{c.name}/{c.uf}</b>{!c.active && ' (desligada)'}<span className={`block ${soft}`}>{c.workshops} {c.workshops === 1 ? 'oficina' : 'oficinas'} no ar</span></span><button onClick={() => setEdit(edit?.id === c.id ? null : c)} className={plain}><Pencil size={14} /> Editar</button></div>
        {edit?.id === c.id && <form onSubmit={(e) => { e.preventDefault(); m.mutate({ id: c.id, body: { intro: edit.intro || null, active: edit.active, position: edit.position } }) }} className="mt-2 space-y-2 rounded-lg bg-neutral-50 p-3 dark:bg-neutral-950"><Field label="Texto de abertura da página" hint="Opcional. Escreva só o que for verdade sobre a cidade e as oficinas."><textarea rows={3} maxLength={600} value={edit.intro ?? ''} onChange={(e) => setEdit({ ...edit, intro: e.target.value })} className={input} /></Field><div className="flex flex-wrap items-center gap-3"><label className="flex items-center gap-1 text-sm"><input type="checkbox" checked={edit.active} onChange={(e) => setEdit({ ...edit, active: e.target.checked })} /> No ar</label><label className="flex items-center gap-1 text-sm">Ordem <input type="number" min={0} max={999} value={edit.position} onChange={(e) => setEdit({ ...edit, position: Number(e.target.value) })} className={`${input} !w-20`} /></label><button disabled={m.isPending} className={primary}>Salvar</button></div></form>}</li>)}</ul>}
      <form onSubmit={(e) => { e.preventDefault(); m.mutate({ body: { municipality_id: Number(add), active: true } }) }} className="flex flex-wrap items-end gap-2"><Field label="UF" className="w-16"><input required maxLength={2} value={uf} onChange={(e) => { setUf(e.target.value.toUpperCase()); setAdd('') }} className={input} /></Field><Field label="Nova cidade"><select required value={add} onChange={(e) => setAdd(e.target.value)} className={input}><option value="">Escolha</option>{munis.map((x) => <option key={x.id} value={x.id}>{x.name}</option>)}</select></Field><button disabled={m.isPending} className={primary}><Plus size={14} /> Adicionar</button></form>
    </section>
  )
}

// ------------------------------------------------------------------ pessoas, publicidade, integrações e auditoria

interface Person { id: number; name: string; email: string; since: string; bookings: number; reviews: number; workshops: { id: number; name: string; role: string }[] }
function People({ isSuper }: { isSuper: boolean }) {
  const qc = useQueryClient()
  const [tipo, setTipo] = useState('mecanicos'); const [q, setQ] = useState(''); const [email, setEmail] = useState('')
  const r = useList<Person>('usuarios', 'usuarios', { tipo, q })
  const m = useMutation({ mutationFn: (id?: number) => api(`${A}/administradores${id ? `/${id}` : ''}`, id ? { method: 'DELETE' } : { method: 'POST', body: { email } }), onSuccess: () => { setEmail(''); void qc.invalidateQueries({ queryKey: ['me-admin', 'usuarios'] }) } })
  return (
    <div className={box}>
      <div className="mb-3 flex flex-wrap gap-2"><select value={tipo} onChange={(e) => setTipo(e.target.value)} aria-label="Quem" className={`${input} !w-auto`}><option value="mecanicos">Mecânicos e equipes</option><option value="clientes">Clientes</option><option value="administradores">Administradores do Mecânicos</option></select><Search value={q} onChange={setQ} label="Nome ou e-mail" /></div>
      {tipo === 'administradores' && isSuper && <form onSubmit={(e) => { e.preventDefault(); m.mutate(undefined) }} className="mb-3 flex flex-wrap items-end gap-2"><Field label="Nomear administrador"><input required type="email" value={email} onChange={(e) => setEmail(e.target.value)} placeholder="E-mail da conta" className={input} /></Field><button disabled={m.isPending} className={primary}>Nomear</button></form>}
      {(r.error ?? m.error) && <ErrorState error={r.error ?? m.error} />}
      {r.isLoading ? <Loading /> : !r.rows.length ? <p className="text-sm text-neutral-500">Ninguém por aqui.</p> : <ul className={line}>{r.rows.map((p) => <li key={p.id} className="flex flex-wrap items-center gap-2 py-2 text-sm"><div className="min-w-0 flex-1"><b>{p.name}</b> <span className={soft}>{p.email}, desde {day(p.since)}</span>{p.workshops.length > 0 && <p className="text-xs">{p.workshops.map((w) => `${w.name} (${w.role})`).join(', ')}</p>}{tipo === 'clientes' && <p className="text-xs">{p.bookings} agendamentos, {p.reviews} avaliações</p>}</div>{tipo === 'administradores' && isSuper && <button disabled={m.isPending} onClick={() => window.confirm(`Tirar o acesso de ${p.name}?`) && m.mutate(p.id)} className={danger}>Tirar acesso</button>}</li>)}</ul>}
      {r.pager}<p className={`mt-3 ${soft}`}>Aqui a pessoa aparece pelo papel que tem no Mecânicos. A conta é a mesma de todo o ecossistema.</p>
    </div>
  )
}

function Advertising() {
  return (
    <section className={`${box} space-y-3 text-sm`}>
      <h2 className="font-bold">Dois jeitos de anunciar</h2>
      <p><b>Oficina em destaque.</b> A oficina aparece primeiro na página inicial e nas buscas, com o selo Patrocinado, até a data que você marcar. Abra a oficina na aba <Link to="?aba=oficinas" className="underline">Oficinas</Link> e preencha “Destaque patrocinado até”.</p>
      <p><b>Banner.</b> Peças, seguros, lojas e quem mais quiser anunciar usa o espaço “Mecânicos: banner patrocinado”. Campanhas, preços, rodízio e cliques ficam em <Link to="/admin/comercial" className="underline">Comercial e publicidade</Link>, junto com os outros sites.</p>
    </section>
  )
}

interface Integ { items: { key: string; name: string; on: boolean; help: string }[]; places: { used_today: number; limit: number }; calendar: { connected: number; reconnect: number; pending: number; errors: number; conflicts: number; failures_7d: number }; notices_7d: { channel: string; status: string; n: number }[] }
const CHANNEL: Record<string, string> = { site: 'Avisos no site', email: 'E-mails' }
const NOTICE: Record<string, string> = { sent: 'enviados', failed: 'com falha', queued: 'na fila', pending: 'na fila', skipped: 'não enviados' }
function Integrations() {
  const r = useQuery({ queryKey: ['me-admin', 'integracoes'], queryFn: () => api<{ data: Integ }>(`${A}/integracoes`) })
  if (r.isLoading) return <Loading />
  if (r.error) return <ErrorState error={r.error} />
  const d = r.data!.data, c = d.calendar
  return (
    <div className="space-y-4">
      <section className={box}><ul className={line}>{d.items.map((x) => <li key={x.key} className="flex items-start gap-3 py-2 text-sm"><span className={`mt-0.5 w-24 shrink-0 rounded px-1.5 py-0.5 text-center text-[11px] font-bold ${x.on ? 'bg-green-700 text-white' : 'bg-neutral-100 dark:bg-neutral-800'}`}>{x.on ? 'Configurado' : 'Desligado'}</span><span><b>{x.name}</b><span className={`block ${soft}`}>{x.help}</span></span></li>)}</ul></section>
      <section className={box}><h2 className="mb-2 font-bold">Uso</h2><dl className="grid grid-cols-2 gap-3 md:grid-cols-4">{([['Consultas ao Google hoje', d.places.limit ? `${d.places.used_today} de ${d.places.limit}` : 'Desligado'], ['Agendas conectadas', c.connected], ['Precisam reconectar', c.reconnect], ['Esperando envio ao Google', c.pending], ['Recusados pelo Google', c.errors], ['Mudados direto no Google', c.conflicts], ['Falhas em 7 dias', c.failures_7d]] as const).map(([l, v]) => <div key={l}><dd className="text-xl font-black tabular-nums">{v}</dd><dt className={soft}>{l}</dt></div>)}</dl>
        <p className="mt-3 text-sm">{d.notices_7d.length ? `Últimos 7 dias: ${d.notices_7d.map((n) => `${CHANNEL[n.channel] ?? n.channel} ${NOTICE[n.status] ?? n.status}: ${n.n}`).join('; ')}.` : 'Nenhum aviso nos últimos 7 dias.'}</p></section>
    </div>
  )
}

function Audit() {
  const r = useList<{ id: number; action: string; user: string; subject_id: number | null; context: Record<string, unknown> | null; at: string }>('auditoria', 'auditoria', {})
  return <div className={box}>{r.isLoading ? <Loading /> : r.error ? <ErrorState error={r.error} /> : !r.rows.length ? <p className="text-sm text-neutral-500">Nada registrado ainda.</p> : <ul className={line}>{r.rows.map((x) => <li key={x.id} className="py-2 text-sm"><b>{x.action.replaceAll('_', ' ')}</b> por {x.user}{x.subject_id && `, registro ${x.subject_id}`} <span className={soft}>{when(x.at)}</span>{x.context && Object.keys(x.context).length > 0 && <p className={`break-words ${soft}`}>{Object.entries(x.context).map(([k, v]) => `${k}: ${typeof v === 'object' ? JSON.stringify(v) : String(v)}`).join(' · ')}</p>}</li>)}</ul>}{r.pager}</div>
}

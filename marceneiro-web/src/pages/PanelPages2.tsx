import { useState } from 'react'
import { Link, useParams } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Copy, Link2, Plus, Star, Trash2, Video } from 'lucide-react'
import { api } from '@/services/api'
import { can, dateTime, day, useCatalog } from '@/lib'
import { Avatar, Box, Empty, ErrorNote, Field, Stars, StatusPill } from '@/components/Bits'
import { CityPicker } from '@/components/CityPicker'
import { UploadButton } from '@/components/Upload'
import { MediaThumb } from '@/components/MediaView'
import { ConversationList, ConversationThread } from '@/components/Chat'
import { usePanel } from './PanelPages'
import type { Media, PortfolioItem, QuoteRequest, Review, Visit } from '@/types'

// ------------------------------------------------------------------ portfólio
export function PanelPortfolio() {
  const { id, perms, reload } = usePanel()
  const catalog = useCatalog()
  const qc = useQueryClient()
  const key = ['mcq-panel-portfolio', id]
  const r = useQuery({ queryKey: key, queryFn: () => api<{ data: (PortfolioItem & { media: (Media & { error?: string | null })[] })[] }>(`/marceneiro/painel/${id}/portfolio`), refetchInterval: (q) => (q.state.data?.data.some((p) => p.media.some((m) => m.status === 'processing')) ? 4000 : false) })
  const refresh = () => { void qc.invalidateQueries({ queryKey: key }); reload() }
  const blank = { title: '', category: 'cozinha', environment: '', description: '', materials: '', year: '', status: 'published', featured: false }
  const [edit, setEdit] = useState<({ id?: number } & typeof blank) | null>(null)
  const [video, setVideo] = useState<Record<number, string>>({})
  const save = useMutation({ mutationFn: () => api(`/marceneiro/painel/${id}/portfolio${edit?.id ? `/${edit.id}` : ''}`, { method: edit?.id ? 'PUT' : 'POST', body: { ...edit, year: edit?.year ? Number(edit.year) : null } }), onSuccess: () => { setEdit(null); refresh() } })
  const del = useMutation({ mutationFn: (pid: number) => api(`/marceneiro/painel/${id}/portfolio/${pid}`, { method: 'DELETE' }), onSuccess: refresh })
  const delMedia = useMutation({ mutationFn: (mid: number) => api(`/marceneiro/painel/${id}/midia/${mid}`, { method: 'DELETE' }), onSuccess: refresh })
  const addVideo = useMutation({ mutationFn: (pid: number) => api(`/marceneiro/painel/${id}/portfolio/${pid}/midia`, { method: 'POST', body: { video_url: video[pid] } }), onSuccess: (_, pid) => { setVideo((v) => ({ ...v, [pid]: '' })); refresh() } })
  const canEdit = can(perms, 'portfolio.manage')
  return (
    <>
      <div className="flex items-center justify-between"><h2 className="text-xl font-black">Portfólio</h2>{canEdit && <button onClick={() => setEdit({ ...blank })} className="btn-primary min-h-10"><Plus size={16} /> Novo trabalho</button>}</div>
      <ErrorNote error={del.error ?? delMedia.error ?? addVideo.error} />
      {edit && <Box><form onSubmit={(e) => { e.preventDefault(); save.mutate() }} className="grid gap-3 sm:grid-cols-2">
        <Field label="Título *" className="sm:col-span-2"><input value={edit.title} onChange={(e) => setEdit({ ...edit, title: e.target.value })} required maxLength={120} className="field" /></Field>
        <Field label="Tipo de móvel *"><select value={edit.category} onChange={(e) => setEdit({ ...edit, category: e.target.value })} className="field">{catalog && Object.entries(catalog.furniture).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></Field>
        <Field label="Ambiente"><input value={edit.environment} onChange={(e) => setEdit({ ...edit, environment: e.target.value })} maxLength={40} className="field" placeholder="Cozinha, suíte, loja…" /></Field>
        <Field label="Materiais"><input value={edit.materials} onChange={(e) => setEdit({ ...edit, materials: e.target.value })} maxLength={300} className="field" placeholder="MDF 18 mm Freijó, puxador perfil…" /></Field>
        <Field label="Ano"><input type="number" min={1950} max={new Date().getFullYear()} value={edit.year} onChange={(e) => setEdit({ ...edit, year: e.target.value })} className="field" /></Field>
        <Field label="Descrição" className="sm:col-span-2"><textarea value={edit.description} onChange={(e) => setEdit({ ...edit, description: e.target.value })} maxLength={3000} rows={3} className="field py-3" /></Field>
        <Field label="Situação"><select value={edit.status} onChange={(e) => setEdit({ ...edit, status: e.target.value })} className="field"><option value="published">Publicado</option><option value="draft">Rascunho</option></select></Field>
        <label className="flex items-center gap-2 font-semibold"><input type="checkbox" checked={edit.featured} onChange={(e) => setEdit({ ...edit, featured: e.target.checked })} className="size-5" /> Destacar no topo</label>
        <div className="flex gap-2 sm:col-span-2"><button className="btn-primary" disabled={save.isPending}>Salvar</button><button type="button" onClick={() => setEdit(null)} className="btn-ghost">Cancelar</button></div>
        <div className="sm:col-span-2"><ErrorNote error={save.error} /></div>
      </form></Box>}
      {r.data && !r.data.data.length && !edit && <Empty title="Nenhum trabalho ainda.">Publique pelo menos um trabalho com fotos — é o que mais convence o cliente.</Empty>}
      {r.data?.data.map((p) => (
        <Box key={p.id}>
          <div className="flex flex-wrap items-start justify-between gap-2">
            <div><p className="font-black">{p.title} {p.status === 'draft' && <StatusPill status="draft" />}{p.featured && <span className="ml-1 rounded-full bg-brand px-2 text-xs font-black text-ink">Destaque</span>}</p><p className="text-sm muted">{p.category_label}{p.environment ? ` · ${p.environment}` : ''}</p></div>
            {canEdit && <div className="flex gap-1">
              <button onClick={() => setEdit({ id: p.id, title: p.title, category: p.category, environment: p.environment ?? '', description: p.description ?? '', materials: p.materials ?? '', year: p.year?.toString() ?? '', status: p.status, featured: p.featured })} className="btn-ghost min-h-9 px-3 text-sm">Editar</button>
              <button onClick={() => { if (confirm(`Excluir “${p.title}” e todas as fotos?`)) del.mutate(p.id) }} aria-label={`Excluir ${p.title}`} className="rounded-lg p-2 hover:bg-black/5"><Trash2 size={16} /></button>
            </div>}
          </div>
          <div className="mt-3 grid grid-cols-3 gap-2 sm:grid-cols-6">
            {p.media.map((m) => (
              <div key={m.id} className="relative overflow-hidden rounded-xl">
                {m.status === 'ready' ? <MediaThumb m={m} className="aspect-square w-full" /> : <div className="grid aspect-square place-items-center bg-neutral-200 p-1 text-center text-[11px] dark:bg-neutral-700">{m.status === 'processing' ? 'Processando…' : `Falhou${m.error ? `: ${m.error}` : ''}`}</div>}
                {canEdit && <button onClick={() => delMedia.mutate(m.id)} aria-label="Remover mídia" className="absolute right-1 top-1 rounded-full bg-black/60 p-1 text-white"><Trash2 size={12} /></button>}
              </div>
            ))}
          </div>
          {canEdit && <div className="mt-3 flex flex-wrap items-start gap-2">
            <UploadButton url={`/marceneiro/painel/${id}/portfolio/${p.id}/midia`} field="file" multiple onDone={refresh} className="btn-ghost min-h-10 text-sm"><Plus size={16} /> Fotos</UploadButton>
            <form onSubmit={(e) => { e.preventDefault(); if (video[p.id]) addVideo.mutate(p.id) }} className="flex min-w-60 flex-1 gap-2">
              <label className="sr-only" htmlFor={`v${p.id}`}>Link do vídeo</label>
              <input id={`v${p.id}`} type="url" value={video[p.id] ?? ''} onChange={(e) => setVideo({ ...video, [p.id]: e.target.value })} placeholder="Link do YouTube, Instagram, TikTok ou Vimeo" className="field min-h-10" />
              <button className="btn-ghost min-h-10 text-sm" disabled={addVideo.isPending}><Video size={16} /> Vídeo</button>
            </form>
          </div>}
        </Box>
      ))}
    </>
  )
}

// ------------------------------------------------------------------ pedidos (funil)
export function PanelLeads() {
  const { id, perms, reload } = usePanel()
  const catalog = useCatalog()
  const qc = useQueryClient()
  const [status, setStatus] = useState('')
  const key = ['mcq-panel-leads', id, status]
  const r = useQuery({ queryKey: key, queryFn: () => api<{ data: QuoteRequest[]; meta: { total: number; by_status: Record<string, number> } }>(`/marceneiro/painel/${id}/pedidos${status ? `?status=${status}` : ''}`) })
  const set = useMutation({ mutationFn: ({ qid, s, reason }: { qid: number; s: string; reason?: string }) => api(`/marceneiro/painel/${id}/pedidos/${qid}/situacao`, { method: 'POST', body: { status: s, reason } }), onSuccess: () => { void qc.invalidateQueries({ queryKey: ['mcq-panel-leads', id] }); reload() } })
  const labels = catalog?.lead_status ?? {}
  return (
    <>
      <h2 className="text-xl font-black">Pedidos de orçamento</h2>
      <div className="flex gap-2 overflow-x-auto pb-1">
        <button onClick={() => setStatus('')} className={`chip ${!status ? 'chip-active' : ''}`}>Todos</button>
        {Object.entries(labels).map(([k, v]) => <button key={k} onClick={() => setStatus(k)} className={`chip ${status === k ? 'chip-active' : ''}`}>{v} <span className="opacity-60">{r.data?.meta.by_status[k] ?? 0}</span></button>)}
      </div>
      <ErrorNote error={set.error} />
      {r.data && !r.data.data.length && <Empty title="Nenhum pedido aqui." />}
      {r.data?.data.map((q) => (
        <Box key={q.id}>
          <div className="flex flex-wrap items-start justify-between gap-2">
            <div className="flex items-center gap-3"><Avatar url={q.customer?.avatar} name={q.customer?.name ?? '?'} size={40} /><div><p className="font-black">{q.title}</p><p className="text-sm muted">{q.customer?.name} · {day(q.created_at)}{q.city ? ` · ${q.neighborhood ? `${q.neighborhood}, ` : ''}${q.city}` : ''}</p></div></div>
            <StatusPill status={q.status} labels={labels} />
          </div>
          <p className="mt-2 whitespace-pre-line text-sm">{q.description}</p>
          <p className="mt-2 text-xs muted">{[q.category_label, q.budget_label && `Investimento: ${q.budget_label}`, q.desired_date && `Para: ${day(q.desired_date)}`].filter(Boolean).join(' · ')}</p>
          {can(perms, 'projects.manage') && q.status !== 'cancelled' && <Link to={`/painel/${id}/projetos?pedido=${q.id}`} className="btn-ghost mt-3 min-h-9 text-sm">Criar projeto deste pedido</Link>}
          {can(perms, 'leads.manage') && q.status !== 'cancelled' && (
            <label className="mt-3 flex items-center gap-2 text-sm"><span className="muted">Mover para</span>
              <select value={q.status} onChange={(e) => { const s = e.target.value; const reason = s === 'lost' ? prompt('Motivo (opcional):') ?? undefined : undefined; set.mutate({ qid: q.id, s, reason }) }} className="field min-h-10 w-auto py-1">
                {Object.entries(labels).filter(([k]) => k !== 'cancelled').map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></label>
          )}
        </Box>
      ))}
    </>
  )
}

// ------------------------------------------------------------------ clientes (CRM)
type Customer = { id: number; name: string; email: string | null; phone: string | null; city: string | null; neighborhood: string | null; source: string; tags: string[]; notes: string | null; last_contact_at: string | null; requests: number }
export function PanelCustomers() {
  const { id, perms } = usePanel()
  const qc = useQueryClient()
  const [q, setQ] = useState('')
  const r = useQuery({ queryKey: ['mcq-customers', id, q], queryFn: () => api<{ data: Customer[]; meta: { total: number } }>(`/marceneiro/painel/${id}/clientes${q ? `?q=${encodeURIComponent(q)}` : ''}`) })
  const blank = { name: '', email: '', phone: '', municipality_id: null as number | null, neighborhood: '', tags: '', notes: '' }
  const [edit, setEdit] = useState<({ id?: number } & typeof blank) | null>(null)
  const save = useMutation({ mutationFn: () => api(`/marceneiro/painel/${id}/clientes${edit?.id ? `/${edit.id}` : ''}`, { method: edit?.id ? 'PUT' : 'POST', body: { ...edit, email: edit?.email || null, tags: edit?.tags.split(',').map((t) => t.trim()).filter(Boolean).slice(0, 10) } }), onSuccess: () => { setEdit(null); void qc.invalidateQueries({ queryKey: ['mcq-customers', id] }) } })
  const canEdit = can(perms, 'customers.manage')
  return (
    <>
      <div className="flex flex-wrap items-center justify-between gap-2"><h2 className="text-xl font-black">Clientes</h2>{canEdit && <button onClick={() => setEdit({ ...blank })} className="btn-primary min-h-10"><Plus size={16} /> Novo cliente</button>}</div>
      <input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Buscar pelo nome" className="field" aria-label="Buscar cliente" />
      {edit && <Box><form onSubmit={(e) => { e.preventDefault(); save.mutate() }} className="grid gap-3 sm:grid-cols-2">
        <Field label="Nome *"><input value={edit.name} onChange={(e) => setEdit({ ...edit, name: e.target.value })} required maxLength={120} className="field" /></Field>
        <Field label="Telefone"><input inputMode="tel" value={edit.phone} onChange={(e) => setEdit({ ...edit, phone: e.target.value })} maxLength={20} className="field" /></Field>
        <Field label="E-mail"><input type="email" value={edit.email} onChange={(e) => setEdit({ ...edit, email: e.target.value })} maxLength={160} className="field" /></Field>
        <Field label="Bairro"><input value={edit.neighborhood} onChange={(e) => setEdit({ ...edit, neighborhood: e.target.value })} maxLength={80} className="field" /></Field>
        <div className="sm:col-span-2"><CityPicker value={edit.municipality_id} onChange={(mid) => setEdit({ ...edit, municipality_id: mid })} /></div>
        <Field label="Etiquetas" hint="Separe por vírgula" className="sm:col-span-2"><input value={edit.tags} onChange={(e) => setEdit({ ...edit, tags: e.target.value })} className="field" /></Field>
        <Field label="Anotações" className="sm:col-span-2"><textarea value={edit.notes} onChange={(e) => setEdit({ ...edit, notes: e.target.value })} maxLength={3000} rows={3} className="field py-3" /></Field>
        <div className="flex gap-2 sm:col-span-2"><button className="btn-primary" disabled={save.isPending}>Salvar</button><button type="button" onClick={() => setEdit(null)} className="btn-ghost">Cancelar</button></div>
        <div className="sm:col-span-2"><ErrorNote error={save.error} /></div>
      </form></Box>}
      {r.data && !r.data.data.length && <Empty title="Nenhum cliente.">Quem pede orçamento pela vitrine entra aqui automaticamente.</Empty>}
      <ul className="surface divide-y divide-black/5 dark:divide-white/10">{r.data?.data.map((c) => (
        <li key={c.id} className="flex flex-wrap items-center gap-3 p-4">
          <div className="min-w-0 flex-1"><Link to={`/painel/${id}/clientes/${c.id}`} className="font-bold underline-offset-2 hover:underline">{c.name}</Link><p className="text-sm muted">{[c.phone, c.email, c.city].filter(Boolean).join(' · ')}</p>
            <p className="text-xs muted">{c.requests} pedido(s){c.last_contact_at ? ` · último contato ${day(c.last_contact_at)}` : ''} · origem: {c.source}</p>
            {c.tags.length > 0 && <div className="mt-1 flex flex-wrap gap-1">{c.tags.map((t) => <span key={t} className="rounded-full bg-wood-pale px-2 text-[11px] font-semibold text-wood dark:bg-wood/30 dark:text-wood-light">{t}</span>)}</div>}</div>
          {canEdit && <button onClick={() => setEdit({ id: c.id, name: c.name, email: c.email ?? '', phone: c.phone ?? '', municipality_id: null, neighborhood: c.neighborhood ?? '', tags: c.tags.join(', '), notes: c.notes ?? '' })} className="btn-ghost min-h-9 px-3 text-sm">Editar</button>}
        </li>
      ))}</ul>
    </>
  )
}

// ------------------------------------------------------------------ agenda e visitas
const WEEK = ['Domingo', 'Segunda', 'Terça', 'Quarta', 'Quinta', 'Sexta', 'Sábado']
type Win = { weekday: number; start_time: string; end_time: string; slot_minutes: number }
export function PanelAgenda() {
  const { id, perms, reload } = usePanel()
  const qc = useQueryClient()
  const r = useQuery({ queryKey: ['mcq-visits', 'panel', id], queryFn: () => api<{ data: Visit[]; availability: Win[] }>(`/marceneiro/painel/${id}/visitas`) })
  const act = useMutation({ mutationFn: ({ vid, a, reason }: { vid: number; a: string; reason?: string }) => api(`/marceneiro/painel/${id}/visitas/${vid}/${a}`, { method: 'POST', body: { reason } }), onSuccess: () => { void qc.invalidateQueries({ queryKey: ['mcq-visits'] }); reload() } })
  const [wins, setWins] = useState<Win[] | null>(null)
  const current = wins ?? r.data?.availability.map((w) => ({ ...w, start_time: w.start_time.slice(0, 5), end_time: w.end_time.slice(0, 5) })) ?? []
  const saveWins = useMutation({ mutationFn: () => api(`/marceneiro/painel/${id}/agenda`, { method: 'PUT', body: { windows: current } }), onSuccess: () => { setWins(null); void qc.invalidateQueries({ queryKey: ['mcq-visits', 'panel', id] }) } })
  const manage = can(perms, 'visits.manage')
  const upcoming = r.data?.data.filter((v) => ['requested', 'confirmed'].includes(v.status)) ?? []
  const past = r.data?.data.filter((v) => !['requested', 'confirmed'].includes(v.status)) ?? []
  return (
    <>
      <h2 className="text-xl font-black">Visitas técnicas</h2>
      <ErrorNote error={act.error} />
      {r.data && !upcoming.length && <Empty title="Nenhuma visita marcada." />}
      {upcoming.map((v) => (
        <Box key={v.id}>
          <div className="flex flex-wrap items-start justify-between gap-2"><div><p className="font-black">{dateTime(v.starts_at)} <StatusPill status={v.status} /> <span className={`ml-1 rounded-full px-2 py-0.5 text-xs font-bold ${v.kind === 'assembly' ? 'bg-brand text-ink' : 'bg-black/5 dark:bg-white/10'}`}>{v.kind === 'assembly' ? 'Montagem' : 'Visita técnica'}</span></p><p className="text-sm">{v.customer?.name}</p>{v.address && <p className="text-sm muted">{v.address}</p>}{v.notes && <p className="text-sm muted">Obs.: {v.notes}</p>}</div>
            {manage && <div className="flex flex-wrap gap-2">
              {v.status === 'requested' && <button onClick={() => act.mutate({ vid: v.id, a: 'confirmar' })} className="btn-primary min-h-10 text-sm">Confirmar</button>}
              {v.status === 'confirmed' && new Date(v.starts_at) < new Date() && <button onClick={() => act.mutate({ vid: v.id, a: 'concluir' })} className="btn-dark min-h-10 text-sm">Realizada</button>}
              <button onClick={() => { const reason = prompt('Motivo do cancelamento (o cliente verá):'); if (reason !== null) act.mutate({ vid: v.id, a: 'cancelar', reason }) }} className="btn-ghost min-h-10 text-sm">Cancelar</button>
            </div>}
          </div>
        </Box>
      ))}
      {past.length > 0 && <details className="surface p-4"><summary className="cursor-pointer font-bold">Últimos 30 dias ({past.length})</summary><ul className="mt-2 text-sm">{past.map((v) => <li key={v.id} className="py-1">{dateTime(v.starts_at)} · {v.customer?.name} · <StatusPill status={v.status} /></li>)}</ul></details>}

      {manage && <Box>
        <h3 className="text-lg font-black">Horários para visita</h3>
        <p className="text-sm muted">Os clientes só podem pedir visita nesses horários, com pelo menos 24 h de antecedência. Fuso: Brasília.</p>
        <ul className="mt-3 space-y-2">{current.map((w, i) => (
          <li key={i} className="flex flex-wrap items-center gap-2">
            <select aria-label="Dia" value={w.weekday} onChange={(e) => setWins(current.map((x, j) => (j === i ? { ...x, weekday: Number(e.target.value) } : x)))} className="field min-h-10 w-auto">{WEEK.map((d, k) => <option key={k} value={k}>{d}</option>)}</select>
            <input aria-label="Início" type="time" value={w.start_time} onChange={(e) => setWins(current.map((x, j) => (j === i ? { ...x, start_time: e.target.value } : x)))} className="field min-h-10 w-auto" />
            <span>às</span>
            <input aria-label="Fim" type="time" value={w.end_time} onChange={(e) => setWins(current.map((x, j) => (j === i ? { ...x, end_time: e.target.value } : x)))} className="field min-h-10 w-auto" />
            <select aria-label="Duração" value={w.slot_minutes} onChange={(e) => setWins(current.map((x, j) => (j === i ? { ...x, slot_minutes: Number(e.target.value) } : x)))} className="field min-h-10 w-auto">{[30, 45, 60, 90, 120].map((m) => <option key={m} value={m}>{m} min</option>)}</select>
            <button onClick={() => setWins(current.filter((_, j) => j !== i))} aria-label="Remover horário" className="rounded-lg p-2 hover:bg-black/5"><Trash2 size={16} /></button>
          </li>
        ))}</ul>
        <div className="mt-3 flex flex-wrap gap-2">
          <button onClick={() => setWins([...current, { weekday: 1, start_time: '09:00', end_time: '17:00', slot_minutes: 60 }])} className="btn-ghost min-h-10 text-sm" disabled={current.length >= 28}><Plus size={16} /> Adicionar</button>
          {wins && <button onClick={() => saveWins.mutate()} className="btn-primary min-h-10 text-sm" disabled={saveWins.isPending}>Salvar horários</button>}
        </div>
        <ErrorNote error={saveWins.error} />
      </Box>}
    </>
  )
}

// ------------------------------------------------------------------ conversas
export function PanelConversations() {
  const { id } = usePanel()
  return <><h2 className="text-xl font-black">Conversas</h2><ConversationList url={`/marceneiro/painel/${id}/conversas`} base={`/painel/${id}/conversas`} side="workshop" /></>
}
export function PanelConversation() {
  const { id } = usePanel()
  const { cid } = useParams()
  return <ConversationThread url={`/marceneiro/painel/${id}/conversas/${cid}`} back={`/painel/${id}/conversas`} side="workshop" />
}

// ------------------------------------------------------------------ equipe
type Member = { id: number; role: string; role_label: string; status: string; name: string | null; email: string | null; avatar: string | null; invite_expires_at: string | null; is_me: boolean; profile_id?: number | null; branch_ids?: number[] | null }
export function PanelTeam() {
  const { id, perms } = usePanel()
  const catalog = useCatalog()
  const qc = useQueryClient()
  const r = useQuery({ queryKey: ['mcq-team', id], queryFn: () => api<{ data: Member[] }>(`/marceneiro/painel/${id}/equipe`) })
  const refresh = () => qc.invalidateQueries({ queryKey: ['mcq-team', id] })
  const [inv, setInv] = useState({ email: '', role: 'collaborator' })
  const [link, setLink] = useState<string | null>(null)
  const invite = useMutation({ mutationFn: () => api<{ data: { url: string } }>(`/marceneiro/painel/${id}/equipe`, { method: 'POST', body: inv }), onSuccess: (x) => { setLink(x.data.url); setInv({ ...inv, email: '' }); void refresh() } })
  const role = useMutation({ mutationFn: ({ mid, r: ro }: { mid: number; r: string }) => api(`/marceneiro/painel/${id}/equipe/${mid}`, { method: 'PUT', body: { role: ro } }), onSuccess: refresh })
  const remove = useMutation({ mutationFn: (mid: number) => api(`/marceneiro/painel/${id}/equipe/${mid}`, { method: 'DELETE' }), onSuccess: refresh })
  const manage = can(perms, 'members.manage')
  const roles = Object.entries(catalog?.member_roles ?? {}).filter(([k]) => k !== 'owner')
  const profiles = useQuery({ queryKey: ['mc-erp-profiles', id], queryFn: () => api<{ data: { id: number; name: string }[] }>(`/marceneiro/painel/${id}/erp/perfis`) })
  const access = useMutation({ mutationFn: ({ mid, pid }: { mid: number; pid: number | null }) => api(`/marceneiro/painel/${id}/erp/equipe/${mid}/acesso`, { method: 'PUT', body: { profile_id: pid } }), onSuccess: refresh })
  return (
    <>
      <h2 className="text-xl font-black">Equipe</h2>
      <ErrorNote error={role.error ?? remove.error ?? access.error} />
      <ul className="surface divide-y divide-black/5 dark:divide-white/10">{r.data?.data.map((m) => (
        <li key={m.id} className="flex flex-wrap items-center gap-3 p-4">
          <Avatar url={m.avatar} name={m.name ?? m.email ?? '?'} size={40} />
          <div className="min-w-0 flex-1"><b>{m.name ?? m.email}{m.is_me ? ' (você)' : ''}</b><p className="text-sm muted">{m.status === 'invited' ? `Convite pendente${m.invite_expires_at ? ` até ${day(m.invite_expires_at)}` : ''}` : m.email}</p></div>
          {manage && m.role !== 'owner' && !m.is_me ? <>
            <select aria-label={`Papel de ${m.name ?? m.email}`} value={m.role} onChange={(e) => role.mutate({ mid: m.id, r: e.target.value })} className="field min-h-10 w-auto">{roles.map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select>
            {!!profiles.data?.data.length && <select aria-label={`Perfil de acesso de ${m.name ?? m.email}`} value={m.profile_id ?? ''} onChange={(e) => access.mutate({ mid: m.id, pid: e.target.value ? Number(e.target.value) : null })} className="field min-h-10 w-auto">
              <option value="">Permissões do papel</option>{profiles.data.data.map((p) => <option key={p.id} value={p.id}>Perfil: {p.name}</option>)}</select>}
            <button onClick={() => { if (confirm('Remover da equipe?')) remove.mutate(m.id) }} aria-label="Remover" className="rounded-lg p-2 hover:bg-black/5"><Trash2 size={16} /></button>
          </> : <span className="chip">{m.role_label}</span>}
        </li>
      ))}</ul>
      {manage && <Box>
        <h3 className="font-black">Convidar</h3>
        <form onSubmit={(e) => { e.preventDefault(); invite.mutate() }} className="mt-3 flex flex-wrap gap-2">
          <label className="sr-only" htmlFor="inv-mail">E-mail</label>
          <input id="inv-mail" type="email" required value={inv.email} onChange={(e) => setInv({ ...inv, email: e.target.value })} placeholder="E-mail da conta Google da pessoa" className="field min-w-60 flex-1" />
          <select aria-label="Papel" value={inv.role} onChange={(e) => setInv({ ...inv, role: e.target.value })} className="field w-auto">{roles.map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select>
          <button className="btn-primary" disabled={invite.isPending}>Gerar convite</button>
        </form>
        <ErrorNote error={invite.error} />
        {link && <div className="mt-3 rounded-xl bg-wood-pale p-3 text-sm dark:bg-wood/20"><p className="flex items-center gap-1 font-bold"><Link2 size={14} /> Envie este link para a pessoa (vale 7 dias):</p><p className="mt-1 break-all">{link}</p>
          <button onClick={() => void navigator.clipboard?.writeText(link)} className="btn-ghost mt-2 min-h-9 text-sm"><Copy size={14} /> Copiar</button></div>}
        <p className="mt-3 text-xs muted">Para acessos sob medida, crie um perfil em <Link to={`/painel/${id}/perfis`} className="underline">Perfis de acesso</Link> e escolha-o ao lado do papel. Papéis: gerente (quase tudo), projetista (portfólio, pedidos, agenda, projetos), operador de corte (produção), montador (agenda e produção), colaborador (pedidos, clientes e conversas).</p>
      </Box>}
    </>
  )
}

// ------------------------------------------------------------------ avaliações
export function PanelReviews() {
  const { id, perms } = usePanel()
  const qc = useQueryClient()
  const r = useQuery({ queryKey: ['mcq-panel-reviews', id], queryFn: () => api<{ data: Review[] }>(`/marceneiro/painel/${id}/avaliacoes`) })
  const [reply, setReply] = useState<Record<number, string>>({})
  const send = useMutation({ mutationFn: (rid: number) => api(`/marceneiro/painel/${id}/avaliacoes/${rid}/resposta`, { method: 'POST', body: { reply: reply[rid] } }), onSuccess: () => qc.invalidateQueries({ queryKey: ['mcq-panel-reviews', id] }) })
  return (
    <>
      <h2 className="text-xl font-black">Avaliações</h2>
      <p className="text-sm muted">Só clientes com pedido concluído pela plataforma podem avaliar. Isso começa a valer com os pedidos da fase de comercialização.</p>
      {r.data && !r.data.data.length && <Empty title="Nenhuma avaliação ainda." />}
      {r.data?.data.map((v) => (
        <Box key={v.id}>
          <div className="flex items-center justify-between"><b>{v.customer}</b><Stars value={v.rating} /></div>
          <p className="text-xs muted">{day(v.created_at)}</p>
          {(v.quality || v.punctuality || v.communication) && <p className="mt-1 flex flex-wrap gap-3 text-xs muted">{v.quality && <span><Star size={11} className="inline" /> Qualidade {v.quality}</span>}{v.punctuality && <span>Pontualidade {v.punctuality}</span>}{v.communication && <span>Comunicação {v.communication}</span>}</p>}
          {v.comment && <p className="mt-2">{v.comment}</p>}
          {v.reply ? <p className="mt-2 rounded-xl bg-wood-pale p-3 text-sm dark:bg-wood/20"><b>Sua resposta:</b> {v.reply}</p>
            : can(perms, 'workshop.edit') && <form onSubmit={(e) => { e.preventDefault(); send.mutate(v.id) }} className="mt-3 flex gap-2">
              <input aria-label="Responder" value={reply[v.id] ?? ''} onChange={(e) => setReply({ ...reply, [v.id]: e.target.value })} maxLength={2000} placeholder="Responder publicamente" className="field" required />
              <button className="btn-dark" disabled={send.isPending}>Responder</button></form>}
        </Box>
      ))}
      <ErrorNote error={send.error} />
    </>
  )
}

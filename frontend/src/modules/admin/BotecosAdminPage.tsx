import { useState, type FormEvent } from 'react'
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Check, Download, ExternalLink, EyeOff, Eye, Pencil, Plus, Trash2, X } from 'lucide-react'
import { Link } from 'react-router'
import { api, apiUpload } from '@/services/api'
import { ErrorState, Loading, PageHeader } from '@/components/States'
import { ECOSYSTEM } from '@/ecosystem'
import { useTab } from '@/modules/admin/useTab'
import { RegionIndicators, RegionSettings, useBtCities } from '@/modules/admin/BotecosRegion'
import { A, box, brl, btn, cents, CsvButton, day, Field, input, plain, primary, ReasonButton, Tabs } from '@/modules/admin/botecos'

interface Overview {
  perms: string[]; cities: string[] | null; places: Record<string, number>; pending_entries: number; evaluations: number
  metrics_30d: { views: number; whatsapp: number; maps: number; social: number }
  lists: { status: Record<string, string>; icons: string[]; tiers: Record<string, string>; reports: Record<string, [string, string, boolean]> }
  editions: { id: number; name: string; status: string }[]
}
interface Row { id: number; slug: string; name: string; category: { name: string }; neighborhood: string | null; city: string | null; uf: string | null; status: string; status_label: string; review_note: string | null; owner: string | null; plan_id: number | null; plan: string | null; featured_until: string | null; submitted_at: string | null; missing: string[]; cover: string | null }
interface Detail extends Omit<Row, 'owner'> {
  legal_name: string | null; responsible_name: string | null; email: string | null; phone: string | null; whatsapp: string | null; about: string | null; address: string | null; zip: string | null; lat: number | null; lng: number | null; google_url: string | null; instagram: string | null; facebook: string | null
  photos: { id: number; thumb: string; kind: string; caption: string | null; hidden: boolean }[]; menu: { id: number; name: string; price_cents: number | null; section: string }[]
}
interface Category { id: number; slug: string; name: string; icon: string; position: number; active: boolean; places_count: number }
interface Sponsor { id: number; name: string; tier: string; tier_label: string; edition_id: number | null; edition: string | null; url: string | null; notes: string | null; active: boolean; position: number; logo: string | null; starts_on: string | null; ends_on: string | null }
interface Plan { id: number; name: string; description: string | null; price_cents: number | null; highlight: boolean; active: boolean }

const SITE = ECOSYSTEM.botecos.url
type Aba = 'resumo' | 'estabelecimentos' | 'regiao' | 'categorias' | 'patrocinadores' | 'relatorios'
const TABS: [Aba, string, string[]][] = [['resumo', 'Indicadores', []], ['estabelecimentos', 'Estabelecimentos', ['places', 'sponsors']], ['regiao', 'Cidades e coordenadores', ['team']], ['categorias', 'Categorias e bairros', ['catalog']], ['patrocinadores', 'Patrocinadores e planos', ['sponsors']], ['relatorios', 'Relatórios', ['reports']]]

/** Botecos da Quebrada (ADR-100): cadastros, categorias, bairros, patrocinadores, planos e relatórios. O concurso tem tela própria. */
export function BotecosAdminPage() {
  const [tab, setTab] = useTab<Aba>('resumo', TABS.map((t) => t[0]))
  const o = useQuery({ queryKey: ['bt-admin'], queryFn: () => api<{ data: Overview }>(A) })
  if (o.isLoading) return <Loading />
  if (o.error) return <ErrorState error={o.error} />
  const d = o.data!.data
  const tabs = TABS.filter(([, , need]) => !need.length || need.some((p) => d.perms.includes(p)))
  const current = tabs.some((t) => t[0] === tab) ? tab : 'resumo'
  return (
    <div className="space-y-4">
      <PageHeader title="Botecos da Quebrada" subtitle={d.cities ? `Coordenação de ${d.cities.join(', ')}.` : 'Guia de bares e restaurantes: cadastros, destaques e números.'} action={<div className="flex flex-wrap justify-end gap-2">
        {(d.perms.includes('contest') || d.perms.includes('visits')) && <Link to="/admin/botecos/concurso" className={primary}>Concurso</Link>}
        <a href={SITE} target="_blank" rel="noopener" className={plain}><ExternalLink size={14} /> Abrir site</a></div>} />
      <Tabs tabs={tabs.map(([k, l]) => [k, l])} tab={current} onTab={setTab} />
      {current === 'resumo' && <><Summary d={d} />{d.perms.includes('region') && <RegionIndicators editions={d.editions} />}</>}
      {current === 'regiao' && <RegionSettings />}
      {current === 'estabelecimentos' && <Places d={d} />}
      {current === 'categorias' && <><Categories icons={d.lists.icons} /><Neighborhoods /></>}
      {current === 'patrocinadores' && <><Sponsors d={d} /><Plans /></>}
      {current === 'relatorios' && <Reports d={d} />}
    </div>
  )
}

function Summary({ d }: { d: Overview }) {
  const cards: [string, number][] = [
    ['Publicados', d.places.published ?? 0], ['Aguardando análise', d.places.pending ?? 0], ['Rascunhos', d.places.draft ?? 0], ['Pausados ou suspensos', (d.places.paused ?? 0) + (d.places.suspended ?? 0)],
    ['Visitas nas páginas (30 dias)', d.metrics_30d.views], ['Cliques no WhatsApp (30 dias)', d.metrics_30d.whatsapp], ['Cliques no mapa (30 dias)', d.metrics_30d.maps], ['Cliques em redes sociais (30 dias)', d.metrics_30d.social],
    ['Inscrições no concurso para analisar', d.pending_entries], ['Fichas de jurados válidas', d.evaluations],
  ]
  return <div className="grid grid-cols-2 gap-3 md:grid-cols-4">{cards.map(([l, v]) => <div key={l} className={box}><p className="text-2xl font-black tabular-nums">{v.toLocaleString('pt-BR')}</p><p className="text-xs text-neutral-500">{l}</p></div>)}</div>
}

function Places({ d }: { d: Overview }) {
  const qc = useQueryClient()
  const [status, setStatus] = useState(''); const [city, setCity] = useState(''); const cities = useBtCities(d.perms.includes('team')).data?.data.cities ?? []; const [q, setQ] = useState(''); const [page, setPage] = useState(1); const [open, setOpen] = useState<number | null>(null)
  const r = useQuery({ queryKey: ['bt-admin-places', status, city, q, page], queryFn: () => api<{ data: Row[]; meta: { total: number; last: number } }>(`${A}/estabelecimentos?status=${status}&municipality_id=${city}&q=${encodeURIComponent(q)}&page=${page}`), placeholderData: keepPreviousData })
  const canEdit = d.perms.includes('places')
  const done = () => { void qc.invalidateQueries({ queryKey: ['bt-admin-places'] }); void qc.invalidateQueries({ queryKey: ['bt-admin'], exact: true }); void qc.invalidateQueries({ queryKey: ['bt-admin-place'] }) }
  const dec = useMutation({ mutationFn: (v: { id: number; decision: string; note?: string }) => api(`${A}/estabelecimentos/${v.id}/decidir`, { method: 'POST', body: { decision: v.decision, note: v.note ?? null } }), onSuccess: done })
  return (
    <div className={box}>
      <div className="mb-3 flex flex-wrap gap-2">
        <input value={q} onChange={(e) => { setQ(e.target.value); setPage(1) }} placeholder="Buscar por nome ou bairro" aria-label="Buscar por nome ou bairro" className={`${input} max-w-xs`} />
        <select value={status} onChange={(e) => { setStatus(e.target.value); setPage(1) }} aria-label="Situação" className={`${input} w-auto`}><option value="">Todas as situações</option>{Object.entries(d.lists.status).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select>
        {cities.length > 0 && <select value={city} onChange={(e) => { setCity(e.target.value); setPage(1) }} aria-label="Cidade" className={`${input} w-auto`}><option value="">Todas as cidades</option>{cities.map((c) => <option key={c.id} value={c.municipality_id}>{c.full_name}</option>)}</select>}
      </div>
      {dec.error && <ErrorState error={dec.error} />}
      {r.isLoading ? <Loading /> : r.error ? <ErrorState error={r.error} /> : r.data!.data.length === 0 ? <p className="text-sm text-neutral-500">Nenhum estabelecimento.</p> : (
        <ul className="divide-y divide-black/5 dark:divide-white/10">
          {r.data!.data.map((p) => (
            <li key={p.id} className="py-3 text-sm">
              <div className="flex flex-wrap items-center gap-2">
                <div className="min-w-0 flex-1">
                  <p className="font-semibold">{p.name} <span className={`ml-1 rounded px-1.5 py-0.5 text-[11px] font-bold ${p.status === 'pending' ? 'bg-yellow-400 text-black' : 'bg-neutral-100 dark:bg-neutral-800'}`}>{p.status_label}</span></p>
                  <p className="text-xs text-neutral-500">{[p.category?.name, p.neighborhood, p.city && `${p.city}/${p.uf}`, p.owner && `conta de ${p.owner}`, p.plan && `plano ${p.plan}`, p.featured_until && `destaque até ${day(p.featured_until)}`].filter(Boolean).join(' · ')}</p>
                  {p.missing.length > 0 && <p className="text-xs text-red-700 dark:text-red-300">Falta: {p.missing.join(', ')}</p>}
                  {p.review_note && <p className="text-xs text-neutral-500">Motivo: {p.review_note}</p>}
                </div>
                {p.status === 'published' && <a href={`${SITE}/estabelecimento/${p.slug}`} target="_blank" rel="noopener" className={plain}><ExternalLink size={14} /> Página</a>}
                <button onClick={() => setOpen(open === p.id ? null : p.id)} aria-expanded={open === p.id} className={plain}>{open === p.id ? 'Fechar' : 'Abrir cadastro'}</button>
                {canEdit && ['pending', 'rejected', 'suspended'].includes(p.status) && <button disabled={dec.isPending} onClick={() => dec.mutate({ id: p.id, decision: 'approve' })} className={`${btn} bg-green-700 text-white`}><Check size={14} /> {p.status === 'suspended' ? 'Liberar' : 'Aprovar'}</button>}
                {canEdit && p.status === 'pending' && <ReasonButton label="Pedir ajuste" hint="O que precisa mudar? O lojista lê este texto." busy={dec.isPending} onSend={(note) => dec.mutate({ id: p.id, decision: 'reject', note })} />}
                {canEdit && ['published', 'paused'].includes(p.status) && <ReasonButton label="Suspender" hint="Motivo da suspensão. O lojista lê este texto." busy={dec.isPending} onSend={(note) => dec.mutate({ id: p.id, decision: 'suspend', note })} />}
              </div>
              {open === p.id && <div className="mt-3 space-y-3 rounded-lg bg-neutral-50 p-3 dark:bg-neutral-950">{canEdit && <PlaceDetail id={p.id} />}{d.perms.includes('sponsors') && <PlanForm p={p} onDone={done} />}</div>}
            </li>
          ))}
        </ul>
      )}
      {r.data && r.data.meta.last > 1 && <div className="mt-3 flex items-center gap-2 text-sm"><button disabled={page <= 1} onClick={() => setPage(page - 1)} className={plain}>Anterior</button> {page} de {r.data.meta.last} <button disabled={page >= r.data.meta.last} onClick={() => setPage(page + 1)} className={plain}>Próxima</button></div>}
    </div>
  )
}

function PlaceDetail({ id }: { id: number }) {
  const qc = useQueryClient()
  const r = useQuery({ queryKey: ['bt-admin-place', id], queryFn: () => api<{ data: Detail & { owner: { name: string; email: string } } }>(`${A}/estabelecimentos/${id}`) })
  const hide = useMutation({ mutationFn: (v: { id: number; on: boolean }) => api(`${A}/fotos/${v.id}/ocultar`, { method: 'POST', body: { on: v.on } }), onSuccess: () => qc.invalidateQueries({ queryKey: ['bt-admin-place', id] }) })
  if (r.isLoading) return <Loading />
  if (r.error) return <ErrorState error={r.error} />
  const p = r.data!.data
  const rows: [string, string | null][] = [['Conta', p.owner.email], ['Responsável', p.responsible_name], ['Razão social', p.legal_name], ['E-mail', p.email], ['Telefone', p.phone], ['WhatsApp', p.whatsapp], ['Endereço', [p.address, p.neighborhood, p.zip].filter(Boolean).join(', ')], ['Instagram', p.instagram && `@${p.instagram}`], ['Facebook', p.facebook], ['Google', p.google_url], ['Descrição', p.about]]
  return (
    <div className="space-y-3">
      <dl className="grid gap-x-4 gap-y-1 text-sm sm:grid-cols-2">{rows.filter(([, v]) => v).map(([k, v]) => <div key={k} className="min-w-0 break-words"><dt className="inline font-semibold">{k}: </dt><dd className="inline whitespace-pre-line">{v}</dd></div>)}</dl>
      <div className="flex flex-wrap gap-2 text-xs">
        <a className={plain} target="_blank" rel="noopener" href={`https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(p.lat != null ? `${p.lat},${p.lng}` : `${p.address}, ${p.neighborhood}, ${p.city}`)}`}><ExternalLink size={14} /> Conferir no mapa</a>
        <a className={plain} target="_blank" rel="noopener" href={`${SITE}/painel/${id}`}><Pencil size={14} /> Editar cadastro</a>
      </div>
      {p.menu.length > 0 && <p className="text-xs text-neutral-500">Cardápio ({p.menu.length}): {p.menu.slice(0, 12).map((m) => `${m.name}${m.price_cents != null ? ` ${brl(m.price_cents)}` : ''}`).join(' · ')}{p.menu.length > 12 && '…'}</p>}
      <div className="flex flex-wrap gap-2">
        {p.cover && <figure className="w-28 text-xs"><img src={p.cover} alt="Foto de capa" className="h-20 w-28 rounded object-cover" /><figcaption>Capa</figcaption></figure>}
        {p.photos.map((f) => (
          <figure key={f.id} className="w-28 text-xs">
            <img src={f.thumb} alt={f.caption ?? 'Foto do estabelecimento'} loading="lazy" className={`h-20 w-28 rounded object-cover ${f.hidden ? 'opacity-30' : ''}`} />
            <button disabled={hide.isPending} onClick={() => hide.mutate({ id: f.id, on: !f.hidden })} className="mt-1 inline-flex items-center gap-1 underline">{f.hidden ? <><Eye size={12} /> Mostrar</> : <><EyeOff size={12} /> Tirar do ar</>}</button>
          </figure>
        ))}
      </div>
    </div>
  )
}

function PlanForm({ p, onDone }: { p: Row; onDone: () => void }) {
  const plans = useQuery({ queryKey: ['bt-admin-plans'], queryFn: () => api<{ data: Plan[] }>(`${A}/planos`) }).data?.data ?? []
  const [plan, setPlan] = useState(String(p.plan_id ?? '')); const [until, setUntil] = useState(p.featured_until ?? '')
  const save = useMutation({ mutationFn: () => api(`${A}/estabelecimentos/${p.id}/plano`, { method: 'POST', body: { plan_id: plan ? Number(plan) : null, featured_until: until || null } }), onSuccess: onDone })
  return (
    <form onSubmit={(e) => { e.preventDefault(); save.mutate() }} className="flex flex-wrap items-end gap-2 border-t border-black/5 pt-3 dark:border-white/10">
      <Field label="Plano"><select value={plan} onChange={(e) => setPlan(e.target.value)} className={input}><option value="">Sem plano</option>{plans.map((x) => <option key={x.id} value={x.id}>{x.name}</option>)}</select></Field>
      <Field label="Destaque patrocinado até"><input type="date" value={until} onChange={(e) => setUntil(e.target.value)} className={input} /></Field>
      <button disabled={save.isPending} className={primary}>Salvar plano</button>
      <p className="w-full text-xs text-neutral-500">Ligue só depois de receber: nada é cobrado por aqui. No site, o destaque aparece com o selo Patrocinado.</p>
      {save.error && <ErrorState error={save.error} />}{save.isSuccess && <p role="status" className="text-xs text-green-700">Salvo.</p>}
    </form>
  )
}

function Categories({ icons }: { icons: string[] }) {
  const qc = useQueryClient()
  const r = useQuery({ queryKey: ['bt-admin-cats'], queryFn: () => api<{ data: Category[] }>(`${A}/categorias`) })
  const blank = { id: 0, name: '', icon: icons[0] ?? 'beer', position: '', active: true }
  const [f, setF] = useState<typeof blank>(blank)
  const save = useMutation({
    mutationFn: (v: typeof blank) => api(v.id ? `${A}/categorias/${v.id}` : `${A}/categorias`, { method: v.id ? 'PUT' : 'POST', body: { name: v.name, icon: v.icon, active: v.active, ...(v.position !== '' ? { position: Number(v.position) } : {}) } }),
    onSuccess: () => { setF(blank); void qc.invalidateQueries({ queryKey: ['bt-admin-cats'] }) },
  })
  return (
    <section className={box}>
      <h2 className="mb-2 font-bold">Categorias</h2>
      {r.isLoading ? <Loading /> : r.error ? <ErrorState error={r.error} /> : (
        <ul className="divide-y divide-black/5 dark:divide-white/10">{r.data!.data.map((c) => (
          <li key={c.id} className="flex items-center gap-2 py-2 text-sm"><span className={`flex-1 ${c.active ? '' : 'text-neutral-400 line-through'}`}>{c.name}</span><span className="text-xs text-neutral-500">{c.places_count} cadastros</span>
            <button onClick={() => setF({ id: c.id, name: c.name, icon: c.icon, position: String(c.position), active: c.active })} className={plain}><Pencil size={14} /> Editar</button></li>
        ))}</ul>
      )}
      <form onSubmit={(e) => { e.preventDefault(); save.mutate(f) }} className="mt-3 flex flex-wrap items-end gap-2">
        <Field label={f.id ? 'Editar categoria' : 'Nova categoria'}><input required minLength={2} maxLength={60} value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} className={input} /></Field>
        <Field label="Ícone"><select value={f.icon} onChange={(e) => setF({ ...f, icon: e.target.value })} className={input}>{icons.map((i) => <option key={i}>{i}</option>)}</select></Field>
        <Field label="Ordem" className="w-20"><input type="number" min={0} max={999} value={f.position} onChange={(e) => setF({ ...f, position: e.target.value })} className={input} /></Field>
        <label className="flex items-center gap-1 pb-2 text-sm"><input type="checkbox" checked={f.active} onChange={(e) => setF({ ...f, active: e.target.checked })} /> Aparece no site</label>
        <button disabled={save.isPending} className={primary}>{f.id ? 'Salvar' : <><Plus size={14} /> Criar</>}</button>{f.id > 0 && <button type="button" onClick={() => setF(blank)} className={plain}><X size={14} /> Cancelar</button>}
      </form>
      {save.error && <ErrorState error={save.error} />}
    </section>
  )
}

function Neighborhoods() {
  const qc = useQueryClient()
  const cities = useBtCities().data?.data.cities ?? []
  const [city, setCity] = useState<number | null>(null); const [name, setName] = useState(''); const [region, setRegion] = useState(''); const [edit, setEdit] = useState<number | null>(null)
  const r = useQuery({ queryKey: ['bt-admin-hoods', city], enabled: !!city, queryFn: () => api<{ data: { regions: { id: number; name: string }[]; neighborhoods: { id: number; name: string; administrative_region_id: number | null }[]; loose: { name: string; places: number }[] } }>(`${A}/bairros?municipality_id=${city}`) })
  const done = () => { setName(''); setEdit(null); void qc.invalidateQueries({ queryKey: ['bt-admin-hoods'] }) }
  const save = useMutation({ mutationFn: (n: string) => api(edit ? `${A}/bairros/${edit}` : `${A}/bairros`, { method: edit ? 'PUT' : 'POST', body: { municipality_id: city, name: n, administrative_region_id: region ? Number(region) : null } }), onSuccess: done })
  const del = useMutation({ mutationFn: (id: number) => api(`${A}/bairros/${id}`, { method: 'DELETE' }), onSuccess: done })
  const d = r.data?.data
  return (
    <section className={`${box} space-y-3`}>
      <div><h2 className="font-bold">Bairros e regiões</h2><p className="text-xs text-neutral-500">Os bairros desta lista viram sugestão no cadastro e filtro no site. Bairro novo entra sozinho quando a equipe aprova um cadastro. A lista vale para todo o ecossistema.</p></div>
      <select aria-label="Cidade" value={city ?? ''} onChange={(e) => setCity(e.target.value ? Number(e.target.value) : null)} className={`${input} max-w-md`}><option value="">Escolha a cidade</option>{cities.map((c) => <option key={c.id} value={c.municipality_id}>{c.full_name}/{c.uf}</option>)}</select>
      {r.isLoading && city && <Loading />}{(r.error || save.error || del.error) && <ErrorState error={r.error ?? save.error ?? del.error} />}
      {d && <>
        {d.loose.length > 0 && <div className="text-sm"><p className="font-semibold">Digitados pelos lojistas e fora da lista</p><ul className="mt-1 flex flex-wrap gap-2">{d.loose.map((l) => <li key={l.name}><button disabled={save.isPending} onClick={() => save.mutate(l.name)} className={plain}><Plus size={14} /> {l.name} ({l.places})</button></li>)}</ul></div>}
        <ul className="flex flex-wrap gap-2">{d.neighborhoods.map((n) => (
          <li key={n.id} className="inline-flex items-center gap-2 rounded-lg bg-neutral-100 px-2 py-1 text-xs dark:bg-neutral-800">{n.name}{n.administrative_region_id && <span className="text-neutral-500">{d.regions.find((x) => x.id === n.administrative_region_id)?.name}</span>}
            <button aria-label={`Editar ${n.name}`} onClick={() => { setEdit(n.id); setName(n.name); setRegion(String(n.administrative_region_id ?? '')) }}><Pencil size={13} /></button>
            <button aria-label={`Apagar ${n.name}`} onClick={() => window.confirm(`Tirar ${n.name} da lista de bairros?`) && del.mutate(n.id)}><Trash2 size={13} /></button></li>
        ))}{!d.neighborhoods.length && <li className="text-sm text-neutral-500">Nenhum bairro na lista desta cidade.</li>}</ul>
        <form onSubmit={(e) => { e.preventDefault(); save.mutate(name) }} className="flex flex-wrap items-end gap-2">
          <Field label={edit ? 'Editar bairro' : 'Novo bairro'}><input required minLength={2} maxLength={120} value={name} onChange={(e) => setName(e.target.value)} className={input} /></Field>
          {d.regions.length > 0 && <Field label="Região"><select value={region} onChange={(e) => setRegion(e.target.value)} className={input}><option value="">Sem região</option>{d.regions.map((x) => <option key={x.id} value={x.id}>{x.name}</option>)}</select></Field>}
          <button disabled={save.isPending} className={primary}>{edit ? 'Salvar' : 'Adicionar'}</button>{edit && <button type="button" onClick={() => { setEdit(null); setName('') }} className={plain}>Cancelar</button>}
        </form>
      </>}
    </section>
  )
}

function Sponsors({ d }: { d: Overview }) {
  const qc = useQueryClient()
  const r = useQuery({ queryKey: ['bt-admin-sponsors'], queryFn: () => api<{ data: Sponsor[] }>(`${A}/patrocinadores`) })
  const blank = { id: 0, name: '', tier: 'apoio', edition_id: '', url: '', notes: '', starts_on: '', ends_on: '', active: true, position: '0' }
  const [f, setF] = useState<typeof blank | null>(null); const [logo, setLogo] = useState<File | null>(null)
  const save = useMutation({
    mutationFn: async (v: typeof blank) => {
      const s = await api<{ data: Sponsor }>(v.id ? `${A}/patrocinadores/${v.id}` : `${A}/patrocinadores`, { method: v.id ? 'PUT' : 'POST', body: { name: v.name, tier: v.tier, edition_id: v.edition_id ? Number(v.edition_id) : null, url: v.url || null, notes: v.notes || null, starts_on: v.starts_on || null, ends_on: v.ends_on || null, active: v.active, position: Number(v.position) || 0 } })
      if (logo) { const form = new FormData(); form.set('photo', logo); await apiUpload(`${A}/patrocinadores/${s.data.id}/logo`, form) }
    },
    onSuccess: () => { setF(null); setLogo(null) }, onSettled: () => qc.invalidateQueries({ queryKey: ['bt-admin-sponsors'] }),
  })
  const submit = (e: FormEvent) => { e.preventDefault(); if (f) save.mutate(f) }
  return (
    <section className={box}>
      <div className="mb-2 flex items-center justify-between"><h2 className="font-bold">Patrocinadores</h2><button onClick={() => { setF(blank); setLogo(null) }} className={primary}><Plus size={14} /> Novo</button></div>
      {r.isLoading ? <Loading /> : r.error ? <ErrorState error={r.error} /> : r.data!.data.length === 0 ? <p className="text-sm text-neutral-500">Nenhum patrocinador.</p> : (
        <ul className="divide-y divide-black/5 dark:divide-white/10">{r.data!.data.map((s) => (
          <li key={s.id} className="flex items-center gap-3 py-2 text-sm">{s.logo ? <img src={s.logo} alt="" className="h-10 w-16 rounded bg-white object-contain" /> : <span className="grid h-10 w-16 place-items-center rounded bg-neutral-100 text-[10px] text-neutral-500">sem logo</span>}
            <div className="min-w-0 flex-1"><p className="font-semibold">{s.name}{!s.active && ' (desligado)'}</p><p className="text-xs text-neutral-500">{s.tier_label} · {s.edition ?? 'Portal inteiro'}{(s.starts_on || s.ends_on) && ` · ${day(s.starts_on)} a ${day(s.ends_on)}`}</p></div>
            <button onClick={() => { setLogo(null); setF({ id: s.id, name: s.name, tier: s.tier, edition_id: String(s.edition_id ?? ''), url: s.url ?? '', notes: s.notes ?? '', starts_on: s.starts_on ?? '', ends_on: s.ends_on ?? '', active: s.active, position: String(s.position) }) }} className={plain}><Pencil size={14} /> Editar</button></li>
        ))}</ul>
      )}
      {f && <form onSubmit={submit} className="mt-3 grid gap-3 rounded-lg bg-neutral-50 p-3 sm:grid-cols-2 dark:bg-neutral-950">
        <Field label="Nome"><input required maxLength={100} value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} className={input} /></Field>
        <Field label="Cota"><select value={f.tier} onChange={(e) => setF({ ...f, tier: e.target.value })} className={input}>{Object.entries(d.lists.tiers).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></Field>
        <Field label="Onde aparece"><select value={f.edition_id} onChange={(e) => setF({ ...f, edition_id: e.target.value })} className={input}><option value="">Portal inteiro</option>{d.editions.map((x) => <option key={x.id} value={x.id}>{x.name}</option>)}</select></Field>
        <Field label="Site (https)"><input type="url" value={f.url} onChange={(e) => setF({ ...f, url: e.target.value })} placeholder="https://" className={input} /></Field>
        <Field label="Começa em"><input type="date" value={f.starts_on} onChange={(e) => setF({ ...f, starts_on: e.target.value })} className={input} /></Field>
        <Field label="Termina em"><input type="date" value={f.ends_on} onChange={(e) => setF({ ...f, ends_on: e.target.value })} className={input} /></Field>
        <Field label="Logo"><input type="file" accept="image/*" onChange={(e) => setLogo(e.target.files?.[0] ?? null)} className="text-sm" /></Field>
        <Field label="Anotações internas"><input maxLength={600} value={f.notes} onChange={(e) => setF({ ...f, notes: e.target.value })} className={input} /></Field>
        <div className="flex items-center gap-3 sm:col-span-2"><label className="flex items-center gap-1 text-sm"><input type="checkbox" checked={f.active} onChange={(e) => setF({ ...f, active: e.target.checked })} /> Ligado</label><button disabled={save.isPending} className={primary}>Salvar</button><button type="button" onClick={() => setF(null)} className={plain}>Cancelar</button></div>
        {save.error && <div className="sm:col-span-2"><ErrorState error={save.error} /></div>}
      </form>}
      <p className="mt-3 text-xs text-neutral-500">Banner pago com rodízio e relatório de cliques fica em Comercial e publicidade, no espaço Botecos: banner patrocinado.</p>
    </section>
  )
}

function Plans() {
  const qc = useQueryClient()
  const r = useQuery({ queryKey: ['bt-admin-plans'], queryFn: () => api<{ data: Plan[] }>(`${A}/planos`) })
  const blank = { id: 0, name: '', description: '', price: '', highlight: false, active: false }
  const [f, setF] = useState<typeof blank | null>(null)
  const price = f ? cents(f.price) : null
  const save = useMutation({ mutationFn: (v: typeof blank) => api(v.id ? `${A}/planos/${v.id}` : `${A}/planos`, { method: v.id ? 'PUT' : 'POST', body: { name: v.name, description: v.description || null, price_cents: price, highlight: v.highlight, active: v.active } }), onSuccess: () => { setF(null); void qc.invalidateQueries({ queryKey: ['bt-admin-plans'] }) } })
  return (
    <section className={box}>
      <div className="mb-2 flex items-center justify-between"><h2 className="font-bold">Planos</h2><button onClick={() => setF(blank)} className={primary}><Plus size={14} /> Novo</button></div>
      {r.isLoading ? <Loading /> : r.error ? <ErrorState error={r.error} /> : <ul className="divide-y divide-black/5 dark:divide-white/10">{r.data!.data.map((p) => (
        <li key={p.id} className="flex items-center gap-2 py-2 text-sm"><div className="flex-1"><b>{p.name}</b> · {p.price_cents == null ? 'sem preço definido' : p.price_cents === 0 ? 'grátis' : `${brl(p.price_cents)} por mês`}{!p.active && ' · não aparece para o lojista'}<p className="text-xs text-neutral-500">{p.description}</p></div>
          <button onClick={() => setF({ id: p.id, name: p.name, description: p.description ?? '', price: p.price_cents == null ? '' : (p.price_cents / 100).toFixed(2).replace('.', ','), highlight: p.highlight, active: p.active })} className={plain}><Pencil size={14} /> Editar</button></li>
      ))}</ul>}
      {f && <form onSubmit={(e) => { e.preventDefault(); if (price !== undefined) save.mutate(f) }} className="mt-3 grid gap-3 rounded-lg bg-neutral-50 p-3 sm:grid-cols-2 dark:bg-neutral-950">
        <Field label="Nome"><input required maxLength={60} value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} className={input} /></Field>
        <Field label="Preço por mês (R$)" hint={price === undefined ? 'Valor inválido. Exemplo: 49,90' : undefined}><input inputMode="decimal" value={f.price} onChange={(e) => setF({ ...f, price: e.target.value })} className={input} /></Field>
        <Field label="O que inclui" className="sm:col-span-2"><input maxLength={400} value={f.description} onChange={(e) => setF({ ...f, description: e.target.value })} className={input} /></Field>
        <div className="flex flex-wrap items-center gap-3 sm:col-span-2"><label className="flex items-center gap-1 text-sm"><input type="checkbox" checked={f.highlight} onChange={(e) => setF({ ...f, highlight: e.target.checked })} /> Inclui destaque</label><label className="flex items-center gap-1 text-sm"><input type="checkbox" checked={f.active} onChange={(e) => setF({ ...f, active: e.target.checked })} /> Mostrar aos lojistas</label><button disabled={save.isPending} className={primary}>Salvar</button><button type="button" onClick={() => setF(null)} className={plain}>Cancelar</button></div>
        {save.error && <div className="sm:col-span-2"><ErrorState error={save.error} /></div>}
      </form>}
    </section>
  )
}

function Reports({ d }: { d: Overview }) {
  const [edition, setEdition] = useState(String(d.editions[0]?.id ?? '')); const [days, setDays] = useState('30')
  const list = Object.entries(d.lists.reports).filter(([, [, perm]]) => d.perms.includes(perm))
  return (
    <section className={`${box} space-y-3`}>
      <div className="flex flex-wrap gap-3">
        <Field label="Período dos números"><select value={days} onChange={(e) => setDays(e.target.value)} className={input}><option value="7">7 dias</option><option value="30">30 dias</option><option value="90">90 dias</option><option value="365">1 ano</option></select></Field>
        {list.some(([, x]) => x[2]) && <Field label="Edição do concurso"><select value={edition} onChange={(e) => setEdition(e.target.value)} className={input}>{!d.editions.length && <option value="">Nenhuma edição</option>}{d.editions.map((e) => <option key={e.id} value={e.id}>{e.name}</option>)}</select></Field>}
      </div>
      <ul className="divide-y divide-black/5 dark:divide-white/10">{list.map(([k, [label, , needs]]) => (
        <li key={k} className="flex flex-wrap items-center justify-between gap-2 py-2 text-sm"><span>{label}</span>{needs && !edition ? <span className="text-xs text-neutral-500">crie uma edição primeiro</span> : <CsvButton name={k} path={`${A}/relatorios/${k}?days=${days}${needs ? `&edition_id=${edition}` : ''}`}><Download size={14} /> Planilha</CsvButton>}</li>
      ))}</ul>
      <p className="text-xs text-neutral-500">As fichas dos jurados são de uso interno.</p>
    </section>
  )
}

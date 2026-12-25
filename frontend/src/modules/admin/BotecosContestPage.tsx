import { useEffect, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Check, Download, ExternalLink, Pencil, Plus, ShieldAlert, ShieldCheck, Trash2, Trophy, X } from 'lucide-react'
import { api, apiUpload } from '@/services/api'
import { ErrorState, Loading, PageHeader } from '@/components/States'
import { ECOSYSTEM } from '@/ecosystem'
import { useTab } from '@/modules/admin/useTab'
import { useBtCities } from '@/modules/admin/BotecosRegion'
import { A, box, brl, btn, CsvButton, danger, day, Field, input, plain, primary, ReasonButton, score, Tabs, when } from '@/modules/admin/botecos'

interface Edition {
  id: number; slug: string; name: string; year: number; summary: string | null; rules: string | null; phase: string; status: string; city: string | null; municipality_ids: number[]; cover: string | null
  entries_from: string; entries_until: string; visits_from: string; visits_until: string; live_ranking: boolean; min_visits: number; weights: Record<string, number>; tiebreakers: string[]; categories: { id: number; name: string }[]
  entries: number; jurors: number; evaluations: number
}
interface Meta { perms: string[]; criteria: Record<string, string>; tiebreakers: Record<string, string> }
interface Entry { id: number; code: string; category: string | null; category_id: number; dish: string; dish_description: string | null; dish_price_cents: number | null; photo: string | null; place: { name: string; slug: string | null; neighborhood: string | null; city: string | null } }
interface EntryRow extends Entry { status: string; review_note: string | null; visits: number; done: number; created_at: string }
interface Juror { id: number; name: string; email: string | null; status: string; visits: number; done: number }
interface Visit { id: number; status: string; scheduled_for: string | null; juror: string; juror_id: number; entry_id: number; place: string; neighborhood: string | null; city: string | null; dish: string }
interface Sheet { id: number; juror: string; place: string; dish: string; visited_at: string; submitted_at: string; distance_m: number | null; score: number; scores: Record<string, number>; comment: string | null; voided_at: string | null; void_reason: string | null; hash: string; photos: string[] }
interface RankRow extends Entry { position: number; category_position: number; city_position: number; score: number; criteria: Record<string, number>; visits: number; tied: boolean; tiebreak: string | null }
interface Prize { id: number; title: string; kind: string; kind_label: string; description: string | null; conditions: string | null; place_position: number | null; per_city: boolean; category: string | null; sponsor: string | null; edition_category_id: number | null; sponsor_id: number | null; featured_days: number | null }
interface Award { id: number; code: string; title: string; place: string; dish: string; position: number | null; status: string; delivered_at: string | null; delivery_note: string | null; certificate: string }

const PHASE: Record<string, string> = { draft: 'Rascunho', soon: 'Publicada, inscrições em breve', entries: 'Inscrições abertas', waiting: 'Aguardando as visitas', visits: 'Visitas dos jurados', counting: 'Apuração', finished: 'Resultado publicado' }
const ENTRY: Record<string, string> = { pending: 'Em análise', approved: 'Aprovada', rejected: 'Recusada', withdrawn: 'Desistiu' }
type Aba = 'edicao' | 'inscricoes' | 'visitas' | 'notas' | 'premios'
const TABS: [Aba, string][] = [['edicao', 'Edição'], ['inscricoes', 'Inscrições'], ['visitas', 'Jurados e visitas'], ['notas', 'Notas e resultado'], ['premios', 'Prêmios']]

/** Concurso Comida de Boteco (ADR-100): edição, inscrições, jurados, visitas, notas, resultado e prêmios. */
export function BotecosContestPage() {
  const [tab, setTab] = useTab<Aba>('edicao', TABS.map((t) => t[0]))
  const [id, setId] = useState<number | null>(null); const [creating, setCreating] = useState(false)
  const r = useQuery({ queryKey: ['bt-ed'], queryFn: () => api<{ data: Edition[]; meta: Meta }>(`${A}/edicoes`) })
  if (r.isLoading) return <Loading />
  if (r.error) return <ErrorState error={r.error} />
  const list = r.data!.data; const e = list.find((x) => x.id === id) ?? list[0]
  // Coordenador municipal: só inscritos e visitas da própria cidade
  const full = r.data!.meta.perms.includes('contest')
  if (!full && !e) return <PageHeader title="Concurso Comida de Boteco" subtitle="Nenhuma edição criada ainda." />
  const tabs = full ? TABS : TABS.filter(([k]) => k === 'inscricoes' || k === 'visitas')
  const current = tabs.some(([k]) => k === tab) ? tab : 'visitas'
  const novo = full && (creating || !e)
  return (
    <div className="space-y-4">
      <PageHeader title="Concurso Comida de Boteco" subtitle={e && !novo ? `${e.name} · ${PHASE[e.phase] ?? e.phase}` : 'Crie a primeira edição para começar.'} action={e && !novo && e.status !== 'draft' ? <a href={`${ECOSYSTEM.botecos.url}/concurso/${e.slug}`} target="_blank" rel="noopener" className={plain}><ExternalLink size={14} /> Página</a> : undefined} />
      {list.length > 0 && <div className="flex flex-wrap items-center gap-2">
        <select aria-label="Edição" value={novo ? '' : e!.id} onChange={(x) => { setId(Number(x.target.value)); setCreating(false) }} className={`${input} max-w-sm`}>{novo && <option value="">Nova edição</option>}{list.map((x) => <option key={x.id} value={x.id}>{x.name} ({x.year})</option>)}</select>
        {full && <button onClick={() => { setCreating(true); setTab('edicao') }} className={plain}><Plus size={14} /> Nova edição</button>}
      </div>}
      {novo ? <EditionForm key="new" meta={r.data!.meta} onSaved={(n) => { setCreating(false); setId(n) }} /> : <>
        <Tabs tabs={tabs} tab={current} onTab={setTab} />
        {current === 'edicao' && <EditionForm key={e!.id} e={e} meta={r.data!.meta} onSaved={setId} />}
        {current === 'inscricoes' && <Entries e={e!} canDecide={full} />}
        {current === 'visitas' && <Visits e={e!} canInvite={full} />}
        {current === 'notas' && <Results e={e!} meta={r.data!.meta} />}
        {current === 'premios' && <Prizes e={e!} />}
      </>}
    </div>
  )
}

function EditionForm({ e, meta, onSaved }: { e?: Edition; meta: Meta; onSaved: (id: number) => void }) {
  const qc = useQueryClient()
  const [f, setF] = useState(() => ({
    name: e?.name ?? '', year: String(e?.year ?? new Date().getFullYear()), summary: e?.summary ?? '', rules: e?.rules ?? '', municipality_ids: e?.municipality_ids ?? [] as number[],
    entries_from: e?.entries_from ?? '', entries_until: e?.entries_until ?? '', visits_from: e?.visits_from ?? '', visits_until: e?.visits_until ?? '', live_ranking: e?.live_ranking ?? false, min_visits: String(e?.min_visits ?? 1),
    weights: e?.weights ?? Object.fromEntries(Object.keys(meta.criteria).map((k) => [k, 1])), tiebreakers: e?.tiebreakers ?? ['cardapio', 'atendimento', 'organizacao', 'estabelecimento'], categories: (e?.categories ?? [{ id: 0, name: 'Petisco' }]) as { id: number; name: string }[],
  }))
  const cities = useBtCities().data?.data.cities ?? []
  const inv = () => qc.invalidateQueries({ queryKey: ['bt-ed'] })
  const save = useMutation({
    mutationFn: () => api<{ data: Edition }>(e ? `${A}/edicoes/${e.id}` : `${A}/edicoes`, { method: e ? 'PUT' : 'POST', body: { ...f, year: Number(f.year), min_visits: Number(f.min_visits), summary: f.summary || null, rules: f.rules || null, categories: f.categories.filter((c) => c.name.trim()).map((c) => ({ id: c.id || null, name: c.name })) } }),
    onSuccess: async (d) => { await inv(); setF((x) => ({ ...x, categories: d.data.categories })); onSaved(d.data.id) },
  })
  const pub = useMutation({ mutationFn: (on: boolean) => api(`${A}/edicoes/${e!.id}/publicar`, { method: 'POST', body: { on } }), onSuccess: inv })
  const cover = useMutation({ mutationFn: (file: File) => { const form = new FormData(); form.set('photo', file); return apiUpload(`${A}/edicoes/${e!.id}/capa`, form) }, onSuccess: inv })
  const locked = e?.status === 'finished'
  const error = save.error ?? pub.error ?? cover.error
  const date = (k: 'entries_from' | 'entries_until' | 'visits_from' | 'visits_until', label: string) => <Field label={label}><input type="date" required value={f[k]} onChange={(x) => setF({ ...f, [k]: x.target.value })} className={input} /></Field>
  return (
    <form onSubmit={(x) => { x.preventDefault(); save.mutate() }} className={`${box} space-y-4`}>
      {locked && <p className="rounded-lg bg-neutral-100 p-3 text-sm dark:bg-neutral-800">O resultado já foi publicado. Para corrigir algo, reabra a edição na aba Notas e resultado.</p>}
      <fieldset disabled={locked} className="grid gap-3 sm:grid-cols-2">
        <Field label="Nome da edição"><input required maxLength={120} value={f.name} onChange={(x) => setF({ ...f, name: x.target.value })} placeholder="Comida de Boteco's da Quebrada" className={input} /></Field>
        <Field label="Ano"><input required type="number" min={2024} max={2100} value={f.year} onChange={(x) => setF({ ...f, year: x.target.value })} className={input} /></Field>
        <Field label="Resumo" hint="Aparece no topo da página do concurso." className="sm:col-span-2"><input maxLength={400} value={f.summary} onChange={(x) => setF({ ...f, summary: x.target.value })} className={input} /></Field>
        <div className="text-sm sm:col-span-2"><span className="mb-1 block font-semibold">Cidades participantes</span><div className="flex flex-wrap gap-x-5 gap-y-1">{cities.map((c) => <label key={c.id} className="flex items-center gap-1.5"><input type="checkbox" checked={f.municipality_ids.includes(c.municipality_id)} onChange={(x) => setF({ ...f, municipality_ids: x.target.checked ? [...f.municipality_ids, c.municipality_id] : f.municipality_ids.filter((y) => y !== c.municipality_id) })} />{c.full_name}</label>)}</div><p className="mt-1 text-xs text-neutral-500">Nenhuma marcada: a edição vale para todas as cidades ligadas. Critérios, pesos e desempate são os mesmos em todas.</p></div>
        {date('entries_from', 'Inscrições de')}{date('entries_until', 'até')}{date('visits_from', 'Visitas dos jurados de')}{date('visits_until', 'até')}
        <Field label="Regulamento" hint="Obrigatório para publicar. O lojista precisa aceitar este texto." className="sm:col-span-2"><textarea rows={10} maxLength={40000} value={f.rules} onChange={(x) => setF({ ...f, rules: x.target.value })} className={input} /></Field>
        <div className="space-y-2 text-sm"><p className="font-semibold">Categorias do concurso</p>
          {f.categories.map((c, i) => <div key={i} className="flex gap-2"><input aria-label={`Categoria ${i + 1}`} maxLength={80} value={c.name} onChange={(x) => setF({ ...f, categories: f.categories.map((y, j) => (j === i ? { ...y, name: x.target.value } : y)) })} className={input} />{f.categories.length > 1 && <button type="button" aria-label="Tirar categoria" onClick={() => setF({ ...f, categories: f.categories.filter((_, j) => j !== i) })} className={plain}><X size={14} /></button>}</div>)}
          <button type="button" onClick={() => setF({ ...f, categories: [...f.categories, { id: 0, name: '' }] })} className={plain}><Plus size={14} /> Categoria</button></div>
        <div className="space-y-2 text-sm"><p className="font-semibold">Peso de cada critério</p>
          <div className="grid grid-cols-2 gap-2">{Object.entries(meta.criteria).map(([k, l]) => <label key={k} className="flex items-center justify-between gap-2">{l}<input type="number" min={1} max={10} value={f.weights[k] ?? 1} onChange={(x) => setF({ ...f, weights: { ...f.weights, [k]: Number(x.target.value) } })} className={`${input} w-16`} /></label>)}</div>
          <p className="font-semibold">Ordem de desempate</p>
          <ol className="space-y-1">{f.tiebreakers.map((k, i) => <li key={k} className="flex items-center gap-2"><span className="flex-1">{i + 1}. {meta.tiebreakers[k]}</span>{i > 0 && <button type="button" aria-label="Subir" onClick={() => { const t = [...f.tiebreakers]; [t[i - 1], t[i]] = [t[i]!, t[i - 1]!]; setF({ ...f, tiebreakers: t }) }} className={plain}>↑</button>}<button type="button" aria-label="Tirar" onClick={() => setF({ ...f, tiebreakers: f.tiebreakers.filter((x) => x !== k) })} className={plain}><X size={14} /></button></li>)}</ol>
          {f.tiebreakers.length < Object.keys(meta.tiebreakers).length && <select aria-label="Adicionar desempate" value="" onChange={(x) => x.target.value && setF({ ...f, tiebreakers: [...f.tiebreakers, x.target.value] })} className={input}><option value="">Adicionar desempate…</option>{Object.entries(meta.tiebreakers).filter(([k]) => !f.tiebreakers.includes(k)).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select>}
        </div>
        <Field label="Mínimo de visitas para classificar"><input type="number" min={1} max={20} value={f.min_visits} onChange={(x) => setF({ ...f, min_visits: x.target.value })} className={input} /></Field>
        <label className="flex items-start gap-2 text-sm"><input type="checkbox" checked={f.live_ranking} onChange={(x) => setF({ ...f, live_ranking: x.target.checked })} className="mt-1" /><span><b>Mostrar classificação parcial</b><br /><span className="text-xs text-neutral-500">Desligado, o público só vê a classificação quando o resultado for publicado. Notas individuais e comentários nunca aparecem.</span></span></label>
      </fieldset>
      {error && <ErrorState error={error} />}
      <div className="flex flex-wrap items-center gap-2">
        {!locked && <button disabled={save.isPending} className={primary}>{e ? 'Salvar edição' : 'Criar edição'}</button>}
        {e?.status === 'draft' && <button type="button" disabled={pub.isPending} onClick={() => pub.mutate(true)} className={`${btn} bg-green-700 text-white`}>Publicar no site</button>}
        {e?.status === 'published' && e.entries === 0 && <button type="button" disabled={pub.isPending} onClick={() => pub.mutate(false)} className={plain}>Voltar a rascunho</button>}
        {e && <label className={`${plain} cursor-pointer`}>{cover.isPending ? 'Enviando…' : e.cover ? 'Trocar foto de capa' : 'Enviar foto de capa'}<input type="file" accept="image/*" className="sr-only" onChange={(x) => { const file = x.target.files?.[0]; if (file) cover.mutate(file); x.target.value = '' }} /></label>}
        {save.isSuccess && <span role="status" className="text-xs text-green-700">Salvo.</span>}
      </div>
    </form>
  )
}

function useDone(id: number) {
  const qc = useQueryClient()
  return () => { for (const k of ['bt-ed', `bt-ed-${id}`]) void qc.invalidateQueries({ queryKey: [k] }) }
}

function Entries({ e, canDecide }: { e: Edition; canDecide: boolean }) {
  const done = useDone(e.id)
  const r = useQuery({ queryKey: [`bt-ed-${e.id}`, 'entries'], queryFn: () => api<{ data: EntryRow[] }>(`${A}/edicoes/${e.id}/inscricoes`) })
  const dec = useMutation({ mutationFn: (v: { id: number; approve: boolean; note?: string }) => api(`${A}/inscricoes/${v.id}/decidir`, { method: 'POST', body: { approve: v.approve, note: v.note ?? null } }), onSuccess: done })
  if (r.isLoading) return <Loading />
  if (r.error) return <ErrorState error={r.error} />
  return (
    <div className={box}>
      {dec.error && <ErrorState error={dec.error} />}
      {r.data!.data.length === 0 ? <p className="text-sm text-neutral-500">Nenhuma inscrição ainda. Os lojistas se inscrevem pelo painel deles, no período definido na edição.</p> : <ul className="divide-y divide-black/5 dark:divide-white/10">{r.data!.data.map((x) => (
        <li key={x.id} className="flex flex-wrap items-center gap-3 py-3 text-sm">
          {x.photo ? <img src={x.photo} alt="" loading="lazy" className="h-16 w-20 rounded object-cover" /> : <span className="grid h-16 w-20 place-items-center rounded bg-neutral-100 text-xs text-neutral-500">sem foto</span>}
          <div className="min-w-0 flex-1"><p className="font-semibold">{x.dish} <span className={`ml-1 rounded px-1.5 py-0.5 text-[11px] font-bold ${x.status === 'pending' ? 'bg-yellow-400 text-black' : 'bg-neutral-100 dark:bg-neutral-800'}`}>{ENTRY[x.status]}</span></p>
            <p className="text-xs text-neutral-500">{[x.place.name, x.place.neighborhood, x.place.city, x.category, x.dish_price_cents != null && brl(x.dish_price_cents), `${x.done} de ${x.visits} visitas`].filter(Boolean).join(' · ')}</p>
            {x.dish_description && <p className="text-xs">{x.dish_description}</p>}{x.review_note && <p className="text-xs text-neutral-500">Motivo: {x.review_note}</p>}</div>
          {canDecide && e.status !== 'finished' && ['pending', 'rejected'].includes(x.status) && <button disabled={dec.isPending} onClick={() => dec.mutate({ id: x.id, approve: true })} className={`${btn} bg-green-700 text-white`}><Check size={14} /> Aprovar</button>}
          {canDecide && e.status !== 'finished' && ['pending', 'approved'].includes(x.status) && <ReasonButton label={x.status === 'approved' ? 'Tirar do concurso' : 'Recusar'} hint="Motivo. O lojista lê este texto." busy={dec.isPending} onSend={(note) => dec.mutate({ id: x.id, approve: false, note })} />}
        </li>
      ))}</ul>}
    </div>
  )
}

function Visits({ e, canInvite }: { e: Edition; canInvite: boolean }) {
  const done = useDone(e.id); const k = `bt-ed-${e.id}`; const open = e.status !== 'finished'
  const jurors = useQuery({ queryKey: [k, 'jurors'], queryFn: () => api<{ data: Juror[] }>(`${A}/edicoes/${e.id}/jurados`) })
  const visits = useQuery({ queryKey: [k, 'visits'], queryFn: () => api<{ data: Visit[] }>(`${A}/edicoes/${e.id}/visitas`) })
  const entries = useQuery({ queryKey: [k, 'entries'], queryFn: () => api<{ data: EntryRow[] }>(`${A}/edicoes/${e.id}/inscricoes`) })
  const [f, setF] = useState({ name: '', email: '' }); const [per, setPer] = useState(String(Math.max(2, e.min_visits))); const [one, setOne] = useState({ entry: '', juror: '', date: '' })
  const act = useMutation({ mutationFn: (v: { path: string; method: string; body?: unknown }) => api<{ data?: { created?: number } }>(v.path, { method: v.method, ...(v.body !== undefined ? { body: v.body } : {}) }), onSuccess: done })
  if (jurors.isLoading || visits.isLoading) return <Loading />
  if (jurors.error || visits.error) return <ErrorState error={jurors.error ?? visits.error} />
  const js = jurors.data!.data; const vs = visits.data!.data; const approved = entries.data?.data.filter((x) => x.status === 'approved') ?? []
  return (
    <div className="space-y-4">
      {act.error && <ErrorState error={act.error} />}{act.data?.data?.created !== undefined && <p role="status" className="text-sm">{act.data.data.created} visita(s) criada(s).</p>}
      <section className={box}>
        <h2 className="font-bold">Jurados</h2><p className="mb-2 text-xs text-neutral-500">O jurado entra em {ECOSYSTEM.botecos.url.replace('https://', '')}/jurado com a conta Google deste e-mail e aceita o convite. O sistema não envia e-mail: avise a pessoa.</p>
        <ul className="divide-y divide-black/5 dark:divide-white/10">{js.map((j) => (
          <li key={j.id} className="flex flex-wrap items-center gap-2 py-2 text-sm"><div className="flex-1"><b>{j.name}</b>{j.email && ` · ${j.email}`}<p className="text-xs text-neutral-500">{j.status === 'active' ? 'Convite aceito' : 'Aguardando aceitar o convite'} · {j.done} de {j.visits} visitas feitas</p></div>
            {open && canInvite && <button disabled={act.isPending} onClick={() => window.confirm(`Tirar ${j.name} do júri? As visitas que faltam são liberadas e as fichas já enviadas continuam valendo.`) && act.mutate({ path: `${A}/edicoes/${e.id}/jurados/${j.id}`, method: 'DELETE' })} className={danger}>Tirar</button>}</li>
        ))}{!js.length && <li className="py-2 text-sm text-neutral-500">Nenhum jurado convidado.</li>}</ul>
        {open && canInvite && <form onSubmit={(x) => { x.preventDefault(); act.mutate({ path: `${A}/edicoes/${e.id}/jurados`, method: 'POST', body: f }, { onSuccess: () => setF({ name: '', email: '' }) }) }} className="mt-2 flex flex-wrap items-end gap-2">
          <Field label="Nome"><input required maxLength={80} value={f.name} onChange={(x) => setF({ ...f, name: x.target.value })} className={input} /></Field><Field label="E-mail da conta Google"><input required type="email" value={f.email} onChange={(x) => setF({ ...f, email: x.target.value })} className={input} /></Field><button disabled={act.isPending} className={primary}><Plus size={14} /> Convidar</button></form>}
      </section>
      <section className={box}>
        <h2 className="font-bold">Visitas</h2><p className="mb-2 text-xs text-neutral-500">{vs.filter((v) => v.status === 'done').length} de {vs.length} feitas. Período: {day(e.visits_from)} a {day(e.visits_until)}. Jurado nunca recebe o próprio estabelecimento.</p>
        {open && <div className="mb-3 flex flex-wrap items-end gap-2 rounded-lg bg-neutral-50 p-3 dark:bg-neutral-950">
          <Field label="Jurados por participante"><input type="number" min={1} max={20} value={per} onChange={(x) => setPer(x.target.value)} className={input} /></Field>
          <button disabled={act.isPending} onClick={() => act.mutate({ path: `${A}/edicoes/${e.id}/visitas/distribuir`, method: 'POST', body: { per_entry: Number(per) } })} className={primary}>Distribuir automaticamente</button>
          <span className="w-full text-xs text-neutral-500">ou marque uma visita:</span>
          <select aria-label="Participante" value={one.entry} onChange={(x) => setOne({ ...one, entry: x.target.value })} className={`${input} w-auto max-w-56`}><option value="">Participante</option>{approved.map((x) => <option key={x.id} value={x.id}>{x.place.name}{x.place.city ? ` (${x.place.city})` : ''}</option>)}</select>
          <select aria-label="Jurado" value={one.juror} onChange={(x) => setOne({ ...one, juror: x.target.value })} className={`${input} w-auto max-w-56`}><option value="">Jurado</option>{js.map((j) => <option key={j.id} value={j.id}>{j.name}</option>)}</select>
          <input aria-label="Data" type="date" min={e.visits_from} max={e.visits_until} value={one.date} onChange={(x) => setOne({ ...one, date: x.target.value })} className={`${input} w-auto`} />
          <button disabled={act.isPending || !one.entry || !one.juror} onClick={() => act.mutate({ path: `${A}/edicoes/${e.id}/visitas`, method: 'POST', body: { entry_ids: [Number(one.entry)], juror_ids: [Number(one.juror)], scheduled_for: one.date || null } })} className={plain}>Marcar</button>
        </div>}
        <ul className="divide-y divide-black/5 dark:divide-white/10">{vs.map((v) => (
          <li key={v.id} className="flex flex-wrap items-center gap-2 py-2 text-sm"><div className="min-w-0 flex-1"><b>{v.place}</b> · {v.juror}<p className="text-xs text-neutral-500">{[v.neighborhood, v.city, v.dish].filter(Boolean).join(' · ')}</p></div>
            {v.status === 'done' ? <span className="inline-flex items-center gap-1 text-xs font-bold text-green-700"><Check size={14} /> Ficha enviada</span> : open ? <><input type="date" aria-label={`Data da visita de ${v.juror} em ${v.place}`} min={e.visits_from} max={e.visits_until} defaultValue={v.scheduled_for ?? ''} onBlur={(x) => (x.target.value || null) !== v.scheduled_for && act.mutate({ path: `${A}/visitas/${v.id}`, method: 'PATCH', body: { scheduled_for: x.target.value || null } })} className={`${input} w-auto`} />
              <button aria-label="Apagar visita" disabled={act.isPending} onClick={() => act.mutate({ path: `${A}/visitas/${v.id}`, method: 'DELETE' })} className={plain}><Trash2 size={14} /></button></> : <span className="text-xs text-neutral-500">Não feita</span>}</li>
        ))}{!vs.length && <li className="py-2 text-sm text-neutral-500">Nenhuma visita marcada.</li>}</ul>
      </section>
    </div>
  )
}

function Results({ e, meta }: { e: Edition; meta: Meta }) {
  const done = useDone(e.id); const k = `bt-ed-${e.id}`
  const rank = useQuery({ queryKey: [k, 'rank'], queryFn: () => api<{ data: { rows: RankRow[]; waiting: Entry[]; visits: { done: number; assigned: number }; phase: string; broken: number[] } }>(`${A}/edicoes/${e.id}/classificacao`) })
  const [show, setShow] = useState(false)
  const sheets = useQuery({ queryKey: [k, 'sheets'], enabled: show, queryFn: () => api<{ data: Sheet[]; meta: { criteria: Record<string, { label: string; items: Record<string, string> }> } }>(`${A}/edicoes/${e.id}/avaliacoes`) })
  const act = useMutation({ mutationFn: (v: { path: string; body?: unknown }) => api(v.path, { method: 'POST', body: v.body ?? {} }), onSuccess: done })
  const [confirm, setConfirm] = useState(false)
  if (rank.isLoading) return <Loading />
  if (rank.error) return <ErrorState error={rank.error} />
  const d = rank.data!.data
  return (
    <div className="space-y-4">
      {act.error && <ErrorState error={act.error} />}
      <section className={box}>
        <div className="flex flex-wrap items-center gap-2"><h2 className="flex-1 font-bold">Classificação {e.status === 'finished' ? 'final' : 'calculada até agora'}</h2>
          <CsvButton name="classificacao" path={`${A}/relatorios/classificacao?edition_id=${e.id}`}><Download size={14} /> Planilha</CsvButton></div>
        <p className="mt-1 text-xs text-neutral-500">{d.visits.done} fichas enviadas, {d.visits.assigned} visitas faltando. Só esta tela mostra as médias por critério.</p>
        <p className={`mt-2 flex items-center gap-1 text-sm font-semibold ${d.broken.length ? 'text-red-700' : 'text-green-700'}`}>{d.broken.length ? <><ShieldAlert size={16} /> Ficha alterada fora do sistema: nº {d.broken.join(', ')}. O resultado fica travado.</> : <><ShieldCheck size={16} /> Fichas íntegras: nenhuma nota foi alterada depois do envio.</>}</p>
        <div className="mt-3 overflow-x-auto"><table className="w-full min-w-[640px] text-sm"><thead><tr className="text-left text-xs text-neutral-500"><th className="py-1">#</th><th>Participante</th><th>Município</th><th>Categoria</th><th className="text-right">Média</th>{Object.entries(meta.criteria).map(([c, l]) => <th key={c} className="text-right">{l}</th>)}<th className="text-right">Visitas</th></tr></thead>
          <tbody>{d.rows.map((x) => <tr key={x.id} className="border-t border-black/5 dark:border-white/10"><td className="py-2 font-black">{x.position}º</td><td><b>{x.place.name}</b><br /><span className="text-xs text-neutral-500">{x.dish}{x.tiebreak ? ` · desempate: ${x.tiebreak.toLowerCase()}` : x.tied ? ' · empate' : ''}</span></td><td className="text-xs">{x.place.city} ({x.city_position}º)</td><td className="text-xs">{x.category} ({x.category_position}º)</td><td className="text-right text-base font-black tabular-nums">{score(x.score)}</td>{Object.keys(meta.criteria).map((c) => <td key={c} className="text-right tabular-nums">{score(x.criteria[c])}</td>)}<td className="text-right">{x.visits}</td></tr>)}</tbody></table></div>
        {!d.rows.length && <p className="text-sm text-neutral-500">Ninguém tem o mínimo de {e.min_visits} visita(s) ainda.</p>}
        {d.waiting.length > 0 && <p className="mt-2 text-xs text-neutral-500">Sem visitas suficientes: {d.waiting.map((x) => x.place.name).join(', ')}.</p>}
        <div className="mt-3 flex flex-wrap items-center gap-2">
          {e.status === 'published' && (d.phase !== 'counting' ? <p className="text-xs text-neutral-500">O resultado pode ser publicado depois de {day(e.visits_until)}, quando termina o período de visitas.</p>
            : confirm ? <><span className="text-sm">Publicar as posições e entregar os prêmios por colocação?</span><button disabled={act.isPending} onClick={() => { setConfirm(false); act.mutate({ path: `${A}/edicoes/${e.id}/resultado` }) }} className={`${btn} bg-green-700 text-white`}>Sim, publicar</button><button onClick={() => setConfirm(false)} className={plain}>Ainda não</button></>
              : <button disabled={!d.rows.length || d.broken.length > 0} onClick={() => setConfirm(true)} className={`${btn} bg-green-700 text-white`}><Trophy size={14} /> Publicar resultado</button>)}
          {e.status === 'finished' && <ReasonButton label="Reabrir edição" hint="Motivo da reabertura (fica no histórico)" busy={act.isPending} onSend={(reason) => act.mutate({ path: `${A}/edicoes/${e.id}/reabrir`, body: { reason } })} />}
        </div>
      </section>
      <section className={box}>
        <div className="flex items-center gap-2"><h2 className="flex-1 font-bold">Fichas dos jurados</h2>{!show && <button onClick={() => setShow(true)} className={plain}>Abrir fichas</button>}</div>
        <p className="text-xs text-neutral-500">Uso interno: notas individuais e comentários não aparecem no site nem no painel do lojista. Cada consulta fica registrada na auditoria.</p>
        {sheets.isLoading && <Loading />}{sheets.error && <ErrorState error={sheets.error} />}
        {sheets.data && <ul className="mt-2 divide-y divide-black/5 dark:divide-white/10">{sheets.data.data.map((s) => (
          <li key={s.id} className={`py-3 text-sm ${s.voided_at ? 'opacity-60' : ''}`}>
            <details><summary className="cursor-pointer"><b>{score(s.score)}</b> · {s.place} · {s.juror} · visita em {when(s.visited_at)}{s.voided_at && ' · ANULADA'}</summary>
              <div className="mt-2 space-y-2 pl-4">
                <div className="grid gap-2 sm:grid-cols-2">{Object.values(sheets.data.meta.criteria).map((c) => <div key={c.label}><p className="font-semibold">{c.label}</p>{Object.entries(c.items).map(([i, l]) => <p key={i} className="flex justify-between text-xs"><span>{l}</span><span className="tabular-nums">{((s.scores[i] ?? 0) / 10).toLocaleString('pt-BR')}</span></p>)}</div>)}</div>
                {s.comment && <p className="whitespace-pre-line rounded bg-neutral-50 p-2 dark:bg-neutral-950">{s.comment}</p>}
                {s.photos.length > 0 && <div className="flex gap-2">{s.photos.map((p, i) => <a key={p} href={p} target="_blank" rel="noopener"><img src={p} alt={`Foto ${i + 1} da visita`} className="h-20 w-20 rounded object-cover" /></a>)}</div>}
                <p className="text-xs text-neutral-500">Enviada em {when(s.submitted_at)} · {s.distance_m == null ? 'sem localização' : `a ${s.distance_m.toLocaleString('pt-BR')} m do endereço`} · código {s.hash}</p>
                {s.void_reason && <p className="text-xs">Motivo da anulação: {s.void_reason}</p>}
                {!s.voided_at && e.status !== 'finished' && <ReasonButton label="Anular ficha" hint="Motivo da anulação. O jurado pode refazer a ficha." busy={act.isPending} onSend={(reason) => act.mutate({ path: `${A}/avaliacoes/${s.id}/anular`, body: { reason } })} />}
              </div></details>
          </li>
        ))}{!sheets.data.data.length && <li className="py-2 text-neutral-500">Nenhuma ficha enviada.</li>}</ul>}
      </section>
    </div>
  )
}

function Prizes({ e }: { e: Edition }) {
  const done = useDone(e.id)
  const kinds = useQuery({ queryKey: ['bt-admin'], queryFn: () => api<{ data: { lists: { prize_kinds: Record<string, string> } } }>(A) }).data?.data.lists.prize_kinds ?? {}
  const sponsors = useQuery({ queryKey: ['bt-admin-sponsors'], queryFn: () => api<{ data: { id: number; name: string }[] }>(`${A}/patrocinadores`) }).data?.data ?? []
  const entries = useQuery({ queryKey: [`bt-ed-${e.id}`, 'entries'], queryFn: () => api<{ data: EntryRow[] }>(`${A}/edicoes/${e.id}/inscricoes`) }).data?.data.filter((x) => x.status === 'approved') ?? []
  const r = useQuery({ queryKey: [`bt-ed-${e.id}`, 'prizes'], queryFn: () => api<{ data: { prizes: Prize[]; awards: Award[] } }>(`${A}/edicoes/${e.id}/premios`) })
  const blank = { id: 0, title: '', kind: 'trafego', description: '', conditions: '', edition_category_id: '', sponsor_id: '', place_position: '1', per_city: false, featured_days: '' }
  const [f, setF] = useState<typeof blank | null>(null)
  const act = useMutation({ mutationFn: (v: { path: string; method: string; body?: unknown }) => api(v.path, { method: v.method, ...(v.body !== undefined ? { body: v.body } : {}) }), onSuccess: done })
  useEffect(() => setF(null), [e.id])
  if (r.isLoading) return <Loading />
  if (r.error) return <ErrorState error={r.error} />
  const { prizes, awards } = r.data!.data; const open = e.status !== 'finished'; const n = (v: string) => (v ? Number(v) : null)
  return (
    <div className="space-y-4">
      {act.error && <ErrorState error={act.error} />}
      <section className={box}>
        <div className="mb-2 flex items-center justify-between"><h2 className="font-bold">Prêmios</h2>{open && <button onClick={() => setF(blank)} className={primary}><Plus size={14} /> Novo prêmio</button>}</div>
        <ul className="divide-y divide-black/5 dark:divide-white/10">{prizes.map((p) => (
          <li key={p.id} className="flex flex-wrap items-center gap-2 py-2 text-sm"><div className="min-w-0 flex-1"><b>{p.title}</b> <span className="text-xs text-neutral-500">({p.kind_label})</span><p className="text-xs text-neutral-500">{[p.place_position ? `${p.place_position}º lugar ${p.per_city ? 'de cada município' : p.category ? `em ${p.category}` : 'geral'}` : 'a organização escolhe quem recebe', p.sponsor && `patrocínio ${p.sponsor}`, p.featured_days && `${p.featured_days} dias de destaque no portal`].filter(Boolean).join(' · ')}</p>{p.conditions && <p className="text-xs">Condições: {p.conditions}</p>}</div>
            {open ? <><button onClick={() => setF({ id: p.id, title: p.title, kind: p.kind, description: p.description ?? '', conditions: p.conditions ?? '', edition_category_id: String(p.edition_category_id ?? ''), sponsor_id: String(p.sponsor_id ?? ''), place_position: String(p.place_position ?? ''), per_city: p.per_city, featured_days: String(p.featured_days ?? '') })} className={plain}><Pencil size={14} /> Editar</button><button aria-label={`Apagar ${p.title}`} onClick={() => window.confirm(`Apagar o prêmio ${p.title}?`) && act.mutate({ path: `${A}/edicoes/${e.id}/premios/${p.id}`, method: 'DELETE' })} className={plain}><Trash2 size={14} /></button></>
              : !p.place_position && <select aria-label={`Conceder ${p.title}`} value="" onChange={(x) => x.target.value && act.mutate({ path: `${A}/edicoes/${e.id}/premios/${p.id}/conceder`, method: 'POST', body: { entry_id: Number(x.target.value) } })} className={`${input} w-auto`}><option value="">Conceder para…</option>{entries.map((x) => <option key={x.id} value={x.id}>{x.place.name}</option>)}</select>}</li>
        ))}{!prizes.length && <li className="py-2 text-sm text-neutral-500">Nenhum prêmio cadastrado.</li>}</ul>
        {f && open && <form onSubmit={(x) => { x.preventDefault(); act.mutate({ path: `${A}/edicoes/${e.id}/premios${f.id ? `/${f.id}` : ''}`, method: f.id ? 'PUT' : 'POST', body: { title: f.title, kind: f.kind, description: f.description || null, conditions: f.conditions || null, edition_category_id: n(f.edition_category_id), sponsor_id: n(f.sponsor_id), place_position: n(f.place_position), per_city: f.per_city, featured_days: n(f.featured_days) } }, { onSuccess: () => setF(null) }) }} className="mt-3 grid gap-3 rounded-lg bg-neutral-50 p-3 sm:grid-cols-2 dark:bg-neutral-950">
          <Field label="Prêmio"><input required maxLength={120} value={f.title} onChange={(x) => setF({ ...f, title: x.target.value })} className={input} /></Field>
          <Field label="Tipo"><select value={f.kind} onChange={(x) => setF({ ...f, kind: x.target.value })} className={input}>{Object.entries(kinds).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></Field>
          <Field label="Colocação" hint="Vazio: a organização escolhe quem recebe."><input type="number" min={1} max={50} value={f.place_position} onChange={(x) => setF({ ...f, place_position: x.target.value })} className={input} /></Field>
          <Field label="Classificação" hint={f.per_city ? 'Cada município participante tem o seu premiado. Confira se o regulamento prevê.' : undefined}><select value={f.per_city ? 'city' : f.edition_category_id} onChange={(x) => setF({ ...f, per_city: x.target.value === 'city', edition_category_id: x.target.value === 'city' ? '' : x.target.value })} className={input}><option value="">Geral da região</option><option value="city">De cada município</option>{e.categories.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</select></Field>
          <Field label="Patrocinador"><select value={f.sponsor_id} onChange={(x) => setF({ ...f, sponsor_id: x.target.value })} className={input}><option value="">Sem patrocinador</option>{sponsors.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</select></Field>
          <Field label="Dias de destaque no portal"><input type="number" min={1} max={730} value={f.featured_days} onChange={(x) => setF({ ...f, featured_days: x.target.value })} className={input} /></Field>
          <Field label="Descrição"><textarea maxLength={800} rows={2} value={f.description} onChange={(x) => setF({ ...f, description: x.target.value })} className={input} /></Field>
          <Field label="Condições"><textarea maxLength={800} rows={2} value={f.conditions} onChange={(x) => setF({ ...f, conditions: x.target.value })} className={input} /></Field>
          <div className="flex gap-2 sm:col-span-2"><button disabled={act.isPending} className={primary}>Salvar prêmio</button><button type="button" onClick={() => setF(null)} className={plain}>Cancelar</button></div>
        </form>}
      </section>
      <section className={box}>
        <h2 className="mb-2 font-bold">Vencedores</h2>
        {!awards.length ? <p className="text-sm text-neutral-500">Aparecem aqui quando o resultado for publicado.</p> : <ul className="divide-y divide-black/5 dark:divide-white/10">{awards.map((a) => (
          <li key={a.id} className="flex flex-wrap items-center gap-2 py-2 text-sm"><div className="min-w-0 flex-1"><b>{a.place}</b> · {a.title}<p className="text-xs text-neutral-500">{a.dish} · {a.status === 'delivered' ? `entregue em ${when(a.delivered_at)}${a.delivery_note ? ` (${a.delivery_note})` : ''}` : 'a entregar'}</p></div>
            <a href={a.certificate} target="_blank" rel="noopener" className={plain}><ExternalLink size={14} /> Certificado</a>
            {a.status === 'delivered' ? <button onClick={() => act.mutate({ path: `${A}/vencedores/${a.id}/entrega`, method: 'POST', body: { on: false } })} className={plain}>Desfazer entrega</button> : <button onClick={() => { const note = window.prompt('Observação da entrega (opcional):'); if (note !== null) act.mutate({ path: `${A}/vencedores/${a.id}/entrega`, method: 'POST', body: { on: true, note: note || null } }) }} className={`${btn} bg-green-700 text-white`}><Check size={14} /> Marcar entregue</button>}</li>
        ))}</ul>}
      </section>
    </div>
  )
}

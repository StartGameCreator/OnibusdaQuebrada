import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Download, ExternalLink, Pencil, Plus } from 'lucide-react'
import { api } from '@/services/api'
import { ErrorState, Loading } from '@/components/States'
import { ECOSYSTEM } from '@/ecosystem'
import { A, box, CsvButton, danger, Field, input, plain, primary } from '@/modules/admin/botecos'

export interface BtCity { id: number; municipality_id: number; slug: string; name: string; full_name: string; uf: string; intro: string | null; active: boolean; position: number; places: number; url: string }
interface Coordinator { id: number; name: string; email: string; municipality_id: number | null; city: string | null }
interface Stat { places: number; pending: number; neighborhoods: number; participants: number; visits_done: number; visits_open: number; evaluations: number; page_views: number; views: number; whatsapp: number; maps: number }
interface Indicators { days: number; edition: { id: number; name: string } | null; cities: (Stat & { municipality_id: number; name: string; uf: string; active: boolean })[]; totals: Stat; top: { id: number; name: string; slug: string; neighborhood: string | null; city: string | null; views: number; whatsapp: number }[]; pages: { label: string; views: number }[] }

/** Cidades atendidas (só para quem cuida da região; os outros recebem lista vazia). */
export const useBtCities = (enabled = true) => useQuery({ queryKey: ['bt-admin-cities'], enabled, queryFn: () => api<{ data: { cities: BtCity[]; coordinators: Coordinator[] } }>(`${A}/cidades`) })

const COLS: [keyof Stat, string][] = [['places', 'Lugares'], ['neighborhoods', 'Bairros'], ['pending', 'Em análise'], ['participants', 'Participantes'], ['visits_done', 'Visitas de jurados'], ['evaluations', 'Avaliações'], ['views', 'Visualizações'], ['whatsapp', 'WhatsApp'], ['maps', 'Rotas']]
const n = (v: number) => v.toLocaleString('pt-BR')

/** Indicadores por município (ADR-101). O coordenador recebe só as cidades dele. */
export function RegionIndicators({ editions }: { editions: { id: number; name: string; status: string }[] }) {
  const [days, setDays] = useState('30'); const [edition, setEdition] = useState('')
  const q = `days=${days}${edition ? `&edition_id=${edition}` : ''}`
  const r = useQuery({ queryKey: ['bt-admin-region', q], queryFn: () => api<{ data: Indicators }>(`${A}/indicadores?${q}`) })
  const d = r.data?.data
  const cell = 'px-2 py-2 text-right tabular-nums'
  return (
    <section className={`${box} space-y-4`}>
      <div className="flex flex-wrap items-end gap-3">
        <h2 className="mr-auto font-bold">Por município</h2>
        <Field label="Período"><select value={days} onChange={(e) => setDays(e.target.value)} className={input}><option value="7">7 dias</option><option value="30">30 dias</option><option value="90">90 dias</option><option value="365">1 ano</option></select></Field>
        {editions.length > 1 && <Field label="Edição"><select value={edition} onChange={(e) => setEdition(e.target.value)} className={input}><option value="">Mais recente</option>{editions.map((e) => <option key={e.id} value={e.id}>{e.name}</option>)}</select></Field>}
        <CsvButton name="municipios" path={`${A}/relatorios/municipios?${q}`}><Download size={14} /> Planilha</CsvButton>
      </div>
      {r.isLoading ? <Loading /> : r.error ? <ErrorState error={r.error} /> : d && <>
        <div className="-mx-4 overflow-x-auto px-4"><table className="w-full min-w-[820px] text-sm">
          <thead><tr className="text-xs text-neutral-500"><th className="py-1 text-left">Município</th>{COLS.map(([k, l]) => <th key={k} className="px-2 text-right font-semibold">{l}</th>)}</tr></thead>
          <tbody>{d.cities.map((c) => <tr key={c.municipality_id} className="border-t border-black/5 dark:border-white/10"><th scope="row" className="py-2 text-left">{c.name}/{c.uf}{!c.active && <span className="ml-1 text-xs font-normal text-neutral-500">desligada</span>}</th>{COLS.map(([k]) => <td key={k} className={cell}>{n(c[k])}{k === 'visits_done' && c.visits_open > 0 && <span className="text-xs text-neutral-500"> de {n(c.visits_done + c.visits_open)}</span>}</td>)}</tr>)}</tbody>
          {d.cities.length > 1 && <tfoot><tr className="border-t-2 border-black/20 font-black dark:border-white/20"><th scope="row" className="py-2 text-left">Região</th>{COLS.map(([k]) => <td key={k} className={cell}>{n(d.totals[k])}</td>)}</tr></tfoot>}
        </table></div>
        <p className="text-xs text-neutral-500">Participantes, visitas e avaliações são {d.edition ? `da edição ${d.edition.name}` : 'do concurso (nenhuma edição publicada ainda)'}. Visualizações somam a página da cidade e as páginas dos estabelecimentos nos últimos {d.days} dias, uma vez por pessoa a cada 30 minutos.</p>
        {d.pages.length > 0 && <div><h3 className="text-sm font-bold">Páginas gerais do portal</h3><dl className="mt-1 flex flex-wrap gap-x-6 gap-y-1 text-sm">{d.pages.map((p) => <div key={p.label}><dt className="inline text-neutral-500">{p.label}: </dt><dd className="inline font-semibold tabular-nums">{n(p.views)}</dd></div>)}</dl></div>}
        <div><h3 className="text-sm font-bold">Mais acessados</h3>{d.top.length ? <ol className="mt-1 divide-y divide-black/5 text-sm dark:divide-white/10">{d.top.map((t, i) => <li key={t.id} className="flex items-center gap-3 py-2"><span className="w-5 text-right font-black tabular-nums">{i + 1}</span><a href={`${ECOSYSTEM.botecos.url}/estabelecimento/${t.slug}`} target="_blank" rel="noopener" className="min-w-0 flex-1 truncate font-semibold hover:underline">{t.name} <span className="font-normal text-neutral-500">{[t.neighborhood, t.city].filter(Boolean).join(', ')}</span></a><span className="shrink-0 text-xs text-neutral-500">{n(t.views)} visualizações, {n(t.whatsapp)} no WhatsApp</span></li>)}</ol> : <p className="text-sm text-neutral-500">Sem visitas no período.</p>}</div>
      </>}
    </section>
  )
}

/** Cidades atendidas e coordenadores municipais: só superadministrador e administrador do Botecos. */
export function RegionSettings() {
  const qc = useQueryClient()
  const r = useBtCities()
  const done = () => { for (const k of ['bt-admin-cities', 'bt-admin-region', 'bt-admin']) void qc.invalidateQueries({ queryKey: [k] }) }
  const blank = { id: 0, municipality_id: null as number | null, name: '', intro: '', active: true, position: '' }
  const [f, setF] = useState<typeof blank | null>(null)
  const [c, setC] = useState({ email: '', municipality_id: '' })
  const save = useMutation({ mutationFn: (v: typeof blank) => api(v.id ? `${A}/cidades/${v.id}` : `${A}/cidades`, { method: v.id ? 'PUT' : 'POST', body: { ...(v.id ? {} : { municipality_id: v.municipality_id }), name: v.name, intro: v.intro || null, active: v.active, ...(v.position !== '' ? { position: Number(v.position) } : {}) } }), onSuccess: () => { setF(null); done() } })
  const add = useMutation({ mutationFn: () => api(`${A}/coordenadores`, { method: 'POST', body: { email: c.email, municipality_id: Number(c.municipality_id) } }), onSuccess: () => { setC({ email: '', municipality_id: '' }); done() } })
  const del = useMutation({ mutationFn: (id: number) => api(`${A}/coordenadores/${id}`, { method: 'DELETE' }), onSuccess: done })
  if (r.isLoading) return <Loading />
  if (r.error) return <ErrorState error={r.error} />
  const { cities, coordinators } = r.data!.data
  return (
    <>
      <section className={box}>
        <div className="mb-2 flex items-start justify-between gap-3"><div><h2 className="font-bold">Cidades atendidas</h2><p className="text-xs text-neutral-500">Cada cidade ligada ganha página própria, entrada no início do site e pode cadastrar estabelecimentos.</p></div><button onClick={() => setF(blank)} className={primary}><Plus size={14} /> Nova cidade</button></div>
        <ul className="divide-y divide-black/5 dark:divide-white/10">{cities.map((x) => (
          <li key={x.id} className="flex flex-wrap items-center gap-2 py-2 text-sm"><div className="min-w-0 flex-1"><b>{x.full_name}/{x.uf}</b>{!x.active && ' (desligada)'}<p className="text-xs text-neutral-500">/{x.slug} · {x.places} {x.places === 1 ? 'publicado' : 'publicados'}</p></div>
            {x.active && <a href={x.url} target="_blank" rel="noopener" className={plain}><ExternalLink size={14} /> Página</a>}
            <button onClick={() => setF({ id: x.id, municipality_id: x.municipality_id, name: x.name, intro: x.intro ?? '', active: x.active, position: String(x.position) })} className={plain}><Pencil size={14} /> Editar</button></li>
        ))}</ul>
        {f && <form onSubmit={(e) => { e.preventDefault(); save.mutate(f) }} className="mt-3 grid gap-3 rounded-lg bg-neutral-50 p-3 sm:grid-cols-2 dark:bg-neutral-950">
          {!f.id && <div className="text-sm sm:col-span-2"><span className="mb-1 block font-semibold">Município (lista do IBGE)</span><CityPicker value={f.municipality_id} onChange={(id, name) => setF({ ...f, municipality_id: id, name: name ?? '' })} /></div>}
          <Field label="Nome no botão" hint="Aparece como: Botecos de …"><input required minLength={2} maxLength={60} value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} className={input} /></Field>
          <Field label="Ordem"><input type="number" min={0} max={999} value={f.position} onChange={(e) => setF({ ...f, position: e.target.value })} className={input} /></Field>
          <Field label="Texto de abertura da página" className="sm:col-span-2"><textarea rows={2} maxLength={400} value={f.intro} onChange={(e) => setF({ ...f, intro: e.target.value })} className={input} /></Field>
          <label className="flex items-start gap-2 text-sm sm:col-span-2"><input type="checkbox" checked={f.active} onChange={(e) => setF({ ...f, active: e.target.checked })} className="mt-1" /><span>Cidade ligada<br /><span className="text-xs text-neutral-500">Desligada, sai do menu e não aceita cadastro novo. Quem já está publicado continua na busca.</span></span></label>
          <div className="flex gap-2 sm:col-span-2"><button disabled={save.isPending || (!f.id && !f.municipality_id)} className={primary}>Salvar cidade</button><button type="button" onClick={() => setF(null)} className={plain}>Cancelar</button></div>
          {save.error && <div className="sm:col-span-2"><ErrorState error={save.error} /></div>}
        </form>}
      </section>
      <section className={box}>
        <h2 className="font-bold">Coordenadores municipais</h2>
        <p className="mb-2 text-xs text-neutral-500">Na própria cidade, aprovam cadastros, acompanham os estabelecimentos, organizam as visitas dos jurados, escrevem reportagens e divulgam eventos (os dois passam pela revisão da redação). Não veem notas nem mudam regras, resultado ou prêmios.</p>
        <ul className="divide-y divide-black/5 dark:divide-white/10">{coordinators.map((x) => (
          <li key={x.id} className="flex flex-wrap items-center gap-2 py-2 text-sm"><div className="min-w-0 flex-1"><b>{x.name}</b> · {x.city ?? 'sem cidade'}<p className="truncate text-xs text-neutral-500">{x.email}</p></div><button disabled={del.isPending} onClick={() => window.confirm(`Tirar ${x.name} da coordenação de ${x.city ?? 'cidade'}?`) && del.mutate(x.id)} className={danger}>Tirar</button></li>
        ))}{!coordinators.length && <li className="py-2 text-sm text-neutral-500">Nenhum coordenador. A administração geral cuida de todas as cidades.</li>}</ul>
        <form onSubmit={(e) => { e.preventDefault(); add.mutate() }} className="mt-2 flex flex-wrap items-end gap-2">
          <Field label="E-mail da conta Google" className="min-w-60 flex-1"><input required type="email" value={c.email} onChange={(e) => setC({ ...c, email: e.target.value })} className={input} /></Field>
          <Field label="Cidade"><select required value={c.municipality_id} onChange={(e) => setC({ ...c, municipality_id: e.target.value })} className={input}><option value="">Escolha</option>{cities.map((x) => <option key={x.id} value={x.municipality_id}>{x.full_name}</option>)}</select></Field>
          <button disabled={add.isPending} className={primary}><Plus size={14} /> Dar acesso</button>
        </form>
        <p className="mt-1 text-xs text-neutral-500">A pessoa precisa ter entrado com o Google pelo menos uma vez em algum site da Daquebrada.</p>
        {(add.error ?? del.error) && <ErrorState error={add.error ?? del.error} />}
      </section>
    </>
  )
}

/** Estado e cidade da lista do IBGE. */
function CityPicker({ value, onChange }: { value: number | null; onChange: (id: number | null, name?: string) => void }) {
  const [uf, setUf] = useState('GO')
  const states = useQuery({ queryKey: ['geo-states'], queryFn: () => api<{ data: { uf: string; name: string }[] }>('/geo/states'), staleTime: Infinity }).data?.data ?? []
  const cities = useQuery({ queryKey: ['geo-cities', uf], queryFn: () => api<{ data: { id: number; name: string }[] }>(`/geo/states/${uf}/municipalities`), staleTime: Infinity }).data?.data ?? []
  return (
    <div className="flex gap-2">
      <select aria-label="Estado" value={uf} onChange={(e) => { setUf(e.target.value); onChange(null) }} className={`${input} w-24`}>{states.map((s) => <option key={s.uf} value={s.uf}>{s.uf}</option>)}</select>
      <select aria-label="Cidade" value={value ?? ''} onChange={(e) => onChange(e.target.value ? Number(e.target.value) : null, cities.find((c) => c.id === Number(e.target.value))?.name)} className={input}><option value="">Escolha a cidade</option>{cities.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</select>
    </div>
  )
}

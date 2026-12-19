import { useRef, useState } from 'react'
import { Link } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Eye, FileUp, ImageUp, Plus, Trash2 } from 'lucide-react'
import { api, apiUpload } from '@/services/api'
import { brl, dateTime, moneyInput, parseMoney } from '@/lib'
import { Box, Empty, ErrorNote, Field, StatusPill } from '@/components/Bits'
import { usePanel } from './PanelPages'
import type { DigitalProductV, ProjectCard } from '@/types'

const ST = { draft: 'Rascunho', published: 'À venda', suspended: 'Suspenso pela equipe' }
const kb = (b: number) => (b > 1_048_576 ? `${(b / 1_048_576).toLocaleString('pt-BR', { maximumFractionDigits: 1 })} MB` : `${Math.max(1, Math.round(b / 1024))} KB`)

export function PanelDigital() {
  const { id } = usePanel()
  const qc = useQueryClient()
  const key = ['mcq-digital-panel', id]
  const r = useQuery({ queryKey: key, queryFn: () => api<{ data: DigitalProductV[] }>(`/marceneiro/painel/${id}/projetos-digitais`) })
  const [creating, setCreating] = useState(false)
  return (
    <div className="space-y-4">
      <div className="flex items-center gap-2"><h2 className="text-xl font-black">Projetos digitais</h2><button onClick={() => setCreating(!creating)} className="btn-primary ml-auto min-h-10 text-sm"><Plus size={16} /> Vender um projeto</button></div>
      <p className="text-sm muted">Transforme um projeto validado (com plano de corte final) em produto: o cliente compra e recebe 3D, plano de corte, lista de materiais e manual — sem preços seus e sem dados do cliente original.</p>
      {creating && <NewDigital onDone={() => { setCreating(false); void qc.invalidateQueries({ queryKey: key }) }} />}
      <ErrorNote error={r.error} />
      {r.data && !r.data.data.length && !creating && <Empty title="Nenhum projeto digital ainda." />}
      {r.data?.data.map((d) => <DigitalCard key={d.id} d={d} onChange={() => void qc.invalidateQueries({ queryKey: key })} />)}
    </div>
  )
}

function NewDigital({ onDone }: { onDone: () => void }) {
  const { id } = usePanel()
  const projects = useQuery({ queryKey: ['mcq-projects', id, 'validated-list'], queryFn: () => api<{ data: ProjectCard[] }>(`/marceneiro/painel/${id}/projetos`) })
  const [f, setF] = useState({ project_id: '', title: '', description: '', price: '', license: 'pessoal', license_terms: '', customizable: false, rights_confirmed: false })
  const save = useMutation({ mutationFn: () => api(`/marceneiro/painel/${id}/projetos-digitais`, { method: 'POST', body: { project_id: Number(f.project_id), title: f.title, description: f.description || null,
    price_cents: parseMoney(f.price), license: f.license, license_terms: f.license_terms || null, customizable: f.customizable, rights_confirmed: f.rights_confirmed } }), onSuccess: onDone })
  const valid = projects.data?.data.filter((p) => !p.is_preliminary && p.validated_at) ?? []
  return (
    <Box>
      <form onSubmit={(e) => { e.preventDefault(); save.mutate() }} className="grid gap-3 sm:grid-cols-2">
        <Field label="Projeto validado" className="sm:col-span-2" hint={projects.data && !valid.length ? 'Nenhum projeto validado ainda.' : 'O pacote é congelado agora; se mudar o projeto, atualize o pacote depois.'}>
          <select required value={f.project_id} onChange={(e) => { const p = valid.find((x) => x.id === Number(e.target.value)); setF({ ...f, project_id: e.target.value, title: f.title || p?.title || '' }) }} className="field">
            <option value="">Escolha</option>{valid.map((p) => <option key={p.id} value={p.id}>{p.code} · {p.title}</option>)}</select></Field>
        <Field label="Título na loja" className="sm:col-span-2"><input required minLength={3} maxLength={120} value={f.title} onChange={(e) => setF({ ...f, title: e.target.value })} className="field" /></Field>
        <Field label="Descrição" className="sm:col-span-2"><textarea maxLength={4000} rows={4} value={f.description} onChange={(e) => setF({ ...f, description: e.target.value })} className="field py-2" placeholder="Para que serve, ferramentas necessárias, nível de dificuldade" /></Field>
        <Field label="Preço (R$)"><input required inputMode="decimal" value={f.price} onChange={(e) => setF({ ...f, price: e.target.value })} className="field" placeholder="49,90" /></Field>
        <Field label="Licença"><select value={f.license} onChange={(e) => setF({ ...f, license: e.target.value })} className="field"><option value="pessoal">Uso pessoal</option><option value="comercial">Uso comercial</option></select></Field>
        <Field label="Termos da licença" className="sm:col-span-2"><textarea maxLength={2000} rows={2} value={f.license_terms} onChange={(e) => setF({ ...f, license_terms: e.target.value })} className="field py-2" placeholder="Ex.: proibido revender os arquivos" /></Field>
        <label className="flex items-center gap-2 text-sm sm:col-span-2"><input type="checkbox" checked={f.customizable} onChange={(e) => setF({ ...f, customizable: e.target.checked })} /> Aceito pedidos de personalização (medidas, acabamento)</label>
        <label className="flex items-start gap-2 text-sm sm:col-span-2"><input type="checkbox" required checked={f.rights_confirmed} onChange={(e) => setF({ ...f, rights_confirmed: e.target.checked })} className="mt-1" />
          Declaro que posso vender este projeto (o desenho é meu ou tenho autorização) e que o título, a descrição e os arquivos não têm dados do cliente.</label>
        <div className="sm:col-span-2"><ErrorNote error={save.error} /><button className="btn-primary" disabled={save.isPending || parseMoney(f.price) == null}>Criar rascunho</button></div>
      </form>
    </Box>
  )
}

function DigitalCard({ d, onChange }: { d: DigitalProductV; onChange: () => void }) {
  const { id } = usePanel()
  const base = `/marceneiro/painel/${id}/projetos-digitais/${d.id}`
  const file = useRef<HTMLInputElement>(null)
  const cover = useRef<HTMLInputElement>(null)
  const [price, setPrice] = useState(moneyInput(d.price_cents))
  const upd = useMutation({ mutationFn: (body: Record<string, unknown>) => api(base, { method: 'PUT', body }), onSuccess: onChange })
  const pub = useMutation({ mutationFn: (on: boolean) => api(`${base}/publicar`, { method: 'POST', body: { published: on } }), onSuccess: onChange })
  const up = useMutation({ mutationFn: (f: File) => { const fd = new FormData(); fd.append('file', f); return apiUpload(`${base}/arquivos`, fd) }, onSuccess: onChange })
  const cov = useMutation({ mutationFn: (f: File) => { const fd = new FormData(); fd.append('image', f); return apiUpload(`${base}/capa`, fd) }, onSuccess: onChange })
  const del = useMutation({ mutationFn: (fid: string) => api(`${base}/arquivos/${fid}`, { method: 'DELETE' }), onSuccess: onChange })
  return (
    <Box>
      <div className="flex flex-wrap items-start gap-3">
        {d.cover ? <img src={d.cover} alt="" className="h-20 w-32 rounded-xl object-cover" /> : <div className="grid h-20 w-32 place-items-center rounded-xl bg-black/5 text-xs muted dark:bg-white/10">sem capa</div>}
        <div className="min-w-0 flex-1">
          <p className="flex flex-wrap items-center gap-2 font-black">{d.title} <StatusPill status={d.status} labels={ST} /></p>
          <p className="text-sm muted">{d.includes.join(' · ')}</p>
          <p className="text-sm">{d.sales ?? 0} venda(s) · {brl(d.revenue_cents ?? 0)}{d.package_version ? ` · pacote da versão ${d.package_version.number} (${dateTime(d.package_version.frozen_at)})` : ''}</p>
        </div>
        {d.status === 'published' && <Link to={`/projetos-prontos/${d.slug}`} className="btn-ghost min-h-9 text-sm"><Eye size={16} /> Ver na loja</Link>}
      </div>
      <div className="mt-3 flex flex-wrap items-end gap-2">
        <Field label="Preço (R$)"><input value={price} inputMode="decimal" onChange={(e) => setPrice(e.target.value)} className="field min-h-9 w-28 py-1" /></Field>
        <button onClick={() => upd.mutate({ price_cents: parseMoney(price) })} disabled={parseMoney(price) == null || parseMoney(price) === d.price_cents} className="btn-ghost min-h-9 text-sm">Salvar preço</button>
        {d.project_id && <button onClick={() => { if (confirm('Atualizar o pacote com a versão validada atual do projeto? Quem já comprou também passa a ver a versão nova.')) upd.mutate({ refresh_package: true }) }} className="btn-ghost min-h-9 text-sm">Atualizar pacote</button>}
        <input ref={cover} type="file" hidden accept="image/jpeg,image/png,image/webp" onChange={(e) => { const f = e.target.files?.[0]; if (f) cov.mutate(f); e.target.value = '' }} />
        <button onClick={() => cover.current?.click()} disabled={cov.isPending} className="btn-ghost min-h-9 text-sm"><ImageUp size={16} /> Capa</button>
        <input ref={file} type="file" hidden accept=".pdf,.dxf,.dwg,.zip,.skp,.stl,.obj,.step,.stp,.png,.jpg,.jpeg" onChange={(e) => { const f = e.target.files?.[0]; if (f) up.mutate(f); e.target.value = '' }} />
        <button onClick={() => file.current?.click()} disabled={up.isPending} className="btn-ghost min-h-9 text-sm"><FileUp size={16} /> {up.isPending ? 'Enviando…' : 'Arquivo de fabricação'}</button>
        {d.status !== 'suspended' && <button onClick={() => pub.mutate(d.status !== 'published')} disabled={pub.isPending} className={`${d.status === 'published' ? 'btn-ghost' : 'btn-primary'} ml-auto min-h-9 text-sm`}>{d.status === 'published' ? 'Tirar da loja' : 'Publicar'}</button>}
      </div>
      {!!d.files?.length && <ul className="mt-3 divide-y divide-black/5 text-sm dark:divide-white/10">{d.files.map((f) => <li key={f.id} className="flex items-center gap-2 py-1">
        <span className="min-w-0 flex-1 truncate">{f.name}</span><span className="text-xs muted">{kb(f.bytes)}</span>
        <button aria-label={`Remover ${f.name}`} onClick={() => { if (confirm('Remover o arquivo? Quem já comprou continua com acesso.')) del.mutate(f.id) }} className="btn-ghost min-h-8 px-2"><Trash2 size={14} /></button></li>)}</ul>}
      <ErrorNote error={upd.error ?? pub.error ?? up.error ?? cov.error ?? del.error} />
    </Box>
  )
}

// ------------------------------------------------------------------ plano da marcenaria

type PlanSummary = { online_payment?: boolean; current: { slug: string; name: string; price_cents: number; interval: string; limits: Record<string, number | null> | null; features: string[] | null } | null
  expires_at: string | null; requested_slug: string | null; how: string
  plans: { slug: string; name: string; description: string | null; price_cents: number; interval: string; features: string[] | null; limits: Record<string, number | null> | null }[]
  history: { plan: string | null; status: string; price_cents: number; started_at: string | null; ends_at: string | null }[] }

export function PanelPlan() {
  const { id } = usePanel()
  const qc = useQueryClient()
  const key = ['mcq-plan', id]
  const r = useQuery({ queryKey: key, queryFn: () => api<{ data: PlanSummary }>(`/marceneiro/painel/${id}/plano`) })
  const ask = useMutation({ mutationFn: (slug: string | null) => api<{ data: PlanSummary }>(`/marceneiro/painel/${id}/plano/pedido`, { method: 'POST', body: { plan_slug: slug } }), onSuccess: (x) => qc.setQueryData(key, x) })
  const pay = useMutation({ mutationFn: (slug: string) => api<{ data: { url: string } }>(`/marceneiro/painel/${id}/plano/pagar`, { method: 'POST', body: { plan_slug: slug } }), onSuccess: (x) => window.location.assign(x.data.url) })
  const s = r.data?.data
  if (!s) return <><ErrorNote error={r.error} />{r.isLoading && <p className="muted">Carregando…</p>}</>
  const per = (i: string) => (i === 'year' ? '/ano' : '/mês')
  return (
    <div className="space-y-4">
      <h2 className="text-xl font-black">Plano</h2>
      <Box><p className="text-sm muted">Plano atual</p><p className="text-2xl font-black">{s.current?.name ?? '—'}</p>
        {s.expires_at && <p className="text-sm">Vigente até {dateTime(s.expires_at)}. Depois volta ao gratuito se não for renovado.</p>}
        {s.requested_slug && <p className="mt-2 text-sm">Você pediu o plano <b>{s.plans.find((p) => p.slug === s.requested_slug)?.name ?? s.requested_slug}</b>. A equipe vai entrar em contato. <button onClick={() => ask.mutate(null)} className="underline">Cancelar pedido</button></p>}
      </Box>
      <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">{s.plans.map((p) => <div key={p.slug} className={`surface p-4 ${p.slug === s.current?.slug ? 'ring-2 ring-brand' : ''}`}>
        <p className="font-black">{p.name}</p><p className="text-xl font-black">{p.price_cents ? `${brl(p.price_cents)}${per(p.interval)}` : 'Grátis'}</p>
        {p.description && <p className="mt-1 text-sm">{p.description}</p>}
        {!!p.features?.length && <ul className="mt-2 list-inside list-disc text-sm">{p.features.map((x) => <li key={x}>{x}</li>)}</ul>}
        {p.price_cents > 0 && s.online_payment && <button onClick={() => pay.mutate(p.slug)} disabled={pay.isPending} className="btn-primary mt-3 w-full">{p.slug === s.current?.slug ? 'Renovar pelo site' : 'Assinar pelo site'}</button>}
        {p.price_cents > 0 && !s.online_payment && p.slug !== s.requested_slug && <button onClick={() => ask.mutate(p.slug)} disabled={ask.isPending} className="btn-primary mt-3 w-full">{p.slug === s.current?.slug ? 'Pedir renovação' : 'Quero este plano'}</button>}
      </div>)}</div>
      <ErrorNote error={ask.error ?? pay.error} />
      <p className="text-xs muted">{s.how}</p>
      <UsageBox />
      {!!s.history.length && <Box><h3 className="font-bold">Histórico</h3><ul className="mt-1 text-sm">{s.history.map((h, i) => <li key={i} className="flex justify-between border-t border-black/5 py-1 dark:border-white/10">
        <span>{h.plan} · {dateTime(h.started_at)} a {dateTime(h.ends_at)}</span><span>{brl(h.price_cents)} · {h.status}</span></li>)}</ul></Box>}
    </div>
  )
}

type Usage = { period: string; wallet: { online_topup?: boolean; balance_cents: number; entries: { delta_cents: number; balance_after_cents: number; reason: string; note: string | null; at: string | null }[] }
  features: { feature: string; label: string; charging: boolean; payer: string; price_cents: number | null; free_quota_month: number | null; used: number; charged_cents: number }[] }

/** Serviços de segundo nível: uso no mês, o que é cobrado (hoje, nada) e a carteira (ADR-070). */
function UsageBox() {
  const { id } = usePanel()
  const r = useQuery({ queryKey: ['mcq-usage', id], queryFn: () => api<{ data: Usage }>(`/marceneiro/painel/${id}/consumo`) })
  const [amount, setAmount] = useState('')
  const topup = useMutation({ mutationFn: () => api<{ data: { url: string } }>(`/marceneiro/painel/${id}/carteira/recarga`, { method: 'POST', body: { amount_cents: parseMoney(amount) } }),
    onSuccess: (x) => window.location.assign(x.data.url) })
  const u = r.data?.data
  if (!u) return <ErrorNote error={r.error} />
  const anyCharging = u.features.some((f) => f.charging)
  return (
    <Box>
      <h3 className="font-bold">Consumo do mês ({u.period.split('-').reverse().join('/')})</h3>
      {!anyCharging && <p className="mt-1 text-sm">Todos os serviços estão liberados, sem custo. O uso aparece aqui só para você acompanhar.</p>}
      <table className="mt-2 w-full text-sm"><tbody>{u.features.map((f) => <tr key={f.feature} className="border-t border-black/5 dark:border-white/10">
        <td className="py-1">{f.label}</td><td className="py-1 text-right tabular-nums">{f.used}×</td>
        <td className="py-1 pl-3 text-right text-xs">{f.charging ? `${brl(f.price_cents ?? 0)} por uso${f.free_quota_month ? ` · ${f.free_quota_month} grátis` : ''}${f.payer === 'customer' ? ' · pago pelo cliente no orçamento' : ''}` : 'Liberado'}</td></tr>)}</tbody></table>
      {(u.wallet.balance_cents !== 0 || u.wallet.entries.length > 0) && <div className="mt-3"><p className="text-sm">Carteira: <b>{brl(u.wallet.balance_cents)}</b></p>
        <ul className="mt-1 text-xs muted">{u.wallet.entries.slice(0, 8).map((e, i) => <li key={i}>{dateTime(e.at)} · {e.delta_cents > 0 ? '+' : ''}{brl(e.delta_cents)} · {e.note}</li>)}</ul></div>}
      {u.wallet.online_topup && anyCharging && <form onSubmit={(e) => { e.preventDefault(); topup.mutate() }} className="mt-3 flex flex-wrap items-end gap-2">
        <Field label="Recarregar crédito (R$)"><input value={amount} onChange={(e) => setAmount(e.target.value)} inputMode="decimal" className="field min-h-9 w-32 py-1" placeholder="50,00" /></Field>
        <button className="btn-primary min-h-9 text-sm" disabled={topup.isPending || parseMoney(amount) == null}>Pagar pelo site</button>
        <ErrorNote error={topup.error} /></form>}
    </Box>
  )
}

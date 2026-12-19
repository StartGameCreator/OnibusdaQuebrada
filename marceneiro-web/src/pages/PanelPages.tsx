import { useEffect, useState } from 'react'
import { Link, Navigate, Outlet, useOutletContext, useParams } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Check, Eye, Plus, Trash2, X } from 'lucide-react'
import { api } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { brl, can, moneyInput, parseMoney, useCatalog, useMe } from '@/lib'
import { Box, Empty, ErrorNote, Field, LoginHint, Page, StatusPill } from '@/components/Bits'
import { CityPicker } from '@/components/CityPicker'
import { UploadButton } from '@/components/Upload'
import { Photo } from '@/components/Photo'
import type { Offering, PanelWorkshop } from '@/types'
import { CommandPalette, ErpMobileStrip, ErpSidebar, visibleNav } from '@/pages/erp/ErpNav'

export type PanelCtx = { w: PanelWorkshop; id: number; perms: string[]; reload: () => void }
export const usePanel = () => useOutletContext<PanelCtx>()

/** /painel: vai direto para a primeira vitrine ou para o cadastro. */
export function PanelIndex() {
  const token = useAuthStore((s) => s.token)
  const me = useMe()
  if (!token) return <Page title="Painel"><LoginHint /></Page>
  if (me.isLoading) return <p className="py-16 text-center muted">Carregando…</p>
  const first = me.data?.data.workshops[0]
  return <Navigate to={first ? `/painel/${first.id}` : '/seja-profissional'} replace />
}

export function PanelLayout() {
  const { id } = useParams()
  const token = useAuthStore((s) => s.token)
  const qc = useQueryClient()
  const me = useMe().data?.data
  const [palette, setPalette] = useState(false)
  const r = useQuery({ queryKey: ['mcq-panel', id], queryFn: () => api<{ data: PanelWorkshop }>(`/marceneiro/painel/${id}`), enabled: !!token && !!id, retry: false })
  if (!token) return <Page title="Painel"><LoginHint /></Page>
  if (r.error) return <Page title="Painel"><ErrorNote error={r.error} /><Link to="/painel" className="btn-ghost">Voltar</Link></Page>
  const w = r.data?.data
  if (!w) return <p className="py-16 text-center muted">Carregando…</p>
  const perms = w.me?.permissions ?? []
  const groups = visibleNav(perms, w.modules)
  const ctx: PanelCtx = { w, id: Number(id), perms, reload: () => { void qc.invalidateQueries({ queryKey: ['mcq-panel', id] }); void qc.invalidateQueries({ queryKey: ['mcq-me'] }) } }
  const badge: Record<string, number> = { pedidos: w.stats?.leads_new ?? 0, conversas: w.stats?.unread ?? 0, agenda: w.stats?.visits_upcoming ?? 0 }
  return (
    <div className="mx-auto max-w-7xl px-4 py-6">
      <div className="flex flex-wrap items-center gap-3">
        <h1 className="text-2xl font-black">{w.trade_name}</h1><StatusPill status={w.status} />
        {(me?.workshops.length ?? 0) > 1 && <select aria-label="Trocar de vitrine" value={id} onChange={(e) => { window.location.assign(`/painel/${e.target.value}`) }} className="field ml-auto min-h-10 w-auto py-1">{me?.workshops.map((x) => <option key={x.id} value={x.id}>{x.trade_name}</option>)}</select>}
        {w.status === 'active' && <Link to={`/profissionais/${w.slug}`} className="btn-ghost min-h-10 text-sm"><Eye size={16} /> Ver vitrine</Link>}
      </div>
      <div className="mt-4 grid gap-6 lg:grid-cols-[236px_1fr]">
        <div className="min-w-0 lg:sticky lg:top-4 lg:self-start lg:max-h-[calc(100vh-2rem)] lg:overflow-y-auto">
          <ErpSidebar id={Number(id)} groups={groups} badge={badge} onSearch={() => setPalette(true)} />
          <ErpMobileStrip id={Number(id)} groups={groups} badge={badge} onSearch={() => setPalette(true)} />
        </div>
        <div className="min-w-0 space-y-5"><Outlet context={ctx} /></div>
      </div>
      <CommandPalette id={Number(id)} groups={groups} open={palette} setOpen={setPalette} />
    </div>
  )
}

const CHECK: Record<string, string> = { trade_name: 'Nome da vitrine', about: 'Texto “Sobre” com pelo menos 40 letras', city: 'Cidade', specialties: 'Especialidades', logo: 'Logo', portfolio: 'Pelo menos um trabalho publicado no portfólio', contact: 'WhatsApp ou telefone' }

export function PanelOverview() {
  const { w, id, perms, reload } = usePanel()
  const submit = useMutation({ mutationFn: () => api(`/marceneiro/painel/${id}/publicar`, { method: 'POST' }), onSuccess: reload })
  const ready = Object.values(w.checklist).every(Boolean)
  const s = w.stats
  return (
    <>
      {w.status !== 'active' && (
        <Box tour="panel-checklist" className={w.status === 'suspended' ? 'border-2 border-alert' : ''}>
          <h2 className="text-lg font-black">{w.status === 'pending' ? 'Vitrine em análise' : w.status === 'suspended' ? 'Vitrine suspensa' : 'Complete para publicar'}</h2>
          {w.review_note && <p className="mt-1 rounded-xl bg-amber-50 p-3 text-sm text-amber-900">Recado da equipe: {w.review_note}</p>}
          <ul className="mt-3 grid gap-1 sm:grid-cols-2">{Object.entries(w.checklist).map(([k, ok]) => (
            <li key={k} className="flex items-center gap-2 text-sm">{ok ? <Check size={16} className="text-ok" /> : <X size={16} className="text-alert" />}{CHECK[k] ?? k}</li>
          ))}</ul>
          {w.status === 'draft' && can(perms, 'workshop.edit') && <><ErrorNote error={submit.error} /><button onClick={() => submit.mutate()} disabled={!ready || submit.isPending} className="btn-primary mt-4">Enviar para publicação</button></>}
        </Box>
      )}
      {s && <div className="grid grid-cols-2 gap-3 md:grid-cols-3">
        {([['Pedidos novos', s.leads_new, 'pedidos'], ['Pedidos em aberto', s.leads_open, 'pedidos'], ['Visitas agendadas', s.visits_upcoming, 'agenda'], ['Mensagens não lidas', s.unread, 'conversas'], ['Clientes', s.customers, 'clientes'], ['Trabalhos no portfólio', s.portfolio, 'portfolio']] as const).map(([l, v, to]) => (
          <Link key={l} to={`/painel/${id}/${to}`} className="surface p-4 hover:-translate-y-0.5"><p className="text-3xl font-black tabular-nums">{v}</p><p className="text-sm muted">{l}</p></Link>
        ))}
      </div>}
      <Box><p className="text-sm muted">Visualizações da vitrine: <b className="text-ink dark:text-paper">{w.views.toLocaleString('pt-BR')}</b> · Nota {w.rating > 0 ? w.rating.toFixed(1).replace('.', ',') : '—'} ({w.ratings}) · Plano {w.plan_slug}</p>
        <p className="mt-2 text-sm muted">Dica: toque no botão “?” no canto da tela para rever o passo a passo de qualquer área do painel.</p></Box>
    </>
  )
}

export function PanelStorefront() {
  const { w, id, perms, reload } = usePanel()
  const catalog = useCatalog()
  const [f, setF] = useState(() => ({
    kind: w.kind, trade_name: w.trade_name, tagline: w.tagline ?? '', about: w.about ?? '', legal_name: w.legal_name ?? '', document: '', document_type: w.document_type ?? '',
    phone: w.phone ?? '', whatsapp: w.whatsapp ?? '', public_email: w.public_email ?? '', website: w.website ?? '', instagram: w.instagram ?? '',
    municipality_id: w.city?.id ?? null as number | null, neighborhood: w.neighborhood ?? '', address: w.address ?? '', service_radius_km: w.service_radius_km,
    avg_production_days: w.avg_production_days?.toString() ?? '', price_from: moneyInput(w.price_from_cents), warranty_policy: w.warranty_policy ?? '', payment_terms: w.payment_terms ?? '',
    accepting_orders: w.accepting_orders, next_available_on: w.next_available_on ?? '', specialties: w.specialty_slugs,
  }))
  const [saved, setSaved] = useState(false)
  useEffect(() => { if (!saved) return; const t = setTimeout(() => setSaved(false), 3000); return () => clearTimeout(t) }, [saved])
  const save = useMutation({
    mutationFn: () => {
      const { price_from, document, avg_production_days, ...rest } = f
      return api(`/marceneiro/painel/${id}`, { method: 'PUT', body: { ...rest, ...(document ? { document } : {}), document_type: f.document_type || null, avg_production_days: avg_production_days ? Number(avg_production_days) : null,
        price_from_cents: parseMoney(price_from), next_available_on: f.next_available_on || null, website: f.website || null, public_email: f.public_email || null } })
    },
    onSuccess: () => { setSaved(true); setF((x) => ({ ...x, document: '' })); reload() },
  })
  if (!can(perms, 'workshop.edit')) return <Empty title="Seu papel não permite editar a vitrine." />
  const set = <K extends keyof typeof f>(k: K, v: (typeof f)[K]) => setF((x) => ({ ...x, [k]: v }))
  return (
    <>
      <Box>
        <h2 className="text-lg font-black">Logo e capa</h2>
        <div className="mt-3 flex flex-wrap items-end gap-4">
          <div className="text-center"><span className="grid size-24 place-items-center overflow-hidden rounded-3xl bg-white shadow dark:bg-neutral-800">{w.logo ? <Photo photo={w.logo} sizes="96px" className="size-full" /> : <span className="text-3xl font-black text-wood">{w.trade_name[0]}</span>}</span>
            <UploadButton url={`/marceneiro/painel/${id}/imagem`} field="file" fields={{ role: 'logo' }} onDone={reload} className="btn-ghost mt-2 min-h-10 text-sm">Trocar logo</UploadButton></div>
          <div className="min-w-60 flex-1">{w.cover ? <Photo photo={w.cover} sizes="400px" className="aspect-[16/6] rounded-2xl" /> : <div className="woodgrain aspect-[16/6] rounded-2xl" />}
            <UploadButton url={`/marceneiro/painel/${id}/imagem`} field="file" fields={{ role: 'cover' }} onDone={reload} className="btn-ghost mt-2 min-h-10 text-sm">Trocar capa</UploadButton></div>
        </div>
        <p className="mt-2 text-xs muted">As imagens são convertidas para WebP em vários tamanhos. Pode levar alguns segundos para aparecer.</p>
      </Box>
      <form onSubmit={(e) => { e.preventDefault(); save.mutate() }} className="space-y-5">
        <Box>
          <h2 className="text-lg font-black">Apresentação</h2>
          <div className="mt-3 grid gap-4 sm:grid-cols-2">
            <Field label="Tipo"><select value={f.kind} onChange={(e) => set('kind', e.target.value)} className="field">{catalog && Object.entries(catalog.kinds).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></Field>
            <Field label="Nome da vitrine *"><input value={f.trade_name} onChange={(e) => set('trade_name', e.target.value)} required minLength={3} maxLength={120} className="field" /></Field>
            <Field label="Frase curta" className="sm:col-span-2"><input value={f.tagline} onChange={(e) => set('tagline', e.target.value)} maxLength={160} className="field" placeholder="Ex.: Cozinhas e dormitórios em MDF com acabamento fino" /></Field>
            <Field label="Sobre" hint="Conte sua experiência, materiais que usa e como trabalha." className="sm:col-span-2"><textarea value={f.about} onChange={(e) => set('about', e.target.value)} maxLength={5000} rows={6} className="field py-3" /></Field>
          </div>
          <fieldset className="mt-4"><legend className="label">Especialidades (até 12)</legend>
            <div className="flex flex-wrap gap-2">{catalog?.specialties.map((s) => { const on = f.specialties.includes(s.slug); return (
              <button type="button" key={s.slug} aria-pressed={on} onClick={() => set('specialties', on ? f.specialties.filter((x) => x !== s.slug) : [...f.specialties, s.slug].slice(0, 12))} className={`chip ${on ? 'chip-active' : ''}`}>{s.name}</button>
            ) })}</div></fieldset>
        </Box>
        <Box>
          <h2 className="text-lg font-black">Atendimento</h2>
          <div className="mt-3 grid gap-4 sm:grid-cols-2">
            <div className="sm:col-span-2"><CityPicker value={f.municipality_id} current={w.city} onChange={(id) => set('municipality_id', id)} required /></div>
            <Field label="Bairro"><input value={f.neighborhood} onChange={(e) => set('neighborhood', e.target.value)} maxLength={80} className="field" /></Field>
            <Field label="Raio de atendimento (km)"><input type="number" min={1} max={500} value={f.service_radius_km} onChange={(e) => set('service_radius_km', Number(e.target.value))} className="field" /></Field>
            <Field label="Endereço da oficina" hint="Não aparece na vitrine; guardado criptografado." className="sm:col-span-2"><input value={f.address} onChange={(e) => set('address', e.target.value)} maxLength={300} className="field" /></Field>
            <Field label="Prazo médio de produção (dias)"><input type="number" min={1} max={365} value={f.avg_production_days} onChange={(e) => set('avg_production_days', e.target.value)} className="field" /></Field>
            <Field label="Serviços a partir de (R$)"><input inputMode="decimal" value={f.price_from} onChange={(e) => set('price_from', e.target.value)} className="field" placeholder="0,00" /></Field>
            <label className="flex items-center gap-2 font-semibold"><input type="checkbox" checked={f.accepting_orders} onChange={(e) => set('accepting_orders', e.target.checked)} className="size-5 accent-[#8B5A2B]" /> Aceitando novos pedidos</label>
            <Field label="Agenda livre a partir de"><input type="date" value={f.next_available_on} onChange={(e) => set('next_available_on', e.target.value)} className="field" /></Field>
          </div>
        </Box>
        <Box>
          <h2 className="text-lg font-black">Contato e redes</h2>
          <div className="mt-3 grid gap-4 sm:grid-cols-2">
            <Field label="WhatsApp" hint="Não aparece na vitrine; os clientes falam pela conversa."><input inputMode="tel" value={f.whatsapp} onChange={(e) => set('whatsapp', e.target.value)} maxLength={20} className="field" /></Field>
            <Field label="Telefone"><input inputMode="tel" value={f.phone} onChange={(e) => set('phone', e.target.value)} maxLength={20} className="field" /></Field>
            <Field label="E-mail público"><input type="email" value={f.public_email} onChange={(e) => set('public_email', e.target.value)} maxLength={160} className="field" /></Field>
            <Field label="Site"><input type="url" value={f.website} onChange={(e) => set('website', e.target.value)} maxLength={200} className="field" placeholder="https://" /></Field>
            <Field label="Instagram"><input value={f.instagram} onChange={(e) => set('instagram', e.target.value.replace(/^@/, ''))} maxLength={80} className="field" placeholder="usuario" /></Field>
          </div>
        </Box>
        <Box>
          <h2 className="text-lg font-black">Dados legais, garantia e pagamento</h2>
          <div className="mt-3 grid gap-4 sm:grid-cols-2">
            <Field label="Razão social / nome completo"><input value={f.legal_name} onChange={(e) => set('legal_name', e.target.value)} maxLength={160} className="field" /></Field>
            <Field label={`CPF ou CNPJ${w.document_masked ? ` (atual: ${w.document_masked})` : ''}`} hint="Validado e guardado criptografado; a vitrine mostra mascarado. Deixe em branco para manter.">
              <div className="flex gap-2"><select value={f.document_type} onChange={(e) => set('document_type', e.target.value)} className="field w-28"><option value="">Tipo</option><option value="cpf">CPF</option><option value="cnpj">CNPJ</option></select>
                <input value={f.document} onChange={(e) => set('document', e.target.value)} inputMode="numeric" maxLength={20} className="field" /></div></Field>
            <Field label="Política de garantia" className="sm:col-span-2"><textarea value={f.warranty_policy} onChange={(e) => set('warranty_policy', e.target.value)} maxLength={3000} rows={3} className="field py-3" /></Field>
            <Field label="Condições de pagamento" className="sm:col-span-2"><textarea value={f.payment_terms} onChange={(e) => set('payment_terms', e.target.value)} maxLength={2000} rows={3} className="field py-3" placeholder="Ex.: 40% na assinatura, 60% na entrega; Pix ou cartão" /></Field>
          </div>
        </Box>
        <div className="sticky bottom-3 z-10 flex items-center gap-3"><button className="btn-primary shadow-lg" disabled={save.isPending}>Salvar vitrine</button>{saved && <span className="font-semibold text-ok">Salvo!</span>}</div>
        <ErrorNote error={save.error} />
      </form>
      {can(perms, 'services.manage') && <Offerings w={w} id={id} reload={reload} />}
    </>
  )
}

function Offerings({ w, id, reload }: { w: PanelWorkshop; id: number; reload: () => void }) {
  const catalog = useCatalog()
  const blank = { name: '', description: '', price: '', unit: '', active: true }
  const [edit, setEdit] = useState<{ id?: number } & typeof blank | null>(null)
  const save = useMutation({ mutationFn: () => api(`/marceneiro/painel/${id}/servicos${edit?.id ? `/${edit.id}` : ''}`, { method: edit?.id ? 'PUT' : 'POST', body: { name: edit!.name, description: edit!.description || null, price_from_cents: parseMoney(edit!.price), unit: edit!.unit || null, active: edit!.active } }), onSuccess: () => { setEdit(null); reload() } })
  const del = useMutation({ mutationFn: (o: Offering) => api(`/marceneiro/painel/${id}/servicos/${o.id}`, { method: 'DELETE' }), onSuccess: reload })
  return (
    <Box>
      <div className="flex items-center justify-between"><h2 className="text-lg font-black">Serviços</h2><button onClick={() => setEdit({ ...blank })} className="btn-ghost min-h-10 text-sm"><Plus size={16} /> Novo</button></div>
      {!w.offerings.length && !edit && <p className="mt-2 text-sm muted">Liste o que você faz: projeto, fabricação, montagem, visita técnica…</p>}
      <ul className="mt-2 divide-y divide-black/5 dark:divide-white/10">{w.offerings.map((o) => (
        <li key={o.id} className="flex items-center gap-2 py-2"><div className="min-w-0 flex-1"><b className={o.active ? '' : 'line-through opacity-60'}>{o.name}</b>{o.price_from_cents != null && <span className="text-sm muted"> · a partir de {brl(o.price_from_cents)}{o.unit && catalog ? ` / ${catalog.service_units[o.unit]}` : ''}</span>}</div>
          <button onClick={() => setEdit({ id: o.id, name: o.name, description: o.description ?? '', price: moneyInput(o.price_from_cents), unit: o.unit ?? '', active: o.active ?? true })} className="btn-ghost min-h-9 px-3 text-sm">Editar</button>
          <button onClick={() => { if (confirm(`Excluir “${o.name}”?`)) del.mutate(o) }} aria-label={`Excluir ${o.name}`} className="rounded-lg p-2 hover:bg-black/5"><Trash2 size={16} /></button></li>
      ))}</ul>
      {edit && <form onSubmit={(e) => { e.preventDefault(); save.mutate() }} className="mt-3 grid gap-3 rounded-2xl bg-black/[0.03] p-4 sm:grid-cols-2 dark:bg-white/5">
        <Field label="Nome *" className="sm:col-span-2"><input value={edit.name} onChange={(e) => setEdit({ ...edit, name: e.target.value })} required maxLength={120} className="field" /></Field>
        <Field label="Descrição" className="sm:col-span-2"><input value={edit.description} onChange={(e) => setEdit({ ...edit, description: e.target.value })} maxLength={600} className="field" /></Field>
        <Field label="A partir de (R$)"><input inputMode="decimal" value={edit.price} onChange={(e) => setEdit({ ...edit, price: e.target.value })} className="field" /></Field>
        <Field label="Unidade"><select value={edit.unit} onChange={(e) => setEdit({ ...edit, unit: e.target.value })} className="field"><option value="">—</option>{catalog && Object.entries(catalog.service_units).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></Field>
        <label className="flex items-center gap-2 font-semibold"><input type="checkbox" checked={edit.active} onChange={(e) => setEdit({ ...edit, active: e.target.checked })} className="size-5" /> Ativo</label>
        <div className="flex gap-2 sm:col-span-2"><button className="btn-primary" disabled={save.isPending}>Salvar</button><button type="button" onClick={() => setEdit(null)} className="btn-ghost">Cancelar</button></div>
        <div className="sm:col-span-2"><ErrorNote error={save.error} /></div>
      </form>}
    </Box>
  )
}

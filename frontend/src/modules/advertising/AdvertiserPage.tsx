import { useEffect, useState, type FormEvent } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Copy, MessageCircle, Pause, Play, RefreshCw, Trash2 } from 'lucide-react'
import { api, apiUpload, ApiError } from '@/services/api'
import { Loading, PageHeader } from '@/components/States'
import { maskDoc, validCnpj, validCpf } from './doc'

interface Advertiser { id: number; business_name: string; document: string; category: string; phone: string | null; email: string | null; address: string | null; status: 'pending' | 'approved' | 'rejected' | 'suspended' }
interface Plan { id: number; name: string; tier: string; price_cents: number; duration_days: number; max_regions: number; placements: string[]; description: string | null }
interface Creative { id: number; format: string; title: string; body: string | null; link_url: string | null; coupon_code: string | null; review_status: string; image_url: string | null }
interface Campaign { id: number; name: string; status: string; starts_on: string; ends_on: string; placements: string[]; review_note: string | null; plan: Plan | null; creatives: Creative[] }
interface Payment { id: number; provider: string; method: string; status: string; amount_cents: number; pix_copy_paste: string | null; pix_qr_base64: string | null; boleto_url: string | null; boleto_barcode: string | null; checkout_url: string | null }
interface Invoice { id: number; amount_cents: number; status: string; due_on: string; paid_at: string | null; description: string | null }
interface Report { data: { day: string; impressions: number; clicks: number; ctr: number }[]; totals: { impressions: number; clicks: number; ctr: number } }

export const brl = (c: number) => (c / 100).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' })
export const PLACEMENT_LABEL: Record<string, string> = {
  home_banner: 'Banner na tela inicial', schedule_banner: 'Banner nos horários', sponsored_card: 'Card patrocinado',
  line_context: 'Anúncio na linha', offers: 'Ofertas e cupons', radio: 'Patrocínio da rádio',
  radio_site_banner: 'Site da rádio: banner', radio_site_stores: 'Site da rádio: vitrine de lojistas',
  news_banner: 'Portal de notícias: banner', news_feed: 'Portal de notícias: card no feed',
  botecos_banner: 'Botecos: banner patrocinado',
  delivery_banner: 'Delivery Food: banner patrocinado',
  mecanicos_banner: 'Mecânicos: banner patrocinado',
  tv_banner: 'TV da Quebrada: banner patrocinado',
  marceneiro_banner: 'Marceneiros: banner patrocinado', marceneiro_fornecedores: 'Marceneiros: fornecedor patrocinado no painel',
}
export const STATUS_LABEL: Record<string, string> = {
  draft: 'Rascunho', pending_payment: 'Aguardando pagamento', pending_review: 'Em análise', scheduled: 'Agendada',
  active: 'No ar', paused: 'Pausada', ended: 'Encerrada', rejected: 'Recusada', pending: 'Em análise', approved: 'Aprovado',
  suspended: 'Suspenso', open: 'Em aberto', paid: 'Paga', canceled: 'Cancelada', overdue: 'Vencida',
}
const CATEGORY_LABEL: Record<string, string> = {
  supermercado: 'Supermercado', farmacia: 'Farmácia', restaurante: 'Restaurante', lanchonete: 'Lanchonete', academia: 'Academia',
  oficina: 'Oficina', roupas: 'Roupas', eletronicos: 'Eletrônicos', servicos: 'Serviços', comercio: 'Comércio local',
}
/** Abre o WhatsApp do atendimento com a mensagem pronta; a pessoa envia e a conversa cai no WhatsApp CRM como anunciante. */
const salesLink = (number: string, business: string) =>
  `https://wa.me/${number}?text=${encodeURIComponent(`Olá! Acabei de cadastrar o negócio ${business} no Anuncie conosco e quero anunciar.`)}`

/** Datas vindas da API podem ser "AAAA-MM-DD" ou ISO completo. */
export const dateBR = (d: string) => new Date(d.slice(0, 10) + 'T12:00').toLocaleDateString('pt-BR')

/** Área do anunciante: cadastro, campanhas, criativos, pagamento, relatório e faturas. */
export function AdvertiserPage() {
  const profile = useQuery({ queryKey: ['advertiser', 'profile'], queryFn: () => api<{ data: Advertiser | null; categories: string[]; sales_whatsapp?: string | null }>('/advertiser/profile') })
  const [tab, setTab] = useState<'campanhas' | 'nova' | 'faturas' | 'cadastro'>('campanhas')
  if (profile.isLoading) return <Loading />
  const adv = profile.data?.data ?? null
  const sales = profile.data?.sales_whatsapp ?? null

  return (
    <>
      <PageHeader title="Anuncie conosco" subtitle="Divulgue seu negócio para quem anda de ônibus na sua região" />
      <div className="space-y-4 px-4 pb-8">
        {!adv || tab === 'cadastro' ? (
          <ProfileForm adv={adv} categories={profile.data?.categories ?? []} onSaved={() => setTab('campanhas')} />
        ) : adv.status !== 'approved' ? (
          <div className="surface p-4 text-sm">
            <p className="font-bold">Cadastro {STATUS_LABEL[adv.status]?.toLowerCase()}</p>
            <p className="mt-1">{adv.status === 'pending' ? 'Nossa equipe comercial vai conferir seus dados. Você será avisado quando puder criar campanhas.' : 'Fale com a equipe comercial para entender a situação do seu cadastro.'}</p>
            {sales && <a href={salesLink(sales, adv.business_name)} target="_blank" rel="noopener noreferrer" className="btn mt-3 w-full bg-[#25D366] font-bold text-white"><MessageCircle size={18} /> Falar com a equipe comercial no WhatsApp</a>}
            <button className="btn bg-mist dark:bg-neutral-700 mt-3" onClick={() => setTab('cadastro')}>Editar cadastro</button>
          </div>
        ) : (
          <>
            <nav className="flex gap-2 overflow-x-auto" aria-label="Seções do anunciante">
              {(['campanhas', 'nova', 'faturas', 'cadastro'] as const).map((t) => (
                <button key={t} onClick={() => setTab(t)} className={`chip ${tab === t ? 'chip-active' : ''}`}>
                  {{ campanhas: 'Minhas campanhas', nova: 'Nova campanha', faturas: 'Faturas', cadastro: 'Cadastro' }[t]}
                </button>
              ))}
            </nav>
            {tab === 'campanhas' && <Campaigns />}
            {tab === 'nova' && <NewCampaign onCreated={() => setTab('campanhas')} />}
            {tab === 'faturas' && <Invoices />}
          </>
        )}
        <p className="text-xs text-neutral-500">Todos os anúncios passam por análise e aparecem identificados como "Patrocinado". Nunca são exibidos para motoristas durante a operação.</p>
      </div>
    </>
  )
}

function ProfileForm({ adv, categories, onSaved }: { adv: Advertiser | null; categories: string[]; onSaved: () => void }) {
  const qc = useQueryClient()
  const [f, setF] = useState({ business_name: '', document: '', category: 'comercio', phone: '', email: '', address: '' })
  useEffect(() => { if (adv) setF({ business_name: adv.business_name, document: adv.document, category: adv.category, phone: adv.phone ?? '', email: adv.email ?? '', address: adv.address ?? '' }) }, [adv])
  const save = useMutation({
    mutationFn: () => api('/advertiser/profile', { method: 'PUT', body: { ...f, phone: f.phone || null, email: f.email || null, address: f.address || null } }),
    onSuccess: () => { qc.invalidateQueries({ queryKey: ['advertiser'] }); onSaved() },
  })
  const docDigits = f.document.replace(/\D/g, '')
  const docBad = (docDigits.length === 11 && !validCpf(docDigits)) || (docDigits.length === 14 && !validCnpj(docDigits))
  return (
    <form onSubmit={(e: FormEvent) => { e.preventDefault(); if (!docBad) save.mutate() }} className="surface space-y-3 p-4">
      <h2 className="font-bold">{adv ? 'Dados do anunciante' : 'Cadastre seu negócio'}</h2>
      <input className="field" required placeholder="Nome do negócio" value={f.business_name} onChange={(e) => setF({ ...f, business_name: e.target.value })} />
      <input className="field" required inputMode="numeric" maxLength={18} placeholder="CPF ou CNPJ" aria-invalid={docBad} value={f.document} onChange={(e) => { const d = e.target.value.replace(/\D/g, ''); setF({ ...f, document: maskDoc(d, d.length > 11 ? 'cnpj' : 'cpf') }) }} />
      {docBad && <p role="alert" className="-mt-2 text-xs text-red-600">{docDigits.length === 11 ? 'CPF' : 'CNPJ'} inválido. Confira os números.</p>}
      <select className="field" value={f.category} onChange={(e) => setF({ ...f, category: e.target.value })}>
        {categories.map((c) => <option key={c} value={c}>{CATEGORY_LABEL[c] ?? c}</option>)}
      </select>
      <input className="field" placeholder="Telefone / WhatsApp" value={f.phone} onChange={(e) => setF({ ...f, phone: e.target.value })} />
      <input className="field" type="email" placeholder="E-mail para cobrança" value={f.email} onChange={(e) => setF({ ...f, email: e.target.value })} />
      <input className="field" placeholder="Endereço (opcional)" value={f.address} onChange={(e) => setF({ ...f, address: e.target.value })} />
      <p className="text-xs text-neutral-500">Usamos esses dados só para emitir cobranças e verificar o anunciante (LGPD). O documento não é exibido nos anúncios.</p>
      {save.error && <p role="alert" className="text-sm text-red-600">{(save.error as ApiError).message}</p>}
      <button className="btn-primary w-full" disabled={save.isPending}>Salvar</button>
    </form>
  )
}

function NewCampaign({ onCreated }: { onCreated: () => void }) {
  const qc = useQueryClient()
  const plans = useQuery({ queryKey: ['advertiser', 'plans'], queryFn: () => api<{ data: Plan[] }>('/advertiser/plans') })
  const [planId, setPlanId] = useState<number | null>(null)
  const [name, setName] = useState('')
  const [startsOn, setStartsOn] = useState(new Date().toISOString().slice(0, 10))
  const [placements, setPlacements] = useState<string[]>([])
  const plan = plans.data?.data.find((p) => p.id === planId) ?? null

  const create = useMutation({
    mutationFn: () => api('/advertiser/campaigns', { method: 'POST', body: { advertising_plan_id: planId, name, starts_on: startsOn, placements } }),
    onSuccess: () => { qc.invalidateQueries({ queryKey: ['advertiser', 'campaigns'] }); onCreated() },
  })

  if (plans.isLoading) return <Loading />
  if (!plans.data?.data.length) return <p className="surface p-4 text-sm">Nenhum plano disponível no momento. A equipe comercial ainda está definindo os planos.</p>

  return (
    <form onSubmit={(e: FormEvent) => { e.preventDefault(); create.mutate() }} className="space-y-3">
      <ul className="space-y-2">
        {plans.data.data.map((p) => (
          <li key={p.id}>
            <label className={`surface flex cursor-pointer gap-3 p-3 ${planId === p.id ? 'ring-2 ring-brand' : ''}`}>
              <input type="radio" name="plan" checked={planId === p.id} onChange={() => { setPlanId(p.id); setPlacements(p.placements.slice(0, 1)) }} />
              <span>
                <span className="block font-bold">{p.name} · {brl(p.price_cents)}</span>
                <span className="block text-sm">{p.duration_days} dias · até {p.max_regions} {p.max_regions === 1 ? 'cidade' : 'cidades'}</span>
                <span className="block text-xs text-neutral-500">{p.placements.map((k) => PLACEMENT_LABEL[k] ?? k).join(' · ')}</span>
                {p.description && <span className="block text-xs">{p.description}</span>}
              </span>
            </label>
          </li>
        ))}
      </ul>
      {plan && (
        <div className="surface space-y-3 p-4">
          <input className="field" required maxLength={120} placeholder="Nome da campanha" value={name} onChange={(e) => setName(e.target.value)} />
          <label className="block text-sm">Início<input className="field mt-1" type="date" required min={new Date().toISOString().slice(0, 10)} value={startsOn} onChange={(e) => setStartsOn(e.target.value)} /></label>
          <fieldset className="space-y-1 text-sm">
            <legend className="font-semibold">Onde aparecer</legend>
            {plan.placements.map((k) => (
              <label key={k} className="flex items-center gap-2">
                <input type="checkbox" checked={placements.includes(k)} onChange={(e) => setPlacements(e.target.checked ? [...placements, k] : placements.filter((x) => x !== k))} />
                {PLACEMENT_LABEL[k] ?? k}
              </label>
            ))}
          </fieldset>
          <p className="text-xs text-neutral-500">A campanha aparece para pessoas da cidade cadastrada no perfil delas. Depois de criar, adicione as peças (imagem, texto ou cupom) e faça o pagamento.</p>
          {create.error && <p role="alert" className="text-sm text-red-600">{(create.error as ApiError).message}</p>}
          <button className="btn-primary w-full" disabled={create.isPending || placements.length === 0}>Criar campanha</button>
        </div>
      )}
    </form>
  )
}

function Campaigns() {
  const q = useQuery({ queryKey: ['advertiser', 'campaigns'], queryFn: () => api<{ data: Campaign[] }>('/advertiser/campaigns') })
  if (q.isLoading) return <Loading />
  if (!q.data?.data.length) return <p className="surface p-4 text-sm">Você ainda não tem campanhas. Toque em "Nova campanha".</p>
  return <ul className="space-y-3">{q.data.data.map((c) => <CampaignCard key={c.id} c={c} />)}</ul>
}

function CampaignCard({ c }: { c: Campaign }) {
  const qc = useQueryClient()
  const refresh = () => qc.invalidateQueries({ queryKey: ['advertiser'] })
  const [open, setOpen] = useState<'pecas' | 'pagar' | 'relatorio' | null>(null)
  const pause = useMutation({ mutationFn: (paused: boolean) => api(`/advertiser/campaigns/${c.id}/pause`, { method: 'PATCH', body: { paused } }), onSuccess: refresh })
  const renew = useMutation({ mutationFn: () => api(`/advertiser/campaigns/${c.id}/renew`, { method: 'POST' }), onSuccess: refresh })
  const editable = ['draft', 'rejected'].includes(c.status)

  return (
    <li className="surface p-4">
      <div className="flex items-start justify-between gap-2">
        <div>
          <p className="font-bold">{c.name}</p>
          <p className="text-xs text-neutral-500">{c.plan?.name} · {dateBR(c.starts_on)} a {dateBR(c.ends_on)}</p>
        </div>
        <span className="chip">{STATUS_LABEL[c.status] ?? c.status}</span>
      </div>
      {c.review_note && <p className="mt-2 rounded bg-amber-100 p-2 text-sm text-amber-900">Observação da análise: {c.review_note}</p>}
      <div className="mt-3 flex flex-wrap gap-2">
        <button className="btn bg-mist dark:bg-neutral-700" onClick={() => setOpen(open === 'pecas' ? null : 'pecas')}>Peças ({c.creatives.length})</button>
        {editable && c.creatives.length > 0 && <button className="btn-primary" onClick={() => setOpen('pagar')}>Pagar {c.plan ? brl(c.plan.price_cents) : ''}</button>}
        {['active', 'scheduled', 'paused', 'ended'].includes(c.status) && <button className="btn bg-mist dark:bg-neutral-700" onClick={() => setOpen(open === 'relatorio' ? null : 'relatorio')}>Relatório</button>}
        {c.status === 'active' && <button className="btn bg-mist dark:bg-neutral-700" onClick={() => pause.mutate(true)}><Pause size={14} /> Pausar</button>}
        {c.status === 'paused' && <button className="btn bg-mist dark:bg-neutral-700" onClick={() => pause.mutate(false)}><Play size={14} /> Retomar</button>}
        {['active', 'ended', 'paused'].includes(c.status) && <button className="btn bg-mist dark:bg-neutral-700" disabled={renew.isPending} onClick={() => renew.mutate()}><RefreshCw size={14} /> Renovar</button>}
      </div>
      {open === 'pecas' && <Creatives c={c} editable={editable} />}
      {open === 'pagar' && <Checkout c={c} />}
      {open === 'relatorio' && <ReportView id={c.id} />}
    </li>
  )
}

function Creatives({ c, editable }: { c: Campaign; editable: boolean }) {
  const qc = useQueryClient()
  const [f, setF] = useState({ format: 'banner', title: '', body: '', link_url: '', coupon_code: '' })
  const [image, setImage] = useState<File | null>(null)
  const add = useMutation({
    mutationFn: () => {
      const form = new FormData()
      Object.entries(f).forEach(([k, v]) => { if (v) form.append(k, String(v)) })
      if (image) form.append('image', image)
      return apiUpload(`/advertiser/campaigns/${c.id}/creatives`, form)
    },
    onSuccess: () => { setF({ ...f, title: '', body: '', link_url: '', coupon_code: '' }); setImage(null); qc.invalidateQueries({ queryKey: ['advertiser', 'campaigns'] }) },
  })
  const remove = useMutation({ mutationFn: (id: number) => api(`/advertiser/creatives/${id}`, { method: 'DELETE' }), onSuccess: () => qc.invalidateQueries({ queryKey: ['advertiser', 'campaigns'] }) })

  return (
    <div className="mt-3 space-y-3 border-t pt-3">
      <ul className="space-y-2">
        {c.creatives.map((cr) => (
          <li key={cr.id} className="flex items-center gap-3 text-sm">
            {cr.image_url && <img src={cr.image_url} alt="" className="size-12 rounded object-cover" />}
            <span className="min-w-0 flex-1"><b>{cr.title}</b> <span className="text-xs text-neutral-500">({cr.format} · {STATUS_LABEL[cr.review_status] ?? cr.review_status})</span></span>
            {editable && <button aria-label="Remover peça" onClick={() => remove.mutate(cr.id)}><Trash2 size={16} /></button>}
          </li>
        ))}
      </ul>
      {editable && (
        <form onSubmit={(e: FormEvent) => { e.preventDefault(); add.mutate() }} className="space-y-2">
          <select className="field" value={f.format} onChange={(e) => setF({ ...f, format: e.target.value })}>
            <option value="banner">Banner (imagem + título)</option>
            <option value="card">Card patrocinado (texto)</option>
            <option value="coupon">Cupom de desconto</option>
            <option value="offer">Oferta (produto e preço no texto)</option>
            <option value="radio_spot">Patrocínio da rádio (texto)</option>
          </select>
          <input className="field" required maxLength={80} placeholder="Título" value={f.title} onChange={(e) => setF({ ...f, title: e.target.value })} />
          <textarea className="field" maxLength={280} placeholder="Texto (opcional)" value={f.body} onChange={(e) => setF({ ...f, body: e.target.value })} />
          <input className="field" type="url" placeholder="Link (https://… ou WhatsApp)" value={f.link_url} onChange={(e) => setF({ ...f, link_url: e.target.value })} />
          {f.format === 'coupon' && <input className="field" required placeholder="Código do cupom" value={f.coupon_code} onChange={(e) => setF({ ...f, coupon_code: e.target.value })} />}
          <label className="block text-sm">Imagem (JPG, PNG ou WebP até 2 MB)<input className="mt-1 block" type="file" accept="image/jpeg,image/png,image/webp" onChange={(e) => setImage(e.target.files?.[0] ?? null)} /></label>
          {add.error && <p role="alert" className="text-sm text-red-600">{(add.error as ApiError).message}</p>}
          <button className="btn bg-mist dark:bg-neutral-700 w-full" disabled={add.isPending}>Adicionar peça</button>
        </form>
      )}
    </div>
  )
}

function Checkout({ c }: { c: Campaign }) {
  const qc = useQueryClient()
  const [payment, setPayment] = useState<Payment | null>(null)
  const pay = useMutation({
    mutationFn: (method: 'pix' | 'boleto' | 'card') => api<{ data: Payment }>(`/advertiser/campaigns/${c.id}/checkout`, { method: 'POST', body: { method } }),
    onSuccess: (r) => { setPayment(r.data); qc.invalidateQueries({ queryKey: ['advertiser'] }) },
  })
  const copy = (t: string) => void navigator.clipboard?.writeText(t)

  if (payment) return (
    <div className="mt-3 space-y-2 border-t pt-3 text-sm">
      {payment.provider === 'sandbox' && <p className="rounded bg-amber-100 p-2 text-amber-900">Ambiente de testes: este código não é pagável.</p>}
      {payment.pix_qr_base64 && <img src={`data:image/png;base64,${payment.pix_qr_base64}`} alt="QR Code Pix" className="mx-auto size-48" />}
      {payment.pix_copy_paste && <button className="btn bg-mist dark:bg-neutral-700 w-full" onClick={() => copy(payment.pix_copy_paste!)}><Copy size={14} /> Copiar Pix copia e cola</button>}
      {payment.boleto_barcode && <button className="btn bg-mist dark:bg-neutral-700 w-full font-mono text-xs" onClick={() => copy(payment.boleto_barcode!)}><Copy size={14} /> {payment.boleto_barcode}</button>}
      {payment.boleto_url && <a className="btn bg-mist dark:bg-neutral-700 w-full" href={payment.boleto_url} target="_blank" rel="noopener noreferrer">Abrir boleto</a>}
      {payment.checkout_url && <a className="btn-primary w-full" href={payment.checkout_url} target="_blank" rel="noopener noreferrer">Pagar com cartão</a>}
      <p>Depois da confirmação do pagamento, a campanha vai para análise e entra no ar na data de início.</p>
    </div>
  )

  return (
    <div className="mt-3 grid grid-cols-3 gap-2 border-t pt-3">
      <button className="btn bg-mist dark:bg-neutral-700" disabled={pay.isPending} onClick={() => pay.mutate('pix')}>Pix</button>
      <button className="btn bg-mist dark:bg-neutral-700" disabled={pay.isPending} onClick={() => pay.mutate('boleto')}>Boleto</button>
      <button className="btn bg-mist dark:bg-neutral-700" disabled={pay.isPending} onClick={() => pay.mutate('card')}>Cartão</button>
      {pay.error && <p role="alert" className="col-span-3 text-sm text-red-600">{(pay.error as ApiError).message}</p>}
    </div>
  )
}

function ReportView({ id }: { id: number }) {
  const q = useQuery({ queryKey: ['advertiser', 'report', id], queryFn: () => api<Report>(`/advertiser/campaigns/${id}/report`) })
  if (q.isLoading) return <Loading />
  const r = q.data
  if (!r) return null
  const max = Math.max(1, ...r.data.map((d) => d.impressions))
  return (
    <div className="mt-3 border-t pt-3 text-sm">
      <dl className="grid grid-cols-3 gap-2 text-center">
        <div><dt className="text-xs text-neutral-500">Exibições</dt><dd className="text-lg font-bold">{r.totals.impressions.toLocaleString('pt-BR')}</dd></div>
        <div><dt className="text-xs text-neutral-500">Cliques</dt><dd className="text-lg font-bold">{r.totals.clicks.toLocaleString('pt-BR')}</dd></div>
        <div><dt className="text-xs text-neutral-500">Taxa de clique</dt><dd className="text-lg font-bold">{r.totals.ctr.toLocaleString('pt-BR')}%</dd></div>
      </dl>
      <ul className="mt-3 space-y-1" aria-label="Exibições por dia">
        {r.data.map((d) => (
          <li key={d.day} className="flex items-center gap-2 text-xs">
            <span className="w-12">{new Date(d.day + 'T12:00').toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit' })}</span>
            <span className="h-2 rounded bg-brand" style={{ width: `${(d.impressions / max) * 60}%` }} />
            <span>{d.impressions} · {d.clicks} cliques</span>
          </li>
        ))}
      </ul>
    </div>
  )
}

function Invoices() {
  const q = useQuery({ queryKey: ['advertiser', 'invoices'], queryFn: () => api<{ data: Invoice[] }>('/advertiser/invoices') })
  if (q.isLoading) return <Loading />
  if (!q.data?.data.length) return <p className="surface p-4 text-sm">Nenhuma fatura ainda.</p>
  return (
    <ul className="space-y-2">
      {q.data.data.map((i) => (
        <li key={i.id} className="surface flex items-center justify-between p-3 text-sm">
          <span><b>{brl(i.amount_cents)}</b><span className="block text-xs text-neutral-500">{i.description ?? `Fatura #${i.id}`} · vence {dateBR(i.due_on)}</span></span>
          <span className="chip">{STATUS_LABEL[i.status] ?? i.status}</span>
        </li>
      ))}
    </ul>
  )
}

import { useEffect, useMemo, useState, type FormEvent, type ReactNode } from 'react'
import { Link, NavLink, useNavigate } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import {
  AlertTriangle, Camera, Check, CheckCircle2, Circle, Eye, ImagePlus, Inbox, Loader2, MapPin, MessagesSquare, Send, X,
} from 'lucide-react'
import { api } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { Avatar, Empty, ErrorNote, Field, LoginHint, Stars } from '@/components/Bits'
import { IbgeLocation, type IbgeValue } from '@/components/IbgeLocation'
import { AvailableButton } from '@/components/Availability'
import { Photo } from '@/components/Photo'
import { UploadButton } from '@/components/Upload'
import { ago, areaIcon, brl, parseMoney, useCatalog, useMe, when } from '@/lib'
import type { Lead, MyProfile, Order, Quote, Review } from '@/types'

/** Moldura do painel com as abas. */
export function Shell({ title, children }: { title: string; children: ReactNode }) {
  const token = useAuthStore((s) => s.token)
  const me = useMe()
  const counts = me.data?.data.counts
  useEffect(() => { document.title = `${title} | Painel · Profissionais da Quebrada` }, [title])
  if (!token) return <div className="px-4 py-16"><LoginHint text="Entre para abrir o painel do profissional." /></div>
  const p = me.data?.data.profile
  const tab = ({ isActive }: { isActive: boolean }) => `relative shrink-0 rounded-full px-3 py-1.5 text-sm font-bold ${isActive ? 'bg-ink text-brand' : 'bg-white hover:bg-black/5'}`
  const n = (x?: number) => (x ? <span className="ml-1 rounded-full bg-[#dc3c3d] px-1.5 text-[11px] text-white">{x}</span> : null)
  return (
    <div className="mx-auto max-w-6xl px-3 py-6 sm:px-4">
      {p && (
        <nav aria-label="Painel" className="-mx-3 mb-5 flex gap-2 overflow-x-auto px-3 pb-1">
          <NavLink to="/painel" end className={tab}>Resumo</NavLink>
          <NavLink to="/painel/pedidos" className={tab}>Pedidos na área{n(counts?.leads)}</NavLink>
          <NavLink to="/painel/propostas" className={tab}>Propostas</NavLink>
          <NavLink to="/painel/servicos" className={tab}>Contratações{n(counts?.orders_pending)}</NavLink>
          <NavLink to="/painel/agenda" className={tab}>Agenda</NavLink>
          <NavLink to="/painel/precos" className={tab}>Preços</NavLink>
          <NavLink to="/painel/portfolio" className={tab}>Portfólio</NavLink>
          <NavLink to="/painel/perfil" className={tab}>Perfil</NavLink>
          <NavLink to="/painel/curriculo" className={tab}>Currículo</NavLink>
          <NavLink to="/painel/selos" className={tab}>Selos</NavLink>
          <NavLink to="/painel/avaliacoes" className={tab}>Avaliações</NavLink>
          <NavLink to="/painel/plano" className={tab}>Plano</NavLink>
        </nav>
      )}
      <h1 className="mb-5 text-3xl font-black tracking-tight">{title}</h1>
      {me.isLoading ? <div className="h-40 animate-pulse rounded-3xl bg-white" /> : children}
    </div>
  )
}

export const card = 'rounded-3xl bg-white p-5 shadow-[var(--shadow-fluent)]'

/** Cadastro e edição do perfil profissional. */
export function ProfileEditor({ p }: { p: MyProfile | null }) {
  const c = useCatalog()
  const qc = useQueryClient()
  const navigate = useNavigate()
  const [f, setF] = useState(() => ({
    kind: p?.kind ?? 'person', name: p?.name ?? '', headline: p?.headline ?? '', bio: p?.bio ?? '', categories: p?.categories ?? [] as number[], main_category_id: p?.main_category_id ?? null as number | null,
    service_radius_km: p?.service_radius_km ?? 15,
    serves_remote: p?.serves_remote ?? false, socials: { ...(p?.socials ?? {}) } as Record<string, string>, years_experience: p?.years_experience != null ? String(p.years_experience) : '', whatsapp: p?.whatsapp ?? '', show_whatsapp: p?.show_whatsapp ?? false,
    status: (p?.status === 'paused' ? 'paused' : 'active') as 'active' | 'paused', adult: false, accept_rules: false,
  }))
  const [loc, setLoc] = useState<IbgeValue>(() => ({
    municipality_id: p?.municipality_id ?? null, city: p?.municipality && p.uf ? { name: p.municipality, uf: p.uf } : null,
    region_id: p?.administrative_region_id ? String(p.administrative_region_id) : '', neighborhood: p?.neighborhood ?? '', gps: p?.gps ? { lat: p.gps.lat, lng: p.gps.lng } : null,
  }))
  const [openArea, setOpenArea] = useState<string | null>(null)
  const all = useMemo(() => c?.areas.flatMap((a) => a.children) ?? [], [c])
  const save = useMutation({
    mutationFn: () => api('/profissionais/me/profile', { method: 'PUT', body: { ...f, municipality_id: loc.municipality_id, administrative_region_id: loc.region_id ? Number(loc.region_id) : null, neighborhood: loc.neighborhood || null,
      lat: loc.gps ? Number(loc.gps.lat.toFixed(5)) : null, lng: loc.gps ? Number(loc.gps.lng.toFixed(5)) : null, years_experience: f.years_experience ? Number(f.years_experience) : null, whatsapp: f.whatsapp || null } }),
    onSuccess: () => { void qc.invalidateQueries({ queryKey: ['pros-me'] }); if (!p) navigate('/painel') },
  })
  const toggleCat = (id: number) => setF((x) => {
    const has = x.categories.includes(id)
    const categories = has ? x.categories.filter((y) => y !== id) : x.categories.length >= 8 ? x.categories : [...x.categories, id]
    return { ...x, categories, main_category_id: categories.includes(x.main_category_id ?? -1) ? x.main_category_id : categories[0] ?? null }
  })
  return (
    <form onSubmit={(e: FormEvent) => { e.preventDefault(); save.mutate() }} className="space-y-5">
      {p && (
        <section className={card}>
          <h2 className="mb-3 text-lg font-black">Fotos</h2>
          <div className="flex flex-wrap items-center gap-4">
            <Avatar photo={p.avatar} name={p.name} size={88} className="size-[88px]" />
            <div className="space-y-2">
              <UploadButton url="/profissionais/me/photo" fields={{ role: 'avatar' }} onDone={() => setTimeout(() => void qc.invalidateQueries({ queryKey: ['pros-me'] }), 2500)}><Camera size={16} /> Trocar foto do perfil</UploadButton>
              <UploadButton url="/profissionais/me/photo" fields={{ role: 'cover' }} onDone={() => setTimeout(() => void qc.invalidateQueries({ queryKey: ['pros-me'] }), 2500)}><ImagePlus size={16} /> {p.cover ? 'Trocar capa' : 'Pôr capa'}</UploadButton>
              {p.avatar_status === 'processing' && <p className="text-xs text-neutral-500">Processando a foto…</p>}
            </div>
          </div>
          <p className="mt-2 text-xs text-neutral-500">Foto de rosto bem iluminada passa confiança. Perfis com foto aparecem antes na busca.</p>
        </section>
      )}
      <section className={`${card} space-y-4`}>
        <h2 className="text-lg font-black">Quem é você</h2>
        <div className="flex gap-2">{[['person', 'Pessoa (autônomo)'], ['company', 'Empresa / MEI']].map(([k, l]) => <button type="button" key={k} onClick={() => setF({ ...f, kind: k as 'person' | 'company' })} className={`chip ${f.kind === k ? 'chip-active' : ''}`}>{l}</button>)}</div>
        <Field label={f.kind === 'company' ? 'Nome da empresa *' : 'Seu nome profissional *'}><input required minLength={3} maxLength={100} value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} className="field" /></Field>
        <Field label="Chamada" hint="Uma frase que resume seu trabalho. Ex.: Eletricista residencial, atendo no mesmo dia"><input maxLength={140} value={f.headline} onChange={(e) => setF({ ...f, headline: e.target.value })} className="field" /></Field>
        <Field label="Sobre você" hint="Experiência, como trabalha, o que está incluso, formas de pagamento. Sem links e sem pedir pagamento adiantado."><textarea maxLength={3000} rows={6} value={f.bio} onChange={(e) => setF({ ...f, bio: e.target.value })} className="field min-h-36 py-2" /></Field>
        <div className="grid gap-3 sm:grid-cols-2">
          <Field label="Anos de experiência"><input inputMode="numeric" maxLength={2} value={f.years_experience} onChange={(e) => setF({ ...f, years_experience: e.target.value.replace(/\D/g, '') })} className="field" /></Field>
        </div>
      </section>
      <section className={`${card} space-y-4`}>
        <h2 className="text-lg font-black">Contato e redes sociais</h2>
        <Field label="WhatsApp" hint="Aparece no seu perfil como o botão verde “Chamar no WhatsApp”: quem tocar já abre a conversa com você, com uma mensagem pronta. Deixe vazio se não quiser.">
          <input inputMode="tel" maxLength={20} value={f.whatsapp} onChange={(e) => setF({ ...f, whatsapp: e.target.value })} placeholder="(61) 9 9999-9999" className="field" />
        </Field>
        {p && f.whatsapp && <p className="text-xs text-neutral-500">{p.whatsapp_clicks} clique(s) no seu botão de WhatsApp.</p>}
        <div>
          <p className="label">Redes sociais</p>
          <p className="mb-2 text-xs text-neutral-500">Cole o link do seu perfil ou só o @usuário. Aceitamos só estas redes (outros links não aparecem, para evitar golpe).</p>
          <div className="grid gap-2 sm:grid-cols-2">{c && (Object.entries(c.socials) as [string, string][]).map(([k, label]) => (
            <label key={k} className="flex items-center gap-2"><span className="w-28 shrink-0 text-sm font-semibold">{label}</span><input value={f.socials[k] ?? ''} onChange={(e) => setF({ ...f, socials: { ...f.socials, [k]: e.target.value } })} placeholder="@seuperfil" maxLength={200} className="field min-h-10 text-sm" /></label>
          ))}</div>
        </div>
      </section>
      <section className={`${card} space-y-3`}>
        <h2 className="text-lg font-black">O que você faz <span className="text-sm font-semibold text-neutral-500">({f.categories.length}/8)</span></h2>
        <p className="text-sm text-neutral-600">Escolha os serviços. O marcado com ★ é o principal. Serviços regulamentados pedem o registro no conselho (em "Selos").</p>
        {f.categories.length > 0 && <div className="flex flex-wrap gap-2">{f.categories.map((id) => { const s = all.find((x) => x.id === id); return s && <span key={id} className="chip chip-active gap-1"><button type="button" onClick={() => setF({ ...f, main_category_id: id })} aria-label={`Tornar ${s.name} o principal`} className={f.main_category_id === id ? 'text-brand' : 'text-neutral-400'}>★</button>{s.name}<button type="button" onClick={() => toggleCat(id)} aria-label={`Tirar ${s.name}`}><X size={14} /></button></span> })}</div>}
        <div className="grid gap-2 sm:grid-cols-2">{c?.areas.map((a) => { const I = areaIcon(a.icon); const open = openArea === a.slug; return (
          <div key={a.slug} className={`rounded-2xl border ${open ? 'border-ink' : 'border-black/10'}`}>
            <button type="button" onClick={() => setOpenArea(open ? null : a.slug)} aria-expanded={open} className="flex w-full items-center gap-2 p-3 text-left font-bold"><I size={18} /> {a.name}<span className="ml-auto text-xs text-neutral-500">{a.children.filter((x) => f.categories.includes(x.id)).length || ''}</span></button>
            {open && <div className="flex flex-wrap gap-1.5 px-3 pb-3">{a.children.map((s) => <button type="button" key={s.id} onClick={() => toggleCat(s.id)} className={`chip ${f.categories.includes(s.id) ? 'chip-active' : ''}`}>{s.name}{s.council && <span className="ml-1 text-[10px] opacity-70">{s.council}</span>}</button>)}</div>}
          </div>
        ) })}</div>
      </section>
      <section className={`${card} space-y-4`}>
        <h2 className="text-lg font-black">Onde você atende</h2>
        <IbgeLocation value={loc} onChange={setLoc} gpsLabel="Posição GPS de onde você sai para atender"
          gpsHelp="Use o GPS no seu endereço de trabalho (casa, oficina, salão). Com ele, você recebe os pedidos realmente perto e aparece em 'Perto de mim'. O ponto fica guardado com ~100 m de precisão e nunca aparece para ninguém: o cliente vê só o bairro e a distância." />
        <label className="block"><span className="label">Atendo até {f.service_radius_km} km daqui</span><input type="range" min={1} max={80} value={f.service_radius_km} onChange={(e) => setF({ ...f, service_radius_km: Number(e.target.value) })} className="w-full accent-ink" /></label>
        <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={f.serves_remote} onChange={(e) => setF({ ...f, serves_remote: e.target.checked })} className="size-4 accent-ink" /> Também atendo online / a distância</label>
      </section>
      {p && (
        <section className={card}>
          <h2 className="text-lg font-black">Situação do perfil</h2>
          <div className="mt-2 flex gap-2">{[['active', 'Ativo (recebe pedidos)'], ['paused', 'Pausado (férias, agenda cheia)']].map(([k, l]) => <button type="button" key={k} onClick={() => setF({ ...f, status: k as 'active' | 'paused' })} className={`chip ${f.status === k ? 'chip-active' : ''}`}>{l}</button>)}</div>
        </section>
      )}
      {!p && (
        <section className={`${card} space-y-2`}>
          <label className="flex items-start gap-2 text-sm"><input type="checkbox" required checked={f.adult} onChange={(e) => setF({ ...f, adult: e.target.checked })} className="mt-0.5 size-4 accent-ink" /> Tenho 18 anos ou mais.</label>
          <label className="flex items-start gap-2 text-sm"><input type="checkbox" required checked={f.accept_rules} onChange={(e) => setF({ ...f, accept_rules: e.target.checked })} className="mt-0.5 size-4 accent-ink" /> Li e aceito as <Link to="/regras" target="_blank" className="underline">regras</Link>: não cobro taxa adiantada, não ofereço serviço proibido e só anuncio serviço regulamentado com registro.</label>
        </section>
      )}
      <ErrorNote error={save.error} />
      {save.isSuccess && p && <p role="status" className="flex items-center gap-1 text-sm font-bold text-ok"><Check size={16} /> Perfil salvo.</p>}
      <button disabled={save.isPending || f.categories.length === 0 || !loc.municipality_id} className="btn-dark w-full sm:w-auto">{save.isPending && <Loader2 size={18} className="animate-spin" />} {p ? 'Salvar perfil' : 'Criar meu perfil grátis'}</button>
    </form>
  )
}

export function PanelHome() {
  const me = useMe().data?.data
  const p = me?.profile
  if (me && !p) return <Shell title="Seja profissional"><p className="mb-5 max-w-2xl text-neutral-700">Crie seu perfil grátis em poucos minutos. Depois você recebe pedidos da sua região, manda propostas e pode publicar preços e agenda.</p><ProfileEditor p={null} /></Shell>
  if (!p) return <Shell title="Meu painel"><div /></Shell>
  const checks: [boolean, string, string][] = [
    [!!p.avatar, 'Foto do perfil', '/painel/perfil'], [!!p.bio && p.bio.length > 80, 'Texto "Sobre você"', '/painel/perfil'], [p.portfolio.length >= 3, 'Pelo menos 3 fotos no portfólio', '/painel/portfolio'],
    [p.document.status === 'verified', 'Documento conferido (selo verde)', '/painel/selos'], [p.needs_license.every((x) => x.ok), 'Registro profissional conferido (se precisar)', '/painel/selos'],
  ]
  const done = checks.filter((c) => c[0]).length
  const c = me.counts
  return (
    <Shell title={`Olá, ${p.name.split(' ')[0]}!`}>
      {p.status === 'suspended' && <p className="mb-4 flex items-start gap-2 rounded-2xl bg-red-50 p-4 text-sm text-red-800"><AlertTriangle size={18} className="shrink-0" /> Perfil suspenso pela moderação{p.suspended_reason ? `: ${p.suspended_reason}` : ''}. Fale com a equipe.</p>}
      {p.status === 'paused' && <p className="mb-4 rounded-2xl bg-mist p-4 text-sm">Perfil pausado: não aparece na busca nem recebe pedidos. Ative em <Link to="/painel/perfil" className="underline">Perfil</Link>.</p>}
      {p.status === 'active' && (me.availability?.available ? (
        <p className="mb-5 rounded-3xl bg-[#e6f4ea] p-5 font-bold text-ok">Você está disponível: clientes por perto veem "Disponível agora" no seu perfil e os pedidos chegam pela sua posição atual. Para parar, use "Ficar indisponível" na faixa verde do topo.</p>
      ) : (
        <section className={`${card} mb-5 flex flex-wrap items-center gap-4`}>
          <div className="min-w-0 flex-1"><h2 className="text-xl font-black">Pronto para atender agora?</h2><p className="text-sm text-neutral-600">Fique disponível para aparecer em "Disponível agora" e receber pedidos pela distância real. Usa a localização do aparelho enquanto você estiver disponível.</p></div>
          <div className="w-full sm:w-64"><AvailableButton big /></div>
        </section>
      ))}
      <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
        {[[Inbox, 'Pedidos na área', c.leads, '/painel/pedidos'], [Send, 'Contratações para aceitar', c.orders_pending, '/painel/servicos'], [MessagesSquare, 'Mensagens não lidas', c.unread, '/mensagens'], [Eye, 'Visitas no perfil', p.views, p.url_path]].map(([I, l, v, to]) => {
          const Icon = I as typeof Inbox
          return <Link key={l as string} to={to as string} className={`${card} hover:-translate-y-0.5`}><Icon size={22} /><p className="mt-2 text-3xl font-black tabular-nums">{Number(v).toLocaleString('pt-BR')}</p><p className="text-sm text-neutral-600">{l as string}</p></Link>
        })}
      </div>
      <div className="mt-5 grid gap-5 md:grid-cols-2">
        <section className={card}>
          <h2 className="text-lg font-black">Perfil completo: {done} de {checks.length}</h2>
          <div className="mt-2 h-2 overflow-hidden rounded-full bg-mist"><div className="h-full rounded-full bg-ok" style={{ width: `${(done / checks.length) * 100}%` }} /></div>
          <ul className="mt-3 space-y-2 text-sm">{checks.map(([ok, l, to]) => <li key={l}><Link to={to} className="flex items-center gap-2 hover:underline">{ok ? <CheckCircle2 size={18} className="text-ok" /> : <Circle size={18} className="text-neutral-400" />}{l}</Link></li>)}</ul>
          <p className="mt-3 text-xs text-neutral-500">Perfil completo aparece antes na busca e recebe mais contratações.</p>
        </section>
        <section className={card}>
          <h2 className="text-lg font-black">Sua reputação</h2>
          <div className="mt-2 flex items-center gap-3">{p.reviews > 0 ? <><span className="text-4xl font-black">{p.rating.toFixed(1).replace('.', ',')}</span><Stars value={p.rating} label={false} /><span className="text-sm text-neutral-600">{p.reviews} avaliações</span></> : <span className="text-sm text-neutral-600">Ainda sem avaliações. Elas chegam quando o cliente confirma o serviço.</span>}</div>
          <p className="mt-2 text-sm">{p.jobs_done} serviços concluídos pela plataforma.</p>
          <div className="mt-4 flex flex-wrap gap-2"><Link to={p.url_path} className="btn-ghost border border-black/10"><Eye size={16} /> Ver meu perfil público</Link><Link to="/painel/plano" className="btn-ghost border border-black/10">{me.billing.billing_enabled ? `${me.billing.plan?.name ?? 'Plano'} · ${me.billing.credits} créditos` : 'Plano: gratuito'}</Link></div>
        </section>
      </div>
    </Shell>
  )
}

export function ProfilePage() {
  const p = useMe().data?.data.profile
  return <Shell title="Meu perfil">{p ? <ProfileEditor key={p.id} p={p} /> : <Link to="/painel" className="btn-dark">Criar perfil</Link>}</Shell>
}

/** Pedidos abertos na área do profissional, com o formulário de proposta. */
function QuoteForm({ lead, billing, onDone }: { lead: Lead; billing: boolean; onDone: () => void }) {
  const c = useCatalog()
  const [f, setF] = useState({ message: '', price: '', price_type: 'fixed', available_from: '', duration_days: '' })
  const send = useMutation({ mutationFn: () => api('/profissionais/me/leads/' + lead.id + '/quote', { method: 'POST', body: { message: f.message, price_cents: f.price_type === 'visit' ? (parseMoney(f.price) ?? null) : parseMoney(f.price), price_type: f.price_type, available_from: f.available_from || null, duration_days: f.duration_days ? Number(f.duration_days) : null } }), onSuccess: onDone })
  return (
    <form onSubmit={(e: FormEvent) => { e.preventDefault(); send.mutate() }} className="mt-3 space-y-3 rounded-2xl bg-mist p-4">
      <Field label="Sua proposta *" hint="O que está incluso, como você faz, material, garantia. Sem links e sem pedir pagamento adiantado."><textarea required minLength={20} maxLength={2000} rows={4} value={f.message} onChange={(e) => setF({ ...f, message: e.target.value })} className="field min-h-24 py-2" /></Field>
      <div className="grid gap-3 sm:grid-cols-4">
        <Field label="Tipo de preço"><select value={f.price_type} onChange={(e) => setF({ ...f, price_type: e.target.value })} className="field">{c && Object.entries(c.quote_price_types).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></Field>
        <Field label={f.price_type === 'visit' ? 'Valor da visita (opcional)' : 'Valor *'}><input required={f.price_type !== 'visit'} inputMode="decimal" value={f.price} onChange={(e) => setF({ ...f, price: e.target.value })} placeholder="R$" className="field" /></Field>
        <Field label="Posso começar"><input type="date" value={f.available_from} min={new Date().toISOString().slice(0, 10)} onChange={(e) => setF({ ...f, available_from: e.target.value })} className="field" /></Field>
        <Field label="Leva (dias)"><input inputMode="numeric" value={f.duration_days} onChange={(e) => setF({ ...f, duration_days: e.target.value.replace(/\D/g, '') })} className="field" /></Field>
      </div>
      <ErrorNote error={send.error} />
      <div className="flex flex-wrap items-center gap-3"><button disabled={send.isPending} className="btn-dark"><Send size={16} /> Enviar proposta</button>{billing && (lead.credit_cost ?? 0) > 0 && <span className="text-xs text-neutral-600">Usa uma proposta do plano ou {lead.credit_cost} crédito(s).</span>}</div>
    </form>
  )
}

export function LeadsPage() {
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['leads'], queryFn: () => api<{ data: Lead[]; meta: { paused?: boolean; billing?: { billing_enabled: boolean; quotes_used: number; quotes_included: number | null; credits: number } } }>('/profissionais/me/leads'), refetchInterval: 60_000 })
  const [open, setOpen] = useState<number | null>(null)
  const b = q.data?.meta.billing
  return (
    <Shell title="Pedidos na sua área">
      {b?.billing_enabled && <p className="mb-4 rounded-2xl bg-white p-3 text-sm shadow-[var(--shadow-fluent)]">Propostas do plano neste período: <b>{b.quotes_used}{b.quotes_included != null ? ` de ${b.quotes_included}` : ''}</b> · Créditos: <b>{b.credits}</b> · <Link to="/painel/plano" className="underline">Plano e créditos</Link></p>}
      {q.data?.meta.paused && <Empty title="Seu perfil está pausado ou suspenso."><Link to="/painel/perfil" className="underline">Ativar perfil</Link></Empty>}
      {q.data && !q.data.meta.paused && q.data.data.length === 0 && <Empty title="Nenhum pedido aberto na sua área agora."><p>Avisamos aqui e no celular quando chegar. Para receber mais: aumente o raio de atendimento e confira os serviços do perfil.</p></Empty>}
      <ul className="space-y-3">{q.data?.data.map((l) => (
        <li key={l.id} className={card}>
          <div className="flex flex-wrap items-center gap-2 text-xs">
            {l.direct && <span className="rounded-full bg-brand px-2 py-0.5 font-extrabold">Pedido direto para você</span>}
            <span className="rounded-full bg-mist px-2 py-0.5 font-bold">{l.category}</span><span className="font-bold">{l.urgency_label}</span><span className="text-neutral-500">{ago(l.created_at)}</span>
            <span className="text-neutral-500">· {l.quotes_count}/{l.max_quotes} propostas</span>
          </div>
          <p className="mt-1 text-lg font-black">{l.title}</p>
          <p className="whitespace-pre-line text-sm text-neutral-700">{l.description}</p>
          {Object.keys(l.answers).length > 0 && <dl className="mt-1 flex flex-wrap gap-x-4 text-sm">{Object.entries(l.answers).map(([k, v]) => <div key={k}><dt className="inline text-neutral-500">{k}: </dt><dd className="inline font-semibold">{v}</dd></div>)}</dl>}
          {l.photos.length > 0 && <div className="mt-2 flex gap-2 overflow-x-auto">{l.photos.map((ph) => <Photo key={ph.id} photo={ph} sizes="100px" className="size-24 shrink-0 rounded-xl" />)}</div>}
          <p className="mt-2 flex flex-wrap items-center gap-x-3 text-sm text-neutral-600"><span className="inline-flex items-center gap-1"><MapPin size={14} /> {[l.neighborhood, l.region, l.municipality].filter(Boolean).join(', ')}{l.distance_km != null ? ` · ~${l.distance_km} km` : ''}</span>{l.budget_cents ? <span>Orçamento do cliente: <b>{brl(l.budget_cents)}</b></span> : null}{l.remote_ok && <span>Aceita online</span>}<span>Cliente: {l.client_first_name}</span></p>
          {open === l.id ? <QuoteForm lead={l} billing={!!b?.billing_enabled} onDone={() => { setOpen(null); void qc.invalidateQueries({ queryKey: ['leads'] }); void qc.invalidateQueries({ queryKey: ['pros-me'] }) }} />
            : <button onClick={() => setOpen(l.id)} className="btn-primary mt-3"><Send size={16} /> Mandar proposta</button>}
        </li>
      ))}</ul>
    </Shell>
  )
}

export function QuotesPage() {
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['my-quotes'], queryFn: () => api<{ data: (Quote & { request: Lead | null; charged: string; credits_spent: number; thread_id: number | null })[] }>('/profissionais/me/quotes') })
  const withdraw = useMutation({ mutationFn: (id: number) => api(`/profissionais/me/quotes/${id}/withdraw`, { method: 'POST' }), onSuccess: () => qc.invalidateQueries({ queryKey: ['my-quotes'] }) })
  const label: Record<string, string> = { sent: 'Enviada', viewed: 'Vista pelo cliente', accepted: 'Contratado!', declined: 'Não escolhida', withdrawn: 'Retirada' }
  return (
    <Shell title="Minhas propostas">
      {q.data?.data.length === 0 && <Empty title="Você ainda não mandou propostas."><Link to="/painel/pedidos" className="underline">Ver pedidos na área</Link></Empty>}
      <ul className="space-y-3">{q.data?.data.map((x) => (
        <li key={x.id} className={`${card} flex flex-wrap items-start gap-3`}>
          <div className="min-w-0 flex-1">
            <p className={`text-xs font-extrabold uppercase tracking-wide ${x.status === 'accepted' ? 'text-ok' : 'text-neutral-500'}`}>{label[x.status] ?? x.status}</p>
            <p className="font-black">{x.request?.title}</p>
            <p className="text-sm text-neutral-600">{x.request?.category} · {x.request?.municipality} · {ago(x.created_at)} · {x.price_cents ? brl(x.price_cents) : x.price_label}{x.charged === 'credits' ? ` · ${x.credits_spent} crédito(s)` : ''}</p>
          </div>
          <div className="flex gap-2">{x.thread_id && <Link to={`/mensagens/${x.thread_id}`} className="btn-ghost min-h-10 border border-black/10"><MessagesSquare size={16} /> Conversa</Link>}{['sent', 'viewed'].includes(x.status) && <button onClick={() => withdraw.mutate(x.id)} className="btn-ghost min-h-10 text-alert">Retirar</button>}</div>
        </li>
      ))}</ul>
    </Shell>
  )
}

export function ProOrdersPage() {
  const qc = useQueryClient()
  const [status, setStatus] = useState('')
  const q = useQuery({ queryKey: ['pro-orders', status], queryFn: () => api<{ data: Order[] }>(`/profissionais/me/orders${status ? `?status=${status}` : ''}`) })
  const act = useMutation({ mutationFn: ({ id, action, reason }: { id: number; action: string; reason?: string }) => api(`/profissionais/me/orders/${id}/${action}`, { method: 'POST', body: { reason } }), onSuccess: () => { void qc.invalidateQueries({ queryKey: ['pro-orders'] }); void qc.invalidateQueries({ queryKey: ['pros-me'] }) } })
  return (
    <Shell title="Contratações">
      <div className="mb-4 flex flex-wrap gap-2">{[['', 'Todas'], ['requested', 'Para aceitar'], ['accepted', 'Combinadas'], ['done', 'Concluídas'], ['cancelled', 'Canceladas']].map(([k, l]) => <button key={k} onClick={() => setStatus(k)} className={`chip ${status === k ? 'chip-active' : ''}`}>{l}</button>)}</div>
      <ErrorNote error={act.error} />
      {q.data?.data.length === 0 && <Empty title="Nada por aqui." />}
      <ul className="space-y-3">{q.data?.data.map((o) => (
        <li key={o.id} className={`${card} flex flex-wrap items-start gap-3`}>
          <div className="min-w-0 flex-1">
            <p className="text-xs font-extrabold uppercase tracking-wide text-neutral-500">{o.status_label}{o.source === 'booking' ? ' · agenda' : o.source === 'quote' ? ' · proposta' : ''}</p>
            <p className="font-black">{o.title}</p>
            <p className="text-sm text-neutral-600">Cliente: {o.client_first_name}{o.starts_at ? ` · ${when(o.starts_at)}` : ''}{o.price_cents ? ` · ${brl(o.price_cents)}` : ''}{o.municipality ? ` · ${o.municipality}` : ''}</p>
            {o.address && <p className="mt-1 text-sm"><b>Endereço:</b> {o.address}</p>}
            {o.details && <p className="mt-1 line-clamp-3 text-sm text-neutral-700">{o.details}</p>}
            {o.pro_done && o.status === 'accepted' && <p className="mt-1 text-xs text-neutral-500">Você marcou como feito. Esperando o cliente confirmar.</p>}
          </div>
          <div className="flex flex-wrap gap-2">
            {o.thread_id && <Link to={`/mensagens/${o.thread_id}`} className="btn-ghost min-h-10 border border-black/10"><MessagesSquare size={16} /> Conversa</Link>}
            {o.status === 'requested' && <><button onClick={() => act.mutate({ id: o.id, action: 'accept' })} className="btn-primary min-h-10"><Check size={16} /> Aceitar</button><button onClick={() => act.mutate({ id: o.id, action: 'decline', reason: prompt('Motivo (opcional)') ?? undefined })} className="btn-ghost min-h-10 border border-black/10">Recusar</button></>}
            {o.status === 'accepted' && !o.pro_done && <button onClick={() => act.mutate({ id: o.id, action: 'done' })} className="btn-dark min-h-10"><CheckCircle2 size={16} /> Marquei como feito</button>}
            {o.status === 'done' && <button onClick={() => void api(`/profissionais/me/orders/${o.id}/history`, { method: 'POST', body: { show: !o.in_history } }).then(() => qc.invalidateQueries({ queryKey: ['pro-orders'] }))} className="btn-ghost min-h-10 border border-black/10">{o.in_history === false ? 'Mostrar na linha do tempo' : 'Ocultar da linha do tempo'}</button>}
            {['requested', 'accepted'].includes(o.status) && <button onClick={() => { if (confirm('Cancelar esta contratação?')) act.mutate({ id: o.id, action: 'cancel', reason: prompt('Motivo (o cliente vê)') ?? undefined }) }} className="btn-ghost min-h-10 text-alert">Cancelar</button>}
          </div>
        </li>
      ))}</ul>
    </Shell>
  )
}

export function ReviewsPage() {
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['my-reviews'], queryFn: () => api<{ data: Review[] }>('/profissionais/me/reviews') })
  const [text, setText] = useState<Record<number, string>>({})
  const reply = useMutation({ mutationFn: (id: number) => api(`/profissionais/me/reviews/${id}/reply`, { method: 'POST', body: { reply: text[id] } }), onSuccess: () => qc.invalidateQueries({ queryKey: ['my-reviews'] }) })
  return (
    <Shell title="Avaliações">
      <p className="mb-4 text-sm text-neutral-600">Só quem contratou e confirmou o serviço avalia. Você pode responder com educação (a resposta fica pública), mas não apaga avaliação. Avaliação ofensiva ou falsa? Denuncie pela página do perfil.</p>
      <ErrorNote error={reply.error} />
      {q.data?.data.length === 0 && <Empty title="Ainda sem avaliações." />}
      <ul className="space-y-3">{q.data?.data.map((r) => (
        <li key={r.id} className={card}>
          <div className="flex flex-wrap items-center gap-2"><Stars value={r.rating} size="text-sm" /><b>{r.client}</b><span className="text-xs text-neutral-500">{r.service} · {ago(r.created_at)}</span>{r.status === 'hidden' && <span className="rounded bg-neutral-200 px-1.5 text-xs">oculta pela moderação</span>}</div>
          {r.comment && <p className="mt-2 whitespace-pre-line">{r.comment}</p>}
          {r.reply ? <p className="mt-2 rounded-xl bg-mist p-3 text-sm"><b>Sua resposta:</b> {r.reply}</p> : (
            <div className="mt-3 flex gap-2"><input value={text[r.id] ?? ''} onChange={(e) => setText({ ...text, [r.id]: e.target.value })} maxLength={1000} placeholder="Responder (opcional)" className="field min-h-10 flex-1" aria-label="Resposta" /><button disabled={!text[r.id]?.trim()} onClick={() => reply.mutate(r.id)} className="btn-dark min-h-10"><Send size={16} /></button></div>
          )}
        </li>
      ))}</ul>
    </Shell>
  )
}

import { useEffect, useMemo, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { BadgeCheck, CalendarClock, CalendarDays, Clock, CreditCard, ExternalLink, FileText, Globe, Instagram, Mail, MapPin, MessageSquare, ShieldCheck, Wrench } from 'lucide-react'
import { api } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { brl, day, useCatalog } from '@/lib'
import { Box, Empty, ErrorNote, Field, LoginHint, Stars } from '@/components/Bits'
import { Photo } from '@/components/Photo'
import { CityPicker } from '@/components/CityPicker'
import { Lightbox, MediaThumb } from '@/components/MediaView'
import type { Media, PortfolioItem, Review, WorkshopPublic } from '@/types'

export function useWorkshop(slug: string | undefined) {
  return useQuery({ queryKey: ['mcq-workshop', slug], queryFn: () => api<{ data: WorkshopPublic }>(`/marceneiro/profissionais/${slug}`), enabled: !!slug })
}

export function WorkshopPage() {
  const { slug } = useParams()
  const navigate = useNavigate()
  const token = useAuthStore((s) => s.token)
  const r = useWorkshop(slug)
  const w = r.data?.data
  const [cat, setCat] = useState<string | null>(null)
  const [box, setBox] = useState<{ items: Media[]; i: number } | null>(null)
  const portfolio = useQuery({ queryKey: ['mcq-portfolio', slug, cat], queryFn: () => api<{ data: PortfolioItem[] }>(`/marceneiro/profissionais/${slug}/portfolio${cat ? `?category=${cat}` : ''}`), enabled: !!w })
  const offcuts = useQuery({ queryKey: ['mcq-ws-offcuts', slug], queryFn: () => api<{ data: { id: number; code: string | null; material: string | null; length_mm: number; width_mm: number; thickness_mm: number; condition: string; price_cents: number }[] }>(`/marceneiro/profissionais/${slug}/sobras`), enabled: !!w, retry: false })
  const reviews = useQuery({ queryKey: ['mcq-reviews', slug], queryFn: () => api<{ data: Review[]; meta: { total: number; note: string } }>(`/marceneiro/profissionais/${slug}/avaliacoes`), enabled: !!w })
  const chat = useMutation({ mutationFn: () => api<{ data: { id: number } }>(`/marceneiro/profissionais/${slug}/conversa`, { method: 'POST' }), onSuccess: (x) => navigate(`/conversas/${x.data.id}`) })
  const catalog = useCatalog()
  useEffect(() => { if (w) document.title = `${w.trade_name} | Marceneiros da Quebrada` }, [w])

  if (r.isLoading) return <p className="py-16 text-center muted">Carregando…</p>
  if (!w) return <div className="mx-auto max-w-md px-4 py-16 text-center"><p className="text-xl font-black">Vitrine não encontrada</p><p className="muted">Ela pode ter saído do ar.</p><Link to="/busca" className="btn-primary mt-4">Buscar outros profissionais</Link></div>

  const cats = Object.entries(w.portfolio_categories)
  return (
    <div className="pb-10">
      <div className="relative">
        {w.cover ? <Photo photo={w.cover} sizes="100vw" eager className="h-48 w-full sm:h-72" /> : <div className="woodgrain h-40 sm:h-56" aria-hidden />}
      </div>
      <div className="mx-auto max-w-6xl px-4">
        <div className="surface -mt-14 flex flex-col gap-4 p-5 sm:flex-row sm:items-end">
          <span className="grid size-24 shrink-0 place-items-center overflow-hidden rounded-3xl border-4 border-white bg-white shadow dark:border-neutral-800 dark:bg-neutral-800">
            {w.logo ? <Photo photo={w.logo} sizes="96px" eager className="size-full" /> : <span className="text-4xl font-black text-wood">{w.trade_name[0]}</span>}
          </span>
          <div className="min-w-0 flex-1">
            <h1 className="flex items-center gap-2 text-3xl font-black leading-tight">{w.trade_name}{w.verified && <BadgeCheck className="text-ok" aria-label="Verificada pela equipe" />}</h1>
            <p className="muted">{w.kind_label}{w.city ? ` · ${w.neighborhood ? `${w.neighborhood}, ` : ''}${w.city.name}/${w.city.uf}` : ''}{w.since ? ` · na plataforma desde ${w.since}` : ''}</p>
            {w.tagline && <p className="mt-1 font-semibold">{w.tagline}</p>}
            <div className="mt-2 flex flex-wrap items-center gap-3 text-sm"><Stars value={w.rating} count={w.ratings} />{w.contracts > 0 && <span className="muted">{w.contracts} contratações pela plataforma</span>}{w.featured && <span className="rounded-full bg-brand px-2 text-xs font-black text-ink">Destaque · Patrocinado</span>}</div>
          </div>
          <div className="flex flex-wrap gap-2 sm:flex-col">
            <a data-tour="ws-quote" href="#orcamento" className="btn-primary">Pedir orçamento</a>
            <button data-tour="ws-chat" onClick={() => (token ? chat.mutate() : navigate(`/entrar?volta=/profissionais/${w.slug}`))} className="btn-ghost" disabled={chat.isPending}><MessageSquare size={18} /> Conversar</button>
          </div>
        </div>
        <ErrorNote error={chat.error} />

        <div className="mt-6 grid gap-6 lg:grid-cols-[1fr_340px]">
          <div className="space-y-6">
            {w.about && <Box><h2 className="text-xl font-black">Sobre</h2><p className="mt-2 whitespace-pre-line">{w.about}</p></Box>}

            <Box>
              <h2 data-tour="ws-portfolio" className="text-xl font-black">Portfólio</h2>
              {cats.length > 1 && <div className="mt-3 flex gap-2 overflow-x-auto pb-1">
                <button onClick={() => setCat(null)} className={`chip ${cat === null ? 'chip-active' : ''}`}>Todos</button>
                {cats.map(([k, n]) => <button key={k} onClick={() => setCat(k)} className={`chip ${cat === k ? 'chip-active' : ''}`}>{catalog?.furniture[k] ?? k} <span className="opacity-60">{n}</span></button>)}
              </div>}
              {portfolio.data && !portfolio.data.data.length && <p className="mt-3 muted">Ainda sem trabalhos publicados.</p>}
              <div className="mt-4 space-y-6">
                {portfolio.data?.data.map((p) => (
                  <article key={p.id}>
                    <h3 className="font-black">{p.title} <span className="text-sm font-semibold text-wood dark:text-wood-light">· {p.category_label}</span></h3>
                    {(p.environment || p.materials || p.year) && <p className="text-xs muted">{[p.environment, p.materials, p.year].filter(Boolean).join(' · ')}</p>}
                    {p.description && <p className="mt-1 text-sm">{p.description}</p>}
                    {p.media.length > 0 ? <div className="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-4">{p.media.slice(0, 8).map((m, i) => (
                      <button key={m.id} onClick={() => setBox({ items: p.media, i })} className="overflow-hidden rounded-xl" aria-label={`Abrir ${m.kind === 'photo' ? 'foto' : 'vídeo'} ${i + 1} de ${p.title}`}><MediaThumb m={m} className="aspect-square w-full" /></button>
                    ))}</div> : <p className="mt-2 text-xs muted">Sem fotos.</p>}
                  </article>
                ))}
              </div>
            </Box>

            {!!offcuts.data?.data.length && <Box>
              <h2 className="text-xl font-black">Sobras de chapa à venda</h2>
              <p className="text-xs muted">Retalhos em estoque desta marcenaria. A venda é feita direto com ela (no balcão): informe o código ao falar com a marcenaria.</p>
              <ul className="mt-3 grid gap-2 sm:grid-cols-2">{offcuts.data.data.map((o) => (
                <li key={o.id} className="rounded-xl border border-black/10 p-3 dark:border-white/10"><div className="flex items-baseline justify-between gap-2"><b className="min-w-0 truncate">{o.material ?? 'Chapa'}</b><b className="tabular-nums">{brl(o.price_cents)}</b></div>
                  <p className="text-sm">{o.length_mm} × {o.width_mm} × {o.thickness_mm} mm</p>
                  <p className="text-xs muted">{o.code ? <span className="font-mono">{o.code}</span> : null}{o.condition !== 'good' ? ` · ${o.condition === 'marks' ? 'com marcas' : 'danificada'}` : ''}</p></li>))}</ul>
            </Box>}

            <Box>
              <h2 data-tour="ws-reviews" className="text-xl font-black">Avaliações</h2>
              <p className="text-xs muted">{reviews.data?.meta.note}</p>
              {reviews.data && !reviews.data.data.length && <p className="mt-3 muted">Ainda sem avaliações.</p>}
              <ul className="mt-3 divide-y divide-black/5 dark:divide-white/10">{reviews.data?.data.map((v) => (
                <li key={v.id} className="py-3"><div className="flex items-center justify-between"><b>{v.customer}</b><Stars value={v.rating} /></div><p className="text-xs muted">{day(v.created_at)}{v.verified_purchase ? ' · contratação confirmada' : ''}</p>
                  {v.comment && <p className="mt-1">{v.comment}</p>}{v.reply && <p className="mt-2 rounded-xl bg-wood-pale p-3 text-sm dark:bg-wood/20"><b>Resposta:</b> {v.reply}</p>}</li>
              ))}</ul>
            </Box>

            <QuoteForm w={w} />
          </div>

          <aside className="space-y-4">
            <Box>
              <h2 className="font-black">Informações</h2>
              <ul className="mt-3 space-y-2 text-sm">
                {w.price_from_cents != null && <li className="flex gap-2"><CreditCard size={16} className="mt-0.5 shrink-0" /> Serviços a partir de <b>{brl(w.price_from_cents)}</b></li>}
                {w.avg_production_days != null && <li className="flex gap-2"><Clock size={16} className="mt-0.5 shrink-0" /> Prazo médio de produção: <b>{w.avg_production_days} dias</b></li>}
                <li className="flex gap-2"><CalendarDays size={16} className="mt-0.5 shrink-0" /> {w.accepting_orders ? (w.next_available_on ? `Agenda a partir de ${day(w.next_available_on)}` : 'Aceitando novos pedidos') : 'Agenda cheia no momento'}</li>
                <li className="flex gap-2"><MapPin size={16} className="mt-0.5 shrink-0" /> Atende até {w.service_radius_km} km{w.service_cities.length ? ` e em ${w.service_cities.map((c) => c.name).join(', ')}` : ''}</li>
                {w.instagram && <li><a href={`https://instagram.com/${w.instagram}`} target="_blank" rel="noopener noreferrer nofollow" className="flex gap-2 underline"><Instagram size={16} /> @{w.instagram}</a></li>}
                {w.website && <li><a href={w.website} target="_blank" rel="noopener noreferrer nofollow" className="flex gap-2 underline"><Globe size={16} /> Site <ExternalLink size={12} /></a></li>}
                {w.public_email && <li><a href={`mailto:${w.public_email}`} className="flex gap-2 underline"><Mail size={16} /> {w.public_email}</a></li>}
              </ul>
              <div className="mt-3 flex flex-wrap gap-1">{w.specialties.map((s) => <span key={s.slug} className="rounded-full bg-wood-pale px-2 py-0.5 text-xs font-semibold text-wood dark:bg-wood/30 dark:text-wood-light">{s.name}</span>)}</div>
            </Box>
            {w.offerings.length > 0 && <Box><h2 className="flex items-center gap-2 font-black"><Wrench size={18} /> Serviços</h2><ul className="mt-2 divide-y divide-black/5 text-sm dark:divide-white/10">{w.offerings.map((o) => (
              <li key={o.id} className="py-2"><div className="flex justify-between gap-2"><b>{o.name}</b>{o.price_from_cents != null && <span className="shrink-0">a partir de {brl(o.price_from_cents)}{o.unit && catalog?.service_units[o.unit] ? ` / ${catalog.service_units[o.unit]}` : ''}</span>}</div>{o.description && <p className="muted">{o.description}</p>}</li>
            ))}</ul></Box>}
            {w.has_availability && <VisitBox w={w} />}
            {w.warranty_policy && <Box><h2 className="flex items-center gap-2 font-black"><ShieldCheck size={18} /> Garantia</h2><p className="mt-2 whitespace-pre-line text-sm">{w.warranty_policy}</p></Box>}
            {w.payment_terms && <Box><h2 className="flex items-center gap-2 font-black"><CreditCard size={18} /> Pagamento</h2><p className="mt-2 whitespace-pre-line text-sm">{w.payment_terms}</p><p className="mt-2 text-xs muted">{w.checkout.note}</p></Box>}
            {(w.legal_name || w.document_masked) && <Box><h2 className="flex items-center gap-2 font-black"><FileText size={18} /> Dados legais</h2><p className="mt-2 text-sm">{w.legal_name}</p>{w.document_masked && <p className="text-sm muted">{w.document_type?.toUpperCase()} {w.document_masked}</p>}</Box>}
          </aside>
        </div>
      </div>
      {box && <Lightbox items={box.items} index={box.i} onClose={() => setBox(null)} />}
    </div>
  )
}

function QuoteForm({ w }: { w: WorkshopPublic }) {
  const token = useAuthStore((s) => s.token)
  const catalog = useCatalog()
  const qc = useQueryClient()
  const [f, setF] = useState({ title: '', description: (() => { try { return sessionStorage.getItem('mcq-assistente') ?? '' } catch { return '' } })(), category: '', budget_range: '', municipality_id: null as number | null, neighborhood: '', desired_date: '' })
  const send = useMutation({
    mutationFn: () => api(`/marceneiro/profissionais/${w.slug}/orcamento`, { method: 'POST', body: { ...f, category: f.category || null, budget_range: f.budget_range || null, desired_date: f.desired_date || null } }),
    onSuccess: () => { try { sessionStorage.removeItem('mcq-assistente') } catch { /* */ } void qc.invalidateQueries({ queryKey: ['mcq-requests'] }); void qc.invalidateQueries({ queryKey: ['mcq-me'] }) },
  })
  const tomorrow = useMemo(() => new Date(Date.now() + 86_400_000).toISOString().slice(0, 10), [])
  return (
    <Box className="scroll-mt-24" >
      <h2 id="orcamento" className="scroll-mt-24 text-xl font-black">Pedir orçamento</h2>
      {!w.accepting_orders && <p className="mt-1 text-sm font-semibold text-amber-800 dark:text-amber-300">Agenda cheia no momento: o pedido fica registrado, mas a resposta pode demorar.</p>}
      {!token ? <div className="mt-4"><LoginHint text="Entre para pedir orçamento." /></div>
        : send.isSuccess ? <div className="mt-4 rounded-2xl bg-[#e6f4ea] p-4 text-ok"><p className="font-black">Pedido enviado!</p><p className="text-sm">Acompanhe em <Link to="/meus-pedidos" className="underline">Meus pedidos</Link> e pela conversa com {w.trade_name}.</p></div>
        : <form onSubmit={(e) => { e.preventDefault(); send.mutate() }} className="mt-4 grid gap-4 sm:grid-cols-2">
          <Field label="O que você precisa? *" className="sm:col-span-2"><input value={f.title} onChange={(e) => setF({ ...f, title: e.target.value })} required minLength={5} maxLength={120} className="field" placeholder="Ex.: Cozinha planejada em L" /></Field>
          <Field label="Descreva *" hint="Medidas aproximadas, cores, o que já existe no local. Não precisa ser exato: a medida certa é feita na visita técnica." className="sm:col-span-2">
            <textarea value={f.description} onChange={(e) => setF({ ...f, description: e.target.value })} required minLength={20} maxLength={4000} rows={5} className="field py-3" /></Field>
          <Field label="Tipo de móvel"><select value={f.category} onChange={(e) => setF({ ...f, category: e.target.value })} className="field"><option value="">Escolha</option>{catalog && Object.entries(catalog.furniture).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></Field>
          <Field label="Quanto pretende investir"><select value={f.budget_range} onChange={(e) => setF({ ...f, budget_range: e.target.value })} className="field"><option value="">Prefiro não dizer</option>{catalog && Object.entries(catalog.budget_ranges).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></Field>
          <div className="sm:col-span-2"><CityPicker value={f.municipality_id} onChange={(id) => setF({ ...f, municipality_id: id })} label="Cidade da obra" /></div>
          <Field label="Bairro"><input value={f.neighborhood} onChange={(e) => setF({ ...f, neighborhood: e.target.value })} maxLength={80} className="field" /></Field>
          <Field label="Para quando?"><input type="date" min={tomorrow} value={f.desired_date} onChange={(e) => setF({ ...f, desired_date: e.target.value })} className="field" /></Field>
          <div className="sm:col-span-2"><ErrorNote error={send.error} /><button className="btn-primary mt-2 w-full sm:w-auto" disabled={send.isPending}>Enviar pedido</button>
            <p className="mt-2 text-xs muted">Seu endereço completo não é enviado agora; você informa só se marcar visita.</p></div>
        </form>}
    </Box>
  )
}

function VisitBox({ w }: { w: WorkshopPublic }) {
  const token = useAuthStore((s) => s.token)
  const qc = useQueryClient()
  const [open, setOpen] = useState(false)
  const [slot, setSlot] = useState<string | null>(null)
  const [address, setAddress] = useState('')
  const [notes, setNotes] = useState('')
  const slots = useQuery({ queryKey: ['mcq-slots', w.slug], queryFn: () => api<{ data: { starts_at: string; ends_at: string }[] }>(`/marceneiro/profissionais/${w.slug}/horarios`), enabled: open })
  const byDay = useMemo(() => {
    const g = new Map<string, { starts_at: string }[]>()
    slots.data?.data.forEach((s) => { const k = new Date(s.starts_at).toLocaleDateString('pt-BR', { weekday: 'short', day: '2-digit', month: '2-digit' }); g.set(k, [...(g.get(k) ?? []), s]) })
    return [...g.entries()].slice(0, 14)
  }, [slots.data])
  const book = useMutation({ mutationFn: () => api(`/marceneiro/profissionais/${w.slug}/visitas`, { method: 'POST', body: { starts_at: slot, address, notes: notes || null } }), onSuccess: () => { void qc.invalidateQueries({ queryKey: ['mcq-visits'] }); void slots.refetch() } })
  return (
    <Box>
      <h2 className="flex items-center gap-2 font-black"><CalendarClock size={18} /> Visita técnica</h2>
      <p className="mt-1 text-sm muted">Medição no local, nos horários livres do profissional.</p>
      {!open ? <button data-tour="ws-visit" onClick={() => setOpen(true)} className="btn-ghost mt-3 w-full">Ver horários</button>
        : !token ? <div className="mt-3"><LoginHint text="Entre para agendar." /></div>
        : book.isSuccess ? <p className="mt-3 rounded-xl bg-[#e6f4ea] p-3 text-sm text-ok">Pedido de visita enviado. Você recebe aviso quando for confirmada.</p>
        : <div className="mt-3 space-y-3">
          {slots.data && !byDay.length && <Empty title="Sem horários livres nos próximos dias." />}
          {byDay.map(([d, list]) => <div key={d}><p className="text-xs font-bold uppercase muted">{d}</p><div className="mt-1 flex flex-wrap gap-1">{list.map((s) => (
            <button key={s.starts_at} onClick={() => setSlot(s.starts_at)} aria-pressed={slot === s.starts_at} className={`chip ${slot === s.starts_at ? 'chip-active' : ''}`}>{new Date(s.starts_at).toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' })}</button>
          ))}</div></div>)}
          {slot && <form onSubmit={(e) => { e.preventDefault(); book.mutate() }} className="space-y-2">
            <Field label="Endereço da visita *" hint="Fica guardado criptografado; só você e a marcenaria veem."><input value={address} onChange={(e) => setAddress(e.target.value)} required minLength={8} maxLength={300} className="field" /></Field>
            <Field label="Observações"><input value={notes} onChange={(e) => setNotes(e.target.value)} maxLength={500} className="field" placeholder="Portaria, melhor acesso…" /></Field>
            <ErrorNote error={book.error} /><button className="btn-primary w-full" disabled={book.isPending}>Pedir visita</button>
          </form>}
        </div>}
    </Box>
  )
}

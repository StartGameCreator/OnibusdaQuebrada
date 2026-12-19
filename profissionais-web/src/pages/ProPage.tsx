import { useEffect, useState, type FormEvent, type ReactNode } from 'react'
import { Link, useNavigate, useParams } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import {
  BadgeCheck, Briefcase, CalendarCheck, CalendarDays, ChevronLeft, ChevronRight, Clock, Eye, Heart, Laptop, Loader2, MapPin, MessageCircle, MessagesSquare, Pencil, Send, ShieldCheck, Star, ThumbsUp, X,
} from 'lucide-react'
import { api, API_URL } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { Avatar, ErrorNote, LicenseBadge, LoginHint, ReportButton, ShareButtons, Stars, VerifiedBadge } from '@/components/Bits'
import { Photo } from '@/components/Photo'
import { brl, responseTime, WEEKDAYS } from '@/lib'
import { PresenceTag } from '@/components/Presence'
import { CredentialItem, ExperienceItem, ResumeHighlights, Timeline } from '@/components/Resume'
import { MessengerButtons, SocialLinks, WhatsAppButton } from '@/components/Social'
import type { ProDetail, Review, Service } from '@/types'

function Modal({ title, onClose, children }: { title: string; onClose: () => void; children: ReactNode }) {
  useEffect(() => { const k = (e: KeyboardEvent) => e.key === 'Escape' && onClose(); document.addEventListener('keydown', k); document.body.style.overflow = 'hidden'; return () => { document.removeEventListener('keydown', k); document.body.style.overflow = '' } }, [onClose])
  return (
    <div role="dialog" aria-modal="true" aria-label={title} className="fixed inset-0 z-[70] flex items-end justify-center bg-black/50 sm:items-center sm:p-4" onClick={onClose}>
      <div className="max-h-[92dvh] w-full max-w-lg overflow-y-auto rounded-t-3xl bg-white p-5 safe-bottom sm:rounded-3xl" onClick={(e) => e.stopPropagation()}>
        <div className="mb-3 flex items-center justify-between gap-3"><h2 className="text-xl font-black">{title}</h2><button onClick={onClose} aria-label="Fechar" className="rounded-full p-1.5 hover:bg-black/5"><X size={20} /></button></div>
        {children}
      </div>
    </div>
  )
}

/** Contratar um serviço com preço (e escolher horário, quando tem agenda) ou fazer um pedido direto. */
function HireDialog({ p, service, onClose }: { p: ProDetail; service: Service | null; onClose: () => void }) {
  const navigate = useNavigate()
  const token = useAuthStore((s) => s.token)
  const slots = useQuery({ queryKey: ['slots', p.slug, service?.id], queryFn: () => api<{ data: Record<string, string[]> }>(`/profissionais/p/${p.slug}/slots?service_id=${service!.id}`), enabled: !!service?.bookable })
  const days = Object.entries(slots.data?.data ?? {})
  const [day, setDay] = useState<string | null>(null)
  const [time, setTime] = useState<string | null>(null)
  const [f, setF] = useState({ title: '', details: '', address: '', adult: false })
  useEffect(() => { if (!day && days.length) setDay(days[0][0]) }, [days, day])
  const hire = useMutation({
    mutationFn: () => api<{ thread_id: number | null }>(`/profissionais/p/${p.slug}/hire`, { method: 'POST', body: { pro_service_id: service?.id ?? null, starts_at: day && time ? `${day} ${time}` : null, title: service ? null : f.title, details: f.details || null, address: f.address || null, municipality_id: p.municipality_id, adult: f.adult } }),
    onSuccess: (r) => navigate(r.thread_id ? `/mensagens/${r.thread_id}` : '/meus-servicos'),
  })
  const dayLabel = (d: string) => new Date(`${d}T12:00:00`).toLocaleDateString('pt-BR', { weekday: 'short', day: '2-digit', month: '2-digit' })
  return (
    <Modal title={service ? (service.bookable ? 'Agendar' : 'Contratar serviço') : `Contratar ${p.name}`} onClose={onClose}>
      {!token ? <LoginHint text="Entre para contratar." /> : (
        <form onSubmit={(e: FormEvent) => { e.preventDefault(); hire.mutate() }} className="space-y-4">
          {service ? (
            <div className="rounded-2xl bg-mist p-3"><p className="font-black">{service.title}</p><p className="text-sm">{service.price_type === 'from' && 'a partir de '}<b>{brl(service.price_cents)}</b> {service.unit_label}{service.duration_minutes ? ` · ${service.duration_minutes} min` : ''}</p></div>
          ) : (
            <label className="block"><span className="label">O que você precisa? *</span><input required minLength={3} maxLength={120} value={f.title} onChange={(e) => setF({ ...f, title: e.target.value })} className="field" placeholder="Ex.: instalar 3 tomadas e 1 chuveiro" /></label>
          )}
          {service?.bookable && (
            <fieldset>
              <legend className="label">Escolha o dia e o horário</legend>
              {slots.isLoading ? <p className="text-sm text-neutral-500">Carregando agenda…</p> : days.length === 0 ? <p className="rounded-xl bg-mist p-3 text-sm">Sem horários livres nos próximos dias. Mande uma mensagem para combinar.</p> : <>
                <div className="-mx-1 flex gap-2 overflow-x-auto px-1 pb-1">{days.map(([d]) => <button type="button" key={d} onClick={() => { setDay(d); setTime(null) }} className={`chip ${day === d ? 'chip-active' : ''}`}>{dayLabel(d)}</button>)}</div>
                <div className="mt-2 grid grid-cols-4 gap-2">{(slots.data?.data[day ?? ''] ?? []).map((t) => <button type="button" key={t} onClick={() => setTime(t)} className={`rounded-xl border py-2 text-sm font-bold ${time === t ? 'border-ink bg-ink text-paper' : 'border-black/10 bg-white hover:border-ink'}`}>{t}</button>)}</div>
              </>}
            </fieldset>
          )}
          <label className="block"><span className="label">Detalhes</span><textarea maxLength={2000} rows={3} value={f.details} onChange={(e) => setF({ ...f, details: e.target.value })} className="field min-h-20 py-2" placeholder="Conte o que for importante: tamanho, quantidade, material, acesso…" /></label>
          <label className="block"><span className="label">Endereço (opcional)</span><input maxLength={300} value={f.address} onChange={(e) => setF({ ...f, address: e.target.value })} className="field" placeholder="Só aparece para o profissional depois que ele aceitar" /></label>
          <label className="flex items-start gap-2 text-sm"><input type="checkbox" required checked={f.adult} onChange={(e) => setF({ ...f, adult: e.target.checked })} className="mt-0.5 size-4 accent-ink" /> Tenho 18 anos ou mais e li as <Link to="/regras" target="_blank" className="underline">regras</Link>.</label>
          <ErrorNote error={hire.error} />
          <button disabled={hire.isPending || (service?.bookable && days.length > 0 && !time)} className="btn-dark w-full">{hire.isPending ? <Loader2 className="animate-spin" size={18} /> : <Send size={18} />} {service?.bookable ? 'Pedir este horário' : 'Enviar pedido'}</button>
          <p className="text-xs text-neutral-500">O profissional confirma o pedido. Preço e pagamento são combinados direto com ele: a Daquebrada não cobra nada de você.</p>
        </form>
      )}
    </Modal>
  )
}

function ContactDialog({ p, onClose }: { p: ProDetail; onClose: () => void }) {
  const navigate = useNavigate()
  const token = useAuthStore((s) => s.token)
  const [body, setBody] = useState(`Olá, ${p.name.split(' ')[0]}! Vi seu perfil e queria saber `)
  const send = useMutation({ mutationFn: () => api<{ data: { thread_id: number } }>(`/profissionais/p/${p.slug}/contact`, { method: 'POST', body: { body } }), onSuccess: (r) => navigate(`/mensagens/${r.data.thread_id}`) })
  return (
    <Modal title={`Mensagem para ${p.name}`} onClose={onClose}>
      {!token ? <LoginHint text="Entre para mandar mensagem." /> : <>
        <textarea value={body} onChange={(e) => setBody(e.target.value)} rows={5} maxLength={2000} className="field min-h-28 py-2" aria-label="Mensagem" />
        <p className="mt-1 text-xs text-neutral-500">Sem links. Seu telefone não aparece para o profissional.</p>
        <ErrorNote error={send.error} />
        <button disabled={body.trim().length < 2 || send.isPending} onClick={() => send.mutate()} className="btn-dark mt-3 w-full"><Send size={18} /> Enviar</button>
      </>}
    </Modal>
  )
}

function Gallery({ items }: { items: ProDetail['portfolio'] }) {
  const [i, setI] = useState<number | null>(null)
  if (!items.length) return null
  return (
    <>
      <div className="grid grid-cols-2 gap-2 sm:grid-cols-3">{items.map((ph, k) => <button key={ph.id} onClick={() => setI(k)} className="overflow-hidden rounded-2xl" aria-label={`Abrir foto ${k + 1}${ph.caption ? `: ${ph.caption}` : ''}`}><Photo photo={ph} sizes="(min-width: 640px) 33vw, 50vw" className="aspect-square transition-transform hover:scale-105" /></button>)}</div>
      {i !== null && (
        <div role="dialog" aria-modal="true" aria-label="Portfólio" className="fixed inset-0 z-[70] flex flex-col bg-black/90 p-3 text-white" onClick={() => setI(null)}>
          <div className="flex justify-end"><button aria-label="Fechar" className="rounded-full bg-white/10 p-2"><X size={20} /></button></div>
          <div className="relative flex flex-1 items-center justify-center" onClick={(e) => e.stopPropagation()}>
            <button aria-label="Anterior" onClick={() => setI((i - 1 + items.length) % items.length)} className="absolute left-0 rounded-full bg-white/10 p-2"><ChevronLeft /></button>
            <Photo photo={items[i]} sizes="100vw" fit="contain" className="h-[75dvh] w-full max-w-4xl bg-transparent" />
            <button aria-label="Próxima" onClick={() => setI((i + 1) % items.length)} className="absolute right-0 rounded-full bg-white/10 p-2"><ChevronRight /></button>
          </div>
          {items[i].caption && <p className="pb-4 text-center">{items[i].caption}</p>}
        </div>
      )}
    </>
  )
}

function ReviewItem({ r }: { r: Review }) {
  return (
    <li className="py-4">
      <div className="flex flex-wrap items-center gap-2"><Stars value={r.rating} size="text-sm" label={false} /><b>{r.client}</b><span className="inline-flex items-center gap-1 text-xs text-ok"><BadgeCheck size={13} /> contratou pela plataforma</span><span className="text-xs text-neutral-500">{new Date(r.created_at).toLocaleDateString('pt-BR', { month: 'short', year: 'numeric' })}</span></div>
      {r.service && <p className="mt-0.5 text-xs text-neutral-500">Serviço: {r.service}</p>}
      {r.comment && <p className="mt-2 whitespace-pre-line">{r.comment}</p>}
      {r.would_hire_again && <p className="mt-1 inline-flex items-center gap-1 text-xs font-semibold text-neutral-600"><ThumbsUp size={12} /> Contrataria de novo</p>}
      {r.reply && <div className="mt-2 rounded-2xl bg-mist p-3 text-sm"><p className="text-xs font-bold">Resposta do profissional</p><p className="whitespace-pre-line">{r.reply}</p></div>}
      <div className="mt-1"><ReportButton type="review" id={r.id} small /></div>
    </li>
  )
}

export function ProPage() {
  const { slug = '' } = useParams()
  const qc = useQueryClient()
  const navigate = useNavigate()
  const token = useAuthStore((s) => s.token)
  const q = useQuery({ queryKey: ['pro', slug], queryFn: () => api<{ data: ProDetail }>(`/profissionais/p/${slug}${location.search.includes('src=sponsored') ? '?src=sponsored' : ''}`) })
  const p = q.data?.data
  const [hire, setHire] = useState<Service | null | false>(false)
  const [contact, setContact] = useState(false)
  const [more, setMore] = useState<Review[]>([])
  const [reviewPage, setReviewPage] = useState(0)
  const fav = useMutation({ mutationFn: () => api<{ data: { favorite: boolean } }>(`/profissionais/p/${slug}/favorite`, { method: 'POST' }), onSuccess: () => qc.invalidateQueries({ queryKey: ['pro', slug] }) })
  const loadMore = useMutation({ mutationFn: (pg: number) => api<{ data: Review[]; meta: { last_page: number } }>(`/profissionais/p/${slug}/reviews?page=${pg}`), onSuccess: (r, pg) => { setMore((m) => [...m, ...r.data.filter((x) => !p?.latest_reviews.some((y) => y.id === x.id) && !m.some((y) => y.id === x.id))]); setReviewPage(pg) } })
  useEffect(() => { if (p) document.title = `${p.name} · ${p.category ?? 'Profissional'} | Profissionais da Quebrada` }, [p])
  if (q.isError) return <div className="mx-auto max-w-xl px-4 py-16 text-center"><h1 className="text-2xl font-black">Perfil não encontrado</h1><p className="mt-2 text-neutral-600">Pode ter sido pausado ou removido.</p><Link to="/buscar" className="btn-primary mt-4">Encontrar outros profissionais</Link></div>
  if (!p) return <div className="mx-auto max-w-5xl px-4 py-10"><div className="h-48 animate-pulse rounded-3xl bg-white" /></div>
  const s = p.reviews_summary
  const resp = responseTime(p.response_minutes)
  const since = new Date(p.member_since).toLocaleDateString('pt-BR', { month: 'long', year: 'numeric' })
  const byDay = WEEKDAYS.map((d, i) => ({ d, w: p.availability.filter((a) => a.weekday === i) }))

  const actions = (
    <div className="space-y-2">
      <Link to={`/pedir?para=${p.slug}${p.category_slug ? `&servico=${p.category_slug}` : ''}`} className="btn-primary w-full"><Send size={18} /> Pedir orçamento</Link>
      <button onClick={() => setContact(true)} className="btn-dark w-full"><MessagesSquare size={18} /> Mensagem pelo site</button>
      {p.whatsapp_available && <WhatsAppButton slug={p.slug} />}
      {!p.mine && <MessengerButtons userId={p.user_id} name={p.name} />}
      <button onClick={() => setHire(null)} className="btn-ghost w-full border border-black/10"><Briefcase size={18} /> Contratar direto</button>
    </div>
  )

  return (
    <div className="pb-24 lg:pb-0">
      <div className="relative h-40 bg-ink sm:h-56">{p.cover ? <Photo photo={p.cover} sizes="100vw" eager className="size-full opacity-90" /> : <div aria-hidden className="size-full bg-[radial-gradient(circle_at_20%_20%,#FFD50055,transparent_50%),radial-gradient(circle_at_80%_60%,#FF2E8833,transparent_45%)]" />}</div>
      <div className="mx-auto max-w-6xl px-4">
        <div className="-mt-14 grid gap-6 lg:grid-cols-[1fr_320px]">
          <div className="space-y-6">
            <section className="rounded-3xl bg-white p-5 shadow-[var(--shadow-fluent)] sm:p-6">
              <div className="flex flex-wrap items-end gap-4">
                <Avatar photo={p.avatar} name={p.name} size={112} className="size-28 ring-4 ring-white" />
                <div className="min-w-0 flex-1">
                  <h1 className="text-3xl font-black leading-tight tracking-tight">{p.name}</h1>
                  <p className="text-neutral-700">{p.category}{p.headline ? ` · ${p.headline}` : ''}</p>
                </div>
                {p.mine && <Link to="/painel" className="btn-ghost border border-black/10"><Pencil size={16} /> Editar perfil</Link>}
              </div>
              <div className="mt-3 flex flex-wrap items-center gap-2">
                {p.presence && <PresenceTag value={p.presence} />}
                {p.verified && <VerifiedBadge />}
                {p.licenses.filter((l) => l.verified).map((l) => <LicenseBadge key={l.id} council={l.council} />)}
                {p.badge && <span className="rounded-full bg-brand px-2 py-0.5 text-xs font-bold">{p.badge}</span>}
                {p.status === 'paused' && <span className="rounded-full bg-neutral-200 px-2 py-0.5 text-xs font-bold">Perfil pausado (só você vê)</span>}
              </div>
              <dl className="mt-4 grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
                <div><dt className="text-neutral-500">Avaliação</dt><dd className="font-black">{p.reviews > 0 ? <span className="inline-flex items-center gap-1"><Stars value={p.rating} size="text-sm" /> <span className="font-normal text-neutral-500">({p.reviews})</span></span> : 'Sem avaliações ainda'}</dd></div>
                <div><dt className="text-neutral-500">Serviços feitos</dt><dd className="font-black">{p.jobs_done}</dd></div>
                <div><dt className="text-neutral-500">Responde em</dt><dd className="font-black">{resp ?? '—'}</dd></div>
                <div><dt className="text-neutral-500">Na plataforma desde</dt><dd className="font-black">{since}</dd></div>
              </dl>
              <p className="mt-4 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-neutral-600">
                <span className="inline-flex items-center gap-1"><MapPin size={15} /> {[p.neighborhood, p.region, p.municipality && `${p.municipality} - ${p.uf}`].filter(Boolean).join(', ')} · atende até {p.service_radius_km} km</span>
                {p.serves_remote && <span className="inline-flex items-center gap-1"><Laptop size={15} /> Atende online</span>}
                {p.years_experience != null && <span className="inline-flex items-center gap-1"><Star size={15} /> {p.years_experience} anos de experiência</span>}
                <span className="inline-flex items-center gap-1"><Eye size={15} /> {p.views.toLocaleString('pt-BR')} visitas</span>
              </p>
              {p.resume && <div className="mt-3"><ResumeHighlights c={p.resume.counts} /></div>}
              {p.socials.length > 0 && <div className="mt-4"><SocialLinks items={p.socials} /></div>}
              <div className="mt-4 lg:hidden">{actions}</div>
            </section>

            {p.bio && <section className="rounded-3xl bg-white p-5 shadow-[var(--shadow-fluent)] sm:p-6"><h2 className="text-xl font-black">Sobre</h2><p className="mt-2 whitespace-pre-line">{p.bio}</p>
              <div className="mt-3 flex flex-wrap gap-1.5">{p.categories.map((c) => <Link key={c.id} to={`/servicos/${c.slug}`} className="chip">{c.name}</Link>)}</div></section>}

            {p.services.length > 0 && (
              <section id="servicos" className="scroll-mt-32 rounded-3xl bg-white p-5 shadow-[var(--shadow-fluent)] sm:p-6">
                <h2 className="text-xl font-black">Serviços e preços</h2>
                <ul className="mt-2 divide-y divide-black/5">{p.services.map((sv) => (
                  <li key={sv.id} className="flex flex-wrap items-center gap-3 py-3">
                    <div className="min-w-0 flex-1"><p className="font-bold">{sv.title}</p>{sv.description && <p className="text-sm text-neutral-600">{sv.description}</p>}
                      <p className="mt-0.5 flex flex-wrap gap-x-3 text-xs text-neutral-500">{sv.duration_minutes && <span className="inline-flex items-center gap-1"><Clock size={12} /> {sv.duration_minutes} min</span>}{sv.bookable && <span className="inline-flex items-center gap-1 font-bold text-ok"><CalendarCheck size={12} /> Agenda online</span>}</p></div>
                    <p className="text-right"><span className="block text-xl font-black">{brl(sv.price_cents)}</span><span className="text-xs text-neutral-500">{sv.price_type === 'from' ? 'a partir de · ' : ''}{sv.unit_label}</span></p>
                    {!p.mine && <button onClick={() => setHire(sv)} className="btn-primary min-h-10 px-4">{sv.bookable ? 'Agendar' : 'Contratar'}</button>}
                  </li>
                ))}</ul>
              </section>
            )}

            {p.portfolio.length > 0 && <section className="rounded-3xl bg-white p-5 shadow-[var(--shadow-fluent)] sm:p-6"><h2 className="mb-3 text-xl font-black">Portfólio</h2><Gallery items={p.portfolio} /></section>}

            {p.resume?.experiences.length > 0 && (
              <section id="experiencia" className="scroll-mt-32 rounded-3xl bg-white p-5 shadow-[var(--shadow-fluent)] sm:p-6">
                <h2 className="text-xl font-black">Experiência</h2>
                <ul className="divide-y divide-black/5">{p.resume.experiences.map((e) => <ExperienceItem key={e.id} e={e} />)}</ul>
              </section>
            )}

            {p.resume?.credentials.length > 0 && (
              <section id="certificados" className="scroll-mt-32 rounded-3xl bg-white p-5 shadow-[var(--shadow-fluent)] sm:p-6">
                <h2 className="text-xl font-black">Certificados e cursos</h2>
                <p className="text-sm text-neutral-600">Informados pelo profissional. Os marcados como “conferido” foram vistos pela equipe.</p>
                <ul className="divide-y divide-black/5">{p.resume.credentials.map((c) => <CredentialItem key={c.id} c={c} />)}</ul>
              </section>
            )}

            <section id="linha-do-tempo" className="scroll-mt-32 rounded-3xl bg-white p-5 shadow-[var(--shadow-fluent)] sm:p-6">
              <h2 className="text-xl font-black">Linha do tempo</h2>
              <p className="mb-4 text-sm text-neutral-600">A vida profissional de {p.name.split(' ')[0]} e cada serviço feito aqui e confirmado pelo cliente.</p>
              <Timeline url={`/profissionais/p/${p.slug}/timeline`} />
            </section>

            <section id="avaliacoes" className="rounded-3xl bg-white p-5 shadow-[var(--shadow-fluent)] sm:p-6">
              <h2 className="text-xl font-black">Avaliações</h2>
              {s.count === 0 ? <p className="mt-2 text-neutral-600">Ainda sem avaliações. Elas aparecem aqui quando alguém contrata pela plataforma e confirma o serviço.</p> : <>
                <div className="mt-3 grid gap-6 sm:grid-cols-[200px_1fr]">
                  <div><p className="text-5xl font-black">{s.avg.toFixed(1).replace('.', ',')}</p><Stars value={s.avg} label={false} /><p className="text-sm text-neutral-600">{s.count} avaliações</p>{s.would_hire_again != null && <p className="mt-1 text-sm font-semibold">{s.would_hire_again}% contrataria de novo</p>}</div>
                  <div className="space-y-1.5">
                    {s.stars.map((x) => <div key={x.stars} className="flex items-center gap-2 text-sm"><span className="w-6 tabular-nums">{x.stars}★</span><span className="h-2 flex-1 overflow-hidden rounded-full bg-mist"><span className="block h-full rounded-full bg-star" style={{ width: `${s.count ? (x.count / s.count) * 100 : 0}%` }} /></span><span className="w-8 text-right tabular-nums text-neutral-500">{x.count}</span></div>)}
                    {s.criteria.length > 0 && <dl className="mt-3 grid grid-cols-2 gap-x-4 gap-y-1 text-sm">{s.criteria.map((c) => <div key={c.key} className="flex justify-between"><dt className="text-neutral-600">{c.label}</dt><dd className="font-bold">{c.avg.toFixed(1).replace('.', ',')}</dd></div>)}</dl>}
                  </div>
                </div>
                <ul className="mt-2 divide-y divide-black/5">{[...p.latest_reviews, ...more].map((r) => <ReviewItem key={r.id} r={r} />)}</ul>
                {s.count > p.latest_reviews.length + more.length && <button onClick={() => loadMore.mutate(reviewPage + 1)} disabled={loadMore.isPending} className="btn-ghost mt-2 border border-black/10">Ver mais avaliações</button>}
              </>}
            </section>
          </div>

          <aside className="space-y-4 lg:pt-16">
            <div className="hidden rounded-3xl bg-white p-5 shadow-[var(--shadow-fluent)] lg:block lg:sticky lg:top-32">
              {actions}
              <p className="mt-3 text-center text-xs text-neutral-500">Orçamento e conversa são grátis. Pagamento direto com o profissional.</p>
            </div>
            {(p.licenses.length > 0 || p.document.verified) && (
              <section className="rounded-3xl bg-white p-5 shadow-[var(--shadow-fluent)]">
                <h2 className="flex items-center gap-2 font-black"><ShieldCheck size={18} /> Selos e registros</h2>
                <ul className="mt-2 space-y-2 text-sm">
                  {p.document.verified && <li className="flex items-start gap-2"><BadgeCheck size={16} className="mt-0.5 text-ok" /> {p.document.type === 'cnpj' ? 'CNPJ' : 'CPF'} conferido pela equipe</li>}
                  {p.licenses.map((l) => <li key={l.id} className="flex items-start gap-2"><ShieldCheck size={16} className={`mt-0.5 ${l.verified ? 'text-ok' : 'text-neutral-400'}`} /><span>{l.council_label} nº {l.number}/{l.uf}<br /><span className={`text-xs ${l.verified ? 'text-ok' : 'text-neutral-500'}`}>{l.verified ? 'Conferido pela equipe' : 'Em conferência'}</span></span></li>)}
                </ul>
              </section>
            )}
            {p.availability.length > 0 && (
              <section className="rounded-3xl bg-white p-5 shadow-[var(--shadow-fluent)]">
                <h2 className="flex items-center gap-2 font-black"><CalendarDays size={18} /> Horário de atendimento</h2>
                <dl className="mt-2 space-y-1 text-sm">{byDay.map(({ d, w }) => <div key={d} className="flex justify-between gap-3"><dt className="text-neutral-600">{d}</dt><dd className={w.length ? 'font-semibold' : 'text-neutral-400'}>{w.length ? w.map((x) => `${x.start}–${x.end}`).join(', ') : 'Fechado'}</dd></div>)}</dl>
              </section>
            )}
            <section className="rounded-3xl bg-white p-5 shadow-[var(--shadow-fluent)]">
              <h2 className="mb-2 font-black">Compartilhar</h2>
              <ShareButtons url={p.share.url} text={p.share.text} />
              <div className="mt-3 flex items-center justify-between">
                {token ? <button onClick={() => fav.mutate()} className="inline-flex items-center gap-1 text-sm font-bold"><Heart size={16} className={p.favorite ? 'fill-[#dc3c3d] text-[#dc3c3d]' : ''} /> {p.favorite ? 'Nos favoritos' : 'Favoritar'}</button> : <button onClick={() => navigate('/entrar')} className="inline-flex items-center gap-1 text-sm font-bold"><Heart size={16} /> Favoritar</button>}
                {!p.mine && <ReportButton type="profile" id={p.id} />}
              </div>
            </section>
          </aside>
        </div>
      </div>
      {!p.mine && (
        <div className="fixed inset-x-0 bottom-0 z-30 flex gap-2 border-t border-black/10 bg-white/95 p-3 backdrop-blur lg:hidden safe-bottom">
          <Link to={`/pedir?para=${p.slug}${p.category_slug ? `&servico=${p.category_slug}` : ''}`} className="btn-primary flex-1"><Send size={18} /> Orçamento</Link>
          {p.whatsapp_available ? <a href={`${API_URL}/profissionais/p/${p.slug}/whatsapp`} target="_blank" rel="noopener noreferrer nofollow" className="inline-flex flex-1 items-center justify-center gap-1.5 rounded-xl bg-[#25D366] font-extrabold"><MessageCircle size={18} /> WhatsApp</a>
            : <button onClick={() => setContact(true)} className="btn-dark flex-1"><MessagesSquare size={18} /> Mensagem</button>}
        </div>
      )}
      {hire !== false && <HireDialog p={p} service={hire} onClose={() => setHire(false)} />}
      {contact && <ContactDialog p={p} onClose={() => setContact(false)} />}
    </div>
  )
}

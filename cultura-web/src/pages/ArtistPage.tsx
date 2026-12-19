import { useEffect, useState, type FormEvent } from 'react'
import { Link, useNavigate, useParams } from 'react-router'
import { useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { CalendarDays, Check, Handshake, MapPin, MessageSquare, Pencil, Share2, UserPlus, Users } from 'lucide-react'
import { api } from '@/services/api'
import { messengerApi } from '@/messenger/api'
import { useAuthStore } from '@/stores/authStore'
import { Photo } from '@/components/Photo'
import { Avatar, Empty, PlatformChip, Player, ReportButton, Verified } from '@/components/Bits'
import { ShowCard } from '@/components/Cards'
import { PostCard } from '@/components/Post'
import { brl, fee, parseMoney, useCatalog, useMe } from '@/lib'
import { NotFound } from './InfoPages'
import { CityPicker } from '@/components/CityPicker'
import { ActivityTimeline, CredentialSections, ResumeHighlights, ShareButtons } from '@/components/Resume'
import type { ArtistDetail, Post } from '@/types'

function BookingForm({ a, onDone }: { a: ArtistDetail; onDone: () => void }) {
  const c = useCatalog()
  const me = useMe().data?.data
  const [f, setF] = useState({ event_type: 'bar', event_date: '', municipality_id: '', venue: '', audience: '', duration_min: '', budget: '', message: '', contact_name: me?.member?.display_name ?? '', contact_phone: '', contact_email: '', accept: false })
  const send = useMutation({ mutationFn: () => api(`/cultura/me/artists/${a.id}/bookings`, { method: 'POST', body: {
    event_type: f.event_type, event_date: f.event_date, municipality_id: Number(f.municipality_id), venue: f.venue || null, audience: f.audience ? Number(f.audience) : null,
    duration_min: f.duration_min ? Number(f.duration_min) : null, budget_cents: parseMoney(f.budget), message: f.message, contact_name: f.contact_name,
    contact_phone: f.contact_phone || null, contact_email: f.contact_email || null, accept_privacy: f.accept,
  } }) })
  if (send.isSuccess) return <div className="rounded-2xl bg-[#0aac23]/10 p-4"><p className="flex items-center gap-2 font-bold"><Check /> Pedido enviado!</p><p className="text-sm">{a.name} recebe seu pedido e responde por aqui. Acompanhe em <Link to="/meus-pedidos" className="underline">Pedidos que fiz</Link>.</p><button onClick={onDone} className="mt-2 text-sm underline">Fechar</button></div>
  if (me?.member && !me.member.adult) return <p className="text-sm">Pedir orçamento de show é só para maiores de 18 anos.</p>
  return (
    <form onSubmit={(e: FormEvent) => { e.preventDefault(); send.mutate() }} className="space-y-2 text-sm">
      <div className="grid grid-cols-2 gap-2">
        <label className="font-semibold">Tipo de evento<select value={f.event_type} onChange={(e) => setF({ ...f, event_type: e.target.value })} className="field mt-1">{c && Object.entries(c.event_types).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></label>
        <label className="font-semibold">Data<input required type="date" min={new Date().toISOString().slice(0, 10)} value={f.event_date} onChange={(e) => setF({ ...f, event_date: e.target.value })} className="field mt-1" /></label>
        <div className="col-span-2"><CityPicker required label="Cidade do evento" value={f.municipality_id ? Number(f.municipality_id) : null} current={a.uf ? { name: '', uf: a.uf } : null} onChange={(id) => setF({ ...f, municipality_id: id ? String(id) : '' })} /></div>
        <label className="font-semibold">Local<input maxLength={120} value={f.venue} onChange={(e) => setF({ ...f, venue: e.target.value })} className="field mt-1" /></label>
        <label className="font-semibold">Público (pessoas)<input inputMode="numeric" value={f.audience} onChange={(e) => setF({ ...f, audience: e.target.value.replace(/\D/g, '') })} className="field mt-1" /></label>
        <label className="font-semibold">Duração (min)<input inputMode="numeric" value={f.duration_min} onChange={(e) => setF({ ...f, duration_min: e.target.value.replace(/\D/g, '') })} className="field mt-1" /></label>
      </div>
      <label className="block font-semibold">Quanto você pode pagar (R$, opcional)<input inputMode="decimal" value={f.budget} onChange={(e) => setF({ ...f, budget: e.target.value })} className="field mt-1" /></label>
      <label className="block font-semibold">Conte do evento<textarea required minLength={10} maxLength={2000} rows={3} value={f.message} onChange={(e) => setF({ ...f, message: e.target.value })} placeholder="Horário, se tem som e palco, transporte, alimentação…" className="field mt-1 min-h-20 py-2" /></label>
      <div className="grid grid-cols-2 gap-2">
        <label className="font-semibold">Seu nome<input required minLength={2} maxLength={80} value={f.contact_name} onChange={(e) => setF({ ...f, contact_name: e.target.value })} className="field mt-1" /></label>
        <label className="font-semibold">WhatsApp<input inputMode="tel" value={f.contact_phone} onChange={(e) => setF({ ...f, contact_phone: e.target.value })} className="field mt-1" /></label>
      </div>
      <label className="block font-semibold">E-mail<input type="email" value={f.contact_email} onChange={(e) => setF({ ...f, contact_email: e.target.value })} className="field mt-1" /></label>
      <label className="flex items-start gap-2 text-xs"><input type="checkbox" required checked={f.accept} onChange={(e) => setF({ ...f, accept: e.target.checked })} className="mt-0.5 size-4 accent-ink" /> Concordo em enviar meus contatos para o artista responder. <Link to="/privacidade" className="underline">Privacidade</Link></label>
      {send.error && <p role="alert" className="rounded bg-red-50 p-2 text-red-800">{(send.error as Error).message}</p>}
      <button className="btn-dark w-full" disabled={send.isPending}>Enviar pedido de orçamento</button>
      <p className="text-xs text-neutral-500">O acerto final é entre você e o artista. A Cultura da Quebrada não cobra comissão.</p>
    </form>
  )
}

/** /@slug */
export function ArtistPage() {
  const { handle = '' } = useParams()
  const slug = handle.startsWith('@') ? handle.slice(1) : ''
  const token = useAuthStore((s) => s.token)
  const navigate = useNavigate()
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['artist', slug, !!token], queryFn: () => api<{ data: ArtistDetail }>(`/cultura/artists/${slug}`), enabled: !!slug, retry: false })
  const a = q.data?.data
  const posts = useInfiniteQuery({
    queryKey: ['posts', 'profile', a?.id], enabled: !!a,
    queryFn: ({ pageParam }) => api<{ data: Post[] }>(`/cultura/posts?profile_id=${a!.id}${pageParam ? `&before=${pageParam}` : ''}`),
    initialPageParam: 0, getNextPageParam: (last) => (last.data.length >= 20 ? last.data[last.data.length - 1].id : undefined),
  })
  const [booking, setBooking] = useState(false)
  const follow = useMutation({ mutationFn: () => api(`/cultura/me/follow/${a!.id}`, { method: 'POST' }), onSuccess: () => void qc.invalidateQueries({ queryKey: ['artist', slug] }) })
  const msg = useMutation({ mutationFn: () => messengerApi.invite(a!.user_id) })
  useEffect(() => { if (a) document.title = `${a.name} · ${a.kind_label} | Cultura da Quebrada` }, [a])
  if (!slug) return <NotFound />
  if (q.isLoading) return <div className="mx-auto max-w-5xl animate-pulse px-4 py-6"><div className="h-64 rounded-3xl bg-white" /></div>
  if (q.error || !a) return <div className="py-16 text-center"><h1 className="text-3xl font-black">Perfil não encontrado</h1><Link to="/artistas" className="btn-dark mt-6">Ver artistas</Link></div>
  const need = (fn: () => void) => () => { if (!token) { navigate('/entrar?volta=' + encodeURIComponent(location.pathname)); return } fn() }
  const share = () => { if (navigator.share) void navigator.share({ title: a.name, url: a.share.url }).catch(() => {}); else void navigator.clipboard?.writeText(a.share.url) }
  const social = a.links.filter((l) => l.type === 'social' || l.type === 'site' || l.type === 'portfolio')
  const listen = a.links.filter((l) => l.type === 'music' || l.type === 'video')
  const list = posts.data?.pages.flatMap((p) => p.data) ?? []

  return (
    <div className="pb-10">
      <section className="relative">
        <div className="h-44 bg-gradient-to-br from-brand via-[#ffb100] to-[#FF2E88] sm:h-64">{a.cover && <Photo photo={a.cover} sizes="100vw" eager className="h-full" />}</div>
        <div className="mx-auto max-w-5xl px-3 sm:px-4">
          <div className="-mt-14 flex flex-wrap items-end gap-4">
            <Avatar src={a.avatar?.url} name={a.name} size={120} className="ring-4 ring-mist" />
            <div className="min-w-0 flex-1 pb-1">
              <p className="text-xs font-extrabold uppercase tracking-widest text-neutral-500">{[a.kind_label, ...a.occupations.map((o) => o.label)].join(' · ')}{a.since_year && ` · desde ${a.since_year}`}</p>
              <h1 className="flex items-center gap-2 text-3xl font-black leading-tight sm:text-4xl">{a.name}<Verified on={a.verified} /></h1>
              {a.headline && <p className="text-neutral-700">{a.headline}</p>}
              {a.resume_counts && <div className="mt-2"><ResumeHighlights c={a.resume_counts} /></div>}
              <p className="mt-1 flex flex-wrap gap-x-3 text-sm text-neutral-600">{(a.region || a.municipality) && <span className="flex items-center gap-1"><MapPin size={14} />{a.region || a.municipality}{a.uf && ` - ${a.uf}`}</span>}<span className="flex items-center gap-1"><Users size={14} />{a.followers_count} seguidor(es)</span></p>
            </div>
            <div className="flex flex-wrap gap-2 pb-1">
              {a.mine ? <Link to="/painel" className="btn-dark min-h-10 px-4"><Pencil size={16} /> Editar perfil</Link> : <>
                <button onClick={need(() => follow.mutate())} aria-pressed={a.following} className={`min-h-10 px-4 ${a.following ? 'btn-dark' : 'btn-primary'}`}>{a.following ? <><Check size={16} /> Seguindo</> : <><UserPlus size={16} /> Seguir</>}</button>
                <button onClick={need(() => msg.mutate())} disabled={msg.isPending || msg.isSuccess} className="btn-ghost min-h-10 border border-neutral-300 bg-white px-3"><MessageSquare size={16} /> {msg.isSuccess ? 'Convite enviado' : 'Mensagem'}</button>
              </>}
              <button onClick={share} className="btn-ghost min-h-10 border border-neutral-300 bg-white px-3" aria-label="Compartilhar"><Share2 size={16} /></button>
            </div>
          </div>
          {msg.isSuccess && <p className="mt-2 text-sm text-neutral-600">Convite de conexão enviado pelo Messenger da Daquebrada. Quando {a.name} aceitar, a conversa abre no Messenger.</p>}
          {msg.error && <p role="alert" className="mt-2 text-sm text-red-700">{(msg.error as Error).message}</p>}
          {follow.error && <p role="alert" className="mt-2 text-sm text-red-700">{(follow.error as Error).message}</p>}
          {a.suspended && <p className="mt-3 rounded-xl bg-red-100 p-3 text-sm text-red-900">Este perfil está suspenso pela moderação e não aparece para o público.</p>}
        </div>
      </section>

      <div className="mx-auto mt-6 grid max-w-5xl gap-6 px-3 sm:px-4 lg:grid-cols-[1fr_340px]">
        <div className="min-w-0 space-y-6">
          {a.featured_player?.embed && <section aria-label="Ouça"><Player embed={a.featured_player.embed} title={`${a.name} no ${a.featured_player.label}`} label={a.featured_player.label} /></section>}
          {listen.length > 0 && <section><h2 className="mb-2 text-sm font-extrabold uppercase tracking-widest text-neutral-500">Ouça e assista</h2><div className="flex flex-wrap gap-2">{listen.map((l) => <PlatformChip key={l.id} l={l} />)}</div></section>}
          {a.bio && <section className="rounded-2xl bg-white p-5 ring-1 ring-black/5"><h2 className="mb-2 text-lg font-black">Sobre</h2><p className="whitespace-pre-line leading-relaxed">{a.bio}</p>
            {a.members.length > 0 && <><h3 className="mb-1 mt-4 font-black">Integrantes</h3><ul className="grid gap-1 text-sm sm:grid-cols-2">{a.members.map((m, i) => <li key={i}><b>{m.name}</b>{m.role && ` · ${m.role}`}</li>)}</ul></>}
            {a.segments.length > 0 && <p className="mt-4 flex flex-wrap items-center gap-1.5"><span className="text-xs font-bold uppercase tracking-wide text-neutral-500">Segmento cultural:</span>{a.segments.map((s) => <Link key={s.key} to={`/artistas?segment=${s.key}`} className="chip border-ink">{s.label}</Link>)}</p>}
            {a.tags.length > 0 && <p className="mt-2 flex flex-wrap gap-1.5">{a.tags.map((t) => <Link key={t.key} to={`/artistas?tag=${t.key}`} className="chip">{t.label}</Link>)}</p>}
          </section>}
          <ActivityTimeline items={a.activities ?? []} />
          <CredentialSections sections={a.credentials ?? []} />
          {a.mine && !a.activities?.length && !a.credentials?.some((x) => x.items.length) && <Link to="/painel/curriculo" className="block rounded-2xl border-2 border-dashed border-neutral-300 p-5 text-center font-bold">+ Adicione sua trajetória, formação, certificados e prêmios</Link>}
          <section>
            <h2 className="mb-3 text-xl font-black">Mural</h2>
            {list.length === 0 && !posts.isLoading && <Empty title="Nada publicado ainda." />}
            <div className="space-y-3">{list.map((p) => <PostCard key={p.id} p={p} onDeleted={() => void posts.refetch()} />)}</div>
            {posts.hasNextPage && <button onClick={() => void posts.fetchNextPage()} className="btn-ghost mt-3 w-full border border-neutral-300 bg-white">Mais publicações</button>}
          </section>
        </div>
        <aside className="space-y-4 lg:sticky lg:top-32 lg:self-start">
          {a.hireable && (
            <div className="rounded-2xl bg-ink p-5 text-paper">
              <p className="flex items-center gap-2 text-xs font-extrabold uppercase tracking-widest text-brand"><Handshake size={14} /> Contratar show</p>
              <p className="mt-1 text-2xl font-black">{fee(a.fee_from_cents, a.fee_to_cents)}</p>
              {a.fee_notes && <p className="text-sm text-neutral-300">{a.fee_notes}</p>}
              <p className="mt-1 text-xs text-neutral-400">Valor de referência informado pelo artista.</p>
              {!a.mine && (booking ? <div className="mt-3 rounded-xl bg-white p-3 text-ink"><BookingForm a={a} onDone={() => setBooking(false)} /></div>
                : <button onClick={need(() => setBooking(true))} className="btn-primary mt-3 w-full">Pedir orçamento</button>)}
            </div>
          )}
          {social.length > 0 && <div className="rounded-2xl bg-white p-5 ring-1 ring-black/5"><h2 className="mb-2 text-sm font-extrabold uppercase tracking-widest text-neutral-500">Redes</h2><div className="flex flex-wrap gap-2">{social.map((l) => <PlatformChip key={l.id} l={l} />)}</div></div>}
          <div className="rounded-2xl bg-white p-5 ring-1 ring-black/5">
            <h2 className="mb-2 flex items-center gap-2 text-sm font-extrabold uppercase tracking-widest text-neutral-500"><CalendarDays size={14} /> Próximos shows</h2>
            {a.shows.length === 0 ? <p className="text-sm text-neutral-600">Nenhum show marcado.</p> : <div className="space-y-2">{a.shows.map((s) => <ShowCard key={s.id} s={s} showArtist={false} />)}</div>}
          </div>
          {a.share && <ShareButtons url={a.share.url} text={a.share.text} />}
          {!a.mine && <div className="text-center"><ReportButton type="profile" id={a.id} /></div>}
          {a.hireable && a.fee_from_cents && <p className="text-center text-xs text-neutral-500">Cachê "a partir de" {brl(a.fee_from_cents)} é referência do artista, não tabela da Daquebrada.</p>}
        </aside>
      </div>
    </div>
  )
}

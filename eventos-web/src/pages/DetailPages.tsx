import { useCallback, useEffect, useState } from 'react'
import { Link, useParams, useSearchParams } from 'react-router'
import { useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { AtSign, CalendarPlus, Eye, Flag, Heart, Images, Loader2, MapPin, MessageCircle, Navigation, Send, Ticket, Trash2, UserCheck } from 'lucide-react'
import { api } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { ago, day, hour, longDate } from '@/lib'
import { CoverageCard, Empty, EventTile, Img, SectionTitle } from '@/components/Cards'
import { LessonContent, VideoFrame } from '@/components/LessonContent'
import { Lightbox } from '@/components/Lightbox'
import { ShareButtons } from '@/components/Bits'
import type { Comment, CoverageDetail, EventDetail, Paged, Photo, Partner } from '@/types'

function PartnerBox({ p }: { p: Partner }) {
  return (
    <Link to={p.url_path} className="flex items-center gap-3 rounded-2xl bg-neutral-900 p-3 ring-1 ring-white/10 hover:ring-brand">
      {p.avatar ? <Img p={p.avatar} sizes="56px" className="size-14 rounded-full object-cover" /> : <span className="grid size-14 place-items-center rounded-full bg-brand text-xl font-black text-ink">{p.name[0]}</span>}
      <span className="min-w-0"><span className="block text-xs font-bold uppercase tracking-wide text-brand">{p.kind_label}</span><span className="block truncate font-black text-white">{p.name}</span>{p.instagram && <span className="text-xs text-neutral-400"><AtSign size={11} className="inline" />{p.instagram}</span>}</span>
    </Link>
  )
}

/** /cobertura/:slug */
export function CoveragePage() {
  const { slug = '' } = useParams()
  const token = useAuthStore((s) => s.token)
  const qc = useQueryClient()
  const [sp, setSp] = useSearchParams()
  const q = useQuery({ queryKey: ['ev-coverage', slug, !!token], queryFn: () => api<{ data: CoverageDetail }>(`/eventos/coberturas/${slug}`) })
  const c = q.data?.data
  // Galeria: página 1 vem junto; as próximas sob demanda
  const [extra, setExtra] = useState<Photo[]>([])
  const [page, setPage] = useState(1)
  const [loadingMore, setLoadingMore] = useState(false)
  const [edits, setEdits] = useState<Record<number, Photo>>({})
  useEffect(() => { setExtra([]); setPage(1); setEdits({}) }, [slug, token])
  const photos = c ? [...c.photos.data, ...extra].map((p) => edits[p.id] ?? p) : []
  const last = c?.photos.meta.last_page ?? 1
  const more = useCallback(async () => {
    if (!c || loadingMore || page >= last) return
    setLoadingMore(true)
    try { const r = await api<Paged<Photo>>(`/eventos/coberturas/${slug}/fotos?page=${page + 1}`); setExtra((x) => [...x, ...r.data]); setPage(page + 1) } finally { setLoadingMore(false) }
  }, [c, loadingMore, page, last, slug])
  const fotoId = Number(sp.get('foto') ?? 0)
  const open = photos.findIndex((p) => p.id === fotoId)
  const setOpen = (i: number | null) => setSp((s) => { const n = new URLSearchParams(s); if (i === null) n.delete('foto'); else n.set('foto', String(photos[i].id)); return n }, { replace: i !== null && open >= 0 })
  const like = useMutation({ mutationFn: (on: boolean) => api('/eventos/curtir', { method: 'POST', body: { type: 'coverage', id: c!.id, on } }), onSuccess: () => void qc.invalidateQueries({ queryKey: ['ev-coverage', slug] }) })
  useEffect(() => { if (c) document.title = `${c.title} | Eventos da Quebrada` }, [c])
  useEffect(() => { if (c && window.location.hash === '#video') document.getElementById('video')?.scrollIntoView() }, [c])

  if (q.isLoading) return <div className="aspect-[21/9] animate-pulse bg-neutral-900" />
  if (q.isError || !c) return <div className="mx-auto max-w-3xl px-4 py-16"><Empty>Cobertura não encontrada. <Link to="/coberturas" className="font-bold text-brand underline">Ver todas</Link></Empty></div>

  return (
    <article>
      <header className="relative overflow-hidden bg-black">
        <div className="relative aspect-[4/3] max-h-[70vh] w-full sm:aspect-[21/9]">
          {c.cover ? <Img p={c.cover} sizes="100vw" eager className="absolute inset-0 size-full object-cover" /> : c.video_thumb ? <img src={c.video_thumb} alt="" className="absolute inset-0 size-full object-cover" /> : null}
          <div className="absolute inset-0 bg-gradient-to-t from-[#0B0B0B] via-black/40 to-transparent" />
          <div className="absolute inset-x-0 bottom-0 mx-auto max-w-5xl px-4 pb-6">
            <p className="text-sm font-bold uppercase tracking-widest text-brand">{[day(c.happened_on), c.city].filter(Boolean).join(' · ')}</p>
            <h1 className="mt-1 text-3xl font-black leading-tight tracking-tight text-white sm:text-5xl">{c.title}</h1>
            {c.subtitle && <p className="mt-2 text-lg text-neutral-200">{c.subtitle}</p>}
          </div>
        </div>
      </header>

      <div className="mx-auto max-w-5xl space-y-8 px-4 py-6">
        <div className="flex flex-wrap items-center gap-x-4 gap-y-2 text-sm text-neutral-400">
          {c.venue && <span><MapPin size={14} className="mr-1 inline" />{c.venue}</span>}
          {c.photos_count > 0 && <span><Images size={14} className="mr-1 inline" />{c.photos_count} fotos</span>}
          <span><Eye size={14} className="mr-1 inline" />{c.views.toLocaleString('pt-BR')}</span>
          {c.credit && <span>📷 {c.partner ? <Link to={`/parceiro/${c.partner.slug}`} className="font-semibold text-brand hover:underline">{c.credit}</Link> : c.credit}</span>}
          <span className="ml-auto flex items-center gap-2">
            {token ? <button onClick={() => like.mutate(!c.liked)} aria-pressed={c.liked} className={`inline-flex min-h-10 items-center gap-1.5 rounded-full px-3 font-bold ${c.liked ? 'bg-red-600 text-white' : 'bg-white/10 text-white hover:bg-white/20'}`}><Heart size={16} className={c.liked ? 'fill-white' : ''} /> {c.likes || 'Curtir'}</button>
              : <Link to={`/entrar?volta=${encodeURIComponent(`/cobertura/${slug}`)}`} className="inline-flex min-h-10 items-center gap-1.5 rounded-full bg-white/10 px-3 font-bold text-white"><Heart size={16} /> {c.likes || 'Curtir'}</Link>}
          </span>
        </div>

        {c.video && <section id="video" className="scroll-mt-28"><VideoFrame video={c.video} title={`Vídeo: ${c.title}`} cta="Assistir o vídeo" /></section>}
        {c.body && <LessonContent source={c.body} embeds={c.embeds} className="text-neutral-200" />}

        {photos.length > 0 && (
          <section aria-label="Galeria de fotos">
            <div className="mb-3 flex items-end justify-between"><h2 className="text-2xl font-black text-white">Fotos <span className="text-neutral-500">({c.photos_count})</span></h2><p className="text-xs text-neutral-500">Toque numa foto para ampliar, curtir, se marcar ou baixar</p></div>
            <div className="columns-2 gap-2 sm:columns-3 lg:columns-4">
              {photos.map((p, i) => (
                <button key={p.id} onClick={() => setOpen(i)} className="group relative mb-2 block w-full overflow-hidden rounded-lg bg-neutral-900 break-inside-avoid" aria-label={`Abrir foto ${i + 1}`}>
                  <Img p={p} sizes="(min-width:1024px) 25vw, (min-width:640px) 33vw, 50vw" className="w-full transition duration-300 group-hover:scale-[1.03]" alt={p.caption || `Foto ${i + 1} de ${c.title}`} />
                  {(p.me || p.liked) && <span className="absolute right-1.5 top-1.5 flex gap-1">{p.me && <span className="rounded-full bg-brand p-1 text-ink" title="Você se marcou"><UserCheck size={12} /></span>}{p.liked && <span className="rounded-full bg-red-600 p-1 text-white"><Heart size={12} className="fill-white" /></span>}</span>}
                </button>
              ))}
            </div>
            {page < last && <button onClick={() => void more()} disabled={loadingMore} className="btn mx-auto mt-4 flex bg-white/10 text-white hover:bg-white/20">{loadingMore && <Loader2 size={16} className="animate-spin" />} Mais fotos</button>}
          </section>
        )}

        <div className="flex flex-wrap items-center justify-between gap-3 border-y border-white/10 py-4">
          <ShareButtons url={`${window.location.origin}/cobertura/${c.slug}`} text={`${c.title} · fotos no Eventos da Quebrada`} />
          <Link to="/privacidade" className="text-xs text-neutral-500 hover:text-white"><Flag size={12} className="mr-1 inline" />Apareceu e não quer? Abra a foto e toque em “Remover foto”.</Link>
        </div>

        {(c.partner_full || c.event) && <div className="grid gap-3 sm:grid-cols-2">{c.partner_full && <PartnerBox p={c.partner_full} />}{c.event && <EventTile e={c.event} wide />}</div>}

        <Comments coverageId={c.id} slug={c.slug} enabled={c.comments_enabled} total={c.comments} />

        {c.related.length > 0 && <section><SectionTitle title="Veja também" /><div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">{c.related.map((r) => <CoverageCard key={r.id} c={r} />)}</div></section>}
      </div>

      {open >= 0 && <Lightbox photos={photos} index={open} total={c.photos_count} title={c.title} onIndex={(i) => setOpen(i)} onClose={() => setOpen(null)} onNeedMore={() => void more()} onChange={(p) => setEdits((e) => ({ ...e, [p.id]: p }))} />}
    </article>
  )
}

function Comments({ coverageId, slug, enabled, total }: { coverageId: number; slug: string; enabled: boolean; total: number }) {
  const token = useAuthStore((s) => s.token)
  const qc = useQueryClient()
  const [text, setText] = useState('')
  const q = useInfiniteQuery({
    queryKey: ['ev-comments', slug], initialPageParam: 1,
    queryFn: ({ pageParam }) => api<Paged<Comment>>(`/eventos/coberturas/${slug}/comentarios?page=${pageParam}`),
    getNextPageParam: (l) => (l.meta.page < l.meta.last_page ? l.meta.page + 1 : undefined),
  })
  const refresh = () => { void qc.invalidateQueries({ queryKey: ['ev-comments', slug] }); void qc.invalidateQueries({ queryKey: ['ev-coverage', slug] }) }
  const send = useMutation({ mutationFn: () => api(`/eventos/coberturas/${coverageId}/comentarios`, { method: 'POST', body: { body: text } }), onSuccess: () => { setText(''); refresh() } })
  const del = useMutation({ mutationFn: (id: number) => api(`/eventos/comentarios/${id}`, { method: 'DELETE' }), onSuccess: refresh })
  const report = useMutation({ mutationFn: (id: number) => api(`/eventos/comentarios/${id}/denunciar`, { method: 'POST' }) })
  const list = q.data?.pages.flatMap((p) => p.data) ?? []
  return (
    <section aria-labelledby="comentarios">
      <h2 id="comentarios" className="mb-3 flex items-center gap-2 text-xl font-black text-white"><MessageCircle size={20} /> Comentários {total > 0 && <span className="text-neutral-500">({total})</span>}</h2>
      {!enabled ? <p className="text-sm text-neutral-500">Comentários fechados nesta cobertura.</p> : token ? (
        <form onSubmit={(e) => { e.preventDefault(); if (text.trim()) send.mutate() }} className="mb-4 flex gap-2">
          <input value={text} onChange={(e) => setText(e.target.value)} maxLength={600} placeholder="Comente com respeito (sem links)" aria-label="Seu comentário" className="min-h-11 flex-1 rounded-xl border border-white/15 bg-neutral-900 px-3 text-white" />
          <button disabled={send.isPending || !text.trim()} className="btn-primary min-h-11" aria-label="Enviar comentário">{send.isPending ? <Loader2 size={16} className="animate-spin" /> : <Send size={16} />}</button>
        </form>
      ) : <p className="mb-4 text-sm text-neutral-400"><Link to={`/entrar?volta=${encodeURIComponent(`/cobertura/${slug}`)}`} className="font-bold text-brand underline">Entre</Link> para comentar.</p>}
      {send.error && <p role="alert" className="mb-2 text-sm text-red-400">{(send.error as Error).message}</p>}
      <ul className="space-y-3">{list.map((cm) => (
        <li key={cm.id} className="flex gap-3">
          {cm.user?.avatar ? <img src={cm.user.avatar} alt="" className="size-9 rounded-full object-cover" referrerPolicy="no-referrer" /> : <span className="grid size-9 shrink-0 place-items-center rounded-full bg-white/10 font-bold text-white">{cm.user?.name[0]}</span>}
          <div className="min-w-0 flex-1 rounded-2xl bg-neutral-900 px-3 py-2 ring-1 ring-white/5">
            <p className="text-xs text-neutral-500"><b className="text-neutral-200">{cm.user?.name}</b> · {ago(cm.at)}</p>
            <p className="text-neutral-200">{cm.body}</p>
            <p className="mt-1 flex gap-3 text-xs">{cm.mine ? <button onClick={() => del.mutate(cm.id)} className="text-neutral-500 hover:text-red-400"><Trash2 size={12} className="inline" /> Apagar</button>
              : token && <button onClick={() => report.mutate(cm.id)} disabled={report.isSuccess && report.variables === cm.id} className="text-neutral-500 hover:text-white">{report.isSuccess && report.variables === cm.id ? 'Denunciado' : 'Denunciar'}</button>}</p>
          </div>
        </li>
      ))}</ul>
      {q.hasNextPage && <button onClick={() => void q.fetchNextPage()} className="mt-3 text-sm font-bold text-brand">Ver mais comentários</button>}
    </section>
  )
}

/** /evento/:slug */
export function EventPage() {
  const { slug = '' } = useParams()
  const q = useQuery({ queryKey: ['ev-event', slug], queryFn: () => api<{ data: EventDetail }>(`/eventos/agenda/${slug}`) })
  const e = q.data?.data
  useEffect(() => { if (e) document.title = `${e.title} | Agenda | Eventos da Quebrada` }, [e])
  if (q.isLoading) return <div className="p-10"><Loader2 className="animate-spin text-brand" /></div>
  if (!e) return <div className="mx-auto max-w-3xl px-4 py-16"><Empty>Evento não encontrado. <Link to="/agenda" className="font-bold text-brand underline">Ver a agenda</Link></Empty></div>
  const gcal = `https://calendar.google.com/calendar/render?action=TEMPLATE&text=${encodeURIComponent(e.title)}&dates=${e.calendar.start}/${e.calendar.end}&ctz=${encodeURIComponent(e.calendar.tz)}&location=${encodeURIComponent([e.venue, e.address, e.city].filter(Boolean).join(', '))}&details=${encodeURIComponent(`${window.location.origin}${e.url_path}`)}`
  return (
    <div className="mx-auto max-w-6xl px-4 py-8">
      <div className="grid gap-8 lg:grid-cols-[minmax(0,420px)_1fr]">
        <div className="lg:sticky lg:top-28 lg:self-start">
          {e.flyer ? <Img p={e.flyer} sizes="(min-width:1024px) 420px, 100vw" eager className="w-full rounded-2xl ring-1 ring-white/10" alt={`Flyer: ${e.title}`} /> : <div className="grid aspect-[4/5] place-items-center rounded-2xl bg-gradient-to-br from-brand/30 to-black"><Ticket size={48} className="text-brand" /></div>}
        </div>
        <div className="space-y-5">
          {e.cancelled && <p className="rounded-xl bg-red-600 px-4 py-3 font-black uppercase text-white">Evento cancelado</p>}
          {e.past && !e.cancelled && <p className="rounded-xl bg-white/10 px-4 py-3 font-semibold text-neutral-300">Este evento já aconteceu.{e.coverages.length > 0 ? ' Veja a cobertura abaixo!' : ''}</p>}
          <div>
            <p className="text-sm font-bold uppercase tracking-widest text-brand">{longDate(e.starts_at)} · {hour(e.starts_at)}{e.ends_at ? ` às ${hour(e.ends_at)}` : ''}</p>
            <h1 className="mt-1 text-4xl font-black leading-tight tracking-tight text-white">{e.title}</h1>
            <p className="mt-2 flex flex-wrap gap-1.5">{e.genres.map((g) => <span key={g.slug} className="rounded-full bg-white/10 px-2.5 py-0.5 text-sm text-neutral-200">{g.name}</span>)}{e.age_rating && <span className="rounded-full border border-white/25 px-2.5 py-0.5 text-sm font-bold text-white">{e.age_rating === 'L' ? 'Livre' : `${e.age_rating}+`}</span>}</p>
          </div>
          <div className="space-y-2 rounded-2xl bg-neutral-900 p-4 ring-1 ring-white/10">
            <p className="font-bold text-white"><MapPin size={16} className="mr-1 inline text-brand" />{e.venue}</p>
            {(e.address || e.city) && <p className="text-sm text-neutral-400">{[e.address, e.city].filter(Boolean).join(' · ')}</p>}
            {e.price_text && <p className="text-sm text-neutral-200"><Ticket size={15} className="mr-1 inline text-brand" />{e.price_text}</p>}
            <div className="flex flex-wrap gap-2 pt-2">
              {e.ticket_url && !e.past && !e.cancelled && <a href={e.ticket_url} target="_blank" rel="noopener noreferrer nofollow" className="btn-primary"><Ticket size={18} /> Comprar ingresso</a>}
              <a href={e.maps_url} target="_blank" rel="noopener noreferrer" className="btn bg-white/10 text-white hover:bg-white/20"><Navigation size={18} /> Como chegar</a>
              {!e.past && !e.cancelled && <a href={gcal} target="_blank" rel="noopener noreferrer" className="btn bg-white/10 text-white hover:bg-white/20"><CalendarPlus size={18} /> Pôr na agenda</a>}
            </div>
            {e.ticket_url && <p className="pt-1 text-xs text-neutral-500">O ingresso é vendido pela plataforma do produtor. Confira o endereço do site antes de pagar.</p>}
          </div>
          {e.description && <LessonContent source={e.description} className="text-neutral-200" />}
          <ShareButtons url={`${window.location.origin}${e.url_path}`} text={`${e.title} · ${longDate(e.starts_at)}`} />
          {e.partner_full && <PartnerBox p={e.partner_full} />}
        </div>
      </div>
      {e.coverages.length > 0 && <section className="mt-12"><SectionTitle title="Cobertura deste evento" /><div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">{e.coverages.map((c) => <CoverageCard key={c.id} c={c} />)}</div></section>}
    </div>
  )
}

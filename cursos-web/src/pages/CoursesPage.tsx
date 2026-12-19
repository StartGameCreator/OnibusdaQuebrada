import { useEffect, useState } from 'react'
import { Link, useParams, useSearchParams } from 'react-router'
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { FileText, BookOpenCheck, Briefcase, CheckCircle2, ChevronLeft, Circle, Clock, ExternalLink, GraduationCap, ListVideo, Loader2, Play, PlayCircle, Search, X } from 'lucide-react'
import { api } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { hm, useAreas } from '@/lib'
import { ECOSYSTEM } from '@/ecosystem'
import { ShareButtons } from '@/components/Bits'
import { LessonContent, VideoFrame } from '@/components/LessonContent'
import type { CourseCard, CourseDetail, CourseLesson } from '@/types'


/** Capa: miniatura do YouTube ou uma capa desenhada (vídeos do Facebook não têm miniatura pública). */
function Cover({ c, className = '' }: { c: Pick<CourseCard, 'thumbnail_url' | 'title' | 'area'>; className?: string }) {
  return c.thumbnail_url
    ? <img src={c.thumbnail_url} alt="" loading="lazy" className={`aspect-video w-full object-cover ${className}`} />
    : (
      <div className={`grid aspect-video w-full place-items-center bg-ink p-4 text-center ${className}`} aria-hidden>
        <div><GraduationCap size={36} className="mx-auto text-brand" /><p className="mt-2 line-clamp-2 text-sm font-black text-white">{c.title}</p>{c.area && <p className="text-xs text-brand">{c.area}</p>}</div>
      </div>
    )
}

function Progress({ value }: { value: number }) {
  return (
    <div className="mt-2">
      <div className="h-1.5 overflow-hidden rounded-full bg-black/10" role="progressbar" aria-valuenow={value} aria-valuemin={0} aria-valuemax={100} aria-label="Seu progresso"><div className="h-full rounded-full bg-ok" style={{ width: `${value}%` }} /></div>
      <p className="mt-0.5 text-xs font-semibold text-ok">{value >= 100 ? 'Concluído' : `${value}% assistido`}</p>
    </div>
  )
}

export function CourseTile({ c }: { c: CourseCard }) {
  return (
    <Link to={c.url_path} className="group block overflow-hidden rounded-3xl bg-white shadow-[var(--shadow-fluent)] hover:ring-2 hover:ring-brand">
      <div className="relative">
        <Cover c={c} />
        <span className="absolute inset-0 grid place-items-center bg-black/0 transition group-hover:bg-black/25"><PlayCircle size={48} className="text-white opacity-0 drop-shadow transition group-hover:opacity-100" /></span>
        {c.featured && <span className="absolute left-2 top-2 rounded-full bg-brand px-2 py-0.5 text-xs font-black">Destaque</span>}
      </div>
      <div className="p-4">
        <p className="text-xs font-bold uppercase tracking-wide text-neutral-500">{[c.area, c.level_label].filter(Boolean).join(' · ')}</p>
        <h3 className="mt-0.5 line-clamp-2 font-black leading-tight">{c.title}</h3>
        {c.subtitle && <p className="mt-1 line-clamp-2 text-sm text-neutral-600">{c.subtitle}</p>}
        <p className="mt-2 flex flex-wrap gap-x-3 text-xs text-neutral-600">
          <span className="inline-flex items-center gap-1"><ListVideo size={13} /> {c.lessons_count} aula{c.lessons_count !== 1 ? 's' : ''}</span>
          {c.minutes > 0 && <span className="inline-flex items-center gap-1"><Clock size={13} /> {hm(c.minutes)}</span>}
          {c.providers.length > 0 && <span>{c.providers.join(', ')}</span>}
          {c.instructor && <span>com {c.instructor}</span>}
        </p>
        {c.my_percent != null && c.my_percent > 0 && <Progress value={c.my_percent} />}
      </div>
    </Link>
  )
}

/** Início — vitrine dos cursos (gratuitos, em vídeo). */
export function CoursesPage() {
  const allAreas = useAreas()
  const [sp, setSp] = useSearchParams()
  const q = sp.get('q') ?? '', area = sp.get('area') ?? '', level = sp.get('nivel') ?? '', page = Number(sp.get('pagina') ?? 1)
  const [text, setText] = useState(q)
  const set = (patch: Record<string, string | null>) => { const n = new URLSearchParams(sp); for (const [k, v] of Object.entries(patch)) { if (v) n.set(k, v); else n.delete(k) } if (!('pagina' in patch)) n.delete('pagina'); setSp(n, { replace: true }) }
  const params = new URLSearchParams({ ...(q && { q }), ...(area && { area }), ...(level && { level }), page: String(page) })
  const res = useQuery({ queryKey: ['courses', params.toString()], queryFn: () => api<{ data: CourseCard[]; continue: CourseCard[]; meta: { page: number; last_page: number; total: number; levels: Record<string, string>; areas: string[] } }>(`/cursos?${params}`), placeholderData: keepPreviousData })
  const d = res.data
  const areas = allAreas.filter((a) => d?.meta.areas.includes(a.slug))
  useEffect(() => { document.title = 'Cursos da Quebrada: cursos gratuitos em vídeo' }, [])
  useEffect(() => setText(q), [q])

  return (
    <div>
      <section className="bg-ink text-white">
        <div className="mx-auto max-w-7xl px-4 py-10">
          <p className="inline-flex items-center gap-2 rounded-full bg-brand px-3 py-1 text-sm font-black text-ink"><GraduationCap size={16} /> Cursos da Quebrada</p>
          <h1 className="mt-3 max-w-3xl text-4xl font-black tracking-tight">Aprenda uma profissão ou melhore a sua. De graça.</h1>
          <p className="mt-2 max-w-2xl text-neutral-300">Cursos em vídeo, organizados em aulas. Entre na sua conta para marcar as aulas assistidas e continuar de onde parou.</p>
          <form role="search" onSubmit={(e) => { e.preventDefault(); set({ q: text.trim() || null }) }} className="mt-5 flex max-w-xl items-center gap-2 rounded-2xl bg-white p-1.5 text-ink">
            <Search size={20} className="ml-2 text-neutral-500" /><input value={text} onChange={(e) => setText(e.target.value)} placeholder="O que você quer aprender?" aria-label="Buscar curso" className="min-h-11 flex-1 bg-transparent outline-none" />
            {q && <button type="button" aria-label="Limpar" onClick={() => { setText(''); set({ q: null }) }}><X size={18} /></button>}
            <button className="min-h-11 rounded-xl bg-brand px-4 font-bold">Buscar</button>
          </form>
        </div>
      </section>

      <div className="mx-auto max-w-7xl space-y-8 px-4 py-8">
        {d && d.continue.length > 0 && (
          <section>
            <h2 className="mb-3 text-2xl font-black">Continuar assistindo</h2>
            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">{d.continue.map((c) => <CourseTile key={c.id} c={c} />)}</div>
          </section>
        )}

        <section>
          <div className="mb-4 flex flex-wrap items-center gap-2" role="group" aria-label="Filtros">
            <button onClick={() => set({ area: null })} aria-pressed={!area} className={`chip ${!area ? 'chip-active' : ''}`}>Todas as áreas</button>
            {areas.map((a) => <button key={a.slug} onClick={() => set({ area: a.slug })} aria-pressed={area === a.slug} className={`chip ${area === a.slug ? 'chip-active' : ''}`}>{a.name}</button>)}
            <select aria-label="Nível" value={level} onChange={(e) => set({ nivel: e.target.value || null })} className="ml-auto min-h-10 rounded-xl border border-black/15 bg-white px-3 text-sm font-semibold">
              <option value="">Todos os níveis</option>
              {d && Object.entries(d.meta.levels).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
            </select>
          </div>
          {res.isLoading ? <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">{[0, 1, 2].map((i) => <div key={i} className="aspect-[4/3] animate-pulse rounded-3xl bg-white" />)}</div>
            : res.isError ? <p role="alert" className="text-alert">{(res.error as Error).message}</p>
            : !d?.data.length ? <p className="rounded-3xl bg-white p-6 text-neutral-600">{q || area || level ? 'Nenhum curso com esses filtros.' : 'Os cursos estão chegando. Volte em breve!'}</p>
            : <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">{d.data.map((c) => <CourseTile key={c.id} c={c} />)}</div>}
          {d && d.meta.last_page > 1 && (
            <nav className="mt-6 flex items-center justify-center gap-2" aria-label="Páginas">
              <button disabled={page <= 1} onClick={() => set({ pagina: String(page - 1) })} className="btn-ghost border border-black/10 disabled:opacity-40">Anterior</button>
              <span className="text-sm">Página {page} de {d.meta.last_page}</span>
              <button disabled={page >= d.meta.last_page} onClick={() => set({ pagina: String(page + 1) })} className="btn-ghost border border-black/10 disabled:opacity-40">Próxima</button>
            </nav>
          )}
        </section>

        <a href={ECOSYSTEM.profissionais.url} className="flex flex-wrap items-center gap-4 rounded-3xl bg-ink p-5 text-white hover:bg-neutral-800 sm:p-6">
          <span className="grid size-14 place-items-center rounded-2xl bg-brand text-ink"><Briefcase size={28} /></span>
          <span className="min-w-0 flex-1"><span className="block text-xl font-black">Aprendeu? Agora é trabalhar.</span><span className="text-neutral-300">Crie seu perfil no {ECOSYSTEM.profissionais.name}, coloque o curso no currículo e receba pedidos de clientes perto de você.</span></span>
          <span className="inline-flex min-h-11 items-center rounded-xl bg-brand px-4 font-bold text-ink">Seja profissional</span>
        </a>
      </div>
    </div>
  )
}

/** /meus-cursos — cursos começados e concluídos. */
export function MyCoursesPage() {
  const token = useAuthStore((s) => s.token)
  const q = useQuery({ queryKey: ['my-courses'], queryFn: () => api<{ data: CourseCard[] }>('/cursos/meus'), enabled: !!token })
  useEffect(() => { document.title = 'Meus cursos | Cursos da Quebrada' }, [])
  if (!token) return <div className="mx-auto max-w-md px-4 py-16 text-center"><h1 className="text-3xl font-black">Meus cursos</h1><p className="mt-2 text-neutral-600">Entre para ver os cursos que você começou.</p><Link to="/entrar?volta=/meus-cursos" className="btn-dark mt-6">Entrar</Link></div>
  const list = q.data?.data ?? []
  const doing = list.filter((c) => (c.my_percent ?? 0) < 100)
  const done = list.filter((c) => (c.my_percent ?? 0) >= 100)
  return (
    <div className="mx-auto max-w-7xl space-y-8 px-4 py-8">
      <h1 className="flex items-center gap-2 text-3xl font-black"><BookOpenCheck /> Meus cursos</h1>
      {q.isLoading ? <Loader2 className="animate-spin" /> : q.isError ? <p role="alert" className="text-alert">{(q.error as Error).message}</p> : !list.length ? (
        <p className="rounded-3xl bg-white p-6 text-neutral-600">Você ainda não marcou nenhuma aula. <Link to="/" className="font-bold underline">Escolha um curso</Link> e toque em “Marcar como assistida”.</p>
      ) : <>
        {doing.length > 0 && <section><h2 className="mb-3 text-xl font-black">Em andamento</h2><div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">{doing.map((c) => <CourseTile key={c.id} c={c} />)}</div></section>}
        {done.length > 0 && <section><h2 className="mb-3 text-xl font-black">Concluídos</h2><div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">{done.map((c) => <CourseTile key={c.id} c={c} />)}</div>
          <p className="mt-3 text-sm text-neutral-600">Dica: coloque os cursos concluídos no seu currículo do <a href={`${ECOSYSTEM.profissionais.url}/painel/curriculo`} className="font-bold underline">{ECOSYSTEM.profissionais.name}</a>.</p></section>}
      </>}
    </div>
  )
}

/** /cursos/:slug — página do curso com as aulas. */
export function CoursePage() {
  const { slug = '' } = useParams()
  const token = useAuthStore((s) => s.token)
  const qc = useQueryClient()
  const [sp, setSp] = useSearchParams()
  const q = useQuery({ queryKey: ['course', slug, !!token], queryFn: () => api<{ data: CourseDetail }>(`/cursos/${slug}`) })
  const c = q.data?.data
  const lessonId = Number(sp.get('aula') ?? 0)
  const lesson = c?.lessons.find((l) => l.id === lessonId) ?? c?.lessons[0]
  const done = new Set(c?.my_done_ids ?? [])
  const mark = useMutation({
    mutationFn: ({ id, on }: { id: number; on: boolean }) => api(`/cursos/aulas/${id}/progresso`, { method: 'POST', body: { done: on } }),
    onSuccess: () => { void qc.invalidateQueries({ queryKey: ['course', slug] }); void qc.invalidateQueries({ queryKey: ['courses'] }); void qc.invalidateQueries({ queryKey: ['my-courses'] }) },
  })
  useEffect(() => { if (c) document.title = `${c.title} | Cursos da Quebrada` }, [c])
  const go = (id: number) => { setSp({ aula: String(id) }, { replace: false }); window.scrollTo({ top: 0, behavior: 'smooth' }) }

  if (q.isLoading) return <div className="mx-auto max-w-7xl px-4 py-10"><Loader2 className="animate-spin" /></div>
  if (q.isError || !c) return <div className="mx-auto max-w-3xl px-4 py-10"><p className="font-bold">Curso não encontrado.</p><Link to="/" className="underline">Ver todos os cursos</Link></div>

  const idx = lesson ? c.lessons.findIndex((l) => l.id === lesson.id) : -1
  const next = idx >= 0 ? c.lessons[idx + 1] : undefined
  const modules = c.lessons.reduce<{ name: string | null; items: CourseLesson[] }[]>((acc, l) => {
    const last = acc[acc.length - 1]
    if (last && last.name === l.module) last.items.push(l); else acc.push({ name: l.module, items: [l] })
    return acc
  }, [])

  return (
    <div className="mx-auto max-w-7xl px-3 py-5 sm:px-4">
      <Link to="/" className="mb-3 inline-flex items-center gap-1 text-sm font-semibold hover:underline"><ChevronLeft size={16} /> Todos os cursos</Link>
      <div className="grid gap-5 lg:grid-cols-[1fr_380px]">
        <div className="space-y-4">
          {lesson?.video && <VideoFrame key={lesson.id} video={lesson.video} title={lesson.title} cta="Assistir aula" />}
          {lesson && (
            <section className="rounded-3xl bg-white p-5 shadow-[var(--shadow-fluent)]">
              <p className="text-xs font-bold uppercase tracking-wide text-neutral-500">Aula {idx + 1} de {c.lessons.length}{lesson.module ? ` · ${lesson.module}` : ''}{lesson.duration_minutes ? ` · ${hm(lesson.duration_minutes)} de vídeo` : ''}{lesson.reading_minutes ? ` · ${lesson.reading_minutes} min de leitura` : ''}{lesson.video ? ` · ${lesson.video.label}` : ''}</p>
              <h1 className="text-2xl font-black leading-tight">{lesson.title}</h1>
              {lesson.description && <p className="mt-2 text-lg text-neutral-700">{lesson.description}</p>}
              {lesson.content && <LessonContent source={lesson.content} embeds={lesson.embeds} className="mt-5 border-t border-black/5 pt-5" />}
              <div className="mt-4 flex flex-wrap gap-2">
                {token ? (
                  <button onClick={() => mark.mutate({ id: lesson.id, on: !done.has(lesson.id) })} disabled={mark.isPending} className={done.has(lesson.id) ? 'btn-ghost border border-ok text-ok' : 'btn-dark'}>
                    {mark.isPending ? <Loader2 size={16} className="animate-spin" /> : <CheckCircle2 size={16} />} {done.has(lesson.id) ? 'Assistida (desmarcar)' : 'Marcar como assistida'}
                  </button>
                ) : <Link to={`/entrar?volta=${encodeURIComponent(`/curso/${slug}`)}`} className="btn-ghost border border-black/10">Entre para salvar seu progresso</Link>}
                {next && <button onClick={() => { if (token && !done.has(lesson.id)) mark.mutate({ id: lesson.id, on: true }); go(next.id) }} className="btn-primary">Próxima aula <Play size={14} className="fill-ink" /></button>}
                {lesson.video && <a href={lesson.video.watch_url} target="_blank" rel="noopener noreferrer" className="btn-ghost border border-black/10"><ExternalLink size={16} /> Abrir no {lesson.video.label.replace('Playlist do ', '')}</a>}
              </div>
              {mark.error && <p role="alert" className="mt-2 text-sm text-alert">{(mark.error as Error).message}</p>}
            </section>
          )}
          <section className="rounded-3xl bg-white p-5 shadow-[var(--shadow-fluent)]">
            <p className="text-xs font-bold uppercase tracking-wide text-neutral-500">{[c.area, c.level_label].filter(Boolean).join(' · ')}</p>
            <h2 className="text-xl font-black">{c.title}</h2>
            {c.subtitle && <p className="text-neutral-700">{c.subtitle}</p>}
            <p className="mt-2 flex flex-wrap gap-x-4 text-sm text-neutral-600">
              <span>{c.lessons_count} aulas</span>{c.minutes > 0 && <span>{hm(c.minutes)} de vídeo</span>}{c.instructor && <span>Com {c.instructor}</span>}<span>{c.views.toLocaleString('pt-BR')} visitas</span>
            </p>
            {c.description && <p className="mt-3 whitespace-pre-line">{c.description}</p>}
            <div className="mt-4"><ShareButtons url={`${window.location.origin}${c.url_path}`} text={`Curso gratuito: ${c.title}`} /></div>
          </section>
        </div>

        <aside className="lg:sticky lg:top-24 lg:self-start">
          <section className="rounded-3xl bg-white p-3 shadow-[var(--shadow-fluent)]" aria-label="Aulas do curso">
            <div className="px-2 pb-2 pt-1"><h2 className="font-black">Aulas</h2>{c.my_percent != null && <Progress value={c.my_percent} />}</div>
            <div className="max-h-[70vh] overflow-y-auto">
              {modules.map((m, mi) => (
                <div key={mi}>
                  {m.name && <p className="px-2 pb-1 pt-3 text-xs font-black uppercase tracking-wide text-neutral-500">{m.name}</p>}
                  <ol>{m.items.map((l) => {
                    const n = c.lessons.indexOf(l) + 1
                    const cur = lesson?.id === l.id
                    return (
                      <li key={l.id}><button onClick={() => go(l.id)} aria-current={cur ? 'true' : undefined} className={`flex w-full items-start gap-2 rounded-xl p-2 text-left text-sm hover:bg-black/5 ${cur ? 'bg-brand/30' : ''}`}>
                        {done.has(l.id) ? <CheckCircle2 size={18} className="mt-0.5 shrink-0 text-ok" aria-label="assistida" /> : <Circle size={18} className="mt-0.5 shrink-0 text-neutral-400" aria-hidden />}
                        <span className="min-w-0 flex-1"><span className="font-semibold">{n}. {l.title}</span><span className="flex items-center gap-1 text-xs text-neutral-500">{l.video ? <><PlayCircle size={12} /> {l.video.label}{l.duration_minutes ? ` · ${hm(l.duration_minutes)}` : ''}</> : <><FileText size={12} /> Texto{l.reading_minutes ? ` · ${l.reading_minutes} min` : ''}</>}</span></span>
                      </button></li>
                    )
                  })}</ol>
                </div>
              ))}
            </div>
          </section>
          {c.related.length > 0 && <section className="mt-4"><h2 className="mb-2 font-black">Veja também</h2><div className="space-y-3">{c.related.map((r) => <CourseTile key={r.id} c={r} />)}</div></section>}
        </aside>
      </div>
    </div>
  )
}

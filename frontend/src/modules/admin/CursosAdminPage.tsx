import { useEffect, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowDown, ArrowUp, ExternalLink, Eye, GraduationCap, Loader2, Pencil, Plus, Trash2, X } from 'lucide-react'
import { api } from '@/services/api'
import { ErrorState, Loading, PageHeader } from '@/components/States'
import { ECOSYSTEM } from '@/ecosystem'
import { LessonContent, VideoFrame, type EmbedVideo } from './cursos/LessonContent'

type Video = EmbedVideo
interface Lesson { id: number; module: string | null; title: string; description: string | null; content: string | null; embeds: Record<string, Video>; duration_minutes: number | null; position: number; video: Video | null }
interface Course {
  id: number; slug: string; title: string; subtitle: string | null; description?: string | null; area_slug: string | null; area: string | null; level: string; level_label: string
  instructor: string | null; featured: boolean; sort?: number; status: 'draft' | 'published' | 'archived'; lessons_count: number; minutes: number; thumbnail_url: string | null; views: number; url_path: string; lessons?: Lesson[]
}
interface Area { slug: string; name: string }

const box = 'rounded-xl bg-white p-4 ring-1 ring-black/5 dark:bg-neutral-900'
const input = 'w-full rounded-lg border border-neutral-300 bg-white px-2 py-2 text-sm dark:border-neutral-700 dark:bg-neutral-900'
const STATUS: Record<Course['status'], [string, string]> = { draft: ['Rascunho', 'bg-neutral-200 text-neutral-800'], published: ['Publicado', 'bg-green-100 text-green-800'], archived: ['Arquivado', 'bg-amber-100 text-amber-900'] }
const PLATFORMS = 'YouTube (vídeo, Shorts, live, playlist), Facebook, Instagram (post, reel), TikTok, Vimeo, Dailymotion e Google Drive'

/** Painel → Cursos: cursos já gravados no YouTube/Facebook, organizados em aulas (iframe). */
export function CursosAdminPage() {
  const qc = useQueryClient()
  const [sel, setSel] = useState<number | 'new' | null>(null)
  const list = useQuery({ queryKey: ['admin-courses'], queryFn: () => api<{ data: Course[]; meta: { levels: Record<string, string> } }>('/admin/cursos') })
  const areas = useQuery({ queryKey: ['pros-catalog'], queryFn: () => api<{ data: { areas: Area[] } }>('/profissionais/catalog'), staleTime: 30 * 60_000 }).data?.data.areas ?? []
  const refresh = () => void qc.invalidateQueries({ queryKey: ['admin-courses'] })

  return (
    <div className="space-y-6">
      <PageHeader title="Cursos" subtitle="O conteúdo das aulas é escrito aqui, no projeto; os vídeos continuam nas plataformas onde foram publicados (YouTube, Facebook, Instagram, TikTok, Vimeo, Dailymotion, Google Drive). Aparecem em cursos.daquebrada.app.br." />
      <div className="grid gap-4 xl:grid-cols-[360px_1fr]">
        <section className={box}>
          <div className="mb-2 flex items-center justify-between"><h2 className="font-bold">Seus cursos</h2><button onClick={() => setSel('new')} className="inline-flex items-center gap-1 rounded-lg bg-neutral-900 px-3 py-1.5 text-sm font-semibold text-white"><Plus size={16} /> Novo curso</button></div>
          {list.isLoading ? <Loading /> : list.isError ? <ErrorState error={list.error} /> : !list.data?.data.length ? <p className="text-sm text-neutral-500">Nenhum curso ainda. Comece pelo "Novo curso".</p> : (
            <ul className="divide-y divide-neutral-100 dark:divide-neutral-800">{list.data.data.map((c) => (
              <li key={c.id}><button onClick={() => setSel(c.id)} aria-pressed={sel === c.id} className={`flex w-full gap-3 rounded-lg p-2 text-left hover:bg-neutral-50 dark:hover:bg-neutral-800 ${sel === c.id ? 'bg-yellow-50 dark:bg-neutral-800' : ''}`}>
                {c.thumbnail_url ? <img src={c.thumbnail_url} alt="" className="h-12 w-20 shrink-0 rounded object-cover" /> : <span className="grid h-12 w-20 shrink-0 place-items-center rounded bg-neutral-900 text-yellow-400"><GraduationCap size={20} /></span>}
                <span className="min-w-0 flex-1 text-sm">
                  <span className="line-clamp-2 font-semibold">{c.title}</span>
                  <span className="mt-0.5 flex flex-wrap items-center gap-1 text-xs text-neutral-500"><span className={`rounded px-1.5 font-semibold ${STATUS[c.status][1]}`}>{STATUS[c.status][0]}</span>{c.lessons_count} aulas · {c.views} visitas</span>
                </span>
              </button></li>
            ))}</ul>
          )}
        </section>
        <div>
          {sel === null ? <section className={`${box} text-sm text-neutral-500`}>Escolha um curso à esquerda ou crie um novo.</section>
            : <Editor key={sel} id={sel === 'new' ? null : sel} areas={areas} levels={list.data?.meta.levels ?? {}} onSaved={(id) => { refresh(); setSel(id) }} onDeleted={() => { refresh(); setSel(null) }} />}
        </div>
      </div>
    </div>
  )
}

function Editor({ id, areas, levels, onSaved, onDeleted }: { id: number | null; areas: Area[]; levels: Record<string, string>; onSaved: (id: number) => void; onDeleted: () => void }) {
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['admin-course', id], queryFn: () => api<{ data: Course }>(`/admin/cursos/${id}`), enabled: !!id })
  const c = q.data?.data
  const [f, setF] = useState({ title: '', subtitle: '', description: '', area_slug: '', level: 'beginner', instructor: '', featured: false, sort: '0' })
  useEffect(() => { if (c) setF({ title: c.title, subtitle: c.subtitle ?? '', description: c.description ?? '', area_slug: c.area_slug ?? '', level: c.level, instructor: c.instructor ?? '', featured: c.featured, sort: String(c.sort ?? 0) }) }, [c])
  const reload = () => { void qc.invalidateQueries({ queryKey: ['admin-course', id] }); void qc.invalidateQueries({ queryKey: ['admin-courses'] }) }
  const save = useMutation({
    mutationFn: () => { const body = { ...f, area_slug: f.area_slug || null, sort: Number(f.sort) || 0 }; return id ? api<{ data: Course }>(`/admin/cursos/${id}`, { method: 'PUT', body }) : api<{ data: Course }>('/admin/cursos', { method: 'POST', body }) },
    onSuccess: (r) => { reload(); onSaved(r.data.id) },
  })
  const status = useMutation({ mutationFn: (s: Course['status']) => api(`/admin/cursos/${id}/status`, { method: 'POST', body: { status: s } }), onSuccess: reload })
  const del = useMutation({ mutationFn: () => api(`/admin/cursos/${id}`, { method: 'DELETE' }), onSuccess: onDeleted })
  const site = ECOSYSTEM.cursos.url

  if (id && q.isLoading) return <Loading />
  if (id && q.isError) return <ErrorState error={q.error} />
  return (
    <div className="space-y-4">
      <form className={`${box} space-y-3`} onSubmit={(e) => { e.preventDefault(); save.mutate() }}>
        <div className="flex flex-wrap items-center gap-2">
          <h2 className="font-bold">{id ? 'Dados do curso' : 'Novo curso'}</h2>
          {c && <span className={`rounded px-2 py-0.5 text-xs font-semibold ${STATUS[c.status][1]}`}>{STATUS[c.status][0]}</span>}
          {c?.status === 'published' && <a href={`${site}${c.url_path}`} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 text-sm font-semibold text-blue-700 hover:underline">Ver no site <ExternalLink size={13} /></a>}
        </div>
        <div className="grid gap-3 md:grid-cols-2">
          <label className="text-sm font-semibold md:col-span-2">Título<input required minLength={3} maxLength={160} value={f.title} onChange={(e) => setF({ ...f, title: e.target.value })} className={input} /></label>
          <label className="text-sm font-semibold md:col-span-2">Subtítulo (uma linha sobre o que a pessoa aprende)<input maxLength={220} value={f.subtitle} onChange={(e) => setF({ ...f, subtitle: e.target.value })} className={input} /></label>
          <label className="text-sm font-semibold">Área<select value={f.area_slug} onChange={(e) => setF({ ...f, area_slug: e.target.value })} className={input}><option value="">Sem área</option>{areas.map((a) => <option key={a.slug} value={a.slug}>{a.name}</option>)}</select></label>
          <label className="text-sm font-semibold">Nível<select value={f.level} onChange={(e) => setF({ ...f, level: e.target.value })} className={input}>{Object.entries(levels).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></label>
          <label className="text-sm font-semibold">Professor(a) / canal<input maxLength={120} value={f.instructor} onChange={(e) => setF({ ...f, instructor: e.target.value })} className={input} /></label>
          <label className="text-sm font-semibold">Ordem na vitrine (menor aparece antes)<input type="number" value={f.sort} onChange={(e) => setF({ ...f, sort: e.target.value })} className={input} /></label>
          <label className="text-sm font-semibold md:col-span-2">Descrição<textarea rows={5} maxLength={8000} value={f.description} onChange={(e) => setF({ ...f, description: e.target.value })} className={input} /></label>
          <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={f.featured} onChange={(e) => setF({ ...f, featured: e.target.checked })} /> Destaque (aparece primeiro)</label>
        </div>
        {(save.error || status.error || del.error) && <p role="alert" className="text-sm text-red-700">{((save.error || status.error || del.error) as Error).message}</p>}
        <div className="flex flex-wrap gap-2">
          <button disabled={save.isPending} className="inline-flex items-center gap-1 rounded-lg bg-neutral-900 px-3 py-2 text-sm font-semibold text-white">{save.isPending && <Loader2 size={14} className="animate-spin" />} {id ? 'Salvar' : 'Criar curso'}</button>
          {c && c.status !== 'published' && <button type="button" onClick={() => status.mutate('published')} className="rounded-lg bg-green-700 px-3 py-2 text-sm font-semibold text-white">Publicar</button>}
          {c && c.status === 'published' && <button type="button" onClick={() => status.mutate('draft')} className="rounded-lg border border-neutral-300 px-3 py-2 text-sm font-semibold">Voltar para rascunho</button>}
          {c && c.status !== 'archived' && <button type="button" onClick={() => status.mutate('archived')} className="rounded-lg border border-neutral-300 px-3 py-2 text-sm font-semibold">Arquivar</button>}
          {c && <button type="button" onClick={() => { if (confirm(`Apagar o curso "${c.title}" e todas as aulas? O progresso dos alunos também some.`)) del.mutate() }} className="ml-auto inline-flex items-center gap-1 rounded-lg px-3 py-2 text-sm font-semibold text-red-700"><Trash2 size={14} /> Apagar</button>}
        </div>
      </form>
      {c && <Lessons course={c} onChange={reload} />}
    </div>
  )
}

function Lessons({ course, onChange }: { course: Course; onChange: () => void }) {
  const [edit, setEdit] = useState<Lesson | 'new' | null>(null)
  const lessons = course.lessons ?? []
  const order = useMutation({ mutationFn: (ids: number[]) => api(`/admin/cursos/${course.id}/aulas/ordem`, { method: 'POST', body: { ids } }), onSuccess: onChange })
  const del = useMutation({ mutationFn: (lid: number) => api(`/admin/cursos/aulas/${lid}`, { method: 'DELETE' }), onSuccess: onChange })
  const move = (i: number, d: -1 | 1) => { const ids = lessons.map((l) => l.id); const j = i + d; if (j < 0 || j >= ids.length) return; [ids[i], ids[j]] = [ids[j], ids[i]]; order.mutate(ids) }
  return (
    <section className={box}>
      <div className="mb-2 flex items-center justify-between"><h2 className="font-bold">Aulas ({lessons.length})</h2><button onClick={() => setEdit('new')} className="inline-flex items-center gap-1 rounded-lg bg-neutral-900 px-3 py-1.5 text-sm font-semibold text-white"><Plus size={16} /> Nova aula</button></div>
      {edit && <LessonForm course={course} l={edit === 'new' ? null : edit} lastModule={lessons[lessons.length - 1]?.module ?? ''} onClose={() => setEdit(null)} onSaved={() => { setEdit(null); onChange() }} />}
      {!lessons.length ? <p className="text-sm text-neutral-500">Nenhuma aula. Cole o link do primeiro vídeo em "Nova aula".</p> : (
        <ol className="divide-y divide-neutral-100 dark:divide-neutral-800">{lessons.map((l, i) => (
          <li key={l.id} className="flex items-center gap-3 py-2 text-sm">
            <span className="w-6 text-right font-bold text-neutral-500">{i + 1}</span>
            {l.video?.thumbnail_url ? <img src={l.video.thumbnail_url} alt="" className="h-10 w-16 shrink-0 rounded object-cover" /> : <span className="grid h-10 w-16 shrink-0 place-items-center rounded bg-blue-50 text-center text-[10px] font-bold leading-tight text-blue-800">{l.video ? l.video.label : 'Texto'}</span>}
            <span className="min-w-0 flex-1"><span className="font-semibold">{l.title}</span><span className="block text-xs text-neutral-500">{[l.module, l.video ? l.video.label : 'só texto', l.content && `texto com ${l.content.trim().split(/\s+/).length} palavras`, Object.keys(l.embeds ?? {}).length > 0 && `${Object.keys(l.embeds).length} vídeo(s) no texto`, l.duration_minutes && `${l.duration_minutes} min`].filter(Boolean).join(' · ')}</span></span>
            <button onClick={() => move(i, -1)} disabled={i === 0 || order.isPending} aria-label="Subir" className="rounded p-1 hover:bg-neutral-100 disabled:opacity-30 dark:hover:bg-neutral-800"><ArrowUp size={16} /></button>
            <button onClick={() => move(i, 1)} disabled={i === lessons.length - 1 || order.isPending} aria-label="Descer" className="rounded p-1 hover:bg-neutral-100 disabled:opacity-30 dark:hover:bg-neutral-800"><ArrowDown size={16} /></button>
            <button onClick={() => setEdit(l)} aria-label="Editar aula" className="rounded p-1 hover:bg-neutral-100 dark:hover:bg-neutral-800"><Pencil size={16} /></button>
            <button onClick={() => { if (confirm(`Apagar a aula "${l.title}"?`)) del.mutate(l.id) }} aria-label="Apagar aula" className="rounded p-1 text-red-700 hover:bg-red-50"><Trash2 size={16} /></button>
          </li>
        ))}</ol>
      )}
      {(order.error || del.error) && <p role="alert" className="mt-2 text-sm text-red-700">{((order.error || del.error) as Error).message}</p>}
    </section>
  )
}

function LessonForm({ course, l, lastModule, onClose, onSaved }: { course: Course; l: Lesson | null; lastModule: string; onClose: () => void; onSaved: () => void }) {
  const [f, setF] = useState({ video: l?.video?.watch_url ?? '', title: l?.title ?? '', module: l?.module ?? lastModule, description: l?.description ?? '', content: l?.content ?? '', duration_minutes: l?.duration_minutes ? String(l.duration_minutes) : '' })
  const [preview, setPreview] = useState<Video | null>(l?.video ?? null)
  const [tab, setTab] = useState<'write' | 'preview'>('write')
  const check = useMutation({ mutationFn: (video: string) => api<{ data: Video }>('/admin/cursos/video-preview', { method: 'POST', body: { video } }), onSuccess: (r) => setPreview(r.data), onError: () => setPreview(null) })
  const contentPreview = useMutation({ mutationFn: (content: string) => api<{ data: { embeds: Record<string, Video> } }>('/admin/cursos/content-preview', { method: 'POST', body: { content } }) })
  const save = useMutation({
    mutationFn: () => { const body = { ...f, video: f.video.trim() || null, content: f.content.trim() || null, description: f.description.trim() || null, module: f.module || null, duration_minutes: f.duration_minutes ? Number(f.duration_minutes) : null }; return l ? api(`/admin/cursos/aulas/${l.id}`, { method: 'PUT', body }) : api(`/admin/cursos/${course.id}/aulas`, { method: 'POST', body }) },
    onSuccess: onSaved,
  })
  const insert = (snippet: string) => setF((x) => ({ ...x, content: `${x.content.replace(/\s*$/, '')}${x.content.trim() ? '\n\n' : ''}${snippet}` }))
  const tool = 'rounded border border-neutral-300 bg-white px-2 py-1 text-xs font-semibold hover:bg-neutral-100 dark:border-neutral-700 dark:bg-neutral-900'
  return (
    <form onSubmit={(e) => { e.preventDefault(); save.mutate() }} className="mb-4 space-y-3 rounded-lg bg-neutral-50 p-3 dark:bg-neutral-800">
      <div className="flex items-center justify-between"><h3 className="font-semibold">{l ? 'Editar aula' : 'Nova aula'}</h3><button type="button" onClick={onClose} aria-label="Fechar"><X size={18} /></button></div>
      <div className="grid gap-3 md:grid-cols-[2fr_1fr_120px]">
        <label className="text-sm font-semibold">Título da aula<input required minLength={2} maxLength={160} value={f.title} onChange={(e) => setF({ ...f, title: e.target.value })} className={input} /></label>
        <label className="text-sm font-semibold">Módulo (opcional)<input maxLength={120} value={f.module} onChange={(e) => setF({ ...f, module: e.target.value })} placeholder="Módulo 1: Básico" className={input} /></label>
        <label className="text-sm font-semibold">Minutos de vídeo<input inputMode="numeric" value={f.duration_minutes} onChange={(e) => setF({ ...f, duration_minutes: e.target.value.replace(/\D/g, '').slice(0, 4) })} className={input} /></label>
      </div>
      <label className="block text-sm font-semibold">Resumo (uma ou duas frases, opcional)<input maxLength={500} value={f.description} onChange={(e) => setF({ ...f, description: e.target.value })} placeholder="O que a pessoa aprende nesta aula" className={input} /></label>

      <fieldset className="rounded-lg border border-neutral-200 p-3 dark:border-neutral-700">
        <legend className="px-1 text-sm font-bold">Vídeo principal (opcional)</legend>
        <textarea rows={2} value={f.video} onChange={(e) => { setF({ ...f, video: e.target.value }); setPreview(null) }} onBlur={() => f.video.trim() && check.mutate(f.video)} placeholder="Link ou código de incorporar: youtube.com/watch?v=…  ·  instagram.com/reel/…  ·  tiktok.com/@perfil/video/…  ·  vimeo.com/…" className={input} />
        <p className="mt-1 text-xs text-neutral-500">{PLATFORMS}. Links curtos (fb.watch, vm.tiktok.com) não servem: abra o vídeo e copie o endereço completo. O vídeo precisa ser público e permitir incorporação. Aula sem vídeo vira aula de leitura.</p>
        {check.isPending && <p className="text-xs text-neutral-500"><Loader2 size={12} className="inline animate-spin" /> conferindo o vídeo…</p>}
        {check.error && <p role="alert" className="text-sm text-red-700">{(check.error as Error).message}</p>}
        {preview && <div className="mt-2 max-w-md"><p className="mb-1 flex items-center gap-1 text-xs font-semibold text-green-700"><Eye size={12} /> {preview.label} reconhecido.</p><VideoFrame video={preview} title="Prévia do vídeo" /></div>}
      </fieldset>

      <fieldset className="rounded-lg border border-neutral-200 p-3 dark:border-neutral-700">
        <legend className="px-1 text-sm font-bold">Conteúdo da aula (escrito aqui)</legend>
        <div className="mb-2 flex flex-wrap items-center gap-1" role="tablist" aria-label="Editor">
          <button type="button" role="tab" aria-selected={tab === 'write'} onClick={() => setTab('write')} className={`${tool} ${tab === 'write' ? 'ring-2 ring-neutral-900' : ''}`}>Escrever</button>
          <button type="button" role="tab" aria-selected={tab === 'preview'} onClick={() => { setTab('preview'); contentPreview.mutate(f.content) }} className={`${tool} ${tab === 'preview' ? 'ring-2 ring-neutral-900' : ''}`}>Prévia</button>
          {tab === 'write' && <>
            <span className="mx-1 h-5 w-px bg-neutral-300" aria-hidden />
            <button type="button" className={tool} onClick={() => insert('## Título da seção')}>Título</button>
            <button type="button" className={tool} onClick={() => insert('- item\n- item')}>Lista</button>
            <button type="button" className={tool} onClick={() => insert('1. passo\n2. passo')}>Passo a passo</button>
            <button type="button" className={tool} onClick={() => insert('> **Dica:** escreva a dica aqui')}>Dica</button>
            <button type="button" className={tool} onClick={() => insert('> **Atenção:** cuidado importante aqui')}>Atenção</button>
            <button type="button" className={tool} onClick={() => insert('> **Exercício:** descreva a tarefa')}>Exercício</button>
            <button type="button" className={tool} onClick={() => insert('![legenda da imagem](https://endereco-da-imagem.jpg)')}>Imagem</button>
            <button type="button" className={tool} onClick={() => insert('https://www.youtube.com/watch?v=')}>Vídeo no texto</button>
          </>}
        </div>
        {tab === 'write' ? (
          <textarea rows={14} maxLength={100000} value={f.content} onChange={(e) => setF({ ...f, content: e.target.value })} className={`${input} font-mono`} placeholder={'Escreva a aula. Exemplo:\n\n## O que você vai precisar\n\n- Alicate\n- Fita isolante\n\n> **Atenção:** desligue o disjuntor antes de começar.\n\nhttps://www.tiktok.com/@perfil/video/123...'} />
        ) : contentPreview.isPending ? <Loading /> : (
          <div className="max-h-[60vh] overflow-y-auto rounded-lg bg-white p-4 dark:bg-neutral-900">{f.content.trim() ? <LessonContent source={f.content} embeds={contentPreview.data?.data.embeds ?? {}} /> : <p className="text-sm text-neutral-500">Nada escrito ainda.</p>}</div>
        )}
        <p className="mt-1 text-xs text-neutral-500">Formatação: <code>## Título</code>, <code>**negrito**</code>, <code>*itálico*</code>, <code>- lista</code>, <code>1. passo</code>, <code>&gt; **Dica:**</code>, <code>---</code>, <code>[texto](https://link)</code>, <code>![legenda](https://imagem)</code>, blocos com <code>```</code>. Um link de vídeo sozinho numa linha (com linha em branco antes e depois) vira player, de qualquer plataforma aceita.</p>
      </fieldset>

      {save.error && <p role="alert" className="text-sm text-red-700">{(save.error as Error).message}</p>}
      <div className="flex gap-2"><button type="button" onClick={onClose} className="rounded-lg border border-neutral-300 px-3 py-2 text-sm">Cancelar</button><button disabled={save.isPending} className="inline-flex items-center gap-1 rounded-lg bg-neutral-900 px-3 py-2 text-sm font-semibold text-white">{save.isPending && <Loader2 size={14} className="animate-spin" />} Salvar aula</button></div>
    </form>
  )
}

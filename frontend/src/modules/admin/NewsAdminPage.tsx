import { useEffect, useRef, useState, type FormEvent } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Bold, Eye, Heading2, ImagePlus, Italic, Link2, List, Quote, Upload, Video } from 'lucide-react'
import { api, apiUpload, ApiError } from '@/services/api'
import { Loading } from '@/components/States'
import { Markdown } from '@/modules/news/Markdown'
import { NewsAssistant } from './NewsAssistant'
import { VideoPlayer } from '@/modules/news/VideoPlayer'
import { parseVideo, videoInfo, type VideoInfo } from '@/modules/news/videoEmbed'
import { useTab } from '@/modules/admin/useTab'
import { hasRole, useAuthStore } from '@/stores/authStore'

interface Row { id: number; slug: string; portal?: string; state_uf?: string | null; title: string; status: string; is_featured: boolean; is_breaking: boolean; category: { name: string; color: string } | null; author: string | null; published_at: string | null; updated_at: string }
interface Category { id: number; slug: string; portal: 'noticias' | 'politica'; name: string; description: string | null; color: string; sort: number; is_active: boolean }
interface Article {
  id: number; slug: string; title: string; subtitle: string | null; body: string; status: string; news_category_id: number; municipality_id: number | null
  portal: 'noticias' | 'politica'; state_uf: string | null; geo_scope: 'municipal' | 'estadual' | 'nacional' | null
  byline: string | null; cover_caption: string | null; cover_credit: string | null; cover_url: string | null; is_featured: boolean; is_breaking: boolean; is_sponsored: boolean
  source_name: string | null; source_url: string | null; tags: string[] | null; correction_note: string | null; review_note: string | null
  format: 'article' | 'video'; video: VideoInfo | null; video_is_live: boolean; carousel_order: number | null; ai_assisted: boolean
  author: { id: number; name: string } | null; published_at: string | null; views: number
}
interface Tip { id: number; title: string; body: string; location: string | null; status: string; contact_allowed: boolean; municipality: string | null; reader: { name: string | null; email: string | null }; created_at: string }

const NEWS_SITE = 'https://noticias.daquebrada.app.br'
const STATUS: Record<string, [string, string]> = {
  draft: ['Rascunho', 'bg-stale'], review: ['Em revisão', 'bg-delayed'], scheduled: ['Agendada', 'bg-blue-600'], published: ['Publicada', 'bg-live'], archived: ['Arquivada', 'bg-neutral-500'],
}
const TIP_STATUS: Record<string, string> = { new: 'Nova', in_progress: 'Em apuração', used: 'Virou matéria', discarded: 'Descartada' }
const btn = 'btn min-h-10 bg-mist px-3 text-sm dark:bg-neutral-700'
const Badge = ({ s }: { s: string }) => <span className={`rounded-full px-2 py-0.5 text-xs font-bold text-white ${STATUS[s]?.[1] ?? 'bg-stale'}`}>{STATUS[s]?.[0] ?? s}</span>

/** Redação do portal Notícias da Quebrada. */
const GEMINI_MSG: Record<string, [string, boolean]> = {
  conectado: ['Gemini conectado à sua conta Google.', true],
  conta_diferente: ['Use a mesma conta Google com que você entrou no painel.', false],
  cancelado: ['Conexão com o Gemini cancelada.', false],
  expirado: ['O pedido de conexão expirou. Tente de novo.', false],
  sem_permissao_offline: ['O Google não liberou o acesso contínuo. Remova o app em myaccount.google.com/permissions e conecte de novo.', false],
  escopo_negado: ['Para usar o Gemini, marque todas as permissões pedidas na tela do Google.', false],
  erro: ['Não foi possível concluir a conexão com o Google.', false],
}

export function NewsAdminPage() {
  // Coordenador municipal do Botecos escreve, mas não vê as pautas dos leitores
  const newsroom = hasRole(useAuthStore((s) => s.me), 'super_admin', 'news_editor', 'news_reporter')
  const [tab, setTab] = useTab<'materias' | 'editorias' | 'pautas'>('materias', ['materias', 'editorias', 'pautas'])
  const [editing, setEditing] = useState<number | 'new' | null>(null)
  const [seed, setSeed] = useState<{ topic: string; tipId?: number } | null>(null)
  const [gemini] = useState(() => new URLSearchParams(window.location.search).get('gemini'))
  useEffect(() => { if (gemini) window.history.replaceState(null, '', window.location.pathname) }, [gemini])
  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h1 className="text-2xl font-extrabold">Notícias da Quebrada — redação</h1>
        <a href={NEWS_SITE} target="_blank" rel="noopener noreferrer" className="text-sm underline">Abrir o portal</a>
      </div>
      {gemini && GEMINI_MSG[gemini] && <p role="status" className={`rounded-xl p-3 text-sm ${GEMINI_MSG[gemini][1] ? 'bg-live/15' : 'bg-alert/15'}`}>{GEMINI_MSG[gemini][0]}</p>}
      <nav className="flex gap-2 overflow-x-auto" aria-label="Seções da redação">
        {(newsroom ? (['materias', 'editorias', 'pautas'] as const) : (['materias'] as const)).map((t) => (
          <button key={t} onClick={() => { setTab(t); setEditing(null) }} className={`chip ${tab === t ? 'chip-active' : ''}`}>{{ materias: 'Matérias', editorias: 'Editorias', pautas: 'Pautas dos leitores' }[t]}</button>
        ))}
      </nav>
      {(tab === 'materias' || !newsroom) && (editing ? <Editor id={editing} seed={seed} onClose={() => { setEditing(null); setSeed(null) }} onCreated={(id) => setEditing(id)} /> : <ArticleList onOpen={(id) => { setSeed(null); setEditing(id) }} />)}
      {newsroom && tab === 'editorias' && <Categories />}
      {newsroom && tab === 'pautas' && <Tips onWrite={(t) => { setSeed({ topic: t.title, tipId: t.id }); setTab('materias'); setEditing('new') }} />}
    </div>
  )
}

function ArticleList({ onOpen }: { onOpen: (id: number | 'new') => void }) {
  const [status, setStatus] = useState('')
  const [q, setQ] = useState('')
  const [portalF, setPortalF] = useState('')
  const list = useQuery({ queryKey: ['news-admin', 'list', status, q, portalF], queryFn: () => api<{ data: Row[]; can_publish: boolean }>(`/admin/news/articles?${new URLSearchParams({ ...(status ? { status } : {}), ...(q ? { q } : {}), ...(portalF ? { portal: portalF } : {}) })}`) })
  return (
    <div className="space-y-3">
      <div className="flex flex-wrap gap-2">
        <button className="btn-primary min-h-10" onClick={() => onOpen('new')}>Nova matéria</button>
        <select className="field max-w-48" value={status} onChange={(e) => setStatus(e.target.value)} aria-label="Situação">
          <option value="">Todas</option>{Object.entries(STATUS).map(([k, [l]]) => <option key={k} value={k}>{l}</option>)}
        </select>
        <select className="field max-w-48" value={portalF} onChange={(e) => setPortalF(e.target.value)} aria-label="Portal">
          <option value="">Todos os portais</option><option value="noticias">Notícias</option><option value="politica">Política</option>
        </select>
        <input className="field max-w-xs" placeholder="Buscar título" value={q} onChange={(e) => setQ(e.target.value)} />
      </div>
      {list.isLoading ? <Loading /> : list.error ? <p className="text-alert">{(list.error as ApiError).message}</p> : (
        <ul className="space-y-2">
          {list.data?.data.length === 0 && <li className="surface p-4 text-sm">Nenhuma matéria ainda.</li>}
          {list.data?.data.map((r) => (
            <li key={r.id}>
              <button onClick={() => onOpen(r.id)} className="surface flex w-full items-center gap-3 p-3 text-left text-sm">
                <span className="h-10 w-1.5 shrink-0 rounded" style={{ background: r.category?.color ?? '#999' }} />
                <span className="min-w-0 flex-1">
                  <span className="block truncate font-bold">{r.is_breaking && '🔴 '}{r.title}</span>
                  <span className="block text-xs text-neutral-500">{r.portal === 'politica' && <b className="mr-1 rounded bg-neutral-900 px-1 text-[10px] uppercase text-yellow-300">Política{r.state_uf ? ` · ${r.state_uf}` : ''}</b>}{r.category?.name} · {r.author} · {r.published_at ? `publicada ${new Date(r.published_at).toLocaleString('pt-BR')}` : `editada ${new Date(r.updated_at).toLocaleString('pt-BR')}`}{r.is_featured && ' · destaque'}</span>
                </span>
                <Badge s={r.status} />
              </button>
            </li>
          ))}
        </ul>
      )}
    </div>
  )
}

const empty = { ai_assisted: false, format: 'article' as 'article' | 'video', video: '', video_is_live: false, carousel_order: '' as number | '', title: '', subtitle: '', body: '', news_category_id: 0, municipality_id: '' as number | '', state_uf: '', geo_scope: '' as '' | 'municipal' | 'estadual' | 'nacional', byline: '', cover_caption: '', cover_credit: '', is_featured: false, is_breaking: false, is_sponsored: false, source_name: '', source_url: '', tags: '', correction_note: '' }

function Editor({ id, seed, onClose, onCreated }: { id: number | 'new'; seed: { topic: string; tipId?: number } | null; onClose: () => void; onCreated: (id: number) => void }) {
  const qc = useQueryClient()
  const isNew = id === 'new'
  const art = useQuery({ queryKey: ['news-admin', 'article', id], queryFn: () => api<{ data: Article }>(`/admin/news/articles/${id}`), enabled: !isNew })
  const cats = useQuery({ queryKey: ['news-admin', 'categories'], queryFn: () => api<{ data: Category[] }>('/admin/news/categories') })
  // Geografia do IBGE (estado → município) e esfera, nos dois portais
  const geoStates = useQuery({ queryKey: ['geo-states'], queryFn: () => api<{ data: { uf: string; name: string }[] }>('/geo/states'), staleTime: 24 * 3600_000 })
  const [polUf, setPolUf] = useState('')
  const geoTowns = useQuery({ queryKey: ['geo-towns', polUf], queryFn: () => api<{ data: { id: number; name: string }[] }>(`/geo/states/${polUf}/municipalities`), enabled: !!polUf, staleTime: 24 * 3600_000 })
  const perms = useQuery({ queryKey: ['news-admin', 'list', '', ''], queryFn: () => api<{ data: Row[]; can_publish: boolean }>('/admin/news/articles') })
  const canPublish = !!perms.data?.can_publish
  const [f, setF] = useState(empty)
  const [preview, setPreview] = useState(false)
  const [at, setAt] = useState('')
  const [note, setNote] = useState('')
  const [inlineVideo, setInlineVideo] = useState<string | null>(null)
  const parsedVideo = f.video.trim() ? parseVideo(f.video) : null
  const body = useRef<HTMLTextAreaElement>(null)
  const a = art.data?.data

  useEffect(() => {
    if (a) setF({
      ai_assisted: a.ai_assisted ?? false, format: a.format ?? 'article', video: a.video?.watch_url ?? '', video_is_live: a.video_is_live, carousel_order: a.carousel_order ?? '',
      title: a.title, subtitle: a.subtitle ?? '', body: a.body, news_category_id: a.news_category_id, municipality_id: a.municipality_id ?? '', state_uf: a.state_uf ?? '', geo_scope: a.geo_scope ?? '', byline: a.byline ?? '',
      cover_caption: a.cover_caption ?? '', cover_credit: a.cover_credit ?? '', is_featured: a.is_featured, is_breaking: a.is_breaking, is_sponsored: a.is_sponsored,
      source_name: a.source_name ?? '', source_url: a.source_url ?? '', tags: (a.tags ?? []).join(', '), correction_note: a.correction_note ?? '',
    })
  }, [a])
  useEffect(() => { if (a?.state_uf) setPolUf(a.state_uf) }, [a])
  const portal = cats.data?.data.find((c) => c.id === f.news_category_id)?.portal ?? 'noticias'
  useEffect(() => { if (isNew && cats.data && !f.news_category_id) setF((x) => ({ ...x, news_category_id: cats.data.data[0]?.id ?? 0 })) }, [cats.data, isNew, f.news_category_id])

  const refresh = () => qc.invalidateQueries({ queryKey: ['news-admin'] })
  const payload = () => ({
    ...f, municipality_id: f.municipality_id || null, state_uf: f.state_uf || null, geo_scope: f.geo_scope || null, subtitle: f.subtitle || null, byline: f.byline || null, cover_caption: f.cover_caption || null, cover_credit: f.cover_credit || null,
    source_name: f.source_name || null, source_url: f.source_url || null, correction_note: f.correction_note || null,
    tags: f.tags.split(',').map((t) => t.trim()).filter(Boolean),
    video: f.video.trim() || null, carousel_order: f.carousel_order || null,
  })
  const save = useMutation({
    mutationFn: () => isNew ? api<{ data: Article }>('/admin/news/articles', { method: 'POST', body: payload() }) : api<{ data: Article }>(`/admin/news/articles/${id}`, { method: 'PUT', body: payload() }),
    onSuccess: (r) => { refresh(); if (isNew) onCreated(r.data.id) },
  })
  const action = useMutation({
    mutationFn: ({ path, body: b }: { path: string; body?: unknown }) => api(`/admin/news/articles/${id}/${path}`, { method: 'POST', body: b }),
    onSuccess: refresh,
  })
  const cover = useMutation({ mutationFn: (file: File) => { const fd = new FormData(); fd.append('image', file); return apiUpload(`/admin/news/articles/${id}/cover`, fd) }, onSuccess: refresh })
  const inlineImg = useMutation({
    mutationFn: (file: File) => { const fd = new FormData(); fd.append('image', file); return apiUpload<{ data: { url: string } }>('/admin/news/images', fd) },
    onSuccess: (r) => wrap(`\n\n![Legenda da imagem](${r.data.url})\n\n`, ''),
  })

  /** Insere marcação em volta da seleção do texto. */
  function wrap(before: string, after: string, placeholder = '') {
    const el = body.current
    if (!el) return
    const s = el.selectionStart, e = el.selectionEnd
    const sel = f.body.slice(s, e) || placeholder
    const next = f.body.slice(0, s) + before + sel + after + f.body.slice(e)
    setF({ ...f, body: next })
    requestAnimationFrame(() => { el.focus(); el.setSelectionRange(s + before.length, s + before.length + sel.length) })
  }

  if (!isNew && art.isLoading) return <Loading />
  const status = a?.status ?? 'draft'
  const err = (save.error ?? action.error ?? cover.error ?? inlineImg.error) as ApiError | null

  return (
    <div className="space-y-3">
      <div className="flex flex-wrap items-center gap-2">
        <button className={btn} onClick={onClose}>← Voltar</button>
        {!isNew && <Badge s={status} />}
        {a?.published_at && <span className="text-xs text-neutral-500">{status === 'scheduled' ? 'Agendada para' : 'Publicada em'} {new Date(a.published_at).toLocaleString('pt-BR')} · {a.views} leituras</span>}
        {status === 'published' && a && <a className="text-xs underline" href={`${NEWS_SITE}/materia/${a.slug}`} target="_blank" rel="noopener noreferrer">ver no portal</a>}
      </div>
      {a?.review_note && <p className="rounded-xl bg-amber-100 p-3 text-sm text-amber-900">Observação do editor: {a.review_note}</p>}

      <div className="grid gap-4 xl:grid-cols-[1fr_340px]">
        <form onSubmit={(e: FormEvent) => { e.preventDefault(); save.mutate() }} className="surface space-y-3 p-4">
          <input className="field text-xl font-bold" required minLength={10} maxLength={160} placeholder="Título" value={f.title} onChange={(e) => setF({ ...f, title: e.target.value })} />
          <textarea className="field min-h-20 py-2" maxLength={300} placeholder="Linha fina (resumo em uma ou duas frases)" value={f.subtitle} onChange={(e) => setF({ ...f, subtitle: e.target.value })} />
          <fieldset className="flex gap-2" aria-label="Formato">
            {(['article', 'video'] as const).map((fm) => (
              <button type="button" key={fm} onClick={() => setF({ ...f, format: fm })} className={`chip ${f.format === fm ? 'chip-active' : ''}`}>{fm === 'article' ? 'Texto' : '▶ Vídeo'}</button>
            ))}
          </fieldset>
          {(f.format === 'video' || f.video) && (
            <div className="space-y-2 rounded-xl border border-black/10 p-3 dark:border-white/10">
              <label className="label">Vídeo do YouTube ou do Facebook — cole o link ou o código &lt;iframe&gt;
                <textarea className="field min-h-16 py-2 font-mono text-xs" placeholder="https://www.youtube.com/watch?v=…  ou  https://www.facebook.com/pagina/videos/123…  ou  <iframe src=…>" value={f.video} onChange={(e) => setF({ ...f, video: e.target.value })} />
              </label>
              {f.video.trim() && !parsedVideo && <p className="text-sm text-alert">Link não reconhecido. Use youtube.com, youtu.be ou um vídeo de página do Facebook (/videos/, /watch, /reel), ou o código &lt;iframe&gt; deles.</p>}
              {parsedVideo && <VideoPlayer video={videoInfo(parsedVideo, f.video_is_live)} poster={a?.cover_url} title={f.title || 'Prévia do vídeo'} />}
              <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={f.video_is_live} onChange={(e) => setF({ ...f, video_is_live: e.target.checked })} /> Transmissão ao vivo (mostra o selo "Ao vivo")</label>
              {parsedVideo?.provider === 'facebook' && <p className="text-xs text-neutral-500">O Facebook não fornece miniatura: envie uma imagem de capa para o vídeo aparecer bonito na capa e no carrossel. O vídeo precisa ser público.</p>}
            </div>
          )}
          <div className="flex flex-wrap items-center gap-1" role="toolbar" aria-label="Formatação">
            <button type="button" className={btn} aria-label="Negrito" onClick={() => wrap('**', '**', 'texto')}><Bold size={14} /></button>
            <button type="button" className={btn} aria-label="Itálico" onClick={() => wrap('*', '*', 'texto')}><Italic size={14} /></button>
            <button type="button" className={btn} aria-label="Intertítulo" onClick={() => wrap('\n\n## ', '\n\n', 'Intertítulo')}><Heading2 size={14} /></button>
            <button type="button" className={btn} aria-label="Citação" onClick={() => wrap('\n\n> ', '\n\n', 'Fala entre aspas')}><Quote size={14} /></button>
            <button type="button" className={btn} aria-label="Lista" onClick={() => wrap('\n\n- ', '\n\n', 'item')}><List size={14} /></button>
            <button type="button" className={btn} aria-label="Link" onClick={() => wrap('[', '](https://)', 'texto do link')}><Link2 size={14} /></button>
            <label className={`${btn} cursor-pointer`} aria-label="Inserir imagem"><ImagePlus size={14} /><input type="file" accept="image/jpeg,image/png,image/webp" className="hidden" onChange={(e) => e.target.files?.[0] && inlineImg.mutate(e.target.files[0])} /></label>
            <button type="button" className={btn} aria-label="Inserir vídeo no texto" onClick={() => setInlineVideo(inlineVideo === null ? '' : null)}><Video size={14} /></button>
            <button type="button" className={`${btn} ml-auto`} onClick={() => setPreview(!preview)}><Eye size={14} /> {preview ? 'Editar' : 'Prévia'}</button>
          </div>
          {inlineVideo !== null && (
            <div className="flex gap-2">
              <input className="field min-h-10" autoFocus placeholder="Link ou <iframe> do YouTube/Facebook para inserir no texto" value={inlineVideo} onChange={(e) => setInlineVideo(e.target.value)} />
              <button type="button" className="btn-primary min-h-10 px-3" disabled={!parseVideo(inlineVideo)} onClick={() => { const v = parseVideo(inlineVideo); if (v) { wrap(`\n\n${videoInfo(v).watch_url}\n\n`, ''); setInlineVideo(null) } }}>Inserir</button>
            </div>
          )}
          {preview
            ? <div className="min-h-96 rounded-xl border border-black/10 p-4"><h2 className="mb-2 text-3xl font-extrabold">{f.title}</h2>{f.subtitle && <p className="mb-4 text-lg text-neutral-500">{f.subtitle}</p>}<Markdown source={f.body} /></div>
            : <textarea ref={body} className="field min-h-96 py-3 font-mono text-sm" required={f.format !== 'video'} minLength={f.format === 'video' ? 0 : 50} placeholder={'Texto da matéria.\n\nSepare parágrafos com uma linha em branco. Use a barra acima para intertítulos, citações, links e imagens.'} value={f.body} onChange={(e) => setF({ ...f, body: e.target.value })} />}
          <p className="text-xs text-neutral-500">{f.body.trim().split(/\s+/).filter(Boolean).length} palavras · cerca de {Math.max(1, Math.ceil(f.body.trim().split(/\s+/).length / 200))} min de leitura</p>
          {err && <p role="alert" className="text-sm text-alert">{err.message}</p>}
          <button className="btn-primary w-full" disabled={save.isPending}>{isNew ? 'Criar rascunho' : 'Salvar alterações'}</button>
        </form>

        <aside className="space-y-3">
          <NewsAssistant
            articleId={isNew ? null : (id as number)}
            title={f.title}
            body={f.body}
            category={cats.data?.data.find((c) => c.id === f.news_category_id)?.name ?? null}
            seed={isNew ? seed : null}
            onDraft={(d) => setF((x) => ({ ...x, title: d.title, subtitle: d.subtitle, body: d.body, tags: d.tags.join(', '), ai_assisted: true }))}
            onTitle={(t) => setF((x) => ({ ...x, title: t, ai_assisted: true }))}
            onSubtitle={(t) => setF((x) => ({ ...x, subtitle: t, ai_assisted: true }))}
            onBody={(b) => setF((x) => ({ ...x, body: b, ai_assisted: true }))}
          />
          <section className="surface space-y-2 p-4 text-sm">
            <h2 className="font-bold">Publicação</h2>
            {!isNew && status === 'draft' && <button className="btn-dark w-full" onClick={() => action.mutate({ path: 'submit' })}>Enviar para revisão</button>}
            {!isNew && canPublish && status !== 'published' && (
              <>
                <label className="label">Agendar (opcional)<input className="field" type="datetime-local" value={at} onChange={(e) => setAt(e.target.value)} /></label>
                <button className="btn-primary w-full" onClick={() => action.mutate({ path: 'publish', body: at ? { at: new Date(at).toISOString() } : {} })}>{at ? 'Agendar publicação' : 'Publicar agora'}</button>
              </>
            )}
            {!isNew && canPublish && ['review', 'scheduled', 'published'].includes(status) && (
              <>
                <input className="field" placeholder="Observação para o repórter" value={note} onChange={(e) => setNote(e.target.value)} />
                <div className="grid grid-cols-2 gap-2">
                  <button className={btn} onClick={() => action.mutate({ path: 'unpublish', body: { to: 'draft', note: note || null } })}>Devolver</button>
                  <button className={btn} onClick={() => action.mutate({ path: 'unpublish', body: { to: 'archived', note: note || null } })}>Arquivar</button>
                </div>
              </>
            )}
            {isNew && <p className="text-neutral-500">Crie o rascunho para enviar capa e publicar.</p>}
          </section>

          <section className="surface space-y-2 p-4 text-sm">
            <h2 className="font-bold">Editoria e região</h2>
            <select className="field" value={f.news_category_id} onChange={(e) => setF({ ...f, news_category_id: Number(e.target.value), municipality_id: '', state_uf: '', geo_scope: '' })} aria-label="Editoria">
              {([['noticias', 'Notícias da Quebrada'], ['politica', 'Política da Quebrada']] as const).map(([p, label]) => (
                <optgroup key={p} label={label}>{cats.data?.data.filter((c) => c.is_active && (c.portal ?? 'noticias') === p).map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</optgroup>
              ))}
            </select>
            <p className="text-xs text-neutral-500">Sai em: <b>{portal === 'politica' ? 'politica.daquebrada.app.br' : 'noticias.daquebrada.app.br'}</b> (a editoria define o portal).</p>
            {(
              <div className="space-y-2">
                <select className="field" value={polUf} onChange={(e) => { setPolUf(e.target.value); setF({ ...f, state_uf: e.target.value, municipality_id: '', geo_scope: e.target.value ? 'estadual' : 'nacional' }) }} aria-label="Estado (IBGE)">
                  <option value="">Nacional (sem estado)</option>
                  {geoStates.data?.data.map((s) => <option key={s.uf} value={s.uf}>{s.name} ({s.uf})</option>)}
                </select>
                <select className="field" value={f.municipality_id} disabled={!polUf} onChange={(e) => setF({ ...f, municipality_id: e.target.value ? Number(e.target.value) : '', geo_scope: e.target.value ? 'municipal' : 'estadual' })} aria-label="Município (IBGE)">
                  <option value="">{polUf ? 'Todo o estado (esfera estadual)' : 'Escolha o estado'}</option>
                  {geoTowns.data?.data.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}
                </select>
                {polUf && !f.municipality_id && (
                  <label className="flex items-center gap-2 text-xs"><input type="checkbox" checked={f.geo_scope === 'nacional'} onChange={(e) => setF({ ...f, geo_scope: e.target.checked ? 'nacional' : 'estadual' })} /> Assunto nacional que afeta este estado (ex.: bancada no Congresso)</label>
                )}
                <p className="text-xs text-neutral-500">Esfera: <b>{f.municipality_id ? 'municipal' : polUf ? (f.geo_scope === 'nacional' ? 'nacional (com estado)' : 'estadual') : 'nacional'}</b>. É o que alimenta os filtros por estado e cidade (IBGE) dos dois portais.</p>
              </div>
            )}
            <input className="field" placeholder="Tags separadas por vírgula" value={f.tags} onChange={(e) => setF({ ...f, tags: e.target.value })} />
            <input className="field" placeholder={`Assinatura (padrão: ${a?.author?.name ?? 'seu nome'})`} value={f.byline} onChange={(e) => setF({ ...f, byline: e.target.value })} />
          </section>

          <section className="surface space-y-2 p-4 text-sm">
            <h2 className="font-bold">Capa</h2>
            {a?.cover_url && <img src={a.cover_url} alt="" className="w-full rounded-lg" />}
            {!isNew && <label className={`${btn} w-full cursor-pointer`}><Upload size={14} /> {a?.cover_url ? 'Trocar imagem' : 'Enviar imagem'} (mín. 600 px)<input type="file" accept="image/jpeg,image/png,image/webp" className="hidden" onChange={(e) => e.target.files?.[0] && cover.mutate(e.target.files[0])} /></label>}
            <input className="field" placeholder="Legenda" value={f.cover_caption} onChange={(e) => setF({ ...f, cover_caption: e.target.value })} />
            <input className="field" placeholder="Crédito (ex.: Foto: Fulana/Notícias da Quebrada)" value={f.cover_credit} onChange={(e) => setF({ ...f, cover_credit: e.target.value })} />
            <p className="text-xs text-neutral-500">Use só imagens próprias, cedidas ou licenciadas, sempre com crédito.</p>
          </section>

          <section className="surface space-y-2 p-4 text-sm">
            <h2 className="font-bold">Fonte</h2>
            <input className="field" placeholder="Fonte (ex.: Secretaria de Mobilidade)" value={f.source_name} onChange={(e) => setF({ ...f, source_name: e.target.value })} />
            <input className="field" type="url" placeholder="Link da fonte" value={f.source_url} onChange={(e) => setF({ ...f, source_url: e.target.value })} />
          </section>

          {canPublish && (
            <section className="surface space-y-2 p-4 text-sm">
              <h2 className="font-bold">Edição</h2>
              <label className="flex items-center gap-2"><input type="checkbox" checked={f.is_featured} onChange={(e) => setF({ ...f, is_featured: e.target.checked })} /> Destaque no carrossel da capa (exige imagem ou vídeo do YouTube)</label>
              {f.is_featured && <label className="label">Posição no carrossel (1 = primeiro; vazio = pela data)<input className="field" type="number" min={1} max={99} value={f.carousel_order} onChange={(e) => setF({ ...f, carousel_order: e.target.value ? Number(e.target.value) : '' })} /></label>}
              <label className="flex items-center gap-2"><input type="checkbox" checked={f.is_breaking} onChange={(e) => setF({ ...f, is_breaking: e.target.checked })} /> Plantão / urgente (sai sozinho após 12 h)</label>
              {portal === 'politica' ? <p className="text-xs text-neutral-500">Matéria de política não pode ser patrocinada.</p>
                : <label className="flex items-center gap-2"><input type="checkbox" checked={f.is_sponsored} onChange={(e) => setF({ ...f, is_sponsored: e.target.checked })} /> Conteúdo patrocinado (identificado no site)</label>}
              <label className="flex items-center gap-2"><input type="checkbox" checked={f.ai_assisted} onChange={(e) => setF({ ...f, ai_assisted: e.target.checked })} /> Feita com auxílio de IA (aviso no fim da matéria)</label>
              <label className="label">Errata pública<textarea className="field min-h-16 py-2" placeholder="Ex.: O horário informado estava errado. O correto é 6h." value={f.correction_note} onChange={(e) => setF({ ...f, correction_note: e.target.value })} /></label>
              <p className="text-xs text-neutral-500">Salve para aplicar. A errata aparece no fim da matéria com data.</p>
            </section>
          )}
        </aside>
      </div>
    </div>
  )
}

function Categories() {
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['news-admin', 'categories'], queryFn: () => api<{ data: Category[] }>('/admin/news/categories') })
  const blank = { slug: '', portal: 'noticias' as 'noticias' | 'politica', name: '', description: '', color: '#FFD500', sort: 0, is_active: true }
  const [editing, setEditing] = useState<string | null>(null)
  const [f, setF] = useState(blank)
  const save = useMutation({
    mutationFn: () => editing ? api(`/admin/news/categories/${editing}`, { method: 'PUT', body: { ...f, description: f.description || null } }) : api('/admin/news/categories', { method: 'POST', body: { ...f, description: f.description || null } }),
    onSuccess: () => { setEditing(null); setF(blank); qc.invalidateQueries({ queryKey: ['news-admin', 'categories'] }) },
  })
  if (q.isLoading) return <Loading />
  return (
    <div className="grid gap-4 lg:grid-cols-2">
      <ul className="space-y-2">
        {q.data?.data.map((c) => (
          <li key={c.id} className="surface flex items-center gap-3 p-3 text-sm">
            <span className="size-4 rounded-full" style={{ background: c.color }} />
            <span className="flex-1"><b>{c.name}</b> <span className="text-[10px] font-bold uppercase text-neutral-500">{c.portal === 'politica' ? 'Política' : 'Notícias'}</span> <span className="font-mono text-xs">/{c.slug}</span>{!c.is_active && <span className="text-xs text-alert"> · inativa</span>}<span className="block text-xs text-neutral-500">{c.description}</span></span>
            <button className={btn} onClick={() => { setEditing(c.slug); setF({ ...c, portal: c.portal ?? 'noticias', description: c.description ?? '' }) }}>Editar</button>
          </li>
        ))}
      </ul>
      <form onSubmit={(e: FormEvent) => { e.preventDefault(); save.mutate() }} className="surface space-y-3 p-4">
        <h2 className="font-bold">{editing ? 'Editar editoria' : 'Nova editoria'} <span className="text-xs font-normal text-neutral-500">(só editores)</span></h2>
        <select className="field" value={f.portal} onChange={(e) => setF({ ...f, portal: e.target.value as 'noticias' | 'politica' })} aria-label="Portal"><option value="noticias">Notícias da Quebrada</option><option value="politica">Política da Quebrada</option></select>
        <input className="field" required maxLength={60} placeholder="Nome" value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} />
        <input className="field" required pattern="[a-z0-9\-]+" placeholder="endereco-da-editoria" value={f.slug} onChange={(e) => setF({ ...f, slug: e.target.value })} />
        <input className="field" maxLength={255} placeholder="Descrição" value={f.description} onChange={(e) => setF({ ...f, description: e.target.value })} />
        <div className="flex gap-2">
          <label className="label flex-1">Cor<input className="field" type="color" value={f.color} onChange={(e) => setF({ ...f, color: e.target.value.toUpperCase() })} /></label>
          <label className="label flex-1">Ordem<input className="field" type="number" min={0} value={f.sort} onChange={(e) => setF({ ...f, sort: Number(e.target.value) })} /></label>
        </div>
        <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={f.is_active} onChange={(e) => setF({ ...f, is_active: e.target.checked })} /> Ativa</label>
        {save.error && <p role="alert" className="text-sm text-alert">{(save.error as ApiError).message}</p>}
        <button className="btn-primary w-full" disabled={save.isPending}>Salvar</button>
      </form>
    </div>
  )
}

function Tips({ onWrite }: { onWrite: (t: Tip) => void }) {
  const qc = useQueryClient()
  const [status, setStatus] = useState('new')
  const q = useQuery({ queryKey: ['news-admin', 'tips', status], queryFn: () => api<{ data: Tip[] }>(`/admin/news/tips${status ? `?status=${status}` : ''}`) })
  const update = useMutation({ mutationFn: ({ id, s }: { id: number; s: string }) => api(`/admin/news/tips/${id}`, { method: 'PATCH', body: { status: s } }), onSuccess: () => qc.invalidateQueries({ queryKey: ['news-admin', 'tips'] }) })
  return (
    <div className="space-y-3">
      <select className="field max-w-xs" value={status} onChange={(e) => setStatus(e.target.value)} aria-label="Situação da pauta">
        {Object.entries(TIP_STATUS).map(([k, l]) => <option key={k} value={k}>{l}</option>)}<option value="">Todas</option>
      </select>
      {q.isLoading ? <Loading /> : q.data?.data.length === 0 ? <p className="text-sm text-neutral-500">Nenhuma pauta.</p> : (
        <ul className="space-y-2">
          {q.data?.data.map((t) => (
            <li key={t.id} className="surface space-y-1 p-4 text-sm">
              <p className="font-bold">{t.title}</p>
              <p className="whitespace-pre-line">{t.body}</p>
              <p className="text-xs text-neutral-500">{new Date(t.created_at).toLocaleString('pt-BR')}{t.location && ` · ${t.location}`}{t.municipality && ` · ${t.municipality}`} · {t.reader.name}{t.contact_allowed ? ` · aceita contato: ${t.reader.email}` : ' · não autorizou contato'}</p>
              <div className="flex flex-wrap gap-2 pt-1">
                <button className="btn-primary min-h-10 px-3 text-sm" onClick={() => { update.mutate({ id: t.id, s: 'in_progress' }); onWrite(t) }}>Apurar e escrever (Gemini)</button>
                {Object.entries(TIP_STATUS).filter(([k]) => k !== t.status).map(([k, l]) => <button key={k} className={btn} onClick={() => update.mutate({ id: t.id, s: k })}>{l}</button>)}
              </div>
            </li>
          ))}
        </ul>
      )}
      <p className="text-xs text-neutral-500">Toda pauta precisa ser apurada antes de virar matéria. Não publique dados pessoais do leitor sem autorização.</p>
    </div>
  )
}

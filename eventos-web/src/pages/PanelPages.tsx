import { useEffect, useRef, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { AlertTriangle, ArrowLeft, ArrowRight, Calendar, Camera, CheckCircle2, Clock, ExternalLink, ImagePlus, Loader2, Plus, Send, Star, Trash2, Upload, XCircle } from 'lucide-react'
import { api, apiUpload } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { day, hour, mb, useCatalog, useMe, useStates, useUfCities } from '@/lib'
import { Empty, Img, SectionTitle } from '@/components/Cards'
import { prepare } from '@/components/Upload'
import type { Coverage, EventCard, Photo } from '@/types'

const field = 'min-h-11 w-full rounded-xl border border-white/15 bg-neutral-900 px-3 text-white placeholder:text-neutral-500 [color-scheme:dark]'
const box = 'rounded-3xl bg-neutral-900 p-5 ring-1 ring-white/10'
const STATUS: Record<string, [string, string]> = {
  draft: ['Rascunho', 'bg-white/10 text-neutral-300'], pending: ['Em revisão', 'bg-amber-500/20 text-amber-300'], published: ['No ar', 'bg-green-500/20 text-green-300'],
  rejected: ['Recusada', 'bg-red-500/20 text-red-300'], cancelled: ['Cancelado', 'bg-red-500/20 text-red-300'],
}
const Badge = ({ s }: { s?: string }) => s ? <span className={`rounded-full px-2 py-0.5 text-xs font-bold ${STATUS[s]?.[1] ?? 'bg-white/10'}`}>{STATUS[s]?.[0] ?? s}</span> : null

function CityPicker({ value, onChange, initialUf = '' }: { value: string; onChange: (id: string) => void; initialUf?: string }) {
  const states = useStates()
  const [uf, setUf] = useState(initialUf)
  const cities = useUfCities(uf)
  useEffect(() => { if (initialUf) setUf(initialUf) }, [initialUf])
  return (
    <div className="flex gap-2">
      <select aria-label="Estado" value={uf} onChange={(e) => { setUf(e.target.value); onChange('') }} className={`${field} w-24`}><option value="">UF</option>{states.map((s) => <option key={s.uf} value={s.uf}>{s.uf}</option>)}</select>
      <select aria-label="Cidade" required value={value} onChange={(e) => onChange(e.target.value)} disabled={!uf} className={field}><option value="">Cidade</option>{cities?.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</select>
    </div>
  )
}

/** /painel — pedir cadastro de parceiro ou ver minhas coberturas e eventos. */
export function PanelPage() {
  const token = useAuthStore((s) => s.token)
  const me = useMe()
  const m = me.data?.data
  useEffect(() => { document.title = 'Painel | Eventos da Quebrada' }, [])
  if (!token) return <div className="mx-auto max-w-xl px-4 py-16 text-center"><h1 className="text-3xl font-black text-white">Fotógrafos e produtores</h1><p className="mt-2 text-neutral-400">Entre para pedir seu cadastro de parceiro ou publicar.</p><Link to="/entrar?volta=/painel" className="btn-primary mt-6">Entrar</Link></div>
  if (me.isLoading || !m) return <div className="p-10"><Loader2 className="animate-spin text-brand" /></div>
  if (!m.can_create) return <ApplyForm />
  return <Dashboard isEditor={m.is_editor} partnerName={m.partner?.name ?? null} />
}

function ApplyForm() {
  const qc = useQueryClient()
  const cat = useCatalog()
  const p = useMe().data?.data.partner
  const [f, setF] = useState({ kind: p?.kind ?? 'photographer', name: p?.name ?? '', bio: p?.bio ?? '', instagram: p?.instagram ?? '', municipality_id: p?.municipality_id ? String(p.municipality_id) : '', accept_rules: false })
  const save = useMutation({ mutationFn: () => api('/eventos/me/parceiro', { method: 'POST', body: { ...f, municipality_id: f.municipality_id ? Number(f.municipality_id) : null } }), onSuccess: () => void qc.invalidateQueries({ queryKey: ['ev-me'] }) })
  return (
    <div className="mx-auto max-w-2xl px-4 py-10">
      <h1 className="text-4xl font-black tracking-tight text-white">Seja parceiro do Eventos</h1>
      <p className="mt-2 text-neutral-400">Fotógrafos e filmmakers publicam coberturas com crédito e perfil. Produtores e casas divulgam a agenda. A equipe confere cada cadastro.</p>
      {p && (
        <p className={`mt-5 flex items-start gap-2 rounded-2xl p-4 ${p.status === 'pending' ? 'bg-amber-500/15 text-amber-200' : 'bg-red-500/15 text-red-200'}`}>
          {p.status === 'pending' ? <><Clock size={18} className="mt-0.5 shrink-0" /> Seu cadastro está em análise. Você pode ajustar os dados enquanto isso.</> : <><XCircle size={18} className="mt-0.5 shrink-0" /> Cadastro {p.status === 'suspended' ? 'suspenso' : 'não aprovado'}{p.review_note ? `: ${p.review_note}` : '.'} Você pode corrigir e enviar de novo.</>}
        </p>
      )}
      <form onSubmit={(e) => { e.preventDefault(); save.mutate() }} className={`${box} mt-6 space-y-4`}>
        <fieldset><legend className="mb-2 text-sm font-semibold text-neutral-300">Você é</legend>
          <div className="grid gap-2 sm:grid-cols-2">{cat && Object.entries(cat.partner_kinds).map(([k, v]) => (
            <label key={k} className={`flex cursor-pointer items-center gap-2 rounded-xl p-3 ring-1 ${f.kind === k ? 'bg-brand/15 ring-brand' : 'ring-white/15'}`}><input type="radio" name="kind" checked={f.kind === k} onChange={() => setF({ ...f, kind: k })} className="accent-[#FFD500]" /> <span className="font-semibold text-white">{v}</span></label>
          ))}</div>
        </fieldset>
        <label className="block text-sm font-semibold text-neutral-300">Nome que aparece nos créditos<input required minLength={2} maxLength={120} value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} className={`${field} mt-1`} /></label>
        <label className="block text-sm font-semibold text-neutral-300">Instagram (só o @)<input maxLength={80} value={f.instagram} onChange={(e) => setF({ ...f, instagram: e.target.value })} placeholder="@seuperfil" className={`${field} mt-1`} /></label>
        <div><p className="mb-1 text-sm font-semibold text-neutral-300">Cidade</p><CityPicker value={f.municipality_id} onChange={(v) => setF({ ...f, municipality_id: v })} /></div>
        <label className="block text-sm font-semibold text-neutral-300">Sobre você / sua casa<textarea rows={3} maxLength={600} value={f.bio} onChange={(e) => setF({ ...f, bio: e.target.value })} className={`${field} mt-1 py-2`} /></label>
        <label className="flex items-start gap-2 text-sm text-neutral-300"><input type="checkbox" required checked={f.accept_rules} onChange={(e) => setF({ ...f, accept_rules: e.target.checked })} className="mt-1 size-4 accent-[#FFD500]" /> Só publico fotos minhas (ou com autorização), sem expor ninguém em situação constrangedora, e removo qualquer foto quando pedirem.</label>
        {save.error && <p role="alert" className="text-sm text-red-400">{(save.error as Error).message}</p>}
        {save.isSuccess && <p className="text-sm text-green-300"><CheckCircle2 size={14} className="mr-1 inline" /> Recebido! A equipe vai analisar seu cadastro.</p>}
        <button disabled={save.isPending} className="btn-primary w-full">{save.isPending && <Loader2 size={16} className="animate-spin" />} {p ? 'Atualizar cadastro' : 'Pedir cadastro'}</button>
      </form>
    </div>
  )
}

function Dashboard({ isEditor, partnerName }: { isEditor: boolean; partnerName: string | null }) {
  const [all, setAll] = useState(false)
  const cov = useQuery({ queryKey: ['ev-my-cov', all], queryFn: () => api<{ data: Coverage[] }>(`/eventos/me/coberturas${all ? '?todas=1' : ''}`) })
  const evs = useQuery({ queryKey: ['ev-my-ev', all], queryFn: () => api<{ data: EventCard[] }>(`/eventos/me/eventos${all ? '?todas=1' : ''}`) })
  return (
    <div className="mx-auto max-w-6xl space-y-10 px-4 py-8">
      <div className="flex flex-wrap items-center gap-3">
        <h1 className="text-3xl font-black text-white">Meu painel{partnerName ? <span className="text-neutral-500"> · {partnerName}</span> : ''}</h1>
        {isEditor && <label className="ml-auto flex items-center gap-2 text-sm text-neutral-300"><input type="checkbox" checked={all} onChange={(e) => setAll(e.target.checked)} className="accent-[#FFD500]" /> Ver de todos (editor)</label>}
      </div>
      <p className="-mt-6 text-sm text-neutral-400">{isEditor ? 'Você é editor: suas publicações vão direto ao ar.' : 'Suas coberturas e eventos passam pela equipe antes de ir ao ar.'}</p>

      <section>
        <div className="mb-4 flex items-center justify-between"><SectionTitle title="Coberturas" /><Link to="/painel/cobertura/nova" className="btn-primary min-h-11"><Plus size={18} /> Nova cobertura</Link></div>
        {cov.isLoading ? <Loader2 className="animate-spin text-brand" /> : !cov.data?.data.length ? <Empty>Nenhuma cobertura ainda.</Empty> : (
          <ul className="divide-y divide-white/10 overflow-hidden rounded-2xl bg-neutral-900 ring-1 ring-white/10">{cov.data.data.map((c) => (
            <li key={c.id}><Link to={`/painel/cobertura/${c.id}`} className="flex items-center gap-3 p-3 hover:bg-white/5">
              {c.cover?.thumb ? <img src={c.cover.thumb} alt="" className="h-14 w-20 shrink-0 rounded-lg object-cover" /> : <span className="grid h-14 w-20 shrink-0 place-items-center rounded-lg bg-white/5"><Camera size={20} className="text-neutral-500" /></span>}
              <span className="min-w-0 flex-1"><span className="block truncate font-bold text-white">{c.title}</span><span className="text-xs text-neutral-400">{day(c.happened_on)} · {c.photos_count} fotos{c.review_note ? ` · ${c.review_note}` : ''}</span></span>
              <Badge s={c.status} />
            </Link></li>
          ))}</ul>
        )}
      </section>

      <section>
        <div className="mb-4 flex items-center justify-between"><SectionTitle title="Agenda" /><Link to="/painel/evento/novo" className="btn-primary min-h-11"><Plus size={18} /> Novo evento</Link></div>
        {evs.isLoading ? <Loader2 className="animate-spin text-brand" /> : !evs.data?.data.length ? <Empty>Nenhum evento divulgado.</Empty> : (
          <ul className="divide-y divide-white/10 overflow-hidden rounded-2xl bg-neutral-900 ring-1 ring-white/10">{evs.data.data.map((e) => (
            <li key={e.id}><Link to={`/painel/evento/${e.id}`} className="flex items-center gap-3 p-3 hover:bg-white/5">
              {e.flyer?.thumb ? <img src={e.flyer.thumb} alt="" className="h-16 w-12 shrink-0 rounded-lg object-cover" /> : <span className="grid h-16 w-12 shrink-0 place-items-center rounded-lg bg-white/5"><Calendar size={18} className="text-neutral-500" /></span>}
              <span className="min-w-0 flex-1"><span className="block truncate font-bold text-white">{e.title}</span><span className="text-xs text-neutral-400">{day(e.starts_at)} {hour(e.starts_at)} · {e.venue}{e.review_note ? ` · ${e.review_note}` : ''}</span></span>
              <Badge s={e.status} />
            </Link></li>
          ))}</ul>
        )}
      </section>
    </div>
  )
}

interface CoverageForm { title: string; subtitle: string; body: string; venue: string; municipality_id: string; happened_on: string; video: string; photographer_credit: string; comments_enabled: boolean; featured: boolean; event_id: string }

/** /painel/cobertura/:id — dados, texto, vídeo e fotos (envio em lote, WebP no servidor). */
export function CoverageEditor() {
  const { id = 'nova' } = useParams()
  const isNew = id === 'nova'
  const navigate = useNavigate()
  const qc = useQueryClient()
  const me = useMe().data?.data
  const q = useQuery({ queryKey: ['ev-cov-edit', id], queryFn: () => api<{ data: Coverage & { body: string | null; video: { watch_url: string } | null; event_id: number | null; comments_enabled: boolean; photographer_credit: string | null; cover_media_id: number | null } }>(`/eventos/me/coberturas/${id}`), enabled: !isNew })
  const c = q.data?.data
  const [f, setF] = useState<CoverageForm>({ title: '', subtitle: '', body: '', venue: '', municipality_id: '', happened_on: new Date().toISOString().slice(0, 10), video: '', photographer_credit: '', comments_enabled: true, featured: false, event_id: '' })
  useEffect(() => { if (c) setF({ title: c.title, subtitle: c.subtitle ?? '', body: c.body ?? '', venue: c.venue ?? '', municipality_id: c.municipality_id ? String(c.municipality_id) : '', happened_on: c.happened_on ?? '', video: c.video?.watch_url ?? '', photographer_credit: c.photographer_credit ?? '', comments_enabled: c.comments_enabled, featured: c.featured, event_id: c.event_id ? String(c.event_id) : '' }) }, [c])
  const uf = c?.city?.slice(-2) ?? ''
  const save = useMutation({
    mutationFn: () => { const body = { ...f, municipality_id: Number(f.municipality_id), event_id: f.event_id ? Number(f.event_id) : null, video: f.video.trim() || null }; return isNew ? api<{ data: Coverage }>('/eventos/me/coberturas', { method: 'POST', body }) : api<{ data: Coverage }>(`/eventos/me/coberturas/${id}`, { method: 'PUT', body }) },
    onSuccess: (r) => { void qc.invalidateQueries({ queryKey: ['ev-my-cov'] }); void qc.invalidateQueries({ queryKey: ['ev-cov-edit', id] }); if (isNew) navigate(`/painel/cobertura/${r.data.id}`, { replace: true }) },
  })
  const submit = useMutation({ mutationFn: () => api(`/eventos/me/coberturas/${id}/enviar`, { method: 'POST' }), onSuccess: () => { void qc.invalidateQueries({ queryKey: ['ev-cov-edit', id] }); void qc.invalidateQueries({ queryKey: ['ev-my-cov'] }) } })
  const del = useMutation({ mutationFn: () => api(`/eventos/me/coberturas/${id}`, { method: 'DELETE' }), onSuccess: () => navigate('/painel') })

  return (
    <div className="mx-auto max-w-6xl space-y-6 px-4 py-8">
      <Link to="/painel" className="text-sm font-semibold text-neutral-400 hover:text-white">← Meu painel</Link>
      <div className="flex flex-wrap items-center gap-3"><h1 className="text-3xl font-black text-white">{isNew ? 'Nova cobertura' : 'Editar cobertura'}</h1><Badge s={c?.status} />{c?.status === 'published' && <Link to={c.url_path} target="_blank" className="text-sm font-semibold text-brand hover:underline">Ver no site <ExternalLink size={13} className="inline" /></Link>}</div>
      {c?.review_note && <p className="rounded-xl bg-amber-500/15 p-3 text-sm text-amber-200">Recado da equipe: {c.review_note}</p>}

      <form onSubmit={(e) => { e.preventDefault(); save.mutate() }} className={`${box} grid gap-4 md:grid-cols-2`}>
        <label className="text-sm font-semibold text-neutral-300 md:col-span-2">Título<input required minLength={4} maxLength={160} value={f.title} onChange={(e) => setF({ ...f, title: e.target.value })} placeholder="Ex.: Baile do Fluxo lotado no sábado" className={`${field} mt-1`} /></label>
        <label className="text-sm font-semibold text-neutral-300 md:col-span-2">Linha fina (opcional)<input maxLength={240} value={f.subtitle} onChange={(e) => setF({ ...f, subtitle: e.target.value })} className={`${field} mt-1`} /></label>
        <label className="text-sm font-semibold text-neutral-300">Data da festa<input type="date" required value={f.happened_on} max={new Date().toISOString().slice(0, 10)} onChange={(e) => setF({ ...f, happened_on: e.target.value })} className={`${field} mt-1`} /></label>
        <label className="text-sm font-semibold text-neutral-300">Local<input maxLength={140} value={f.venue} onChange={(e) => setF({ ...f, venue: e.target.value })} placeholder="Nome da casa / espaço" className={`${field} mt-1`} /></label>
        <div className="md:col-span-2"><p className="mb-1 text-sm font-semibold text-neutral-300">Cidade</p><CityPicker value={f.municipality_id} onChange={(v) => setF({ ...f, municipality_id: v })} initialUf={uf} /></div>
        <label className="text-sm font-semibold text-neutral-300 md:col-span-2">Vídeo (opcional)<input maxLength={3000} value={f.video} onChange={(e) => setF({ ...f, video: e.target.value })} placeholder="Link do YouTube, Instagram (reel), TikTok, Facebook, Vimeo…" className={`${field} mt-1`} /></label>
        <label className="text-sm font-semibold text-neutral-300 md:col-span-2">Reportagem (opcional)
          <textarea rows={8} maxLength={60000} value={f.body} onChange={(e) => setF({ ...f, body: e.target.value })} className={`${field} mt-1 py-2 font-mono text-sm`} placeholder={'Conte como foi a festa.\n\n## Quem tocou\n\n- MC …\n- DJ …\n\n> **Dica:** próxima edição dia …'} />
          <span className="mt-1 block text-xs font-normal text-neutral-500">## título, **negrito**, - lista, &gt; **Dica:**, [texto](https://link). Link de vídeo sozinho numa linha vira player.</span>
        </label>
        <label className="text-sm font-semibold text-neutral-300">Crédito das fotos<input maxLength={160} value={f.photographer_credit} onChange={(e) => setF({ ...f, photographer_credit: e.target.value })} placeholder={me?.partner?.name ?? 'Nome do fotógrafo'} className={`${field} mt-1`} /></label>
        <div className="flex flex-col justify-end gap-2 text-sm text-neutral-300">
          <label className="flex items-center gap-2"><input type="checkbox" checked={f.comments_enabled} onChange={(e) => setF({ ...f, comments_enabled: e.target.checked })} className="accent-[#FFD500]" /> Permitir comentários</label>
          {me?.is_editor && <label className="flex items-center gap-2"><input type="checkbox" checked={f.featured} onChange={(e) => setF({ ...f, featured: e.target.checked })} className="accent-[#FFD500]" /> Destaque na capa</label>}
        </div>
        {save.error && <p role="alert" className="text-sm text-red-400 md:col-span-2">{(save.error as Error).message}</p>}
        <div className="flex flex-wrap gap-2 md:col-span-2">
          <button disabled={save.isPending} className="btn-primary">{save.isPending && <Loader2 size={16} className="animate-spin" />} {isNew ? 'Criar e enviar fotos' : 'Salvar'}</button>
          {!isNew && c && c.status !== 'published' && <button type="button" onClick={() => submit.mutate()} disabled={submit.isPending} className="btn bg-green-600 text-white hover:bg-green-700"><Send size={16} /> {me?.is_editor ? 'Publicar' : 'Enviar para revisão'}</button>}
          {!isNew && <button type="button" onClick={() => { if (confirm('Apagar esta cobertura e todas as fotos?')) del.mutate() }} className="btn ml-auto text-red-400 hover:bg-red-500/10"><Trash2 size={16} /> Apagar</button>}
        </div>
        {submit.error && <p role="alert" className="text-sm text-red-400 md:col-span-2">{(submit.error as Error).message}</p>}
        {submit.isSuccess && <p className="text-sm text-green-300 md:col-span-2"><CheckCircle2 size={14} className="mr-1 inline" />{me?.is_editor ? 'Publicada!' : 'Enviada! A equipe vai revisar.'}</p>}
      </form>

      {!isNew && <PhotoManager coverageId={Number(id)} />}
    </div>
  )
}

/** Envio em lote (3 ao mesmo tempo, foto reduzida no aparelho) + organização da galeria. */
function PhotoManager({ coverageId }: { coverageId: number }) {
  const qc = useQueryClient()
  const input = useRef<HTMLInputElement>(null)
  const [queue, setQueue] = useState<{ total: number; done: number; errors: string[] } | null>(null)
  const q = useQuery({
    queryKey: ['ev-cov-photos', coverageId], queryFn: () => api<{ data: Photo[]; meta: { processing: number; failed: number; original_bytes: number; webp_bytes: number; max: number; cover_media_id: number | null } }>(`/eventos/me/coberturas/${coverageId}/fotos`),
    refetchInterval: (s) => ((s.state.data?.meta.processing ?? 0) > 0 || queue ? 4000 : false),
  })
  const list = q.data?.data ?? []
  const meta = q.data?.meta
  const refresh = () => { void qc.invalidateQueries({ queryKey: ['ev-cov-photos', coverageId] }); void qc.invalidateQueries({ queryKey: ['ev-cov-edit', String(coverageId)] }) }
  const upload = async (files: FileList | null) => {
    if (!files?.length) return
    const arr = Array.from(files).filter((f) => f.type.startsWith('image/'))
    const st = { total: arr.length, done: 0, errors: [] as string[] }
    setQueue({ ...st })
    let next = 0
    const worker = async () => {
      while (next < arr.length) {
        const f = arr[next++]
        try { const form = new FormData(); form.append('photo', await prepare(f)); await apiUpload(`/eventos/me/coberturas/${coverageId}/fotos`, form) } catch (e) { st.errors.push(`${f.name}: ${(e as Error).message}`) }
        st.done++; setQueue({ ...st })
        if (st.done % 10 === 0) refresh()
      }
    }
    await Promise.all([worker(), worker(), worker()])
    if (input.current) input.current.value = ''
    refresh()
    setTimeout(() => setQueue((x) => (x && x.errors.length ? x : null)), 1500)
  }
  const cover = useMutation({ mutationFn: (mid: number) => api(`/eventos/me/coberturas/${coverageId}/capa`, { method: 'POST', body: { media_id: mid } }), onSuccess: refresh })
  const del = useMutation({ mutationFn: (mid: number) => api(`/eventos/me/fotos/${mid}`, { method: 'DELETE' }), onSuccess: refresh })
  const caption = useMutation({ mutationFn: ({ mid, text }: { mid: number; text: string }) => api(`/eventos/me/fotos/${mid}`, { method: 'PUT', body: { caption: text } }), onSuccess: refresh })
  const order = useMutation({ mutationFn: (ids: number[]) => api(`/eventos/me/coberturas/${coverageId}/fotos/ordem`, { method: 'POST', body: { ids } }), onSuccess: refresh })
  const move = (i: number, d: -1 | 1) => { const ids = list.map((p) => p.id); const j = i + d; if (j < 0 || j >= ids.length) return; [ids[i], ids[j]] = [ids[j], ids[i]]; order.mutate(ids) }
  const saved = meta && meta.original_bytes > 0 ? Math.round(100 - (100 * meta.webp_bytes) / meta.original_bytes) : 0

  return (
    <section className={box} aria-labelledby="fotos">
      <div className="flex flex-wrap items-center gap-3">
        <h2 id="fotos" className="text-xl font-black text-white">Fotos {meta && <span className="text-neutral-500">({list.length}/{meta.max})</span>}</h2>
        <label className="btn-primary ml-auto cursor-pointer"><ImagePlus size={18} /> Enviar fotos<input ref={input} type="file" accept="image/jpeg,image/png,image/webp" multiple className="sr-only" onChange={(e) => void upload(e.target.files)} /></label>
      </div>
      <p className="mt-1 text-xs text-neutral-500">Pode selecionar centenas de uma vez. Cada foto vira WebP em 4 tamanhos (até 2400 px), sem dados de localização. A primeira foto pronta vira capa; troque na estrela.</p>
      {meta && meta.webp_bytes > 0 && <p className="mt-2 text-sm text-green-300">WebP: {mb(meta.original_bytes)} enviados → {mb(meta.webp_bytes)} guardados ({saved}% menor).</p>}
      {queue && (
        <div className="mt-3 rounded-xl bg-white/5 p-3 text-sm" role="status">
          <p className="flex items-center gap-2 text-white">{queue.done < queue.total ? <Loader2 size={14} className="animate-spin" /> : <Upload size={14} />} Enviadas {queue.done} de {queue.total}</p>
          <div className="mt-2 h-2 overflow-hidden rounded-full bg-white/10"><div className="h-full bg-brand transition-all" style={{ width: `${(100 * queue.done) / queue.total}%` }} /></div>
          {queue.errors.length > 0 && <ul className="mt-2 max-h-32 overflow-y-auto text-xs text-red-300">{queue.errors.map((e, i) => <li key={i}>{e}</li>)}</ul>}
          {queue.done === queue.total && queue.errors.length > 0 && <button onClick={() => setQueue(null)} className="mt-2 text-xs underline">Fechar</button>}
        </div>
      )}
      {meta && meta.processing > 0 && <p className="mt-2 text-sm text-neutral-400"><Loader2 size={13} className="mr-1 inline animate-spin" />Convertendo {meta.processing} foto(s) para WebP…</p>}
      {!list.length ? <p className="mt-4 text-sm text-neutral-500">Nenhuma foto ainda.</p> : (
        <ul className="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">{list.map((p, i) => (
          <li key={p.id} className={`overflow-hidden rounded-xl bg-black ring-1 ${meta?.cover_media_id === p.id ? 'ring-2 ring-brand' : 'ring-white/10'}`}>
            <div className="relative aspect-square">
              {p.status === 'ready' && p.thumb ? <Img p={p} sizes="200px" className={`size-full object-cover ${p.hidden ? 'opacity-30' : ''}`} />
                : p.status === 'failed' ? <div className="grid size-full place-items-center p-2 text-center text-xs text-red-300"><AlertTriangle size={18} />{p.error}</div>
                : <div className="grid size-full place-items-center"><Loader2 className="animate-spin text-neutral-500" /></div>}
              {p.hidden && <span className="absolute inset-x-1 top-1 rounded bg-red-600 px-1 text-center text-[10px] font-bold text-white">Fora do ar ({p.hidden_reason?.startsWith('removal') ? 'pedido de remoção' : 'moderação'})</span>}
              {meta?.cover_media_id === p.id && <span className="absolute left-1 top-1 rounded bg-brand px-1.5 text-[10px] font-black text-ink">CAPA</span>}
            </div>
            <div className="flex items-center justify-between gap-1 p-1">
              <button onClick={() => move(i, -1)} disabled={i === 0} aria-label="Mover para trás" className="rounded p-1 text-neutral-400 hover:bg-white/10 disabled:opacity-20"><ArrowLeft size={14} /></button>
              <button onClick={() => cover.mutate(p.id)} disabled={p.status !== 'ready' || !!p.hidden} aria-label="Usar como capa" className="rounded p-1 text-neutral-400 hover:bg-white/10 hover:text-brand disabled:opacity-20"><Star size={14} /></button>
              <button onClick={() => { const t = prompt('Legenda da foto (opcional):', p.caption ?? ''); if (t !== null) caption.mutate({ mid: p.id, text: t }) }} aria-label="Legenda" className="rounded px-1 text-[11px] font-bold text-neutral-400 hover:bg-white/10">Aa</button>
              <button onClick={() => { if (confirm('Apagar esta foto?')) del.mutate(p.id) }} aria-label="Apagar foto" className="rounded p-1 text-neutral-400 hover:bg-red-500/20 hover:text-red-300"><Trash2 size={14} /></button>
              <button onClick={() => move(i, 1)} disabled={i === list.length - 1} aria-label="Mover para frente" className="rounded p-1 text-neutral-400 hover:bg-white/10 disabled:opacity-20"><ArrowRight size={14} /></button>
            </div>
          </li>
        ))}</ul>
      )}
    </section>
  )
}

const toLocal = (iso: string | null) => (iso ? new Date(new Date(iso).getTime() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 16) : '')

/** /painel/evento/:id — divulgar na agenda (flyer em WebP). */
export function EventEditor() {
  const { id = 'novo' } = useParams()
  const isNew = id === 'novo'
  const navigate = useNavigate()
  const qc = useQueryClient()
  const cat = useCatalog()
  const me = useMe().data?.data
  const q = useQuery({ queryKey: ['ev-ev-edit', id], queryFn: () => api<{ data: EventCard & { description: string | null; address: string | null; ticket_url: string | null; genres_raw: string[] } }>(`/eventos/me/eventos/${id}`), enabled: !isNew })
  const e = q.data?.data
  const [f, setF] = useState({ title: '', description: '', starts_at: '', ends_at: '', venue: '', address: '', municipality_id: '', price_text: '', ticket_url: '', genres: [] as string[], age_rating: '18' })
  useEffect(() => { if (e) setF({ title: e.title, description: e.description ?? '', starts_at: toLocal(e.starts_at), ends_at: toLocal(e.ends_at), venue: e.venue, address: e.address ?? '', municipality_id: String(e.municipality_id), price_text: e.price_text ?? '', ticket_url: e.ticket_url ?? '', genres: e.genres_raw ?? [], age_rating: e.age_rating ?? '' }) }, [e])
  const save = useMutation({
    mutationFn: () => {
      const body = { ...f, municipality_id: Number(f.municipality_id), starts_at: new Date(f.starts_at).toISOString(), ends_at: f.ends_at ? new Date(f.ends_at).toISOString() : null, ticket_url: f.ticket_url.trim() || null, age_rating: f.age_rating || null }
      return isNew ? api<{ data: EventCard }>('/eventos/me/eventos', { method: 'POST', body }) : api<{ data: EventCard }>(`/eventos/me/eventos/${id}`, { method: 'PUT', body })
    },
    onSuccess: (r) => { void qc.invalidateQueries({ queryKey: ['ev-my-ev'] }); void qc.invalidateQueries({ queryKey: ['ev-ev-edit', id] }); if (isNew) navigate(`/painel/evento/${r.data.id}`, { replace: true }) },
  })
  const [flyerBusy, setFlyerBusy] = useState(false)
  const [flyerErr, setFlyerErr] = useState<string | null>(null)
  const flyer = async (file?: File) => {
    if (!file) return
    setFlyerBusy(true); setFlyerErr(null)
    try { const form = new FormData(); form.append('photo', await prepare(file)); await apiUpload(`/eventos/me/eventos/${id}/flyer`, form); setTimeout(() => void qc.invalidateQueries({ queryKey: ['ev-ev-edit', id] }), 3000) } catch (x) { setFlyerErr((x as Error).message) } finally { setFlyerBusy(false) }
  }
  const cancel = useMutation({ mutationFn: () => api(`/eventos/me/eventos/${id}/cancelar`, { method: 'POST' }), onSuccess: () => void qc.invalidateQueries({ queryKey: ['ev-ev-edit', id] }) })
  const del = useMutation({ mutationFn: () => api(`/eventos/me/eventos/${id}`, { method: 'DELETE' }), onSuccess: () => navigate('/painel') })
  const toggleGenre = (g: string) => setF((x) => ({ ...x, genres: x.genres.includes(g) ? x.genres.filter((y) => y !== g) : x.genres.length >= 5 ? x.genres : [...x.genres, g] }))

  return (
    <div className="mx-auto max-w-5xl space-y-6 px-4 py-8">
      <Link to="/painel" className="text-sm font-semibold text-neutral-400 hover:text-white">← Meu painel</Link>
      <div className="flex flex-wrap items-center gap-3"><h1 className="text-3xl font-black text-white">{isNew ? 'Novo evento' : 'Editar evento'}</h1><Badge s={e?.status} />{e?.status === 'published' && <Link to={e.url_path} target="_blank" className="text-sm font-semibold text-brand hover:underline">Ver no site <ExternalLink size={13} className="inline" /></Link>}</div>
      {!me?.is_editor && <p className="text-sm text-neutral-400">O evento vai para a equipe antes de aparecer na agenda. Alterações num evento publicado também passam por revisão.</p>}
      {e?.review_note && <p className="rounded-xl bg-amber-500/15 p-3 text-sm text-amber-200">Recado da equipe: {e.review_note}</p>}
      <div className="grid gap-6 lg:grid-cols-[1fr_280px]">
        <form onSubmit={(ev) => { ev.preventDefault(); save.mutate() }} className={`${box} grid gap-4 md:grid-cols-2`}>
          <label className="text-sm font-semibold text-neutral-300 md:col-span-2">Nome do evento<input required minLength={3} maxLength={160} value={f.title} onChange={(x) => setF({ ...f, title: x.target.value })} className={`${field} mt-1`} /></label>
          <label className="text-sm font-semibold text-neutral-300">Começa<input type="datetime-local" required value={f.starts_at} onChange={(x) => setF({ ...f, starts_at: x.target.value })} className={`${field} mt-1`} /></label>
          <label className="text-sm font-semibold text-neutral-300">Termina (opcional)<input type="datetime-local" value={f.ends_at} min={f.starts_at} onChange={(x) => setF({ ...f, ends_at: x.target.value })} className={`${field} mt-1`} /></label>
          <label className="text-sm font-semibold text-neutral-300">Local<input required minLength={2} maxLength={140} value={f.venue} onChange={(x) => setF({ ...f, venue: x.target.value })} className={`${field} mt-1`} /></label>
          <label className="text-sm font-semibold text-neutral-300">Endereço (opcional)<input maxLength={200} value={f.address} onChange={(x) => setF({ ...f, address: x.target.value })} className={`${field} mt-1`} /></label>
          <div className="md:col-span-2"><p className="mb-1 text-sm font-semibold text-neutral-300">Cidade</p><CityPicker value={f.municipality_id} onChange={(v) => setF({ ...f, municipality_id: v })} initialUf={e?.city?.slice(-2) ?? ''} /></div>
          <label className="text-sm font-semibold text-neutral-300">Preço<input maxLength={80} value={f.price_text} onChange={(x) => setF({ ...f, price_text: x.target.value })} placeholder="Grátis até 23h / R$ 20" className={`${field} mt-1`} /></label>
          <label className="text-sm font-semibold text-neutral-300">Classificação<select value={f.age_rating} onChange={(x) => setF({ ...f, age_rating: x.target.value })} className={`${field} mt-1`}><option value="">Não informada</option>{cat && Object.entries(cat.ages).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></label>
          <label className="text-sm font-semibold text-neutral-300 md:col-span-2">Link do ingresso (opcional)<input maxLength={300} value={f.ticket_url} onChange={(x) => setF({ ...f, ticket_url: x.target.value })} placeholder="https://www.sympla.com.br/evento/…" className={`${field} mt-1`} />
            <span className="mt-1 block text-xs font-normal text-neutral-500">Só plataformas de ingresso conhecidas (Sympla, Ingresse, Eventim, Shotgun, Blueticket, Bilheteria Digital, Ticket360…).</span></label>
          <fieldset className="md:col-span-2"><legend className="mb-2 text-sm font-semibold text-neutral-300">Estilos (até 5)</legend>
            <div className="flex flex-wrap gap-1.5">{cat && Object.entries(cat.genres).map(([k, v]) => <button key={k} type="button" onClick={() => toggleGenre(k)} aria-pressed={f.genres.includes(k)} className={`min-h-9 rounded-full px-3 text-sm font-semibold ${f.genres.includes(k) ? 'bg-brand text-ink' : 'bg-white/10 text-neutral-200'}`}>{v}</button>)}</div>
          </fieldset>
          <label className="text-sm font-semibold text-neutral-300 md:col-span-2">Descrição / line-up<textarea rows={6} maxLength={8000} value={f.description} onChange={(x) => setF({ ...f, description: x.target.value })} className={`${field} mt-1 py-2`} placeholder={'## Line-up\n\n- MC …\n- DJ …'} /></label>
          {save.error && <p role="alert" className="text-sm text-red-400 md:col-span-2">{(save.error as Error).message}</p>}
          {save.isSuccess && !isNew && <p className="text-sm text-green-300 md:col-span-2"><CheckCircle2 size={14} className="mr-1 inline" />Salvo{me?.is_editor ? '' : ' e enviado para revisão'}.</p>}
          <div className="flex flex-wrap gap-2 md:col-span-2">
            <button disabled={save.isPending} className="btn-primary">{save.isPending && <Loader2 size={16} className="animate-spin" />} {isNew ? 'Criar evento' : 'Salvar'}</button>
            {!isNew && e?.status === 'published' && <button type="button" onClick={() => { if (confirm('Marcar o evento como CANCELADO na agenda?')) cancel.mutate() }} className="btn bg-white/10 text-white">Cancelar evento</button>}
            {!isNew && <button type="button" onClick={() => { if (confirm('Apagar este evento?')) del.mutate() }} className="btn ml-auto text-red-400 hover:bg-red-500/10"><Trash2 size={16} /> Apagar</button>}
          </div>
        </form>
        <aside className={`${box} h-fit space-y-3`}>
          <h2 className="font-black text-white">Flyer</h2>
          {isNew ? <p className="text-sm text-neutral-400">Crie o evento para enviar o flyer.</p> : <>
            {e?.flyer ? <Img p={e.flyer} sizes="280px" className="w-full rounded-xl" /> : <div className="grid aspect-[4/5] place-items-center rounded-xl bg-white/5 text-neutral-500"><Calendar size={32} /></div>}
            <label className="btn-primary w-full cursor-pointer">{flyerBusy ? <Loader2 size={16} className="animate-spin" /> : <ImagePlus size={16} />} {e?.flyer ? 'Trocar flyer' : 'Enviar flyer'}<input type="file" accept="image/jpeg,image/png,image/webp" className="sr-only" onChange={(x) => void flyer(x.target.files?.[0])} /></label>
            {flyerErr && <p role="alert" className="text-sm text-red-400">{flyerErr}</p>}
            <p className="text-xs text-neutral-500">Vira WebP em alta. Formato em pé (4:5) fica melhor na agenda.</p>
          </>}
        </aside>
      </div>
    </div>
  )
}

import { useState, type FormEvent } from 'react'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { ArrowLeft, Check, Copy, ExternalLink, Pencil, Plus, Send, Star } from 'lucide-react'
import { api } from '@/services/api'
import { ErrorState, Loading } from '@/components/States'
import { box, btn, danger, Field, input, plain, primary, ReasonButton } from '@/modules/admin/botecos'
import { A, at, CategorySelect, clock, DeleteButton, ImageField, line, Order, Pager, send, soft, sub, useAct, type Meta, type Overview, type ProgramRow } from './shared'
import { UploadField } from './Uploads'

interface VideoFields { video_url: string; duration: string; owner_name: string; rights: string; origin: string; rights_note: string; rights_until: string }
type RawVideo = { [K in keyof VideoFields]: string | number | null } & { provider: string | null }
interface Episode extends Omit<RawVideo, never> { id: number; title: string; description: string | null; number: number | null; season: number | null; status: string; status_label: string; publish_at: string | null; cover: string | null; cover_own: boolean; missing: string[] }
interface Full extends ProgramRow { description: string | null; category_id: number; subcategory_id: number | null; sponsor_name: string | null; suggestion_note: string | null; hosts: number[]; guests: number[]; cover_own: boolean; banner: string | null; missing: string[]; video: RawVideo; locked: boolean; site_url: string; episodes: Episode[] }
interface Person { id: number; name: string }

const video = (v?: RawVideo): VideoFields => ({ video_url: String(v?.video_url ?? ''), duration: clock(v?.duration as number | null), owner_name: String(v?.owner_name ?? ''), rights: String(v?.rights ?? ''), origin: String(v?.origin ?? ''), rights_note: String(v?.rights_note ?? ''), rights_until: String(v?.rights_until ?? '') })
const nulls = <T extends object>(o: T) => Object.fromEntries(Object.entries(o).map(([k, v]) => [k, v === '' ? null : v]))
const badge = (s: string) => `rounded px-1.5 py-0.5 text-[11px] font-bold ${s === 'review' ? 'bg-yellow-400 text-black' : s === 'published' ? 'bg-green-700 text-white' : s === 'rejected' ? 'bg-red-600 text-white' : 'bg-neutral-100 dark:bg-neutral-800'}`

export function Programs({ d }: { d: Overview }) {
  const [open, setOpen] = useState<number | 'new' | null>(null)
  const [f, setF] = useState({ q: '', status: '', category_id: '' }); const [page, setPage] = useState(1)
  const set = (o: Partial<typeof f>) => { setF({ ...f, ...o }); setPage(1) }
  const qs = new URLSearchParams([...Object.entries(f).filter(([, v]) => v), ['page', String(page)]]).toString()
  const r = useQuery({ queryKey: ['tv-admin', 'programas', qs], queryFn: () => api<{ data: ProgramRow[]; meta: Meta }>(`${A}/programas?${qs}`), placeholderData: keepPreviousData })
  const act = useAct((v: { id: number; action: string; note?: string }) => send(`programas/${v.id}/acao`, 'POST', { action: v.action, note: v.note ?? null }))
  if (open) return <Editor key={open} d={d} id={open === 'new' ? null : open} onOpen={setOpen} />
  const rows = r.data?.data ?? []
  const featured = f.status === 'featured' && !f.q && !f.category_id
  return (
    <div className={box}>
      <div className="mb-3 flex flex-wrap gap-2">
        <input value={f.q} onChange={(e) => set({ q: e.target.value })} placeholder="Buscar programa" aria-label="Buscar programa" className={`${input} max-w-xs`} />
        <select value={f.status} onChange={(e) => set({ status: e.target.value })} aria-label="Situação" className={`${input} !w-auto`}><option value="">Todas as situações</option>{Object.entries(d.lists.status).map(([k, v]) => <option key={k} value={k}>{v}</option>)}<option value="scheduled">Agendado</option><option value="featured">Em destaque (ordenar)</option></select>
        <span className="w-52"><CategorySelect channels={d.lists.channels} value={f.category_id ? Number(f.category_id) : null} onChange={(v) => set({ category_id: v ? String(v) : '' })} empty="Todos os canais" /></span>
        {d.perms.includes('content') && <button onClick={() => setOpen('new')} className={`${primary} ml-auto`}><Plus size={14} /> Novo programa</button>}
      </div>
      {act.error && <ErrorState error={act.error} />}
      {r.isLoading ? <Loading /> : r.error ? <ErrorState error={r.error} /> : !rows.length ? <p className="text-sm text-neutral-500">Nenhum programa {qs === 'page=1' ? 'ainda. Cadastre o primeiro.' : 'com esse filtro.'}</p> : (
        <ul className={line}>{rows.map((p, i) => (
          <li key={p.id} className="flex flex-wrap items-center gap-3 py-3 text-sm">
            {p.cover ? <img src={p.cover} alt="" loading="lazy" className="aspect-video w-24 rounded bg-neutral-100 object-cover dark:bg-neutral-800" /> : <span className="aspect-video w-24 rounded bg-neutral-100 dark:bg-neutral-800" />}
            <div className="min-w-0 flex-1 basis-56"><p className="font-semibold">{p.title} <span className={badge(p.status)}>{p.status_label}</span>{p.featured && <Star size={14} className="ml-1 inline fill-yellow-400 text-yellow-500" aria-label="Em destaque" />}</p>
              <p className={soft}>{[p.category, p.subcategory, p.kind === 'series' ? `Série, ${p.videos} vídeo(s)` : null, p.scheduled && `entra em ${at(p.publish_at)}`, d.sees_all && p.author && `por ${p.author}`, p.episodes_review > 0 && `${p.episodes_review} episódio(s) para aprovar`].filter(Boolean).join(' · ')}</p>
              {p.review_note && p.status === 'rejected' && <p className="text-xs font-semibold text-red-700 dark:text-red-300">Devolvido: {p.review_note}</p>}</div>
            {featured && d.sees_all && <Order ids={rows.map((x) => x.id)} i={i} path="programas/ordem" name={p.title} />}
            {p.status === 'review' && p.can_publish && <><button disabled={act.isPending} onClick={() => act.mutate({ id: p.id, action: 'publish' })} className={`${btn} bg-green-700 text-white`}><Check size={14} /> Aprovar e publicar</button><ReasonButton label="Devolver" hint="O que precisa mudar?" busy={act.isPending} onSend={(note) => act.mutate({ id: p.id, action: 'reject', note })} /></>}
            <button onClick={() => setOpen(p.id)} className={plain}><Pencil size={14} /> Abrir</button>
          </li>
        ))}</ul>
      )}
      <Pager meta={r.data?.meta} onPage={setPage} />
    </div>
  )
}

function Editor({ d, id, onOpen }: { d: Overview; id: number | null; onOpen: (v: number | null) => void }) {
  const q = useQuery({ queryKey: ['tv-admin', 'programa', id], enabled: !!id, queryFn: () => api<{ data: Full }>(`${A}/programas/${id}`).then((r) => r.data) })
  if (id && q.isLoading) return <Loading />
  if (q.error) return <><button onClick={() => onOpen(null)} className={plain}><ArrowLeft size={14} /> Voltar</button><ErrorState error={q.error} /></>
  const p = q.data
  return (
    <div className="space-y-4">
      <button onClick={() => onOpen(null)} className={plain}><ArrowLeft size={14} /> Voltar para a lista</button>
      {p && <Status d={d} p={p} onOpen={onOpen} />}
      <Form d={d} p={p} onCreated={onOpen} />
      {p && <Images p={p} />}
      {p?.kind === 'series' && <Episodes d={d} p={p} />}
    </div>
  )
}

function Status({ d, p, onOpen }: { d: Overview; p: Full; onOpen: (v: number | null) => void }) {
  const [when, setWhen] = useState('')
  const act = useAct((v: { action: string; note?: string; publish_at?: string }) => send(`programas/${p.id}/acao`, 'POST', v))
  const copy = useAct(() => send<{ data: { id: number } }>(`programas/${p.id}/duplicar`, 'POST'), (r) => onOpen(r.data.id))
  const del = useAct(() => send(`programas/${p.id}`, 'DELETE'), () => onOpen(null))
  const busy = act.isPending || copy.isPending || del.isPending
  const edit = d.perms.includes('content')
  const err = act.error ?? copy.error ?? del.error
  return (
    <div className={box}>
      <div className="flex flex-wrap items-center gap-2"><h2 className="text-lg font-bold">{p.title}</h2><span className={badge(p.status)}>{p.status_label}</span>{p.publish_at && p.status === 'published' && <span className={soft}>{p.scheduled ? 'entra em' : 'desde'} {at(p.publish_at)}</span>}{p.status === 'published' && !p.scheduled && <a href={p.site_url} target="_blank" rel="noopener" className={plain}><ExternalLink size={14} /> Ver no site</a>}</div>
      {p.review_note && p.status === 'rejected' && <p className="mt-2 text-sm font-semibold text-red-700 dark:text-red-300">Devolvido: {p.review_note}</p>}
      {(p.suggested_at || p.suggestion_note) && <p className="mt-2 text-sm">Sugestão de horário: {[at(p.suggested_at), p.suggestion_note].filter(Boolean).join(' · ')}</p>}
      {p.missing.length > 0 && p.status !== 'published' && <p className="mt-2 text-sm"><b>Para publicar falta:</b> {p.missing.join(', ')}.</p>}
      {p.locked && <p className="mt-2 text-sm">Este programa já foi aprovado. Para mudar o conteúdo, fale com a equipe da TV.</p>}
      {edit && <div className="mt-3 flex flex-wrap items-center gap-2">
        {!p.can_publish && ['draft', 'rejected'].includes(p.status) && <button disabled={busy || p.missing.length > 0} onClick={() => act.mutate({ action: 'submit' })} className={primary}><Send size={14} /> Enviar para aprovação</button>}
        {p.can_publish && p.status !== 'published' && <button disabled={busy || p.missing.length > 0} onClick={() => act.mutate({ action: 'publish' })} className={`${btn} bg-green-700 text-white`}><Check size={14} /> {p.status === 'review' ? 'Aprovar e publicar' : 'Publicar agora'}</button>}
        {p.can_publish && (p.status !== 'published' || p.scheduled) && <form className="flex items-center gap-1" onSubmit={(e) => { e.preventDefault(); act.mutate({ action: 'publish', publish_at: when }) }}><input type="datetime-local" required value={when} onChange={(e) => setWhen(e.target.value)} aria-label="Data e hora para entrar no ar" className={`${input} !w-auto`} /><button disabled={busy || p.missing.length > 0} className={plain}>Agendar</button></form>}
        {p.can_publish && p.status === 'published' && <button disabled={busy} onClick={() => act.mutate({ action: 'unpublish' })} className={danger}>{p.scheduled ? 'Cancelar agendamento' : 'Tirar do ar'}</button>}
        {p.can_publish && p.status === 'review' && <ReasonButton label="Devolver" hint="O que precisa mudar?" busy={busy} onSend={(note) => act.mutate({ action: 'reject', note })} />}
        <button disabled={busy} onClick={() => copy.mutate(undefined)} className={plain}><Copy size={14} /> Duplicar</button>
        {!p.locked && <DeleteButton busy={busy} onYes={() => del.mutate(undefined)} />}
      </div>}
      {err && <ErrorState error={err} />}
    </div>
  )
}

function VideoInputs({ d, v, set, provider, onSending }: { d: Overview; v: VideoFields; set: (o: Partial<VideoFields>) => void; provider?: string | null; onSending: (v: boolean) => void }) {
  return (
    <fieldset className={`${sub} grid gap-3 sm:grid-cols-2`}>
      <legend className="sr-only">Vídeo e direitos</legend>
      {d.upload && <UploadField upload={d.upload} onSending={onSending} onDone={(video_url) => set({ video_url, duration: '' })} onDuration={(duration) => set({ duration })} />}
      <Field label="Endereço do vídeo" className="sm:col-span-2" hint={`Link do YouTube${d.media_hosts.length ? `, ou arquivo .mp4 e lista .m3u8 em ${d.media_hosts.join(', ')}` : '. Arquivos .mp4 e .m3u8 dependem de um domínio liberado em Configurações'}.${provider ? ` Fonte atual: ${{ youtube: 'YouTube', mp4: 'arquivo MP4', hls: 'lista HLS' }[provider]}.` : ''}`}><input value={v.video_url} onChange={(e) => set({ video_url: e.target.value })} maxLength={600} placeholder="https://www.youtube.com/watch?v=…" className={input} /></Field>
      <Field label="Duração" hint="Minutos e segundos, como 12:30 ou 1:05:00."><input value={v.duration} onChange={(e) => set({ duration: e.target.value })} maxLength={10} placeholder="12:30" className={input} /></Field>
      <Field label="Responsável pelo conteúdo" hint="Quem produziu ou é dono do vídeo."><input value={v.owner_name} onChange={(e) => set({ owner_name: e.target.value })} maxLength={160} className={input} /></Field>
      <Field label="Autorização de exibição" hint="Poder incorporar um vídeo não é autorização para exibir."><select value={v.rights} onChange={(e) => set({ rights: e.target.value })} className={input}><option value="">Escolha</option>{Object.entries(d.lists.rights).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select></Field>
      <Field label="Autorização vale até (opcional)" hint="Depois desse dia o vídeo sai do ar sozinho."><input type="date" value={v.rights_until} onChange={(e) => set({ rights_until: e.target.value })} className={input} /></Field>
      <Field label="Origem (opcional)"><input value={v.origin} onChange={(e) => set({ origin: e.target.value })} maxLength={200} placeholder="Canal, festival, arquivo da TV" className={input} /></Field>
      <Field label="Observações sobre a autorização (opcional)"><input value={v.rights_note} onChange={(e) => set({ rights_note: e.target.value })} maxLength={500} placeholder="Quem autorizou, quando e como" className={input} /></Field>
    </fieldset>
  )
}

function Form({ d, p, onCreated }: { d: Overview; p?: Full; onCreated: (id: number) => void }) {
  const [f, setF] = useState(() => ({ title: p?.title ?? '', subtitle: p?.subtitle ?? '', description: p?.description ?? '', category_id: p?.category_id ?? null, subcategory_id: p?.subcategory_id ?? null, kind: p?.kind ?? 'single', rating: p?.rating ?? 'L', hosts: p?.hosts ?? [], guests: p?.guests ?? [], featured: p?.featured ?? false, sponsor_name: p?.sponsor_name ?? '', suggested_at: p?.suggested_at ?? '', suggestion_note: p?.suggestion_note ?? '' }))
  const [v, setV] = useState(() => video(p?.video))
  const [sending, setSending] = useState(false)
  const set = (o: Partial<typeof f>) => setF({ ...f, ...o })
  const m = useAct(() => send<{ data: Full }>(p ? `programas/${p.id}` : 'programas', p ? 'PUT' : 'POST', nulls({ ...f, ...(f.kind === 'single' ? v : {}) })), (r) => { if (!p) onCreated(r.data.id) })
  const children = d.lists.channels.find((c) => c.id === f.category_id)?.children ?? []
  const off = !!p?.locked || !d.perms.includes('content')
  return (
    <form onSubmit={(e: FormEvent) => { e.preventDefault(); m.mutate(undefined) }} className={box}>
      <fieldset disabled={off} className="space-y-3 disabled:opacity-70">
        <div className="grid gap-3 sm:grid-cols-2">
          <Field label="Título"><input required minLength={2} maxLength={120} value={f.title} onChange={(e) => set({ title: e.target.value })} className={input} /></Field>
          <Field label="Subtítulo (opcional)"><input maxLength={160} value={f.subtitle} onChange={(e) => set({ subtitle: e.target.value })} className={input} /></Field>
          <Field label="Descrição" className="sm:col-span-2"><textarea rows={5} maxLength={5000} value={f.description} onChange={(e) => set({ description: e.target.value })} className={input} /></Field>
          <Field label="Canal"><CategorySelect onlyChannels required channels={d.lists.channels} value={f.category_id} onChange={(c) => set({ category_id: c, subcategory_id: null })} empty="Escolha o canal" /></Field>
          <Field label="Categoria (opcional)"><select value={f.subcategory_id ?? ''} onChange={(e) => set({ subcategory_id: e.target.value ? Number(e.target.value) : null })} disabled={!children.length} className={input}><option value="">{children.length ? 'Sem categoria' : 'Este canal não tem categorias'}</option>{children.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</select></Field>
          <Field label="Formato" hint={p && p.episodes.length > 1 ? 'Com mais de um episódio, o formato não muda.' : undefined}><select value={f.kind} disabled={!!p && p.episodes.length > 1} onChange={(e) => set({ kind: e.target.value as 'single' })} className={input}><option value="single">Programa avulso (um vídeo)</option><option value="series">Série (temporadas e episódios)</option></select></Field>
          <Field label="Classificação indicativa"><select value={f.rating} onChange={(e) => set({ rating: e.target.value })} className={input}>{['L', '10', '12', '14', '16', '18'].map((k) => <option key={k} value={k}>{d.lists.ratings[k]}</option>)}</select></Field>
        </div>
        {f.kind === 'single' ? <VideoInputs d={d} v={v} set={(o) => setV((x) => ({ ...x, ...o }))} provider={p?.video.provider} onSending={setSending} /> : !p && <p className={soft}>Salve o programa para cadastrar os episódios.</p>}
        <PeopleFields hosts={f.hosts} guests={f.guests} onChange={(o) => set(o)} />
        {d.sees_all ? <div className="grid gap-3 sm:grid-cols-2"><label className="flex items-center gap-2 text-sm font-semibold"><input type="checkbox" checked={f.featured} onChange={(e) => set({ featured: e.target.checked })} /> Mostrar na fileira “Em destaque”</label><Field label="Patrocinador (opcional)" hint="Aparece no site como “Patrocinado por”."><input maxLength={120} value={f.sponsor_name} onChange={(e) => set({ sponsor_name: e.target.value })} className={input} /></Field></div>
          : <div className="grid gap-3 sm:grid-cols-2"><Field label="Sugestão de dia e hora (opcional)" hint="A equipe da TV decide a grade."><input type="datetime-local" value={f.suggested_at ?? ''} onChange={(e) => set({ suggested_at: e.target.value })} className={input} /></Field><Field label="Recado sobre o horário (opcional)"><input maxLength={300} value={f.suggestion_note} onChange={(e) => set({ suggestion_note: e.target.value })} className={input} /></Field></div>}
        {!off && <div className="flex items-center gap-3"><button disabled={m.isPending || sending} className={primary}>{sending ? 'Espere o envio terminar' : m.isPending ? 'Salvando…' : p ? 'Salvar alterações' : 'Salvar rascunho'}</button>{m.isSuccess && !m.isPending && <span role="status" className="text-sm">Salvo.</span>}</div>}
      </fieldset>
      {m.error && <ErrorState error={m.error} />}
    </form>
  )
}

function PeopleFields({ hosts, guests, onChange }: { hosts: number[]; guests: number[]; onChange: (o: { hosts?: number[]; guests?: number[] }) => void }) {
  const r = useQuery({ queryKey: ['tv-admin', 'pessoas'], queryFn: () => api<{ data: Person[] }>(`${A}/pessoas`) })
  const [name, setName] = useState('')
  const add = useAct((n: string) => send<{ data: Person }>('pessoas', 'POST', { name: n }), () => setName(''))
  const all = r.data?.data ?? []
  const pick = (label: string, ids: number[], key: 'hosts' | 'guests') => (
    <div className="text-sm"><p className="mb-1 font-semibold">{label}</p>
      <div className="flex flex-wrap items-center gap-1.5">{ids.map((id) => <button key={id} type="button" onClick={() => onChange({ [key]: ids.filter((x) => x !== id) })} aria-label={`Tirar ${all.find((x) => x.id === id)?.name ?? ''}`} className={plain}>{all.find((x) => x.id === id)?.name ?? '…'} ×</button>)}
        <select value="" onChange={(e) => onChange({ [key]: [...ids, Number(e.target.value)] })} aria-label={`Incluir em ${label}`} className={`${input} !w-auto`}><option value="">Incluir pessoa</option>{all.filter((x) => !ids.includes(x.id)).map((x) => <option key={x.id} value={x.id}>{x.name}</option>)}</select></div></div>
  )
  return (
    <div className={`${sub} grid gap-3 sm:grid-cols-2`}>
      {pick('Apresentação', hosts, 'hosts')}{pick('Participantes', guests, 'guests')}
      <div className="flex flex-wrap items-center gap-2 text-sm sm:col-span-2"><input value={name} onChange={(e) => setName(e.target.value)} maxLength={100} placeholder="Nome de quem ainda não está na lista" aria-label="Nome da nova pessoa" className={`${input} max-w-xs`} /><button type="button" disabled={name.trim().length < 2 || add.isPending} onClick={() => add.mutate(name.trim())} className={plain}><Plus size={14} /> Cadastrar pessoa</button>{add.error && <ErrorState error={add.error} />}</div>
    </div>
  )
}

function Images({ p }: { p: Full }) {
  return <div className={`${box} grid gap-4 sm:grid-cols-2`}><ImageField type="programa-capa" id={p.id} url={p.cover} own={p.cover_own} disabled={p.locked} label="Capa" hint={p.cover_own || !p.cover ? 'Deitada (16:9), a partir de 1280 × 720.' : 'Usando a miniatura do YouTube. Envie uma capa própria se quiser.'} /><ImageField type="programa-banner" id={p.id} url={p.banner} disabled={p.locked} label="Imagem de fundo da página (opcional)" hint="Deitada (16:9), a partir de 1920 × 1080." /></div>
}

function Episodes({ d, p }: { d: Overview; p: Full }) {
  const [open, setOpen] = useState<number | 'new' | null>(null)
  const act = useAct((v: { id: number; action: string }) => send(`programas/${p.id}/episodios/${v.id}/acao`, 'POST', { action: v.action }))
  const del = useAct((id: number) => send(`programas/${p.id}/episodios/${id}`, 'DELETE'))
  const edit = d.perms.includes('content')
  const busy = act.isPending || del.isPending
  return (
    <div className={box}>
      <div className="mb-2 flex items-center justify-between gap-2"><h3 className="font-bold">Episódios</h3>{edit && open !== 'new' && <button onClick={() => setOpen('new')} className={primary}><Plus size={14} /> Novo episódio</button>}</div>
      {(act.error ?? del.error) && <ErrorState error={(act.error ?? del.error)!} />}
      {open === 'new' && <EpisodeForm d={d} p={p} onDone={() => setOpen(null)} />}
      {!p.episodes.length && open !== 'new' && <p className="text-sm text-neutral-500">Nenhum episódio ainda.</p>}
      <ul className={line}>{p.episodes.map((e, i) => {
        const fixed = ['published', 'unpublished'].includes(e.status) && !p.can_publish
        return (
          <li key={e.id} className="py-3 text-sm">
            <div className="flex flex-wrap items-center gap-2">
              <div className="min-w-0 flex-1 basis-56"><p className="font-semibold">{e.season ? `T${e.season} ` : ''}{e.number !== null ? `E${e.number} · ` : ''}{e.title} <span className={badge(e.status)}>{e.status_label}</span></p><p className={soft}>{[clock(e.duration as number | null), e.missing.length > 0 && `falta ${e.missing.join(', ')}`].filter(Boolean).join(' · ')}</p></div>
              {edit && !p.locked && <Order ids={p.episodes.map((x) => x.id)} i={i} path={`programas/${p.id}/episodios/ordem`} name={e.title} />}
              {edit && !p.can_publish && ['draft', 'rejected'].includes(e.status) && ['published', 'unpublished'].includes(p.status) && <button disabled={busy || e.missing.length > 0} onClick={() => act.mutate({ id: e.id, action: 'submit' })} className={plain}><Send size={14} /> Enviar para aprovação</button>}
              {edit && p.can_publish && e.status !== 'published' && <button disabled={busy || e.missing.length > 0} onClick={() => act.mutate({ id: e.id, action: 'publish' })} className={`${btn} bg-green-700 text-white`}><Check size={14} /> Publicar</button>}
              {edit && p.can_publish && e.status === 'review' && <button disabled={busy} onClick={() => act.mutate({ id: e.id, action: 'reject' })} className={danger}>Devolver</button>}
              {edit && p.can_publish && e.status === 'published' && <button disabled={busy} onClick={() => act.mutate({ id: e.id, action: 'unpublish' })} className={danger}>Tirar do ar</button>}
              {edit && !fixed && <><button onClick={() => setOpen(open === e.id ? null : e.id)} aria-expanded={open === e.id} className={plain}><Pencil size={14} /> {open === e.id ? 'Fechar' : 'Editar'}</button><DeleteButton busy={busy} onYes={() => del.mutate(e.id)} /></>}
            </div>
            {open === e.id && <div className="mt-3 space-y-3"><EpisodeForm d={d} p={p} e={e} onDone={() => setOpen(null)} /><ImageField type="episodio" id={e.id} url={e.cover} own={e.cover_own} label="Capa do episódio (opcional)" /></div>}
          </li>
        )
      })}</ul>
    </div>
  )
}

function EpisodeForm({ d, p, e, onDone }: { d: Overview; p: Full; e?: Episode; onDone: () => void }) {
  const last = p.episodes[p.episodes.length - 1]
  const [f, setF] = useState({ title: e?.title ?? '', description: e?.description ?? '', season: String(e?.season ?? (e ? '' : last?.season ?? 1)), number: String(e?.number ?? (e ? '' : (last?.number ?? 0) + 1)) })
  // Episódio novo repete quem é o responsável e a autorização do anterior, para não redigitar
  const [v, setV] = useState(() => ({ ...video(e ?? last), ...(e ? {} : { video_url: '', duration: '' }) }))
  const [sending, setSending] = useState(false)
  const m = useAct(() => send(`programas/${p.id}/episodios${e ? `/${e.id}` : ''}`, e ? 'PUT' : 'POST', nulls({ ...f, ...v })), onDone)
  return (
    <form onSubmit={(x) => { x.preventDefault(); m.mutate(undefined) }} className={`${sub} space-y-3`}>
      <div className="grid gap-3 sm:grid-cols-4"><Field label="Título do episódio" className="sm:col-span-2"><input required minLength={2} maxLength={120} value={f.title} onChange={(x) => setF({ ...f, title: x.target.value })} className={input} /></Field><Field label="Temporada"><input type="number" min={1} max={200} value={f.season} onChange={(x) => setF({ ...f, season: x.target.value })} className={input} /></Field><Field label="Número"><input type="number" min={0} max={9999} value={f.number} onChange={(x) => setF({ ...f, number: x.target.value })} className={input} /></Field>
        <Field label="Descrição (opcional)" className="sm:col-span-4"><textarea rows={3} maxLength={3000} value={f.description} onChange={(x) => setF({ ...f, description: x.target.value })} className={input} /></Field></div>
      <VideoInputs d={d} v={v} set={(o) => setV((x) => ({ ...x, ...o }))} provider={e?.provider} onSending={setSending} />
      {m.error && <ErrorState error={m.error} />}
      <div className="flex gap-2"><button disabled={m.isPending || sending} className={primary}>{sending ? 'Espere o envio terminar' : m.isPending ? 'Salvando…' : 'Salvar episódio'}</button><button type="button" onClick={onDone} className={plain}>Cancelar</button></div>
    </form>
  )
}

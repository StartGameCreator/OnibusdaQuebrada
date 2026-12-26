import { useState } from 'react'
import { useMutation } from '@tanstack/react-query'
import { ChevronDown, ChevronUp, Pencil, Plus, Star } from 'lucide-react'
import { api, upload } from '@/services/api'
import { useCatalog } from '@/services/catalog'
import { brl, cents, duration, priceInput } from '@/services/format'
import type { Managed, Photo, Service, Video } from '@/services/types'
import { Empty, ErrorNote, Field, Modal } from '@/components/Ui'
import { VideoCard } from '@/components/VideoCard'
import { base, Check, form, PhotoButton, useSaved } from './shared'

type Saved = { data: Managed }

function useOrder(w: Managed, what: 'photos' | 'videos' | 'services') {
  const saved = useSaved(w.id)
  const m = useMutation({ mutationFn: (ids: number[]) => api<Saved>(`${base(w.id)}/ordem/${what}`, { method: 'PUT', body: { ids } }), onSuccess: saved })
  const ids = w[what].map((x) => x.id)
  return { busy: m.isPending, error: m.error, move: (id: number, by: number) => { const a = ids.filter((x) => x !== id); a.splice(Math.max(0, ids.indexOf(id) + by), 0, id); m.mutate(a) }, first: (id: number) => ids[0] === id, last: (id: number) => ids[ids.length - 1] === id }
}
const Arrows = ({ o, id, name }: { o: ReturnType<typeof useOrder>; id: number; name: string }) => <span className="flex"><button type="button" aria-label={`Subir ${name}`} disabled={o.busy || o.first(id)} onClick={() => o.move(id, -1)} className="grid size-10 place-items-center rounded-lg hover:bg-black/5 disabled:opacity-25"><ChevronUp className="size-5" /></button><button type="button" aria-label={`Descer ${name}`} disabled={o.busy || o.last(id)} onClick={() => o.move(id, 1)} className="grid size-10 place-items-center rounded-lg hover:bg-black/5 disabled:opacity-25"><ChevronDown className="size-5" /></button></span>
const Hidden = () => <span className="rounded bg-alert px-1.5 text-xs font-bold text-white">Tirado do ar pela equipe</span>

export function PhotosTab({ w }: { w: Managed }) {
  const saved = useSaved(w.id); const cat = useCatalog(); const o = useOrder(w, 'photos')
  const kinds = Object.entries(cat?.photo_kinds ?? {})
  const [kind, setKind] = useState('facade'); const [edit, setEdit] = useState<Photo | null>(null); const [done, setDone] = useState<[number, number] | null>(null)
  const logo = useMutation({ mutationFn: async (f: File) => upload<Saved>(`${base(w.id)}/logo`, await form(f)), onSuccess: saved })
  const add = useMutation({ mutationFn: async (files: File[]) => { for (const [i, x] of files.entries()) { setDone([i + 1, files.length]); saved(await upload<Saved>(`${base(w.id)}/fotos`, await form(x, { kind }))) } }, onSettled: () => { setDone(null); saved() } })
  const change = useMutation({ mutationFn: async (v: { id: number; body?: unknown; file?: File; del?: boolean }) => v.file ? upload<Saved>(`${base(w.id)}/fotos/${v.id}/trocar`, await form(v.file)) : api<Saved>(`${base(w.id)}/fotos/${v.id}`, { method: v.del ? 'DELETE' : 'PATCH', body: v.body }), onSuccess: (r) => { saved(r); setEdit(null) } })
  const error = logo.error ?? add.error ?? o.error
  return (
    <div className="space-y-5">
      {error && <ErrorNote error={error} />}
      <section className="surface flex flex-wrap items-center gap-4 p-5">{w.logo ? <img src={w.logo} alt="Logo" className="size-16 rounded-2xl object-cover ring-1 ring-line" /> : <span className="grid size-16 place-items-center rounded-2xl bg-mist text-xs text-muted">Logo</span>}<PhotoButton label={w.logo ? 'Trocar logo' : 'Enviar logo'} busy={logo.isPending} onPick={([f]) => logo.mutate(f!)} /></section>
      <section className="surface p-5"><h2 className="display text-xl">Enviar fotos</h2><p className="mt-1 text-sm text-muted">Só fotos da sua oficina. Evite placas e rostos de clientes.</p>
        <div className="mt-3 flex flex-wrap items-end gap-3"><Field label="Mostra o quê?" className="w-56"><select value={kind} onChange={(e) => setKind(e.target.value)} className="field">{kinds.map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select></Field><PhotoButton label="Escolher fotos" multiple busy={add.isPending} onPick={(f) => add.mutate(f)} className="btn-dark" />{done && <span role="status" className="text-sm text-muted">{done[0]} de {done[1]}</span>}</div></section>
      {!w.photos.length ? <Empty title="Nenhuma foto ainda">Comece pela fachada: ajuda o cliente a reconhecer o lugar.</Empty> : <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">{w.photos.map((p) => { const label = p.caption ?? cat?.photo_kinds[p.kind] ?? 'Foto'; return (
        <li key={p.id} className="surface overflow-hidden"><button type="button" onClick={() => { change.reset(); setEdit(p) }} aria-label={`Editar foto: ${label}`} className="relative block w-full"><img src={p.thumb} alt={label} loading="lazy" className={`aspect-square w-full object-cover ${p.hidden ? 'opacity-40' : ''}`} />{p.is_main && <span className="absolute left-2 top-2 inline-flex items-center gap-1 rounded-full bg-brand px-2.5 py-1 text-xs font-bold"><Star className="size-3.5 fill-current" aria-hidden />Principal</span>}</button><div className="flex items-center justify-between gap-1 py-1 pl-3 pr-1"><span className="min-w-0 truncate text-sm">{label}</span><Arrows o={o} id={p.id} name={label} /></div>{p.hidden && <p className="px-3 pb-2"><Hidden /></p>}</li>
      ) })}</ul>}
      <Modal open={!!edit} onClose={() => setEdit(null)} title="Editar foto">{edit && <form onSubmit={(e) => { e.preventDefault(); change.mutate({ id: edit.id, body: { kind: edit.kind, caption: edit.caption || null } }) }} className="space-y-4">
        <img src={edit.url} alt="" className="max-h-72 w-full rounded-2xl object-contain" />
        <Field label="Categoria"><select value={edit.kind} onChange={(e) => setEdit({ ...edit, kind: e.target.value })} className="field">{kinds.map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select></Field>
        <Field label="Legenda" hint="Opcional."><input maxLength={140} value={edit.caption ?? ''} onChange={(e) => setEdit({ ...edit, caption: e.target.value })} className="field" /></Field>
        {change.error && <ErrorNote error={change.error} />}
        <div className="flex flex-wrap gap-2"><button disabled={change.isPending} className="btn-dark flex-1">Salvar</button>{!edit.is_main && !edit.hidden && <button type="button" disabled={change.isPending} onClick={() => change.mutate({ id: edit.id, body: { is_main: true } })} className="btn-line">Usar como principal</button>}<PhotoButton label="Trocar imagem" busy={change.isPending} onPick={([file]) => change.mutate({ id: edit.id, file })} className="btn-line" /><button type="button" disabled={change.isPending} onClick={() => window.confirm('Apagar esta foto?') && change.mutate({ id: edit.id, del: true })} className="btn-line text-alert">Apagar</button></div>
      </form>}</Modal>
    </div>
  )
}

const NEW_VIDEO = { id: 0, url: '', title: '', description: '', kind: 'intro', is_main: false }
export function VideosTab({ w }: { w: Managed }) {
  const saved = useSaved(w.id); const cat = useCatalog(); const o = useOrder(w, 'videos')
  const [f, setF] = useState<typeof NEW_VIDEO | null>(null)
  const save = useMutation({ mutationFn: (v: typeof NEW_VIDEO) => api<Saved>(`${base(w.id)}/videos${v.id ? `/${v.id}` : ''}`, { method: v.id ? 'PUT' : 'POST', body: { url: v.url || null, title: v.title, description: v.description || null, kind: v.kind, is_main: v.is_main } }), onSuccess: (r) => { saved(r); setF(null) } })
  const del = useMutation({ mutationFn: (id: number) => api<Saved>(`${base(w.id)}/videos/${id}`, { method: 'DELETE' }), onSuccess: (r) => { saved(r); setF(null) } })
  const open = (v?: Video) => { save.reset(); del.reset(); setF(v ? { id: v.id, url: '', title: v.title, description: v.description ?? '', kind: v.kind, is_main: v.is_main } : NEW_VIDEO) }
  return (
    <div>
      <div className="mb-4 flex flex-wrap items-center justify-between gap-3"><p className="max-w-lg text-sm text-muted">Publique o vídeo no YouTube e cole o link aqui. Vídeos longos e Shorts funcionam.</p><button type="button" onClick={() => open()} className="btn-dark btn-sm"><Plus className="size-4" aria-hidden />Adicionar vídeo</button></div>
      {o.error && <ErrorNote error={o.error} />}
      {!w.videos.length ? <Empty title="Nenhum vídeo ainda">Uma volta de um minuto pela oficina já mostra muito.</Empty> : <ul className="grid gap-5 sm:grid-cols-2">{w.videos.map((v) => <li key={v.id} className="surface p-3"><VideoCard v={v} /><div className="mt-2 flex items-center gap-2">{v.is_main && <span className="rounded-full bg-brand px-2.5 py-0.5 text-xs font-bold">Principal</span>}{v.hidden && <Hidden />}<span className="ml-auto flex"><Arrows o={o} id={v.id} name={v.title} /><button type="button" aria-label={`Editar ${v.title}`} onClick={() => open(v)} className="grid size-10 place-items-center rounded-lg hover:bg-black/5"><Pencil className="size-4" /></button></span></div></li>)}</ul>}
      <Modal open={!!f} onClose={() => setF(null)} title={f?.id ? 'Editar vídeo' : 'Novo vídeo'}>{f && <form onSubmit={(e) => { e.preventDefault(); save.mutate(f) }} className="space-y-4">
        <Field label="Link do YouTube" hint={f.id ? 'Preencha só para trocar o vídeo.' : undefined}><input required={!f.id} inputMode="url" maxLength={300} value={f.url} onChange={(e) => setF({ ...f, url: e.target.value })} placeholder="https://www.youtube.com/watch?v=…" className="field" /></Field>
        <Field label="Título"><input required minLength={2} maxLength={120} value={f.title} onChange={(e) => setF({ ...f, title: e.target.value })} className="field" /></Field>
        <Field label="Tipo"><select value={f.kind} onChange={(e) => setF({ ...f, kind: e.target.value })} className="field">{Object.entries(cat?.video_kinds ?? {}).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select></Field>
        <Field label="Descrição" hint="Opcional."><textarea rows={2} maxLength={600} value={f.description} onChange={(e) => setF({ ...f, description: e.target.value })} className="field" /></Field>
        <Check checked={f.is_main} onChange={(is_main) => setF({ ...f, is_main })}>Vídeo principal da página</Check>
        {(save.error ?? del.error) && <ErrorNote error={save.error ?? del.error} />}
        <div className="flex gap-2"><button disabled={save.isPending} className="btn-dark flex-1">{save.isPending ? 'Salvando…' : 'Salvar'}</button>{f.id > 0 && <button type="button" disabled={del.isPending} onClick={() => window.confirm('Tirar este vídeo da página?') && del.mutate(f.id)} className="btn-line text-alert">Apagar</button>}</div>
      </form>}</Modal>
    </div>
  )
}

const NEW_SERVICE = { id: 0, name: '', description: '', category_id: null as number | null, price: '', needs_assessment: true, estimated_time: '', bookable: true, duration_min: 60, needs: {} as Record<string, number>, active: true }
export function ServicesTab({ w }: { w: Managed }) {
  const saved = useSaved(w.id); const cat = useCatalog(); const o = useOrder(w, 'services')
  const [f, setF] = useState<typeof NEW_SERVICE | null>(null); const [file, setFile] = useState<File | null>(null)
  const price = f ? cents(f.price) : null
  const save = useMutation({
    mutationFn: async (v: typeof NEW_SERVICE) => {
      const before = new Set(w.services.map((x) => x.id))
      let r = await api<Saved>(`${base(w.id)}/servicos${v.id ? `/${v.id}` : ''}`, { method: v.id ? 'PUT' : 'POST', body: { name: v.name, description: v.description || null, category_id: v.category_id, price_from_cents: price, needs_assessment: v.needs_assessment, estimated_time: v.estimated_time || null, bookable: v.bookable, duration_min: v.duration_min, needs: v.needs, active: v.active } })
      const id = v.id || r.data.services.find((x) => !before.has(x.id))?.id
      if (!v.id && id) setF((x) => x && { ...x, id })      // se a foto falhar, o próximo envio corrige este serviço
      if (file && id) r = await upload<Saved>(`${base(w.id)}/servicos/${id}/foto`, await form(file))
      return r
    },
    onSuccess: (r) => { saved(r); setF(null); setFile(null) }, onError: () => saved(),
  })
  const del = useMutation({ mutationFn: (id: number) => api<Saved>(`${base(w.id)}/servicos/${id}`, { method: 'DELETE' }), onSuccess: (r) => { saved(r); setF(null) } })
  const open = (s?: Service) => { save.reset(); del.reset(); setFile(null); setF(s ? { id: s.id, name: s.name, description: s.description ?? '', category_id: s.category_id, price: priceInput(s.price_from_cents), needs_assessment: s.needs_assessment, estimated_time: s.estimated_time ?? '', bookable: s.bookable, duration_min: s.duration_min ?? 60, needs: { ...s.needs }, active: s.active } : { ...NEW_SERVICE, category_id: w.main_category_id }) }
  const kinds = Object.entries(cat?.resource_kinds ?? {}).filter(([k]) => w.resources.some((r) => r.kind === k))
  return (
    <div>
      <div className="mb-4 flex flex-wrap items-center justify-between gap-3"><p className="text-sm text-muted">Preço é opcional. Serviço agendável aparece para o cliente marcar horário.</p><button type="button" onClick={() => open()} className="btn-dark btn-sm"><Plus className="size-4" aria-hidden />Novo serviço</button></div>
      {o.error && <ErrorNote error={o.error} />}
      {!w.services.length ? <Empty title="Nenhum serviço ainda">Comece pelos que mais saem: revisão, troca de óleo, freios.</Empty> : <ul className="surface divide-y divide-line px-4">{w.services.map((s) => <li key={s.id} className={`flex items-center gap-3 py-3 ${s.active ? '' : 'opacity-60'}`}>{s.photo && <img src={s.photo} alt="" loading="lazy" className="size-14 rounded-lg object-cover" />}<div className="min-w-0 flex-1"><p className="font-bold">{s.name}{!s.active && ' (escondido)'} {s.hidden && <Hidden />}</p><p className="text-sm text-muted">{[s.category, s.price_from_cents != null && `a partir de ${brl(s.price_from_cents)}`, s.bookable ? `agendável, ${duration(s.duration_min)}` : 'sem agendamento'].filter(Boolean).join(' · ')}</p></div><Arrows o={o} id={s.id} name={s.name} /><button type="button" aria-label={`Editar ${s.name}`} onClick={() => open(s)} className="grid size-10 place-items-center rounded-lg hover:bg-black/5"><Pencil className="size-4" /></button></li>)}</ul>}
      <Modal open={!!f} onClose={() => setF(null)} title={f?.id ? 'Editar serviço' : 'Novo serviço'}>{f && <form onSubmit={(e) => { e.preventDefault(); if (price !== undefined) save.mutate(f) }} className="space-y-4">
        <Field label="Nome"><input required minLength={2} maxLength={100} value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} className="field" /></Field>
        <Field label="Especialidade"><select value={f.category_id ?? ''} onChange={(e) => setF({ ...f, category_id: Number(e.target.value) || null })} className="field"><option value="">Nenhuma</option>{cat?.categories.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</select></Field>
        <Field label="Descrição" hint="Opcional."><textarea rows={2} maxLength={600} value={f.description} onChange={(e) => setF({ ...f, description: e.target.value })} className="field" /></Field>
        <div className="grid grid-cols-2 gap-3"><Field label="Preço inicial (R$)" hint={price === undefined ? 'Valor inválido. Exemplo: 120,00' : 'Vazio: sem preço'}><input inputMode="decimal" aria-invalid={price === undefined} value={f.price} onChange={(e) => setF({ ...f, price: e.target.value })} className="field" /></Field><Field label="Tempo que o cliente vê" hint="Opcional."><input maxLength={60} value={f.estimated_time} onChange={(e) => setF({ ...f, estimated_time: e.target.value })} placeholder="cerca de 2 horas" className="field" /></Field></div>
        <Check checked={f.needs_assessment} onChange={(needs_assessment) => setF({ ...f, needs_assessment })}>O valor final depende de avaliação presencial</Check>
        <Check checked={f.bookable} onChange={(bookable) => setF({ ...f, bookable })}>Pode ser agendado pelo site</Check>
        {f.bookable && <div className="rounded-xl bg-mist p-4"><Field label="Quanto tempo reservar na agenda?"><select value={f.duration_min} onChange={(e) => setF({ ...f, duration_min: Number(e.target.value) })} className="field">{[...new Set([15, 30, 45, 60, 90, 120, 180, 240, 300, 360, 480, 600, 720, f.duration_min])].sort((a, b) => a - b).map((m) => <option key={m} value={m}>{duration(m)}</option>)}</select></Field>
          {kinds.length > 0 && <div className="mt-3"><p className="text-sm font-bold">O que o serviço ocupa</p><div className="mt-1 grid grid-cols-2 gap-3">{kinds.map(([k, l]) => <Field key={k} label={l}><select value={f.needs[k] ?? 0} onChange={(e) => setF({ ...f, needs: { ...f.needs, [k]: Number(e.target.value) } })} className="field">{[0, 1, 2, 3].map((n) => <option key={n} value={n}>{n || 'Não ocupa'}</option>)}</select></Field>)}</div></div>}</div>}
        <div className="flex flex-wrap items-center gap-3"><PhotoButton label={file ? file.name.slice(0, 24) : 'Foto do serviço'} busy={save.isPending} onPick={([x]) => setFile(x!)} /><Check checked={f.active} onChange={(active) => setF({ ...f, active })}>Mostrar na página</Check></div>
        {(save.error ?? del.error) && <ErrorNote error={save.error ?? del.error} />}
        <div className="flex gap-2"><button disabled={save.isPending} className="btn-dark flex-1">{save.isPending ? 'Salvando…' : 'Salvar serviço'}</button>{f.id > 0 && <button type="button" disabled={del.isPending} onClick={() => window.confirm(`Apagar ${f.name}?`) && del.mutate(f.id)} className="btn-line text-alert">Apagar</button>}</div>
      </form>}</Modal>
    </div>
  )
}

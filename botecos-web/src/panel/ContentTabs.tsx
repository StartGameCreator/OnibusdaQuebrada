import { useState } from 'react'
import { useMutation } from '@tanstack/react-query'
import { Camera, Pencil, Plus, Trash2 } from 'lucide-react'
import { api, shrink, upload } from '@/services/api'
import { brl, cents, priceInput } from '@/services/format'
import type { Managed, MenuItem, Photo } from '@/services/types'
import { Empty, ErrorNote, Field, Modal } from '@/components/Ui'
import { base, useSaved } from './PlacePanel'

/** Botão de escolher foto (câmera ou galeria). */
export function PhotoButton({ label, busy, onPick, multiple = false, className = 'btn-line btn-sm' }: { label: string; busy: boolean; onPick: (f: File[]) => void; multiple?: boolean; className?: string }) {
  return <label className={`${className} cursor-pointer focus-within:outline-3 focus-within:outline-brand-strong ${busy ? 'pointer-events-none opacity-60' : ''}`}><Camera className="size-4" aria-hidden />{busy ? 'Enviando…' : label}<input type="file" accept="image/*" multiple={multiple} disabled={busy} className="sr-only" onChange={(e) => { const f = [...(e.target.files ?? [])]; e.target.value = ''; if (f.length) onPick(f) }} /></label>
}
export async function form(file: File, more: Record<string, string> = {}) {
  const f = new FormData(); f.set('photo', await shrink(file)); Object.entries(more).forEach(([k, v]) => f.set(k, v)); return f
}

const KINDS: [Photo['kind'], string, string][] = [['dish', 'Pratos', 'Luz do dia e o prato inteiro na foto.'], ['ambience', 'Ambiente', 'Mesas, balcão, música.'], ['facade', 'Fachada', 'Ajuda quem chega pela primeira vez.']]

export function PhotosTab({ p }: { p: Managed }) {
  const saved = useSaved(p.id)
  const image = useMutation({ mutationFn: async (v: { role: 'logo' | 'capa'; file: File }) => upload<{ data: Managed }>(`${base(p.id)}/imagem/${v.role}`, await form(v.file)), onSuccess: saved })
  const add = useMutation({ mutationFn: async (v: { kind: string; files: File[] }) => { let r: { data: Managed } | undefined; for (const x of v.files) r = await upload<{ data: Managed }>(`${base(p.id)}/fotos`, await form(x, { kind: v.kind })); return r }, onSettled: () => saved() })
  const del = useMutation({ mutationFn: (id: number) => api<{ data: Managed }>(`${base(p.id)}/fotos/${id}`, { method: 'DELETE' }), onSuccess: saved })
  const error = image.error ?? add.error ?? del.error
  return (
    <div className="space-y-6">
      {error && <ErrorNote error={error} />}
      <section className="surface overflow-hidden"><div className="relative">{p.cover ? <img src={p.cover} alt="Foto de capa" className="h-52 w-full object-cover" /> : <div className="bg-ink grid h-52 place-items-center px-6 text-center font-bold text-paper">A foto de capa é a primeira coisa que o cliente vê</div>}{p.logo && <img src={p.logo} alt="Logo" className="absolute -bottom-8 left-5 size-20 rounded-2xl border-4 border-paper object-cover" />}</div>
        <div className={`flex flex-wrap gap-2 p-5 ${p.logo ? 'pt-12' : ''}`}><PhotoButton label={p.cover ? 'Trocar capa' : 'Enviar capa'} busy={image.isPending} onPick={([file]) => image.mutate({ role: 'capa', file: file! })} className="btn-dark btn-sm" /><PhotoButton label={p.logo ? 'Trocar logo' : 'Enviar logo'} busy={image.isPending} onPick={([file]) => image.mutate({ role: 'logo', file: file! })} /></div></section>
      {KINDS.map(([k, l, tip]) => { const list = p.photos.filter((x) => x.kind === k); return (
        <section key={k} className="surface p-5"><div className="flex flex-wrap items-center justify-between gap-2"><div><h2 className="display text-xl">{l}</h2><p className="text-sm text-muted">{tip}</p></div><PhotoButton label="Adicionar" multiple busy={add.isPending} onPick={(files) => add.mutate({ kind: k, files })} /></div>
          {list.length > 0 && <ul className="mt-4 grid grid-cols-3 gap-2 sm:grid-cols-5">{list.map((x) => <li key={x.id} className="relative"><img src={x.thumb} alt={x.caption ?? l} loading="lazy" className={`aspect-square w-full rounded-xl object-cover ${x.hidden ? 'opacity-40' : ''}`} />{x.hidden && <span className="absolute inset-x-1 bottom-1 rounded bg-alert px-1 text-center text-xs font-bold text-white">tirada do ar pela equipe</span>}<button type="button" aria-label="Apagar foto" disabled={del.isPending} onClick={() => window.confirm('Apagar esta foto?') && del.mutate(x.id)} className="absolute right-1 top-1 grid size-9 place-items-center rounded-full bg-ink/75 text-white"><Trash2 className="size-4" /></button></li>)}</ul>}</section>
      ) })}
    </div>
  )
}

const blank = { id: 0, section: '', name: '', description: '', price: '', active: true }

export function MenuTab({ p }: { p: Managed }) {
  const saved = useSaved(p.id)
  const [f, setF] = useState<typeof blank | null>(null); const [file, setFile] = useState<File | null>(null)
  const price = f ? cents(f.price) : null
  const save = useMutation({
    mutationFn: async (v: typeof blank) => {
      const r = await api<{ data: MenuItem }>(`${base(p.id)}/cardapio${v.id ? `/${v.id}` : ''}`, { method: v.id ? 'PUT' : 'POST', body: { section: v.section || null, name: v.name, description: v.description || null, price_cents: price, active: v.active } })
      if (!v.id) setF((x) => x && { ...x, id: r.data.id })      // se a foto falhar, o próximo envio corrige este item
      if (file) await upload(`${base(p.id)}/cardapio/${r.data.id}/foto`, await form(file))
    },
    onSuccess: () => { setF(null); setFile(null) }, onSettled: () => saved(),
  })
  const del = useMutation({ mutationFn: (id: number) => api(`${base(p.id)}/cardapio/${id}`, { method: 'DELETE' }), onSettled: () => { saved(); setF(null) } })
  const sections = [...new Set(p.menu.map((m) => m.section))]
  const open = (v: typeof blank) => { save.reset(); setFile(null); setF(v) }
  return (
    <div>
      <div className="mb-4 flex flex-wrap items-center justify-between gap-3"><p className="text-sm text-muted">Prato com foto pode aparecer nas novidades da página inicial.</p><button type="button" onClick={() => open(blank)} className="btn-dark btn-sm"><Plus className="size-4" aria-hidden />Novo item</button></div>
      {!p.menu.length && <Empty title="Cardápio vazio">Comece pelos três pratos que mais saem.</Empty>}
      {sections.map((s) => <section key={s} className="mb-5"><h2 className="mb-1 text-lg font-bold">{s}</h2><ul className="surface divide-y divide-line px-4">{p.menu.filter((m) => m.section === s).map((m) => (
        <li key={m.id} className={`flex items-center gap-3 py-3 ${m.active ? '' : 'opacity-50'}`}>{m.photo && <img src={m.photo} alt="" loading="lazy" className="size-14 rounded-lg object-cover" />}<div className="min-w-0 flex-1"><p className="font-bold">{m.name}{!m.active && ' (escondido)'}</p>{m.description && <p className="truncate text-sm text-muted">{m.description}</p>}</div><span className="font-bold tabular-nums">{brl(m.price_cents)}</span><button type="button" aria-label={`Editar ${m.name}`} onClick={() => open({ id: m.id, section: m.section, name: m.name, description: m.description ?? '', price: priceInput(m.price_cents), active: m.active })} className="grid size-11 place-items-center rounded-full hover:bg-line/50"><Pencil className="size-4" /></button></li>
      ))}</ul></section>)}
      <Modal open={!!f} onClose={() => setF(null)} title={f?.id ? 'Editar item' : 'Novo item'}>{f && <form onSubmit={(e) => { e.preventDefault(); if (price !== undefined) save.mutate(f) }} className="space-y-4">
        <Field label="Nome"><input required maxLength={100} value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} className="field" /></Field>
        <div className="grid grid-cols-2 gap-3"><Field label="Preço (R$)" hint={price === undefined ? 'Valor inválido. Exemplo: 25,00' : 'Vazio: sem preço'}><input inputMode="decimal" aria-invalid={price === undefined} value={f.price} onChange={(e) => setF({ ...f, price: e.target.value })} className="field" /></Field><Field label="Seção"><input list="secoes" maxLength={60} placeholder="Petiscos, bebidas…" value={f.section} onChange={(e) => setF({ ...f, section: e.target.value })} className="field" /><datalist id="secoes">{sections.map((s) => <option key={s} value={s} />)}</datalist></Field></div>
        <Field label="Descrição"><textarea rows={2} maxLength={400} value={f.description} onChange={(e) => setF({ ...f, description: e.target.value })} className="field" /></Field>
        <div className="flex flex-wrap items-center gap-3"><PhotoButton label={file ? file.name.slice(0, 24) : 'Foto do prato'} busy={save.isPending} onPick={([x]) => setFile(x!)} /><label className="flex min-h-10 items-center gap-2 text-sm font-semibold"><input type="checkbox" checked={f.active} onChange={(e) => setF({ ...f, active: e.target.checked })} className="size-5 accent-ink" />Mostrar na página</label></div>
        {(save.error ?? del.error) && <ErrorNote error={save.error ?? del.error} />}
        <div className="flex gap-2"><button disabled={save.isPending} className="btn-dark flex-1">{save.isPending ? 'Salvando…' : 'Salvar item'}</button>{f.id > 0 && <button type="button" disabled={del.isPending} onClick={() => window.confirm(`Apagar ${f.name}?`) && del.mutate(f.id)} className="btn-line text-alert">Apagar</button>}</div>
      </form>}</Modal>
    </div>
  )
}

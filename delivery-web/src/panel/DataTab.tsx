import { lazy, Suspense, useState, type FormEvent } from 'react'
import { useNavigate } from 'react-router'
import { useMutation } from '@tanstack/react-query'
import { api, upload } from '@/services/api'
import { useCatalog, useHoods } from '@/services/catalog'
import { cityName } from '@/services/format'
import type { Managed } from '@/services/types'
import { Photo } from '@/components/StoreCard'
import { ErrorNote, Field, Spinner } from '@/components/Ui'
import { base, form, Group, PhotoButton, SaveBar, useSaved } from './shared'

const PinMap = lazy(() => import('@/components/Maps').then((m) => ({ default: m.PinMap })))
const TEXT = ['name', 'about', 'legal_name', 'responsible_name', 'document', 'email', 'phone', 'whatsapp', 'address', 'address_number', 'complement', 'neighborhood', 'zip'] as const
type T = (typeof TEXT)[number]

export function DataTab({ s }: { s: Managed }) {
  const cat = useCatalog()
  const saved = useSaved(s.id)
  const nav = useNavigate()
  const [f, setF] = useState(() => ({ ...(Object.fromEntries(TEXT.map((k) => [k, s[k] ?? ''])) as Record<T, string>), municipality_id: s.municipality_id, lat: s.lat, lng: s.lng, category_ids: s.category_ids, main_category_id: s.main_category_id }))
  const [dirty, setDirty] = useState(false)
  const [sure, setSure] = useState(false)
  const set = (x: Partial<typeof f>) => { setF({ ...f, ...x }); setDirty(true) }
  const hoods = useHoods(f.municipality_id)
  const city = cat?.cities.find((c) => c.id === f.municipality_id)
  const save = useMutation({ mutationFn: () => api<{ data: Managed }>(base(s.id), { method: 'PATCH', body: { ...f, ...Object.fromEntries(TEXT.map((k) => [k, f[k].trim() || null])), name: f.name.trim() } }), onSuccess: (r) => { saved(r); setDirty(false) } })
  const img = useMutation({ mutationFn: async (v: { which: 'logo' | 'capa'; file: File }) => upload<{ data: Managed }>(`${base(s.id)}/imagem/${v.which}`, await form(v.file)), onSuccess: saved })
  const del = useMutation({ mutationFn: () => api(base(s.id), { method: 'DELETE' }), onSuccess: () => { saved(); void nav('/painel') } })
  const text = (k: T, label: string, o: { hint?: string; max?: number; type?: string; required?: boolean; list?: string; wide?: boolean } = {}) => <Field label={label} hint={o.hint} className={o.wide ? 'sm:col-span-2' : ''}><input value={f[k]} onChange={(e) => set({ [k]: e.target.value })} type={o.type ?? 'text'} maxLength={o.max ?? 120} required={o.required} list={o.list} className="field" /></Field>
  const toggle = (id: number) => { const on = f.category_ids.includes(id); const ids = on ? f.category_ids.filter((x) => x !== id) : [...f.category_ids, id]; set({ category_ids: ids, main_category_id: ids.includes(f.main_category_id ?? 0) ? f.main_category_id : ids[0] ?? null }) }
  return (
    <form onSubmit={(e: FormEvent) => { e.preventDefault(); save.mutate() }} className="space-y-5">
      <section className="surface p-5"><h2 className="display text-xl">Fotos da loja</h2><div className="mt-4 flex flex-wrap items-end gap-6"><div><Photo src={s.logo} className="mb-2 size-24 rounded-2xl" /><PhotoButton label="Trocar logo" busy={img.isPending} onPick={([x]) => x && img.mutate({ which: 'logo', file: x })} /></div><div><Photo src={s.cover} className="mb-2 h-24 w-56 rounded-2xl" /><PhotoButton label="Trocar capa" busy={img.isPending} onPick={([x]) => x && img.mutate({ which: 'capa', file: x })} /></div></div>{img.error && <div className="mt-3"><ErrorNote error={img.error} /></div>}</section>
      <Group title="Loja">{text('name', 'Nome da loja', { required: true })}{text('phone', 'Telefone público', { type: 'tel', max: 25 })}{text('whatsapp', 'WhatsApp', { type: 'tel', max: 25, hint: 'Vira botão. O número não aparece escrito.' })}<Field label="Sobre a loja" className="sm:col-span-2"><textarea value={f.about} onChange={(e) => set({ about: e.target.value })} maxLength={1500} rows={3} className="field" /></Field></Group>
      <section className="surface p-5"><h2 className="display text-xl">Categorias</h2><p className="mt-1 text-sm text-muted">Até seis. A principal aparece no cartão da loja.</p><div className="mt-3 flex flex-wrap gap-2">{cat?.categories.map((c) => <button key={c.id} type="button" aria-pressed={f.category_ids.includes(c.id)} disabled={!f.category_ids.includes(c.id) && f.category_ids.length >= 6} onClick={() => toggle(c.id)} className={`chip ${f.category_ids.includes(c.id) ? 'chip-active' : ''}`}>{c.name}</button>)}</div>
        {f.category_ids.length > 1 && <Field label="Principal" className="mt-4 max-w-xs"><select value={f.main_category_id ?? ''} onChange={(e) => set({ main_category_id: Number(e.target.value) })} className="field">{f.category_ids.map((id) => <option key={id} value={id}>{cat?.categories.find((c) => c.id === id)?.name}</option>)}</select></Field>}
        {cat?.categories.some((c) => c.regulated && f.category_ids.includes(c.id)) && <p className="mt-3 rounded-xl bg-brand/25 p-3 text-sm">{s.license_note ? <><b>Licença conferida pela equipe:</b> {s.license_note}</> : 'Esta categoria exige licença. A equipe pede e confere o documento antes de colocar a loja no ar.'}</p>}</section>
      <Group title="Endereço"><Field label="Cidade"><select value={f.municipality_id ?? ''} onChange={(e) => set({ municipality_id: Number(e.target.value) || null, lat: null, lng: null })} className="field"><option value="">Escolha</option>{cat?.cities.map((c) => <option key={c.id} value={c.id}>{cityName(c)}</option>)}</select></Field>{text('neighborhood', 'Bairro', { list: 'store-hoods' })}<datalist id="store-hoods">{hoods.map((h) => <option key={h} value={h} />)}</datalist>{text('address', 'Rua ou avenida', { max: 200 })}{text('address_number', 'Número', { max: 20 })}{text('complement', 'Complemento', { max: 100 })}{text('zip', 'CEP', { max: 10 })}
        {city && <div className="sm:col-span-2"><p className="mb-2 text-sm font-bold">{f.lat != null ? 'Lugar marcado. Toque para mudar.' : 'Toque no mapa bem na porta da loja'}</p><Suspense fallback={<Spinner />}><PinMap value={f.lat != null ? { lat: f.lat, lng: f.lng! } : null} center={city.center ? { lat: city.center[0], lng: city.center[1] } : null} onPick={(p) => set(p)} /></Suspense></div>}</Group>
      <Group title="Responsável" hint="Não aparece no site. Só você e a equipe veem.">{text('responsible_name', 'Nome do responsável')}{text('document', 'CPF ou CNPJ', { max: 25 })}{text('legal_name', 'Razão social (se houver)', { max: 160 })}{text('email', 'E-mail de contato', { type: 'email', max: 190 })}</Group>
      <SaveBar busy={save.isPending} ok={save.isSuccess} error={save.error} dirty={dirty} />
      {s.perms.includes('team') && <section className="border-t border-line pt-5 text-sm">{sure ? <div className="space-y-3"><p><b>Apagar {s.name}?</b> Ela sai do ar e o cardápio é apagado. Os valores dos pedidos ficam guardados.</p><div className="flex gap-2"><button type="button" disabled={del.isPending} onClick={() => del.mutate()} className="btn btn-sm bg-alert text-white">Apagar loja</button><button type="button" onClick={() => setSure(false)} className="btn-line btn-sm">Voltar</button></div>{del.error && <ErrorNote error={del.error} />}</div> : <button type="button" onClick={() => setSure(true)} className="min-h-10 font-semibold text-alert underline">Apagar esta loja</button>}</section>}
    </form>
  )
}

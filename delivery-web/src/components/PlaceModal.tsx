import { lazy, Suspense, useEffect, useState, type FormEvent } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { LocateFixed, MapPin, Pencil, Plus, Trash2 } from 'lucide-react'
import { create } from 'zustand'
import { api } from '@/services/api'
import { useCatalog, useHoods } from '@/services/catalog'
import { cityName } from '@/services/format'
import { useNear } from '@/services/near'
import { round, usePlace, type Place } from '@/services/place'
import { useMe } from '@/services/session'
import type { Address } from '@/services/types'
import { ErrorNote, Field, Modal, Spinner } from './Ui'

const PinMap = lazy(() => import('./Maps').then((m) => ({ default: m.PinMap })))

/** Janela única de endereço, aberta pelo topo, pela loja ou pela sacola. */
export const usePlaceModal = create<{ open: boolean; show: () => void; hide: () => void }>()((set) => ({ open: false, show: () => set({ open: true }), hide: () => set({ open: false }) }))

export const asPlace = (a: Address): Place => ({ label: `${a.street}, ${a.number}`, lat: a.lat, lng: a.lng, municipality_id: a.municipality_id, neighborhood: a.neighborhood, address_id: a.id })
export const useAddresses = (on = true) => { const { logged } = useMe(); return useQuery({ queryKey: ['addresses'], enabled: logged && on, queryFn: () => api<{ data: Address[] }>('/delivery/enderecos') }) }

export function PlaceModal() {
  const { open, hide } = usePlaceModal()
  const { logged } = useMe()
  const place = usePlace((s) => s.place)
  const setPlace = usePlace((s) => s.set)
  const [edit, setEdit] = useState<Address | 'new' | null>(null)
  const list = useAddresses(open)
  const near = useNear()
  const qc = useQueryClient()
  const del = useMutation({ mutationFn: (id: number) => api(`/delivery/enderecos/${id}`, { method: 'DELETE' }), onSuccess: (_, id) => { if (place?.address_id === id) setPlace(null); void qc.invalidateQueries({ queryKey: ['addresses'] }) } })
  useEffect(() => { if (open) setEdit(null) }, [open])
  useEffect(() => { if (near.me) { setPlace({ label: 'Minha localização', ...near.me, municipality_id: null, neighborhood: null, address_id: null }); near.clear(); hide() } }, [near.me])   // eslint-disable-line react-hooks/exhaustive-deps
  const use = (p: Place) => { setPlace(p); hide() }
  return (
    <Modal open={open} onClose={hide} title={edit ? (edit === 'new' ? 'Novo endereço' : 'Editar endereço') : 'Onde você quer receber?'}>
      {edit ? <AddressForm value={edit === 'new' ? null : edit} onCancel={() => setEdit(null)} onDone={use} /> : (
        <div className="space-y-5">
          <button type="button" onClick={near.locate} disabled={near.busy} className="btn-dark w-full"><LocateFixed className="size-5" aria-hidden />{near.busy ? 'Procurando…' : 'Usar minha localização'}</button>
          {near.error && <p role="alert" className="text-sm font-medium text-alert">{near.error}</p>}
          {logged && (list.isLoading ? <Spinner /> : <>
            {!!list.data?.data.length && <ul className="divide-y divide-line rounded-2xl ring-1 ring-black/10">{list.data.data.map((a) => <li key={a.id} className={`flex items-center gap-1 pr-2 ${place?.address_id === a.id ? 'bg-brand/25' : ''}`}><button type="button" onClick={() => use(asPlace(a))} className="flex min-w-0 flex-1 items-center gap-3 p-4 text-left"><MapPin className="size-5 shrink-0" aria-hidden /><span className="min-w-0"><b className="block">{a.label}</b><span className="block truncate text-sm text-muted">{a.street}, {a.number} · {a.neighborhood}, {a.city}</span></span></button>
              <button type="button" onClick={() => setEdit(a)} aria-label={`Editar ${a.label}`} className="grid size-11 place-items-center rounded-lg hover:bg-black/5"><Pencil className="size-4" /></button><button type="button" disabled={del.isPending} onClick={() => del.mutate(a.id)} aria-label={`Apagar ${a.label}`} className="grid size-11 place-items-center rounded-lg hover:bg-black/5"><Trash2 className="size-4" /></button></li>)}</ul>}
            <button type="button" onClick={() => setEdit('new')} className="btn-line w-full"><Plus className="size-5" aria-hidden />Novo endereço</button>
          </>)}
          {!logged && <Picker onUse={use} />}
          {!!(del.error ?? list.error) && <ErrorNote error={del.error ?? list.error} />}
          <p className="text-xs text-muted">O lugar serve para calcular taxa e tempo. {logged ? 'Seus endereços ficam criptografados e só a loja do pedido recebe.' : 'Fica só neste aparelho até você fazer um pedido.'}</p>
        </div>
      )}
    </Modal>
  )
}

/** Sem conta: cidade, bairro e um ponto no mapa bastam para ver taxa e tempo. */
function Picker({ onUse }: { onUse: (p: Place) => void }) {
  const cat = useCatalog()
  const [id, setId] = useState<number | null>(null)
  const [hood, setHood] = useState('')
  const [pin, setPin] = useState<{ lat: number; lng: number } | null>(null)
  const hoods = useHoods(id)
  const city = cat?.cities.find((c) => c.id === id)
  return (
    <form onSubmit={(e) => { e.preventDefault(); if (pin && city) onUse({ label: hood || city.name, lat: round(pin.lat), lng: round(pin.lng), municipality_id: city.id, neighborhood: hood || null, address_id: null }) }} className="space-y-3 border-t border-line pt-5">
      <p className="font-bold">Ou marque no mapa</p>
      <div className="grid gap-3 sm:grid-cols-2">
        <Field label="Cidade"><select required value={id ?? ''} onChange={(e) => { setId(Number(e.target.value) || null); setPin(null); setHood('') }} className="field"><option value="">Escolha</option>{cat?.cities.map((c) => <option key={c.id} value={c.id}>{cityName(c)}</option>)}</select></Field>
        <Field label="Bairro"><input value={hood} onChange={(e) => setHood(e.target.value)} list="pick-hoods" maxLength={120} className="field" /><datalist id="pick-hoods">{hoods.map((h) => <option key={h} value={h} />)}</datalist></Field>
      </div>
      {city && <><Suspense fallback={<Spinner />}><PinMap value={pin} center={city.center ? { lat: city.center[0], lng: city.center[1] } : null} onPick={setPin} /></Suspense><button disabled={!pin} className="btn-dark w-full">{pin ? 'Usar este lugar' : 'Toque no mapa para marcar'}</button></>}
    </form>
  )
}

export function AddressForm({ value, onDone, onCancel }: { value: Address | null; onDone: (p: Place) => void; onCancel: () => void }) {
  const cat = useCatalog()
  const qc = useQueryClient()
  const near = useNear()
  const place = usePlace((s) => s.place)
  const [f, setF] = useState({ label: value?.label ?? 'Casa', street: value?.street ?? '', number: value?.number ?? '', complement: value?.complement ?? '', reference: value?.reference ?? '', neighborhood: value?.neighborhood ?? place?.neighborhood ?? '', zip: value?.zip ?? '', municipality_id: value?.municipality_id ?? place?.municipality_id ?? 0, is_main: value?.is_main ?? false })
  const [pin, setPin] = useState<{ lat: number; lng: number } | null>(value ? { lat: value.lat, lng: value.lng } : null)
  useEffect(() => { if (near.me) setPin(near.me) }, [near.me])
  const hoods = useHoods(f.municipality_id)
  const city = cat?.cities.find((c) => c.id === f.municipality_id)
  const set = (k: keyof typeof f) => (e: { target: { value: string } }) => setF({ ...f, [k]: e.target.value })
  const save = useMutation({
    mutationFn: () => api<{ data: { id: number } }>(`/delivery/enderecos${value ? `/${value.id}` : ''}`, { method: value ? 'PUT' : 'POST', body: { ...f, zip: f.zip || null, ...pin } }),
    onSuccess: ({ data }) => { void qc.invalidateQueries({ queryKey: ['addresses'] }); onDone({ label: `${f.street}, ${f.number}`, ...pin!, municipality_id: f.municipality_id, neighborhood: f.neighborhood, address_id: data.id }) },
  })
  const submit = (e: FormEvent) => { e.preventDefault(); if (pin) save.mutate() }
  return (
    <form onSubmit={submit} className="grid grid-cols-6 gap-3">
      <Field label="Cidade" className="col-span-6 sm:col-span-3"><select required value={f.municipality_id || ''} onChange={(e) => { setF({ ...f, municipality_id: Number(e.target.value), neighborhood: '' }); setPin(null) }} className="field"><option value="">Escolha</option>{cat?.cities.map((c) => <option key={c.id} value={c.id}>{cityName(c)}</option>)}</select></Field>
      <Field label="Bairro" className="col-span-6 sm:col-span-3"><input required value={f.neighborhood} onChange={set('neighborhood')} list="addr-hoods" maxLength={120} autoComplete="address-level3" className="field" /><datalist id="addr-hoods">{hoods.map((h) => <option key={h} value={h} />)}</datalist></Field>
      <Field label="Rua, quadra ou avenida" className="col-span-4"><input required value={f.street} onChange={set('street')} maxLength={200} autoComplete="address-line1" className="field" /></Field>
      <Field label="Número ou lote" className="col-span-2"><input required value={f.number} onChange={set('number')} maxLength={20} className="field" /></Field>
      <Field label="Complemento" className="col-span-3"><input value={f.complement} onChange={set('complement')} maxLength={100} className="field" /></Field>
      <Field label="CEP" className="col-span-3"><input value={f.zip} onChange={set('zip')} inputMode="numeric" pattern="\d{5}-?\d{3}" title="Oito números" maxLength={9} autoComplete="postal-code" className="field" /></Field>
      <Field label="Ponto de referência" className="col-span-4"><input value={f.reference} onChange={set('reference')} maxLength={160} className="field" /></Field>
      <Field label="Nome" className="col-span-2"><input value={f.label} onChange={set('label')} maxLength={40} placeholder="Casa" className="field" /></Field>
      <div className="col-span-6"><div className="mb-2 flex flex-wrap items-center justify-between gap-2"><span className="text-sm font-bold">Marque a porta de entrada no mapa</span><button type="button" onClick={near.locate} disabled={near.busy} className="inline-flex min-h-10 items-center gap-1.5 text-sm font-semibold underline"><LocateFixed className="size-4" aria-hidden />{near.busy ? 'Procurando…' : 'Estou neste lugar'}</button></div>
        {near.error && <p role="alert" className="mb-2 text-sm font-medium text-alert">{near.error}</p>}
        {city || pin ? <Suspense fallback={<Spinner />}><PinMap value={pin} center={city?.center ? { lat: city.center[0], lng: city.center[1] } : null} onPick={setPin} /></Suspense> : <p className="rounded-xl bg-mist p-4 text-sm text-muted">Escolha a cidade para abrir o mapa.</p>}</div>
      <label className="col-span-6 flex min-h-10 items-center gap-2 text-sm font-semibold"><input type="checkbox" checked={f.is_main} onChange={(e) => setF({ ...f, is_main: e.target.checked })} className="size-5 accent-ink" />Usar como endereço principal</label>
      {!!save.error && <div className="col-span-6"><ErrorNote error={save.error} /></div>}
      <div className="col-span-6 flex gap-2"><button disabled={save.isPending || !pin} className="btn-dark flex-1">{save.isPending ? 'Salvando…' : pin ? 'Salvar endereço' : 'Falta marcar no mapa'}</button><button type="button" onClick={onCancel} className="btn-line">Voltar</button></div>
    </form>
  )
}

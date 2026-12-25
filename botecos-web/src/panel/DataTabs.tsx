import { lazy, Suspense, useState, type ReactNode } from 'react'
import { useMutation, useQuery } from '@tanstack/react-query'
import { LocateFixed, Plus, X } from 'lucide-react'
import { api } from '@/services/api'
import { DAYS, phone } from '@/services/format'
import type { Managed, Week } from '@/services/types'
import { ErrorNote, Field } from '@/components/Ui'
import { useCatalog } from '@/pages/SearchPage'
import { base, useSaved } from './PlacePanel'

const PointMap = lazy(() => import('@/components/PlacesMap').then((m) => ({ default: m.PointMap })))
interface City { id: number; name: string; center: [number, number] | null; regions: { id: number; name: string }[] }

const Group = ({ title, children }: { title: string; children: ReactNode }) => <fieldset className="surface grid gap-4 p-5 sm:grid-cols-2"><legend className="sr-only">{title}</legend><h2 className="display text-xl sm:col-span-2">{title}</h2>{children}</fieldset>

function SaveBar({ busy, ok, error, dirty }: { busy: boolean; ok: boolean; error: unknown; dirty: boolean }) {
  return <div className="sticky bottom-0 z-10 -mx-4 border-t border-line bg-mist/95 px-4 py-3">{!!error && <div className="mb-2"><ErrorNote error={error} /></div>}<div className="flex items-center gap-3"><button disabled={busy} className="btn-dark">{busy ? 'Salvando…' : 'Salvar'}</button><span role="status" className="text-sm text-muted">{ok && !dirty ? 'Salvo.' : dirty ? 'Há mudanças para salvar.' : ''}</span></div></div>
}

export function DataTab({ p }: { p: Managed }) {
  const saved = useSaved(p.id); const cat = useCatalog()
  const [f, setF] = useState({
    name: p.name, category_id: p.category_id, legal_name: p.legal_name ?? '', responsible_name: p.responsible_name ?? '', email: p.email ?? '', phone: p.phone ? phone(p.phone) : '', whatsapp: p.whatsapp ? phone(p.whatsapp) : '', about: p.about ?? '',
    municipality_id: p.municipality_id, administrative_region_id: p.administrative_region_id, neighborhood: p.neighborhood ?? '', address: p.address ?? '', zip: p.zip ?? '', lat: p.lat, lng: p.lng, google_url: p.google_url ?? '', instagram: p.instagram ? `@${p.instagram}` : '', facebook: p.facebook ?? '',
    payments: p.payments, dine_in: p.dine_in, pickup: p.pickup, delivery: p.delivery, delivery_info: p.delivery_info ?? '',
  })
  const [dirty, setDirty] = useState(false)
  const [uf, setUf] = useState(p.uf ?? 'DF')
  const [geo, setGeo] = useState<string | null>(null)
  const set = (v: Partial<typeof f>) => { setF((x) => ({ ...x, ...v })); setDirty(true) }
  const states = useQuery({ queryKey: ['states'], queryFn: () => api<{ data: { uf: string; name: string }[] }>('/geo/states'), staleTime: Infinity }).data?.data ?? []
  const cities = useQuery({ queryKey: ['cities', uf], queryFn: () => api<{ data: City[] }>(`/geo/states/${uf}/municipalities`), staleTime: Infinity }).data?.data ?? []
  const hoods = useQuery({ queryKey: ['hoods', f.municipality_id], enabled: !!f.municipality_id, queryFn: () => api<{ data: string[] }>(`/botecos/bairros?municipality_id=${f.municipality_id}`), staleTime: 60_000 }).data?.data ?? []
  const city = cities.find((c) => c.id === f.municipality_id)
  const save = useMutation({
    mutationFn: () => {
      const { lat, lng, ...rest } = f
      // O link novo do Google traz o ponto: só manda o ponto do mapa se a pessoa mexeu nele
      const moved = lat !== p.lat || lng !== p.lng
      return api<{ data: Managed }>(base(p.id), { method: 'PATCH', body: { ...rest, ...(moved ? { lat, lng } : {}) } })
    },
    onSuccess: (r) => { saved(r); setDirty(false); setF((x) => ({ ...x, lat: r.data.lat, lng: r.data.lng, google_url: r.data.google_url ?? '', neighborhood: r.data.neighborhood ?? '', administrative_region_id: r.data.administrative_region_id })) },
  })
  const here = () => { setGeo('Lendo a localização…'); navigator.geolocation?.getCurrentPosition((x) => { set({ lat: x.coords.latitude, lng: x.coords.longitude }); setGeo('Ponto marcado. Confira no mapa e arraste se precisar.') }, () => setGeo('Não consegui ler a localização. Marque no mapa ou cole o link do Google Maps.'), { enableHighAccuracy: true, timeout: 15_000 }) }
  const text = (k: 'name' | 'legal_name' | 'responsible_name' | 'email' | 'phone' | 'whatsapp' | 'address' | 'zip' | 'google_url' | 'instagram' | 'facebook' | 'delivery_info', o: React.InputHTMLAttributes<HTMLInputElement> = {}) => <input {...o} value={f[k]} onChange={(e) => set({ [k]: e.target.value })} className="field" />
  const check = (k: 'dine_in' | 'pickup' | 'delivery', l: string) => <label className="flex min-h-10 items-center gap-2 text-sm font-semibold"><input type="checkbox" checked={f[k]} onChange={(e) => set({ [k]: e.target.checked })} className="size-5 accent-ink" />{l}</label>
  const point = f.lat != null && f.lng != null ? { lat: f.lat, lng: f.lng } : null
  return (
    <form onSubmit={(e) => { e.preventDefault(); save.mutate() }} className="space-y-5">
      <Group title="O estabelecimento">
        <Field label="Nome">{text('name', { required: true, minLength: 2, maxLength: 120 })}</Field>
        <Field label="Tipo"><select value={f.category_id} onChange={(e) => set({ category_id: Number(e.target.value) })} className="field">{cat && !cat.categories.some((c) => c.id === f.category_id) && <option value={f.category_id}>{p.category.name}</option>}{cat?.categories.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</select></Field>
        <Field label="Conte a história do lugar" hint={`${f.about.length} de 2000. O que é famoso aí? Desde quando? Tem música?`} className="sm:col-span-2"><textarea rows={4} maxLength={2000} value={f.about} onChange={(e) => set({ about: e.target.value })} className="field" /></Field>
      </Group>
      <Group title="Contato">
        <Field label="WhatsApp" hint="Vira botão na página. O número não aparece escrito.">{text('whatsapp', { inputMode: 'tel', placeholder: '(61) 99999-9999', maxLength: 25 })}</Field>
        <Field label="Telefone para aparecer na página" hint="Opcional.">{text('phone', { inputMode: 'tel', maxLength: 25 })}</Field>
        <Field label="Instagram">{text('instagram', { placeholder: '@seuboteco', maxLength: 120, autoCapitalize: 'none' })}</Field>
        <Field label="Facebook">{text('facebook', { placeholder: 'facebook.com/seuboteco', maxLength: 200, autoCapitalize: 'none' })}</Field>
      </Group>
      <Group title="Endereço">
        <Field label="Estado"><select value={uf} onChange={(e) => { setUf(e.target.value); set({ municipality_id: null, administrative_region_id: null }) }} className="field">{states.map((s) => <option key={s.uf} value={s.uf}>{s.name}</option>)}</select></Field>
        <Field label="Cidade"><select value={f.municipality_id ?? ''} onChange={(e) => set({ municipality_id: e.target.value ? Number(e.target.value) : null, administrative_region_id: null })} className="field"><option value="">Escolha</option>{cities.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</select></Field>
        {!!city?.regions.length && <Field label="Região"><select value={f.administrative_region_id ?? ''} onChange={(e) => set({ administrative_region_id: e.target.value ? Number(e.target.value) : null })} className="field"><option value="">Escolha</option>{city.regions.map((x) => <option key={x.id} value={x.id}>{x.name}</option>)}</select></Field>}
        <Field label="Bairro ou setor"><input list="bairros" maxLength={120} value={f.neighborhood} onChange={(e) => set({ neighborhood: e.target.value })} className="field" /><datalist id="bairros">{hoods.map((h) => <option key={h} value={h} />)}</datalist></Field>
        <Field label="Rua, quadra, número">{text('address', { maxLength: 200, autoComplete: 'street-address' })}</Field>
        <Field label="CEP">{text('zip', { inputMode: 'numeric', maxLength: 10 })}</Field>
        <Field label="Link do Google Maps ou Google Meu Negócio" hint="Cole o link de compartilhar: o ponto no mapa é preenchido sozinho. O portal não tem acesso à sua conta Google." className="sm:col-span-2">{text('google_url', { placeholder: 'https://maps.app.goo.gl/…', maxLength: 300, autoCapitalize: 'none' })}</Field>
        <div className="sm:col-span-2"><p className="mb-2 text-sm font-bold">Ponto no mapa</p><div className="mb-3 flex flex-wrap items-center gap-2"><button type="button" onClick={here} className="btn-line btn-sm"><LocateFixed className="size-4" aria-hidden />Estou no estabelecimento agora</button>{!point && city?.center && <button type="button" onClick={() => set({ lat: city.center![0], lng: city.center![1] })} className="btn-line btn-sm">Marcar no mapa</button>}{geo && <span role="status" className="text-sm text-muted">{geo}</span>}</div>
          {point ? <><Suspense fallback={<div className="h-72 rounded-2xl bg-line/50" />}><PointMap lat={point.lat} lng={point.lng} label="Mapa para marcar o estabelecimento" onPick={(lat, lng) => set({ lat, lng })} className="h-72" /></Suspense><p className="mt-1 text-xs text-muted">Toque no lugar certo ou arraste o marcador.</p></> : <p className="text-sm text-muted">Sem ponto marcado, o estabelecimento não aparece no mapa nem na busca por perto.</p>}</div>
      </Group>
      <Group title="Atendimento">
        <div className="flex flex-wrap gap-x-6 sm:col-span-2">{check('dine_in', 'Consumo no local')}{check('pickup', 'Retirada')}{check('delivery', 'Entrega')}</div>
        {f.delivery && <Field label="Sobre a entrega" hint="Taxa, área, aplicativo." className="sm:col-span-2">{text('delivery_info', { maxLength: 300 })}</Field>}
        <div className="sm:col-span-2"><p className="mb-1 text-sm font-bold">Formas de pagamento</p><div className="flex flex-wrap gap-x-6">{Object.entries(cat?.payments ?? {}).map(([k, l]) => <label key={k} className="flex min-h-10 items-center gap-2 text-sm font-semibold"><input type="checkbox" checked={f.payments.includes(k)} onChange={(e) => set({ payments: e.target.checked ? [...f.payments, k] : f.payments.filter((x) => x !== k) })} className="size-5 accent-ink" />{l}</label>)}</div></div>
      </Group>
      <Group title="Só para a equipe">
        <p className="text-sm text-muted sm:col-span-2">Estes dados ficam protegidos e não aparecem no site.</p>
        <Field label="Nome do responsável">{text('responsible_name', { maxLength: 120, autoComplete: 'name' })}</Field>
        <Field label="E-mail">{text('email', { type: 'email', maxLength: 190 })}</Field>
        <Field label="Razão social" hint="Opcional.">{text('legal_name', { maxLength: 160 })}</Field>
      </Group>
      <SaveBar busy={save.isPending} ok={save.isSuccess} error={save.error} dirty={dirty} />
    </form>
  )
}

export function HoursTab({ p }: { p: Managed }) {
  const saved = useSaved(p.id)
  const [w, setW] = useState<Week>(p.hours); const [dirty, setDirty] = useState(false)
  const set = (k: string, r: [string, string][]) => { setW((x) => ({ ...x, [k]: r })); setDirty(true) }
  const save = useMutation({ mutationFn: () => api<{ data: Managed }>(base(p.id), { method: 'PATCH', body: { hours: w } }), onSuccess: (r) => { saved(r); setW(r.data.hours); setDirty(false) } })
  const last = DAYS.map(([k]) => w[k]).find((r) => r?.length)
  return (
    <form onSubmit={(e) => { e.preventDefault(); save.mutate() }}>
      <p className="mb-4 text-sm text-muted">Fecha depois da meia-noite? Coloque o horário normal: 18:00 às 02:00 conta como a madrugada seguinte.</p>
      <ul className="surface divide-y divide-line px-5">{DAYS.map(([k, l]) => { const r = w[k] ?? []; return (
        <li key={k} className="flex flex-wrap items-center gap-x-4 gap-y-2 py-3"><label className="flex min-h-10 w-32 items-center gap-2 font-bold"><input type="checkbox" checked={r.length > 0} onChange={(e) => set(k, e.target.checked ? (last ?? [['11:00', '23:00']]) : [])} className="size-5 accent-ink" />{l}</label>
          {!r.length ? <span className="text-sm text-muted">Fechado</span> : <div className="space-y-2">{r.map(([a, b], i) => <div key={i} className="flex items-center gap-2"><input type="time" required aria-label={`${l}, abre`} value={a} onChange={(e) => set(k, r.map((y, j) => (j === i ? [e.target.value, y[1]] : y)))} className="field w-auto" />às<input type="time" required aria-label={`${l}, fecha`} value={b === '24:00' ? '00:00' : b} onChange={(e) => set(k, r.map((y, j) => (j === i ? [y[0], e.target.value === '00:00' ? '24:00' : e.target.value] : y)))} className="field w-auto" />{r.length > 1 && <button type="button" aria-label="Tirar faixa" onClick={() => set(k, r.filter((_, j) => j !== i))} className="grid size-10 place-items-center"><X className="size-4" /></button>}</div>)}</div>}
          {r.length > 0 && r.length < 3 && <button type="button" onClick={() => set(k, [...r, ['18:00', '23:00']])} className="inline-flex min-h-10 items-center gap-1 text-sm font-semibold underline"><Plus className="size-4" aria-hidden />outro turno</button>}</li>
      ) })}</ul>
      <div className="mt-4"><SaveBar busy={save.isPending} ok={save.isSuccess} error={save.error} dirty={dirty} /></div>
    </form>
  )
}

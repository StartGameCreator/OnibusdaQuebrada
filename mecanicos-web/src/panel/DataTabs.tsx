import { lazy, Suspense, useState } from 'react'
import { useMutation } from '@tanstack/react-query'
import { useNavigate } from 'react-router'
import { LocateFixed } from 'lucide-react'
import { api } from '@/services/api'
import { useCatalog, useHoods } from '@/services/catalog'
import { cityName, phone, zip } from '@/services/format'
import type { Managed, Week } from '@/services/types'
import { ErrorNote, Field } from '@/components/Ui'
import { WeekEditor } from '@/components/WeekEditor'
import { base, Check, Group, SaveBar, useSaved } from './shared'

const WorkshopsMap = lazy(() => import('@/components/WorkshopsMap').then((m) => ({ default: m.WorkshopsMap })))

export function DataTab({ w }: { w: Managed }) {
  const saved = useSaved(w.id); const cat = useCatalog()
  const initial = {
    name: w.name, legal_name: w.legal_name ?? '', responsible_name: w.responsible_name ?? '', document: w.document ?? '', email: w.email ?? '', phone: w.phone ? phone(w.phone) : '', whatsapp: w.whatsapp ? phone(w.whatsapp) : '', whatsapp_message: w.whatsapp_message ?? '', about: w.about ?? '',
    municipality_id: w.municipality_id, neighborhood: w.neighborhood ?? '', address: w.street ?? '', address_number: w.address_number ?? '', complement: w.complement ?? '', zip: w.zip ? zip(w.zip) : '', lat: w.lat, lng: w.lng,
    website: w.website ?? '', instagram: w.instagram ? `@${w.instagram}` : '', facebook: w.facebook ?? '', youtube: w.youtube ?? '', google_url: w.google_url ?? '', category_ids: w.category_ids, main_category_id: w.main_category_id,
  }
  type F = typeof initial
  const [f, setF] = useState<F>(initial)
  const [dirty, setDirty] = useState(false)
  const [geo, setGeo] = useState<string | null>(null)
  const set = (v: Partial<F>) => { setF((x) => ({ ...x, ...v })); setDirty(true) }
  const cities = cat?.cities ?? []
  const hoods = useHoods(f.municipality_id)
  const city = cities.find((c) => c.id === f.municipality_id)
  const save = useMutation({
    // Só o que mudou: quem edita o texto não regrava o documento
    mutationFn: () => api<{ data: Managed }>(base(w.id), { method: 'PATCH', body: Object.fromEntries(Object.entries(f).filter(([k, v]) => JSON.stringify(v) !== JSON.stringify(initial[k as keyof F])).map(([k, v]) => [k, v === '' ? null : v])) }),
    onSuccess: (r) => { saved(r); setDirty(false); setF((x) => ({ ...x, lat: r.data.lat, lng: r.data.lng, neighborhood: r.data.neighborhood ?? '', main_category_id: r.data.main_category_id, category_ids: r.data.category_ids, website: r.data.website ?? '', facebook: r.data.facebook ?? '', youtube: r.data.youtube ?? '' })) },
  })
  const here = () => { setGeo('Lendo a localização…'); navigator.geolocation?.getCurrentPosition((x) => { set({ lat: x.coords.latitude, lng: x.coords.longitude }); setGeo('Ponto marcado. Confira no mapa e arraste se precisar.') }, () => setGeo('Não consegui ler a localização. Marque no mapa.'), { enableHighAccuracy: true, timeout: 15_000 }) }
  const text = (k: Exclude<keyof F, 'lat' | 'lng' | 'municipality_id' | 'category_ids' | 'main_category_id'>, o: React.InputHTMLAttributes<HTMLInputElement> = {}) => <input {...o} value={f[k]} onChange={(e) => set({ [k]: e.target.value })} className="field" />
  const point = f.lat != null && f.lng != null ? { lat: f.lat, lng: f.lng } : null
  const pickCategory = (id: number, on: boolean) => { const ids = on ? [...f.category_ids, id] : f.category_ids.filter((x) => x !== id); set({ category_ids: ids, main_category_id: ids.includes(f.main_category_id ?? 0) ? f.main_category_id : ids[0] ?? null }) }
  return (
    <form onSubmit={(e) => { e.preventDefault(); save.mutate() }} className="space-y-5">
      <Group title="A oficina">
        <Field label="Nome fantasia">{text('name', { required: true, minLength: 2, maxLength: 120 })}</Field>
        <Field label="Especialidade principal" hint="Escolha entre as marcadas abaixo."><select value={f.main_category_id ?? ''} onChange={(e) => set({ main_category_id: Number(e.target.value) || null })} className="field"><option value="">Escolha</option>{cat?.categories.filter((c) => f.category_ids.includes(c.id)).map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</select></Field>
        <Field label="Descrição" hint={`${f.about.length} de 3000. Há quanto tempo atende, o que faz melhor, como é a estrutura.`} className="sm:col-span-2"><textarea rows={5} maxLength={3000} value={f.about} onChange={(e) => set({ about: e.target.value })} className="field" /></Field>
        <div className="sm:col-span-2"><p className="mb-1 text-sm font-bold">Especialidades</p><div className="grid gap-x-4 sm:grid-cols-2 lg:grid-cols-3">{cat?.categories.map((c) => <Check key={c.id} checked={f.category_ids.includes(c.id)} onChange={(on) => pickCategory(c.id, on)}>{c.name}</Check>)}</div></div>
      </Group>
      <Group title="Contato">
        <Field label="WhatsApp" hint="Vira botão na página. O número não aparece escrito.">{text('whatsapp', { inputMode: 'tel', placeholder: '(61) 99999-9999', maxLength: 25 })}</Field>
        <Field label="Telefone" hint="Aparece na página.">{text('phone', { inputMode: 'tel', maxLength: 25 })}</Field>
        <Field label="Mensagem que o cliente manda no WhatsApp" hint="Vazio: usamos o texto padrão." className="sm:col-span-2"><textarea rows={2} maxLength={400} value={f.whatsapp_message} onChange={(e) => set({ whatsapp_message: e.target.value })} placeholder={cat?.whatsapp_message} className="field" /></Field>
        <Field label="Site">{text('website', { inputMode: 'url', maxLength: 300, autoCapitalize: 'none', placeholder: 'www.suaoficina.com.br' })}</Field>
        <Field label="Instagram">{text('instagram', { maxLength: 120, autoCapitalize: 'none', placeholder: '@suaoficina' })}</Field>
        <Field label="Facebook">{text('facebook', { maxLength: 200, autoCapitalize: 'none', placeholder: 'facebook.com/suaoficina' })}</Field>
        <Field label="Canal no YouTube">{text('youtube', { maxLength: 200, autoCapitalize: 'none', placeholder: 'youtube.com/@suaoficina' })}</Field>
      </Group>
      <Group title="Endereço">
        <Field label="CEP">{text('zip', { inputMode: 'numeric', maxLength: 10, autoComplete: 'postal-code' })}</Field>
        <Field label="Cidade" hint="Sua cidade não está na lista? Fale com a equipe."><select value={f.municipality_id ?? ''} onChange={(e) => set({ municipality_id: e.target.value ? Number(e.target.value) : null, neighborhood: '' })} className="field"><option value="">Escolha</option>{w.municipality_id && !cities.some((c) => c.id === w.municipality_id) && <option value={w.municipality_id}>{w.city}/{w.uf}</option>}{cities.map((c) => <option key={c.id} value={c.id}>{cityName(c)}</option>)}</select></Field>
        <Field label="Bairro ou setor"><input disabled={!f.municipality_id} list="bairros" maxLength={120} value={f.neighborhood} onChange={(e) => set({ neighborhood: e.target.value })} className="field" /></Field><datalist id="bairros">{hoods.map((h) => <option key={h} value={h} />)}</datalist>
        <Field label="Rua, avenida ou quadra">{text('address', { maxLength: 200, autoComplete: 'street-address' })}</Field>
        <Field label="Número">{text('address_number', { maxLength: 20 })}</Field>
        <Field label="Complemento" hint="Opcional.">{text('complement', { maxLength: 100 })}</Field>
        <div className="sm:col-span-2"><p className="mb-2 text-sm font-bold">Ponto no mapa</p><div className="mb-3 flex flex-wrap items-center gap-2"><button type="button" onClick={here} className="btn-line btn-sm"><LocateFixed className="size-4" aria-hidden />Estou na oficina agora</button>{!point && city?.center && <button type="button" onClick={() => set({ lat: city.center![0], lng: city.center![1] })} className="btn-line btn-sm">Marcar no mapa</button>}{geo && <span role="status" className="text-sm text-muted">{geo}</span>}</div>
          {point ? <><Suspense fallback={<div className="h-72 rounded-2xl bg-line/50" />}><WorkshopsMap dots={[{ slug: 'aqui', name: f.name, ...point }]} onPick={(p) => set(p)} label="Mapa para marcar a oficina" className="h-72 w-full overflow-hidden rounded-2xl" /></Suspense><p className="mt-1 text-xs text-muted">Toque no lugar certo ou arraste o marcador.</p></> : <p className="text-sm text-muted">Escolha a cidade e marque o ponto. Sem ele, a oficina não aparece no mapa.</p>}</div>
      </Group>
      <Group title="Só para a equipe" hint="Ficam protegidos e não aparecem no site.">
        <Field label="Nome do responsável">{text('responsible_name', { maxLength: 120, autoComplete: 'name' })}</Field>
        <Field label="CPF ou CNPJ">{text('document', { maxLength: 25, autoCapitalize: 'characters' })}</Field>
        <Field label="Razão social" hint="Opcional.">{text('legal_name', { maxLength: 160 })}</Field>
        <Field label="E-mail" hint="Recebe os avisos de agendamento.">{text('email', { type: 'email', maxLength: 190 })}</Field>
      </Group>
      <SaveBar busy={save.isPending} ok={save.isSuccess} error={save.error} dirty={dirty} />
      <DeleteWorkshop w={w} />
    </form>
  )
}

function DeleteWorkshop({ w }: { w: Managed }) {
  const nav = useNavigate()
  const del = useMutation({ mutationFn: () => api(base(w.id), { method: 'DELETE' }), onSuccess: () => void nav('/painel') })
  return <div className="pt-4 text-center">{del.error && <ErrorNote error={del.error} />}<button type="button" disabled={del.isPending} onClick={() => window.confirm(`Apagar a oficina ${w.name}? A página sai do ar. Para só tirar do ar por um tempo, use "Pausar página".`) && del.mutate()} className="min-h-10 text-sm text-alert underline">Apagar esta oficina</button></div>
}

const EMPTY: Week = {}
export function HoursTab({ w }: { w: Managed }) {
  const saved = useSaved(w.id)
  const [h, setH] = useState<Week>(w.hours ?? EMPTY); const [dirty, setDirty] = useState(false)
  const save = useMutation({ mutationFn: () => api<{ data: Managed }>(base(w.id), { method: 'PATCH', body: { hours: h } }), onSuccess: (r) => { saved(r); setH(r.data.hours ?? EMPTY); setDirty(false) } })
  return (
    <form onSubmit={(e) => { e.preventDefault(); save.mutate() }}>
      <p className="mb-4 text-sm text-muted">Horário de funcionamento da página. A agenda usa o mesmo, a não ser que você defina outro em Regras da agenda.</p>
      <div className="surface px-5"><WeekEditor value={h} onChange={(x) => { setH(x); setDirty(true) }} /></div>
      <div className="mt-4"><SaveBar busy={save.isPending} ok={save.isSuccess} error={save.error} dirty={dirty} /></div>
    </form>
  )
}

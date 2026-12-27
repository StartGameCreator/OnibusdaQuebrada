import { useState, type FormEvent } from 'react'
import { Link } from 'react-router'
import { useMutation } from '@tanstack/react-query'
import { Plus, Trash2 } from 'lucide-react'
import { api } from '@/services/api'
import { useCatalog, useHoods } from '@/services/catalog'
import { cityName } from '@/services/format'
import type { Freight, Managed, PayKey, Zone } from '@/services/types'
import { Field } from '@/components/Ui'
import { WeekEditor } from '@/components/WeekEditor'
import { base, Check, Group, Money, Num, SaveBar, useSaved } from './shared'

const EMPTY: Freight = { mode: 'fixed', radius_km: 5, base_cents: 0, included_km: 0, per_km_cents: 0, min_cents: 0, free_over_cents: null, extra: null }
const DOOR: [PayKey, string][] = [['cash', 'Dinheiro'], ['card', 'Cartão na maquininha'], ['pix', 'Pix direto à loja']]

export function OperationTab({ s }: { s: Managed }) {
  const cat = useCatalog()
  const saved = useSaved(s.id)
  const [f, setF] = useState(() => ({ hours: s.hours ?? {}, delivers: s.delivers, pickup: s.pickup, delivery_mode: s.delivery_mode, freight: s.freight ?? EMPTY, min_order_cents: s.min_order_cents, prep_min: s.prep_min, prep_max: s.prep_max, max_open_orders: s.max_open_orders, auto_accept: s.auto_accept, online_payment: s.online_payment, door_payments: s.door_payments, loyalty: s.loyalty ?? { enabled: false, points_per_real: 1, reward_points: 100, reward_cents: 0 } }))
  const [zones, setZones] = useState<Zone[]>(s.zones)
  const [dirty, setDirty] = useState(false)
  const [zoned, setZoned] = useState(false)
  const set = (x: Partial<typeof f>) => { setF({ ...f, ...x }); setDirty(true) }
  const fr = (x: Partial<Freight>) => set({ freight: { ...f.freight, ...x } })
  const zone = (z: Zone[]) => { setZones(z); setZoned(true); setDirty(true) }
  const save = useMutation({
    mutationFn: async () => {
      if (zoned) await api(`${base(s.id)}/bairros`, { method: 'PATCH', body: { zones } })
      const { freight, ...rest } = f
      return api<{ data: Managed }>(`${base(s.id)}/funcionamento`, { method: 'PATCH', body: { ...rest, ...(f.delivers || s.freight ? { freight } : {}) } })
    },
    onSuccess: (r) => { saved(r); setZones(r.data.zones); setZoned(false); setDirty(false) },
  })
  const hoods = useHoods(s.municipality_id)
  return (
    <form onSubmit={(e: FormEvent) => { e.preventDefault(); save.mutate() }} className="space-y-5">
      <section className="surface p-5"><h2 className="display text-xl">Horário de funcionamento</h2><p className="mt-1 text-sm text-muted">Fora dele, o cardápio aparece e o pedido não é aceito. Se fecha de madrugada, use o horário do dia em que abriu.</p><WeekEditor value={f.hours} onChange={(hours) => set({ hours })} /></section>
      <Group title="Pedidos"><Num label="Preparo mínimo (minutos)" required min={1} max={600} value={f.prep_min} onChange={(n) => set({ prep_min: n ?? 1 })} /><Num label="Preparo máximo (minutos)" required min={1} max={600} value={f.prep_max} onChange={(n) => set({ prep_max: n ?? 1 })} /><Money label="Pedido mínimo" value={f.min_order_cents} onChange={(c) => set({ min_order_cents: c ?? 0 })} hint="Só em produtos, sem a entrega." /><Num label="Máximo de pedidos ao mesmo tempo" min={1} max={500} value={f.max_open_orders} onChange={(max_open_orders) => set({ max_open_orders })} hint="Vazio é sem limite. No limite, a loja fecha sozinha até dar vazão." /><div className="sm:col-span-2"><Check checked={f.auto_accept} onChange={(auto_accept) => set({ auto_accept })}>Aceitar pedidos sozinho</Check></div></Group>
      <Group title="Entrega e retirada"><div className="flex flex-wrap gap-x-6 sm:col-span-2"><Check checked={f.delivers} onChange={(delivers) => set({ delivers })}>Entrega</Check><Check checked={f.pickup} onChange={(pickup) => set({ pickup })}>Retirada na loja</Check></div>
        {f.delivers && <><Field label="Quem entrega" hint={s.network_ready ? undefined : 'Os entregadores do Delivery Food ainda não atendem a sua cidade.'}><select value={f.delivery_mode} onChange={(e) => set({ delivery_mode: e.target.value as 'own' | 'network' })} className="field"><option value="own">{cat?.modes.own ?? 'Entrega da loja'}</option><option value="network" disabled={!s.network_ready}>{cat?.modes.network ?? 'Entregadores do Delivery Food'}</option></select></Field>
          <Field label="Como cobra a entrega"><select value={f.freight.mode} onChange={(e) => fr({ mode: e.target.value as Freight['mode'] })} className="field">{Object.entries(cat?.freight_modes ?? { fixed: 'Taxa fixa' }).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select></Field>
          <Num label="Entrega até quantos km" required min={0.5} max={100} step="0.5" value={f.freight.radius_km} onChange={(n) => fr({ radius_km: n ?? 1 })} />
          {f.freight.mode !== 'zones' && <Money label={f.freight.mode === 'fixed' ? 'Taxa de entrega' : 'Taxa inicial'} value={f.freight.base_cents} onChange={(c) => fr({ base_cents: c ?? 0 })} hint="Zero é entrega grátis." />}
          {f.freight.mode === 'distance' && <><Num label="Km já incluídos" min={0} max={100} step="0.5" value={f.freight.included_km} onChange={(n) => fr({ included_km: n ?? 0 })} /><Money label="Cada km a mais" value={f.freight.per_km_cents} onChange={(c) => fr({ per_km_cents: c ?? 0 })} /><Money label="Taxa mínima" value={f.freight.min_cents} onChange={(c) => fr({ min_cents: c ?? 0 })} /></>}
          <Money label="Entrega grátis a partir de" value={f.freight.free_over_cents} onChange={(free_over_cents) => fr({ free_over_cents })} hint="Vazio desliga." />
          <div className="sm:col-span-2"><Check checked={!!f.freight.extra} onChange={(v) => fr({ extra: v ? { from: '22:00', to: '06:00', cents: 0 } : null })}>Cobrar a mais em um horário</Check>{f.freight.extra && <div className="mt-2 grid gap-3 sm:grid-cols-3"><Field label="Das"><input type="time" required value={f.freight.extra.from} onChange={(e) => fr({ extra: { ...f.freight.extra!, from: e.target.value } })} className="field" /></Field><Field label="Até"><input type="time" required value={f.freight.extra.to} onChange={(e) => fr({ extra: { ...f.freight.extra!, to: e.target.value } })} className="field" /></Field><Money label="A mais" required value={f.freight.extra.cents} onChange={(c) => fr({ extra: { ...f.freight.extra!, cents: c ?? 0 } })} /></div>}</div></>}</Group>
      {f.delivers && <section className="surface p-5"><h2 className="display text-xl">Bairros</h2><p className="mt-1 text-sm text-muted">{f.freight.mode === 'zones' ? 'Só entrega nos bairros desta lista, com a taxa de cada um.' : 'Opcional: dê uma taxa própria a um bairro ou marque onde não entrega.'}</p>
        <ul className="mt-3 space-y-3">{zones.map((z, i) => { const up = (x: Partial<Zone>) => zone(zones.map((y, j) => (j === i ? { ...y, ...x } : y))); return <li key={i} className="grid items-end gap-3 rounded-xl bg-mist p-3 sm:grid-cols-[1fr_1fr_9rem_auto_auto]"><Field label="Cidade"><select value={z.municipality_id} onChange={(e) => up({ municipality_id: Number(e.target.value) })} className="field">{cat?.cities.map((c) => <option key={c.id} value={c.id}>{cityName(c)}</option>)}</select></Field><Field label="Bairro"><input required value={z.neighborhood} onChange={(e) => up({ neighborhood: e.target.value })} maxLength={120} list="zone-hoods" className="field" /></Field>{z.blocked ? <span className="pb-3 text-sm">Sem entrega</span> : <Money label="Taxa" required value={z.fee_cents} onChange={(c) => up({ fee_cents: c ?? 0 })} />}<Check checked={z.blocked} onChange={(blocked) => up({ blocked })}>Não entrega</Check><button type="button" onClick={() => zone(zones.filter((_, j) => j !== i))} aria-label={`Tirar ${z.neighborhood || 'bairro'}`} className="grid size-11 place-items-center rounded-lg hover:bg-black/5"><Trash2 className="size-5" /></button></li> })}</ul><datalist id="zone-hoods">{hoods.map((h) => <option key={h} value={h} />)}</datalist>
        <button type="button" disabled={!s.municipality_id} onClick={() => zone([...zones, { municipality_id: s.municipality_id!, neighborhood: '', fee_cents: 0, blocked: false }])} className="btn-line btn-sm mt-3"><Plus className="size-4" aria-hidden />Bairro</button>{!s.municipality_id && <p className="mt-2 text-sm text-muted">Informe antes a cidade da loja, em Dados da loja.</p>}</section>}
      <Group title="Formas de pagamento"><div className="sm:col-span-2"><Check checked={f.online_payment} disabled={!s.mp_ready && !f.online_payment} onChange={(online_payment) => set({ online_payment })}>Pagamento pelo site, com o Mercado Pago da loja</Check>{!s.mp_ready && <p className="text-sm text-muted">Primeiro conecte a conta em <Link to="?aba=pagamentos" className="underline">Meus pagamentos</Link>.</p>}{DOOR.map(([k, l]) => <Check key={k} checked={f.door_payments.includes(k)} onChange={(v) => set({ door_payments: v ? [...f.door_payments, k] : f.door_payments.filter((x) => x !== k) })}>{l}, ao receber</Check>)}</div></Group>
      <Group title="Fidelidade"><div className="sm:col-span-2"><Check checked={f.loyalty.enabled} onChange={(enabled) => set({ loyalty: { ...f.loyalty, enabled } })}>Dar pontos a cada pedido entregue</Check></div>{f.loyalty.enabled && <><Num label="Pontos por real gasto" required min={1} max={100} value={f.loyalty.points_per_real} onChange={(n) => set({ loyalty: { ...f.loyalty, points_per_real: n ?? 1 } })} /><Num label="Pontos para ganhar o desconto" required min={1} max={1000000} value={f.loyalty.reward_points} onChange={(n) => set({ loyalty: { ...f.loyalty, reward_points: n ?? 1 } })} /><Money label="Valor do desconto" required value={f.loyalty.reward_cents} onChange={(c) => set({ loyalty: { ...f.loyalty, reward_cents: c ?? 0 } })} /></>}</Group>
      <SaveBar busy={save.isPending} ok={save.isSuccess} error={save.error} dirty={dirty} />
    </form>
  )
}

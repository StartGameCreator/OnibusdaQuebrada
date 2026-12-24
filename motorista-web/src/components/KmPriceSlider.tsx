import { useState } from 'react'
import { Link } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Minus, Plus } from 'lucide-react'
import { api } from '@/services/api'
import { CAT_ICON, brl, useCatalog } from '@/lib'
import { KM_STEP, kmMax, kmNudge } from '@/kmPrice'
import { ErrorNote } from '@/components/Bits'
import type { Category, Driver, Tariff } from '@/types'

type Demand = { available: boolean; requests: number | null; drivers: number | null; radius_km: number | null; minutes: number }

/** Valor do km no painel "Dirigir agora". Só aparece sem corrida na tela (regra 5). */
export function KmPriceSlider({ d, vehicleId }: { d: Driver; vehicleId: number | null }) {
  const c = useCatalog()
  const [picked, setPicked] = useState<Category | null>(null)
  const cats = d.vehicles.find((v) => v.id === vehicleId)?.categories ?? []
  const tariffs = cats.flatMap((k) => d.tariffs.filter((t) => t.category === k && t.active))
  const t = tariffs.find((x) => x.category === picked) ?? tariffs[0]
  if (!t) return null
  const name = (k: Category) => c?.categories.find((x) => x.key === k)?.name ?? k
  return (
    <section aria-label="Valor do km" className="rounded-2xl border-2 border-black/10 p-3">
      {tariffs.length > 1 && (
        <div className="mb-2 flex gap-1.5 overflow-x-auto" role="radiogroup" aria-label="Categoria">
          {tariffs.map((x) => { const I = CAT_ICON[x.category]; return <button key={x.category} role="radio" aria-checked={x.category === t.category} onClick={() => setPicked(x.category)} className={`chip shrink-0 gap-1 text-xs ${x.category === t.category ? 'chip-active' : ''}`}><I size={14} /> {name(x.category)}</button> })}
        </div>
      )}
      <Slider key={t.category} t={t} name={name(t.category)} online={d.is_online} />
    </section>
  )
}

function Slider({ t, name, online }: { t: Tariff; name: string; online: boolean }) {
  const qc = useQueryClient()
  const [draft, setDraft] = useState<number | null>(null)
  const [max] = useState(() => kmMax(t.per_km_cents)) // fixo enquanto a tela está aberta, para a régua não pular ao salvar
  const value = draft ?? t.per_km_cents
  const changed = value !== t.per_km_cents
  const save = useMutation({
    mutationFn: () => api<{ data: Driver }>(`/motorista/painel/tarifas/${t.category}/km`, { method: 'PATCH', body: { per_km_cents: value } }),
    onSuccess: (r) => { qc.setQueryData(['mdq-driver'], r); setDraft(null) },
  })
  const demand = useQuery({ queryKey: ['mdq-demand', t.category], queryFn: () => api<{ data: Demand }>(`/motorista/painel/demanda/${t.category}`), enabled: online, refetchInterval: 60_000 }).data?.data
  const set = (v: number) => { save.reset(); setDraft(v) }
  const round = 'grid size-12 shrink-0 place-items-center rounded-full border-2 border-black/10 disabled:opacity-40'
  return (
    <div>
      <div className="flex items-end justify-between gap-2">
        <p className="font-bold">Valor do km · {name}</p>
        <output className="text-2xl font-black tabular-nums" aria-live="polite">{brl(value)}</output>
      </div>
      <div className="mt-2 flex items-center gap-3">
        <button type="button" onClick={() => set(kmNudge(value, -1, max))} disabled={save.isPending || value <= KM_STEP} aria-label="Diminuir 10 centavos" className={round}><Minus size={20} /></button>
        <input type="range" min={KM_STEP} max={max} step={KM_STEP} value={value} disabled={save.isPending} onChange={(e) => set(Number(e.target.value))} aria-label={`Valor do km, ${name}`} aria-valuetext={brl(value)} className="h-12 min-w-0 flex-1 cursor-pointer touch-pan-y accent-ink" />
        <button type="button" onClick={() => set(kmNudge(value, 1, max))} disabled={save.isPending || value >= max} aria-label="Aumentar 10 centavos" className={round}><Plus size={20} /></button>
      </div>
      {online && demand?.available && (
        <p className="mt-1 text-sm text-neutral-700">Até {demand.radius_km} km de você: <b>{demand.requests}</b> {demand.requests === 1 ? 'corrida pedida' : 'corridas pedidas'} na última hora e <b>{demand.drivers}</b> {demand.drivers === 1 ? 'outro motorista disponível' : 'outros motoristas disponíveis'}.</p>
      )}
      <ErrorNote error={save.error} />
      {changed
        ? <div className="mt-2 flex gap-2">
            <button type="button" onClick={() => { save.reset(); setDraft(null) }} disabled={save.isPending} className="btn-ghost border border-black/10">Desfazer</button>
            <button type="button" onClick={() => save.mutate()} disabled={save.isPending} className="btn-primary flex-1">Usar {brl(value)} por km</button>
          </div>
        : <p className="mt-1 text-xs text-neutral-500">{save.isSuccess ? <b className="text-ok">Valor salvo. </b> : null}O passageiro vê primeiro o menor preço. <Link to="/painel/precos" className="font-bold underline">Tabela completa</Link></p>}
    </div>
  )
}

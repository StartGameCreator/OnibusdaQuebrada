import { useMemo, useState, type FormEvent } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowDown, ArrowUp, Plus, Trash2 } from 'lucide-react'
import { api, ApiError } from '@/services/api'
import { MapPicker } from '@/components/MapPicker'
import { Empty, Loading } from '@/components/States'
import type { Municipality } from '@/types/api'
import { useTab } from '@/modules/admin/useTab'

interface TerminalRow { id: number; name: string; lat: number; lng: number; source: string; validation_status: string; municipality: { name: string } | null }
interface StopRow { id: number; name: string; code: string | null; lat: number; lng: number; source: string; validation_status: string }
interface LineRow { id: number; code: string; name: string; variants: Array<{ id: number; direction: number; origin: string; destination: string }> }

type Tab = 'terminais' | 'pontos' | 'sequencia'

/** Cadastro de terminais/rodoviárias, pontos e sequência de paradas por sentido. Fonte oficial obrigatória. */
export function StopsTerminalsPage() {
  const [tab, setTab] = useTab<Tab>('terminais', ['terminais', 'pontos', 'sequencia'])
  return (
    <div className="space-y-4">
      <h1 className="text-2xl font-extrabold">Terminais e pontos</h1>
      <nav role="tablist" className="flex gap-1 rounded-xl bg-black/5 p-1 dark:bg-white/10">
        {([['terminais', 'Terminais / rodoviárias'], ['pontos', 'Pontos de ônibus'], ['sequencia', 'Sequência de paradas']] as const).map(([id, label]) => (
          <button key={id} role="tab" aria-selected={tab === id} onClick={() => setTab(id)} className={`min-h-10 flex-1 rounded-lg px-3 text-sm font-semibold ${tab === id ? 'bg-white shadow dark:bg-neutral-800' : ''}`}>{label}</button>
        ))}
      </nav>
      {tab === 'terminais' && <PlaceEditor kind="terminal" />}
      {tab === 'pontos' && <PlaceEditor kind="stop" />}
      {tab === 'sequencia' && <SequenceEditor />}
      <p className="text-xs text-neutral-500">Dados oficiais podem ser trazidos em massa pela importação GTFS. Cadastros manuais entram "aguardando validação".</p>
    </div>
  )
}

function PlaceEditor({ kind }: { kind: 'terminal' | 'stop' }) {
  const qc = useQueryClient()
  const [q, setQ] = useState('')
  const key = ['admin', kind]
  const list = useQuery({
    queryKey: [...key, q],
    queryFn: async () => kind === 'terminal'
      ? (await api<{ data: TerminalRow[] }>('/admin/terminals')).data
      : (await api<{ data: StopRow[] }>(`/admin/stops?q=${encodeURIComponent(q)}`)).data,
  })
  const municipalities = useQuery({ queryKey: ['municipalities'], queryFn: () => api<{ data: Municipality[] }>('/municipalities'), staleTime: 86_400_000 })
  const [form, setForm] = useState({ name: '', code: '', municipality_id: '', source: '', point: null as { lat: number; lng: number } | null })

  const save = useMutation({
    mutationFn: () => api(kind === 'terminal' ? '/admin/terminals' : '/admin/stops', {
      method: 'POST',
      body: { name: form.name, code: form.code || null, municipality_id: Number(form.municipality_id), source: form.source, lat: form.point?.lat, lng: form.point?.lng },
    }),
    onSuccess: () => { setForm({ ...form, name: '', code: '', point: null }); qc.invalidateQueries({ queryKey: key }) },
  })
  const validate = useMutation({
    mutationFn: (id: number) => api(kind === 'terminal' ? `/admin/terminals/${id}` : `/admin/stops/${id}`, {
      method: 'PUT',
      body: kind === 'terminal'
        ? (() => { const t = (list.data as TerminalRow[]).find((x) => x.id === id)!; return { ...t, validation_status: 'validated' } })()
        : { validation_status: 'validated' },
    }),
    onSuccess: () => qc.invalidateQueries({ queryKey: key }),
  })

  const submit = (e: FormEvent) => { e.preventDefault(); save.mutate() }
  const points = useMemo(() => (list.data ?? []).map((p) => ({ lat: Number(p.lat), lng: Number(p.lng) })), [list.data])

  return (
    <div className="grid gap-4 lg:grid-cols-[400px_1fr]">
      <form onSubmit={submit} className="surface space-y-3 p-4">
        <h2 className="font-bold">{kind === 'terminal' ? 'Novo terminal / rodoviária' : 'Novo ponto de ônibus'}</h2>
        <MapPicker value={form.point} onChange={(p) => setForm({ ...form, point: p })} points={points} />
        <p className="text-xs text-neutral-500">{form.point ? `Local: ${form.point.lat}, ${form.point.lng}` : 'Toque no mapa para marcar o local.'}</p>
        <input className="field" required placeholder="Nome" value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} />
        {kind === 'stop' && <input className="field" placeholder="Código do ponto (opcional)" value={form.code} onChange={(e) => setForm({ ...form, code: e.target.value })} />}
        <select className="field" required value={form.municipality_id} onChange={(e) => setForm({ ...form, municipality_id: e.target.value })}>
          <option value="">Município</option>
          {municipalities.data?.data.map((m) => <option key={m.id} value={m.id}>{m.name} ({m.uf})</option>)}
        </select>
        <input className="field" required placeholder="Fonte oficial (ex.: SEMOB-DF)" value={form.source} onChange={(e) => setForm({ ...form, source: e.target.value })} />
        {save.error && <p role="alert" className="text-sm text-alert">{(save.error as ApiError).message}</p>}
        <button className="btn-primary w-full" disabled={!form.point || save.isPending}><Plus size={16} /> Cadastrar</button>
      </form>

      <section className="space-y-2">
        {kind === 'stop' && <input className="field" placeholder="Buscar ponto por nome ou código" value={q} onChange={(e) => setQ(e.target.value)} />}
        {list.isLoading && <Loading />}
        {list.data?.length === 0 && <Empty title="Nenhum cadastro" />}
        <ul className="space-y-1">
          {list.data?.map((p) => (
            <li key={p.id} className="surface flex items-center justify-between gap-2 p-3 text-sm">
              <span>
                <strong>{p.name}</strong> {'code' in p && p.code ? `· ${p.code}` : ''}
                <span className="block text-xs text-neutral-500">{Number(p.lat).toFixed(5)}, {Number(p.lng).toFixed(5)} · fonte: {p.source} · {p.validation_status === 'validated' ? 'validado' : 'aguardando validação'}</span>
              </span>
              {p.validation_status !== 'validated' && <button className="btn min-h-9 bg-live px-3 text-xs text-white" onClick={() => validate.mutate(p.id)}>Validar</button>}
            </li>
          ))}
        </ul>
      </section>
    </div>
  )
}

function SequenceEditor() {
  const qc = useQueryClient()
  const lines = useQuery({ queryKey: ['admin', 'lines', 'all'], queryFn: () => api<{ data: LineRow[] }>('/admin/lines?per_page=3000') })
  const [variantId, setVariantId] = useState<number | null>(null)
  const [search, setSearch] = useState('')
  const [sequence, setSequence] = useState<StopRow[] | null>(null)

  const lineOfVariant = lines.data?.data.find((l) => l.variants.some((v) => v.id === variantId))
  const current = useQuery({
    queryKey: ['admin', 'variant-stops', variantId],
    enabled: !!lineOfVariant,
    queryFn: async () => {
      const d = await api<{ data: { variants: Array<{ id: number; stops: StopRow[] }> } }>(`/admin/lines/${lineOfVariant!.id}`)
      return d.data.variants.find((v) => v.id === variantId)?.stops ?? []
    },
  })
  const results = useQuery({ queryKey: ['admin', 'stop', search], enabled: search.length >= 2, queryFn: () => api<{ data: StopRow[] }>(`/admin/stops?q=${encodeURIComponent(search)}`) })
  const seq = sequence ?? current.data ?? []

  const save = useMutation({
    mutationFn: () => api(`/admin/variants/${variantId}/stops`, { method: 'PUT', body: { stop_ids: seq.map((s) => s.id) } }),
    onSuccess: () => { setSequence(null); qc.invalidateQueries({ queryKey: ['admin', 'variant-stops', variantId] }) },
  })
  const move = (i: number, d: -1 | 1) => {
    const next = [...seq]
    ;[next[i], next[i + d]] = [next[i + d], next[i]]
    setSequence(next)
  }

  return (
    <div className="space-y-3">
      <select className="field" value={variantId ?? ''} onChange={(e) => { setVariantId(Number(e.target.value) || null); setSequence(null) }}>
        <option value="">Escolha a linha e o sentido</option>
        {lines.data?.data.flatMap((l) => l.variants.map((v) => <option key={v.id} value={v.id}>{l.code} · {v.origin} → {v.destination}</option>))}
      </select>
      {variantId && (
        <div className="grid gap-4 lg:grid-cols-2">
          <section className="surface p-3">
            <h2 className="mb-2 font-bold">Ordem de passagem</h2>
            {seq.length === 0 && <Empty title="Sem pontos neste sentido" />}
            <ol className="space-y-1">
              {seq.map((s, i) => (
                <li key={s.id} className="flex items-center gap-2 rounded-lg bg-black/5 p-2 text-sm dark:bg-white/10">
                  <span className="w-6 text-right font-bold">{i + 1}</span><span className="flex-1 truncate">{s.name}</span>
                  <button disabled={i === 0} onClick={() => move(i, -1)} aria-label="Subir" className="btn-ghost min-h-8 px-1"><ArrowUp size={14} /></button>
                  <button disabled={i === seq.length - 1} onClick={() => move(i, 1)} aria-label="Descer" className="btn-ghost min-h-8 px-1"><ArrowDown size={14} /></button>
                  <button onClick={() => setSequence(seq.filter((x) => x.id !== s.id))} aria-label="Remover" className="btn-ghost min-h-8 px-1 text-alert"><Trash2 size={14} /></button>
                </li>
              ))}
            </ol>
            {save.error && <p role="alert" className="text-sm text-alert">{(save.error as ApiError).message}</p>}
            <button className="btn-primary mt-3 w-full" disabled={!sequence || save.isPending} onClick={() => save.mutate()}>Salvar sequência</button>
          </section>
          <section className="surface p-3">
            <h2 className="mb-2 font-bold">Adicionar ponto</h2>
            <input className="field" placeholder="Buscar ponto cadastrado" value={search} onChange={(e) => setSearch(e.target.value)} />
            <ul className="mt-2 space-y-1">
              {results.data?.data.filter((r) => !seq.some((s) => s.id === r.id)).map((r) => (
                <li key={r.id}><button className="btn-ghost w-full justify-start text-sm" onClick={() => setSequence([...seq, r])}><Plus size={14} /> {r.name} {r.code && `· ${r.code}`}</button></li>
              ))}
            </ul>
          </section>
        </div>
      )}
    </div>
  )
}

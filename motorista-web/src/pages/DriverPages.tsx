import { useEffect, useState, type FormEvent, type ReactNode } from 'react'
import { Link, useSearchParams } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Banknote, CreditCard, ExternalLink, FileUp, Pencil, Plus, QrCode, Trash2, TriangleAlert } from 'lucide-react'
import { api, apiUpload } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { CAT_ICON, STATUS_LABEL, brl, clock, day, moneyInput, parseMoney, useCatalog, useDriver } from '@/lib'
import { Box, Empty, ErrorNote, Field, LoginHint, Page, StatusPill } from '@/components/Bits'
import { CityPicker } from '@/components/CityPicker'
import { prepare } from '@/components/Upload'
import type { Category, Driver, Promo, Ride, Tariff, Vehicle } from '@/types'

function useGate(): { d: Driver | null | undefined; gate: ReactNode | null } {
  const token = useAuthStore((s) => s.token)
  const q = useDriver()
  if (!token) return { d: undefined, gate: <div className="px-4 py-10"><LoginHint text="Entre com sua conta Google." /></div> }
  if (q.isLoading) return { d: undefined, gate: <p className="py-16 text-center text-neutral-500">Carregando…</p> }
  return { d: q.data?.data ?? null, gate: null }
}
const NeedProfile = () => <Page title="Primeiro, seus dados"><Empty title="Preencha seus dados de motorista primeiro."><Link to="/painel/cadastro" className="font-bold underline">Ir para o cadastro</Link></Empty></Page>

/* ───────────────── Cadastro e veículos ───────────────── */
export function DriverProfilePage() {
  const { d, gate } = useGate()
  const qc = useQueryClient()
  const [name, setName] = useState('')
  const [phone, setPhone] = useState('')
  const [city, setCity] = useState<number | null>(null)
  useEffect(() => { if (d) { setName(d.display_name); setPhone(d.phone); setCity(d.municipality?.id ?? null) } }, [d?.id]) // eslint-disable-line react-hooks/exhaustive-deps
  const save = useMutation({ mutationFn: () => api<{ data: Driver }>('/motorista/painel', { method: 'PUT', body: { display_name: name, phone, municipality_id: city } }), onSuccess: (r) => qc.setQueryData(['mdq-driver'], r) })
  if (gate) return gate
  return (
    <Page title="Cadastro de motorista" lead="Seus dados ficam com a equipe. O passageiro vê só seu primeiro nome, sua foto do Google, seu veículo e sua nota.">
      {d && <p className="flex items-center gap-2">Situação: <StatusPill status={d.status} /></p>}
      <Box>
        <form onSubmit={(e: FormEvent) => { e.preventDefault(); save.mutate() }} className="space-y-3">
          <Field label="Nome completo (como na CNH)"><input value={name} onChange={(e) => setName(e.target.value)} required minLength={3} maxLength={80} className="field" /></Field>
          <Field label="Celular com DDD" hint="Só a equipe vê. Passageiro e motorista conversam pelo chat da corrida."><input value={phone} onChange={(e) => setPhone(e.target.value)} required inputMode="tel" maxLength={20} className="field" /></Field>
          <CityPicker value={city} current={d?.municipality ?? null} onChange={(id) => setCity(id)} required label="Cidade onde você roda" />
          <ErrorNote error={save.error} />
          <button disabled={save.isPending || !city} className="btn-dark w-full">{d ? 'Salvar dados' : 'Criar meu cadastro'}</button>
          {save.isSuccess && <p className="text-sm text-ok">Salvo.</p>}
        </form>
      </Box>
      {d && <Vehicles d={d} />}
    </Page>
  )
}

const EMPTY_V = { kind: 'car', plate: '', make: '', model: '', color: '', year: new Date().getFullYear(), seats: 4, cargo_note: '', categories: ['car'] as Category[] }
function Vehicles({ d }: { d: Driver }) {
  const c = useCatalog()
  const qc = useQueryClient()
  const [edit, setEdit] = useState<Vehicle | 'new' | null>(null)
  const [v, setV] = useState(EMPTY_V)
  useEffect(() => { if (edit && edit !== 'new') setV({ ...edit, cargo_note: edit.cargo_note ?? '' }); if (edit === 'new') setV(EMPTY_V) }, [edit])
  const save = useMutation({
    mutationFn: () => api<{ data: Driver }>(edit === 'new' ? '/motorista/painel/veiculos' : `/motorista/painel/veiculos/${(edit as Vehicle).id}`, { method: edit === 'new' ? 'POST' : 'PUT', body: { ...v, cargo_note: v.cargo_note || null } }),
    onSuccess: (r) => { qc.setQueryData(['mdq-driver'], r); setEdit(null) },
  })
  const del = useMutation({ mutationFn: (id: number) => api<{ data: Driver }>(`/motorista/painel/veiculos/${id}`, { method: 'DELETE' }), onSuccess: (r) => qc.setQueryData(['mdq-driver'], r) })
  const allowed = (c?.categories ?? []).filter((k) => k.vehicle_kinds.includes(v.kind))
  return (
    <Box>
      <div className="flex items-center justify-between"><h2 className="text-xl font-black">Veículos</h2>{!edit && <button onClick={() => setEdit('new')} className="chip gap-1"><Plus size={15} /> Adicionar</button>}</div>
      {!d.vehicles.length && !edit && <p className="mt-2 text-sm text-neutral-600">Cadastre pelo menos um veículo. Depois envie o CRLV dele em Documentos.</p>}
      <ul className="mt-3 space-y-2">
        {d.vehicles.map((x) => (
          <li key={x.id} className="flex items-center gap-3 rounded-2xl bg-mist p-3">
            <span className="rounded-lg border-2 border-ink bg-white px-2 py-0.5 font-mono font-black">{x.plate}</span>
            <div className="min-w-0 flex-1"><p className="font-semibold">{x.make} {x.model} {x.year} · {x.color}</p>
              <p className="text-xs text-neutral-600">{x.categories.map((k) => c?.categories.find((y) => y.key === k)?.name ?? k).join(', ')}</p>
              {x.review_note && <p className="text-xs text-alert">{x.review_note}</p>}</div>
            <StatusPill status={x.status} />
            <button onClick={() => setEdit(x)} aria-label="Editar veículo" className="rounded p-1.5 hover:bg-black/5"><Pencil size={16} /></button>
            <button onClick={() => { if (confirm('Remover este veículo?')) del.mutate(x.id) }} aria-label="Remover veículo" className="rounded p-1.5 hover:bg-black/5"><Trash2 size={16} /></button>
          </li>
        ))}
      </ul>
      <ErrorNote error={del.error} />
      {edit && (
        <form onSubmit={(e) => { e.preventDefault(); save.mutate() }} className="mt-4 grid gap-3 border-t pt-4 sm:grid-cols-2">
          <Field label="Tipo"><select value={v.kind} onChange={(e) => { const kind = e.target.value; setV({ ...v, kind, seats: kind === 'moto' ? 1 : v.seats, categories: (c?.categories ?? []).filter((k) => k.vehicle_kinds.includes(kind)).slice(0, 1).map((k) => k.key) }) }} className="field">
            {Object.entries(c?.vehicle_kinds ?? {}).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select></Field>
          <Field label="Placa"><input value={v.plate} onChange={(e) => setV({ ...v, plate: e.target.value.toUpperCase() })} required maxLength={8} placeholder="ABC1D23" className="field font-mono uppercase" /></Field>
          <Field label="Marca"><input value={v.make} onChange={(e) => setV({ ...v, make: e.target.value })} required maxLength={40} className="field" /></Field>
          <Field label="Modelo"><input value={v.model} onChange={(e) => setV({ ...v, model: e.target.value })} required maxLength={60} className="field" /></Field>
          <Field label="Cor"><input value={v.color} onChange={(e) => setV({ ...v, color: e.target.value })} required maxLength={30} className="field" /></Field>
          <Field label="Ano"><input type="number" value={v.year} onChange={(e) => setV({ ...v, year: Number(e.target.value) })} required min={1980} max={new Date().getFullYear() + 1} className="field" /></Field>
          {v.kind !== 'moto' && <Field label="Lugares (com o motorista fora)"><input type="number" value={v.seats} onChange={(e) => setV({ ...v, seats: Number(e.target.value) })} min={1} max={16} className="field" /></Field>}
          {['utility', 'van', 'truck'].includes(v.kind) && <Field label="Carga (fretes)" hint="Ex.: baú 3 m³, carroceria aberta"><input value={v.cargo_note} onChange={(e) => setV({ ...v, cargo_note: e.target.value })} maxLength={120} className="field" /></Field>}
          <fieldset className="sm:col-span-2"><legend className="label">Categorias que você atende com este veículo</legend>
            <div className="flex flex-wrap gap-2">{allowed.map((k) => { const I = CAT_ICON[k.key]; const on = v.categories.includes(k.key); return (
              <button type="button" key={k.key} aria-pressed={on} onClick={() => setV({ ...v, categories: on ? v.categories.filter((x) => x !== k.key) : [...v.categories, k.key] })} className={`chip gap-1.5 ${on ? 'chip-active' : ''}`}><I size={15} /> {k.name}</button>) })}</div>
            {v.categories.includes('xl') && v.seats < 6 && <p className="mt-1 text-xs text-alert">Carro grande precisa de pelo menos 6 lugares.</p>}
          </fieldset>
          <div className="sm:col-span-2"><ErrorNote error={save.error} /></div>
          <div className="flex gap-2 sm:col-span-2"><button type="button" onClick={() => setEdit(null)} className="btn-ghost border border-black/10">Cancelar</button><button disabled={save.isPending || !v.categories.length} className="btn-dark flex-1">Salvar veículo</button></div>
          {edit !== 'new' && <p className="text-xs text-neutral-500 sm:col-span-2">Trocar placa ou tipo manda o veículo de novo para conferência.</p>}
        </form>
      )}
    </Box>
  )
}

/* ───────────────── Documentos ───────────────── */
export function DriverDocsPage() {
  const { d, gate } = useGate()
  const c = useCatalog()
  const qc = useQueryClient()
  const [busy, setBusy] = useState<string | null>(null)
  const [err, setErr] = useState<string | null>(null)
  if (gate) return gate
  if (!d) return <NeedProfile />
  const send = async (kind: string, file: File | undefined, vehicleId?: number, validUntil?: string) => {
    if (!file) return
    setBusy(`${kind}${vehicleId ?? ''}`); setErr(null)
    try {
      const f = new FormData(); f.append('kind', kind); f.append('file', await prepare(file))
      if (vehicleId) f.append('vehicle_id', String(vehicleId)); if (validUntil) f.append('valid_until', validUntil)
      const r = await apiUpload<{ data: Driver }>('/motorista/painel/documentos', f); qc.setQueryData(['mdq-driver'], r)
    } catch (e) { setErr((e as Error).message) } finally { setBusy(null) }
  }
  const row = (kind: string, label: string, vehicle?: Vehicle) => {
    const doc = d.docs.find((x) => x.kind === kind && (vehicle ? x.vehicle_id === vehicle.id : !x.vehicle_id))
    const key = `${kind}${vehicle?.id ?? ''}`
    return (
      <li key={key} className="flex flex-wrap items-center gap-3 rounded-2xl bg-mist p-3">
        <div className="min-w-0 flex-1"><p className="font-semibold">{label}{vehicle && ` — ${vehicle.plate}`}</p>
          {doc ? <p className="text-xs text-neutral-600">Enviado em {day(doc.sent_at)} · <StatusPill status={doc.status} />{doc.note && <span className="ml-1 text-alert">{doc.note}</span>}</p> : <p className="text-xs text-neutral-500">Ainda não enviado</p>}</div>
        <label className={`chip cursor-pointer gap-1.5 ${busy === key ? 'opacity-50' : ''}`}><FileUp size={15} /> {doc ? 'Enviar de novo' : 'Enviar'}
          <input type="file" accept={kind === 'selfie' ? 'image/*' : 'image/*,application/pdf'} capture={kind === 'selfie' ? 'user' : undefined} className="sr-only" disabled={!!busy} onChange={(e) => void send(kind, e.target.files?.[0], vehicle?.id)} /></label>
      </li>
    )
  }
  return (
    <Page title="Documentos" lead="Fotos nítidas, sem reflexo. Só a equipe vê, num arquivo privado; antecedentes e selfie são apagados depois da aprovação.">
      <Box><ul className="space-y-2">
        {row('cnh', c?.docs.cnh ?? 'CNH com EAR')}
        {row('criminal', c?.docs.criminal ?? 'Antecedentes criminais')}
        {row('selfie', c?.docs.selfie ?? 'Selfie com a CNH')}
        {d.vehicles.map((v) => row('crlv', c?.docs.crlv ?? 'CRLV', v))}
      </ul>
        {!d.vehicles.length && <p className="mt-3 text-sm text-neutral-600">Cadastre um veículo para enviar o CRLV. <Link to="/painel/cadastro" className="font-bold underline">Cadastrar veículo</Link></p>}
        {err && <p role="alert" className="mt-3 text-sm text-alert">{err}</p>}
      </Box>
      <Box><p className="text-sm"><b>CNH com EAR:</b> a observação "Exerce Atividade Remunerada" precisa estar na CNH. <b>Antecedentes:</b> certidão da Polícia Federal ou da Polícia Civil do seu estado, emitida nos últimos 90 dias.</p></Box>
    </Page>
  )
}

/* ───────────────── Tabela de preços ───────────────── */
export function DriverTariffsPage() {
  const { d, gate } = useGate()
  const c = useCatalog()
  if (gate) return gate
  if (!d) return <NeedProfile />
  const cats = Array.from(new Set(d.vehicles.flatMap((v) => v.categories)))
  return (
    <Page title="Minha tabela de preços" lead="Você decide quanto cobra. O passageiro vê o preço de cada motorista antes de escolher. Valores em reais.">
      {!cats.length && <Empty title="Cadastre um veículo e escolha as categorias primeiro."><Link to="/painel/cadastro" className="font-bold underline">Cadastrar veículo</Link></Empty>}
      {cats.map((k) => <TariffBox key={k} cat={k} name={c?.categories.find((x) => x.key === k)?.name ?? k} current={d.tariffs.find((t) => t.category === k)} />)}
    </Page>
  )
}

function TariffBox({ cat, name, current }: { cat: Category; name: string; current?: Tariff }) {
  const qc = useQueryClient()
  const [f, setF] = useState({ base: moneyInput(current?.base_cents), km: moneyInput(current?.per_km_cents), min: moneyInput(current?.per_min_cents), minimum: moneyInput(current?.min_cents), helper: moneyInput(current?.helper_cents), active: current?.active ?? true })
  const body = () => ({ base_cents: parseMoney(f.base) ?? 0, per_km_cents: parseMoney(f.km) ?? 0, per_min_cents: parseMoney(f.min) ?? 0, min_cents: parseMoney(f.minimum) ?? 0, helper_cents: cat === 'freight' ? parseMoney(f.helper) ?? 0 : null, active: f.active })
  const save = useMutation({ mutationFn: () => api<{ data: Driver }>(`/motorista/painel/tarifas/${cat}`, { method: 'PUT', body: body() }), onSuccess: (r) => qc.setQueryData(['mdq-driver'], r) })
  const sim = useQuery({ queryKey: ['mdq-sim', cat, f.base, f.km, f.min, f.minimum], queryFn: () => api<{ data: { km: number; min: number; cents: number }[] }>('/motorista/painel/tarifas/simular', { method: 'POST', body: body() }), enabled: !!f.minimum })
  const I = CAT_ICON[cat]
  const inp = (k: keyof typeof f, label: string, hint?: string) => <Field label={label} hint={hint}><span className="relative block"><span className="absolute left-3 top-1/2 -translate-y-1/2 text-neutral-500">R$</span><input value={f[k] as string} onChange={(e) => setF({ ...f, [k]: e.target.value })} inputMode="decimal" className="field pl-10" /></span></Field>
  return (
    <Box>
      <div className="flex items-center justify-between"><h2 className="flex items-center gap-2 text-xl font-black"><I size={22} /> {name}</h2>
        <label className="flex items-center gap-2 text-sm font-semibold"><input type="checkbox" checked={f.active} onChange={(e) => setF({ ...f, active: e.target.checked })} className="size-5 accent-ink" /> Atendo</label></div>
      <form onSubmit={(e) => { e.preventDefault(); save.mutate() }} className="mt-3 grid gap-3 sm:grid-cols-2">
        {inp('base', 'Bandeirada', 'Valor fixo de toda corrida')}
        {inp('km', 'Por km')}
        {inp('min', 'Por minuto', 'Pode deixar 0')}
        {inp('minimum', 'Corrida mínima')}
        {cat === 'freight' && inp('helper', 'Por ajudante')}
        <div className="sm:col-span-2"><ErrorNote error={save.error} /></div>
        <button disabled={save.isPending} className="btn-dark sm:col-span-2">Salvar tabela de {name.toLowerCase()}</button>
        {save.isSuccess && <p className="text-sm text-ok sm:col-span-2">Tabela salva.</p>}
      </form>
      {sim.data && <div className="mt-3 rounded-2xl bg-mist p-3 text-sm"><p className="mb-1 font-bold">Simulação com sua tabela</p><div className="grid grid-cols-2 gap-1 sm:grid-cols-4">{sim.data.data.map((s) => <p key={s.km}>{s.km} km / {s.min} min: <b>{brl(s.cents)}</b></p>)}</div></div>}
    </Box>
  )
}

/* ───────────────── Pagamentos (Pix e Mercado Pago) ───────────────── */
export function DriverPaymentsPage() {
  const { d, gate } = useGate()
  const qc = useQueryClient()
  const [params] = useSearchParams()
  const [f, setF] = useState({ cash: true, pix: false, card: false, key: '', type: 'cpf', name: '' })
  useEffect(() => { if (d) setF((x) => ({ ...x, cash: d.accepts_cash, pix: d.accepts_pix, card: d.accepts_card, type: d.pix_key_type ?? 'cpf', name: d.pix_name ?? '' })) }, [d?.id]) // eslint-disable-line react-hooks/exhaustive-deps
  const save = useMutation({ mutationFn: () => api<{ data: Driver }>('/motorista/painel/pagamentos', { method: 'PUT', body: { accepts_cash: f.cash, accepts_pix: f.pix, accepts_card: f.card, pix_key: f.key || null, pix_key_type: f.key ? f.type : null, pix_name: f.name || null } }),
    onSuccess: (r) => { qc.setQueryData(['mdq-driver'], r); setF((x) => ({ ...x, key: '' })) } })
  const mp = useQuery({ queryKey: ['mdq-mp'], queryFn: () => api<{ data: { configured: boolean; status: string; connected_at: string | null; checkout_enabled: boolean } }>('/motorista/painel/mercadopago'), enabled: !!d })
  const connect = useMutation({ mutationFn: () => api<{ data: { url: string } }>('/motorista/painel/mercadopago/conectar', { method: 'POST' }), onSuccess: (r) => { window.location.href = r.data.url } })
  const disconnect = useMutation({ mutationFn: () => api('/motorista/painel/mercadopago', { method: 'DELETE' }), onSuccess: () => void mp.refetch() })
  if (gate) return gate
  if (!d) return <NeedProfile />
  const m = mp.data?.data
  const flag = params.get('mp')
  const opt = (k: 'cash' | 'pix' | 'card', I: typeof Banknote, label: string) => <label className={`flex min-h-12 cursor-pointer items-center gap-3 rounded-2xl border-2 px-3 ${f[k] ? 'border-ink bg-brand/20' : 'border-black/10'}`}><input type="checkbox" checked={f[k]} onChange={(e) => setF({ ...f, [k]: e.target.checked })} className="size-5 accent-ink" /><I size={18} /> {label}</label>
  return (
    <Page title="Pagamentos" lead="Nesta fase o passageiro paga direto a você. A Daquebrada não fica com nenhuma parte.">
      <Box>
        <h2 className="text-xl font-black">Como você recebe</h2>
        <form onSubmit={(e) => { e.preventDefault(); save.mutate() }} className="mt-3 space-y-3">
          <div className="grid gap-2 sm:grid-cols-3">{opt('cash', Banknote, 'Dinheiro')}{opt('pix', QrCode, 'Pix')}{opt('card', CreditCard, 'Minha maquininha')}</div>
          {f.pix && <div className="grid gap-3 rounded-2xl bg-mist p-3 sm:grid-cols-2">
            <Field label="Tipo da chave"><select value={f.type} onChange={(e) => setF({ ...f, type: e.target.value })} className="field"><option value="cpf">CPF</option><option value="cnpj">CNPJ</option><option value="phone">Celular</option><option value="email">E-mail</option><option value="random">Chave aleatória</option></select></Field>
            <Field label={d.pix_key_masked ? `Chave atual: ${d.pix_key_masked}` : 'Chave Pix'} hint="Aparece para o passageiro só quando a viagem começa."><input value={f.key} onChange={(e) => setF({ ...f, key: e.target.value })} maxLength={120} placeholder={d.pix_key_masked ? 'Deixe vazio para manter' : ''} className="field" /></Field>
            <Field label="Nome que aparece no Pix" className="sm:col-span-2"><input value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} maxLength={80} className="field" /></Field>
          </div>}
          <ErrorNote error={save.error} />
          <button disabled={save.isPending} className="btn-dark w-full">Salvar formas de pagamento</button>
          {save.isSuccess && <p className="text-sm text-ok">Salvo.</p>}
        </form>
      </Box>
      <Box>
        <h2 className="text-xl font-black">Mercado Pago (em preparação)</h2>
        <p className="mt-1 text-sm text-neutral-700">Ligue sua conta Mercado Pago para, numa próxima fase, receber pagamentos pelo app direto na sua conta. Por enquanto, nada é cobrado pelo app.</p>
        {flag === 'ok' && <p className="mt-2 rounded-xl bg-[#e6f4ea] p-2 text-sm text-ok">Conta Mercado Pago ligada.</p>}
        {flag === 'erro' && <p className="mt-2 rounded-xl bg-red-50 p-2 text-sm text-red-800">Não deu para ligar a conta. Tente de novo.</p>}
        {flag === 'cancelado' && <p className="mt-2 rounded-xl bg-amber-50 p-2 text-sm">Ligação cancelada.</p>}
        {m && !m.configured && <p className="mt-3 flex items-center gap-2 rounded-xl bg-amber-50 p-3 text-sm"><TriangleAlert size={16} /> A equipe ainda não ativou a ligação com o Mercado Pago.</p>}
        {m?.configured && (m.status === 'connected'
          ? <div className="mt-3 flex flex-wrap items-center gap-3"><span className="rounded-full bg-[#e6f4ea] px-3 py-1 text-sm font-bold text-ok">Ligada desde {day(m.connected_at)}</span><button onClick={() => disconnect.mutate()} className="chip">Desligar</button></div>
          : <button onClick={() => connect.mutate()} disabled={connect.isPending} className="btn-dark mt-3"><ExternalLink size={16} /> Ligar minha conta Mercado Pago</button>)}
        <ErrorNote error={connect.error} />
      </Box>
    </Page>
  )
}

/* ───────────────── Corridas e ganhos ───────────────── */
export function DriverRidesPage() {
  const { d, gate } = useGate()
  const q = useQuery({ queryKey: ['mdq-drv-rides'], queryFn: () => api<{ data: Ride[] }>('/motorista/painel/corridas'), enabled: !!d })
  if (gate) return gate
  if (!d) return <NeedProfile />
  return (
    <Page title="Corridas feitas">
      {q.data && !q.data.data.length && <Empty title="Nenhuma corrida ainda." />}
      <div className="space-y-2">{q.data?.data.map((r) => (
        <div key={r.id} className="flex items-center gap-3 rounded-2xl bg-white p-3 shadow-[var(--shadow-fluent)]">
          <div className="min-w-0 flex-1"><p className="text-xs text-neutral-500">{day(r.times.created)} {clock(r.times.created)} · {r.category_label} · {r.code}</p><p className="truncate text-sm">{r.origin.address} → {r.dest.address}</p><p className="text-xs text-neutral-500">{STATUS_LABEL[r.status]} · {r.payment_label}</p></div>
          <b className="tabular-nums">{r.status === 'completed' ? brl(r.final_cents ?? 0) : ''}</b>
        </div>
      ))}</div>
    </Page>
  )
}

export function DriverEarningsPage() {
  const { d, gate } = useGate()
  const c = useCatalog()
  const [days, setDays] = useState(7)
  const q = useQuery({ queryKey: ['mdq-earn', days], queryFn: () => api<{ data: { total_cents: number; rides: number; by_method: Record<string, number>; by_day: { day: string; cents: number; rides: number }[] } }>(`/motorista/painel/ganhos?days=${days}`), enabled: !!d })
  if (gate) return gate
  if (!d) return <NeedProfile />
  const e = q.data?.data
  const max = Math.max(1, ...(e?.by_day.map((x) => x.cents) ?? [1]))
  return (
    <Page title="Ganhos" lead="Soma do que você recebeu direto dos passageiros nas corridas concluídas.">
      <div className="flex gap-2">{[1, 7, 30].map((n) => <button key={n} onClick={() => setDays(n)} className={`chip ${days === n ? 'chip-active' : ''}`}>{n === 1 ? 'Hoje' : `${n} dias`}</button>)}</div>
      {e && <>
        <div className="grid grid-cols-2 gap-3"><Box><p className="text-sm text-neutral-500">Total</p><p className="text-3xl font-black">{brl(e.total_cents)}</p></Box><Box><p className="text-sm text-neutral-500">Corridas</p><p className="text-3xl font-black">{e.rides}</p></Box></div>
        <Box><p className="mb-2 font-bold">Por forma de pagamento</p>{(Object.entries(e.by_method) as [string, number][]).map(([k, v]) => <p key={k} className="flex justify-between text-sm"><span>{c?.payments[k as 'cash'] ?? k}</span><b>{brl(v)}</b></p>)}{!Object.keys(e.by_method).length && <p className="text-sm text-neutral-500">Sem corridas no período.</p>}</Box>
        {e.by_day.length > 1 && <Box><p className="mb-3 font-bold">Por dia</p><ul className="space-y-1.5">{e.by_day.map((x) => (
          <li key={x.day} className="flex items-center gap-2 text-sm"><span className="w-14 shrink-0 tabular-nums text-neutral-500">{x.day.slice(8, 10)}/{x.day.slice(5, 7)}</span><span className="h-5 rounded bg-ink" style={{ width: `${(x.cents / max) * 70}%` }} aria-hidden /><b className="ml-auto tabular-nums">{brl(x.cents)}</b></li>
        ))}</ul></Box>}
      </>}
    </Page>
  )
}

/* ───────────────── Promoções com lojistas ───────────────── */
export function DriverPromosPage() {
  const { d, gate } = useGate()
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['mdq-drv-promos'], queryFn: () => api<{ data: Promo[] }>('/motorista/painel/promocoes'), enabled: !!d && d.status === 'approved' })
  const join = useMutation({ mutationFn: ({ id, on }: { id: number; on: boolean }) => api(`/motorista/painel/promocoes/${id}`, { method: 'POST', body: { join: on } }), onSuccess: () => void qc.invalidateQueries({ queryKey: ['mdq-drv-promos'] }) })
  if (gate) return gate
  if (!d) return <NeedProfile />
  if (d.status !== 'approved') return <Page title="Promoções com lojistas"><Empty title="Disponível depois que seu cadastro for aprovado." /></Page>
  return (
    <Page title="Promoções com lojistas" lead="Cupons de loja são liberados para seus passageiros sem custo para você. Descontos na corrida só valem se você aderir — e saem do seu preço.">
      <ErrorNote error={join.error} />
      {q.data && !q.data.data.length && <Empty title="Nenhuma promoção ativa na sua região agora." />}
      <div className="grid gap-3 sm:grid-cols-2">{q.data?.data.map((p) => (
        <div key={p.id} className="rounded-3xl bg-white p-4 shadow-[var(--shadow-fluent)]">
          <p className="text-xs font-bold uppercase tracking-widest text-neutral-500">{p.merchant_name}</p><p className="font-black">{p.title}</p>
          <p className="text-sm">{p.kind === 'store_coupon' ? p.benefit : p.discount_percent ? `${p.discount_percent}% de desconto${p.max_discount_cents ? ` (até ${brl(p.max_discount_cents)})` : ''}` : p.discount_cents ? `${brl(p.discount_cents)} de desconto` : ''}</p>
          {p.kind === 'ride_discount'
            ? <button onClick={() => join.mutate({ id: p.id, on: !p.joined })} className={`mt-3 w-full ${p.joined ? 'btn-ghost border border-black/10' : 'btn-dark'}`}>{p.joined ? 'Sair da promoção' : 'Aderir (eu banco o desconto)'}</button>
            : <p className="mt-2 text-xs text-ok">Cupom da loja — automático para seus passageiros.</p>}
        </div>
      ))}</div>
    </Page>
  )
}

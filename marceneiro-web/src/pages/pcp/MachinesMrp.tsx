import { Fragment, useState } from 'react'
import { Link } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { AlertTriangle, Plus, ShoppingCart, Wrench } from 'lucide-react'
import { api } from '@/services/api'
import { brl, can, moneyInput, parseMoney } from '@/lib'
import { Box, Empty, ErrorNote, Field } from '@/components/Bits'
import { usePanel } from '@/pages/PanelPages'
import { day, mins, Side, when } from './common'

type Machine = { id: number; kind: string; type: string; type_label: string; name: string; manufacturer: string | null; model: string | null; serial: string | null; capacity_note: string | null
  restrictions: string | null; power_kw: number | null; daily_minutes: number; status: string; preventive_every_hours: number | null; integration_note: string | null; hours_since_preventive: number
  hours_30d: number; preventive_due: boolean; next_maintenance: { id: number; kind: string; due_on: string | null; description: string } | null; energy_kwh_30d: number | null; hourly_cost_cents?: number | null }
type Maint = { id: number; work_center_id: number; machine?: string | null; kind: string; status: string; due_on: string | null; done_at: string | null; description: string; downtime_minutes: number | null; cost_cents?: number | null }

const MST: Record<string, [string, string]> = { active: ['Ativa', 'border-ok text-ok'], maintenance: ['Em manutenção', 'border-alert text-alert'], inactive: ['Desativada', 'opacity-60'] }

/** Máquinas e manutenção (ADR-077, seção 22). */
export function PanelMachines() {
  const { id, perms } = usePanel()
  const qc = useQueryClient()
  const r = useQuery({ queryKey: ['mc-machines', id], queryFn: () => api<{ data: Machine[]; meta: { types: Record<string, string>; can_cost: boolean } }>(`/marceneiro/painel/${id}/maquinas`) })
  const mt = useQuery({ queryKey: ['mc-maint', id], queryFn: () => api<{ data: Maint[] }>(`/marceneiro/painel/${id}/manutencoes?status=scheduled`) })
  const [edit, setEdit] = useState<Machine | 'new' | null>(null)
  const [hist, setHist] = useState<Machine | null>(null)
  const [maint, setMaint] = useState<Machine | null>(null)
  const manage = can(perms, 'machines.manage')
  const refresh = () => { void qc.invalidateQueries({ queryKey: ['mc-machines', id] }); void qc.invalidateQueries({ queryKey: ['mc-maint', id] }) }
  const finish = useMutation({ mutationFn: (v: { id: number; cancel?: boolean; cost?: string; downtime?: string }) => api(`/marceneiro/painel/${id}/manutencoes/${v.id}/concluir`, { method: 'POST',
    body: { cancel: !!v.cancel, cost_cents: v.cost ? parseMoney(v.cost) : null, downtime_minutes: v.downtime ? Number(v.downtime) : null } }), onSuccess: refresh })
  if (!can(perms, 'production.view')) return <Empty title="Seu acesso não inclui a produção." />
  const list = r.data?.data ?? []
  return (
    <>
      <div className="flex flex-wrap items-center gap-2"><h2 className="text-xl font-black">Máquinas e manutenção</h2>
        {manage && <button type="button" onClick={() => setEdit('new')} className="btn-primary ml-auto min-h-10 text-sm"><Plus size={16} /> Máquina ou estação</button>}</div>
      <p className="text-sm muted">O uso vem das etapas apontadas no PCP. O sistema não envia comandos às máquinas; o campo de integração só registra o formato previsto para o futuro.</p>
      <ErrorNote error={r.error ?? finish.error} />
      {!!mt.data?.data.length && <Box><h3 className="font-black">Manutenções agendadas</h3><ul className="mt-2 divide-y divide-black/5 text-sm dark:divide-white/10">{mt.data.data.map((m) => <li key={m.id} className="flex flex-wrap items-center gap-2 py-2">
        <b>{m.machine}</b><span className={`chip ${m.kind === 'corrective' ? 'border-alert text-alert' : ''}`}>{m.kind === 'corrective' ? 'Corretiva' : 'Preventiva'}</span><span className="min-w-0 flex-1">{m.description}</span>
        <span className="muted">{m.due_on ? day(m.due_on) : ''}</span>
        {manage && <><button type="button" onClick={() => { const cost = r.data?.meta.can_cost ? window.prompt('Custo da manutenção (R$), se houver:') ?? '' : ''; const dt = window.prompt('Tempo parada (min), se houver:') ?? ''; finish.mutate({ id: m.id, cost, downtime: dt.replace(/\D/g, '') }) }} className="btn-primary min-h-9 text-sm">Concluir</button>
          <button type="button" onClick={() => finish.mutate({ id: m.id, cancel: true })} className="text-xs underline">cancelar</button></>}</li>)}</ul></Box>}
      {r.data && !list.length && <Empty title="Nenhuma máquina cadastrada.">Cadastre seccionadora, coladeira, furadeira, bancadas… com capacidade por dia para a programação da produção.</Empty>}
      <div className="grid gap-3 md:grid-cols-2">{list.map((m) => <Box key={m.id}>
        <div className="flex flex-wrap items-center gap-2"><h3 className="font-black">{m.name}</h3><span className={`chip ${MST[m.status][1]}`}>{MST[m.status][0]}</span>
          {m.preventive_due && <span className="chip border-amber-500 text-amber-700 dark:text-amber-300"><Wrench size={14} /> Preventiva vencida</span>}</div>
        <p className="text-sm muted">{m.type_label}{m.manufacturer ? ` · ${m.manufacturer}` : ''}{m.model ? ` ${m.model}` : ''}{m.serial ? ` · nº ${m.serial}` : ''}</p>
        <dl className="mt-2 grid grid-cols-2 gap-x-3 text-sm"><dt className="muted">Capacidade</dt><dd>{mins(m.daily_minutes)}/dia</dd>
          {m.hourly_cost_cents !== undefined && <><dt className="muted">Custo/hora</dt><dd>{m.hourly_cost_cents != null ? brl(m.hourly_cost_cents) : 'não informado'}</dd></>}
          <dt className="muted">Uso em 30 dias</dt><dd>{m.hours_30d.toLocaleString('pt-BR')} h{m.energy_kwh_30d != null ? ` · ~${m.energy_kwh_30d.toLocaleString('pt-BR')} kWh` : ''}</dd>
          {m.preventive_every_hours && <><dt className="muted">Desde a preventiva</dt><dd>{m.hours_since_preventive.toLocaleString('pt-BR')} de {m.preventive_every_hours} h</dd></>}</dl>
        {m.restrictions && <p className="mt-1 text-xs"><b>Restrições:</b> {m.restrictions}</p>}
        <div className="mt-3 flex flex-wrap gap-2"><button type="button" onClick={() => setHist(m)} className="btn-ghost min-h-9 text-sm">Histórico</button>
          {manage && <><button type="button" onClick={() => setMaint(m)} className="btn-ghost min-h-9 text-sm"><Wrench size={16} /> Manutenção</button><button type="button" onClick={() => setEdit(m)} className="btn-ghost min-h-9 text-sm">Editar</button></>}</div>
      </Box>)}</div>
      {edit && <MachineSide m={edit === 'new' ? null : edit} types={r.data?.meta.types ?? {}} canCost={!!r.data?.meta.can_cost} onClose={() => setEdit(null)} onSaved={() => { setEdit(null); refresh() }} />}
      {hist && <HistorySide m={hist} onClose={() => setHist(null)} />}
      {maint && <MaintSide m={maint} onClose={() => setMaint(null)} onSaved={() => { setMaint(null); refresh() }} />}
    </>
  )
}

function MachineSide({ m, types, canCost, onClose, onSaved }: { m: Machine | null; types: Record<string, string>; canCost: boolean; onClose: () => void; onSaved: () => void }) {
  const { id } = usePanel()
  const [f, setF] = useState({ kind: m?.kind ?? 'machine', type: m?.type ?? 'beam_saw', name: m?.name ?? '', manufacturer: m?.manufacturer ?? '', model: m?.model ?? '', serial: m?.serial ?? '',
    capacity_note: m?.capacity_note ?? '', restrictions: m?.restrictions ?? '', cost: moneyInput(m?.hourly_cost_cents ?? null), power: m?.power_kw?.toString().replace('.', ',') ?? '',
    daily: String(m?.daily_minutes ?? 480), status: m?.status ?? 'active', prev: m?.preventive_every_hours?.toString() ?? '', integration: m?.integration_note ?? '' })
  const save = useMutation({ mutationFn: () => api(`/marceneiro/painel/${id}/maquinas${m ? `/${m.id}` : ''}`, { method: m ? 'PUT' : 'POST', body: {
    kind: f.kind, type: f.type, name: f.name, manufacturer: f.manufacturer || null, model: f.model || null, serial: f.serial || null, capacity_note: f.capacity_note || null, restrictions: f.restrictions || null,
    ...(canCost ? { hourly_cost_cents: f.cost ? parseMoney(f.cost) : null } : {}), power_kw: f.power ? Number(f.power.replace(',', '.')) : null, daily_minutes: Number(f.daily) || 480, status: f.status,
    preventive_every_hours: f.prev ? Number(f.prev) : null, integration_note: f.integration || null } }), onSuccess: onSaved })
  const t = (k: keyof typeof f) => ({ value: f[k], onChange: (e: { target: { value: string } }) => setF({ ...f, [k]: e.target.value }) })
  return (
    <Side title={m ? m.name : 'Nova máquina ou estação'} onClose={onClose}>
      <form onSubmit={(e) => { e.preventDefault(); save.mutate() }} className="space-y-3">
        <div className="grid gap-2 sm:grid-cols-2">
          <Field label="Tipo"><select {...t('type')} className="field">{Object.entries(types).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select></Field>
          <Field label="É"><select {...t('kind')} className="field"><option value="machine">Máquina</option><option value="station">Estação de trabalho</option></select></Field>
        </div>
        <Field label="Nome"><input required maxLength={80} {...t('name')} placeholder="Ex.: Seccionadora 1" className="field" /></Field>
        <div className="grid gap-2 sm:grid-cols-3"><Field label="Fabricante"><input maxLength={60} {...t('manufacturer')} className="field" /></Field><Field label="Modelo"><input maxLength={60} {...t('model')} className="field" /></Field>
          <Field label="Nº de série"><input maxLength={60} {...t('serial')} className="field" /></Field></div>
        <div className="grid gap-2 sm:grid-cols-3"><Field label="Capacidade (min/dia)"><input inputMode="numeric" {...t('daily')} className="field" /></Field>
          {canCost && <Field label="Custo por hora (R$)"><input inputMode="decimal" {...t('cost')} className="field" /></Field>}<Field label="Potência (kW)"><input inputMode="decimal" {...t('power')} className="field" /></Field></div>
        <Field label="Capacidade operacional" hint="Ex.: corta até 3.200 mm, 2 chapas empilhadas"><input maxLength={200} {...t('capacity_note')} className="field" /></Field>
        <Field label="Restrições técnicas"><textarea rows={2} maxLength={500} {...t('restrictions')} className="field" /></Field>
        <div className="grid gap-2 sm:grid-cols-2"><Field label="Preventiva a cada (horas de uso)"><input inputMode="numeric" {...t('prev')} className="field" /></Field>
          <Field label="Situação"><select {...t('status')} className="field">{Object.entries(MST).map(([k, [l]]) => <option key={k} value={k}>{l}</option>)}</select></Field></div>
        <Field label="Integração futura" hint="Formato/protocolo oficial previsto. Nenhum comando é enviado à máquina."><input maxLength={300} {...t('integration')} className="field" /></Field>
        <button disabled={save.isPending} className="btn-primary w-full">Salvar</button><ErrorNote error={save.error} />
      </form>
    </Side>
  )
}

function HistorySide({ m, onClose }: { m: Machine; onClose: () => void }) {
  const { id } = usePanel()
  const r = useQuery({ queryKey: ['mc-machine-h', id, m.id], queryFn: () => api<{ data: { usage: { id: number; name: string; order: string | null; status: string; minutes: number; started_at: string | null }[]; maintenance: Maint[] } }>(`/marceneiro/painel/${id}/maquinas/${m.id}/historico`) })
  return (
    <Side title={`Histórico — ${m.name}`} onClose={onClose}>
      <ErrorNote error={r.error} />
      <h4 className="font-black">Manutenções</h4>
      <ul className="mb-4 text-sm">{r.data?.data.maintenance.map((x) => <li key={x.id} className="border-b border-black/5 py-1 dark:border-white/10">{x.kind === 'corrective' ? 'Corretiva' : 'Preventiva'} · {x.status === 'done' ? `feita ${when(x.done_at)}` : x.status === 'cancelled' ? 'cancelada' : `agendada ${day(x.due_on)}`} · {x.description}{x.downtime_minutes ? ` · parada ${mins(x.downtime_minutes)}` : ''}{x.cost_cents ? ` · ${brl(x.cost_cents)}` : ''}</li>)}
        {r.data && !r.data.data.maintenance.length && <li className="muted">Nenhuma.</li>}</ul>
      <h4 className="font-black">Uso</h4>
      <ul className="text-sm">{r.data?.data.usage.map((u) => <li key={u.id} className="border-b border-black/5 py-1 dark:border-white/10">{when(u.started_at)} · {u.order} · {u.name} · {mins(u.minutes)}{u.status !== 'done' ? ' (em andamento)' : ''}</li>)}
        {r.data && !r.data.data.usage.length && <li className="muted">Nenhuma etapa apontada nesta máquina.</li>}</ul>
    </Side>
  )
}

function MaintSide({ m, onClose, onSaved }: { m: Machine; onClose: () => void; onSaved: () => void }) {
  const { id } = usePanel()
  const [f, setF] = useState({ kind: 'preventive', due_on: '', description: '', stop: true })
  const save = useMutation({ mutationFn: () => api(`/marceneiro/painel/${id}/manutencoes`, { method: 'POST', body: { work_center_id: m.id, kind: f.kind, due_on: f.due_on || null, description: f.description, stop_machine: f.kind === 'corrective' && f.stop } }), onSuccess: onSaved })
  return (
    <Side title={`Manutenção — ${m.name}`} onClose={onClose}>
      <form onSubmit={(e) => { e.preventDefault(); save.mutate() }} className="space-y-3">
        <div className="flex gap-1">{[['preventive', 'Preventiva'], ['corrective', 'Corretiva']].map(([k, l]) => <button key={k} type="button" onClick={() => setF({ ...f, kind: k })} className={`chip ${f.kind === k ? 'chip-active' : ''}`}>{l}</button>)}</div>
        <Field label={f.kind === 'preventive' ? 'Agendar para' : 'Data'}><input type="date" value={f.due_on} onChange={(e) => setF({ ...f, due_on: e.target.value })} className="field" /></Field>
        <Field label="O que fazer / o que aconteceu"><textarea required minLength={3} maxLength={500} rows={3} value={f.description} onChange={(e) => setF({ ...f, description: e.target.value })} className="field" /></Field>
        {f.kind === 'corrective' && <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={f.stop} onChange={(e) => setF({ ...f, stop: e.target.checked })} /> Máquina parada (o PCP não deixa iniciar etapas nela até concluir)</label>}
        <button disabled={save.isPending} className="btn-primary w-full">Registrar</button><ErrorNote error={save.error} />
      </form>
    </Side>
  )
}

type MrpDemand = { ref: string; order?: string; project_id?: number; project?: string; firm?: boolean; date: string; qty: number; from_reserved: number; from_stock: number; from_orders: number; missing: number
  available_on: string | null; delay_days: number | null; buy_by: string | null }
type MrpItem = { item_type: string; item_id: number; name: string; unit: string; tracked: boolean; vendor_id: number | null; vendor: string | null; last_cost_cents: number | null; pending_approval: number
  receipts: { ref: string; date: string; qty: number }[]; offcuts: number | null; gross: number; on_hand: number; reserved: number; free: number; on_order: number; net: number; order_by: string | null
  late_order: boolean; lead_days: number | null; demands: MrpDemand[]; delayed: MrpDemand[] }
type MrpView = { today: string; items: MrpItem[]; warnings: string[]; alerts: { short_items: number; buy_now: number; delayed_orders: string[]; without_lead_time: number } }

/** MRP (ADR-077, seção 21). */
export function PanelMrp() {
  const { id, perms } = usePanel()
  const qc = useQueryClient()
  const r = useQuery({ queryKey: ['mc-mrp', id], queryFn: () => api<{ data: MrpView; meta: { can_purchase: boolean; can_reserve: boolean } }>(`/marceneiro/painel/${id}/mrp`) })
  const vendors = useQuery({ queryKey: ['mc-vendors', id], enabled: !!r.data?.meta.can_purchase, retry: false, queryFn: () => api<{ data: { id: number; name: string }[] }>(`/marceneiro/painel/${id}/compras/fornecedores`) })
  const [pick, setPick] = useState<Record<string, { on: boolean; vendor: string; qty: string }>>({})
  const [open, setOpen] = useState<string | null>(null)
  const buy = useMutation({ mutationFn: (rows: unknown[]) => api<{ data: { orders: number[] } }>(`/marceneiro/painel/${id}/mrp/compras`, { method: 'POST', body: { rows } }), onSuccess: () => { setPick({}); void qc.invalidateQueries({ queryKey: ['mc-mrp', id] }) } })
  const reserve = useMutation({ mutationFn: (b: { project_id: number; material_id: number; quantity: number }) => api(`/marceneiro/painel/${id}/mrp/reservas`, { method: 'POST', body: b }), onSuccess: () => { void qc.invalidateQueries({ queryKey: ['mc-mrp', id] }) } })
  if (!can(perms, 'production.view')) return <Empty title="Seu acesso não inclui a produção." />
  const d = r.data?.data
  const k = (i: MrpItem) => `${i.item_type}:${i.item_id}`
  const val = (i: MrpItem) => pick[k(i)] ?? { on: i.net > 0 && !!i.vendor_id, vendor: i.vendor_id ? String(i.vendor_id) : '', qty: String(i.net) }
  const chosen = (d?.items ?? []).filter((i) => i.net > 0 && val(i).on)
  return (
    <>
      <h2 className="text-xl font-black">Necessidade de materiais (MRP)</h2>
      <p className="text-sm muted">Cruza pedidos aprovados, plano de corte e ferragens dos projetos com estoque livre, reservas, pedidos de compra em aberto e prazo do fornecedor.</p>
      <ErrorNote error={r.error ?? buy.error ?? reserve.error} />
      {d && <>
        <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
          <div className="surface p-4"><p className="text-sm muted">Itens em falta</p><p className={`text-2xl font-black ${d.alerts.short_items ? 'text-alert' : ''}`}>{d.alerts.short_items}</p></div>
          <div className="surface p-4"><p className="text-sm muted">Comprar já</p><p className={`text-2xl font-black ${d.alerts.buy_now ? 'text-alert' : ''}`}>{d.alerts.buy_now}</p><p className="text-xs muted">passou da data ideal</p></div>
          <div className="surface p-4"><p className="text-sm muted">Ordens que vão atrasar</p><p className="text-2xl font-black">{d.alerts.delayed_orders.length}</p><p className="truncate text-xs muted">{d.alerts.delayed_orders.join(', ')}</p></div>
          <div className="surface p-4"><p className="text-sm muted">Sem prazo do fornecedor</p><p className="text-2xl font-black">{d.alerts.without_lead_time}</p><p className="text-xs muted">informe em Fornecedores</p></div>
        </div>
        {!!d.warnings.length && <ul className="rounded-xl border border-amber-500 p-3 text-sm">{d.warnings.map((w, i) => <li key={i}><AlertTriangle size={14} className="inline" /> {w}</li>)}</ul>}
        {!d.items.length && <Empty title="Nenhuma necessidade calculada.">Aparece aqui o que os pedidos aprovados e em produção vão consumir.</Empty>}
        <div className="surface overflow-x-auto p-0"><table className="w-full min-w-[820px] text-sm"><thead><tr className="text-left muted">
          {r.data?.meta.can_purchase && <th className="w-8 p-3" />}<th className="py-2">Item</th><th className="px-2 text-right">Bruta</th><th className="px-2 text-right">Livre</th><th className="px-2 text-right">Reservado</th><th className="px-2 text-right">Pedido</th><th className="px-2 text-right">Líquida</th><th className="px-2">Comprar até</th>{r.data?.meta.can_purchase && <><th className="px-2">Fornecedor</th><th className="w-24 px-2">Qtd.</th></>}</tr></thead>
          <tbody>{d.items.map((i) => { const v = val(i); const set = (p: Partial<typeof v>) => setPick({ ...pick, [k(i)]: { ...v, ...p } }); return <Fragment key={k(i)}>
            <tr className="border-t border-black/5 dark:border-white/10">
              {r.data?.meta.can_purchase && <td className="p-3">{i.net > 0 && <input type="checkbox" aria-label={`Comprar ${i.name}`} checked={v.on} onChange={(e) => set({ on: e.target.checked })} />}</td>}
              <td className="py-2"><button type="button" onClick={() => setOpen(open === k(i) ? null : k(i))} className="text-left font-semibold underline-offset-2 hover:underline">{i.name}</button>
                <span className="block text-xs muted">{i.unit}{i.offcuts ? ` · ${i.offcuts} sobra(s) disponível(is)` : ''}{!i.tracked ? ' · sem controle de estoque' : ''}{i.pending_approval ? ` · ${i.pending_approval} aguardando aprovação` : ''}</span></td>
              <td className="px-2 text-right tabular-nums">{i.gross.toLocaleString('pt-BR')}</td><td className="px-2 text-right tabular-nums">{i.free.toLocaleString('pt-BR')}</td><td className="px-2 text-right tabular-nums">{i.reserved.toLocaleString('pt-BR')}</td>
              <td className="px-2 text-right tabular-nums">{i.on_order.toLocaleString('pt-BR')}</td><td className={`px-2 text-right font-black tabular-nums ${i.net > 0 ? 'text-alert' : 'text-ok'}`}>{i.net.toLocaleString('pt-BR')}</td>
              <td className={`px-2 ${i.late_order ? 'font-bold text-alert' : ''}`}>{i.net > 0 ? (i.order_by ? (i.late_order ? `já (era ${day(i.order_by)})` : day(i.order_by)) : 'sem prazo do fornecedor') : '—'}</td>
              {r.data?.meta.can_purchase && <><td className="px-2">{i.net > 0 && <select aria-label="Fornecedor" value={v.vendor} onChange={(e) => set({ vendor: e.target.value })} className="field min-h-9"><option value="">Escolha</option>{vendors.data?.data.map((x) => <option key={x.id} value={x.id}>{x.name}</option>)}</select>}</td>
                <td className="px-2">{i.net > 0 && <input aria-label="Quantidade" inputMode="decimal" value={v.qty} onChange={(e) => set({ qty: e.target.value.replace(/[^\d,.]/g, '') })} className="field min-h-9 text-right" />}</td></>}
            </tr>
            {open === k(i) && <tr><td colSpan={10} className="bg-black/5 px-3 py-2 dark:bg-white/5"><table className="w-full text-xs [&_td]:pr-3 [&_th]:pr-3"><thead><tr className="text-left muted"><th>Ordem</th><th>Projeto</th><th>Precisa em</th><th className="text-right">Qtd.</th><th>Atendido por</th><th>Disponível em</th><th /></tr></thead>
              <tbody>{i.demands.map((x) => <tr key={x.ref}><td className="py-1">{x.ref}{x.firm === false ? ' (aguarda pagamento)' : ''}</td><td>{x.project}</td><td>{day(x.date)}</td><td className="text-right">{x.qty}</td>
                <td>{[x.from_reserved && `reserva ${x.from_reserved}`, x.from_stock && `estoque ${x.from_stock}`, x.from_orders && `pedido ${x.from_orders}`, x.missing && `falta ${x.missing}`].filter(Boolean).join(' · ')}</td>
                <td className={x.delay_days ? 'font-bold text-alert' : ''}>{x.available_on ? day(x.available_on) : 'sem prazo'}{x.delay_days ? ` (+${x.delay_days} dia(s))` : ''}</td>
                <td>{r.data?.meta.can_reserve && i.item_type === 'material' && x.project_id && x.from_stock > 0 && <button type="button" onClick={() => reserve.mutate({ project_id: x.project_id!, material_id: i.item_id, quantity: Math.ceil(x.from_stock) })} className="underline">reservar {Math.ceil(x.from_stock)}</button>}</td></tr>)}</tbody></table>
              {!!i.receipts.length && <p className="mt-1 text-xs muted">Pedidos de compra: {i.receipts.map((x) => `${x.ref} (${x.qty} em ${day(x.date)})`).join('; ')}</p>}</td></tr>}
          </Fragment> })}</tbody></table></div>
        {r.data?.meta.can_purchase && !!chosen.length && <div className="flex flex-wrap items-center gap-2">
          <button type="button" disabled={chosen.some((i) => !val(i).vendor) || buy.isPending} onClick={() => buy.mutate(chosen.map((i) => ({ item_type: i.item_type, item_id: i.item_id, quantity: Number(val(i).qty.replace(',', '.')), vendor_id: Number(val(i).vendor), unit_cost_cents: i.last_cost_cents ?? 0 })))}
            className="btn-primary min-h-10"><ShoppingCart size={16} /> Gerar rascunhos de pedido ({chosen.length})</button>
          {chosen.some((i) => !val(i).vendor) && <span className="text-sm muted">Escolha o fornecedor de cada item.</span>}</div>}
        {buy.data && <p className="text-sm text-ok">{buy.data.data.orders.length} rascunho(s) criado(s). Revise e envie em <Link to="../compras" relative="path" className="underline">Compras</Link>.</p>}
      </>}
    </>
  )
}

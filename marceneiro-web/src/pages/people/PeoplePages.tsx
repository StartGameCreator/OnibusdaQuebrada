import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Check, Clock, Download, FileText, GraduationCap, Plus, Receipt, Trash2, UserPlus, Users, X } from 'lucide-react'
import { api, apiDownload, apiUpload } from '@/services/api'
import { brl, can, moneyInput, parseMoney } from '@/lib'
import { Box, Empty, ErrorNote, Field } from '@/components/Bits'
import { usePanel } from '@/pages/PanelPages'
import { day, isoDay, mins, Side, when } from '@/pages/pcp/common'

type Meta = { job_roles: Record<string, string>; stages: Record<string, string>; expense_categories: Record<string, string>; me: { id: number; name: string } | null; can_manage: boolean; can_view: boolean
  can_costs: boolean; can_finance: boolean; projects: { id: number; title: string; code: string }[]; members: { user_id: number; name: string | null }[] }
type Emp = { id: number; code: string; name: string; kind: string; job_role: string; job_role_label: string; user_id: number | null; user: string | null; document_masked: string | null; email: string | null
  phone: string | null; hired_on: string | null; terminated_on: string | null; status: string; payroll_ref: string | null; notes: string | null; hourly_cost_cents?: number | null; pending_hours?: number; attention?: string }
type Entry = { id: number; employee_id: number; employee: string | null; project_id: number | null; project: string | null; stage: string; stage_label: string; work_date: string; started_at: string | null
  ended_at: string | null; minutes: number; note: string | null; status: string; decision_note: string | null }
type Claim = { id: number; employee_id: number; employee: string | null; category: string; category_label: string; description: string; amount_cents: number; spent_on: string; project: string | null
  has_receipt: boolean; status: string; decision_note: string | null; transaction_id: number | null }
type Detail = Emp & { entries: Entry[]; bonuses: { id: number; kind: string; description: string; amount_cents: number; month: string; status: string }[]; claims: Claim[]
  documents: { id: number; kind: string; name: string; expires_on: string | null; validity: string }[]; trainings: { id: number; title: string; provider: string | null; completed_on: string; expires_on: string | null; hours: number | null; validity: string }[]
  agenda: { id: number; code: string; kind_label: string; status: string; at: string | null }[]; history: { kind: string; label: string; ref: string | null; at: string | null; minutes: number | null }[] }

const ST: Record<string, [string, string]> = { pending: ['Pendente', 'border-amber-500 text-amber-700 dark:text-amber-300'], approved: ['Aprovado', 'border-ok text-ok'], rejected: ['Recusado', 'border-alert text-alert'],
  submitted: ['Enviada', 'border-amber-500 text-amber-700 dark:text-amber-300'], posted: ['No financeiro', 'border-ok text-ok'], cancelled: ['Cancelada', 'opacity-60'] }
const VAL: Record<string, [string, string]> = { expired: ['Vencido', 'border-alert text-alert'], expiring: ['Vence em breve', 'border-amber-500 text-amber-700 dark:text-amber-300'], ok: ['Em dia', 'border-ok text-ok'], none: ['', ''] }
const DOCS: Record<string, string> = { contract: 'Contrato', id: 'Documento pessoal', aso: 'ASO (saúde)', certificate: 'Certificado', other: 'Outro' }
const Pill = ({ s, map = ST }: { s: string; map?: Record<string, [string, string]> }) => (map[s]?.[0] ? <span className={`chip ${map[s][1]}`}>{map[s][0]}</span> : null)
const monthStart = () => { const d = new Date(); return isoDay(new Date(d.getFullYear(), d.getMonth(), 1)) }

function useMeta() {
  const { id } = usePanel()
  return useQuery({ queryKey: ['mc-people-meta', id], queryFn: () => api<{ data: Meta }>(`/marceneiro/painel/${id}/pessoas/meta`), staleTime: 60_000 })
}

/** Pessoas (ADR-081, seção 28). */
export function PanelPeople() {
  const { perms } = usePanel()
  const [tab, setTab] = useState<'cadastro' | 'horas' | 'produtividade' | 'despesas' | 'folha'>('cadastro')
  if (!can(perms, 'people.view')) return <PanelMyTime />
  const tabs = [['cadastro', 'Colaboradores'], ['horas', 'Horas'], ['produtividade', 'Produtividade'], ['despesas', 'Despesas e reembolsos'], ...(can(perms, 'people.manage') ? [['folha', 'Conferência da folha']] : [])] as const
  return (
    <>
      <h2 className="text-xl font-black">Pessoas</h2>
      <div role="tablist" className="flex flex-wrap gap-1">{tabs.map(([t, l]) => <button key={t} role="tab" aria-selected={tab === t} onClick={() => setTab(t as typeof tab)} className={`chip ${tab === t ? 'chip-active' : ''}`}>{l}</button>)}</div>
      {tab === 'cadastro' ? <Registry /> : tab === 'horas' ? <HoursTab /> : tab === 'produtividade' ? <Productivity /> : tab === 'despesas' ? <ClaimsTab /> : <Payroll />}
    </>
  )
}

function Registry() {
  const { id, perms } = usePanel()
  const qc = useQueryClient()
  const [status, setStatus] = useState('active')
  const [open, setOpen] = useState<number | null>(null)
  const [creating, setCreating] = useState(false)
  const r = useQuery({ queryKey: ['mc-people', id, status], queryFn: () => api<{ data: { employees: Emp[]; members_without_record: number } }>(`/marceneiro/painel/${id}/pessoas?status=${status}`) })
  const imp = useMutation({ mutationFn: () => api<{ data: { created: number } }>(`/marceneiro/painel/${id}/pessoas/importar-equipe`, { method: 'POST' }), onSuccess: () => qc.invalidateQueries({ queryKey: ['mc-people', id] }) })
  const manage = can(perms, 'people.manage')
  const refresh = () => qc.invalidateQueries({ queryKey: ['mc-people', id] })
  return (
    <>
      <div className="flex flex-wrap items-center gap-2">
        {[['active', 'Ativos'], ['inactive', 'Inativos'], ['all', 'Todos']].map(([k, l]) => <button key={k} type="button" onClick={() => setStatus(k)} className={`chip ${status === k ? 'chip-active' : ''}`}>{l}</button>)}
        {manage && <button type="button" onClick={() => setCreating(true)} className="btn-primary ml-auto"><Plus size={16} /> Colaborador</button>}
      </div>
      {manage && (r.data?.data.members_without_record ?? 0) > 0 && <p className="flex flex-wrap items-center gap-2 rounded-xl border border-amber-500 p-3 text-sm">{r.data!.data.members_without_record} pessoa(s) com acesso ao painel ainda sem ficha.
        <button type="button" onClick={() => imp.mutate()} disabled={imp.isPending} className="chip"><UserPlus size={14} /> Criar fichas da equipe</button></p>}
      <ErrorNote error={r.error ?? imp.error} />
      {r.data && !r.data.data.employees.length && <Empty title="Nenhum colaborador aqui.">Cadastre a equipe — inclusive terceirizados sem acesso ao painel.</Empty>}
      <ul className="grid gap-2 md:grid-cols-2">{r.data?.data.employees.map((e) => <li key={e.id} className="min-w-0"><button type="button" onClick={() => setOpen(e.id)} className="surface flex w-full min-w-0 flex-wrap items-center gap-2 p-3 text-left hover:ring-2 hover:ring-wood/40">
        <div className="min-w-0 flex-1"><p className="truncate font-bold">{e.name} <span className="text-xs font-normal opacity-70">{e.code}</span></p>
          <p className="truncate text-xs opacity-70">{e.job_role_label}{e.kind === 'outsourced' ? ' · terceirizado' : ''}{e.user ? ' · tem acesso' : ''}</p></div>
        {!!e.pending_hours && <span className="chip border-amber-500 text-amber-700 dark:text-amber-300"><Clock size={14} /> {e.pending_hours}</span>}
        <Pill s={e.attention ?? 'none'} map={VAL} /></button></li>)}</ul>
      {open && <Side title="Colaborador" wide onClose={() => setOpen(null)}><EmployeeView eid={open} onChange={refresh} /></Side>}
      {creating && <Side title="Novo colaborador" onClose={() => setCreating(false)}><EmployeeForm onDone={() => { setCreating(false); void refresh() }} /></Side>}
    </>
  )
}

function EmployeeForm({ e, onDone }: { e?: Emp; onDone: () => void }) {
  const { id } = usePanel()
  const meta = useMeta()
  const [f, setF] = useState({ name: e?.name ?? '', kind: e?.kind ?? 'staff', job_role: e?.job_role ?? 'woodworker', user_id: String(e?.user_id ?? ''), document: '', phone: e?.phone ?? '', email: e?.email ?? '',
    hired_on: e?.hired_on ?? '', status: e?.status ?? 'active', hourly: e?.hourly_cost_cents != null ? moneyInput(e.hourly_cost_cents) : '', payroll_ref: e?.payroll_ref ?? '', notes: e?.notes ?? '' })
  const m = meta.data?.data
  const save = useMutation({ mutationFn: () => api(`/marceneiro/painel/${id}/pessoas${e ? `/${e.id}` : ''}`, { method: e ? 'PUT' : 'POST', body: { name: f.name, kind: f.kind, job_role: f.job_role, user_id: f.user_id ? Number(f.user_id) : null,
    ...(f.document ? { document: f.document } : {}), phone: f.phone || null, email: f.email || null, hired_on: f.hired_on || null, status: f.status, payroll_ref: f.payroll_ref || null, notes: f.notes || null,
    ...(m?.can_costs ? { hourly_cost_cents: f.hourly.trim() ? parseMoney(f.hourly) : null } : {}) } }), onSuccess: onDone })
  return (
    <form onSubmit={(x) => { x.preventDefault(); save.mutate() }} className="space-y-2">
      <Field label="Nome"><input required minLength={2} maxLength={120} value={f.name} onChange={(x) => setF({ ...f, name: x.target.value })} className="field" /></Field>
      <div className="grid gap-2 sm:grid-cols-2">
        <Field label="Função" className="min-w-0"><select value={f.job_role} onChange={(x) => setF({ ...f, job_role: x.target.value })} className="field">{Object.entries(m?.job_roles ?? {}).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select></Field>
        <Field label="Vínculo" className="min-w-0"><select value={f.kind} onChange={(x) => setF({ ...f, kind: x.target.value })} className="field"><option value="staff">Da casa</option><option value="outsourced">Terceirizado</option></select></Field>
        <Field label="Acesso ao painel" className="min-w-0" hint="Quem tem acesso aponta as próprias horas."><select value={f.user_id} onChange={(x) => setF({ ...f, user_id: x.target.value })} className="field"><option value="">Sem acesso</option>{m?.members.map((p) => <option key={p.user_id} value={p.user_id}>{p.name}</option>)}</select></Field>
        <Field label={e?.document_masked ? `CPF/CNPJ (atual ${e.document_masked})` : 'CPF/CNPJ'} className="min-w-0"><input value={f.document} inputMode="numeric" maxLength={20} onChange={(x) => setF({ ...f, document: x.target.value })} className="field" /></Field>
        <Field label="Telefone" className="min-w-0"><input value={f.phone} maxLength={30} inputMode="tel" onChange={(x) => setF({ ...f, phone: x.target.value })} className="field" /></Field>
        <Field label="E-mail" className="min-w-0"><input type="email" value={f.email} maxLength={160} onChange={(x) => setF({ ...f, email: x.target.value })} className="field" /></Field>
        <Field label="Início" className="min-w-0"><input type="date" value={f.hired_on} onChange={(x) => setF({ ...f, hired_on: x.target.value })} className="field" /></Field>
        <Field label="Matrícula na folha" className="min-w-0" hint="Para a integração futura."><input value={f.payroll_ref} maxLength={40} onChange={(x) => setF({ ...f, payroll_ref: x.target.value })} className="field" /></Field>
        {m?.can_costs && <Field label="Custo por hora (R$)" className="min-w-0" hint="Vazio = não informado (custeio fica incompleto)."><input value={f.hourly} inputMode="decimal" onChange={(x) => setF({ ...f, hourly: x.target.value })} className="field" /></Field>}
        {e && <Field label="Situação" className="min-w-0"><select value={f.status} onChange={(x) => setF({ ...f, status: x.target.value })} className="field"><option value="active">Ativo</option><option value="inactive">Inativo</option></select></Field>}
      </div>
      <Field label="Observações"><textarea value={f.notes} rows={2} maxLength={1000} onChange={(x) => setF({ ...f, notes: x.target.value })} className="field py-2" /></Field>
      <ErrorNote error={save.error} /><button disabled={save.isPending} className="btn-primary w-full">Salvar</button>
    </form>
  )
}

function EmployeeView({ eid, onChange }: { eid: number; onChange: () => void }) {
  const { id, perms } = usePanel()
  const qc = useQueryClient()
  const meta = useMeta()
  const key = ['mc-person', id, eid]
  const r = useQuery({ queryKey: key, queryFn: () => api<{ data: Detail }>(`/marceneiro/painel/${id}/pessoas/${eid}`) })
  const refresh = () => { void qc.invalidateQueries({ queryKey: key }); onChange() }
  const [edit, setEdit] = useState(false)
  const manage = can(perms, 'people.manage')
  const [bonus, setBonus] = useState({ description: '', amount: '', month: new Date().toISOString().slice(0, 7), kind: 'bonus' })
  const [tr, setTr] = useState({ title: '', provider: '', completed_on: isoDay(new Date()), expires_on: '', hours: '' })
  const [doc, setDoc] = useState({ kind: 'contract', expires_on: '' })
  const addBonus = useMutation({ mutationFn: () => api(`/marceneiro/painel/${id}/pessoas/${eid}/bonificacoes`, { method: 'POST', body: { kind: bonus.kind, description: bonus.description, amount_cents: parseMoney(bonus.amount), month: bonus.month } }), onSuccess: () => { setBonus({ ...bonus, description: '', amount: '' }); refresh() } })
  const postBonus = useMutation({ mutationFn: (b: number) => api(`/marceneiro/painel/${id}/pessoas/bonificacoes/${b}/lancar`, { method: 'POST', body: { due_on: isoDay(new Date(Date.now() + 5 * 864e5)) } }), onSuccess: refresh })
  const addTr = useMutation({ mutationFn: () => api(`/marceneiro/painel/${id}/pessoas/${eid}/treinamentos`, { method: 'POST', body: { title: tr.title, provider: tr.provider || null, completed_on: tr.completed_on, expires_on: tr.expires_on || null, hours: Number(tr.hours) || null } }), onSuccess: () => { setTr({ ...tr, title: '', provider: '', expires_on: '', hours: '' }); refresh() } })
  const delTr = useMutation({ mutationFn: (t: number) => api(`/marceneiro/painel/${id}/pessoas/treinamentos/${t}`, { method: 'DELETE' }), onSuccess: refresh })
  const upDoc = useMutation({ mutationFn: (file: File) => { const fd = new FormData(); fd.append('kind', doc.kind); if (doc.expires_on) fd.append('expires_on', doc.expires_on); fd.append('file', file); return apiUpload(`/marceneiro/painel/${id}/pessoas/${eid}/documentos`, fd) }, onSuccess: refresh })
  const delDoc = useMutation({ mutationFn: (d: number) => api(`/marceneiro/painel/${id}/pessoas/documentos/${d}`, { method: 'DELETE' }), onSuccess: refresh })
  if (!r.data) return <ErrorNote error={r.error} />
  const e = r.data.data
  const approvedMin = e.entries.filter((x) => x.status === 'approved').reduce((s, x) => s + x.minutes, 0)
  return (
    <div className="space-y-3">
      <div className="flex flex-wrap items-center gap-2"><b className="text-lg">{e.name}</b><span className="chip">{e.job_role_label}</span>{e.kind === 'outsourced' && <span className="chip">Terceirizado</span>}{e.status !== 'active' && <span className="chip opacity-70">Inativo</span>}
        {manage && <button type="button" onClick={() => setEdit(!edit)} className="chip ml-auto">{edit ? 'Fechar edição' : 'Editar'}</button>}</div>
      {edit ? <EmployeeForm e={e} onDone={() => { setEdit(false); refresh() }} /> : <Box className="grid gap-1 text-sm sm:grid-cols-2">
        <p><span className="opacity-70">Código:</span> {e.code}</p><p><span className="opacity-70">Documento:</span> {e.document_masked ?? '—'}</p>
        <p><span className="opacity-70">Telefone:</span> {e.phone ?? '—'}</p><p className="min-w-0 truncate"><span className="opacity-70">E-mail:</span> {e.email ?? '—'}</p>
        <p><span className="opacity-70">Início:</span> {e.hired_on ? day(e.hired_on) : '—'}</p><p><span className="opacity-70">Acesso:</span> {e.user ?? 'sem acesso'}</p>
        {meta.data?.data.can_costs && <p><span className="opacity-70">Custo/hora:</span> {e.hourly_cost_cents != null ? brl(e.hourly_cost_cents) : 'não informado'}</p>}
        <p><span className="opacity-70">Matrícula folha:</span> {e.payroll_ref ?? '—'}</p></Box>}

      <Box><h3 className="flex items-center gap-2 font-black"><Clock size={18} /> Horas (60 dias) <span className="text-sm font-normal opacity-70">{mins(approvedMin)} aprovadas</span></h3>
        <EntryList entries={e.entries.slice(0, 15)} showEmployee={false} /></Box>

      {e.agenda.length > 0 && <Box><h3 className="font-black">Agenda</h3><ul className="mt-1 text-sm">{e.agenda.map((a) => <li key={a.id}>{a.at ? when(a.at) : 'sem horário'} · {a.kind_label} {a.code}</li>)}</ul></Box>}

      <Box><h3 className="font-black">Bonificações e comissões</h3>
        <ul className="mt-1 space-y-1 text-sm">{e.bonuses.map((b) => <li key={b.id} className="flex flex-wrap items-center gap-2"><span>{b.month} · {b.kind === 'commission' ? 'Comissão' : 'Bônus'} · {b.description}</span><b>{brl(b.amount_cents)}</b><Pill s={b.status} />
          {b.status === 'approved' && meta.data?.data.can_finance && <button type="button" onClick={() => postBonus.mutate(b.id)} className="chip">Lançar no financeiro</button>}</li>)}</ul>
        {!e.bonuses.length && <p className="text-sm opacity-70">Nenhuma.</p>}
        {manage && <form onSubmit={(x) => { x.preventDefault(); addBonus.mutate() }} className="mt-2 flex flex-wrap items-end gap-1">
          <select value={bonus.kind} onChange={(x) => setBonus({ ...bonus, kind: x.target.value })} className="field w-auto" aria-label="Tipo"><option value="bonus">Bônus</option><option value="commission">Comissão</option></select>
          <input type="month" value={bonus.month} onChange={(x) => setBonus({ ...bonus, month: x.target.value })} className="field w-auto" aria-label="Mês" />
          <input required minLength={3} value={bonus.description} onChange={(x) => setBonus({ ...bonus, description: x.target.value })} placeholder="Motivo" className="field min-w-0 flex-1" />
          <input required value={bonus.amount} inputMode="decimal" onChange={(x) => setBonus({ ...bonus, amount: x.target.value })} placeholder="R$" className="field w-24" /><button className="chip"><Plus size={14} /> Adicionar</button></form>}
        <ErrorNote error={addBonus.error ?? postBonus.error} /></Box>

      {e.claims.length > 0 && <Box><h3 className="font-black">Despesas</h3><ClaimList claims={e.claims} /></Box>}

      <Box><h3 className="flex items-center gap-2 font-black"><FileText size={18} /> Documentos</h3>
        <ul className="mt-1 space-y-1 text-sm">{e.documents.map((d) => <li key={d.id} className="flex flex-wrap items-center gap-2"><button type="button" onClick={() => apiDownload(`/marceneiro/painel/${id}/pessoas/documentos/${d.id}`, d.name)} className="underline">{DOCS[d.kind] ?? d.kind}: {d.name}</button>
          {d.expires_on && <span className="opacity-70">vence {day(d.expires_on)}</span>}<Pill s={d.validity} map={VAL} />{manage && <button type="button" aria-label="Apagar documento" onClick={() => { if (confirm('Apagar este documento?')) delDoc.mutate(d.id) }} className="ml-auto opacity-60 hover:opacity-100"><Trash2 size={14} /></button>}</li>)}</ul>
        {manage && <div className="mt-2 flex flex-wrap items-center gap-1"><select value={doc.kind} onChange={(x) => setDoc({ ...doc, kind: x.target.value })} className="field w-auto" aria-label="Tipo de documento">{Object.entries(DOCS).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select>
          <input type="date" value={doc.expires_on} onChange={(x) => setDoc({ ...doc, expires_on: x.target.value })} className="field w-auto" aria-label="Validade" />
          <label className="chip cursor-pointer">{upDoc.isPending ? 'Enviando…' : 'Anexar PDF ou foto'}<input type="file" accept="application/pdf,image/*" className="sr-only" onChange={(x) => { const f = x.target.files?.[0]; if (f) upDoc.mutate(f); x.target.value = '' }} /></label></div>}
        <ErrorNote error={upDoc.error ?? delDoc.error} /></Box>

      <Box><h3 className="flex items-center gap-2 font-black"><GraduationCap size={18} /> Treinamentos</h3>
        <ul className="mt-1 space-y-1 text-sm">{e.trainings.map((t) => <li key={t.id} className="flex flex-wrap items-center gap-2"><b>{t.title}</b><span className="opacity-70">{t.provider ? `${t.provider} · ` : ''}{day(t.completed_on)}{t.hours ? ` · ${t.hours} h` : ''}{t.expires_on ? ` · vale até ${day(t.expires_on)}` : ''}</span>
          <Pill s={t.validity} map={VAL} />{manage && <button type="button" aria-label="Apagar treinamento" onClick={() => delTr.mutate(t.id)} className="ml-auto opacity-60 hover:opacity-100"><Trash2 size={14} /></button>}</li>)}</ul>
        {manage && <form onSubmit={(x) => { x.preventDefault(); addTr.mutate() }} className="mt-2 grid gap-1 sm:grid-cols-5">
          <input required minLength={2} value={tr.title} onChange={(x) => setTr({ ...tr, title: x.target.value })} placeholder="Ex.: NR-12 seccionadora" className="field min-w-0 sm:col-span-2" />
          <input value={tr.provider} onChange={(x) => setTr({ ...tr, provider: x.target.value })} placeholder="Quem deu" className="field min-w-0" />
          <input type="date" value={tr.completed_on} onChange={(x) => setTr({ ...tr, completed_on: x.target.value })} className="field min-w-0" aria-label="Concluído em" />
          <input type="date" value={tr.expires_on} onChange={(x) => setTr({ ...tr, expires_on: x.target.value })} className="field min-w-0" aria-label="Validade" />
          <button className="chip w-fit"><Plus size={14} /> Treinamento</button></form>}
        <ErrorNote error={addTr.error} /></Box>

      {e.history.length > 0 && <Box><h3 className="font-black">Histórico de serviços</h3><ul className="mt-1 space-y-0.5 text-sm">{e.history.map((h, i) => <li key={i}>{h.at ? when(h.at) : ''} · {({ pcp: 'Produção', delivery: 'Entrega/montagem', ticket: 'Assistência' } as Record<string, string>)[h.kind]}: {h.label} {h.ref && <span className="opacity-70">({h.ref})</span>}{h.minutes ? ` · ${mins(h.minutes)}` : ''}</li>)}</ul></Box>}
    </div>
  )
}

function EntryList({ entries, showEmployee = true, selectable, selected, onSelect, onDelete }: { entries: Entry[]; showEmployee?: boolean; selectable?: boolean; selected?: number[]; onSelect?: (id: number) => void; onDelete?: (id: number) => void }) {
  if (!entries.length) return <p className="mt-1 text-sm opacity-70">Nenhum apontamento.</p>
  return (
    <ul className="mt-2 space-y-1 text-sm">{entries.map((t) => <li key={t.id} className="flex flex-wrap items-center gap-2 rounded-lg border border-black/10 p-2 dark:border-white/10">
      {selectable && t.status === 'pending' && <input type="checkbox" checked={selected?.includes(t.id)} onChange={() => onSelect?.(t.id)} aria-label="Selecionar" className="h-5 w-5" />}
      <span className="tabular-nums">{day(t.work_date)}{t.started_at ? ` ${t.started_at}–${t.ended_at}` : ''}</span><b>{mins(t.minutes)}</b>
      <span className="min-w-0 flex-1 truncate">{showEmployee && t.employee ? `${t.employee} · ` : ''}{t.stage_label}{t.project ? ` · ${t.project}` : ''}{t.note ? ` — ${t.note}` : ''}</span>
      <Pill s={t.status} />{t.decision_note && t.status === 'rejected' && <span className="text-xs text-alert">{t.decision_note}</span>}
      {onDelete && t.status === 'pending' && <button type="button" aria-label="Apagar apontamento" onClick={() => onDelete(t.id)} className="opacity-60 hover:opacity-100"><Trash2 size={14} /></button>}</li>)}</ul>
  )
}

function TimeForm({ employeeChoice, onDone }: { employeeChoice?: Emp[]; onDone: () => void }) {
  const { id } = usePanel()
  const meta = useMeta()
  const [f, setF] = useState({ employee_id: '', project_id: '', stage: 'assembly', work_date: isoDay(new Date()), started_at: '08:00', ended_at: '12:00', minutes: '', by: 'interval', note: '' })
  const save = useMutation({ mutationFn: () => api(`/marceneiro/painel/${id}/pessoas/horas`, { method: 'POST', body: { employee_id: f.employee_id ? Number(f.employee_id) : null, project_id: f.project_id ? Number(f.project_id) : null, stage: f.stage,
    work_date: f.work_date, ...(f.by === 'interval' ? { started_at: f.started_at, ended_at: f.ended_at } : { minutes: Math.round(Number(f.minutes.replace(',', '.')) * 60) }), note: f.note || null } }), onSuccess: () => { setF({ ...f, note: '' }); onDone() } })
  const m = meta.data?.data
  return (
    <form onSubmit={(x) => { x.preventDefault(); save.mutate() }} className="surface grid gap-2 p-4 sm:grid-cols-3">
      {employeeChoice && <Field label="Colaborador" className="min-w-0"><select required value={f.employee_id} onChange={(x) => setF({ ...f, employee_id: x.target.value })} className="field"><option value="">Escolha…</option>{employeeChoice.map((e) => <option key={e.id} value={e.id}>{e.name}</option>)}</select></Field>}
      <Field label="Dia" className="min-w-0"><input type="date" max={isoDay(new Date())} value={f.work_date} onChange={(x) => setF({ ...f, work_date: x.target.value })} className="field" /></Field>
      <Field label="Etapa" className="min-w-0"><select value={f.stage} onChange={(x) => setF({ ...f, stage: x.target.value })} className="field">{Object.entries(m?.stages ?? {}).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select></Field>
      <Field label="Projeto (opcional)" className="min-w-0"><select value={f.project_id} onChange={(x) => setF({ ...f, project_id: x.target.value })} className="field"><option value="">—</option>{m?.projects.map((p) => <option key={p.id} value={p.id}>{p.title}</option>)}</select></Field>
      <div className="flex gap-1 sm:col-span-3">{[['interval', 'Início e fim'], ['duration', 'Só a duração']].map(([k, l]) => <button key={k} type="button" onClick={() => setF({ ...f, by: k })} className={`chip ${f.by === k ? 'chip-active' : ''}`}>{l}</button>)}</div>
      {f.by === 'interval' ? <><Field label="Início" className="min-w-0"><input type="time" value={f.started_at} onChange={(x) => setF({ ...f, started_at: x.target.value })} className="field" /></Field>
        <Field label="Fim" className="min-w-0"><input type="time" value={f.ended_at} onChange={(x) => setF({ ...f, ended_at: x.target.value })} className="field" /></Field></>
        : <Field label="Horas (ex.: 1,5)" className="min-w-0"><input required value={f.minutes} inputMode="decimal" onChange={(x) => setF({ ...f, minutes: x.target.value })} className="field" /></Field>}
      <Field label="O que foi feito" className="min-w-0"><input value={f.note} maxLength={300} onChange={(x) => setF({ ...f, note: x.target.value })} className="field" /></Field>
      {f.stage === 'production' && <p className="text-xs opacity-80 sm:col-span-3">Trabalho na fábrica já é apontado no Chão de fábrica (PCP); aqui conta só para a produtividade, não entra de novo no custo.</p>}
      <div className="sm:col-span-3"><ErrorNote error={save.error} /><button disabled={save.isPending} className="btn-primary"><Clock size={16} /> Apontar</button></div>
    </form>
  )
}

function HoursTab() {
  const { id, perms } = usePanel()
  const qc = useQueryClient()
  const [status, setStatus] = useState('pending')
  const [sel, setSel] = useState<number[]>([])
  const [adding, setAdding] = useState(false)
  const r = useQuery({ queryKey: ['mc-entries', id, status], queryFn: () => api<{ data: Entry[] }>(`/marceneiro/painel/${id}/pessoas/horas${status ? `?status=${status}` : ''}`) })
  const emps = useQuery({ queryKey: ['mc-people', id, 'active'], queryFn: () => api<{ data: { employees: Emp[] } }>(`/marceneiro/painel/${id}/pessoas?status=active`) })
  const refresh = () => { setSel([]); void qc.invalidateQueries({ queryKey: ['mc-entries', id] }); void qc.invalidateQueries({ queryKey: ['mc-people', id] }) }
  const decide = useMutation({ mutationFn: (approve: boolean) => { const note = approve ? null : window.prompt('Motivo da recusa'); if (!approve && !note) throw new Error('Informe o motivo.'); return api(`/marceneiro/painel/${id}/pessoas/horas/decisao`, { method: 'POST', body: { ids: sel, approve, note } }) }, onSuccess: refresh })
  const manage = can(perms, 'people.manage')
  return (
    <>
      <div className="flex flex-wrap items-center gap-2">{[['pending', 'Para aprovar'], ['approved', 'Aprovadas'], ['rejected', 'Recusadas'], ['', 'Todas']].map(([k, l]) => <button key={k} type="button" onClick={() => setStatus(k)} className={`chip ${status === k ? 'chip-active' : ''}`}>{l}</button>)}
        {manage && <button type="button" onClick={() => setAdding(!adding)} className="chip ml-auto"><Plus size={14} /> Lançar horas</button>}</div>
      {adding && <TimeForm employeeChoice={emps.data?.data.employees} onDone={refresh} />}
      {manage && sel.length > 0 && <div className="flex flex-wrap gap-2"><button type="button" onClick={() => decide.mutate(true)} className="btn-primary"><Check size={16} /> Aprovar {sel.length}</button><button type="button" onClick={() => decide.mutate(false)} className="chip border-alert text-alert"><X size={14} /> Recusar</button></div>}
      <ErrorNote error={r.error ?? decide.error} />
      <EntryList entries={r.data?.data ?? []} selectable={manage} selected={sel} onSelect={(x) => setSel(sel.includes(x) ? sel.filter((y) => y !== x) : [...sel, x])} />
      <p className="text-xs opacity-70">Ninguém aprova as próprias horas. Horas aprovadas de montagem, entrega, medição e projeto entram no custo do projeto pelo custo/hora de cada pessoa.</p>
    </>
  )
}

type ProdRow = { employee_id: number; name: string; job_role_label: string; logged_minutes: number; by_stage: { stage: string; label: string; minutes: number }[]; utilization_bp: number | null
  pcp_operations: number; pcp_minutes: number; deliveries: number; tickets_resolved: number; sales_count: number; sales_cents: number; labor_cost_cents?: number | null }

function Productivity() {
  const { id } = usePanel()
  const [p, setP] = useState({ from: monthStart(), to: isoDay(new Date()) })
  const r = useQuery({ queryKey: ['mc-productivity', id, p], queryFn: () => api<{ data: { available_minutes: number; rows: ProdRow[]; note: string } }>(`/marceneiro/painel/${id}/pessoas/produtividade?from=${p.from}&to=${p.to}`) })
  return (
    <>
      <div className="flex flex-wrap items-end gap-2"><Field label="De" className="min-w-0"><input type="date" value={p.from} onChange={(x) => x.target.value && setP({ ...p, from: x.target.value })} className="field" /></Field>
        <Field label="Até" className="min-w-0"><input type="date" value={p.to} onChange={(x) => x.target.value && setP({ ...p, to: x.target.value })} className="field" /></Field>
        {r.data && <p className="pb-2 text-sm opacity-80">Jornada no período: <b>{mins(r.data.data.available_minutes)}</b></p>}</div>
      <ErrorNote error={r.error} />
      <div className="grid gap-2 md:grid-cols-2">{r.data?.data.rows.map((x) => <Box key={x.employee_id} className="min-w-0 space-y-1 text-sm">
        <p className="font-black">{x.name} <span className="text-xs font-normal opacity-70">{x.job_role_label}</span></p>
        <p>Horas aprovadas: <b>{mins(x.logged_minutes)}</b>{x.utilization_bp != null && <> · ocupação <b>{(x.utilization_bp / 100).toLocaleString('pt-BR', { maximumFractionDigits: 1 })}%</b></>}{x.labor_cost_cents !== undefined && <> · custo {x.labor_cost_cents == null ? <span className="text-amber-700 dark:text-amber-300">sem custo/hora</span> : brl(x.labor_cost_cents)}</>}</p>
        {x.utilization_bp != null && <div className="h-2 overflow-hidden rounded-full bg-black/10 dark:bg-white/10" aria-hidden><div className="h-full rounded-full bg-wood" style={{ width: `${Math.min(100, x.utilization_bp / 100)}%` }} /></div>}
        {x.by_stage.length > 0 && <p className="text-xs opacity-80">{x.by_stage.map((s) => `${s.label} ${mins(s.minutes)}`).join(' · ')}</p>}
        <p className="text-xs opacity-80">{[x.pcp_operations && `${x.pcp_operations} etapa(s) do PCP (${mins(x.pcp_minutes)})`, x.deliveries && `${x.deliveries} entrega(s)/montagem(ns)`, x.tickets_resolved && `${x.tickets_resolved} chamado(s) resolvido(s)`,
          x.sales_count && `${x.sales_count} venda(s) · ${brl(x.sales_cents)}`].filter(Boolean).join(' · ') || 'Sem registros de produção, entregas ou vendas no período.'}</p>
      </Box>)}</div>
      {r.data && <p className="text-xs opacity-70">{r.data.data.note}</p>}
    </>
  )
}

function ClaimList({ claims, manage, finance, onChange }: { claims: Claim[]; manage?: boolean; finance?: boolean; onChange?: () => void }) {
  const { id } = usePanel()
  const decide = useMutation({ mutationFn: ({ c, approve }: { c: number; approve: boolean }) => { const note = approve ? null : window.prompt('Motivo da recusa'); if (!approve && !note) throw new Error('Informe o motivo.'); return api(`/marceneiro/painel/${id}/pessoas/despesas/${c}/decisao`, { method: 'POST', body: { approve, note } }) }, onSuccess: onChange })
  const post = useMutation({ mutationFn: (c: number) => api(`/marceneiro/painel/${id}/pessoas/despesas/${c}/lancar`, { method: 'POST', body: { due_on: isoDay(new Date(Date.now() + 5 * 864e5)) } }), onSuccess: onChange })
  return (
    <>
      <ErrorNote error={decide.error ?? post.error} />
      <ul className="mt-2 space-y-1 text-sm">{claims.map((c) => <li key={c.id} className="flex flex-wrap items-center gap-2 rounded-lg border border-black/10 p-2 dark:border-white/10">
        <span className="tabular-nums">{day(c.spent_on)}</span><b>{brl(c.amount_cents)}</b><span className="min-w-0 flex-1 truncate">{c.employee ? `${c.employee} · ` : ''}{c.category_label} · {c.description}{c.project ? ` · ${c.project}` : ''}</span>
        {c.has_receipt && <button type="button" onClick={() => apiDownload(`/marceneiro/painel/${id}/pessoas/despesas/${c.id}/comprovante`, `comprovante-${c.id}`)} className="chip"><Receipt size={14} /> Comprovante</button>}
        <Pill s={c.status} />
        {manage && c.status === 'submitted' && <><button type="button" onClick={() => decide.mutate({ c: c.id, approve: true })} className="chip"><Check size={14} /> Aprovar</button><button type="button" onClick={() => decide.mutate({ c: c.id, approve: false })} className="chip"><X size={14} /> Recusar</button></>}
        {finance && c.status === 'approved' && <button type="button" onClick={() => post.mutate(c.id)} className="chip">Lançar reembolso</button>}
        {c.status === 'rejected' && c.decision_note && <span className="w-full text-xs text-alert">{c.decision_note}</span>}</li>)}</ul>
      {!claims.length && <p className="mt-1 text-sm opacity-70">Nenhuma despesa.</p>}
    </>
  )
}

function ClaimForm({ employeeChoice, onDone }: { employeeChoice?: Emp[]; onDone: () => void }) {
  const { id } = usePanel()
  const meta = useMeta()
  const [f, setF] = useState({ employee_id: '', category: 'fuel', description: '', amount: '', spent_on: isoDay(new Date()), project_id: '' })
  const [file, setFile] = useState<File | null>(null)
  const save = useMutation({ mutationFn: () => { const fd = new FormData(); Object.entries({ category: f.category, description: f.description, amount_cents: String(parseMoney(f.amount)), spent_on: f.spent_on }).forEach(([k, v]) => fd.append(k, v))
    if (f.employee_id) fd.append('employee_id', f.employee_id); if (f.project_id) fd.append('project_id', f.project_id); if (file) fd.append('receipt', file); return apiUpload(`/marceneiro/painel/${id}/pessoas/despesas`, fd) }, onSuccess: () => { setF({ ...f, description: '', amount: '' }); setFile(null); onDone() } })
  const m = meta.data?.data
  return (
    <form onSubmit={(x) => { x.preventDefault(); save.mutate() }} className="surface grid gap-2 p-4 sm:grid-cols-3">
      {employeeChoice && <Field label="Colaborador" className="min-w-0"><select required value={f.employee_id} onChange={(x) => setF({ ...f, employee_id: x.target.value })} className="field"><option value="">Escolha…</option>{employeeChoice.map((e) => <option key={e.id} value={e.id}>{e.name}</option>)}</select></Field>}
      <Field label="Tipo" className="min-w-0"><select value={f.category} onChange={(x) => setF({ ...f, category: x.target.value })} className="field">{Object.entries(m?.expense_categories ?? {}).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select></Field>
      <Field label="Valor (R$)" className="min-w-0"><input required value={f.amount} inputMode="decimal" onChange={(x) => setF({ ...f, amount: x.target.value })} className="field" /></Field>
      <Field label="Dia" className="min-w-0"><input type="date" max={isoDay(new Date())} value={f.spent_on} onChange={(x) => setF({ ...f, spent_on: x.target.value })} className="field" /></Field>
      <Field label="Descrição" className="min-w-0 sm:col-span-2"><input required minLength={3} maxLength={200} value={f.description} onChange={(x) => setF({ ...f, description: x.target.value })} className="field" /></Field>
      <Field label="Projeto (opcional)" className="min-w-0"><select value={f.project_id} onChange={(x) => setF({ ...f, project_id: x.target.value })} className="field"><option value="">—</option>{m?.projects.map((p) => <option key={p.id} value={p.id}>{p.title}</option>)}</select></Field>
      <label className="chip w-fit cursor-pointer"><Receipt size={14} /> {file ? file.name : 'Foto do comprovante'}<input type="file" accept="image/*,application/pdf" capture="environment" className="sr-only" onChange={(x) => setFile(x.target.files?.[0] ?? null)} /></label>
      <div className="sm:col-span-3"><ErrorNote error={save.error} /><button disabled={save.isPending} className="btn-primary">Enviar despesa</button></div>
    </form>
  )
}

function ClaimsTab() {
  const { id, perms } = usePanel()
  const qc = useQueryClient()
  const meta = useMeta()
  const [status, setStatus] = useState('submitted')
  const [adding, setAdding] = useState(false)
  const r = useQuery({ queryKey: ['mc-claims', id, status], queryFn: () => api<{ data: Claim[] }>(`/marceneiro/painel/${id}/pessoas/despesas${status ? `?status=${status}` : ''}`) })
  const emps = useQuery({ queryKey: ['mc-people', id, 'active'], queryFn: () => api<{ data: { employees: Emp[] } }>(`/marceneiro/painel/${id}/pessoas?status=active`) })
  const refresh = () => qc.invalidateQueries({ queryKey: ['mc-claims', id] })
  return (
    <>
      <div className="flex flex-wrap items-center gap-2">{[['submitted', 'Para analisar'], ['approved', 'Aprovadas'], ['posted', 'No financeiro'], ['rejected', 'Recusadas'], ['', 'Todas']].map(([k, l]) => <button key={k} type="button" onClick={() => setStatus(k)} className={`chip ${status === k ? 'chip-active' : ''}`}>{l}</button>)}
        {can(perms, 'people.manage') && <button type="button" onClick={() => setAdding(!adding)} className="chip ml-auto"><Plus size={14} /> Lançar despesa</button>}</div>
      {adding && <ClaimForm employeeChoice={emps.data?.data.employees} onDone={() => { setAdding(false); void refresh() }} />}
      <ErrorNote error={r.error} />
      <ClaimList claims={r.data?.data ?? []} manage={can(perms, 'people.manage')} finance={!!meta.data?.data.can_finance} onChange={refresh} />
      <p className="text-xs opacity-70">Despesa aprovada vira conta a pagar (reembolso) no financeiro; se tiver projeto, entra no custo dele.</p>
    </>
  )
}

function Payroll() {
  const { id } = usePanel()
  const [month, setMonth] = useState(new Date().toISOString().slice(0, 7))
  const r = useQuery({ queryKey: ['mc-payroll', id, month], queryFn: () => api<{ data: { rows: { employee_id: number; name: string; kind: string; payroll_ref: string | null; minutes: number; bonus_cents: number; reimbursement_cents: number }[]; pending_entries: number; note: string } }>(`/marceneiro/painel/${id}/pessoas/folha?month=${month}`) })
  const [err, setErr] = useState<unknown>(null)
  return (
    <>
      <div className="flex flex-wrap items-end gap-2"><Field label="Mês" className="min-w-0"><input type="month" value={month} onChange={(x) => x.target.value && setMonth(x.target.value)} className="field" /></Field>
        <button type="button" onClick={() => apiDownload(`/marceneiro/painel/${id}/pessoas/folha?month=${month}&format=csv`, `folha-${month}.csv`).catch(setErr)} className="chip"><Download size={14} /> Planilha para o contador</button></div>
      <ErrorNote error={r.error ?? err} />
      {(r.data?.data.pending_entries ?? 0) > 0 && <p className="text-sm text-amber-700 dark:text-amber-300">{r.data!.data.pending_entries} apontamento(s) do mês ainda sem aprovação — não entram na conferência.</p>}
      <Box className="overflow-x-auto p-0"><table className="w-full min-w-[560px] text-sm [&_td]:px-3 [&_td]:py-2 [&_th]:px-3 [&_th]:py-2"><thead><tr className="text-left text-xs opacity-70"><th>Colaborador</th><th>Matrícula</th><th className="text-right">Horas</th><th className="text-right">Bonificações</th><th className="text-right">Reembolsos</th></tr></thead>
        <tbody>{r.data?.data.rows.map((x) => <tr key={x.employee_id} className="border-t border-black/5 dark:border-white/10"><td>{x.name}{x.kind === 'outsourced' && <span className="text-xs opacity-60"> (terceirizado)</span>}</td><td>{x.payroll_ref ?? <span className="opacity-50">—</span>}</td>
          <td className="text-right tabular-nums">{mins(x.minutes)}</td><td className="text-right tabular-nums">{brl(x.bonus_cents)}</td><td className="text-right tabular-nums">{brl(x.reimbursement_cents)}</td></tr>)}</tbody></table></Box>
      {r.data && <p className="text-xs opacity-70">{r.data.data.note}</p>}
    </>
  )
}

/** Minhas horas e despesas: qualquer pessoa da equipe com ficha de colaborador. */
export function PanelMyTime() {
  const { id } = usePanel()
  const qc = useQueryClient()
  const meta = useMeta()
  const entries = useQuery({ queryKey: ['mc-entries', id, 'mine'], queryFn: () => api<{ data: Entry[] }>(`/marceneiro/painel/${id}/pessoas/horas?mine=1`) })
  const claims = useQuery({ queryKey: ['mc-claims', id, 'mine'], queryFn: () => api<{ data: Claim[] }>(`/marceneiro/painel/${id}/pessoas/despesas?mine=1`) })
  const del = useMutation({ mutationFn: (e: number) => api(`/marceneiro/painel/${id}/pessoas/horas/${e}`, { method: 'DELETE' }), onSuccess: () => qc.invalidateQueries({ queryKey: ['mc-entries', id] }) })
  if (meta.data && !meta.data.data.me) return <Empty title="Você ainda não tem ficha de colaborador.">Peça à gestão para criar em Pessoas — aí você aponta suas horas e despesas por aqui.</Empty>
  const week = (entries.data?.data ?? []).filter((t) => t.status !== 'rejected' && t.work_date >= isoDay(new Date(Date.now() - 6 * 864e5))).reduce((s, t) => s + t.minutes, 0)
  return (
    <>
      <h2 className="flex items-center gap-2 text-xl font-black"><Users size={20} /> Minhas horas e despesas</h2>
      <p className="text-sm">Últimos 7 dias: <b>{mins(week)}</b>. A gestão aprova cada apontamento.</p>
      <TimeForm onDone={() => qc.invalidateQueries({ queryKey: ['mc-entries', id] })} />
      <ErrorNote error={entries.error ?? del.error} />
      <EntryList entries={entries.data?.data ?? []} showEmployee={false} onDelete={(e) => del.mutate(e)} />
      <h3 className="mt-2 font-black">Despesas para reembolso</h3>
      <ClaimForm onDone={() => qc.invalidateQueries({ queryKey: ['mc-claims', id] })} />
      <ClaimList claims={claims.data?.data ?? []} />
    </>
  )
}

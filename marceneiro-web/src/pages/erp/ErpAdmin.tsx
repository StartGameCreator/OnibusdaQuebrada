import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Building2, KeyRound, Pencil, Plus, Trash2, Warehouse as WarehouseIcon } from 'lucide-react'
import { api } from '@/services/api'
import { can } from '@/lib'
import { Box, Empty, ErrorNote, Field } from '@/components/Bits'
import { usePanel } from '@/pages/PanelPages'
import type { ErpMeta } from './ErpDashboard'

type Branch = { id: number; name: string; code: string; document_masked: string | null; address: string | null; phone: string | null; is_main: boolean; active: boolean; city: string | null }
type Wh = { id: number; name: string; code: string; kind: string; branch_id: number | null; is_default: boolean; active: boolean }
const KINDS: Record<string, string> = { general: 'Geral', sheets: 'Chapas', offcuts: 'Retalhos', showroom: 'Showroom', vehicle: 'Veículo' }
const code = (s: string) => s.toUpperCase().replace(/[^A-Z0-9-]/g, '').slice(0, 10)

/** Filiais e depósitos (ERP Fase 1). Toda marcenaria nasce com a Matriz e o Depósito principal. */
export function ErpBranches() {
  const { id, perms } = usePanel()
  const qc = useQueryClient()
  const r = useQuery({ queryKey: ['mc-erp-branches', id], queryFn: () => api<{ data: { branches: Branch[]; warehouses: Wh[] } }>(`/marceneiro/painel/${id}/erp/filiais`) })
  const refresh = () => { void qc.invalidateQueries({ queryKey: ['mc-erp-branches', id] }); void qc.invalidateQueries({ queryKey: ['mc-erp-meta', id] }) }
  const [b, setB] = useState<Partial<Branch> & { document?: string } | null>(null)
  const [wh, setWh] = useState<Partial<Wh> | null>(null)
  const saveB = useMutation({ mutationFn: () => api(`/marceneiro/painel/${id}/erp/filiais${b?.id ? `/${b.id}` : ''}`, { method: b?.id ? 'PUT' : 'POST', body: { name: b?.name, code: b?.code, address: b?.address || null, phone: b?.phone || null, ...(b?.document ? { document: b.document } : {}), ...(b?.id ? { active: b.active } : {}) } }), onSuccess: () => { setB(null); refresh() } })
  const saveW = useMutation({ mutationFn: () => api(`/marceneiro/painel/${id}/erp/depositos${wh?.id ? `/${wh.id}` : ''}`, { method: wh?.id ? 'PUT' : 'POST', body: { name: wh?.name, code: wh?.code, kind: wh?.kind ?? 'general', branch_id: wh?.branch_id ?? null, is_default: !!wh?.is_default, ...(wh?.id ? { active: wh.active } : {}) } }), onSuccess: () => { setWh(null); refresh() } })
  const manage = can(perms, 'branches.manage')
  const d = r.data?.data
  if (!can(perms, 'members.view')) return <Empty title="Seu acesso não inclui esta área." />
  return (
    <>
      <h2 className="text-xl font-black">Filiais e depósitos</h2>
      <p className="text-sm muted">Cada filial pode ter seus depósitos (chapas, retalhos, showroom, veículo). O estoque já existente ficou no Depósito principal.</p>
      <ErrorNote error={r.error} />
      <Box>
        <div className="flex items-center gap-2"><h3 className="flex items-center gap-2 font-black"><Building2 size={18} /> Filiais</h3>
          {manage && <button type="button" onClick={() => setB({ name: '', code: '' })} className="btn-ghost ml-auto min-h-10 text-sm"><Plus size={16} /> Nova filial</button>}</div>
        <ul className="mt-3 divide-y divide-black/5 dark:divide-white/10">{d?.branches.map((x) => (
          <li key={x.id} className="flex flex-wrap items-center gap-2 py-3">
            <b>{x.name}</b><span className="chip">{x.code}</span>{x.is_main && <span className="chip">Matriz</span>}{!x.active && <span className="chip">Inativa</span>}
            <span className="text-sm muted">{[x.document_masked, x.city].filter(Boolean).join(' · ')}</span>
            {manage && <button type="button" onClick={() => setB({ ...x, document: '' })} aria-label={`Editar ${x.name}`} className="ml-auto rounded-lg p-2 hover:bg-black/5 dark:hover:bg-white/10"><Pencil size={16} /></button>}
          </li>
        ))}</ul>
        {b && <form onSubmit={(e) => { e.preventDefault(); saveB.mutate() }} className="mt-3 grid gap-3 rounded-xl bg-black/5 p-4 sm:grid-cols-2 dark:bg-white/5">
          <Field label="Nome"><input required minLength={2} maxLength={80} value={b.name ?? ''} onChange={(e) => setB({ ...b, name: e.target.value })} className="field" /></Field>
          <Field label="Código" hint="Letras e números, ex.: LJ2"><input required value={b.code ?? ''} onChange={(e) => setB({ ...b, code: code(e.target.value) })} className="field" /></Field>
          <Field label="CNPJ" hint={b.document_masked ? `Atual: ${b.document_masked}. Deixe em branco para manter.` : 'Opcional'}><input inputMode="numeric" value={b.document ?? ''} onChange={(e) => setB({ ...b, document: e.target.value })} className="field" /></Field>
          <Field label="Telefone"><input value={b.phone ?? ''} onChange={(e) => setB({ ...b, phone: e.target.value })} className="field" /></Field>
          <Field label="Endereço" className="sm:col-span-2"><input value={b.address ?? ''} onChange={(e) => setB({ ...b, address: e.target.value })} className="field" /></Field>
          {b.id && !b.is_main && <label className="flex items-center gap-2"><input type="checkbox" checked={!!b.active} onChange={(e) => setB({ ...b, active: e.target.checked })} /> Filial ativa</label>}
          <ErrorNote error={saveB.error} />
          <div className="flex gap-2 sm:col-span-2"><button className="btn-primary" disabled={saveB.isPending}>Salvar</button><button type="button" onClick={() => setB(null)} className="btn-ghost">Cancelar</button></div>
        </form>}
      </Box>
      <Box>
        <div className="flex items-center gap-2"><h3 className="flex items-center gap-2 font-black"><WarehouseIcon size={18} /> Depósitos</h3>
          {manage && <button type="button" onClick={() => setWh({ name: '', code: '', kind: 'general', branch_id: d?.branches.find((x) => x.is_main)?.id ?? null })} className="btn-ghost ml-auto min-h-10 text-sm"><Plus size={16} /> Novo depósito</button>}</div>
        <ul className="mt-3 divide-y divide-black/5 dark:divide-white/10">{d?.warehouses.map((x) => (
          <li key={x.id} className="flex flex-wrap items-center gap-2 py-3">
            <b>{x.name}</b><span className="chip">{x.code}</span><span className="chip">{KINDS[x.kind] ?? x.kind}</span>{x.is_default && <span className="chip">Principal</span>}{!x.active && <span className="chip">Inativo</span>}
            <span className="text-sm muted">{d.branches.find((y) => y.id === x.branch_id)?.name ?? 'Sem filial'}</span>
            {manage && <button type="button" onClick={() => setWh(x)} aria-label={`Editar ${x.name}`} className="ml-auto rounded-lg p-2 hover:bg-black/5 dark:hover:bg-white/10"><Pencil size={16} /></button>}
          </li>
        ))}</ul>
        {wh && <form onSubmit={(e) => { e.preventDefault(); saveW.mutate() }} className="mt-3 grid gap-3 rounded-xl bg-black/5 p-4 sm:grid-cols-2 dark:bg-white/5">
          <Field label="Nome"><input required minLength={2} maxLength={80} value={wh.name ?? ''} onChange={(e) => setWh({ ...wh, name: e.target.value })} className="field" /></Field>
          <Field label="Código"><input required value={wh.code ?? ''} onChange={(e) => setWh({ ...wh, code: code(e.target.value) })} className="field" /></Field>
          <Field label="Tipo"><select value={wh.kind ?? 'general'} onChange={(e) => setWh({ ...wh, kind: e.target.value })} className="field">{Object.entries(KINDS).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></Field>
          <Field label="Filial"><select value={wh.branch_id ?? ''} onChange={(e) => setWh({ ...wh, branch_id: e.target.value ? Number(e.target.value) : null })} className="field"><option value="">Sem filial</option>{d?.branches.map((x) => <option key={x.id} value={x.id}>{x.name}</option>)}</select></Field>
          <label className="flex items-center gap-2"><input type="checkbox" checked={!!wh.is_default} onChange={(e) => setWh({ ...wh, is_default: e.target.checked })} /> Depósito principal (entradas sem depósito caem aqui)</label>
          {wh.id && !wh.is_default && <label className="flex items-center gap-2"><input type="checkbox" checked={!!wh.active} onChange={(e) => setWh({ ...wh, active: e.target.checked })} /> Ativo</label>}
          <ErrorNote error={saveW.error} />
          <div className="flex gap-2 sm:col-span-2"><button className="btn-primary" disabled={saveW.isPending}>Salvar</button><button type="button" onClick={() => setWh(null)} className="btn-ghost">Cancelar</button></div>
        </form>}
      </Box>
    </>
  )
}

type Profile = { id: number; name: string; description: string | null; permissions: string[]; members: number }

/** Perfis de acesso sob medida: marque o que a pessoa pode fazer. Ninguém dá uma permissão que não tem. */
export function ErpProfiles() {
  const { id, perms } = usePanel()
  const qc = useQueryClient()
  const meta = useQuery({ queryKey: ['mc-erp-meta', id], queryFn: () => api<{ data: ErpMeta }>(`/marceneiro/painel/${id}/erp/meta`) })
  const r = useQuery({ queryKey: ['mc-erp-profiles', id], queryFn: () => api<{ data: Profile[] }>(`/marceneiro/painel/${id}/erp/perfis`) })
  const refresh = () => { void qc.invalidateQueries({ queryKey: ['mc-erp-profiles', id] }); void qc.invalidateQueries({ queryKey: ['mcq-team', id] }) }
  const [ed, setEd] = useState<{ id?: number; name: string; description: string; permissions: string[] } | null>(null)
  const save = useMutation({ mutationFn: () => api(`/marceneiro/painel/${id}/erp/perfis${ed?.id ? `/${ed.id}` : ''}`, { method: ed?.id ? 'PUT' : 'POST', body: { name: ed?.name, description: ed?.description || null, permissions: ed?.permissions ?? [] } }), onSuccess: () => { setEd(null); refresh() } })
  const del = useMutation({ mutationFn: (pid: number) => api(`/marceneiro/painel/${id}/erp/perfis/${pid}`, { method: 'DELETE' }), onSuccess: refresh })
  const manage = can(perms, 'profiles.manage')
  const m = meta.data?.data
  if (!can(perms, 'members.view')) return <Empty title="Seu acesso não inclui esta área." />
  const toggle = (p: string) => ed && setEd({ ...ed, permissions: ed.permissions.includes(p) ? ed.permissions.filter((x) => x !== p) : [...ed.permissions, p] })
  return (
    <>
      <div className="flex flex-wrap items-center gap-2"><h2 className="text-xl font-black">Perfis de acesso</h2>
        {manage && !ed && <button type="button" onClick={() => setEd({ name: '', description: '', permissions: [] })} className="btn-primary ml-auto min-h-10 text-sm"><Plus size={16} /> Novo perfil</button>}</div>
      <p className="text-sm muted">Os papéis (gerente, vendedor, caixa…) já trazem permissões prontas. Quando precisar de algo sob medida, crie um perfil e escolha-o para a pessoa em Equipe.</p>
      <ErrorNote error={r.error ?? del.error} />
      {ed && m && <Box>
        <form onSubmit={(e) => { e.preventDefault(); save.mutate() }} className="space-y-4">
          <div className="grid gap-3 sm:grid-cols-2">
            <Field label="Nome do perfil"><input required minLength={2} maxLength={60} value={ed.name} onChange={(e) => setEd({ ...ed, name: e.target.value })} className="field" /></Field>
            <Field label="Descrição"><input maxLength={200} value={ed.description} onChange={(e) => setEd({ ...ed, description: e.target.value })} className="field" /></Field>
          </div>
          <label className="text-sm">Começar a partir do papel{' '}
            <select defaultValue="" onChange={(e) => e.target.value && setEd({ ...ed, permissions: (m.role_permissions[e.target.value] ?? []).filter((p) => can(perms, p)) })} className="field ml-1 inline-block min-h-10 w-auto py-1">
              <option value="">—</option>{Object.entries(m.roles).filter(([k]) => k !== 'owner').map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></label>
          {Object.entries(m.permission_groups).map(([g, items]) => (
            <fieldset key={g} className="rounded-xl border border-black/10 p-3 dark:border-white/15">
              <legend className="px-1 text-sm font-black">{g}</legend>
              <div className="grid gap-1 sm:grid-cols-2">{Object.entries(items).map(([p, label]) => {
                const allowed = can(perms, p)
                return <label key={p} className={`flex min-h-9 items-center gap-2 text-sm ${allowed ? '' : 'opacity-50'}`} title={allowed ? undefined : 'Você não tem esta permissão, então não pode concedê-la.'}>
                  <input type="checkbox" checked={ed.permissions.includes(p)} disabled={!allowed} onChange={() => toggle(p)} /> {label}</label>
              })}</div>
            </fieldset>
          ))}
          <ErrorNote error={save.error} />
          <div className="flex gap-2"><button className="btn-primary" disabled={save.isPending}>Salvar perfil</button><button type="button" onClick={() => setEd(null)} className="btn-ghost">Cancelar</button></div>
        </form>
      </Box>}
      {r.data && !r.data.data.length && !ed && <Empty title="Nenhum perfil sob medida ainda."><p className="text-sm muted">Todos usam as permissões do próprio papel.</p></Empty>}
      <ul className="space-y-2">{r.data?.data.map((p) => (
        <li key={p.id} className="surface flex flex-wrap items-center gap-3 p-4">
          <KeyRound size={18} /><div className="min-w-0 flex-1"><b>{p.name}</b><p className="text-sm muted">{p.description ?? `${p.permissions.length} permissões`} · {p.members} {p.members === 1 ? 'pessoa' : 'pessoas'}</p></div>
          {manage && <>
            <button type="button" onClick={() => setEd({ id: p.id, name: p.name, description: p.description ?? '', permissions: p.permissions })} aria-label={`Editar ${p.name}`} className="rounded-lg p-2 hover:bg-black/5 dark:hover:bg-white/10"><Pencil size={16} /></button>
            <button type="button" onClick={() => { if (confirm(p.members ? `${p.members} pessoa(s) voltarão às permissões do papel. Excluir?` : 'Excluir este perfil?')) del.mutate(p.id) }} aria-label={`Excluir ${p.name}`} className="rounded-lg p-2 hover:bg-black/5 dark:hover:bg-white/10"><Trash2 size={16} /></button>
          </>}
        </li>
      ))}</ul>
    </>
  )
}

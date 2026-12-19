import { useState, type FormEvent } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Trash2 } from 'lucide-react'
import { api, ApiError } from '@/services/api'
import { Empty, ErrorState, Loading } from '@/components/States'
import type { CompanyAlertRuleItem, TerminalOption } from '@/types/api'

const EMPTY = { name: '', event: 'arrival' as 'arrival' | 'departure', terminal_id: '', message: '', notify_driver: true, notify_company: false }

/** Avisos automáticos: na chegada/saída do ônibus num terminal, mensagem ao motorista e/ou aviso à central. */
export function AlertRulesTab({ companyId }: { companyId: number }) {
  const qc = useQueryClient()
  const key = ['company', companyId, 'alert-rules']
  const rules = useQuery({ queryKey: key, queryFn: () => api<{ data: CompanyAlertRuleItem[]; placeholders: string[] }>(`/admin/companies/${companyId}/alert-rules`) })
  const terminals = useQuery({ queryKey: ['terminals'], queryFn: () => api<{ data: TerminalOption[] }>('/terminals'), staleTime: 10 * 60_000 })
  const [form, setForm] = useState(EMPTY)

  const create = useMutation({
    mutationFn: () => api(`/admin/companies/${companyId}/alert-rules`, { method: 'POST', body: { ...form, terminal_id: form.terminal_id ? Number(form.terminal_id) : null } }),
    onSuccess: () => { setForm(EMPTY); qc.invalidateQueries({ queryKey: key }) },
  })
  const toggle = useMutation({
    mutationFn: (r: CompanyAlertRuleItem) => api(`/admin/companies/${companyId}/alert-rules/${r.id}`, { method: 'PUT', body: { is_active: !r.is_active } }),
    onSuccess: () => qc.invalidateQueries({ queryKey: key }),
  })
  const remove = useMutation({
    mutationFn: (id: number) => api(`/admin/companies/${companyId}/alert-rules/${id}`, { method: 'DELETE' }),
    onSuccess: () => qc.invalidateQueries({ queryKey: key }),
  })

  const submit = (e: FormEvent) => { e.preventDefault(); create.mutate() }
  const insert = (ph: string) => setForm((f) => ({ ...f, message: `${f.message}${f.message && !f.message.endsWith(' ') ? ' ' : ''}${ph}` }))

  if (rules.isLoading) return <Loading />
  if (rules.error) return <ErrorState error={rules.error} />

  return (
    <div className="grid gap-4 lg:grid-cols-[380px_1fr]">
      <form onSubmit={submit} className="surface space-y-3 p-4">
        <h2 className="font-bold">Novo aviso automático</h2>
        <label className="block"><span className="label">Nome</span><input className="field" required maxLength={120} placeholder="Ex.: Chegada na Rodoviária do Plano" value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} /></label>
        <div className="grid grid-cols-2 gap-2">
          {(['arrival', 'departure'] as const).map((ev) => (
            <button type="button" key={ev} aria-pressed={form.event === ev} onClick={() => setForm({ ...form, event: ev })}
              className={`btn min-h-11 text-sm ${form.event === ev ? 'bg-brand text-ink' : 'bg-black/5 dark:bg-white/10'}`}>
              {ev === 'arrival' ? 'Na chegada' : 'Na saída'}
            </button>
          ))}
        </div>
        <label className="block"><span className="label">Terminal / rodoviária</span>
          <select className="field" value={form.terminal_id} onChange={(e) => setForm({ ...form, terminal_id: e.target.value })}>
            <option value="">Qualquer terminal</option>
            {terminals.data?.data.map((t) => <option key={t.id} value={t.id}>{t.name}</option>)}
          </select>
        </label>
        <label className="block"><span className="label">Mensagem</span>
          <textarea className="field min-h-24 py-3" required maxLength={500} value={form.message} onChange={(e) => setForm({ ...form, message: e.target.value })}
            placeholder="Ex.: {prefixo}, você chegou em {terminal} às {hora}. Aguarde a liberação do fiscal." />
        </label>
        <div className="flex flex-wrap gap-1">
          {rules.data?.placeholders.map((p) => <button type="button" key={p} onClick={() => insert(p)} className="rounded-lg bg-black/5 px-2 py-1 font-mono text-xs dark:bg-white/10">{p}</button>)}
        </div>
        <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={form.notify_driver} onChange={(e) => setForm({ ...form, notify_driver: e.target.checked })} /> Enviar ao motorista</label>
        <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={form.notify_company} onChange={(e) => setForm({ ...form, notify_company: e.target.checked })} /> Avisar a central (sino do painel)</label>
        {create.error && <p role="alert" className="text-sm text-alert">{(create.error as ApiError).message}</p>}
        <button className="btn-primary w-full" disabled={create.isPending || (!form.notify_driver && !form.notify_company)}>Criar aviso</button>
      </form>

      <section>
        {rules.data?.data.length === 0 && <Empty title="Nenhum aviso automático">Crie avisos para os motoristas ao chegarem ou saírem dos terminais.</Empty>}
        <ul className="space-y-2">
          {rules.data?.data.map((r) => (
            <li key={r.id} className={`surface p-3 text-sm ${r.is_active ? '' : 'opacity-60'}`}>
              <div className="flex items-start justify-between gap-2">
                <div>
                  <p className="font-bold">{r.name}</p>
                  <p className="text-xs text-neutral-500">
                    {r.event === 'arrival' ? 'Na chegada a' : 'Na saída de'} {r.terminal ?? 'qualquer terminal'}{r.line_code ? ` · linha ${r.line_code}` : ''} ·{' '}
                    {[r.notify_driver && 'motorista', r.notify_company && 'central'].filter(Boolean).join(' + ')} · disparado {r.triggered_count}x
                  </p>
                </div>
                <div className="flex gap-1">
                  <button className="btn-ghost min-h-9 px-2 text-xs" onClick={() => toggle.mutate(r)}>{r.is_active ? 'Pausar' : 'Ativar'}</button>
                  <button className="btn-ghost min-h-9 px-2 text-alert" onClick={() => remove.mutate(r.id)} aria-label="Apagar aviso"><Trash2 size={16} /></button>
                </div>
              </div>
              <p className="mt-1 rounded-lg bg-black/5 p-2 dark:bg-white/10">{r.message}</p>
            </li>
          ))}
        </ul>
      </section>
    </div>
  )
}

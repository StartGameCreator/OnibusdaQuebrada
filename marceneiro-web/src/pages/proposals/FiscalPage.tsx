import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { AlertTriangle, FileKey, Plus } from 'lucide-react'
import { api, apiUpload } from '@/services/api'
import { brl, can } from '@/lib'
import { Box, Empty, ErrorNote, Field } from '@/components/Bits'
import { usePanel } from '@/pages/PanelPages'
import { Side } from '@/pages/pcp/common'

type Settings = { regime: string | null; environment: string; state_registration: string | null; municipal_registration: string | null; nfse_standard: string | null; nfe_series: number | null
  nfe_next_number: number | null; nfce_series: number | null; nfce_next_number: number | null; csc_configured: boolean; accountant_name: string | null; enabled: boolean
  certificate: { subject: string; document: string | null; valid_until: string | null; expired: boolean } | null; availability: { enabled: boolean; flag: boolean; library: boolean; reason: string | null }
  operations: Record<string, string>; models: Record<string, string> }
type Rule = { id: number; name: string; operation: string; operation_label: string; document_model: string; cfop: string | null; icms_cst: string | null; icms_csosn: string | null; taxes: Record<string, number>
  service_code: string | null; version: number; valid_from: string; valid_until: string | null; approved_by: string | null; active: boolean }
type Doc = { id: number; model: string; status: string; environment: string; total_cents: number; pos_sale_id: number | null; order_id: number | null; issues: string[]; rule_version: number | null; created_at: string | null }

const REG: Record<string, string> = { mei: 'MEI', simples: 'Simples Nacional', presumido: 'Lucro presumido', real: 'Lucro real' }

/** Fiscal (ADR-079, seção 27): preparado e desligado. */
export function PanelFiscal() {
  const { id, perms } = usePanel()
  const qc = useQueryClient()
  const r = useQuery({ queryKey: ['mc-fiscal', id], queryFn: () => api<{ data: { settings: Settings; rules: Rule[]; documents: Doc[] } }>(`/marceneiro/painel/${id}/fiscal`) })
  const refresh = () => { void qc.invalidateQueries({ queryKey: ['mc-fiscal', id] }) }
  const [cfg, setCfg] = useState<Record<string, string> | null>(null)
  const [cert, setCert] = useState<{ file: File | null; password: string }>({ file: null, password: '' })
  const [rule, setRule] = useState<Rule | 'new' | null>(null)
  const [pre, setPre] = useState({ model: '55', kind: 'order', ref: '' })
  const s = r.data?.data.settings
  const c = cfg ?? (s ? { regime: s.regime ?? '', state_registration: s.state_registration ?? '', municipal_registration: s.municipal_registration ?? '', nfse_standard: s.nfse_standard ?? '',
    nfe_series: s.nfe_series?.toString() ?? '', nfe_next_number: s.nfe_next_number?.toString() ?? '', nfce_series: s.nfce_series?.toString() ?? '', nfce_next_number: s.nfce_next_number?.toString() ?? '',
    nfce_csc_id: '', nfce_csc: '', accountant_name: s.accountant_name ?? '', accountant_contact: '' } : null)
  const save = useMutation({ mutationFn: () => api(`/marceneiro/painel/${id}/fiscal/configuracoes`, { method: 'PUT', body: Object.fromEntries(Object.entries(c!).map(([k, v]) => [k, v === '' ? null : /series|number/.test(k) ? Number(v) : v])
    .filter(([k, v]) => !(['nfce_csc', 'nfce_csc_id', 'accountant_contact'].includes(String(k)) && v === null))) }), onSuccess: () => { setCfg(null); refresh() } })
  const up = useMutation({ mutationFn: () => { const fd = new FormData(); fd.append('file', cert.file!); fd.append('password', cert.password); return apiUpload(`/marceneiro/painel/${id}/fiscal/certificado`, fd) }, onSuccess: () => { setCert({ file: null, password: '' }); refresh() } })
  const prep = useMutation({ mutationFn: () => api<{ data: { status: string; issues: string[] } }>(`/marceneiro/painel/${id}/fiscal/pre-notas`, { method: 'POST', body: { model: pre.model, [pre.kind === 'order' ? 'order_id' : 'pos_sale_id']: Number(pre.ref) } }), onSuccess: refresh })
  if (!can(perms, 'fiscal.emit')) return <Empty title="Seu acesso não inclui o fiscal." />
  return (
    <>
      <h2 className="text-xl font-black">Fiscal</h2>
      <ErrorNote error={r.error} />
      {s && <>
        <p className="rounded-xl border border-amber-500 p-3 text-sm"><AlertTriangle size={14} className="inline" /> <b>Módulo preparado e desligado.</b> {s.availability.reason} Aqui você deixa tudo pronto com o contador (regime, certificado, regras); a emissão só acontece depois da homologação. Até lá, todo comprovante sai como <b>documento sem valor fiscal</b>.</p>
        <div className="grid gap-3 lg:grid-cols-2">
          <Box><h3 className="font-black">Empresa</h3>
            <div className="mt-2 grid gap-2 sm:grid-cols-2">
              <Field label="Regime tributário"><select value={c!.regime} onChange={(e) => setCfg({ ...c!, regime: e.target.value })} className="field"><option value="">—</option>{Object.entries(REG).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select></Field>
              <Field label="Ambiente"><input readOnly value={s.environment === 'producao' ? 'Produção' : 'Homologação (testes)'} className="field" /></Field>
              <Field label="Inscrição estadual"><input value={c!.state_registration} onChange={(e) => setCfg({ ...c!, state_registration: e.target.value })} className="field" /></Field>
              <Field label="Inscrição municipal"><input value={c!.municipal_registration} onChange={(e) => setCfg({ ...c!, municipal_registration: e.target.value })} className="field" /></Field>
              <Field label="NF-e série / próximo nº"><div className="flex gap-1"><input inputMode="numeric" value={c!.nfe_series} onChange={(e) => setCfg({ ...c!, nfe_series: e.target.value.replace(/\D/g, '') })} className="field w-16" /><input inputMode="numeric" value={c!.nfe_next_number} onChange={(e) => setCfg({ ...c!, nfe_next_number: e.target.value.replace(/\D/g, '') })} className="field" /></div></Field>
              <Field label="NFC-e série / próximo nº"><div className="flex gap-1"><input inputMode="numeric" value={c!.nfce_series} onChange={(e) => setCfg({ ...c!, nfce_series: e.target.value.replace(/\D/g, '') })} className="field w-16" /><input inputMode="numeric" value={c!.nfce_next_number} onChange={(e) => setCfg({ ...c!, nfce_next_number: e.target.value.replace(/\D/g, '') })} className="field" /></div></Field>
              <Field label="CSC da NFC-e (id / código)" hint={s.csc_configured ? 'Já informado; preencha só para trocar' : 'Fornecido pela SEFAZ'}><div className="flex gap-1"><input value={c!.nfce_csc_id} onChange={(e) => setCfg({ ...c!, nfce_csc_id: e.target.value })} className="field w-20" /><input type="password" autoComplete="off" value={c!.nfce_csc} onChange={(e) => setCfg({ ...c!, nfce_csc: e.target.value })} className="field" /></div></Field>
              <Field label="Padrão da NFS-e do município"><input value={c!.nfse_standard} onChange={(e) => setCfg({ ...c!, nfse_standard: e.target.value })} placeholder="Ex.: nacional" className="field" /></Field>
              <Field label="Contador responsável"><input value={c!.accountant_name} onChange={(e) => setCfg({ ...c!, accountant_name: e.target.value })} className="field" /></Field>
              <Field label="Contato do contador"><input value={c!.accountant_contact} onChange={(e) => setCfg({ ...c!, accountant_contact: e.target.value })} placeholder="guardado criptografado" className="field" /></Field>
            </div>
            <button type="button" onClick={() => save.mutate()} disabled={!cfg || save.isPending} className="btn-primary mt-2 min-h-10">Salvar</button><ErrorNote error={save.error} /></Box>
          <Box><h3 className="font-black"><FileKey size={16} className="inline" /> Certificado digital A1</h3>
            {s.certificate ? <p className={`mt-1 text-sm ${s.certificate.expired ? 'text-alert' : ''}`}>{s.certificate.subject}<br />CNPJ/CPF {s.certificate.document ?? '—'} · válido até {s.certificate.valid_until ? new Date(s.certificate.valid_until).toLocaleDateString('pt-BR') : '—'}</p> : <p className="mt-1 text-sm muted">Nenhum certificado enviado.</p>}
            <p className="mt-1 text-xs muted">O arquivo .pfx e a senha ficam criptografados no servidor e nunca voltam pela tela.</p>
            <form onSubmit={(e) => { e.preventDefault(); up.mutate() }} className="mt-2 space-y-2"><input type="file" accept=".pfx,.p12" onChange={(e) => setCert({ ...cert, file: e.target.files?.[0] ?? null })} className="block text-sm" aria-label="Arquivo do certificado" />
              <input type="password" autoComplete="off" placeholder="Senha do certificado" value={cert.password} onChange={(e) => setCert({ ...cert, password: e.target.value })} className="field" />
              <button disabled={!cert.file || !cert.password || up.isPending} className="btn-ghost min-h-10">Enviar certificado</button><ErrorNote error={up.error} /></form></Box>
        </div>
        <Box><div className="flex items-center gap-2"><h3 className="font-black">Regras fiscais</h3><button type="button" onClick={() => setRule('new')} className="btn-ghost ml-auto min-h-9 text-sm"><Plus size={16} /> Regra</button></div>
          <p className="text-xs muted">CFOP, CST/CSOSN e alíquotas são informados e aprovados pelo contador. Nada vem pronto no sistema. Mudar uma regra cria nova versão; documentos antigos guardam a versão usada.</p>
          <table className="mt-2 w-full text-sm"><tbody>{r.data!.data.rules.map((x) => <tr key={x.id} className={`border-t border-black/5 dark:border-white/10 ${x.active ? '' : 'opacity-50'}`}>
            <td className="py-1">{x.name}<span className="block text-xs muted">{x.operation_label} · {s.models[x.document_model]} · v{x.version} · aprovada por {x.approved_by}</span></td>
            <td className="text-xs">{[x.cfop && `CFOP ${x.cfop}`, x.icms_csosn && `CSOSN ${x.icms_csosn}`, x.icms_cst && `CST ${x.icms_cst}`, ...Object.entries(x.taxes).map(([k, v]) => `${k.replace('_bp', '').toUpperCase()} ${(v / 100).toLocaleString('pt-BR')}%`)].filter(Boolean).join(' · ')}</td>
            <td className="text-right">{x.active && <button type="button" onClick={() => setRule(x)} className="text-xs underline">nova versão</button>}</td></tr>)}</tbody></table>
          {!r.data!.data.rules.length && <p className="mt-2 text-sm muted">Nenhuma regra cadastrada.</p>}</Box>
        <Box><h3 className="font-black">Pré-notas (conferência)</h3><p className="text-xs muted">Monta o documento a partir de um pedido ou venda do balcão e mostra o que falta. Não emite.</p>
          <div className="mt-2 flex flex-wrap items-end gap-2"><select aria-label="Modelo" value={pre.model} onChange={(e) => setPre({ ...pre, model: e.target.value })} className="field w-auto">{Object.entries(s.models).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select>
            <select aria-label="Origem" value={pre.kind} onChange={(e) => setPre({ ...pre, kind: e.target.value })} className="field w-auto"><option value="order">Pedido nº interno</option><option value="pos">Venda do balcão nº interno</option></select>
            <input aria-label="Número" inputMode="numeric" value={pre.ref} onChange={(e) => setPre({ ...pre, ref: e.target.value.replace(/\D/g, '') })} className="field w-28" />
            <button type="button" onClick={() => prep.mutate()} disabled={!pre.ref || prep.isPending} className="btn-primary min-h-11">Conferir</button></div>
          <ErrorNote error={prep.error} />
          <ul className="mt-3 space-y-2">{r.data!.data.documents.map((d) => <li key={d.id} className="rounded-xl border border-black/10 p-2 text-sm dark:border-white/10"><b>#{d.id}</b> · {s.models[d.model]} · {d.order_id ? `pedido ${d.order_id}` : `venda ${d.pos_sale_id}`} · {brl(d.total_cents)} ·
            <b className={d.status === 'ready' ? ' text-ok' : ' text-alert'}> {d.status === 'ready' ? 'pronta para emitir (quando ligado)' : 'falta informação'}</b>
            {!!d.issues.length && <ul className="mt-1 list-disc pl-5 text-xs">{d.issues.map((i, k) => <li key={k}>{i}</li>)}</ul>}</li>)}</ul></Box>
      </>}
      {rule && s && <RuleSide r={rule === 'new' ? null : rule} s={s} onClose={() => setRule(null)} onSaved={() => { setRule(null); refresh() }} />}
    </>
  )
}

function RuleSide({ r, s, onClose, onSaved }: { r: Rule | null; s: Settings; onClose: () => void; onSaved: () => void }) {
  const { id } = usePanel()
  const [f, setF] = useState({ name: r?.name ?? '', operation: r?.operation ?? 'custom_manufacture', model: r?.document_model ?? '55', cfop: r?.cfop ?? '', cst: r?.icms_cst ?? '', csosn: r?.icms_csosn ?? '', service: r?.service_code ?? '',
    taxes: Object.entries(r?.taxes ?? {}).map(([k, v]) => `${k.replace('_bp', '')}=${(v / 100).toString().replace('.', ',')}`).join('\n'), from: new Date().toISOString().slice(0, 10), until: '', approved: r?.approved_by ?? '' })
  const save = useMutation({ mutationFn: () => api(`/marceneiro/painel/${id}/fiscal/regras${r ? `/${r.id}` : ''}`, { method: 'POST', body: { name: f.name, operation: f.operation, document_model: f.model, cfop: f.cfop || null,
    icms_cst: f.cst || null, icms_csosn: f.csosn || null, service_code: f.service || null, valid_from: f.from, valid_until: f.until || null, approved_by: f.approved,
    taxes: Object.fromEntries(f.taxes.split('\n').map((l) => l.split('=')).filter((p) => p.length === 2 && p[0].trim()).map(([k, v]) => [`${k.trim().toLowerCase()}_bp`, Math.round(Number(v.replace(',', '.')) * 100)])) } }), onSuccess: onSaved })
  const t = (k: keyof typeof f) => ({ value: f[k], onChange: (e: { target: { value: string } }) => setF({ ...f, [k]: e.target.value }) })
  return (
    <Side title={r ? `Nova versão — ${r.name}` : 'Nova regra fiscal'} onClose={onClose}>
      <form onSubmit={(e) => { e.preventDefault(); save.mutate() }} className="space-y-3">
        <Field label="Nome"><input required maxLength={120} {...t('name')} className="field" /></Field>
        <div className="grid gap-2 sm:grid-cols-2"><Field label="Operação"><select {...t('operation')} className="field">{Object.entries(s.operations).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select></Field>
          <Field label="Documento"><select {...t('model')} className="field">{Object.entries(s.models).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select></Field></div>
        {f.model !== 'nfse' ? <div className="grid gap-2 sm:grid-cols-3"><Field label="CFOP"><input inputMode="numeric" maxLength={4} {...t('cfop')} className="field" /></Field>
          <Field label="CST ICMS"><input inputMode="numeric" maxLength={3} {...t('cst')} className="field" /></Field><Field label="CSOSN"><input inputMode="numeric" maxLength={3} {...t('csosn')} className="field" /></Field></div>
          : <Field label="Código do serviço (lista do município)"><input maxLength={20} {...t('service')} className="field" /></Field>}
        <Field label="Alíquotas (uma por linha, tributo=%)" hint="Ex.: icms=… · iss=… · pis=… · cofins=… · ibs=… · cbs=… — valores do contador"><textarea rows={4} {...t('taxes')} className="field font-mono text-sm" /></Field>
        <div className="grid gap-2 sm:grid-cols-2"><Field label="Vale de"><input type="date" required {...t('from')} className="field" /></Field><Field label="Até (opcional)"><input type="date" {...t('until')} className="field" /></Field></div>
        <Field label="Aprovada por (contador)"><input required minLength={3} maxLength={120} {...t('approved')} className="field" /></Field>
        <button disabled={save.isPending} className="btn-primary w-full">Salvar{r ? ' nova versão' : ''}</button><ErrorNote error={save.error} />
      </form>
    </Side>
  )
}

import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Ban, Check, Copy, FileSignature, Link2, Plus, ShieldCheck, Trash2 } from 'lucide-react'
import { api } from '@/services/api'
import { brl, can } from '@/lib'
import { Box, Empty, ErrorNote, Field } from '@/components/Bits'
import { usePanel } from '@/pages/PanelPages'
import { Side } from '@/pages/pcp/common'

type Row = { id: number; number: string; version: number; status: string; status_label: string; total_cents: number; valid_until: string | null; project: { id: number; title: string } | null
  views: number; last_decision: { decision: string; name: string; at: string } | null; order: { id: number; code: string; status: string } | null }
type Stage = { label: string; bp: number; trigger: string; due_days?: number; due_on?: string | null }
type Detail = { quote: { id: number; number: string; version: number; status: string; status_label: string; total_cents: number; valid_until: string | null; delivery_days: number | null; warranty_text: string | null
    payment_terms: string | null; conditions: string | null; payment_methods: string[]; payment_schedule: Stage[]; content_hash: string | null; hash_ok: boolean }
  project: { id: number; title: string | null; validated: boolean }; links: { id: number; expires_at: string; revoked: boolean; views: number; last_viewed_at: string | null }[]
  decisions: { decision: string; version: number; name: string; document: string | null; via: string; message: string | null; ip: string | null; content_hash: string; at: string }[]
  order: { id: number; code: string; status: string; production_order: string | null; stages: { label: string; trigger_label: string; amount_cents: number; status: string }[] } | null
  contracts: { id: number; code: string; title: string; status: string; signed_at: string | null }[]; triggers: Record<string, string> }
type Tpl = { id: number; kind: string; kind_label: string; name: string; body: string; version: number; legal_review: string; reviewed_by: string | null; reviewed_at: string | null; active: boolean; fields: string[] }
type Ctr = { id: number; code: string; title: string; kind_label: string; status: string; quote_id: number | null; order_id: number | null; template_version: number; content_hash: string; body: string
  signer_name: string | null; signer_document: string | null; signer_ip: string | null; sent_at: string | null; signed_at: string | null; cancel_reason: string | null; incomplete: boolean }

const DEC: Record<string, [string, string]> = { approved: ['Aprovou', 'text-ok'], changes_requested: ['Pediu alteração', 'text-amber-700 dark:text-amber-300'], rejected: ['Recusou', 'text-alert'] }
const VIA: Record<string, string> = { link: 'pelo link', account: 'na conta', inperson: 'presencial' }
const CST: Record<string, [string, string]> = { draft: ['Rascunho', ''], sent: ['Enviado', 'border-sky-500 text-sky-700 dark:text-sky-300'], signed: ['Assinado', 'border-ok text-ok'], cancelled: ['Cancelado', 'opacity-60'] }
const when = (iso: string | null) => (iso ? new Date(iso).toLocaleString('pt-BR', { day: '2-digit', month: '2-digit', year: '2-digit', hour: '2-digit', minute: '2-digit' }) : '')

function useRefresh() {
  const qc = useQueryClient()
  return () => { void qc.invalidateQueries({ predicate: (q) => String(q.queryKey[0]).startsWith('mc-prop') }) }
}
function CopyBox({ url }: { url: string }) {
  const [ok, setOk] = useState(false)
  return <div className="flex gap-2 rounded-xl bg-ok/10 p-2"><input readOnly value={url} className="field min-h-9 text-xs" onFocus={(e) => e.target.select()} aria-label="Link" />
    <button type="button" onClick={() => { void navigator.clipboard?.writeText(url); setOk(true) }} className="btn-primary min-h-9 shrink-0 text-sm"><Copy size={14} /> {ok ? 'Copiado' : 'Copiar'}</button></div>
}

/** Propostas, contratos e modelos (ADR-079, seções 14 e 15). */
export function PanelProposals() {
  const { perms } = usePanel()
  const [tab, setTab] = useState<'propostas' | 'contratos' | 'modelos'>('propostas')
  if (!can(perms, 'quotes.manage')) return <Empty title="Seu acesso não inclui orçamentos e contratos." />
  return (
    <>
      <h2 className="text-xl font-black">Propostas e contratos</h2>
      <div role="tablist" className="flex flex-wrap gap-1">{([['propostas', 'Propostas'], ['contratos', 'Contratos'], ['modelos', 'Modelos de contrato']] as const).map(([t, l]) => <button key={t} role="tab" aria-selected={tab === t} onClick={() => setTab(t)} className={`chip ${tab === t ? 'chip-active' : ''}`}>{l}</button>)}</div>
      {tab === 'propostas' ? <QuotesTab /> : tab === 'contratos' ? <ContractsTab /> : <TemplatesTab />}
    </>
  )
}

function QuotesTab() {
  const { id } = usePanel()
  const [open, setOpen] = useState<number | null>(null)
  const r = useQuery({ queryKey: ['mc-prop-list', id], queryFn: () => api<{ data: Row[] }>(`/marceneiro/painel/${id}/propostas`) })
  return (
    <>
      <p className="text-sm muted">Crie o orçamento no projeto; aqui você define prazo, garantia e cronograma de pagamento, gera o link para o cliente aprovar e converte a proposta aprovada.</p>
      <ErrorNote error={r.error} />
      {r.data && !r.data.data.length && <Empty title="Nenhuma proposta ainda.">Gere um orçamento a partir de um projeto validado.</Empty>}
      <ul className="space-y-2">{r.data?.data.map((q) => <li key={q.id}><button type="button" onClick={() => setOpen(q.id)} className="surface flex w-full flex-wrap items-center gap-2 p-3 text-left hover:ring-2 hover:ring-wood/40">
        <b>{q.number} v{q.version}</b><span className="chip">{q.status_label}</span><span className="min-w-0 flex-1 truncate text-sm">{q.project?.title}</span>
        {q.last_decision && <span className={`text-sm font-bold ${DEC[q.last_decision.decision][1]}`}>{DEC[q.last_decision.decision][0]} · {q.last_decision.name}</span>}
        {q.views > 0 && <span className="text-xs muted">{q.views} visualização(ões)</span>}{q.order && <span className="text-xs">pedido {q.order.code}</span>}<b className="tabular-nums">{brl(q.total_cents)}</b></button></li>)}</ul>
      {open && <QuoteSide id={open} onClose={() => setOpen(null)} />}
    </>
  )
}

function QuoteSide({ id: qid, onClose }: { id: number; onClose: () => void }) {
  const { id } = usePanel()
  const refresh = useRefresh()
  const base = `/marceneiro/painel/${id}/propostas/${qid}`
  const r = useQuery({ queryKey: ['mc-prop-q', id, qid], queryFn: () => api<{ data: Detail }>(base) })
  const x = r.data?.data
  const [t, setT] = useState<{ delivery: string; warranty: string; terms: string; conditions: string; methods: string; schedule: Stage[] } | null>(null)
  const terms = t ?? (x ? { delivery: x.quote.delivery_days?.toString() ?? '', warranty: x.quote.warranty_text ?? '', terms: x.quote.payment_terms ?? '', conditions: x.quote.conditions ?? '',
    methods: x.quote.payment_methods.join(', '), schedule: x.quote.payment_schedule.length ? x.quote.payment_schedule : [{ label: 'Sinal', bp: 5000, trigger: 'approval' }, { label: 'Na entrega', bp: 5000, trigger: 'delivery' }] } : null)
  const [link, setLink] = useState<string | null>(null)
  const [signer, setSigner] = useState({ name: '', document: '' })
  const save = useMutation({ mutationFn: () => api(`${base}/condicoes`, { method: 'PUT', body: { delivery_days: terms!.delivery ? Number(terms!.delivery) : null, warranty_text: terms!.warranty || null,
    payment_terms: terms!.terms || null, conditions: terms!.conditions || null, payment_methods: terms!.methods.split(',').map((s) => s.trim()).filter(Boolean), payment_schedule: terms!.schedule } }), onSuccess: () => { setT(null); refresh() } })
  const mk = useMutation({ mutationFn: () => api<{ data: { url: string } }>(`${base}/link`, { method: 'POST', body: { days: 15 } }), onSuccess: (d) => { setLink(d.data.url); refresh() } })
  const revoke = useMutation({ mutationFn: (l: number) => api(`/marceneiro/painel/${id}/propostas/links/${l}/revogar`, { method: 'POST' }), onSuccess: refresh })
  const conv = useMutation({ mutationFn: (what: string) => api<{ data: Record<string, unknown> }>(`${base}/converter/${what}`, { method: 'POST', body: what === 'aceite-presencial' ? { signer_name: signer.name, signer_document: signer.document || null } : {} }), onSuccess: refresh })
  const gen = useMutation({ mutationFn: (tpl: number) => api<{ data: { code: string; missing: string[] } }>(`/marceneiro/painel/${id}/contratos`, { method: 'POST', body: { template_id: tpl, quote_id: qid } }), onSuccess: refresh })
  const tpls = useQuery({ queryKey: ['mc-prop-tpl', id], enabled: !!x?.order, queryFn: () => api<{ data: Tpl[] }>(`/marceneiro/painel/${id}/contratos/modelos`) })
  const sum = terms ? terms.schedule.reduce((s, x) => s + (Number(x.bp) || 0), 0) : 0
  const setStage = (i: number, p: Partial<Stage>) => setT({ ...terms!, schedule: terms!.schedule.map((s, k) => (k === i ? { ...s, ...p } : s)) })
  return (
    <Side title={x ? `${x.quote.number} v${x.quote.version}` : 'Proposta'} onClose={onClose} wide>
      <ErrorNote error={r.error} />
      {x && terms && <div className="space-y-4 text-sm">
        <p>{x.project.title} · <b>{brl(x.quote.total_cents)}</b> · {x.quote.status_label} · válida até {x.quote.valid_until?.split('-').reverse().join('/')}</p>
        {x.quote.content_hash && <p className={`text-xs ${x.quote.hash_ok ? 'muted' : 'font-bold text-alert'}`}>Conteúdo congelado no envio: {x.quote.content_hash.slice(0, 16)}{x.quote.hash_ok ? ' · confere' : ' · NÃO confere com o enviado'}</p>}
        <Box><h4 className="font-black">Condições</h4>{x.quote.status !== 'draft' && <p className="text-xs muted">Proposta enviada não muda: para outras condições, gere nova versão do orçamento no projeto.</p>}
          <fieldset disabled={x.quote.status !== 'draft'} className="mt-2 space-y-2">
            <div className="grid gap-2 sm:grid-cols-2"><Field label="Prazo de entrega (dias)"><input inputMode="numeric" value={terms.delivery} onChange={(e) => setT({ ...terms, delivery: e.target.value.replace(/\D/g, '') })} className="field" /></Field>
              <Field label="Formas de pagamento" hint="Separe por vírgula"><input value={terms.methods} onChange={(e) => setT({ ...terms, methods: e.target.value })} placeholder="Pix, cartão, boleto" className="field" /></Field></div>
            <Field label="Garantia"><input maxLength={500} value={terms.warranty} onChange={(e) => setT({ ...terms, warranty: e.target.value })} placeholder="Vazio = política da vitrine" className="field" /></Field>
            <Field label="Condições de pagamento"><input maxLength={500} value={terms.terms} onChange={(e) => setT({ ...terms, terms: e.target.value })} className="field" /></Field>
            <Field label="Condições comerciais"><textarea rows={3} maxLength={5000} value={terms.conditions} onChange={(e) => setT({ ...terms, conditions: e.target.value })} className="field" /></Field>
            <p className="font-bold">Cronograma de pagamento <span className={sum === 10000 ? 'text-ok' : 'text-alert'}>({(sum / 100).toLocaleString('pt-BR')}%)</span></p>
            {terms.schedule.map((s, i) => <div key={i} className="flex flex-wrap items-end gap-2">
              <input aria-label="Etapa" value={s.label} onChange={(e) => setStage(i, { label: e.target.value })} className="field min-w-32 flex-1" />
              <input aria-label="Percentual" inputMode="decimal" value={String(s.bp / 100).replace('.', ',')} onChange={(e) => setStage(i, { bp: Math.round(Number(e.target.value.replace(',', '.')) * 100) || 0 })} className="field w-20" />
              <select aria-label="Quando" value={s.trigger} onChange={(e) => setStage(i, { trigger: e.target.value })} className="field w-auto">{Object.entries(x.triggers).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select>
              {s.trigger === 'date' && <input type="date" aria-label="Data" value={s.due_on ?? ''} onChange={(e) => setStage(i, { due_on: e.target.value })} className="field w-auto" />}
              <button type="button" aria-label="Remover etapa" onClick={() => setT({ ...terms, schedule: terms.schedule.filter((_, k) => k !== i) })} className="p-2"><Trash2 size={16} /></button></div>)}
            <button type="button" onClick={() => setT({ ...terms, schedule: [...terms.schedule, { label: 'Parcela', bp: 0, trigger: 'date' }] })} className="text-xs underline"><Plus size={12} className="inline" /> etapa</button>
            {x.quote.status === 'draft' && <button type="button" onClick={() => save.mutate()} disabled={!t || save.isPending} className="btn-primary min-h-10">Salvar condições</button>}
          </fieldset><ErrorNote error={save.error} /></Box>

        {x.quote.status === 'sent' && <Box><h4 className="font-black"><Link2 size={16} className="inline" /> Link para o cliente</h4><p className="text-xs muted">Quem tiver o link vê a proposta (sem custos e margem) e pode aprovar, pedir alteração ou recusar. Vale até a validade.</p>
          {link ? <div className="mt-2"><CopyBox url={link} /><p className="mt-1 text-xs muted">Copie agora: por segurança o link não é mostrado de novo.</p></div> : <button type="button" onClick={() => mk.mutate()} className="btn-primary mt-2 min-h-10">Gerar link</button>}
          <ul className="mt-2 text-xs">{x.links.map((l) => <li key={l.id} className={l.revoked ? 'line-through opacity-60' : ''}>Link #{l.id} · vence {when(l.expires_at)} · {l.views} visualização(ões){l.last_viewed_at ? ` · última ${when(l.last_viewed_at)}` : ''}
            {!l.revoked && <button type="button" onClick={() => revoke.mutate(l.id)} className="ml-2 underline">revogar</button>}</li>)}</ul>
          <div className="mt-3 border-t border-black/5 pt-3 dark:border-white/10"><p className="font-bold">Aceite presencial</p><div className="mt-1 flex flex-wrap gap-2"><input placeholder="Nome de quem aceitou" value={signer.name} onChange={(e) => setSigner({ ...signer, name: e.target.value })} className="field min-w-40 flex-1" />
            <input placeholder="CPF/CNPJ (opcional)" value={signer.document} onChange={(e) => setSigner({ ...signer, document: e.target.value })} className="field w-44" />
            <button type="button" disabled={signer.name.trim().length < 3} onClick={() => conv.mutate('aceite-presencial')} className="btn-ghost min-h-11"><Check size={16} /> Registrar</button></div></div>
          <ErrorNote error={mk.error ?? revoke.error} /></Box>}

        {!!x.decisions.length && <Box><h4 className="font-black">Histórico de decisões</h4><ul className="mt-1 space-y-1">{x.decisions.map((d, i) => <li key={i}><b className={DEC[d.decision][1]}>{DEC[d.decision][0]}</b> · {d.name}{d.document ? ` (${d.document})` : ''} · {VIA[d.via] ?? d.via} · v{d.version} · {when(d.at)}{d.ip ? ` · IP ${d.ip}` : ''}
          <span className="block text-xs muted">código {d.content_hash.slice(0, 16)}{d.message ? ` · “${d.message}”` : ''}</span></li>)}</ul></Box>}

        {x.order && <Box><h4 className="font-black">Pedido {x.order.code}</h4>
          {!!x.order.stages.length && <ul className="mt-1">{x.order.stages.map((s, i) => <li key={i}>{s.label} · {brl(s.amount_cents)} · {s.trigger_label} · <b>{s.status === 'billed' ? 'cobrado' : s.status === 'cancelled' ? 'cancelado' : 'aguardando'}</b></li>)}</ul>}
          <div className="mt-2 flex flex-wrap gap-2">
            <button type="button" onClick={() => conv.mutate('ordem-de-producao')} disabled={!!x.order.production_order} className="btn-ghost min-h-10 text-sm">{x.order.production_order ? `Ordem ${x.order.production_order}` : 'Gerar ordem de produção'}</button>
            <button type="button" onClick={() => conv.mutate('reserva')} className="btn-ghost min-h-10 text-sm">Reservar chapas</button>
            <button type="button" onClick={() => conv.mutate('compras')} className="btn-ghost min-h-10 text-sm">Pedir o que falta</button>
            {!x.order.stages.length && !!x.quote.payment_schedule.length && <button type="button" onClick={() => conv.mutate('contas-a-receber')} className="btn-ghost min-h-10 text-sm">Gerar contas a receber</button>}
          </div>
          {conv.data && <pre className="mt-2 whitespace-pre-wrap rounded-xl bg-black/5 p-2 text-xs dark:bg-white/5">{JSON.stringify(conv.data.data, null, 1).replace(/[{}"[\]]/g, '').trim()}</pre>}
          <div className="mt-3 border-t border-black/5 pt-3 dark:border-white/10"><p className="font-bold"><FileSignature size={14} className="inline" /> Contrato</p>
            {x.contracts.map((c) => <p key={c.id}>{c.code} · {c.title} · <b>{CST[c.status][0]}</b></p>)}
            <div className="mt-1 flex flex-wrap gap-2">{tpls.data?.data.filter((t) => t.active).map((t) => <button key={t.id} type="button" onClick={() => gen.mutate(t.id)} className="chip">{t.kind_label}</button>)}</div>
            {gen.data && <p className="mt-1 text-xs">{gen.data.data.code} gerado{gen.data.data.missing.length ? `; complete em Contratos: ${gen.data.data.missing.join(', ')}` : '.'}</p>}</div>
          <ErrorNote error={conv.error ?? gen.error} /></Box>}
      </div>}
    </Side>
  )
}

function ContractsTab() {
  const { id } = usePanel()
  const refresh = useRefresh()
  const r = useQuery({ queryKey: ['mc-prop-ctr', id], queryFn: () => api<{ data: Ctr[] }>(`/marceneiro/painel/${id}/contratos`) })
  const [open, setOpen] = useState<Ctr | null>(null)
  const [body, setBody] = useState('')
  const [link, setLink] = useState<string | null>(null)
  const base = (c: Ctr) => `/marceneiro/painel/${id}/contratos/${c.id}`
  const save = useMutation({ mutationFn: () => api(base(open!), { method: 'PUT', body: { body } }), onSuccess: () => { setOpen({ ...open!, body, incomplete: /\[\[[a-z0-9_.]+ — preencher\]\]/.test(body) }); refresh() } })
  const send = useMutation({ mutationFn: () => api<{ data: { url: string } }>(`${base(open!)}/enviar`, { method: 'POST', body: { days: 15 } }), onSuccess: (d) => { setLink(d.data.url); setOpen({ ...open!, status: 'sent' }); refresh() } })
  const cancel = useMutation({ mutationFn: () => { const reason = window.prompt('Motivo do cancelamento:'); if (!reason || reason.trim().length < 5) throw new Error('Informe o motivo.'); return api(`${base(open!)}/cancelar`, { method: 'POST', body: { reason } }) }, onSuccess: () => { setOpen(null); refresh() } })
  const missing = (open?.body.match(/\[\[[a-z0-9_.]+ — preencher\]\]/g) ?? []).length
  return (
    <>
      <ErrorNote error={r.error} />
      {r.data && !r.data.data.length && <Empty title="Nenhum contrato.">Gere a partir de uma proposta aprovada (aba Propostas).</Empty>}
      <ul className="space-y-2">{r.data?.data.map((c) => <li key={c.id}><button type="button" onClick={() => { setOpen(c); setBody(c.body); setLink(null) }} className="surface flex w-full flex-wrap items-center gap-2 p-3 text-left hover:ring-2 hover:ring-wood/40">
        <b>{c.code}</b><span className={`chip ${CST[c.status][1]}`}>{CST[c.status][0]}</span><span className="min-w-0 flex-1 truncate text-sm">{c.title}</span>
        {c.incomplete && c.status === 'draft' && <span className="text-xs text-alert">campos a preencher</span>}{c.signed_at && <span className="text-xs">aceito por {c.signer_name} em {when(c.signed_at)}</span>}</button></li>)}</ul>
      {open && <Side title={`${open.code} — ${open.title}`} onClose={() => setOpen(null)} wide>
        <p className="text-xs muted">{open.kind_label} · modelo v{open.template_version} · código do texto {open.content_hash.slice(0, 16)}</p>
        {open.status === 'draft' ? <>
          {missing > 0 && <p className="mt-2 text-sm text-alert">{missing} campo(s) [[… — preencher]] no texto.</p>}
          <textarea rows={22} value={body} onChange={(e) => setBody(e.target.value)} className="field mt-2 font-mono text-xs" aria-label="Texto do contrato" />
          <div className="mt-2 flex flex-wrap gap-2"><button type="button" onClick={() => save.mutate()} disabled={body === open.body || save.isPending} className="btn-ghost min-h-10">Salvar texto</button>
            <button type="button" onClick={() => send.mutate()} disabled={body !== open.body || send.isPending} className="btn-primary min-h-10">Enviar para aceite</button></div>
        </> : <pre className="mt-2 max-h-[60vh] overflow-y-auto whitespace-pre-wrap rounded-xl bg-black/5 p-3 font-sans text-xs dark:bg-white/5">{open.body}</pre>}
        {open.status === 'sent' && !link && <button type="button" onClick={() => send.mutate()} className="btn-ghost mt-2 min-h-10">Gerar novo link</button>}
        {link && <div className="mt-2"><CopyBox url={link} /><p className="mt-1 text-xs muted">Copie agora: o link não é mostrado de novo.</p></div>}
        {open.signed_at && <p className="mt-2 text-sm">Aceito por <b>{open.signer_name}</b> ({open.signer_document}) em {when(open.signed_at)}{open.signer_ip ? ` · IP ${open.signer_ip}` : ''}.</p>}
        {open.status !== 'cancelled' && open.status !== 'signed' && <button type="button" onClick={() => cancel.mutate()} className="btn-ghost mt-3 min-h-10 text-sm"><Ban size={14} /> Cancelar contrato</button>}
        <ErrorNote error={save.error ?? send.error ?? cancel.error} />
      </Side>}
    </>
  )
}

function TemplatesTab() {
  const { id } = usePanel()
  const refresh = useRefresh()
  const r = useQuery({ queryKey: ['mc-prop-tpl', id], queryFn: () => api<{ data: Tpl[]; meta: { fields: string[]; esign: { note: string } } }>(`/marceneiro/painel/${id}/contratos/modelos`) })
  const [open, setOpen] = useState<Tpl | null>(null)
  const [body, setBody] = useState('')
  const save = useMutation({ mutationFn: () => api(`/marceneiro/painel/${id}/contratos/modelos/${open!.id}`, { method: 'PUT', body: { body } }), onSuccess: () => { setOpen(null); refresh() } })
  const review = useMutation({ mutationFn: (t: Tpl) => { const by = window.prompt('Quem revisou esta versão (nome e registro do advogado)?'); if (!by || by.trim().length < 3) throw new Error('Informe quem revisou.'); return api(`/marceneiro/painel/${id}/contratos/modelos/${t.id}/revisado`, { method: 'POST', body: { reviewed_by: by } }) }, onSuccess: refresh })
  return (
    <>
      <p className="rounded-xl border border-amber-500 p-3 text-sm">Os modelos são rascunhos iniciais, <b>sem valor de orientação jurídica</b>. Ajuste com seu advogado e marque a versão como revisada. {r.data?.meta.esign.note}</p>
      <ErrorNote error={r.error ?? review.error} />
      <div className="grid gap-3 md:grid-cols-2">{r.data?.data.map((t) => <Box key={t.id}><h3 className="font-black">{t.kind_label}</h3>
        <p className="text-xs">versão {t.version} · {t.legal_review === 'reviewed' ? <span className="text-ok"><ShieldCheck size={12} className="inline" /> revisado por {t.reviewed_by}</span> : <span className="text-alert">revisão jurídica pendente</span>}</p>
        <div className="mt-2 flex gap-2"><button type="button" onClick={() => { setOpen(t); setBody(t.body) }} className="btn-ghost min-h-9 text-sm">Editar</button>
          {t.legal_review !== 'reviewed' && <button type="button" onClick={() => review.mutate(t)} className="btn-ghost min-h-9 text-sm">Marcar revisado</button>}</div></Box>)}</div>
      {open && <Side title={`Modelo — ${open.kind_label}`} onClose={() => setOpen(null)} wide>
        <p className="text-xs muted">Campos que o sistema preenche: {r.data?.meta.fields.map((f) => `{{${f}}}`).join(' ')}. Salvar um texto diferente cria nova versão e volta para “revisão pendente”.</p>
        <textarea rows={24} value={body} onChange={(e) => setBody(e.target.value)} className="field mt-2 font-mono text-xs" aria-label="Texto do modelo" />
        <button type="button" onClick={() => save.mutate()} disabled={body === open.body || save.isPending} className="btn-primary mt-2 w-full">Salvar nova versão</button><ErrorNote error={save.error} />
      </Side>}
    </>
  )
}

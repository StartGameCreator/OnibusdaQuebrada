import { useState } from 'react'
import { useParams } from 'react-router'
import { useMutation, useQuery } from '@tanstack/react-query'
import { Check, MessageSquare, Printer, X } from 'lucide-react'
import { api } from '@/services/api'
import { brl } from '@/lib'
import { ErrorNote, Field } from '@/components/Bits'

type PubQuote = { quote: { number: string; version: number; status: string; status_label: string; commercial_mode_label: string; valid_until: string | null; total_cents: number; discount_cents: number
    items: { kind: string; description: string; quantity: number; unit: string; unit_price_cents: number; total_cents: number }[]; hidden_cents: number }
  project: { title: string | null; category: string | null; description: string | null; modules: { label: string; width: number | null; height: number | null; depth: number | null }[] }
  specs: { type: string | null; name: string; quantity: number | null; unit: string | null }[]
  terms: { delivery_days: number | null; warranty: string | null; payment_terms: string | null; conditions: string | null; payment_methods: string[]
    schedule: { label: string; bp: number; trigger_label: string; due_days: number; due_on: string | null; amount_cents: number }[] }
  company: { name: string | null; legal_name: string | null; document: string | null; email: string | null; city: string | null; logo: { url?: string; urls?: Record<string, string> } | null }
  content_hash: string | null; can_decide: boolean; expires_at: string; last_decision: { decision: string; name: string; at: string; version: number } | null }

const d = (iso: string | null) => (iso ? iso.slice(0, 10).split('-').reverse().join('/') : '')
const PRINT = `@media print { .no-print { display: none !important; } body { background: #fff !important; } .doc { box-shadow: none !important; border: 0 !important; } }`
const DEC: Record<string, string> = { approved: 'Aprovada', changes_requested: 'Alteração pedida', rejected: 'Recusada' }

function Shell({ children }: { children: React.ReactNode }) {
  return <main className="min-h-screen bg-mist px-3 py-6 text-ink dark:bg-[#141210] dark:text-paper"><style>{PRINT}</style><div className="doc mx-auto max-w-3xl rounded-2xl bg-white p-5 text-black shadow-xl sm:p-8">{children}</div></main>
}

/** Proposta pelo link (ADR-079): o cliente vê, imprime/salva em PDF e aprova, pede alteração ou recusa. */
export function PublicQuotePage() {
  const { token = '' } = useParams()
  const r = useQuery({ queryKey: ['pub-quote', token], retry: false, queryFn: () => api<{ data: PubQuote }>(`/marceneiro/proposta/${token}`) })
  const [mode, setMode] = useState<'approved' | 'changes_requested' | 'rejected' | null>(null)
  const [f, setF] = useState({ name: '', document: '', email: '', message: '', accept: false })
  const send = useMutation({ mutationFn: () => api<{ data: { decision: string; order_code: string | null } }>(`/marceneiro/proposta/${token}/decisao`, { method: 'POST', body: {
    decision: mode, name: f.name, document: f.document || null, email: f.email || null, message: f.message || null, accept: mode === 'approved' ? f.accept : undefined } }), onSuccess: () => { void r.refetch() } })
  if (r.error) return <Shell><h1 className="text-xl font-black">Proposta indisponível</h1><ErrorNote error={r.error} /></Shell>
  const x = r.data?.data
  if (!x) return <Shell><p>Carregando…</p></Shell>
  const q = x.quote
  const logo = x.company.logo?.urls ? Object.values(x.company.logo.urls)[0] : x.company.logo?.url
  return (
    <Shell>
      <header className="flex flex-wrap items-start gap-3 border-b border-black/10 pb-4">
        {logo && <img src={logo} alt="" className="size-14 rounded-xl object-cover" />}
        <div className="min-w-0 flex-1"><p className="text-lg font-black">{x.company.name}</p><p className="text-xs text-neutral-600">{[x.company.legal_name, x.company.document, x.company.city, x.company.email].filter(Boolean).join(' · ')}</p></div>
        <div className="text-right"><p className="text-xs uppercase text-neutral-500">Proposta</p><p className="font-black">{q.number} · versão {q.version}</p><p className="text-xs">válida até {d(q.valid_until)}</p></div>
      </header>
      <section className="mt-4"><h1 className="text-2xl font-black">{x.project.title}</h1><p className="text-sm text-neutral-600">{[x.project.category, q.commercial_mode_label].filter(Boolean).join(' · ')}</p>
        {x.project.description && <p className="mt-2 whitespace-pre-line text-sm">{x.project.description}</p>}
        {!!x.project.modules.length && <ul className="mt-2 text-sm">{x.project.modules.map((m, i) => <li key={i}>• {m.label}{m.width ? `: ${m.width} × ${m.height} × ${m.depth} mm (L × A × P)` : ''}</li>)}</ul>}</section>
      {!!x.specs.length && <section className="mt-4"><h2 className="font-black">Materiais e ferragens</h2><p className="text-sm">{x.specs.map((s) => s.name).join(' · ')}</p></section>}
      <section className="mt-4"><h2 className="font-black">Itens</h2><table className="mt-1 w-full text-sm"><tbody>
        {q.items.filter((i) => i.total_cents > 0).map((i, k) => <tr key={k} className="border-t border-black/10"><td className="py-1">{i.description}</td><td className="text-right tabular-nums">{brl(i.total_cents)}</td></tr>)}
        {q.hidden_cents > 0 && <tr className="border-t border-black/10"><td className="py-1">Serviços, administração e garantia</td><td className="text-right tabular-nums">{brl(q.hidden_cents)}</td></tr>}
        {q.discount_cents > 0 && <tr className="border-t border-black/10"><td className="py-1">Desconto</td><td className="text-right tabular-nums">−{brl(q.discount_cents)}</td></tr>}
        <tr className="border-t-2 border-black text-lg font-black"><td className="py-2">Total</td><td className="text-right">{brl(q.total_cents)}</td></tr></tbody></table></section>
      <section className="mt-4 grid gap-3 text-sm sm:grid-cols-2">
        {x.terms.delivery_days && <div><h3 className="font-bold">Prazo de entrega</h3><p>Até {x.terms.delivery_days} dias corridos após a aprovação.</p></div>}
        {x.terms.warranty && <div><h3 className="font-bold">Garantia</h3><p className="whitespace-pre-line">{x.terms.warranty}</p></div>}
        {(!!x.terms.payment_methods.length || x.terms.payment_terms) && <div><h3 className="font-bold">Pagamento</h3><p>{x.terms.payment_methods.join(', ')}</p>{x.terms.payment_terms && <p>{x.terms.payment_terms}</p>}</div>}
        {!!x.terms.schedule.length && <div><h3 className="font-bold">Cronograma de pagamento</h3><ul>{x.terms.schedule.map((s, i) => <li key={i}>{s.label}: <b>{brl(s.amount_cents)}</b> ({(s.bp / 100).toLocaleString('pt-BR')}% · {s.trigger_label}{s.due_on ? ` ${d(s.due_on)}` : ''}{s.due_days ? `, em até ${s.due_days} dias` : ''})</li>)}</ul></div>}
      </section>
      {x.terms.conditions && <section className="mt-3 text-sm"><h3 className="font-bold">Condições comerciais</h3><p className="whitespace-pre-line">{x.terms.conditions}</p></section>}
      <p className="mt-4 text-[11px] text-neutral-500">Código de verificação do conteúdo: {x.content_hash?.slice(0, 16) ?? '—'} · Documento sem valor fiscal.</p>

      {x.last_decision && <p className="mt-4 rounded-xl bg-neutral-100 p-3 text-sm"><b>{DEC[x.last_decision.decision]}</b> por {x.last_decision.name} em {new Date(x.last_decision.at).toLocaleString('pt-BR')} (versão {x.last_decision.version}).</p>}
      {send.data && <p className="mt-3 rounded-xl bg-green-100 p-3 text-sm text-green-900">{send.data.data.decision === 'approved' ? `Proposta aprovada. Pedido ${send.data.data.order_code} registrado — a marcenaria vai falar com você.` : 'Resposta enviada à marcenaria.'}</p>}

      <div className="no-print mt-5 flex flex-wrap gap-2">
        <button type="button" onClick={() => window.print()} className="btn-ghost min-h-11"><Printer size={16} /> Imprimir ou salvar PDF</button>
        {x.can_decide && !send.data && <>
          <button type="button" onClick={() => setMode('approved')} className="btn-primary min-h-11"><Check size={16} /> Aprovar</button>
          <button type="button" onClick={() => setMode('changes_requested')} className="btn-ghost min-h-11"><MessageSquare size={16} /> Pedir alteração</button>
          <button type="button" onClick={() => setMode('rejected')} className="btn-ghost min-h-11"><X size={16} /> Recusar</button></>}
      </div>
      {mode && x.can_decide && !send.data && <form onSubmit={(e) => { e.preventDefault(); send.mutate() }} className="no-print mt-4 space-y-3 rounded-2xl border border-black/10 p-4">
        <p className="font-black">{mode === 'approved' ? 'Aprovar esta proposta' : mode === 'changes_requested' ? 'O que você quer mudar?' : 'Recusar a proposta'}</p>
        <Field label="Seu nome completo"><input required minLength={3} maxLength={120} value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} className="field" autoComplete="name" /></Field>
        {mode === 'approved' && <Field label="CPF ou CNPJ" hint="Guardamos só mascarado, para registrar quem aprovou"><input required inputMode="numeric" value={f.document} onChange={(e) => setF({ ...f, document: e.target.value })} className="field" /></Field>}
        <Field label="E-mail (opcional)"><input type="email" value={f.email} onChange={(e) => setF({ ...f, email: e.target.value })} className="field" autoComplete="email" /></Field>
        {mode !== 'approved' && <Field label={mode === 'changes_requested' ? 'Alterações' : 'Motivo (opcional)'}><textarea required={mode === 'changes_requested'} rows={3} maxLength={2000} value={f.message} onChange={(e) => setF({ ...f, message: e.target.value })} className="field" /></Field>}
        {mode === 'approved' && <label className="flex items-start gap-2 text-sm"><input type="checkbox" className="mt-1" checked={f.accept} onChange={(e) => setF({ ...f, accept: e.target.checked })} />
          <span>Li e aprovo a proposta {q.number} versão {q.version}, no valor de {brl(q.total_cents)}. Sei que ficam registrados meu nome, documento, data, hora e endereço de internet.</span></label>}
        <button disabled={send.isPending || (mode === 'approved' && !f.accept)} className="btn-primary w-full">Enviar</button><ErrorNote error={send.error} />
      </form>}
    </Shell>
  )
}

/** Contrato pelo link: leitura, impressão e aceite eletrônico simples. */
export function PublicContractPage() {
  const { token = '' } = useParams()
  const r = useQuery({ queryKey: ['pub-contract', token], retry: false, queryFn: () => api<{ data: { code: string; title: string; body: string; content_hash: string; status: string; company: string | null; signed: { name: string; document: string; at: string } | null } }>(`/marceneiro/contrato/${token}`) })
  const [f, setF] = useState({ name: '', document: '', accept: false })
  const sign = useMutation({ mutationFn: () => api(`/marceneiro/contrato/${token}/assinar`, { method: 'POST', body: f }), onSuccess: () => { void r.refetch() } })
  if (r.error) return <Shell><h1 className="text-xl font-black">Contrato indisponível</h1><ErrorNote error={r.error} /></Shell>
  const x = r.data?.data
  if (!x) return <Shell><p>Carregando…</p></Shell>
  return (
    <Shell>
      <p className="text-xs uppercase text-neutral-500">{x.company} · {x.code}</p>
      <h1 className="text-xl font-black">{x.title}</h1>
      <pre className="mt-4 whitespace-pre-wrap font-sans text-sm leading-relaxed">{x.body}</pre>
      <p className="mt-4 text-[11px] text-neutral-500">Código de verificação do texto: {x.content_hash.slice(0, 16)}</p>
      {x.signed && <p className="mt-3 rounded-xl bg-green-100 p-3 text-sm text-green-900">Aceito eletronicamente por {x.signed.name} ({x.signed.document}) em {new Date(x.signed.at).toLocaleString('pt-BR')}.</p>}
      <div className="no-print mt-4"><button type="button" onClick={() => window.print()} className="btn-ghost min-h-11"><Printer size={16} /> Imprimir ou salvar PDF</button></div>
      {x.status === 'sent' && <form onSubmit={(e) => { e.preventDefault(); sign.mutate() }} className="no-print mt-4 space-y-3 rounded-2xl border border-black/10 p-4">
        <p className="font-black">Aceite eletrônico</p>
        <Field label="Nome completo"><input required minLength={3} maxLength={120} value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} className="field" /></Field>
        <Field label="CPF ou CNPJ"><input required inputMode="numeric" value={f.document} onChange={(e) => setF({ ...f, document: e.target.value })} className="field" /></Field>
        <label className="flex items-start gap-2 text-sm"><input type="checkbox" className="mt-1" checked={f.accept} onChange={(e) => setF({ ...f, accept: e.target.checked })} /><span>Li e aceito este contrato. Ficam registrados nome, documento, data, hora, endereço de internet e o código do texto.</span></label>
        <button disabled={!f.accept || sign.isPending} className="btn-primary w-full">Aceitar contrato</button><ErrorNote error={sign.error} />
      </form>}
    </Shell>
  )
}

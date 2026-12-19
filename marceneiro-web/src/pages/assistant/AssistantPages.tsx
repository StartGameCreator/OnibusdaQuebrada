import { useEffect, useRef, useState } from 'react'
import { Link } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Bell, Bot, CheckCheck, Send, Sparkles, Zap } from 'lucide-react'
import { api } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { can, dateTime } from '@/lib'
import { Box, Empty, ErrorNote, Field, LoginHint, Page } from '@/components/Bits'
import { usePanel } from '@/pages/PanelPages'

type Answer = { tool: string | null; tool_label?: string; answer: string; mode: string; period?: { from: string; to: string } | null; examples?: string[]
  table?: { columns: string[]; rows: (string | number | null)[][] }; link?: string; choices?: { label: string; question: string }[] }
type Meta = { tools: { tool: string; label: string }[]; examples: string[]; ai_connected: boolean; history: { question: string; tool: string | null; status: string; at: string }[] }
type Turn = { q: string; a?: Answer; error?: unknown }

/** Assistente do ERP (ADR-082): pergunta → uma ferramenta fechada → resposta com os dados do sistema. */
export function PanelAssistant() {
  const { id } = usePanel()
  const meta = useQuery({ queryKey: ['mc-assistant', id], queryFn: () => api<{ data: Meta }>(`/marceneiro/painel/${id}/assistente`) })
  const [q, setQ] = useState('')
  const [ai, setAi] = useState(false)
  const [turns, setTurns] = useState<Turn[]>([])
  const end = useRef<HTMLDivElement>(null)
  const ask = useMutation({ mutationFn: (question: string) => api<{ data: Answer }>(`/marceneiro/painel/${id}/assistente`, { method: 'POST', body: { question, mode: ai ? 'ai' : 'rules' } }),
    onMutate: (question) => setTurns((t) => [...t, { q: question }]),
    onSuccess: (x) => setTurns((t) => t.map((u, i) => (i === t.length - 1 ? { ...u, a: x.data } : u))),
    onError: (e) => setTurns((t) => t.map((u, i) => (i === t.length - 1 ? { ...u, error: e } : u))) })
  useEffect(() => { end.current?.scrollIntoView({ behavior: 'smooth', block: 'end' }) }, [turns])
  const send = (text: string) => { const s = text.trim(); if (s.length >= 3 && !ask.isPending) { ask.mutate(s); setQ('') } }
  const m = meta.data?.data
  return (
    <>
      <h2 className="flex items-center gap-2 text-xl font-black"><Bot size={22} /> Assistente</h2>
      <p className="text-sm opacity-80">Pergunte sobre a sua marcenaria. As respostas saem dos dados do sistema, com o seu acesso — o assistente só consulta, nunca altera nada.</p>
      <ErrorNote error={meta.error} />
      {!turns.length && m && <Box tour="assistant-examples"><p className="text-sm font-bold">Experimente:</p>
        <div className="mt-2 flex flex-wrap gap-1">{m.examples.map((e) => <button key={e} type="button" onClick={() => send(e)} className="chip text-left">{e}</button>)}</div>
        <p className="mt-3 text-xs opacity-70">Você consegue perguntar sobre: {m.tools.map((t) => t.label.toLowerCase()).join(', ') || 'nada ainda — peça acesso à gestão'}.</p></Box>}
      <div className="space-y-3" aria-live="polite">{turns.map((t, i) => <div key={i} className="space-y-2">
        <p className="ml-auto w-fit max-w-[85%] rounded-2xl rounded-br-sm bg-ink px-3 py-2 text-sm text-paper dark:bg-brand dark:text-ink">{t.q}</p>
        {t.error ? <ErrorNote error={t.error} /> : !t.a ? <p className="text-sm opacity-60">Consultando…</p> : <AnswerCard a={t.a} onAsk={send} />}
      </div>)}<div ref={end} /></div>
      <form onSubmit={(e) => { e.preventDefault(); send(q) }} className="sticky bottom-2 z-10 surface flex flex-wrap items-center gap-2 p-2 shadow-lg" data-tour="assistant-input">
        <input value={q} onChange={(e) => setQ(e.target.value)} maxLength={500} placeholder="Ex.: quanto faturei no mês passado?" className="field min-w-0 flex-1" aria-label="Pergunta" />
        <button disabled={ask.isPending || q.trim().length < 3} className="btn-primary" aria-label="Perguntar"><Send size={18} /></button>
        <label className={`flex w-full items-center gap-2 text-xs ${m?.ai_connected ? '' : 'opacity-60'}`}><input type="checkbox" checked={ai} disabled={!m?.ai_connected} onChange={(e) => setAi(e.target.checked)} />
          <Sparkles size={14} /> Entender com IA (Gemini da sua conta){!m?.ai_connected && ' — conecte na área de IA da Daquebrada'}. A IA só escolhe a consulta; os números vêm do sistema.</label>
      </form>
      {m && m.history.length > 0 && !turns.length && <details className="text-sm"><summary className="cursor-pointer opacity-80">Perguntas recentes</summary>
        <ul className="mt-1 space-y-0.5">{m.history.map((h, i) => <li key={i}><button type="button" onClick={() => send(h.question)} className="underline">{h.question}</button> <span className="text-xs opacity-60">{dateTime(h.at)}</span></li>)}</ul></details>}
    </>
  )
}

function AnswerCard({ a, onAsk }: { a: Answer; onAsk: (q: string) => void }) {
  return (
    <Box className="space-y-2">
      {a.tool_label && <p className="text-xs font-bold uppercase tracking-wide opacity-60">{a.tool_label}{a.mode === 'ai' ? ' · entendido pela IA' : ''}</p>}
      <p>{a.answer}</p>
      {a.examples && <div className="flex flex-wrap gap-1">{a.examples.map((e) => <button key={e} type="button" onClick={() => onAsk(e)} className="chip text-left">{e}</button>)}</div>}
      {a.choices && a.choices.length > 0 && <div className="flex flex-wrap gap-1">{a.choices.map((c) => <button key={c.label} type="button" onClick={() => onAsk(c.question)} className="chip">{c.label}</button>)}</div>}
      {a.table && a.table.rows.length > 0 && <div className="overflow-x-auto"><table className="w-full min-w-[420px] text-sm [&_td]:py-1 [&_td]:pr-3 [&_th]:pr-3"><thead><tr className="text-left text-xs opacity-70">{a.table.columns.map((c) => <th key={c}>{c}</th>)}</tr></thead>
        <tbody>{a.table.rows.map((r, i) => <tr key={i} className="border-t border-black/5 dark:border-white/10">{r.map((c, j) => <td key={j} className={typeof c === 'number' ? 'tabular-nums' : ''}>{c ?? '—'}</td>)}</tr>)}</tbody></table></div>}
      {a.link && <Link to={a.link} className="chip w-fit">Abrir a tela</Link>}
    </Box>
  )
}

type AutoCfg = { settings: { enabled: Record<string, boolean>; installment_days: number; warranty_days: number }; catalog: Record<string, { label: string; audience: string }> }

/** Avisos automáticos (seção 33): liga/desliga e antecedência. */
export function PanelAutomations() {
  const { id, perms } = usePanel()
  const qc = useQueryClient()
  const r = useQuery({ queryKey: ['mc-automations', id], queryFn: () => api<{ data: AutoCfg }>(`/marceneiro/painel/${id}/automacoes`), enabled: can(perms, 'workshop.edit') })
  const save = useMutation({ mutationFn: (body: object) => api(`/marceneiro/painel/${id}/automacoes`, { method: 'PUT', body }), onSuccess: () => qc.invalidateQueries({ queryKey: ['mc-automations', id] }) })
  if (!can(perms, 'workshop.edit')) return <Empty title="Só quem edita a empresa configura os avisos." />
  const d = r.data?.data
  return (
    <>
      <h2 className="flex items-center gap-2 text-xl font-black"><Zap size={22} /> Avisos automáticos</h2>
      <p className="text-sm opacity-80">Vão para a caixa de avisos (sino) de quem precisa saber, cada um uma vez só. WhatsApp só com provedor e consentimento.</p>
      <ErrorNote error={r.error ?? save.error} />
      {d && <Box className="space-y-2">
        <ul className="divide-y divide-black/5 dark:divide-white/10">{Object.entries(d.catalog).map(([k, c]) => <li key={k} className="flex items-center gap-3 py-2">
          <div className="min-w-0 flex-1"><p className="font-bold">{c.label}</p><p className="text-xs opacity-70">Para: {c.audience}</p></div>
          <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={d.settings.enabled[k]} onChange={(e) => save.mutate({ enabled: { [k]: e.target.checked } })} className="h-5 w-5" /> {d.settings.enabled[k] ? 'Ligado' : 'Desligado'}</label></li>)}</ul>
        <div className="grid gap-2 border-t border-black/10 pt-3 sm:grid-cols-2 dark:border-white/10">
          <Field label="Avisar parcela com quantos dias de antecedência" className="min-w-0"><input type="number" min={1} max={30} defaultValue={d.settings.installment_days} onBlur={(e) => save.mutate({ installment_days: Number(e.target.value) })} className="field" /></Field>
          <Field label="Avisar fim da garantia com quantos dias" className="min-w-0"><input type="number" min={1} max={120} defaultValue={d.settings.warranty_days} onBlur={(e) => save.mutate({ warranty_days: Number(e.target.value) })} className="field" /></Field>
        </div>
        <p className="text-xs opacity-70">Avisos por data rodam todo dia às 7h10. Os de evento (orçamento, pagamento, produção, entrega) saem na hora.</p>
      </Box>}
    </>
  )
}

type Inbox = { unread: number; items: { id: number; event: string; title: string; body: string | null; link: string | null; read: boolean; at: string }[] }

/** Caixa de avisos (marcenaria e cliente). */
export function InboxPage() {
  const token = useAuthStore((s) => s.token)
  const qc = useQueryClient()
  const r = useQuery({ queryKey: ['mcq-inbox', 'all'], queryFn: () => api<{ data: Inbox }>('/marceneiro/avisos'), enabled: !!token })
  const read = useMutation({ mutationFn: (ids?: number[]) => api('/marceneiro/avisos/lidos', { method: 'POST', body: { ids: ids ?? null } }), onSuccess: () => qc.invalidateQueries({ queryKey: ['mcq-inbox'] }) })
  if (!token) return <Page title="Avisos"><LoginHint /></Page>
  const d = r.data?.data
  return (
    <Page title="Avisos" actions={d?.unread ? <button type="button" onClick={() => read.mutate(undefined)} className="chip"><CheckCheck size={14} /> Marcar todos como lidos</button> : undefined}>
      <ErrorNote error={r.error ?? read.error} />
      {d && !d.items.length && <Empty title="Nenhum aviso por enquanto." />}
      <ul className="space-y-2">{d?.items.map((n) => <li key={n.id}>
        <Link to={n.link ?? '#'} onClick={() => { if (!n.read) read.mutate([n.id]) }} className={`surface flex gap-3 p-3 hover:ring-2 hover:ring-wood/40 ${n.read ? 'opacity-70' : ''}`}>
          <Bell size={18} className={`mt-0.5 shrink-0 ${n.read ? '' : 'text-wood'}`} />
          <div className="min-w-0 flex-1"><p className="font-bold">{n.title}{!n.read && <span className="ml-2 inline-block h-2 w-2 rounded-full bg-alert align-middle" aria-label="novo" />}</p>{n.body && <p className="text-sm">{n.body}</p>}
            <p className="text-xs opacity-60">{dateTime(n.at)}</p></div></Link></li>)}</ul>
    </Page>
  )
}

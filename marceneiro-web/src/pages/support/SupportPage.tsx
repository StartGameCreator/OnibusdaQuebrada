import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Headset, Plus } from 'lucide-react'
import { api } from '@/services/api'
import { Box, Empty, ErrorNote, Field } from '@/components/Bits'
import { usePanel } from '@/pages/PanelPages'
import { Side, when } from '@/pages/pcp/common'

type T = { id: number; code: string; category_label: string; subject: string; status: string; last_message_at: string; messages?: { body: string; from_platform: boolean; user: string; at: string }[] }
const ST: Record<string, [string, string]> = { open: ['Aguardando a plataforma', 'border-amber-500 text-amber-700 dark:text-amber-300'], answered: ['Respondido', 'border-ok text-ok'],
  waiting: ['Aguardando você', 'border-sky-500 text-sky-700 dark:text-sky-300'], closed: ['Encerrado', 'opacity-60'] }

/** Suporte da plataforma (ADR-085): a marcenaria fala com a equipe do Marceneiros da Quebrada. */
export function PanelSupport() {
  const { id } = usePanel()
  const qc = useQueryClient()
  const r = useQuery({ queryKey: ['mc-support', id], queryFn: () => api<{ data: { categories: Record<string, string>; tickets: T[] } }>(`/marceneiro/painel/${id}/suporte`) })
  const [open, setOpen] = useState<number | null>(null)
  const [f, setF] = useState<{ category: string; subject: string; body: string } | null>(null)
  const create = useMutation({ mutationFn: () => api<{ data: { id: number } }>(`/marceneiro/painel/${id}/suporte`, { method: 'POST', body: f }), onSuccess: (x) => { setF(null); setOpen(x.data.id); void qc.invalidateQueries({ queryKey: ['mc-support', id] }) } })
  return (
    <>
      <div className="flex flex-wrap items-center gap-2"><h2 className="flex items-center gap-2 text-xl font-black"><Headset size={22} /> Suporte da plataforma</h2>
        <button type="button" onClick={() => setF({ category: 'bug', subject: '', body: '' })} className="btn-primary ml-auto"><Plus size={16} /> Abrir chamado</button></div>
      <p className="text-sm opacity-80">Dúvida, problema ou pedido sobre o sistema. A equipe do Marceneiros da Quebrada responde por aqui e você recebe o aviso no sino. A plataforma não acessa os seus dados sem você pedir.</p>
      <ErrorNote error={r.error} />
      {f && <Box><form onSubmit={(e) => { e.preventDefault(); create.mutate() }} className="space-y-2">
        <Field label="Assunto"><select value={f.category} onChange={(e) => setF({ ...f, category: e.target.value })} className="field">{Object.entries(r.data?.data.categories ?? {}).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select></Field>
        <Field label="Título"><input required minLength={5} maxLength={160} value={f.subject} onChange={(e) => setF({ ...f, subject: e.target.value })} className="field" /></Field>
        <Field label="Conte o que aconteceu"><textarea required minLength={10} maxLength={4000} rows={5} value={f.body} onChange={(e) => setF({ ...f, body: e.target.value })} className="field py-2" placeholder="O que você fez, o que esperava e o que apareceu. Não mande senha." /></Field>
        <ErrorNote error={create.error} /><div className="flex gap-2"><button disabled={create.isPending} className="btn-primary">Enviar</button><button type="button" onClick={() => setF(null)} className="chip">Cancelar</button></div></form></Box>}
      {r.data && !r.data.data.tickets.length && !f && <Empty title="Nenhum chamado." />}
      <ul className="space-y-2">{r.data?.data.tickets.map((t) => <li key={t.id}><button type="button" onClick={() => setOpen(t.id)} className="surface flex w-full min-w-0 flex-wrap items-center gap-2 p-3 text-left hover:ring-2 hover:ring-wood/40">
        <div className="min-w-0 flex-1"><p className="truncate font-bold">{t.subject}</p><p className="text-xs opacity-70">{t.code} · {t.category_label} · {when(t.last_message_at)}</p></div>
        <span className={`chip ${ST[t.status]?.[1] ?? ''}`}>{ST[t.status]?.[0] ?? t.status}</span></button></li>)}</ul>
      {open && <Side title="Chamado de suporte" onClose={() => setOpen(null)} wide><Thread tid={open} /></Side>}
    </>
  )
}

function Thread({ tid }: { tid: number }) {
  const { id } = usePanel()
  const qc = useQueryClient()
  const key = ['mc-support-t', id, tid]
  const r = useQuery({ queryKey: key, queryFn: () => api<{ data: T }>(`/marceneiro/painel/${id}/suporte/${tid}`) })
  const [body, setBody] = useState('')
  const reply = useMutation({ mutationFn: (close: boolean) => api(`/marceneiro/painel/${id}/suporte/${tid}`, { method: 'POST', body: { body: body || null, close } }),
    onSuccess: () => { setBody(''); void qc.invalidateQueries({ queryKey: key }); void qc.invalidateQueries({ queryKey: ['mc-support', id] }) } })
  if (!r.data) return <ErrorNote error={r.error} />
  const t = r.data.data
  return (
    <div className="space-y-3">
      <p className="font-black">{t.subject} <span className="text-xs font-normal opacity-70">{t.code}</span></p>
      <ol className="space-y-2">{t.messages?.map((m, i) => <li key={i} className={`rounded-xl p-3 text-sm ${m.from_platform ? 'bg-brand/20' : 'bg-black/5 dark:bg-white/10'}`}>
        <p className="text-xs opacity-70">{m.user} · {when(m.at)}</p><p className="whitespace-pre-line">{m.body}</p></li>)}</ol>
      {t.status !== 'closed' ? <form onSubmit={(e) => { e.preventDefault(); if (body.trim()) reply.mutate(false) }} className="space-y-2">
        <textarea value={body} onChange={(e) => setBody(e.target.value)} rows={3} maxLength={4000} className="field py-2" placeholder="Responder" aria-label="Resposta" />
        <div className="flex gap-2"><button disabled={reply.isPending || !body.trim()} className="btn-primary">Enviar</button><button type="button" onClick={() => reply.mutate(true)} className="chip">Encerrar chamado</button></div>
        <ErrorNote error={reply.error} /></form> : <p className="text-sm opacity-70">Chamado encerrado.</p>}
    </div>
  )
}

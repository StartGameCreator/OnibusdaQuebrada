import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { MessageSquareText, Trash2 } from 'lucide-react'
import { api } from '@/services/api'
import { ErrorNote } from '@/components/Bits'

type C = { id: number; body: string; user: string; mine: boolean; at: string; can_delete: boolean }

/** Comentários internos da equipe (ADR-084): projeto, pedido ou ordem de produção. Não aparecem para o cliente. */
export function Comments({ w, type, id }: { w: number | string; type: 'project' | 'order' | 'production_order'; id: number }) {
  const qc = useQueryClient()
  const key = ['mc-comments', w, type, id]
  const r = useQuery({ queryKey: key, queryFn: () => api<{ data: C[] }>(`/marceneiro/painel/${w}/comentarios/${type}/${id}`) })
  const [body, setBody] = useState('')
  const add = useMutation({ mutationFn: () => api(`/marceneiro/painel/${w}/comentarios/${type}/${id}`, { method: 'POST', body: { body } }), onSuccess: () => { setBody(''); void qc.invalidateQueries({ queryKey: key }) } })
  const del = useMutation({ mutationFn: (c: number) => api(`/marceneiro/painel/${w}/comentarios/${c}`, { method: 'DELETE' }), onSuccess: () => qc.invalidateQueries({ queryKey: key }) })
  return (
    <section aria-label="Comentários da equipe">
      <h4 className="flex items-center gap-2 font-black"><MessageSquareText size={18} /> Comentários da equipe</h4>
      <ul className="mt-2 space-y-2 text-sm">{r.data?.data.map((c) => <li key={c.id} className={`rounded-xl p-2 ${c.mine ? 'bg-brand/20' : 'bg-black/5 dark:bg-white/10'}`}>
        <p className="text-xs opacity-70">{c.user} · {new Date(c.at).toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short' })}
          {c.can_delete && <button type="button" aria-label="Apagar comentário" onClick={() => del.mutate(c.id)} className="float-right opacity-60 hover:opacity-100"><Trash2 size={14} /></button>}</p>
        <p className="whitespace-pre-line">{c.body}</p></li>)}</ul>
      {r.data && !r.data.data.length && <p className="mt-1 text-sm opacity-70">Nenhum comentário. Use @Nome para avisar alguém da equipe.</p>}
      <form onSubmit={(e) => { e.preventDefault(); if (body.trim()) add.mutate() }} className="mt-2 flex gap-1">
        <textarea value={body} onChange={(e) => setBody(e.target.value)} rows={2} maxLength={2000} placeholder="Escreva para a equipe (o cliente não vê)" className="field py-2" aria-label="Comentário" />
        <button disabled={add.isPending || !body.trim()} className="btn-primary self-end">Enviar</button></form>
      <ErrorNote error={r.error ?? add.error ?? del.error} />
    </section>
  )
}

import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { api } from '@/services/api'
import type { Managed, Review } from '@/services/types'
import { ReportButton, ReviewItem } from '@/components/Reviews'
import { InnerRating } from '@/components/Stars'
import { Empty, ErrorNote, Field, Spinner } from '@/components/Ui'
import { base } from './shared'

type Rows = { data: Review[]; meta: { total: number; page: number; last: number } }

export function ReviewsTab({ w }: { w: Managed }) {
  const [page, setPage] = useState(1)
  const q = useQuery({ queryKey: ['panel-reviews', w.id, page], queryFn: () => api<Rows>(`${base(w.id)}/avaliacoes?page=${page}`) })
  if (q.isLoading) return <Spinner />
  if (q.error || !q.data) return <ErrorNote error={q.error} />
  if (!q.data.meta.total) return <Empty title="Nenhuma avaliação ainda">Quando concluir um atendimento marcado pelo site, o cliente recebe o convite para avaliar.</Empty>
  return (
    <div className="surface px-5"><p className="pt-5"><InnerRating w={w} long /></p><ul className="divide-y divide-line">{q.data.data.map((r) => <ReviewItem key={r.id} r={{ ...r, reply: null }}>{r.hidden && <p className="mt-1 text-sm font-semibold text-alert">Fora do ar, em análise pela equipe.</p>}<Reply w={w} r={r} page={page} /><ReportButton slug={w.slug} target="review" id={r.id} /></ReviewItem>)}</ul>
      {q.data.meta.last > 1 && <nav aria-label="Páginas" className="flex items-center gap-3 pb-5"><button type="button" disabled={page <= 1} onClick={() => setPage(page - 1)} className="btn-line btn-sm">Anterior</button><span className="text-sm">{page} de {q.data.meta.last}</span><button type="button" disabled={page >= q.data.meta.last} onClick={() => setPage(page + 1)} className="btn-line btn-sm">Próxima</button></nav>}</div>
  )
}

function Reply({ w, r, page }: { w: Managed; r: Review; page: number }) {
  const qc = useQueryClient()
  const [text, setText] = useState(r.reply ?? ''); const [open, setOpen] = useState(false)
  const save = useMutation({ mutationFn: (reply: string | null) => api(`${base(w.id)}/avaliacoes/${r.id}/resposta`, { method: 'PUT', body: { reply } }), onSuccess: () => { setOpen(false); void qc.invalidateQueries({ queryKey: ['panel-reviews', w.id, page] }) } })
  if (!open) return r.reply ? <div className="mt-3 max-w-prose rounded-xl bg-mist p-4 text-sm"><b>Sua resposta</b><p className="mt-1 whitespace-pre-line">{r.reply}</p><button type="button" onClick={() => setOpen(true)} className="mt-1 min-h-10 font-semibold underline">Editar</button></div> : <button type="button" onClick={() => setOpen(true)} className="btn-line btn-sm mr-3 mt-3">Responder</button>
  return <form onSubmit={(e) => { e.preventDefault(); save.mutate(text.trim() || null) }} className="mt-3 max-w-prose space-y-2"><Field label="Resposta pública"><textarea rows={3} maxLength={1000} value={text} onChange={(e) => setText(e.target.value)} className="field" /></Field>{save.error && <ErrorNote error={save.error} />}<div className="flex gap-2"><button disabled={save.isPending} className="btn-dark btn-sm">Publicar resposta</button><button type="button" onClick={() => setOpen(false)} className="btn-line btn-sm">Voltar</button></div></form>
}

interface Member { id: number; name: string | null; email: string; role: string; role_label: string; status: string }
export function TeamTab({ w }: { w: Managed }) {
  const qc = useQueryClient()
  const key = ['team', w.id]
  const q = useQuery({ queryKey: key, queryFn: () => api<{ data: Member[] }>(`${base(w.id)}/equipe`) })
  const [email, setEmail] = useState(''); const [role, setRole] = useState('attendant')
  const add = useMutation({ mutationFn: () => api<{ data: Member[] }>(`${base(w.id)}/equipe`, { method: 'POST', body: { email, role } }), onSuccess: (r) => { qc.setQueryData(key, r); setEmail('') } })
  const del = useMutation({ mutationFn: (id: number) => api<{ data: Member[] }>(`${base(w.id)}/equipe/${id}`, { method: 'DELETE' }), onSuccess: (r) => qc.setQueryData(key, r) })
  if (q.isLoading) return <Spinner />
  return (
    <div className="space-y-5">
      <form onSubmit={(e) => { e.preventDefault(); add.mutate() }} className="surface p-5"><h2 className="display text-xl">Convidar</h2><p className="mt-1 text-sm text-muted">A pessoa entra com a conta Google deste e-mail e aceita o convite no painel. O gerente cuida de tudo, menos da equipe e da conta Google. O atendente vê só a agenda.</p>
        <div className="mt-4 grid gap-3 sm:grid-cols-[1fr_12rem_auto] sm:items-end"><Field label="E-mail"><input required type="email" maxLength={190} value={email} onChange={(e) => setEmail(e.target.value)} className="field" /></Field><Field label="Papel"><select value={role} onChange={(e) => setRole(e.target.value)} className="field"><option value="attendant">Atendente</option><option value="manager">Gerente</option></select></Field><button disabled={add.isPending} className="btn-dark">Convidar</button></div>{add.error && <div className="mt-3"><ErrorNote error={add.error} /></div>}</form>
      {(q.error ?? del.error) && <ErrorNote error={q.error ?? del.error} />}
      <ul className="surface divide-y divide-line px-5">{q.data?.data.map((m) => <li key={m.id} className="flex flex-wrap items-center gap-3 py-3"><span className="min-w-0 flex-1"><b className="block">{m.name ?? m.email}</b><span className="text-sm text-muted">{[m.role_label, m.name && m.email, m.status === 'invited' && 'convite enviado'].filter(Boolean).join(' · ')}</span></span>{m.role !== 'owner' && <button type="button" disabled={del.isPending} onClick={() => window.confirm(`Tirar ${m.name ?? m.email} da equipe?`) && del.mutate(m.id)} className="btn-line btn-sm">Tirar</button>}</li>)}</ul>
    </div>
  )
}

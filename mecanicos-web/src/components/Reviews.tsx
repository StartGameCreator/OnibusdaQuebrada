import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { CircleCheckBig, Flag, Star } from 'lucide-react'
import { api, googleLoginUrl } from '@/services/api'
import { useCatalog } from '@/services/catalog'
import { date, one, plural } from '@/services/format'
import { useMe } from '@/services/session'
import type { Criterion, Review, ReviewMeta } from '@/services/types'
import { Stars } from './Stars'
import { ErrorNote, Field, Modal, Spinner } from './Ui'

export function StarInput({ label, value, onChange }: { label: string; value: number; onChange: (n: number) => void }) {
  return (
    <fieldset className="flex flex-wrap items-center justify-between gap-2"><legend className="sr-only">{label}</legend><span aria-hidden className="text-sm font-semibold">{label}</span>
      <span className="flex">{[1, 2, 3, 4, 5].map((n) => <label key={n} className="cursor-pointer rounded-lg p-1.5 has-focus-visible:outline-3 has-focus-visible:outline-ink"><input type="radio" name={label} value={n} checked={value === n} onChange={() => onChange(n)} required className="sr-only" /><Star className={`size-7 ${n <= value ? 'fill-brand-strong text-brand-strong' : 'fill-line text-line'}`} aria-hidden /><span className="sr-only">{plural(n, 'estrela', 'estrelas')}</span></label>)}</span>
    </fieldset>
  )
}

const EMPTY: Record<Criterion, number> = { service: 0, quality: 0, deadline: 0, organization: 0, value: 0 }

export function ReviewForm({ slug, mine, onDone }: { slug: string; mine?: Review | null; onDone: () => void }) {
  const cat = useCatalog()
  const qc = useQueryClient()
  const [s, setS] = useState(mine?.scores ?? EMPTY); const [comment, setComment] = useState(mine?.comment ?? '')
  const after = () => { for (const k of ['reviews', 'shop', 'account']) void qc.invalidateQueries({ queryKey: [k] }); onDone() }
  const save = useMutation({ mutationFn: () => api(`/mecanicos/oficinas/${slug}/minha-avaliacao`, { method: 'PUT', body: { ...s, comment: comment.trim() || null } }), onSuccess: after })
  const del = useMutation({ mutationFn: () => api(`/mecanicos/oficinas/${slug}/minha-avaliacao`, { method: 'DELETE' }), onSuccess: after })
  return (
    <form onSubmit={(e) => { e.preventDefault(); save.mutate() }} className="space-y-3">
      {Object.entries(cat?.criteria ?? {}).map(([k, l]) => <StarInput key={k} label={l} value={s[k as Criterion]} onChange={(n) => setS({ ...s, [k]: n })} />)}
      <Field label="Conte como foi" hint="Opcional. Sem telefone, e-mail ou link."><textarea rows={4} maxLength={1000} value={comment} onChange={(e) => setComment(e.target.value)} className="field" /></Field>
      <p className="text-xs text-muted">Aparece com o seu primeiro nome. Se você fez o serviço agendando por aqui, a avaliação ganha o selo de serviço realizado.</p>
      {(save.error ?? del.error) && <ErrorNote error={save.error ?? del.error} />}
      <div className="flex gap-2"><button disabled={save.isPending || Object.values(s).some((n) => !n)} className="btn-dark flex-1">{save.isPending ? 'Enviando…' : mine ? 'Salvar mudanças' : 'Publicar avaliação'}</button>{mine && <button type="button" disabled={del.isPending} onClick={() => window.confirm('Apagar a sua avaliação?') && del.mutate()} className="btn-line text-alert">Apagar</button>}</div>
    </form>
  )
}

export function ReportButton({ slug, target, id, label = 'Denunciar', className = '' }: { slug: string; target: 'workshop' | 'review' | 'photo' | 'video'; id: number; label?: string; className?: string }) {
  const { logged } = useMe()
  const cat = useCatalog()
  const [open, setOpen] = useState(false); const [reason, setReason] = useState(''); const [note, setNote] = useState('')
  const send = useMutation({ mutationFn: () => api(`/mecanicos/oficinas/${slug}/denuncias`, { method: 'POST', body: { target, id, reason, note: note || null } }) })
  return (
    <>
      <button type="button" onClick={() => setOpen(true)} className={`inline-flex min-h-10 items-center gap-1.5 text-sm text-muted hover:text-ink hover:underline ${className}`}><Flag className="size-4" aria-hidden />{label}</button>
      <Modal open={open} onClose={() => setOpen(false)} title="Denunciar">
        {!logged ? <><p>Entre com a sua conta Google para denunciar. A oficina não fica sabendo quem denunciou.</p><a href={googleLoginUrl()} className="btn-dark mt-4 w-full">Entrar com Google</a></>
          : send.isSuccess ? <p role="status">Denúncia recebida. A equipe vai analisar.</p>
            : <form onSubmit={(e) => { e.preventDefault(); send.mutate() }} className="space-y-4"><Field label="O que está errado?"><select required value={reason} onChange={(e) => setReason(e.target.value)} className="field"><option value="">Escolha</option>{Object.entries(cat?.report_reasons ?? {}).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select></Field><Field label="Detalhes" hint="Opcional."><textarea rows={3} maxLength={400} value={note} onChange={(e) => setNote(e.target.value)} className="field" /></Field>{send.error && <ErrorNote error={send.error} />}<button disabled={send.isPending} className="btn-dark w-full">Enviar denúncia</button></form>}
      </Modal>
    </>
  )
}

export function ReviewItem({ r, children }: { r: Review; children?: React.ReactNode }) {
  return (
    <li className="py-5">
      <div className="flex flex-wrap items-center gap-x-3 gap-y-1"><b>{r.author}</b><Stars value={r.score} /><span className="text-sm font-bold">{one(r.score)}</span><span className="text-sm text-muted">{date(r.created_at)}</span></div>
      {r.verified_service && <p className="mt-1 inline-flex items-center gap-1 text-sm font-semibold text-ok"><CircleCheckBig className="size-4" aria-hidden />Cliente com serviço realizado</p>}
      {r.comment && <p className="mt-2 max-w-prose whitespace-pre-line">{r.comment}</p>}
      {r.reply && <div className="mt-3 max-w-prose rounded-xl bg-mist p-4 text-sm"><b>Resposta da oficina</b><p className="mt-1 whitespace-pre-line">{r.reply}</p></div>}
      {children}
    </li>
  )
}

/** Avaliações feitas no Da Quebrada. As do Google ficam em outro bloco e nunca entram nesta média. */
export function Reviews({ slug }: { slug: string }) {
  const { logged } = useMe()
  const cat = useCatalog()
  const [page, setPage] = useState(1); const [form, setForm] = useState<Review | null | undefined>(undefined)
  const q = useQuery({ queryKey: ['reviews', slug, page, logged], queryFn: () => api<{ data: Review[]; meta: ReviewMeta }>(`/mecanicos/oficinas/${slug}/avaliacoes?page=${page}`) })
  const { data, meta } = q.data ?? { data: [], meta: null }
  const mine = data.find((r) => r.mine)
  return (
    <section id="avaliacoes" className="mt-12 scroll-mt-32">
      <div className="flex flex-wrap items-end justify-between gap-3"><div><h2 className="display text-3xl">Avaliações no Da Quebrada</h2><p className="mt-1 text-sm text-muted">Feitas aqui por clientes. Não incluem as do Google.</p></div>
        {logged ? <button type="button" onClick={() => setForm(mine ?? null)} className="btn-dark btn-sm">{mine ? 'Editar a minha' : 'Avaliar'}</button> : <a href={googleLoginUrl()} className="btn-dark btn-sm">Entrar para avaliar</a>}</div>
      {q.isLoading ? <Spinner /> : q.error ? <div className="mt-4"><ErrorNote error={q.error} /></div> : !meta?.total ? <p className="mt-4 text-muted">Ninguém avaliou esta oficina por aqui ainda.</p> : <>
        {meta.average != null && <div className="surface mt-5 grid gap-6 p-5 sm:grid-cols-[auto_1fr] sm:items-center"><div className="text-center sm:px-6"><p className="display text-5xl">{one(meta.average)}</p><Stars value={meta.average} className="size-5" /><p className="mt-1 text-sm text-muted">{plural(meta.total, 'avaliação', 'avaliações')}</p></div>
          <dl className="space-y-2">{Object.entries(meta.criteria ?? {}).map(([k, v]) => <div key={k} className="grid grid-cols-[9.5rem_1fr_2rem] items-center gap-3 text-sm"><dt>{cat?.criteria[k as Criterion]}</dt><dd aria-hidden className="h-2 overflow-hidden rounded-full bg-line"><span className="block h-full rounded-full bg-ink" style={{ width: `${(v / 5) * 100}%` }} /></dd><dd className="text-right font-bold tabular-nums">{one(v)}</dd></div>)}</dl></div>}
        <ul className="mt-2 divide-y divide-line">{data.map((r) => <ReviewItem key={r.id} r={r}>{!r.mine && <ReportButton slug={slug} target="review" id={r.id} className="mt-1" />}</ReviewItem>)}</ul>
        {meta.last > 1 && <nav aria-label="Páginas de avaliações" className="mt-4 flex items-center gap-3"><button type="button" disabled={page <= 1} onClick={() => setPage(page - 1)} className="btn-line btn-sm">Mais novas</button><span className="text-sm">{page} de {meta.last}</span><button type="button" disabled={page >= meta.last} onClick={() => setPage(page + 1)} className="btn-line btn-sm">Mais antigas</button></nav>}
      </>}
      <Modal open={form !== undefined} onClose={() => setForm(undefined)} title={form ? 'Editar avaliação' : 'Avaliar a oficina'}>{form !== undefined && <ReviewForm slug={slug} mine={form} onDone={() => setForm(undefined)} />}</Modal>
    </section>
  )
}

import { useState } from 'react'
import { Link } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Award } from 'lucide-react'
import { API_URL, api, upload } from '@/services/api'
import { brl, cents, day, score, shortDay } from '@/services/format'
import type { Edition, Entry, Managed } from '@/services/types'
import { Empty, ErrorNote, Field, Spinner } from '@/components/Ui'
import { form, PhotoButton } from './ContentTabs'
import { base } from './PlacePanel'

interface MyEntry extends Entry { status: 'pending' | 'approved' | 'rejected' | 'withdrawn'; review_note: string | null; edition: Edition; dish_photo: string | null; position: number | null; score: number | null; awards: { code: string; title: string; status: string }[] }
type Open = Edition & { rules: string | null }
const LABEL = { pending: 'Em análise pela organização', approved: 'Inscrição aprovada', rejected: 'Precisa de ajuste', withdrawn: 'Você desistiu' }

export function ContestTab({ p }: { p: Managed }) {
  const qc = useQueryClient()
  const r = useQuery({ queryKey: ['panel-contest', p.id], queryFn: () => api<{ data: { published: boolean; open: Open[]; entries: MyEntry[] } }>(`${base(p.id)}/concurso`) })
  const done = () => qc.invalidateQueries({ queryKey: ['panel-contest', p.id] })
  const leave = useMutation({ mutationFn: (id: number) => api(`${base(p.id)}/concurso/${id}/desistir`, { method: 'POST' }), onSuccess: done })
  const photo = useMutation({ mutationFn: async (v: { id: number; file: File }) => upload(`${base(p.id)}/concurso/${v.id}/foto`, await form(v.file)), onSuccess: done })
  const [edit, setEdit] = useState<number | null>(null)
  if (r.isLoading) return <Spinner />
  if (r.error) return <ErrorNote error={r.error} />
  const { published, open, entries } = r.data!.data
  const fresh = open.filter((e) => !entries.some((x) => x.edition.id === e.id))
  return (
    <div className="space-y-5">
      {(leave.error ?? photo.error) && <ErrorNote error={leave.error ?? photo.error} />}
      {entries.map((x) => { const editable = x.status !== 'approved' && open.find((e) => e.id === x.edition.id); return (
        <section key={x.id} className="surface p-5"><p className="text-sm text-muted">{x.edition.name}</p><div className="mt-1 flex flex-wrap items-start gap-4">{x.dish_photo && <img src={x.dish_photo} alt={x.dish} className="size-24 rounded-xl object-cover" />}<div className="min-w-0 flex-1"><h2 className="display text-2xl">{x.dish}</h2><p className="text-sm text-muted">{[x.category, brl(x.dish_price_cents)].filter(Boolean).join(' · ')}</p><p className="mt-1 font-bold">{x.position ? `${x.position}º lugar geral, média ${score(x.score)}` : LABEL[x.status]}</p>{x.review_note && <p className="text-sm">Motivo: {x.review_note}</p>}
          {x.status === 'approved' && !x.position && <p className="text-sm text-muted">{x.edition.phase === 'finished' ? 'O resultado já saiu.' : `Os jurados visitam entre ${shortDay(x.edition.visits_from)} e ${shortDay(x.edition.visits_until)}, sem avisar o dia.`}</p>}</div></div>
          {x.awards.map((a) => <p key={a.code} className="mt-4 flex flex-wrap items-center gap-2 rounded-xl bg-brand/20 p-3 text-sm"><Award className="size-5 text-ink" aria-hidden /><b>{a.title}</b><span className="text-muted">{a.status === 'delivered' ? 'entregue' : 'a equipe vai combinar a entrega'}</span><Link to={`/certificado/${a.code}`} className="ml-auto font-bold underline">Certificado</Link></p>)}
          <div className="mt-4 flex flex-wrap gap-2">{x.status === 'approved' && <><a href={`${API_URL}/botecos/selo/${x.code}.svg`} target="_blank" rel="noopener" className="btn-primary btn-sm">Selo de participante</a><Link to={`/certificado/${x.code}`} className="btn-line btn-sm">Certificado</Link></>}
            {editable && <button type="button" onClick={() => setEdit(edit === x.id ? null : x.id)} className="btn-dark btn-sm">{x.status === 'pending' ? 'Corrigir' : 'Inscrever de novo'}</button>}
            {x.status !== 'approved' && x.edition.phase !== 'finished' && <PhotoButton label={x.dish_photo ? 'Trocar foto do prato' : 'Enviar foto do prato'} busy={photo.isPending} onPick={([file]) => photo.mutate({ id: x.id, file: file! })} />}
            {['pending', 'approved'].includes(x.status) && x.edition.phase !== 'finished' && <button type="button" disabled={leave.isPending} onClick={() => window.confirm('Desistir do concurso?') && leave.mutate(x.id)} className="btn-line btn-sm">Desistir</button>}</div>
          {edit === x.id && editable && <EntryForm key={x.id} p={p} e={editable} old={x} onDone={() => { setEdit(null); void done() }} />}
        </section>
      ) })}
      {fresh.map((e) => <section key={e.id} className="surface p-5"><p className="text-sm font-bold text-muted">Inscrições até {day(e.entries_until)}</p><h2 className="display text-2xl">{e.name}</h2>{e.summary && <p className="mt-1 text-muted">{e.summary}</p>}{published ? <EntryForm p={p} e={e} onDone={() => void done()} /> : <p className="mt-3 text-sm font-semibold">Para participar, o seu estabelecimento precisa estar publicado no guia.</p>}</section>)}
      {!entries.length && !fresh.length && <Empty title="Sem inscrições abertas agora">Quando a próxima edição abrir para a sua cidade, a inscrição aparece aqui.</Empty>}
    </div>
  )
}

function EntryForm({ p, e, old, onDone }: { p: Managed; e: Open; old?: MyEntry; onDone: () => void }) {
  const [f, setF] = useState({ category_id: String(old?.category_id ?? (e.categories.length === 1 ? e.categories[0]!.id : '')), dish: old?.dish ?? '', description: old?.dish_description ?? '', price: old?.dish_price_cents != null ? (old.dish_price_cents / 100).toFixed(2).replace('.', ',') : '', accept: false })
  const [file, setFile] = useState<File | null>(null)
  const price = cents(f.price)
  const send = useMutation({ mutationFn: async () => { const r = await api<{ data: { id: number } }>(`${base(p.id)}/concurso`, { method: 'POST', body: { edition_id: e.id, category_id: Number(f.category_id), dish_name: f.dish, dish_description: f.description || null, dish_price_cents: price, accept_rules: f.accept } }); if (file) await upload(`${base(p.id)}/concurso/${r.data.id}/foto`, await form(file)) }, onSuccess: onDone })
  return (
    <form onSubmit={(x) => { x.preventDefault(); if (price !== undefined) send.mutate() }} className="mt-5 space-y-4 border-t border-line pt-5">
      <div className="grid gap-4 sm:grid-cols-2"><Field label="Prato que vai concorrer"><input required maxLength={100} value={f.dish} onChange={(x) => setF({ ...f, dish: x.target.value })} className="field" /></Field><Field label="Categoria"><select required value={f.category_id} onChange={(x) => setF({ ...f, category_id: x.target.value })} className="field"><option value="">Escolha</option>{e.categories.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</select></Field></div>
      <Field label="Descrição do prato"><textarea rows={3} maxLength={600} value={f.description} onChange={(x) => setF({ ...f, description: x.target.value })} className="field" /></Field>
      <div className="flex flex-wrap items-end gap-4"><Field label="Preço (R$)" hint={price === undefined ? 'Valor inválido' : undefined} className="w-36"><input inputMode="decimal" value={f.price} onChange={(x) => setF({ ...f, price: x.target.value })} className="field" /></Field><PhotoButton label={file ? 'Foto escolhida' : 'Foto do prato'} busy={send.isPending} onPick={([x]) => setFile(x!)} /></div>
      {e.rules && <details className="rounded-xl border border-line p-4 text-sm"><summary className="cursor-pointer font-bold">Ler o regulamento</summary><p className="mt-3 max-h-80 overflow-y-auto whitespace-pre-line">{e.rules}</p></details>}
      <label className="flex items-start gap-2 text-sm"><input type="checkbox" required checked={f.accept} onChange={(x) => setF({ ...f, accept: x.target.checked })} className="mt-0.5 size-5 shrink-0 accent-ink" />Li e aceito o regulamento desta edição, e sei que os jurados visitam sem avisar.</label>
      {send.error && <ErrorNote error={send.error} />}<button disabled={send.isPending} className="btn-dark">{send.isPending ? 'Enviando…' : 'Enviar inscrição'}</button>
    </form>
  )
}

const METRICS = [['views', 'Visitas na página'], ['whatsapp', 'Cliques no WhatsApp'], ['maps', 'Pedidos de rota'], ['social', 'Cliques nas redes']] as const
type Point = { day: string } & Record<(typeof METRICS)[number][0], number>

export function NumbersTab({ p }: { p: Managed }) {
  const [days, setDays] = useState(30); const [metric, setMetric] = useState<(typeof METRICS)[number][0]>('views')
  const r = useQuery({ queryKey: ['panel-numbers', p.id, days], queryFn: () => api<{ data: { totals: Record<string, number>; series: Point[] } }>(`${base(p.id)}/numeros?days=${days}`) })
  if (r.isLoading) return <Spinner />
  if (r.error) return <ErrorNote error={r.error} />
  const { totals, series } = r.data!.data; const max = Math.max(1, ...series.map((x) => x[metric])); const name = METRICS.find(([k]) => k === metric)![1]
  return (
    <div>
      <div className="mb-4 flex gap-2">{[7, 30, 90].map((n) => <button key={n} type="button" aria-pressed={days === n} onClick={() => setDays(n)} className={`chip ${days === n ? 'chip-active' : ''}`}>{n} dias</button>)}</div>
      <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">{METRICS.map(([k, l]) => <button key={k} type="button" aria-pressed={metric === k} onClick={() => setMetric(k)} className={`surface p-4 text-left ${metric === k ? 'border-ink ring-1 ring-ink' : ''}`}><span className="display block text-3xl tabular-nums">{(totals[k] ?? 0).toLocaleString('pt-BR')}</span><span className="text-sm text-muted">{l}</span></button>)}</div>
      <figure className="surface mt-4 p-5"><figcaption className="mb-4 text-sm font-bold">{name} por dia</figcaption>
        <div className="flex h-40 items-end gap-px sm:gap-0.5" role="img" aria-label={`${name} por dia: total de ${totals[metric]} em ${days} dias, maior dia com ${max === 1 && !totals[metric] ? 0 : max}`}>{series.map((x) => <span key={x.day} title={`${day(x.day)}: ${x[metric]}`} className="flex h-full flex-1 items-end"><span className="w-full rounded-t bg-ink" style={{ height: x[metric] ? `${Math.max(3, (x[metric] / max) * 100)}%` : '2px', opacity: x[metric] ? 1 : 0.25 }} /></span>)}</div>
        <div className="mt-2 flex justify-between text-xs text-muted"><span>{shortDay(series[0]!.day)}</span><span>maior dia: {Math.max(...series.map((x) => x[metric]))}</span><span>hoje</span></div></figure>
      <p className="mt-3 text-sm text-muted">Contamos cada pessoa uma vez a cada 30 minutos, sem guardar quem é.</p>
    </div>
  )
}

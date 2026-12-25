import { useEffect, useMemo, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { Lock, MapPin, Minus, Plus, X } from 'lucide-react'
import { shrink, upload } from '@/services/api'
import { useMe } from '@/services/session'
import { score } from '@/services/format'
import { ErrorNote, Field, Modal, NeedLogin, Spinner } from '@/components/Ui'
import { PhotoButton } from '@/panel/ContentTabs'
import { useSeo } from '@/components/useSeo'
import { useJuror, validSheet } from './JurorPages'
import { dropDraft, localNow, preview, readDraft, writeDraft } from './draft'
import type { JurorData, JurorVisit, Sheet } from './types'

const dec = (n: number) => n.toLocaleString('pt-BR', { minimumFractionDigits: 1, maximumFractionDigits: 1 })

export default function SheetPage() {
  const { edition = '', visit = '' } = useParams(); const { logged } = useMe()
  const r = useJuror(edition)
  useSeo({ title: 'Ficha de avaliação | Botecos da Quebrada', noindex: true })
  if (!logged) return <NeedLogin title="Área do jurado" />
  if (r.isLoading) return <Spinner />
  const v = r.data?.data.visits.find((x) => x.id === Number(visit))
  if (r.error || !v) return <div className="wrap max-w-xl py-20"><ErrorNote error={r.error ?? new Error('Visita não encontrada na sua lista.')} /><Link to={`/jurado/${edition}`} className="btn-line mt-5">Voltar</Link></div>
  const sent = validSheet(v)
  return sent ? <Done edition={edition} v={v} s={sent} /> : <SheetForm key={v.id} edition={edition} data={r.data!.data} v={v} />
}

function Done({ edition, v, s }: { edition: string; v: JurorVisit; s: Sheet }) {
  return <section className="wrap max-w-md py-20 text-center"><Lock className="mx-auto size-10 text-ok" aria-hidden /><h1 className="display mt-3 text-3xl">Ficha enviada e trancada</h1><p className="mt-2 text-muted">{v.entry.place.name}, {v.entry.dish}</p><p className="display mt-4 text-6xl text-ink">{score(s.score)}</p><p className="mt-4 text-sm text-muted">Ninguém consegue mudar esta ficha, nem você. Se houve engano, fale com a organização: ela pode anular e liberar uma nova.</p><Link to={`/jurado/${edition}`} className="btn-dark mt-6">Próxima visita</Link></section>
}

function Score({ label, value, onChange }: { label: string; value: number | undefined; onChange: (n: number) => void }) {
  const step = (d: number) => onChange(Math.min(10, Math.max(0, (value ?? 5) + (value === undefined ? 0 : d))))
  const btn = 'grid size-12 shrink-0 place-items-center rounded-full border-2 border-line bg-white active:bg-line'
  return (
    <div className="border-t border-line py-4 first:border-0">
      <div className="flex items-center gap-2"><span className="min-w-0 flex-1 font-bold">{label}</span><button type="button" aria-label={`Diminuir ${label}`} onClick={() => step(-0.5)} className={btn}><Minus className="size-5" /></button><output className={`display w-14 text-center text-2xl tabular-nums ${value === undefined ? 'text-muted/50' : 'text-ink'}`}>{value === undefined ? '–' : dec(value)}</output><button type="button" aria-label={`Aumentar ${label}`} onClick={() => step(0.5)} className={btn}><Plus className="size-5" /></button></div>
      <input type="range" min={0} max={10} step={0.5} value={value ?? 5} aria-label={`Nota de ${label}`} aria-valuetext={value === undefined ? 'sem nota' : dec(value)} onPointerDown={() => value === undefined && onChange(5)} onChange={(e) => onChange(Number(e.target.value))} className={`mt-2 h-8 w-full accent-ink ${value === undefined ? 'opacity-40' : ''}`} />
    </div>
  )
}

function SheetForm({ edition, data, v }: { edition: string; data: JurorData; v: JurorVisit }) {
  const nav = useNavigate(); const qc = useQueryClient()
  const old = useMemo(() => readDraft(v.id), [v.id])
  const [scores, setScores] = useState<Record<string, number>>(old?.scores ?? {}); const [comment, setComment] = useState(old?.comment ?? ''); const [at, setAt] = useState(old?.at ?? localNow())
  const [photos, setPhotos] = useState<File[]>([]); const [here, setHere] = useState(false); const [pos, setPos] = useState<{ lat: number; lng: number } | null>(null); const [geo, setGeo] = useState<string | null>(null); const [confirm, setConfirm] = useState(false)
  const urls = useMemo(() => photos.map((f) => URL.createObjectURL(f)), [photos])
  useEffect(() => () => urls.forEach((u) => URL.revokeObjectURL(u)), [urls])
  useEffect(() => { if (Object.keys(scores).length || comment) writeDraft(v.id, { scores, comment, at }) }, [v.id, scores, comment, at])
  const items = data.criteria.flatMap((c) => c.items); const missing = items.filter((i) => scores[i.key] === undefined)
  const send = useMutation({
    mutationFn: async () => {
      const f = new FormData()
      items.forEach((i) => f.set(`scores[${i.key}]`, String(scores[i.key])))
      f.set('visited_at', at); f.set('presence_confirmed', here ? '1' : '0'); if (comment.trim()) f.set('comment', comment.trim())
      if (pos) { f.set('lat', String(pos.lat)); f.set('lng', String(pos.lng)) }
      for (const x of photos) f.append('photos[]', await shrink(x, 1600))
      return upload(`/botecos/jurado/${edition}/visitas/${v.id}/avaliar`, f)
    },
    onSuccess: async () => { dropDraft(v.id); await qc.invalidateQueries({ queryKey: ['juror'] }); void nav(`/jurado/${edition}/${v.id}`, { replace: true }); window.scrollTo(0, 0) },
    onSettled: () => setConfirm(false),
  })
  const locate = () => { setGeo('Lendo…'); if (!navigator.geolocation) return setGeo('Este aparelho não informa a localização.'); navigator.geolocation.getCurrentPosition((p) => { setPos({ lat: p.coords.latitude, lng: p.coords.longitude }); setGeo(null) }, () => setGeo('Não consegui ler a localização. Você pode enviar sem ela.'), { enableHighAccuracy: true, timeout: 15_000 }) }
  if (data.edition.phase !== 'visits') return <div className="wrap max-w-xl py-20"><ErrorNote error={new Error('O período de visitas desta edição não está aberto.')} /><Link to={`/jurado/${edition}`} className="btn-line mt-5">Voltar</Link></div>
  return (
    <form onSubmit={(e) => { e.preventDefault(); send.reset(); setConfirm(true) }} className="wrap max-w-xl pb-32 pt-8">
      <Link to={`/jurado/${edition}`} className="text-sm text-muted hover:underline">Minhas visitas</Link><h1 className="display text-4xl">{v.entry.place.name}</h1><p className="mt-1">Prato: <b>{v.entry.dish}</b></p>{v.entry.dish_description && <p className="text-sm text-muted">{v.entry.dish_description}</p>}
      <p className="mt-3 text-sm text-muted">Cada item vai de 0 a 10, de meio em meio ponto. {old ? 'Recuperamos o rascunho deste aparelho.' : 'As notas ficam salvas neste aparelho até você enviar.'}</p>
      {data.criteria.map((c) => { const m = preview(c, scores); return (
        <fieldset key={c.key} className="surface mt-5 px-5 pt-4"><legend className="sr-only">{c.label}</legend><div className="flex items-baseline justify-between gap-3 border-b-2 border-ink pb-2"><h2 className="display text-2xl">{c.label}</h2><span className="text-sm text-muted">{m === null ? 'média ao completar' : <>média <b className="text-lg text-ink tabular-nums">{score(Math.round(m * 100))}</b></>}</span></div>{c.items.map((i) => <Score key={i.key} label={i.label} value={scores[i.key]} onChange={(n) => setScores((s) => ({ ...s, [i.key]: n }))} />)}</fieldset>
      ) })}
      <section className="surface mt-5 space-y-5 p-5"><h2 className="display text-2xl">Sobre a visita</h2>
        <Field label="Dia e hora"><input type="datetime-local" required value={at} min={`${data.edition.visits_from}T00:00`} max={localNow()} onChange={(e) => setAt(e.target.value)} className="field" /></Field>
        <Field label="Comentário para a organização" hint="Opcional. Não aparece no site nem para o dono."><textarea rows={3} maxLength={2000} value={comment} onChange={(e) => setComment(e.target.value)} className="field" /></Field>
        <div><div className="flex flex-wrap items-center gap-2">{photos.length < 5 && <PhotoButton label="Adicionar fotos" multiple busy={send.isPending} onPick={(f) => setPhotos((x) => [...x, ...f].slice(0, 5))} />}<span className="text-sm text-muted">{photos.length ? `${photos.length} de 5` : 'Opcional, até 5. Só a organização vê.'}</span></div>{photos.length > 0 && <ul className="mt-3 flex flex-wrap gap-2">{urls.map((u, i) => <li key={u} className="relative"><img src={u} alt={`Foto ${i + 1}`} className="size-20 rounded-xl object-cover" /><button type="button" aria-label={`Tirar foto ${i + 1}`} onClick={() => setPhotos((x) => x.filter((_, j) => j !== i))} className="absolute -right-2 -top-2 grid size-8 place-items-center rounded-full bg-ink text-white"><X className="size-4" /></button></li>)}</ul>}</div>
        <div><button type="button" onClick={locate} className="btn-line btn-sm"><MapPin className="size-4" aria-hidden />{pos ? 'Localização anexada' : 'Anexar minha localização'}</button><p className="mt-1 text-xs text-muted" role="status">{geo ?? 'Opcional. Guardamos só a distância até o estabelecimento.'}</p></div>
        <label className="flex items-start gap-3 rounded-xl bg-brand/20 p-4 font-semibold"><input type="checkbox" checked={here} onChange={(e) => setHere(e.target.checked)} className="mt-0.5 size-6 shrink-0 accent-ink" />Confirmo que visitei o estabelecimento pessoalmente e provei o prato.</label>
      </section>
      <div className="fixed inset-x-0 bottom-0 z-30 border-t border-line bg-paper p-3 pb-[max(0.75rem,env(safe-area-inset-bottom))]"><div className="mx-auto flex max-w-xl items-center gap-3">{send.error && !confirm ? <div className="flex-1"><ErrorNote error={send.error} /></div> : <p className="flex-1 text-sm text-muted">{missing.length ? `Faltam ${missing.length} de ${items.length} notas` : here ? 'Tudo preenchido' : 'Confirme a presença'}</p>}<button disabled={missing.length > 0 || !here || send.isPending} className="btn-dark">Enviar ficha</button></div></div>
      <Modal open={confirm} onClose={() => !send.isPending && setConfirm(false)} title="Enviar a ficha?"><p>Depois de enviada, a ficha de <b>{v.entry.place.name}</b> não pode ser alterada.</p><ul className="my-4 divide-y divide-line">{data.criteria.map((c) => <li key={c.key} className="flex justify-between py-2"><span>{c.label}</span><b className="tabular-nums">{score(Math.round((preview(c, scores) ?? 0) * 100))}</b></li>)}</ul><div className="flex gap-2"><button type="button" onClick={() => send.mutate()} disabled={send.isPending} className="btn-dark flex-1">{send.isPending ? 'Enviando…' : 'Enviar'}</button><button type="button" onClick={() => setConfirm(false)} disabled={send.isPending} className="btn-line flex-1">Rever notas</button></div></Modal>
    </form>
  )
}

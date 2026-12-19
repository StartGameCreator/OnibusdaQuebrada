import { useEffect, useRef, useState } from 'react'
import { useMutation } from '@tanstack/react-query'
import { Copy, Check, Send, Star } from 'lucide-react'
import { api } from '@/services/api'
import { clock } from '@/lib'
import type { Ride, RideMessage } from '@/types'

/** Chat da corrida (só durante a corrida). */
export function RideChat({ ride, me, url, onSent }: { ride: Ride; me: 'passenger' | 'driver'; url: string; onSent: () => void }) {
  const [body, setBody] = useState('')
  const end = useRef<HTMLDivElement>(null)
  const send = useMutation({ mutationFn: () => api(url, { method: 'POST', body: { body } }), onSuccess: () => { setBody(''); onSent() } })
  const msgs: RideMessage[] = ride.messages ?? []
  useEffect(() => { end.current?.scrollIntoView({ block: 'nearest' }) }, [msgs.length])
  const open = ['accepted', 'arrived', 'in_progress'].includes(ride.status)
  const quick = me === 'passenger' ? ['Estou descendo', 'Estou na frente', 'Pode me esperar 2 min?'] : ['Cheguei', 'Estou a caminho', 'Não encontrei, pode me orientar?']
  return (
    <div className="rounded-2xl bg-mist p-3">
      <p className="mb-2 text-xs font-bold uppercase tracking-widest text-neutral-500">Mensagens</p>
      <div className="max-h-40 space-y-1.5 overflow-y-auto" aria-live="polite">
        {!msgs.length && <p className="text-sm text-neutral-500">Combine detalhes do embarque por aqui. Não passe dados pessoais.</p>}
        {msgs.map((m) => (
          <div key={m.id} className={`flex ${m.from === me ? 'justify-end' : ''}`}>
            <p className={`max-w-[80%] rounded-2xl px-3 py-1.5 text-sm ${m.from === me ? 'bg-ink text-paper' : 'bg-white'}`}>{m.body} <span className="ml-1 text-[10px] opacity-60">{clock(m.at)}</span></p>
          </div>
        ))}
        <div ref={end} />
      </div>
      {open && <>
        <div className="mt-2 flex gap-1.5 overflow-x-auto">{quick.map((q) => <button key={q} onClick={() => setBody(q)} className="chip shrink-0 text-xs">{q}</button>)}</div>
        <form onSubmit={(e) => { e.preventDefault(); if (body.trim()) send.mutate() }} className="mt-2 flex gap-2">
          <input value={body} onChange={(e) => setBody(e.target.value)} maxLength={500} placeholder="Escreva uma mensagem" className="field h-11 min-h-0" aria-label="Mensagem" />
          <button disabled={!body.trim() || send.isPending} className="grid size-11 shrink-0 place-items-center rounded-xl bg-ink text-brand disabled:opacity-50" aria-label="Enviar"><Send size={18} /></button>
        </form>
        {send.error && <p className="mt-1 text-xs text-alert">{(send.error as Error).message}</p>}
      </>}
    </div>
  )
}

/** Avaliação depois da corrida. */
export function RateBox({ url, tags, who, onDone }: { url: string; tags: string[]; who: string; onDone: () => void }) {
  const [stars, setStars] = useState(0)
  const [chosen, setChosen] = useState<string[]>([])
  const [comment, setComment] = useState('')
  const send = useMutation({ mutationFn: () => api(url, { method: 'POST', body: { stars, tags: chosen, comment: comment || null } }), onSuccess: onDone })
  return (
    <div className="rounded-2xl bg-mist p-4">
      <p className="font-bold">Como foi {who}?</p>
      <div className="mt-2 flex gap-1" role="radiogroup" aria-label="Nota">
        {[1, 2, 3, 4, 5].map((s) => <button key={s} role="radio" aria-checked={stars === s} aria-label={`${s} estrela${s > 1 ? 's' : ''}`} onClick={() => setStars(s)} className="p-1"><Star size={30} className={s <= stars ? 'fill-star text-star' : 'text-neutral-300'} /></button>)}
      </div>
      {stars > 0 && <>
        <div className="mt-2 flex flex-wrap gap-1.5">{tags.map((t) => <button key={t} onClick={() => setChosen((c) => (c.includes(t) ? c.filter((x) => x !== t) : [...c, t]))} className={`chip text-xs ${chosen.includes(t) ? 'chip-active' : ''}`}>{t}</button>)}</div>
        <textarea value={comment} onChange={(e) => setComment(e.target.value)} maxLength={400} rows={2} placeholder="Comentário (opcional)" className="field mt-2 min-h-16 py-2 text-sm" />
        <button disabled={send.isPending} onClick={() => send.mutate()} className="btn-dark mt-2 w-full">Enviar avaliação</button>
        {send.error && <p className="mt-1 text-sm text-alert">{(send.error as Error).message}</p>}
      </>}
    </div>
  )
}

export function CopyText({ text, label }: { text: string; label: string }) {
  const [ok, setOk] = useState(false)
  return <button onClick={() => { void navigator.clipboard?.writeText(text).then(() => { setOk(true); setTimeout(() => setOk(false), 2000) }) }} className="chip gap-1">{ok ? <Check size={14} /> : <Copy size={14} />}{ok ? 'Copiado' : label}</button>
}

/** Contagem regressiva em segundos até um horário. */
export function useCountdown(iso: string | null | undefined): number {
  const [now, setNow] = useState(() => Date.now())
  useEffect(() => { if (!iso) return; const t = setInterval(() => setNow(Date.now()), 500); return () => clearInterval(t) }, [iso])
  return iso ? Math.max(0, Math.ceil((new Date(iso).getTime() - now) / 1000)) : 0
}

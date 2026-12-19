import { useEffect, useLayoutEffect, useRef, useState, type FormEvent } from 'react'
import { Link, useNavigate, useParams } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowLeft, Archive, Check, Flag, HandCoins, Handshake, MessageCircle, Repeat2, Send, Star, X } from 'lucide-react'
import { api } from '@/services/api'
import { getEcho } from '@/services/realtime'
import { useAuthStore } from '@/stores/authStore'
import { ago, brl, priceText, useCatalog } from '@/lib'
import { LoginPage } from './InfoPages'
import type { Card, ChatItem, Message, Seller } from '@/types'

interface ChatData { messages: Message[]; role: 'buyer' | 'seller'; other_read_id: number; person: Seller | null; listing: Card & { status: string }; deal_closed: boolean; my_review: { stars: number; comment: string | null } | null; blocked: boolean }

/** Tempo real no canal pessoal (com Reverb configurado); sem ele, consulta a cada poucos segundos. */
function useRealtime() {
  const qc = useQueryClient()
  const me = useAuthStore((s) => s.me)
  useEffect(() => {
    const echo = getEcho()
    if (!echo || !me) return
    const ch = echo.private(`user.${me.id}`)
    ch.listen('.gambiras.message', (e: { chat_id: number }) => { void qc.invalidateQueries({ queryKey: ['chat', e.chat_id] }); void qc.invalidateQueries({ queryKey: ['chats'] }) })
    return () => { ch.stopListening('.gambiras.message') }
  }, [me, qc])
  return !!getEcho()
}

export function ChatPage() {
  const token = useAuthStore((s) => s.token)
  const { id } = useParams()
  const realtime = useRealtime()
  const chats = useQuery({ queryKey: ['chats'], queryFn: () => api<{ data: ChatItem[] }>('/gambiras/me/chats'), enabled: !!token, refetchInterval: realtime ? 60_000 : 10_000 })
  useEffect(() => { document.title = 'Conversas | Gambiras da Quebrada' }, [])
  if (!token) return <LoginPage />
  const list = chats.data?.data ?? []
  return (
    <div className="mx-auto grid h-[calc(100dvh-60px)] max-w-6xl md:grid-cols-[320px_1fr] md:gap-4 md:p-4 max-sm:h-[calc(100dvh-108px)]">
      <aside className={`min-h-0 overflow-y-auto bg-white md:rounded-2xl md:ring-1 md:ring-black/5 ${id ? 'max-md:hidden' : ''}`}>
        <h1 className="sticky top-0 border-b border-neutral-200 bg-white p-4 text-xl font-black">Conversas</h1>
        {list.length === 0 && !chats.isLoading && <p className="p-6 text-center text-sm text-neutral-500"><MessageCircle className="mx-auto mb-2" />Nenhuma conversa ainda. Encontre algo legal e chame no chat.</p>}
        <ul>
          {list.map((c) => (
            <li key={c.id}>
              <Link to={`/chat/${c.id}`} className={`flex gap-3 border-b border-neutral-100 p-3 hover:bg-mist ${String(c.id) === id ? 'bg-mist' : ''}`}>
                <span className="size-14 shrink-0 overflow-hidden rounded-xl bg-mist">{c.listing.thumb && <img src={c.listing.thumb} alt="" className="size-full object-cover" />}</span>
                <span className="min-w-0 flex-1">
                  <span className="flex items-baseline justify-between gap-2"><span className={`truncate text-sm ${c.unread ? 'font-black' : 'font-semibold'}`}>{c.person?.name ?? '—'}</span><span className="shrink-0 text-[11px] text-neutral-400">{ago(c.last?.at ?? null)}</span></span>
                  <span className="block truncate text-xs text-neutral-500">{c.role === 'seller' ? 'Seu anúncio: ' : ''}{c.listing.title}</span>
                  <span className={`block truncate text-xs ${c.unread ? 'font-bold text-ink' : 'text-neutral-500'}`}>{c.last?.mine ? 'Você: ' : ''}{c.last?.text}</span>
                </span>
                {c.unread > 0 && <span className="self-center rounded-full bg-[#dc3c3d] px-1.5 text-[11px] font-bold text-white">{c.unread}</span>}
              </Link>
            </li>
          ))}
        </ul>
      </aside>
      <section className={`min-h-0 ${id ? '' : 'max-md:hidden'}`}>
        {id ? <ChatView key={id} id={Number(id)} realtime={realtime} /> : <div className="hidden h-full place-items-center rounded-2xl bg-white text-neutral-500 ring-1 ring-black/5 md:grid">Escolha uma conversa</div>}
      </section>
    </div>
  )
}

function ChatView({ id, realtime }: { id: number; realtime: boolean }) {
  const qc = useQueryClient()
  const navigate = useNavigate()
  const c = useCatalog()
  const me = useAuthStore((s) => s.me)
  const q = useQuery({ queryKey: ['chat', id], queryFn: () => api<{ data: ChatData }>(`/gambiras/me/chats/${id}`), refetchInterval: realtime ? false : 5000 })
  const d = q.data?.data
  const [text, setText] = useState('')
  const [mode, setMode] = useState<'text' | 'offer' | 'trade' | 'report'>('text')
  const [offer, setOffer] = useState('')
  const [reason, setReason] = useState('scam')
  const [block, setBlock] = useState(true)
  const [stars, setStars] = useState(5)
  const [comment, setComment] = useState('')
  const scroller = useRef<HTMLDivElement>(null)
  const refresh = () => { void qc.invalidateQueries({ queryKey: ['chat', id] }); void qc.invalidateQueries({ queryKey: ['chats'] }); void qc.invalidateQueries({ queryKey: ['gprofile'] }) }
  const send = useMutation({ mutationFn: (body: Record<string, unknown>) => api(`/gambiras/me/chats/${id}/messages`, { method: 'POST', body }), onSuccess: () => { setText(''); setOffer(''); setMode('text'); refresh() } })
  const answer = useMutation({ mutationFn: ({ m, accept }: { m: number; accept: boolean }) => api(`/gambiras/me/chats/${id}/messages/${m}/answer`, { method: 'POST', body: { accept } }), onSuccess: refresh })
  const deal = useMutation({ mutationFn: () => api(`/gambiras/me/chats/${id}/deal`, { method: 'POST' }), onSuccess: refresh })
  const review = useMutation({ mutationFn: () => api(`/gambiras/me/chats/${id}/review`, { method: 'POST', body: { stars, comment: comment || undefined } }), onSuccess: refresh })
  const report = useMutation({ mutationFn: () => api(`/gambiras/me/chats/${id}/report`, { method: 'POST', body: { reason, block } }), onSuccess: () => { setMode('text'); refresh() } })
  const archive = useMutation({ mutationFn: () => api(`/gambiras/me/chats/${id}/archive`, { method: 'POST' }), onSuccess: () => { refresh(); navigate('/chat') } })
  const tradeable = useQuery({ queryKey: ['tradeable'], queryFn: () => api<{ data: Card[] }>('/gambiras/me/listings/tradeable'), enabled: mode === 'trade' })
  const lastId = d?.messages[d.messages.length - 1]?.id
  useLayoutEffect(() => { scroller.current?.scrollTo({ top: scroller.current.scrollHeight }) }, [lastId])

  if (q.isLoading) return <div className="grid h-full place-items-center bg-white md:rounded-2xl">Carregando…</div>
  if (!d) return <div className="grid h-full place-items-center bg-white md:rounded-2xl">Conversa não encontrada.</div>
  const l = d.listing
  const buyer = d.role === 'buyer'
  const submit = (e: FormEvent) => { e.preventDefault(); if (text.trim()) send.mutate({ kind: 'text', body: text.trim() }) }
  const err = (send.error || answer.error || deal.error || review.error || report.error) as Error | null

  return (
    <div className="flex h-full flex-col overflow-hidden bg-white md:rounded-2xl md:ring-1 md:ring-black/5">
      <header className="flex items-center gap-3 border-b border-neutral-200 p-3">
        <Link to="/chat" className="rounded-full p-1 md:hidden" aria-label="Voltar"><ArrowLeft /></Link>
        <Link to={l.url_path} className="flex min-w-0 flex-1 items-center gap-3">
          <span className="size-12 shrink-0 overflow-hidden rounded-lg bg-mist">{l.cover?.thumb && <img src={l.cover.thumb} alt="" className="size-full object-cover" />}</span>
          <span className="min-w-0"><span className="block truncate font-bold">{l.title}</span><span className="block text-sm"><b>{priceText(l)}</b> · {d.person?.name}{l.status !== 'active' && <span className="ml-1 rounded bg-neutral-200 px-1 text-xs">{l.status === 'sold' ? 'negociado' : 'fora do ar'}</span>}</span></span>
        </Link>
        <button onClick={() => archive.mutate()} aria-label="Arquivar conversa" className="rounded-full p-2 hover:bg-mist"><Archive size={18} /></button>
        <button onClick={() => setMode(mode === 'report' ? 'text' : 'report')} aria-label="Denunciar" className="rounded-full p-2 text-red-700 hover:bg-mist"><Flag size={18} /></button>
      </header>

      <div ref={scroller} className="min-h-0 flex-1 space-y-2 overflow-y-auto bg-mist p-3">
        {d.messages.map((m) => {
          if (m.kind === 'system') return <p key={m.id} className="mx-auto max-w-md rounded-xl bg-brand/60 px-3 py-2 text-center text-xs">{m.body}</p>
          const mine = m.sender_id === me?.id
          return (
            <div key={m.id} className={`flex ${mine ? 'justify-end' : ''}`}>
              <div className={`max-w-[80%] rounded-2xl px-3 py-2 text-sm ${mine ? 'rounded-br-md bg-ink text-paper' : 'rounded-bl-md bg-white ring-1 ring-black/5'}`}>
                {m.kind === 'offer' && <p className="flex items-center gap-1 font-black"><HandCoins size={16} /> Proposta: {brl(m.offer_cents ?? 0)}</p>}
                {m.kind === 'trade' && m.trade_listing && (
                  <div><p className="flex items-center gap-1 font-black"><Repeat2 size={16} /> Proposta de gambira</p>
                    <Link to={m.trade_listing.url_path} className="mt-1 flex items-center gap-2 rounded-xl bg-white/10 p-1.5 ring-1 ring-current/20">{m.trade_listing.cover?.thumb && <img src={m.trade_listing.cover.thumb} alt="" className="size-12 rounded-lg object-cover" />}<span className="min-w-0"><span className="block truncate font-semibold">{m.trade_listing.title}</span><span className="text-xs opacity-70">{m.trade_listing.condition_label}</span></span></Link>
                  </div>
                )}
                {m.body && <p className="whitespace-pre-wrap break-words">{m.body}</p>}
                {(m.kind === 'offer' || m.kind === 'trade') && (m.answer
                  ? <p className={`mt-1 text-xs font-bold ${m.answer === 'accepted' ? 'text-[#0aac23]' : 'text-red-500'}`}>{m.answer === 'accepted' ? 'Aceita' : 'Recusada'}</p>
                  : !buyer && <div className="mt-2 flex gap-2"><button onClick={() => answer.mutate({ m: m.id, accept: true })} className="flex items-center gap-1 rounded-lg bg-[#0aac23] px-2 py-1 text-xs font-bold text-white"><Check size={14} /> Aceitar</button><button onClick={() => answer.mutate({ m: m.id, accept: false })} className="flex items-center gap-1 rounded-lg bg-neutral-200 px-2 py-1 text-xs font-bold text-ink"><X size={14} /> Recusar</button></div>)}
                <p className={`mt-0.5 text-right text-[10px] ${mine ? 'text-neutral-400' : 'text-neutral-400'}`}>{new Date(m.created_at).toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' })}{mine && m.id <= d.other_read_id && ' · visto'}</p>
              </div>
            </div>
          )
        })}
      </div>

      {!buyer && !d.deal_closed && l.status === 'active' && (
        <div className="border-t border-neutral-200 bg-white px-3 py-2"><button onClick={() => { if (confirm(`Fechou negócio com ${d.person?.name}? O anúncio sai do ar e vocês poderão se avaliar.`)) deal.mutate() }} className="flex w-full items-center justify-center gap-2 rounded-xl bg-[#0aac23] py-2 font-bold text-white"><Handshake size={18} /> Fechei negócio com esta pessoa</button></div>
      )}
      {d.deal_closed && !d.my_review && (
        <div className="space-y-2 border-t border-neutral-200 bg-brand/30 p-3">
          <p className="font-bold">Como foi negociar com {d.person?.name}?</p>
          <div className="flex gap-1" role="radiogroup" aria-label="Nota">{[1, 2, 3, 4, 5].map((n) => <button key={n} role="radio" aria-checked={stars === n} onClick={() => setStars(n)} aria-label={`${n} estrela(s)`}><Star size={28} className={n <= stars ? 'fill-ink text-ink' : 'text-neutral-400'} /></button>)}</div>
          <input value={comment} onChange={(e) => setComment(e.target.value)} maxLength={300} placeholder="Comentário (opcional)" className="h-10 w-full rounded-lg border border-neutral-300 px-3 text-sm" />
          <button onClick={() => review.mutate()} className="btn-dark min-h-10">Enviar avaliação</button>
        </div>
      )}
      {mode === 'report' && (
        <div className="space-y-2 border-t border-neutral-200 bg-red-50 p-3 text-sm">
          <p className="font-bold">Denunciar conversa</p><p className="text-xs">A moderação verá só as últimas mensagens desta conversa.</p>
          <select value={reason} onChange={(e) => setReason(e.target.value)} className="w-full rounded-lg border border-neutral-300 px-2 py-1.5">{c && Object.entries(c.report_reasons).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select>
          <label className="flex items-center gap-2"><input type="checkbox" checked={block} onChange={(e) => setBlock(e.target.checked)} /> Bloquear esta pessoa</label>
          <div className="flex gap-2"><button onClick={() => report.mutate()} className="rounded-lg bg-red-600 px-3 py-1.5 font-bold text-white">Enviar denúncia</button><button onClick={() => setMode('text')} className="rounded-lg border px-3 py-1.5">Cancelar</button></div>
        </div>
      )}
      {mode === 'trade' && (
        <div className="max-h-64 space-y-2 overflow-y-auto border-t border-neutral-200 p-3 text-sm">
          <p className="font-bold">Qual anúncio seu você oferece na gambira?</p>
          {tradeable.data?.data.length === 0 && <p className="text-neutral-500">Você não tem anúncios no ar. <Link to="/anunciar" className="underline">Anuncie algo</Link> para oferecer.</p>}
          {tradeable.data?.data.map((t) => <button key={t.id} onClick={() => send.mutate({ kind: 'trade', trade_listing_id: t.id })} className="flex w-full items-center gap-2 rounded-xl p-1.5 text-left hover:bg-mist">{t.cover?.thumb && <img src={t.cover.thumb} alt="" className="size-12 rounded-lg object-cover" />}<span className="min-w-0 flex-1 truncate">{t.title}</span><span className="font-bold">{priceText(t)}</span></button>)}
          <button onClick={() => setMode('text')} className="text-xs underline">cancelar</button>
        </div>
      )}
      {err && <p role="alert" className="bg-red-50 px-3 py-1.5 text-xs text-red-800">{err.message}</p>}
      {d.blocked ? <p className="border-t border-neutral-200 p-3 text-center text-sm text-neutral-500">Conversa bloqueada.</p> : (
        <div className="border-t border-neutral-200 p-2 pb-[max(0.5rem,env(safe-area-inset-bottom))]">
          {buyer && l.status === 'active' && (
            <div className="mb-2 flex gap-2 text-xs font-bold">
              {l.deal === 'sale' && <button onClick={() => setMode(mode === 'offer' ? 'text' : 'offer')} className={`flex items-center gap-1 rounded-full border px-3 py-1 ${mode === 'offer' ? 'border-ink bg-ink text-paper' : 'border-neutral-300'}`}><HandCoins size={14} /> Fazer proposta</button>}
              {l.accepts_trade && <button onClick={() => setMode(mode === 'trade' ? 'text' : 'trade')} className={`flex items-center gap-1 rounded-full border px-3 py-1 ${mode === 'trade' ? 'border-ink bg-ink text-paper' : 'border-neutral-300'}`}><Repeat2 size={14} /> Propor gambira</button>}
            </div>
          )}
          {mode === 'offer' ? (
            <form onSubmit={(e) => { e.preventDefault(); const v = Math.round(Number(offer.replace(/\./g, '').replace(',', '.')) * 100); if (v >= 100) send.mutate({ kind: 'offer', offer_cents: v }) }} className="flex gap-2">
              <input autoFocus inputMode="decimal" value={offer} onChange={(e) => setOffer(e.target.value)} placeholder={`Sua proposta em R$ (pedido: ${priceText(l)})`} className="h-11 min-w-0 flex-1 rounded-xl border border-neutral-300 px-3" aria-label="Valor da proposta" />
              <button className="rounded-xl bg-brand px-4 font-bold">Enviar</button>
            </form>
          ) : (
            <form onSubmit={submit} className="flex gap-2">
              <input value={text} onChange={(e) => setText(e.target.value)} maxLength={1500} placeholder="Escreva uma mensagem" aria-label="Mensagem" className="h-11 min-w-0 flex-1 rounded-xl border border-neutral-300 px-3" />
              <button disabled={!text.trim() || send.isPending} aria-label="Enviar" className="grid size-11 place-items-center rounded-xl bg-ink text-brand disabled:opacity-40"><Send size={18} /></button>
            </form>
          )}
        </div>
      )}
    </div>
  )
}

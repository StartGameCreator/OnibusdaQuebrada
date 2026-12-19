import { useEffect, useRef, useState } from 'react'
import { Link } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowLeft, CheckCircle2, ClipboardCheck, FileText, Mic, Paperclip, Send, Square, XCircle } from 'lucide-react'
import { api, apiUpload, API_URL } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { clock, day } from '@/lib'
import { Avatar, Empty, ErrorNote } from './Bits'
import { CallButtons } from './Calls'
import type { ChatMessage, ConversationView } from '@/types'

/** Lista de conversas (cliente ou painel). `base` é a rota da conversa. */
export function ConversationList({ url, base, side }: { url: string; base: string; side: 'customer' | 'workshop' }) {
  const r = useQuery({ queryKey: ['mcq-chat', url], queryFn: () => api<{ data: ConversationView[] }>(url), refetchInterval: 30_000 })
  if (r.data && !r.data.data.length) return <Empty title="Nenhuma conversa ainda.">{side === 'customer' ? 'Abra uma vitrine e toque em “Conversar”.' : 'As conversas com clientes aparecem aqui.'}</Empty>
  return (
    <ul className="surface divide-y divide-black/5 overflow-hidden dark:divide-white/10">
      {r.data?.data.map((c) => {
        const other = side === 'customer' ? { name: c.workshop.trade_name, avatar: c.workshop.logo?.thumb ?? null } : { name: c.customer.name, avatar: c.customer.avatar }
        return (
          <li key={c.id}><Link to={`${base}/${c.id}`} className="flex items-center gap-3 p-4 hover:bg-black/5 dark:hover:bg-white/5">
            <Avatar url={other.avatar} name={other.name} />
            <span className="min-w-0 flex-1"><b className="block truncate">{other.name}</b><span className="block truncate text-sm muted">{c.title ?? 'Conversa'}</span></span>
            <span className="text-right text-xs muted">{c.last_message_at ? day(c.last_message_at) : ''}{c.unread > 0 && <span className="mt-1 block rounded-full bg-brand px-2 font-black text-ink">{c.unread}</span>}</span>
          </Link></li>
        )
      })}
    </ul>
  )
}

/** Conversa aberta. Sem tempo real, atualiza a cada 8 s enquanto a tela está aberta. */
export function ConversationThread({ url, back, side }: { url: string; back: string; side: 'customer' | 'workshop' }) {
  const qc = useQueryClient()
  const r = useQuery({ queryKey: ['mcq-chat', url], queryFn: () => api<{ data: ConversationView }>(url), refetchInterval: 8_000 })
  const [body, setBody] = useState('')
  const [upErr, setUpErr] = useState<Error | null>(null)
  const end = useRef<HTMLDivElement>(null)
  const send = useMutation({ mutationFn: () => api(url, { method: 'POST', body: { body } }), onSuccess: () => { setBody(''); void qc.invalidateQueries({ queryKey: ['mcq-chat', url] }); void qc.invalidateQueries({ queryKey: ['mcq-me'] }) } })
  const c = r.data?.data
  const n = c?.messages?.length ?? 0
  useEffect(() => { end.current?.scrollIntoView({ block: 'end' }) }, [n])
  useEffect(() => { void qc.invalidateQueries({ queryKey: ['mcq-me'] }) }, [qc, url])
  const other = c ? (side === 'customer' ? c.workshop.trade_name : c.customer.name) : ''
  return (
    <div className="surface flex h-[calc(100dvh-10rem)] flex-col overflow-hidden">
      <div className="flex items-center gap-3 border-b border-black/5 p-3 dark:border-white/10">
        <Link to={back} aria-label="Voltar" className="rounded-lg p-2 hover:bg-black/5"><ArrowLeft size={20} /></Link>
        <div className="min-w-0"><p className="truncate font-black">{other}</p>{side === 'customer' && c && <Link to={`/profissionais/${c.workshop.slug}`} className="text-xs underline">Ver vitrine</Link>}{c?.title && <p className="truncate text-xs muted">{c.title}</p>}</div>
        {c && <CallButtons url={url} peerName={other} />}
      </div>
      <div className="flex-1 space-y-2 overflow-y-auto p-4" aria-live="polite">
        {c?.messages?.map((m) => {
          const mine = m.side === side
          if (m.kind === 'system') return <p key={m.id} className="mx-auto max-w-md rounded-xl bg-wood-pale px-3 py-2 text-center text-xs text-wood dark:bg-wood/20 dark:text-wood-light">{m.body}</p>
          if (m.kind === 'approval') return <ApprovalCard key={m.id} m={m} url={url} side={side} />
          return <div key={m.id} className={`flex ${mine ? 'justify-end' : 'justify-start'}`}><div className={`max-w-[80%] rounded-2xl px-3 py-2 ${mine ? 'bg-brand text-ink' : 'bg-white dark:bg-neutral-700'}`}>{m.attachment && <Attachment m={m} url={url} />}{m.body && <p className="whitespace-pre-line break-words">{m.body}</p>}<p className="mt-0.5 text-right text-[10px] opacity-60">{clock(m.at)}</p></div></div>
        })}
        <div ref={end} />
      </div>
      {side === 'workshop' && <ApprovalRequest url={url} />}
      <form onSubmit={(e) => { e.preventDefault(); if (body.trim()) send.mutate() }} className="flex gap-2 border-t border-black/5 p-3 dark:border-white/10">
        <AttachButtons url={url} onError={setUpErr} />
        <label className="sr-only" htmlFor="msg">Mensagem</label>
        <textarea data-tour="chat-input" id="msg" value={body} onChange={(e) => setBody(e.target.value)} onKeyDown={(e) => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); if (body.trim()) send.mutate() } }} rows={1} maxLength={4000} placeholder="Escreva sua mensagem" className="field min-h-12 resize-none py-3" />
        <button className="btn-primary px-4" disabled={send.isPending || !body.trim()} aria-label="Enviar"><Send size={18} /></button>
      </form>
      <div className="px-3 pb-2"><ErrorNote error={send.error ?? upErr} /></div>
    </div>
  )
}

/** Busca o anexo com o token (a rota é privada) e mostra imagem, áudio, vídeo ou link para o PDF. */
function Attachment({ m, url }: { m: ChatMessage; url: string }) {
  const a = m.attachment!
  const [src, setSrc] = useState<string | null>(null)
  const [fail, setFail] = useState(false)
  useEffect(() => {
    let obj: string | null = null
    const token = useAuthStore.getState().token
    fetch(`${API_URL}${url}/anexos/${m.id}`, { headers: token ? { Authorization: `Bearer ${token}` } : {} })
      .then((r) => (r.ok ? r.blob() : Promise.reject(new Error(String(r.status)))))
      .then((b) => { obj = URL.createObjectURL(b); setSrc(obj) }).catch(() => setFail(true))
    return () => { if (obj) URL.revokeObjectURL(obj) }
  }, [url, m.id])
  if (fail) return <p className="text-xs">Não foi possível abrir o anexo.</p>
  if (!src) return <p className="text-xs opacity-70">Carregando anexo…</p>
  if (a.mime.startsWith('image/')) return <a href={src} target="_blank" rel="noreferrer"><img src={src} alt={a.name} className="mb-1 max-h-64 rounded-xl" /></a>
  if (a.mime.startsWith('audio/') || a.mime === 'video/webm') return <audio controls src={src} className="mb-1 w-60 max-w-full" />
  if (a.mime.startsWith('video/')) return <video controls src={src} className="mb-1 max-h-64 rounded-xl" />
  return <a href={src} download={a.name} className="mb-1 flex items-center gap-2 font-semibold underline"><FileText size={16} />{a.name}</a>
}

function AttachButtons({ url, onError }: { url: string; onError: (e: Error | null) => void }) {
  const qc = useQueryClient()
  const file = useRef<HTMLInputElement>(null)
  const rec = useRef<MediaRecorder | null>(null)
  const [recording, setRecording] = useState(false)
  const up = useMutation({
    mutationFn: (f: File) => { const fd = new FormData(); fd.append('file', f); return apiUpload(`${url}/anexo`, fd) },
    onSuccess: () => { onError(null); void qc.invalidateQueries({ queryKey: ['mcq-chat', url] }) }, onError: (e) => onError(e as Error),
  })
  const canRecord = typeof window !== 'undefined' && 'MediaRecorder' in window && !!navigator.mediaDevices
  async function toggle() {
    if (recording) { rec.current?.stop(); return }
    try {
      const stream = await navigator.mediaDevices.getUserMedia({ audio: true })
      const r = new MediaRecorder(stream)
      const parts: Blob[] = []
      r.ondataavailable = (e) => parts.push(e.data)
      r.onstop = () => {
        stream.getTracks().forEach((t) => t.stop()); setRecording(false)
        const type = (r.mimeType || 'audio/webm').split(';')[0]
        const ext = type.includes('mp4') ? 'm4a' : type.includes('ogg') ? 'ogg' : 'webm'
        up.mutate(new File(parts, `audio.${ext}`, { type }))
      }
      rec.current = r; r.start(); setRecording(true)
      setTimeout(() => { if (r.state === 'recording') r.stop() }, 180_000) // até 3 minutos
    } catch { onError(new Error('Sem acesso ao microfone. Libere a permissão no navegador.')) }
  }
  return (
    <>
      <input ref={file} type="file" hidden accept="image/jpeg,image/png,image/webp,video/mp4,video/quicktime,application/pdf,audio/*" onChange={(e) => { const f = e.target.files?.[0]; if (f) up.mutate(f); e.target.value = '' }} />
      <button data-tour="chat-attach" type="button" onClick={() => file.current?.click()} disabled={up.isPending} className="btn-ghost px-3" aria-label="Enviar foto, vídeo ou PDF"><Paperclip size={18} /></button>
      {canRecord && <button data-tour="chat-audio" type="button" onClick={() => void toggle()} disabled={up.isPending} className={`px-3 ${recording ? 'btn-primary animate-pulse' : 'btn-ghost'}`} aria-label={recording ? 'Parar e enviar áudio' : 'Gravar áudio'}>{recording ? <Square size={18} /> : <Mic size={18} />}</button>}
    </>
  )
}

function ApprovalCard({ m, url, side }: { m: ChatMessage; url: string; side: 'customer' | 'workshop' }) {
  const qc = useQueryClient()
  const [comment, setComment] = useState('')
  const decide = useMutation({ mutationFn: (approved: boolean) => api(`${url}/aprovacoes/${m.id}`, { method: 'POST', body: { approved, comment: comment || null } }), onSuccess: () => void qc.invalidateQueries({ queryKey: ['mcq-chat', url] }) })
  const st = m.meta?.status ?? 'pending'
  return (
    <div className="mx-auto max-w-md rounded-2xl border-2 border-wood/40 bg-wood-pale/60 p-3 dark:bg-wood/15">
      <p className="flex items-center gap-2 font-black"><ClipboardCheck size={18} />Aprovação: {m.meta?.title}</p>
      <p className="mt-1 whitespace-pre-line text-sm">{m.body}</p>
      {st === 'pending' && side === 'customer' && <div className="mt-2 space-y-2">
        <input value={comment} onChange={(e) => setComment(e.target.value)} maxLength={500} placeholder="Comentário (opcional)" className="field" aria-label="Comentário" />
        <div className="flex gap-2"><button onClick={() => decide.mutate(true)} disabled={decide.isPending} className="btn-primary min-h-9 text-sm">Aprovar</button><button onClick={() => decide.mutate(false)} disabled={decide.isPending} className="btn-ghost min-h-9 text-sm">Recusar</button></div>
        <ErrorNote error={decide.error} />
      </div>}
      {st === 'pending' && side === 'workshop' && <p className="mt-2 text-xs muted">Aguardando o cliente.</p>}
      {st === 'approved' && <p className="mt-2 flex items-center gap-1 text-sm font-bold text-green-700 dark:text-green-400"><CheckCircle2 size={16} />Aprovado pelo cliente</p>}
      {st === 'rejected' && <p className="mt-2 flex items-center gap-1 text-sm font-bold text-red-700 dark:text-red-400"><XCircle size={16} />Recusado{m.meta?.comment ? ` — ${m.meta.comment}` : ''}</p>}
      <p className="mt-1 text-right text-[10px] opacity-60">{clock(m.at)}</p>
    </div>
  )
}

/** Marceneiro pede aprovação formal de uma alteração (medida, material, prazo). */
function ApprovalRequest({ url }: { url: string }) {
  const qc = useQueryClient()
  const [open, setOpen] = useState(false)
  const [title, setTitle] = useState('')
  const [description, setDescription] = useState('')
  const ask = useMutation({ mutationFn: () => api(`${url}/aprovacao`, { method: 'POST', body: { title, description } }), onSuccess: () => { setOpen(false); setTitle(''); setDescription(''); void qc.invalidateQueries({ queryKey: ['mcq-chat', url] }) } })
  if (!open) return <button data-tour="chat-approval" onClick={() => setOpen(true)} className="mx-3 mt-2 self-start text-sm font-semibold underline">Pedir aprovação de alteração</button>
  return (
    <form onSubmit={(e) => { e.preventDefault(); ask.mutate() }} className="space-y-2 border-t border-black/5 p-3 dark:border-white/10">
      <input value={title} onChange={(e) => setTitle(e.target.value)} required maxLength={120} placeholder="O que muda (ex.: puxador preto)" className="field" aria-label="Título" />
      <textarea value={description} onChange={(e) => setDescription(e.target.value)} required maxLength={2000} rows={2} placeholder="Explique a alteração, o impacto no preço e no prazo" className="field" aria-label="Descrição" />
      <div className="flex gap-2"><button className="btn-primary min-h-9 text-sm" disabled={ask.isPending}>Enviar para o cliente</button><button type="button" onClick={() => setOpen(false)} className="btn-ghost min-h-9 text-sm">Fechar</button></div>
      <ErrorNote error={ask.error} />
    </form>
  )
}

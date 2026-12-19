import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { BadgeCheck, Flag, Heart, Send, Trash2 } from 'lucide-react'
import { api, googleLoginUrl } from '@/services/api'
import { ago } from '@/services/format'
import { useMe } from '@/services/session'
import type { Post } from '@/services/types'
import { PostByline } from './Cards'
import { Avatar, ErrorNote, Modal } from './Ui'

const REASONS: [string, string][] = [['ofensivo', 'Ofensivo ou desrespeitoso'], ['spam', 'Propaganda ou golpe'], ['nao_e_corte', 'Não é um corte'], ['outro', 'Outro motivo']]

export function ReportButton({ type, id, small = false }: { type: 'post' | 'comment' | 'review'; id: number; small?: boolean }) {
  const { logged } = useMe()
  const [open, setOpen] = useState(false)
  const [reason, setReason] = useState('ofensivo')
  const send = useMutation({ mutationFn: () => api('/barbeiros/denunciar', { method: 'POST', body: { type, id, reason } }) })
  if (!logged) return null
  return (
    <>
      <button type="button" onClick={() => setOpen(true)} className={`inline-flex items-center gap-1 text-neutral-500 hover:text-alert ${small ? 'text-[11px]' : 'text-xs'}`}><Flag className="h-3 w-3" />Denunciar</button>
      <Modal open={open} onClose={() => setOpen(false)} title="Denunciar">
        {send.isSuccess ? <p className="text-sm">Recebemos a denúncia. Com três denúncias o conteúdo sai do ar até a nossa equipe olhar.</p> : (
          <div className="space-y-2">
            {REASONS.map(([k, l]) => <label key={k} className="flex items-center gap-2 text-sm"><input type="radio" name="r" checked={reason === k} onChange={() => setReason(k)} />{l}</label>)}
            {send.error && <ErrorNote error={send.error} />}
            <button type="button" className="btn-ink mt-3 w-full" disabled={send.isPending} onClick={() => send.mutate()}>Enviar denúncia</button>
          </div>
        )}
      </Modal>
    </>
  )
}

interface Comment { id: number; body: string; at: string; user_id: number; author: { name: string; avatar_url: string | null } }

export function PostViewer({ post, onClose }: { post: Post | null; onClose: () => void }) {
  const { me, logged } = useMe()
  const qc = useQueryClient()
  const [text, setText] = useState('')
  const [state, setState] = useState<{ id: number; liked: boolean; likes: number } | null>(null)
  const p = post
  const cur = p && state?.id === p.id ? state : p ? { id: p.id, liked: p.liked, likes: p.likes } : null
  const comments = useQuery({ queryKey: ['bb-comments', p?.id], queryFn: () => api<{ data: Comment[] }>(`/barbeiros/feed/${p!.id}/comentarios`, { auth: false }), enabled: !!p })
  const like = useMutation({ mutationFn: () => api<{ data: { liked: boolean; likes: number } }>(`/barbeiros/feed/${p!.id}/curtir`, { method: 'POST' }),
    onSuccess: (r) => { setState({ id: p!.id, ...r.data }); void qc.invalidateQueries({ queryKey: ['bb-feed'] }) } })
  const add = useMutation({ mutationFn: () => api(`/barbeiros/feed/${p!.id}/comentarios`, { method: 'POST', body: { body: text } }),
    onSuccess: () => { setText(''); void comments.refetch(); void qc.invalidateQueries({ queryKey: ['bb-feed'] }) } })
  const del = useMutation({ mutationFn: (id: number) => api(`/barbeiros/comentarios/${id}`, { method: 'DELETE' }), onSuccess: () => comments.refetch() })
  const delPost = useMutation({ mutationFn: () => api(`/barbeiros/feed/${p!.id}`, { method: 'DELETE' }), onSuccess: () => { void qc.invalidateQueries({ queryKey: ['bb-feed'] }); onClose() } })
  if (!p) return null
  return (
    <Modal open={!!p} onClose={onClose} title="Corte" wide>
      <div className="grid gap-5 md:grid-cols-[1.1fr_1fr]">
        <div className="relative bg-coal"><img src={p.image} alt={p.caption ?? 'Foto do corte'} className="max-h-[70dvh] w-full object-contain" />
          {p.verified && <span className="kicker absolute left-2 top-2 flex items-center gap-1 bg-brand px-2 py-1 text-[10px] text-ink"><BadgeCheck className="h-3.5 w-3.5" />Corte verificado</span>}</div>
        <div className="flex min-h-0 flex-col">
          <PostByline p={p} />
          {p.caption && <p className="mt-3 whitespace-pre-line text-sm">{p.caption}</p>}
          {p.tags.length > 0 && <p className="mt-2 flex flex-wrap gap-1">{p.tags.map((t) => <span key={t} className="bg-cream px-2 py-0.5 text-xs">#{t}</span>)}</p>}
          <div className="mt-3 flex items-center gap-4 border-y border-line py-2">
            {logged ? <button type="button" onClick={() => like.mutate()} disabled={like.isPending} className="flex items-center gap-1.5 text-sm font-semibold" aria-pressed={cur?.liked}>
              <Heart className={`h-5 w-5 transition ${cur?.liked ? 'scale-110 fill-pole text-pole' : ''}`} />{cur?.likes}</button>
              : <a href={googleLoginUrl()} className="flex items-center gap-1.5 text-sm"><Heart className="h-5 w-5" />{p.likes}</a>}
            <span className="ml-auto flex items-center gap-3">{p.mine ? <button type="button" className="inline-flex items-center gap-1 text-xs text-alert" onClick={() => { if (confirm('Apagar este post?')) delPost.mutate() }}><Trash2 className="h-3 w-3" />Apagar</button>
              : <ReportButton type="post" id={p.id} />}</span>
          </div>
          <ul className="mt-3 max-h-64 flex-1 space-y-3 overflow-y-auto pr-1">
            {comments.data?.data.map((c) => (
              <li key={c.id} className="flex gap-2 text-sm"><Avatar name={c.author.name} url={c.author.avatar_url} size={26} />
                <div className="min-w-0 flex-1"><p><b>{c.author.name}</b> {c.body}</p><p className="mt-0.5 flex gap-3 text-[11px] text-neutral-500">{ago(c.at)}
                  {me && (c.user_id === me.id || p.mine) ? <button type="button" onClick={() => del.mutate(c.id)} className="hover:text-alert">Apagar</button> : <ReportButton type="comment" id={c.id} small />}</p></div></li>
            ))}
            {comments.data && !comments.data.data.length && <li className="text-sm text-neutral-500">Ninguém comentou ainda.</li>}
          </ul>
          {logged ? (
            <form className="mt-3 flex gap-2" onSubmit={(e) => { e.preventDefault(); if (text.trim()) add.mutate() }}>
              <input value={text} onChange={(e) => setText(e.target.value)} maxLength={500} placeholder="Comente com respeito" className="field" aria-label="Comentário" />
              <button type="submit" className="btn-ink btn-sm" disabled={!text.trim() || add.isPending} aria-label="Comentar"><Send className="h-4 w-4" /></button>
            </form>
          ) : <a href={googleLoginUrl()} className="btn-line btn-sm mt-3">Entre para curtir e comentar</a>}
          {add.error && <div className="mt-2"><ErrorNote error={add.error} /></div>}
        </div>
      </div>
    </Modal>
  )
}

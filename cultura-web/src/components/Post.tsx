import { useRef, useState, type FormEvent } from 'react'
import { Link } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Disc3, Heart, ImagePlus, Loader2, MessageCircle, Palette, Send, Share2, Trash2, Users, X } from 'lucide-react'
import { api } from '@/services/api'
import { uploadImage } from '@/services/upload'
import { useAuthStore } from '@/stores/authStore'
import { ago, useMe } from '@/lib'
import { Photo } from './Photo'
import { Avatar, Player, ReportButton, Verified } from './Bits'
import { ShowCard } from './Cards'
import type { Comment, Post } from '@/types'

const KIND: Record<string, [string, string]> = { work: ['Obra / trabalho', 'bg-[#FF2E88] text-white'], release: ['Lançamento', 'bg-brand text-ink'], show: ['Show', 'bg-ink text-brand'] }

function Comments({ post }: { post: Post }) {
  const token = useAuthStore((s) => s.token)
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['post', post.id], queryFn: () => api<{ data: Post & { comments: Comment[] } }>(`/cultura/posts/${post.id}`) })
  const [body, setBody] = useState('')
  const send = useMutation({ mutationFn: () => api(`/cultura/me/posts/${post.id}/comments`, { method: 'POST', body: { body } }), onSuccess: () => { setBody(''); void qc.invalidateQueries({ queryKey: ['post', post.id] }) } })
  const del = useMutation({ mutationFn: (id: number) => api(`/cultura/me/comments/${id}`, { method: 'DELETE' }), onSuccess: () => void qc.invalidateQueries({ queryKey: ['post', post.id] }) })
  const list = q.data?.data.comments ?? []
  return (
    <div className="space-y-3 border-t border-black/5 pt-3">
      {list.map((c) => (
        <div key={c.id} className="rounded-xl bg-mist p-2.5 text-sm">
          <p className="flex flex-wrap items-center gap-1 text-xs font-bold">{c.author.url_path ? <Link to={c.author.url_path} className="hover:underline">{c.author.name}</Link> : c.author.name}<Verified on={c.author.verified} /><span className="font-normal text-neutral-500">· {ago(c.created_at)}</span>
            <span className="ml-auto flex items-center gap-2">{(c.mine || post.mine) && <button onClick={() => del.mutate(c.id)} aria-label="Apagar comentário" className="text-neutral-500 hover:text-red-700"><Trash2 size={12} /></button>}{!c.mine && <ReportButton type="comment" id={c.id} small />}</span></p>
          <p className="whitespace-pre-line">{c.body}</p>
        </div>
      ))}
      {post.comments_closed ? <p className="text-xs text-neutral-500">Comentários fechados.</p> : token ? (
        <form onSubmit={(e: FormEvent) => { e.preventDefault(); if (body.trim()) send.mutate() }} className="flex gap-2">
          <input value={body} onChange={(e) => setBody(e.target.value)} maxLength={1000} placeholder="Comente com respeito…" aria-label="Comentário" className="field min-h-10" />
          <button className="btn-dark min-h-10 px-3" disabled={send.isPending || !body.trim()} aria-label="Enviar comentário"><Send size={16} /></button>
        </form>
      ) : <p className="text-xs text-neutral-500"><Link to={`/entrar?volta=${encodeURIComponent(location.pathname)}`} className="underline">Entre</Link> para comentar.</p>}
      {send.error && <p role="alert" className="text-xs text-red-700">{(send.error as Error).message}</p>}
    </div>
  )
}

export function PostCard({ p, onDeleted }: { p: Post; onDeleted?: () => void }) {
  const token = useAuthStore((s) => s.token)
  const [liked, setLiked] = useState(p.liked)
  const [likes, setLikes] = useState(p.likes_count)
  const [open, setOpen] = useState(false)
  const like = useMutation({ mutationFn: () => api<{ data: { liked: boolean; likes_count: number } }>(`/cultura/me/posts/${p.id}/like`, { method: 'POST' }), onSuccess: (r) => { setLiked(r.data.liked); setLikes(r.data.likes_count) } })
  const del = useMutation({ mutationFn: () => api(`/cultura/me/posts/${p.id}`, { method: 'DELETE' }), onSuccess: () => onDeleted?.() })
  const share = () => { const url = `${location.origin}/post/${p.id}`; if (navigator.share) void navigator.share({ title: p.work_title ?? p.author.name, url }).catch(() => {}); else void navigator.clipboard?.writeText(url) }
  const tap = () => { if (!token) { location.href = '/entrar?volta=' + encodeURIComponent(location.pathname); return } like.mutate() }
  if (del.isSuccess) return null
  return (
    <article className="space-y-3 rounded-2xl bg-white p-4 ring-1 ring-black/5">
      <header className="flex items-start gap-3">
        <Avatar src={p.author.avatar} name={p.author.name} />
        <div className="min-w-0 flex-1">
          <p className="flex flex-wrap items-center gap-1 font-black leading-tight">{p.author.url_path ? <Link to={p.author.url_path} className="hover:underline">{p.author.name}</Link> : p.author.name}<Verified on={p.author.verified} /></p>
          <p className="text-xs text-neutral-500">{p.author.kind_label && `${p.author.kind_label} · `}{p.group && <><Link to={p.group.url_path} className="inline-flex items-center gap-0.5 font-bold hover:underline"><Users size={11} />{p.group.name}</Link> · </>}<Link to={`/post/${p.id}`} className="hover:underline">{ago(p.created_at)}</Link></p>
        </div>
        {KIND[p.kind] && <span className={`rounded px-1.5 py-0.5 text-[11px] font-extrabold uppercase ${KIND[p.kind][1]}`}>{KIND[p.kind][0]}</span>}
      </header>
      {p.work_title && <h3 className="text-lg font-black">{p.work_title}</h3>}
      {p.body && <p className="whitespace-pre-line leading-relaxed">{p.body}</p>}
      {p.media.length > 0 && (
        <div className={`grid gap-1 overflow-hidden rounded-xl ${p.media.length === 1 ? '' : 'grid-cols-2'}`}>
          {p.media.slice(0, 4).map((m, i) => <a key={m.id} href={m.url ?? '#'} target="_blank" rel="noopener noreferrer" className="relative block"><Photo photo={m} sizes="(min-width: 768px) 600px, 100vw" alt={m.caption ?? ''} className={p.media.length === 1 ? 'max-h-[560px]' : 'aspect-square'} fit={p.media.length === 1 ? 'contain' : 'cover'} />{i === 3 && p.media.length > 4 && <span className="absolute inset-0 grid place-items-center bg-black/50 text-2xl font-black text-white">+{p.media.length - 4}</span>}</a>)}
        </div>
      )}
      {p.link?.embed ? <Player embed={p.link.embed} title={p.work_title ?? p.link.label} label={p.link.label} />
        : p.link && <a href={p.link.url} target="_blank" rel="noopener noreferrer nofollow" className="block rounded-xl bg-mist p-3 text-sm font-bold underline">Ver no {p.link.label}</a>}
      {p.show && <ShowCard s={p.show} showArtist={false} />}
      <footer className="flex flex-wrap items-center gap-1 border-t border-black/5 pt-2 text-sm">
        <button onClick={tap} aria-pressed={liked} className="inline-flex min-h-10 items-center gap-1.5 rounded-lg px-2 font-bold hover:bg-mist"><Heart size={18} className={liked ? 'fill-[#FF2E88] text-[#FF2E88]' : ''} />{likes > 0 && likes}<span className="sr-only">curtidas</span></button>
        <button onClick={() => setOpen(!open)} aria-expanded={open} className="inline-flex min-h-10 items-center gap-1.5 rounded-lg px-2 font-bold hover:bg-mist"><MessageCircle size={18} />{p.comments_count > 0 && p.comments_count}<span className="sr-only">comentários</span></button>
        <button onClick={share} className="inline-flex min-h-10 items-center gap-1.5 rounded-lg px-2 hover:bg-mist" aria-label="Compartilhar"><Share2 size={18} /></button>
        <span className="ml-auto flex items-center gap-2">{p.mine ? <button onClick={() => { if (confirm('Apagar esta publicação?')) del.mutate() }} className="inline-flex items-center gap-1 text-sm text-neutral-500 hover:text-red-700"><Trash2 size={14} /> Apagar</button> : <ReportButton type="post" id={p.id} small />}</span>
      </footer>
      {open && <Comments post={p} />}
    </article>
  )
}

/** Caixa de publicação: texto, tipo (post, obra, lançamento), link com player e até 6 imagens. */
export function Composer({ groupId, onPosted }: { groupId?: number; onPosted?: () => void }) {
  const me = useMe().data?.data
  const qc = useQueryClient()
  const input = useRef<HTMLInputElement>(null)
  const [f, setF] = useState({ body: '', kind: 'post', work_title: '', link_url: '', as_profile: true })
  const [files, setFiles] = useState<File[]>([])
  const [alts, setAlts] = useState<string[]>([])
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<string | null>(null)
  if (!me?.member) return null
  if (!groupId && !me.profile) return <div className="rounded-2xl bg-white p-4 text-sm ring-1 ring-black/5">Para publicar no seu mural, <Link to="/painel" className="font-bold underline">crie seu perfil de artista</Link>. Você também pode publicar nos <Link to="/grupos" className="font-bold underline">grupos</Link>.</div>
  const submit = async (e: FormEvent) => {
    e.preventDefault()
    setBusy(true); setError(null)
    try {
      const r = await api<{ data: Post }>('/cultura/me/posts', { method: 'POST', body: { body: f.body, kind: f.kind, work_title: f.kind !== 'post' ? f.work_title || null : null, link_url: f.link_url || null, group_id: groupId ?? null, as_profile: f.as_profile } })
      for (const [i, file] of files.entries()) await uploadImage(`/cultura/me/posts/${r.data.id}/photos`, file, alts[i] ? { alt: alts[i] } : {})
      setF({ body: '', kind: 'post', work_title: '', link_url: '', as_profile: true }); setFiles([]); setAlts([])
      void qc.invalidateQueries({ queryKey: ['posts'] }); void qc.invalidateQueries({ queryKey: ['feed'] })
      onPosted?.()
    } catch (err) { setError((err as Error).message) } finally { setBusy(false) }
  }
  return (
    <form onSubmit={submit} className="space-y-3 rounded-2xl bg-white p-4 ring-1 ring-black/5">
      <div className="flex flex-wrap gap-1.5">{([['post', 'Recado', MessageCircle], ['work', 'Obra / trabalho', Palette], ['release', 'Lançamento', Disc3]] as const).map(([k, v, I]) => <button type="button" key={k} onClick={() => setF({ ...f, kind: k })} aria-pressed={f.kind === k} className={`chip ${f.kind === k ? 'chip-active' : ''}`}><I size={14} className="mr-1" />{v}</button>)}</div>
      {f.kind !== 'post' && <input maxLength={120} value={f.work_title} onChange={(e) => setF({ ...f, work_title: e.target.value })} placeholder={f.kind === 'release' ? 'Nome da faixa, EP ou clipe' : 'Nome da obra / peça'} aria-label="Título" className="field" />}
      <textarea required maxLength={3000} rows={3} value={f.body} onChange={(e) => setF({ ...f, body: e.target.value })} placeholder={groupId ? 'Escreva para o grupo…' : 'Conte o que tem de novo: lançamento, obra, ensaio, bastidor…'} aria-label="Texto" className="field min-h-24 py-2" />
      <input value={f.link_url} onChange={(e) => setF({ ...f, link_url: e.target.value })} placeholder="Link do YouTube, Spotify, SoundCloud, Deezer, Instagram… (vira player)" aria-label="Link" className="field" />
      {files.length > 0 && <ul className="grid grid-cols-3 gap-2">{files.map((file, i) => <li key={i} className="relative"><img src={URL.createObjectURL(file)} alt="" className="aspect-square w-full rounded-lg object-cover" /><button type="button" onClick={() => { setFiles(files.filter((_, k) => k !== i)); setAlts(alts.filter((_, k) => k !== i)) }} aria-label="Tirar imagem" className="absolute right-1 top-1 rounded-full bg-black/60 p-1 text-white"><X size={14} /></button><input value={alts[i] ?? ''} onChange={(e) => { const a = [...alts]; a[i] = e.target.value; setAlts(a) }} maxLength={160} placeholder="Descreva a imagem" aria-label={`Descrição da imagem ${i + 1}`} className="field mt-1 min-h-8 px-2 text-xs" /></li>)}</ul>}
      <div className="flex flex-wrap items-center gap-2">
        <button type="button" onClick={() => input.current?.click()} disabled={files.length >= 6} className="btn-ghost min-h-10 border border-neutral-300 px-3 text-sm"><ImagePlus size={16} /> Imagens ({files.length}/6)</button>
        <input ref={input} type="file" accept="image/jpeg,image/png,image/webp,image/heic" multiple hidden onChange={(e) => { if (e.target.files) setFiles([...files, ...Array.from(e.target.files)].slice(0, 6)); e.target.value = '' }} />
        {groupId && me.profile && <label className="flex items-center gap-2 text-sm"><input type="checkbox" className="size-4 accent-ink" checked={f.as_profile} onChange={(e) => setF({ ...f, as_profile: e.target.checked })} /> Publicar como {me.profile.name}</label>}
        <button className="btn-primary ml-auto min-h-10 px-4" disabled={busy || !f.body.trim()}>{busy ? <Loader2 className="animate-spin" size={16} /> : <Send size={16} />} Publicar</button>
      </div>
      {error && <p role="alert" className="rounded bg-red-50 p-2 text-sm text-red-800">{error}</p>}
      <p className="text-xs text-neutral-500">Publique só obra sua ou que você pode divulgar. Fotos viram WebP e perdem a localização gravada pela câmera.</p>
    </form>
  )
}

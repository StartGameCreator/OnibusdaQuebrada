import { useMemo, useState } from 'react'
import { Link, useNavigate, useParams, useSearchParams } from 'react-router'
import { useInfiniteQuery, useMutation, useQuery } from '@tanstack/react-query'
import { ArrowLeft, Camera, ExternalLink, ImagePlus, Search, ShieldCheck } from 'lucide-react'
import { api, qs, upload } from '@/services/api'
import { brl } from '@/services/format'
import { useMe } from '@/services/session'
import type { Appointment, Post, Product } from '@/services/types'
import { PostTile, ProductCard } from '@/components/Cards'
import { PostViewer } from '@/components/PostViewer'
import { Empty, ErrorNote, Spinner } from '@/components/Ui'
import { NeedLogin } from './CustomerPages'

const TAGS = ['degrade', 'navalhado', 'social', 'americano', 'low-fade', 'mid-fade', 'high-fade', 'moicano', 'black-power', 'tranca', 'nevou', 'luzes', 'pigmentacao', 'desenho', 'barba', 'bigode', 'infantil']

export function FeedPage() {
  const { logged } = useMe()
  const [sp, setSp] = useSearchParams()
  const tab = sp.get('tab') === 'seguindo' ? 'seguindo' : 'recentes'
  const tag = sp.get('tag') ?? ''
  const [post, setPost] = useState<Post | null>(null)
  const feed = useInfiniteQuery({
    queryKey: ['bb-feed', tab, tag],
    queryFn: ({ pageParam }) => api<{ data: Post[]; meta: { next: number | null } }>(`/barbeiros/feed${qs({ tab, tag, before: pageParam })}`),
    initialPageParam: undefined as number | undefined,
    getNextPageParam: (last) => last.meta.next ?? undefined,
  })
  const posts = feed.data?.pages.flatMap((p) => p.data) ?? []
  const set = (k: string, v: string | null) => { const n = new URLSearchParams(sp); if (v) n.set(k, v); else n.delete(k); setSp(n, { replace: true }) }
  return (
    <>
      <section className="grain bg-ink text-cream">
        <div className="mx-auto flex max-w-7xl flex-wrap items-end justify-between gap-4 px-4 py-10">
          <div><p className="kicker text-brand">Mini rede social</p><h1 className="display mt-1 text-5xl font-bold">Feed de cortes</h1>
            <p className="mt-2 max-w-lg text-cream/70">O corte da quebrada. Selo de verificado quando o corte foi feito com horário marcado aqui.</p></div>
          <Link to="/feed/novo" className="btn-brass"><Camera className="h-4 w-4" />Postar meu corte</Link>
        </div>
      </section>
      <div className="sticky top-[68px] z-30 border-b border-line bg-bone/95 backdrop-blur">
        <div className="mx-auto flex max-w-7xl gap-2 overflow-x-auto px-4 py-3">
          <button type="button" onClick={() => set('tab', null)} className={`chip ${tab === 'recentes' ? 'chip-on' : ''}`}>Recentes</button>
          {logged && <button type="button" onClick={() => set('tab', 'seguindo')} className={`chip ${tab === 'seguindo' ? 'chip-on' : ''}`}>Barbearias que sigo</button>}
          <span className="mx-1 w-px shrink-0 bg-line" />
          {TAGS.map((t) => <button key={t} type="button" onClick={() => set('tag', tag === t ? null : t)} className={`chip normal-case ${tag === t ? 'chip-on' : ''}`}>#{t}</button>)}
        </div>
      </div>
      <section className="mx-auto max-w-7xl px-4 py-6">
        {feed.isLoading ? <Spinner /> : feed.error ? <ErrorNote error={feed.error} /> : posts.length ? (
          <>
            <div className="grid grid-cols-2 gap-1.5 sm:grid-cols-3 lg:grid-cols-4">{posts.map((p) => <PostTile key={p.id} p={p} onOpen={setPost} />)}</div>
            {feed.hasNextPage && <div className="mt-6 text-center"><button type="button" className="btn-line" disabled={feed.isFetchingNextPage} onClick={() => feed.fetchNextPage()}>Ver mais</button></div>}
          </>
        ) : <Empty title={tab === 'seguindo' ? 'Nada das barbearias que você segue' : 'Nenhum corte aqui ainda'}>Que tal ser o primeiro? <Link to="/feed/novo" className="font-semibold underline">Poste o seu corte</Link>.</Empty>}
      </section>
      <PostViewer post={post} onClose={() => setPost(null)} />
    </>
  )
}

export function NewPostPage() {
  const { logged } = useMe()
  const nav = useNavigate()
  const [sp] = useSearchParams()
  const [file, setFile] = useState<File | null>(null)
  const [caption, setCaption] = useState('')
  const [tags, setTags] = useState<string[]>([])
  const [appointment, setAppointment] = useState(sp.get('atendimento') ?? '')
  const preview = useMemo(() => (file ? URL.createObjectURL(file) : null), [file])
  const mine = useQuery({ queryKey: ['bb-mine'], queryFn: () => api<{ data: Appointment[] }>('/barbeiros/meus-horarios'), enabled: logged })
  const done = (mine.data?.data ?? []).filter((a) => a.status === 'done')
  const send = useMutation({
    mutationFn: () => {
      const f = new FormData()
      f.append('photo', file!)
      if (caption) f.append('caption', caption)
      tags.forEach((t) => f.append('tags[]', t))
      if (appointment) f.append('appointment_id', appointment)
      return upload<{ data: Post }>('/barbeiros/feed', f)
    },
    onSuccess: () => nav('/feed'),
  })
  if (!logged) return <NeedLogin what="Postar meu corte" />
  return (
    <div className="mx-auto max-w-3xl px-4 py-8">
      <Link to="/feed" className="inline-flex items-center gap-1 text-sm text-neutral-600 hover:text-ink"><ArrowLeft className="h-4 w-4" />Feed</Link>
      <h1 className="display mt-2 text-4xl font-bold">Postar meu corte</h1>
      <div className="mt-6 grid gap-6 md:grid-cols-[1fr_1.1fr]">
        <label className="relative grid aspect-[4/5] cursor-pointer place-items-center overflow-hidden border-2 border-dashed border-ink/20 bg-cream hover:border-ink/50">
          {preview ? <img src={preview} alt="Prévia" className="absolute inset-0 h-full w-full object-cover" /> : <span className="flex flex-col items-center gap-2 text-sm text-neutral-600"><ImagePlus className="h-8 w-8" />Escolher foto</span>}
          <input type="file" accept="image/jpeg,image/png,image/webp" className="sr-only" onChange={(e) => setFile(e.target.files?.[0] ?? null)} />
        </label>
        <div className="space-y-4">
          <label className="block text-sm font-semibold">Foi com horário marcado aqui?
            <select value={appointment} onChange={(e) => setAppointment(e.target.value)} className="field mt-1">
              <option value="">Não / prefiro não marcar</option>
              {done.map((a) => <option key={a.id} value={a.id}>{a.shop?.name} · {a.barber} · {a.start.slice(0, 10).split('-').reverse().join('/')}</option>)}
            </select>
            <span className="mt-1 flex items-center gap-1 text-xs font-normal text-neutral-500"><ShieldCheck className="h-3 w-3" />Com o atendimento escolhido, o post ganha o selo de corte verificado e marca a barbearia.</span></label>
          <label className="block text-sm font-semibold">Legenda<textarea value={caption} onChange={(e) => setCaption(e.target.value)} maxLength={600} rows={3} className="field mt-1" placeholder="Ex.: low fade com risquinho" /></label>
          <div><p className="text-sm font-semibold">Estilo (até 5)</p>
            <div className="mt-2 flex flex-wrap gap-1.5">{TAGS.map((t) => { const on = tags.includes(t); return (
              <button key={t} type="button" aria-pressed={on} onClick={() => setTags(on ? tags.filter((x) => x !== t) : tags.length < 5 ? [...tags, t] : tags)} className={`chip normal-case ${on ? 'chip-on' : ''}`}>#{t}</button>) })}</div></div>
          <p className="text-xs text-neutral-500">Poste só foto sua ou com autorização de quem aparece. A foto é publicada sem os dados do celular (local, aparelho).</p>
          {send.error && <ErrorNote error={send.error} />}
          <button type="button" className="btn-brass w-full" disabled={!file || send.isPending} onClick={() => send.mutate()}>{send.isPending ? 'Enviando…' : 'Publicar'}</button>
        </div>
      </div>
    </div>
  )
}

interface StoreMeta { page: number; last: number; total: number; connected: boolean; updated_at: string | null; categories: { id: number; name: string; parent: number | null }[] }

export function StorePage() {
  const [sp, setSp] = useSearchParams()
  const [q, setQ] = useState(sp.get('q') ?? '')
  const cat = sp.get('categoria')
  const r = useQuery({ queryKey: ['bb-store', sp.toString()], queryFn: () => api<{ data: Product[]; meta: StoreMeta }>(`/barbeiros/loja${qs({ category: cat, q: sp.get('q'), page: sp.get('pagina') })}`, { auth: false }) })
  const set = (k: string, v: string | null) => { const n = new URLSearchParams(sp); if (v) n.set(k, v); else n.delete(k); if (k !== 'pagina') n.delete('pagina'); setSp(n, { replace: true }) }
  const meta = r.data?.meta
  return (
    <>
      <section className="relative overflow-hidden bg-cream">
        <div className="pole-thin absolute inset-y-0 right-0 w-1/3 opacity-20" aria-hidden />
        <div className="relative mx-auto max-w-7xl px-4 py-12">
          <p className="kicker text-neutral-500">Loja Barbeiros da Quebrada</p>
          <h1 className="display mt-1 text-5xl font-bold md:text-6xl">Barba, cabelo &amp; cuidado</h1>
          <p className="mt-2 max-w-xl text-neutral-600">Produtos masculinos escolhidos para a quebrada. A compra e o pagamento são feitos na nossa loja da Nuvemshop, com entrega para o seu endereço.</p>
          <form className="mt-6 flex max-w-xl gap-2" onSubmit={(e) => { e.preventDefault(); set('q', q.trim() || null) }}>
            <label className="relative flex-1"><Search className="absolute left-3 top-3.5 h-4 w-4 text-neutral-400" aria-hidden /><input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Pomada, óleo, máquina…" className="field pl-9" aria-label="Buscar produto" /></label>
            <button type="submit" className="btn-ink">Buscar</button>
          </form>
        </div>
      </section>
      {meta && meta.categories.length > 0 && (
        <div className="border-b border-line"><div className="mx-auto flex max-w-7xl gap-2 overflow-x-auto px-4 py-3">
          <button type="button" onClick={() => set('categoria', null)} className={`chip ${!cat ? 'chip-on' : ''}`}>Tudo</button>
          {meta.categories.filter((c) => !c.parent).map((c) => <button key={c.id} type="button" onClick={() => set('categoria', String(c.id))} className={`chip ${cat === String(c.id) ? 'chip-on' : ''}`}>{c.name}</button>)}
        </div></div>
      )}
      <section className="mx-auto max-w-7xl px-4 py-8">
        {r.isLoading ? <Spinner /> : r.error ? <ErrorNote error={r.error} /> : r.data!.data.length ? (
          <>
            <div className="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4">{r.data!.data.map((p) => <ProductCard key={p.id} p={p} />)}</div>
            {meta!.last > 1 && <div className="mt-8 flex justify-center gap-2">{Array.from({ length: meta!.last }, (_, i) => i + 1).map((n) => <button key={n} type="button" onClick={() => set('pagina', String(n))} className={`chip ${meta!.page === n ? 'chip-on' : ''}`}>{n}</button>)}</div>}
          </>
        ) : <Empty title={meta?.connected ? 'Nenhum produto encontrado' : 'A loja está chegando'}>{meta?.connected ? 'Tente outra busca ou categoria.' : 'Estamos ligando a loja da Nuvemshop. Volte em breve.'}</Empty>}
        {meta?.updated_at && <p className="mt-8 text-center text-xs text-neutral-500">Preços e estoque atualizados da loja em {new Date(meta.updated_at).toLocaleString('pt-BR')}. O valor final é o da loja.</p>}
      </section>
    </>
  )
}

export function ProductPage() {
  const { id } = useParams()
  const r = useQuery({ queryKey: ['bb-product', id], queryFn: () => api<{ data: Product & { related: Product[] } }>(`/barbeiros/loja/${id}`, { auth: false }) })
  if (r.isLoading) return <Spinner />
  if (r.error) return <div className="mx-auto max-w-3xl px-4 py-16"><ErrorNote error={r.error} /></div>
  const p = r.data!.data
  return (
    <div className="mx-auto max-w-6xl px-4 py-8">
      <Link to="/loja" className="inline-flex items-center gap-1 text-sm text-neutral-600 hover:text-ink"><ArrowLeft className="h-4 w-4" />Loja</Link>
      <div className="mt-4 grid gap-8 md:grid-cols-2">
        <div className="aspect-square bg-cream">{p.image ? <img src={p.image} alt={p.name} className="h-full w-full object-contain p-6" /> : <div className="grid h-full place-items-center text-neutral-400">Sem foto</div>}</div>
        <div>
          {p.brand && <p className="kicker text-neutral-500">{p.brand}</p>}
          <h1 className="display mt-1 text-4xl font-bold leading-tight">{p.name}</h1>
          <p className="mt-4">{p.promo_cents != null ? <><span className="mr-2 text-neutral-400 line-through">{brl(p.price_cents)}</span><b className="display text-4xl">{brl(p.promo_cents)}</b></>
            : <b className="display text-4xl">{p.price_cents != null ? brl(p.price_cents) : 'Ver preço na loja'}</b>}</p>
          {p.summary && <p className="mt-5 leading-relaxed text-neutral-700">{p.summary}</p>}
          {p.in_stock ? <a href={p.url} target="_blank" rel="noopener" className="btn-brass mt-8 w-full sm:w-auto">Comprar na loja <ExternalLink className="h-4 w-4" /></a>
            : <p className="mt-8 bg-cream px-4 py-3 text-sm font-semibold">Esgotado no momento.</p>}
          <p className="mt-3 text-xs text-neutral-500">Você vai para a loja Barbeiros da Quebrada na Nuvemshop para escolher variação, frete e pagar com segurança.</p>
        </div>
      </div>
      {p.related.length > 0 && <section className="mt-14"><h2 className="display mb-4 text-2xl font-bold">Combina com</h2><div className="grid grid-cols-2 gap-4 md:grid-cols-4">{p.related.map((x) => <ProductCard key={x.id} p={x} />)}</div></section>}
    </div>
  )
}

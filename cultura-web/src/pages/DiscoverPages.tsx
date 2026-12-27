import { useEffect, useMemo, useState } from 'react'
import { Link, useParams, useSearchParams } from 'react-router'
import { keepPreviousData, useInfiniteQuery, useQuery } from '@tanstack/react-query'
import { ChevronRight, FileText, Handshake, Megaphone, Sparkles, Users } from 'lucide-react'
import { api } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { ArtistCard, GroupCard, ShowCard } from '@/components/Cards'
import { Composer, PostCard } from '@/components/Post'
import { CascadeFilter } from '@/components/CascadeFilter'
import { NewsCard } from '@/components/NewsCard'
import { Empty } from '@/components/Bits'
import { JoinForm } from '@/components/MemberGate'
import { useCatalog, useMe, useUfCities } from '@/lib'
import type { ArtistCard as A, Group, Post, Show, NewsItem } from '@/types'

interface Home { featured: A[]; new_artists: A[]; shows: Show[]; groups: Group[]; recent_posts: Post[]; news: NewsItem[]; counts: { artists: number; hireable: number } }

const QUICK = [['musica', 'Música'], ['hip_hop', 'Hip-Hop'], ['artes_visuais', 'Artes Visuais'], ['artesanato', 'Artesanato'], ['danca', 'Dança'], ['teatro', 'Teatro'], ['circo', 'Circo'], ['audiovisual', 'Audiovisual'], ['livro_leitura', 'Livro e Literatura'], ['trad_populares', 'Culturas Populares'], ['capoeira', 'Capoeira'], ['producao', 'Produção']] as const

export function HomePage() {
  const q = useQuery({ queryKey: ['home'], queryFn: () => api<{ data: Home }>('/cultura/home') })
  const h = q.data?.data
  useEffect(() => { document.title = 'Cultura da Quebrada — rede da cultura independente do DF e Entorno' }, [])
  return (
    <div className="space-y-12 pb-6">
      <section className="relative overflow-hidden bg-ink text-paper">
        <div aria-hidden="true" className="absolute -right-16 -top-16 size-72 rounded-full bg-[#FF2E88] opacity-30 blur-3xl" />
        <div aria-hidden="true" className="absolute -bottom-24 left-1/3 size-72 rounded-full bg-brand opacity-25 blur-3xl" />
        <div className="relative mx-auto grid max-w-7xl gap-8 px-3 py-12 sm:px-4 lg:grid-cols-[1.4fr_1fr] lg:items-end">
          <div>
            <p className="text-xs font-extrabold uppercase tracking-[0.25em] text-brand">Música · arte · artesanato · dança · poesia</p>
            <h1 className="mt-2 text-4xl font-black leading-[1.02] tracking-tight sm:text-6xl">A cena da quebrada tem nome, cara e som.</h1>
            <p className="mt-3 max-w-xl text-lg text-neutral-300">Catálogo de bandas, músicos, compositores, artesãos e artistas do DF e Entorno. Ouça, siga, chame pra show e monte seu projeto para os editais de cultura.</p>
            <div className="mt-5 flex flex-wrap gap-2">
              <Link to="/painel" className="btn-primary"><Sparkles size={18} /> Criar meu perfil de artista</Link>
              <Link to="/artistas?hire=1" className="btn bg-white/10 text-paper hover:bg-white/20"><Handshake size={18} /> Contratar show</Link>
            </div>
          </div>
          {h && <dl className="grid grid-cols-2 gap-3 text-center">
            <div className="rounded-2xl bg-white/5 p-4"><dt className="text-xs uppercase tracking-widest text-neutral-400">Artistas</dt><dd className="text-4xl font-black text-brand">{h.counts.artists}</dd></div>
            <div className="rounded-2xl bg-white/5 p-4"><dt className="text-xs uppercase tracking-widest text-neutral-400">Aceitam show</dt><dd className="text-4xl font-black text-[#FF2E88]">{h.counts.hireable}</dd></div>
          </dl>}
        </div>
      </section>

      <section className="mx-auto max-w-7xl px-3 sm:px-4">
        <h2 className="mb-2 text-sm font-extrabold uppercase tracking-widest text-neutral-500">Explore por segmento cultural</h2>
        <div className="-mx-3 flex gap-2 overflow-x-auto px-3 pb-1 sm:mx-0 sm:flex-wrap sm:px-0">{QUICK.map(([k, v]) => <Link key={k} to={`/artistas?segment=${k}`} className="chip min-h-11 shrink-0 px-4 text-[15px] font-bold hover:border-ink">{v}</Link>)}<Link to="/artistas" className="chip min-h-11 shrink-0 bg-ink px-4 text-[15px] font-bold text-brand">Todos os segmentos</Link></div>
      </section>

      {!!h?.featured.length && (
        <section className="mx-auto max-w-7xl px-3 sm:px-4">
          <div className="mb-3 flex items-end justify-between"><h2 className="text-2xl font-black tracking-tight">Na cena</h2><Link to="/artistas" className="flex items-center text-sm font-bold hover:underline">Ver todos <ChevronRight size={16} /></Link></div>
          <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">{h.featured.slice(0, 12).map((a) => <ArtistCard key={a.id} a={a} />)}</div>
        </section>
      )}

      <section className="mx-auto grid max-w-7xl gap-8 px-3 sm:px-4 lg:grid-cols-[1.3fr_1fr]">
        <div>
          <div className="mb-3 flex items-end justify-between"><h2 className="text-2xl font-black tracking-tight">Saiu agora</h2><Link to="/feed" className="flex items-center text-sm font-bold hover:underline">Abrir feed <ChevronRight size={16} /></Link></div>
          <div className="space-y-3">{h?.recent_posts.length ? h.recent_posts.map((p) => <PostCard key={p.id} p={p} />) : !q.isLoading && <Empty title="A rede está começando.">Seja o primeiro a publicar seu trabalho.</Empty>}</div>
        </div>
        <aside className="space-y-8">
          <div>
            <div className="mb-3 flex items-end justify-between"><h2 className="text-2xl font-black tracking-tight">Agenda</h2><Link to="/agenda" className="flex items-center text-sm font-bold hover:underline">Ver agenda <ChevronRight size={16} /></Link></div>
            <div className="space-y-2">{h?.shows.length ? h.shows.map((s) => <ShowCard key={s.id} s={s} />) : !q.isLoading && <p className="text-sm text-neutral-600">Nenhum show marcado ainda.</p>}</div>
          </div>
          <div>
            <div className="mb-3 flex items-end justify-between"><h2 className="text-2xl font-black tracking-tight">Grupos</h2><Link to="/grupos" className="flex items-center text-sm font-bold hover:underline">Todos <ChevronRight size={16} /></Link></div>
            <div className="space-y-2">{h?.groups.map((g) => <GroupCard key={g.id} g={g} />)}<Link to="/grupos/novo" className="btn-ghost w-full border border-dashed border-neutral-400"><Users size={18} /> Criar um grupo</Link></div>
          </div>
          {!!h?.news?.length && <div>
            <div className="mb-3 flex items-end justify-between"><h2 className="text-2xl font-black tracking-tight">Notícias da cultura</h2><Link to="/noticias" className="flex items-center text-sm font-bold hover:underline">Todas <ChevronRight size={16} /></Link></div>
            <div className="space-y-2">{h.news.map((n) => <NewsCard key={n.id} n={n} compact />)}</div>
            <p className="mt-1 text-xs text-neutral-500">Dos sites oficiais do governo.</p>
          </div>}
          <Link to="/incentivo" className="block rounded-3xl bg-brand p-5">
            <p className="flex items-center gap-2 text-xs font-extrabold uppercase tracking-widest"><FileText size={14} /> Incentivo à cultura</p>
            <p className="mt-1 text-xl font-black leading-tight">Seu trabalho cabe num edital. A gente ajuda a montar o projeto.</p>
            <p className="mt-1 text-sm">PNAB, FAC-DF, LIC-DF, Lei Rouanet e editais do Entorno: ferramenta para escrever, orçar e acompanhar, com assessoria da equipe.</p>
          </Link>
        </aside>
      </section>

      {!!h?.new_artists.length && (
        <section className="mx-auto max-w-7xl px-3 sm:px-4">
          <h2 className="mb-3 text-2xl font-black tracking-tight">Chegaram na rede</h2>
          <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">{h.new_artists.map((a) => <ArtistCard key={a.id} a={a} />)}</div>
        </section>
      )}
    </div>
  )
}

/** /feed — quem eu sigo + meus grupos; aba Descobrir com tudo que é público. */
export function FeedPage() {
  const token = useAuthStore((s) => s.token)
  const me = useMe()
  const [params, setParams] = useSearchParams()
  const tab = !token || params.get('aba') === 'descobrir' ? 'discover' : 'feed'
  const kind = params.get('tipo')
  const q = useInfiniteQuery({
    queryKey: ['feed', tab, kind],
    queryFn: ({ pageParam }) => api<{ data: Post[]; meta?: { following: number } }>(tab === 'feed' ? `/cultura/me/feed${pageParam ? `?before=${pageParam}` : ''}` : `/cultura/posts?${new URLSearchParams({ ...(kind ? { kind } : {}), ...(pageParam ? { before: String(pageParam) } : {}) })}`),
    initialPageParam: 0, getNextPageParam: (last) => (last.data.length >= 20 ? last.data[last.data.length - 1].id : undefined),
    enabled: tab === 'discover' || !!me.data?.data.member,
  })
  useEffect(() => { document.title = 'Feed | Cultura da Quebrada' }, [])
  if (token && me.data && !me.data.data.member) return <JoinForm />
  const posts = q.data?.pages.flatMap((p) => p.data) ?? []
  const following = q.data?.pages[0]?.meta?.following
  return (
    <div className="mx-auto max-w-2xl space-y-4 px-3 py-6 sm:px-4">
      <div className="flex flex-wrap gap-2">
        {token && <button onClick={() => setParams({})} aria-pressed={tab === 'feed'} className={`chip min-h-10 px-4 ${tab === 'feed' ? 'chip-active' : ''}`}>Quem eu sigo</button>}
        <button onClick={() => setParams({ aba: 'descobrir' })} aria-pressed={tab === 'discover' && !kind} className={`chip min-h-10 px-4 ${tab === 'discover' && !kind ? 'chip-active' : ''}`}>Descobrir</button>
        {[['release', 'Lançamentos'], ['work', 'Obras']].map(([k, v]) => <button key={k} onClick={() => setParams({ aba: 'descobrir', tipo: k })} aria-pressed={kind === k} className={`chip min-h-10 px-4 ${kind === k ? 'chip-active' : ''}`}>{v}</button>)}
      </div>
      {token && <Composer />}
      {tab === 'feed' && following === 0 && <Empty title="Seu feed está vazio.">Siga artistas e entre em grupos para ver as novidades aqui. <Link to="/artistas" className="font-bold underline">Achar artistas</Link></Empty>}
      {posts.map((p) => <PostCard key={p.id} p={p} />)}
      {q.hasNextPage && <button onClick={() => void q.fetchNextPage()} disabled={q.isFetchingNextPage} className="btn-ghost w-full border border-neutral-300 bg-white">Carregar mais</button>}
      {q.isLoading && <p className="text-center text-neutral-500">Carregando…</p>}
    </div>
  )
}

export function PostPage() {
  const { id } = useParams()
  const q = useQuery({ queryKey: ['post-page', id], queryFn: () => api<{ data: Post }>(`/cultura/posts/${id}`), retry: false })
  useEffect(() => { if (q.data) document.title = `${q.data.data.author.name} | Cultura da Quebrada` }, [q.data])
  if (q.error) return <div className="py-16 text-center"><h1 className="text-3xl font-black">Publicação não encontrada</h1><Link to="/feed" className="btn-dark mt-6">Ir para o feed</Link></div>
  return <div className="mx-auto max-w-2xl px-3 py-6 sm:px-4">{q.data && <PostCard p={q.data.data} />}</div>
}

/** /artistas — catálogo com filtros (linguagem, gênero, cidade, aceita show, cachê até, plataforma). */
export function ArtistsPage() {
  const c = useCatalog()
  const [params, setParams] = useSearchParams()
  const qs = params.toString()
  const q = useQuery({ queryKey: ['artists', qs], queryFn: () => api<{ data: A[]; meta: { page: number; last_page: number; total: number } }>(`/cultura/artists?${qs}`), placeholderData: keepPreviousData })
  const set = (k: string, v: string | null) => { const p = new URLSearchParams(params); if (v) p.set(k, v); else p.delete(k); p.delete('page'); setParams(p) }
  const hire = params.get('hire') === '1' || !!params.get('fee_max')
  useEffect(() => { document.title = `${hire ? 'Contratar show' : 'Artistas'} | Cultura da Quebrada` }, [hire])
  const kindTags = useMemo(() => Object.entries(c?.tags ?? {}), [c])
  return (
    <div className="mx-auto max-w-7xl px-3 py-6 sm:px-4">
      <h1 className="text-3xl font-black tracking-tight">{hire ? 'Contratar show' : params.get('kind') ? c?.kinds[params.get('kind')!] ?? 'Agentes culturais' : params.get('segment') ? c?.segments[params.get('segment')!] ?? 'Agentes culturais' : 'Agentes culturais'}</h1>
      <p className="mb-4 text-neutral-600">{hire ? 'Artistas que aceitam convite, com cachê "a partir de" informado por eles. Peça orçamento direto pelo perfil.' : 'Músicos, artistas plásticos, artesãos, mestres da cultura popular, produtores, técnicos e todos os agentes da cultura, por segmento, estado e cidade.'} {q.data && `${q.data.meta.total} perfil(is).`}</p>
      <div className="mb-3"><CascadeFilter /></div>
      <div className="mb-5 flex flex-wrap items-center gap-2">
        <select value={params.get('tag') ?? ''} onChange={(e) => set('tag', e.target.value || null)} className="field min-h-10 w-auto py-0 text-sm" aria-label="Gênero ou técnica"><option value="">Gênero / técnica</option>{kindTags.map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select>
        <select value={params.get('platform') ?? ''} onChange={(e) => set('platform', e.target.value || null)} className="field min-h-10 w-auto py-0 text-sm" aria-label="Está no"><option value="">Em qualquer plataforma</option>{c && (Object.entries(c.platforms) as [string, { label: string; type: string }][]).filter(([, p]) => p.type !== 'site').map(([k, p]) => <option key={k} value={k}>No {p.label}</option>)}</select>
        <label className="flex items-center gap-2 text-sm"><input type="checkbox" className="size-4 accent-ink" checked={params.get('hire') === '1'} onChange={(e) => set('hire', e.target.checked ? '1' : null)} /> Aceita show</label>
        {hire && <select value={params.get('fee_max') ?? ''} onChange={(e) => set('fee_max', e.target.value || null)} className="field min-h-10 w-auto py-0 text-sm" aria-label="Cachê até"><option value="">Cachê: qualquer</option>{[300, 500, 800, 1200, 2000, 3500, 5000].map((v) => <option key={v} value={v}>a partir de até R$ {v.toLocaleString('pt-BR')}</option>)}</select>}
        <select value={params.get('sort') ?? 'relevance'} onChange={(e) => set('sort', e.target.value === 'relevance' ? null : e.target.value)} className="field ml-auto min-h-10 w-auto py-0 text-sm" aria-label="Ordenar"><option value="relevance">Relevância</option><option value="followers">Mais seguidos</option><option value="recent">Recém-chegados</option>{hire && <option value="fee_asc">Menor cachê</option>}</select>
      </div>
      {q.data?.data.length === 0 && <Empty title="Ninguém com esses filtros ainda.">Tente tirar algum filtro. Conhece alguém que devia estar aqui? Manda o link da rede pra pessoa.</Empty>}
      <div className={`grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-6 ${q.isFetching && !q.isLoading ? 'opacity-60' : ''}`}>{q.data?.data.map((a) => <ArtistCard key={a.id} a={a} />)}</div>
      {q.data && q.data.meta.last_page > 1 && <nav aria-label="Páginas" className="mt-6 flex items-center justify-center gap-2">
        <button disabled={q.data.meta.page <= 1} onClick={() => set('page', String(q.data!.meta.page - 1))} className="btn-ghost border border-neutral-300 bg-white">Anterior</button><span className="text-sm">Página {q.data.meta.page} de {q.data.meta.last_page}</span>
        <button disabled={q.data.meta.page >= q.data.meta.last_page} onClick={() => set('page', String(q.data!.meta.page + 1))} className="btn-ghost border border-neutral-300 bg-white">Próxima</button></nav>}
    </div>
  )
}

export function AgendaPage() {
  const c = useCatalog()
  const [params, setParams] = useSearchParams()
  const q = useQuery({ queryKey: ['shows', params.toString()], queryFn: () => api<{ data: Show[] }>(`/cultura/shows?${params}`) })
  const agendaCities = useUfCities(params.get('uf'))
  useEffect(() => { document.title = 'Agenda de shows | Cultura da Quebrada' }, [])
  const set = (k: string, v: string | null) => { const p = new URLSearchParams(params); if (v) p.set(k, v); else p.delete(k); setParams(p) }
  return (
    <div className="mx-auto max-w-3xl px-3 py-6 sm:px-4">
      <div className="mb-4 flex flex-wrap items-end gap-3"><h1 className="mr-auto text-3xl font-black">Agenda de shows</h1><Link to="/painel/shows" className="btn-primary min-h-10 px-3 text-sm"><Megaphone size={16} /> Divulgar meu show</Link></div>
      <div className="mb-4 flex flex-wrap items-center gap-2">
        <select value={params.get('segment') ?? ''} onChange={(e) => set('segment', e.target.value || null)} className="field min-h-10 w-auto max-w-full py-0 text-sm" aria-label="Segmento"><option value="">Todos os segmentos</option>{c && Object.entries(c.segments).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select>
        <select value={params.get('uf') ?? ''} onChange={(e) => { const p = new URLSearchParams(params); if (e.target.value) p.set('uf', e.target.value); else p.delete('uf'); p.delete('municipality_id'); setParams(p) }} className="field min-h-10 w-auto py-0 text-sm" aria-label="Estado"><option value="">Todos os estados</option>{c?.ufs.map((u) => <option key={u.uf} value={u.uf}>{u.name}</option>)}</select>
        {params.get('uf') && <select value={params.get('municipality_id') ?? ''} onChange={(e) => set('municipality_id', e.target.value || null)} className="field min-h-10 w-auto max-w-56 py-0 text-sm" aria-label="Cidade"><option value="">Todas as cidades</option>{agendaCities?.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}</select>}
        <select value={params.get('tag') ?? ''} onChange={(e) => set('tag', e.target.value || null)} className="field min-h-10 w-auto py-0 text-sm" aria-label="Gênero"><option value="">Todos os gêneros</option>{c && Object.entries(c.tags).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select>
        <label className="flex items-center gap-2 text-sm"><input type="checkbox" className="size-4 accent-ink" checked={params.get('free') === '1'} onChange={(e) => set('free', e.target.checked ? '1' : null)} /> Só grátis</label>
      </div>
      {q.data?.data.length === 0 && <Empty title="Nenhum show marcado com esses filtros." />}
      <div className="space-y-2">{q.data?.data.map((s) => <ShowCard key={s.id} s={s} />)}</div>
    </div>
  )
}

export function GroupsPage() {
  const token = useAuthStore((s) => s.token)
  const [q, setQ] = useState('')
  const all = useQuery({ queryKey: ['groups', q], queryFn: () => api<{ data: Group[] }>(`/cultura/groups${q ? `?q=${encodeURIComponent(q)}` : ''}`) })
  const mine = useQuery({ queryKey: ['mygroups'], queryFn: () => api<{ data: Group[] }>('/cultura/me/groups'), enabled: !!token })
  useEffect(() => { document.title = 'Grupos | Cultura da Quebrada' }, [])
  return (
    <div className="mx-auto max-w-4xl space-y-6 px-3 py-6 sm:px-4">
      <div className="flex flex-wrap items-end gap-3"><div className="mr-auto"><h1 className="text-3xl font-black">Grupos</h1><p className="text-neutral-600">Coletivos, cenas, ofícios e quebradas: cada grupo com sua conversa e sua moderação.</p></div><Link to="/grupos/novo" className="btn-primary"><Users size={18} /> Criar grupo</Link></div>
      {!!mine.data?.data.length && <section><h2 className="mb-2 text-lg font-black">Meus grupos</h2><div className="grid gap-2 sm:grid-cols-2">{mine.data.data.map((g) => <GroupCard key={g.id} g={g} />)}</div></section>}
      <section>
        <input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Buscar grupo" aria-label="Buscar grupo" className="field mb-3" />
        {all.data?.data.length === 0 && <Empty title="Nenhum grupo ainda.">Crie o primeiro: do seu coletivo, do seu ofício ou da sua quebrada.</Empty>}
        <div className="grid gap-2 sm:grid-cols-2">{all.data?.data.map((g) => <GroupCard key={g.id} g={g} />)}</div>
      </section>
    </div>
  )
}

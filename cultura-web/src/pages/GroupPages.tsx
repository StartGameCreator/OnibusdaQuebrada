import { useEffect, useState, type FormEvent } from 'react'
import { Link, useNavigate, useParams } from 'react-router'
import { useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Lock, LogOut, Settings, ShieldCheck, Users } from 'lucide-react'
import { api } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { Avatar, Empty, LoginHint, ReportButton } from '@/components/Bits'
import { Composer, PostCard } from '@/components/Post'
import { MemberGate } from '@/components/MemberGate'
import { useCatalog } from '@/lib'
import type { GroupDetail, Post } from '@/types'

interface M { user_id: number; name: string; role: string; status: string }

function Members({ g }: { g: GroupDetail }) {
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['gmembers', g.id], queryFn: () => api<{ data: M[] }>(`/cultura/me/groups/${g.id}/members`) })
  const act = useMutation({ mutationFn: ({ id, action }: { id: number; action: string }) => api(`/cultura/me/groups/${g.id}/members/${id}`, { method: 'POST', body: { action } }), onSuccess: () => { void qc.invalidateQueries({ queryKey: ['gmembers', g.id] }); void qc.invalidateQueries({ queryKey: ['group'] }) } })
  const owner = g.my_role === 'owner'
  return (
    <section className="rounded-2xl bg-white p-4 ring-1 ring-black/5">
      <h2 className="mb-2 flex items-center gap-2 font-black"><ShieldCheck size={18} /> Moderação do grupo</h2>
      {act.error && <p role="alert" className="mb-2 text-sm text-red-700">{(act.error as Error).message}</p>}
      <ul className="max-h-96 space-y-1 overflow-y-auto text-sm">
        {q.data?.data.map((m) => (
          <li key={m.user_id} className="flex flex-wrap items-center gap-2 rounded-lg p-1.5 hover:bg-mist">
            <span className="mr-auto"><b>{m.name}</b> <span className="text-xs text-neutral-500">{m.role === 'owner' ? 'criou o grupo' : m.role === 'moderator' ? 'modera' : ''}{m.status === 'pending' && ' · pediu para entrar'}{m.status === 'banned' && ' · removido'}</span></span>
            {m.role !== 'owner' && <>
              {m.status === 'pending' && <><button onClick={() => act.mutate({ id: m.user_id, action: 'approve' })} className="chip">Aceitar</button><button onClick={() => act.mutate({ id: m.user_id, action: 'reject' })} className="chip">Recusar</button></>}
              {m.status === 'active' && <button onClick={() => { if (confirm(`Remover ${m.name} do grupo?`)) act.mutate({ id: m.user_id, action: 'ban' }) }} className="chip">Remover</button>}
              {m.status === 'banned' && <button onClick={() => act.mutate({ id: m.user_id, action: 'unban' })} className="chip">Desfazer</button>}
              {owner && m.status === 'active' && (m.role === 'moderator' ? <button onClick={() => act.mutate({ id: m.user_id, action: 'demote' })} className="chip">Tirar moderação</button> : <button onClick={() => act.mutate({ id: m.user_id, action: 'promote' })} className="chip">Tornar moderador</button>)}
              {owner && m.status === 'active' && <button onClick={() => { if (confirm(`Passar a coordenação do grupo para ${m.name}?`)) act.mutate({ id: m.user_id, action: 'transfer' }) }} className="chip">Passar coordenação</button>}
            </>}
          </li>
        ))}
      </ul>
    </section>
  )
}

export function GroupPage() {
  const { slug = '' } = useParams()
  const token = useAuthStore((s) => s.token)
  const navigate = useNavigate()
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['group', slug, !!token], queryFn: () => api<{ data: GroupDetail }>(`/cultura/groups/${slug}`), retry: false })
  const g = q.data?.data
  const posts = useInfiniteQuery({
    queryKey: ['posts', 'group', g?.id], enabled: !!g?.can_see_posts,
    queryFn: ({ pageParam }) => api<{ data: Post[] }>(`/cultura/posts?group_id=${g!.id}${pageParam ? `&before=${pageParam}` : ''}`),
    initialPageParam: 0, getNextPageParam: (last) => (last.data.length >= 20 ? last.data[last.data.length - 1].id : undefined),
  })
  const join = useMutation({ mutationFn: () => api(`/cultura/me/groups/${g!.id}/join`, { method: 'POST' }), onSuccess: () => void qc.invalidateQueries({ queryKey: ['group', slug] }) })
  const leave = useMutation({ mutationFn: () => api(`/cultura/me/groups/${g!.id}/join`, { method: 'DELETE' }), onSuccess: () => void qc.invalidateQueries({ queryKey: ['group', slug] }) })
  const [showRules, setShowRules] = useState(false)
  useEffect(() => { if (g) document.title = `${g.name} | Grupos | Cultura da Quebrada` }, [g])
  if (q.error) return <div className="py-16 text-center"><h1 className="text-3xl font-black">Grupo não encontrado</h1><Link to="/grupos" className="btn-dark mt-6">Ver grupos</Link></div>
  if (!g) return <p className="p-10 text-center text-neutral-500">Carregando…</p>
  const mod = g.my_status === 'active' && (g.my_role === 'owner' || g.my_role === 'moderator')
  const list = posts.data?.pages.flatMap((p) => p.data) ?? []
  return (
    <div className="mx-auto grid max-w-5xl gap-6 px-3 py-6 sm:px-4 lg:grid-cols-[1fr_320px]">
      <div className="min-w-0 space-y-4">
        <header className="rounded-3xl bg-ink p-6 text-paper">
          <div className="flex items-start gap-4"><Avatar src={g.avatar?.thumb} name={g.name} size={64} className="rounded-2xl" />
            <div className="min-w-0 flex-1"><h1 className="flex items-center gap-2 text-2xl font-black">{g.name}{g.visibility === 'closed' && <Lock size={18} aria-label="Grupo fechado" />}</h1><p className="text-neutral-300">{g.description}</p>
              <p className="mt-1 text-sm text-neutral-400">{g.members_count} participante(s) · {g.visibility === 'closed' ? 'fechado: entrada aprovada pela moderação' : 'aberto'}</p></div></div>
          <div className="mt-4 flex flex-wrap gap-2">
            {!token ? <button onClick={() => navigate('/entrar?volta=' + encodeURIComponent(location.pathname))} className="btn-primary min-h-10">Entrar no grupo</button>
              : g.my_status === 'active' ? (g.my_role !== 'owner' && <button onClick={() => leave.mutate()} className="btn bg-white/10 text-paper hover:bg-white/20"><LogOut size={16} /> Sair do grupo</button>)
                : g.my_status === 'pending' ? <span className="rounded-xl bg-white/10 px-4 py-2 text-sm">Pedido enviado: aguardando a moderação do grupo</span>
                  : g.my_status === 'banned' ? <span className="text-sm text-neutral-400">Você foi removido deste grupo.</span>
                    : <button onClick={() => join.mutate()} disabled={join.isPending} className="btn-primary min-h-10"><Users size={16} /> {g.visibility === 'closed' ? 'Pedir para entrar' : 'Entrar no grupo'}</button>}
            {g.rules && <button onClick={() => setShowRules(!showRules)} className="btn bg-white/10 text-paper hover:bg-white/20"><Settings size={16} /> Regras do grupo</button>}
          </div>
          {join.error && <p role="alert" className="mt-2 text-sm text-red-300">{(join.error as Error).message}</p>}
          {showRules && g.rules && <p className="mt-3 whitespace-pre-line rounded-xl bg-white/5 p-3 text-sm">{g.rules}</p>}
        </header>
        {g.my_status === 'active' && <MemberGate><Composer groupId={g.id} /></MemberGate>}
        {!g.can_see_posts ? <Empty title="Grupo fechado">Só quem participa vê as publicações.{!token && <LoginHint text=" " />}</Empty> : <>
          {list.length === 0 && !posts.isLoading && <Empty title="Ninguém publicou ainda." />}
          <div className="space-y-3">{list.map((p) => <PostCard key={p.id} p={{ ...p, mine: p.mine || mod }} onDeleted={() => void posts.refetch()} />)}</div>
          {posts.hasNextPage && <button onClick={() => void posts.fetchNextPage()} className="btn-ghost w-full border border-neutral-300 bg-white">Mais publicações</button>}
        </>}
      </div>
      <aside className="space-y-4">
        <section className="rounded-2xl bg-white p-4 text-sm ring-1 ring-black/5"><h2 className="mb-1 font-black">Quem modera</h2><ul>{g.moderators.map((m, i) => <li key={i}>{m.name} <span className="text-neutral-500">· {m.role === 'owner' ? 'criou' : 'modera'}</span></li>)}</ul></section>
        {mod && <Members g={g} />}
        <div className="text-center"><ReportButton type="group" id={g.id} /></div>
      </aside>
    </div>
  )
}

export function NewGroupPage() {
  const c = useCatalog()
  const navigate = useNavigate()
  const [f, setF] = useState({ name: '', description: '', rules: '', visibility: 'public', tags: [] as string[] })
  const save = useMutation({ mutationFn: () => api<{ data: { slug: string } }>('/cultura/me/groups', { method: 'POST', body: { ...f, rules: f.rules || null } }), onSuccess: (r) => navigate(`/grupos/${r.data.slug}`) })
  useEffect(() => { document.title = 'Criar grupo | Cultura da Quebrada' }, [])
  return (
    <MemberGate>
      <form onSubmit={(e: FormEvent) => { e.preventDefault(); save.mutate() }} className="mx-auto max-w-xl space-y-4 px-4 py-8">
        <h1 className="text-3xl font-black">Criar grupo</h1>
        <label className="block text-sm font-semibold">Nome<input required minLength={3} maxLength={80} value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} placeholder="Ex.: Rap de Samambaia, Artesãs do Recanto" className="field mt-1" /></label>
        <label className="block text-sm font-semibold">Sobre o grupo<textarea required minLength={10} maxLength={500} rows={3} value={f.description} onChange={(e) => setF({ ...f, description: e.target.value })} className="field mt-1 min-h-20 py-2" /></label>
        <fieldset><legend className="mb-1 text-sm font-semibold">Quem pode ver</legend><div className="grid grid-cols-2 gap-2">{[['public', 'Aberto', 'Qualquer um vê e entra'], ['closed', 'Fechado', 'Entrada aprovada; publicações só para participantes']].map(([k, t, d]) => <button type="button" key={k} onClick={() => setF({ ...f, visibility: k })} aria-pressed={f.visibility === k} className={`rounded-xl border-2 p-3 text-left ${f.visibility === k ? 'border-ink bg-brand' : 'border-transparent bg-white'}`}><b className="block">{t}</b><span className="text-xs">{d}</span></button>)}</div></fieldset>
        {c && <fieldset><legend className="mb-1 text-sm font-semibold">Temas (até 6)</legend><div className="flex flex-wrap gap-1.5">{Object.entries(c.tags).map(([k, v]) => <button type="button" key={k} onClick={() => setF({ ...f, tags: f.tags.includes(k) ? f.tags.filter((t) => t !== k) : f.tags.length < 6 ? [...f.tags, k] : f.tags })} aria-pressed={f.tags.includes(k)} className={`chip ${f.tags.includes(k) ? 'chip-active' : ''}`}>{v}</button>)}</div></fieldset>}
        <label className="block text-sm font-semibold">Regras do grupo (opcional)<textarea maxLength={3000} rows={4} value={f.rules} onChange={(e) => setF({ ...f, rules: e.target.value })} placeholder="Além das regras da rede: o que pode e o que não pode aqui." className="field mt-1 min-h-24 py-2" /></label>
        <p className="text-xs text-neutral-500">Quem cria modera: aceita pedidos, apaga publicações e remove participantes. As regras gerais da rede valem em todos os grupos.</p>
        {save.error && <p role="alert" className="rounded bg-red-50 p-2 text-sm text-red-800">{(save.error as Error).message}</p>}
        <button className="btn-dark w-full" disabled={save.isPending}>Criar grupo</button>
      </form>
    </MemberGate>
  )
}

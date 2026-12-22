import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Check, ExternalLink, Link2, RefreshCw, Star, Trash2 } from 'lucide-react'
import { api } from '@/services/api'
import { ErrorState, Loading, PageHeader } from '@/components/States'
import { ECOSYSTEM } from '@/ecosystem'
import { useTab } from '@/modules/admin/useTab'

interface Overview {
  shops: Record<string, number>; appointments_30d: number; done_30d: number; posts_30d: number; open_reports: number; checkout_enabled: boolean
  store: { configured: boolean; connected: boolean; store_id: string | null; scope: string | null; last_sync_at: string | null; last_error: string | null; products: number }
}
interface ShopRow { id: number; slug: string; name: string; neighborhood: string | null; city: string | null; uf: string | null; status: string; suspended_reason: string | null; rating_avg: number | null; rating_count: number; created_at: string }
interface ReportRow { type: 'post' | 'comment' | 'review'; id: number; reports: number; reasons: Record<string, number>; text: string | null; image?: string | null; rating?: number; state: string }
interface Product { id: number; name: string; brand: string | null; url: string; image: string | null; price_cents: number; promo_cents: number | null; in_stock: boolean; featured: boolean }

const box = 'rounded-xl bg-white p-4 ring-1 ring-black/5 dark:bg-neutral-900'
const btn = 'inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-xs font-semibold disabled:opacity-50'
const STATUS: Record<string, string> = { draft: 'Rascunho', published: 'Publicada', suspended: 'Suspensa' }
const TYPE: Record<string, string> = { post: 'Post do feed', comment: 'Comentário', review: 'Avaliação' }
const REASON: Record<string, string> = { ofensivo: 'Ofensivo', spam: 'Propaganda ou golpe', nao_e_corte: 'Não é corte', outro: 'Outro' }
const brl = (c: number) => (c / 100).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' })
const when = (iso: string | null) => (iso ? new Date(iso).toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short' }) : '—')
const SITE = ECOSYSTEM.barbeiros.url

/**
 * Barbeiros da Quebrada (ADR-088): indicadores, barbearias, moderação do feed e loja Nuvemshop.
 * O superadmin não vê agenda, caixa nem clientes de cada barbearia: esses dados são privados do estabelecimento.
 */
export function BarbeariaAdminPage() {
  const tabs = { kpi: 'Indicadores', barbearias: 'Barbearias', moderacao: 'Moderação', loja: 'Loja (Nuvemshop)' } as const
  // A volta da Nuvemshop chega com ?loja=
  const [tab, setTab] = useTab<keyof typeof tabs>(new URLSearchParams(window.location.search).has('loja') ? 'loja' : 'kpi', Object.keys(tabs) as (keyof typeof tabs)[])
  return (
    <div className="space-y-4">
      <PageHeader title="Barbeiros da Quebrada" subtitle="Marketplace de barbearias: vitrines, feed de cortes e loja." action={<a href={SITE} target="_blank" rel="noopener" className={`${btn} bg-neutral-100 dark:bg-neutral-800`}><ExternalLink size={14} /> Abrir site</a>} />
      <div role="tablist" className="flex gap-1 overflow-x-auto">
        {(Object.keys(tabs) as (keyof typeof tabs)[]).map((k) => <button key={k} role="tab" aria-selected={tab === k} onClick={() => setTab(k)} className={`${btn} px-3 py-2 text-sm ${tab === k ? 'bg-neutral-900 text-white dark:bg-yellow-400 dark:text-black' : 'bg-white ring-1 ring-black/5 dark:bg-neutral-900'}`}>{tabs[k]}</button>)}
      </div>
      {tab === 'kpi' && <Kpis />}
      {tab === 'barbearias' && <Shops />}
      {tab === 'moderacao' && <Moderation />}
      {tab === 'loja' && <Store />}
    </div>
  )
}

const useOverview = () => useQuery({ queryKey: ['bb-admin'], queryFn: () => api<{ data: Overview }>('/admin/barbearia') })

function Kpis() {
  const r = useOverview()
  if (r.isLoading) return <Loading />
  if (r.error) return <ErrorState error={r.error} />
  const o = r.data!.data
  const cards: [string, string | number][] = [
    ['Barbearias publicadas', o.shops.published ?? 0], ['Rascunhos', o.shops.draft ?? 0], ['Suspensas', o.shops.suspended ?? 0], ['Denúncias abertas', o.open_reports],
    ['Agendamentos (30 dias)', o.appointments_30d], ['Atendimentos concluídos (30 dias)', o.done_30d], ['Posts no feed (30 dias)', o.posts_30d], ['Produtos na loja', o.store.products],
  ]
  return (
    <>
      <div className="grid grid-cols-2 gap-3 md:grid-cols-4">{cards.map(([l, v]) => <div key={l} className={box}><p className="text-2xl font-black tabular-nums">{v}</p><p className="text-xs text-neutral-500">{l}</p></div>)}</div>
      <p className="text-xs text-neutral-500">Sinal online pelo Mercado Pago: {o.checkout_enabled ? 'ligado' : 'desligado (BARBEARIA_CHECKOUT_ENABLED=false)'}. Cada barbearia recebe na própria conta; a plataforma não cobra taxa.</p>
    </>
  )
}

function Shops() {
  const qc = useQueryClient()
  const [status, setStatus] = useState(''); const [q, setQ] = useState('')
  const r = useQuery({ queryKey: ['bb-admin-shops', status, q], queryFn: () => api<{ data: ShopRow[] }>(`/admin/barbearia/barbearias?status=${status}&q=${encodeURIComponent(q)}`) })
  const sus = useMutation({
    mutationFn: (v: { id: number; on: boolean; reason?: string }) => api(`/admin/barbearia/barbearias/${v.id}/suspender`, { method: 'POST', body: JSON.stringify({ on: v.on, reason: v.reason ?? null }) }),
    onSuccess: () => { qc.invalidateQueries({ queryKey: ['bb-admin-shops'] }); qc.invalidateQueries({ queryKey: ['bb-admin'] }) },
  })
  return (
    <div className={box}>
      <div className="mb-3 flex flex-wrap gap-2">
        <input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Buscar pelo nome" className="rounded-lg border border-neutral-300 px-2 py-1.5 text-sm dark:border-neutral-700 dark:bg-neutral-900" />
        <select value={status} onChange={(e) => setStatus(e.target.value)} className="rounded-lg border border-neutral-300 px-2 py-1.5 text-sm dark:border-neutral-700 dark:bg-neutral-900">
          <option value="">Todas</option>{Object.entries(STATUS).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
        </select>
      </div>
      {r.isLoading ? <Loading /> : r.error ? <ErrorState error={r.error} /> : r.data!.data.length === 0 ? <p className="text-sm text-neutral-500">Nenhuma barbearia.</p> : (
        <ul className="divide-y divide-black/5 dark:divide-white/10">
          {r.data!.data.map((s) => (
            <li key={s.id} className="flex flex-wrap items-center gap-2 py-2 text-sm">
              <div className="min-w-0 flex-1">
                <a href={`${SITE}/b/${s.slug}`} target="_blank" rel="noopener" className="font-semibold hover:underline">{s.name}</a>
                <p className="text-xs text-neutral-500">{[s.neighborhood, s.city && `${s.city}/${s.uf}`].filter(Boolean).join(' · ')} · {STATUS[s.status] ?? s.status}{s.rating_count ? ` · ${s.rating_avg?.toLocaleString('pt-BR')} (${s.rating_count})` : ''}{s.suspended_reason ? ` · motivo: ${s.suspended_reason}` : ''}</p>
              </div>
              {s.status === 'suspended'
                ? <button disabled={sus.isPending} onClick={() => sus.mutate({ id: s.id, on: false })} className={`${btn} bg-neutral-100 dark:bg-neutral-800`}>Reativar (volta a rascunho)</button>
                : <button disabled={sus.isPending} onClick={() => { const reason = window.prompt('Motivo da suspensão (a barbearia vê este texto):'); if (reason?.trim()) sus.mutate({ id: s.id, on: true, reason: reason.trim() }) }} className={`${btn} bg-red-50 text-red-700 dark:bg-red-950 dark:text-red-300`}>Suspender</button>}
            </li>
          ))}
        </ul>
      )}
      {sus.error && <ErrorState error={sus.error} />}
    </div>
  )
}

function Moderation() {
  const qc = useQueryClient()
  const r = useQuery({ queryKey: ['bb-admin-reports'], queryFn: () => api<{ data: ReportRow[] }>('/admin/barbearia/denuncias') })
  const dec = useMutation({
    mutationFn: (v: { type: string; id: number; decision: 'keep' | 'remove' }) => api(`/admin/barbearia/denuncias/${v.type}/${v.id}`, { method: 'POST', body: JSON.stringify({ decision: v.decision }) }),
    onSuccess: () => { qc.invalidateQueries({ queryKey: ['bb-admin-reports'] }); qc.invalidateQueries({ queryKey: ['bb-admin'] }) },
  })
  if (r.isLoading) return <Loading />
  if (r.error) return <ErrorState error={r.error} />
  const rows = r.data!.data
  return (
    <div className="space-y-3">
      <p className="text-xs text-neutral-500">Conteúdo com 3 denúncias some sozinho até a decisão. Manter devolve ao ar e encerra as denúncias; remover esconde de vez.</p>
      {rows.length === 0 && <div className={box}><p className="text-sm text-neutral-500">Nenhuma denúncia aberta.</p></div>}
      {rows.map((x) => (
        <div key={`${x.type}-${x.id}`} className={`${box} flex gap-3`}>
          {x.image && <img src={x.image} alt="" className="h-24 w-20 shrink-0 rounded object-cover" />}
          <div className="min-w-0 flex-1">
            <p className="text-xs font-semibold uppercase text-neutral-500">{TYPE[x.type]} · {x.reports} denúncia(s) · {x.state === 'published' || x.state === 'visible' ? 'no ar' : 'fora do ar'}</p>
            {x.rating != null && <p className="text-sm">Nota {x.rating}</p>}
            <p className="mt-1 whitespace-pre-line text-sm">{x.text || <i className="text-neutral-400">sem texto</i>}</p>
            <p className="mt-1 text-xs text-neutral-500">{Object.entries(x.reasons).map(([k, n]) => `${REASON[k] ?? k} (${n})`).join(' · ')}</p>
          </div>
          <div className="flex shrink-0 flex-col gap-1">
            <button disabled={dec.isPending} onClick={() => dec.mutate({ type: x.type, id: x.id, decision: 'keep' })} className={`${btn} bg-neutral-100 dark:bg-neutral-800`}><Check size={14} /> Manter</button>
            <button disabled={dec.isPending} onClick={() => dec.mutate({ type: x.type, id: x.id, decision: 'remove' })} className={`${btn} bg-red-600 text-white`}><Trash2 size={14} /> Remover</button>
          </div>
        </div>
      ))}
      {dec.error && <ErrorState error={dec.error} />}
    </div>
  )
}

function Store() {
  const qc = useQueryClient()
  const o = useOverview()
  const p = useQuery({ queryKey: ['bb-admin-products'], queryFn: () => api<{ data: Product[] }>('/admin/barbearia/loja/produtos') })
  const connect = useMutation({ mutationFn: () => api<{ data: { url: string } }>('/admin/barbearia/loja/ligar', { method: 'POST' }), onSuccess: (d) => { window.location.href = d.data.url } })
  const sync = useMutation({
    mutationFn: () => api<{ data: Record<string, number> }>('/admin/barbearia/loja/sincronizar', { method: 'POST' }),
    onSuccess: () => { qc.invalidateQueries({ queryKey: ['bb-admin'] }); qc.invalidateQueries({ queryKey: ['bb-admin-products'] }) },
  })
  const feat = useMutation({
    mutationFn: (v: { id: number; on: boolean }) => api(`/admin/barbearia/loja/produtos/${v.id}/destaque`, { method: 'POST', body: JSON.stringify({ on: v.on }) }),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['bb-admin-products'] }),
  })
  if (o.isLoading) return <Loading />
  if (o.error) return <ErrorState error={o.error} />
  const s = o.data!.data.store
  const params = new URLSearchParams(window.location.search); const back = params.get('loja')
  return (
    <div className="space-y-3">
      {back && <div className={`${box} text-sm`}>{back === 'ok' ? 'Loja conectada. Agora sincronize os produtos.' : `Não foi possível conectar a loja${params.get('msg') ? `: ${params.get('msg')}` : '.'} Tente de novo.`}</div>}
      <div className={box}>
        <h3 className="font-bold">Loja Nuvemshop</h3>
        {!s.configured ? (
          <p className="mt-1 text-sm text-neutral-600 dark:text-neutral-400">Falta configurar o app Nuvemshop no servidor (NUVEMSHOP_APP_ID, NUVEMSHOP_CLIENT_SECRET e NUVEMSHOP_USER_AGENT no .env). Depois disso, o botão de conectar aparece aqui.</p>
        ) : (
          <>
            <p className="mt-1 text-sm">{s.connected ? <>Conectada à loja <b>{s.store_id}</b> · permissão {s.scope ?? '—'}</> : 'Ainda não conectada.'}</p>
            <p className="text-xs text-neutral-500">Última sincronização: {when(s.last_sync_at)} · {s.products} produto(s). Sincroniza sozinha a cada 30 minutos.</p>
            {s.last_error && <p className="mt-1 text-xs text-red-600">Último erro: {s.last_error}</p>}
            <div className="mt-3 flex gap-2">
              <button disabled={connect.isPending} onClick={() => connect.mutate()} className={`${btn} bg-neutral-900 text-white dark:bg-yellow-400 dark:text-black`}><Link2 size={14} /> {s.connected ? 'Reconectar' : 'Conectar loja'}</button>
              {s.connected && <button disabled={sync.isPending} onClick={() => sync.mutate()} className={`${btn} bg-neutral-100 dark:bg-neutral-800`}><RefreshCw size={14} className={sync.isPending ? 'animate-spin' : ''} /> Sincronizar agora</button>}
            </div>
            {sync.data && <p className="mt-2 text-xs text-neutral-500">{Object.entries(sync.data.data).map(([k, v]) => `${k}: ${v}`).join(' · ')}</p>}
            {(connect.error || sync.error) && <ErrorState error={(connect.error || sync.error)!} />}
          </>
        )}
      </div>
      <div className={box}>
        <h3 className="mb-2 font-bold">Produtos ({p.data?.data.length ?? 0})</h3>
        <p className="mb-2 text-xs text-neutral-500">Preço e estoque vêm da Nuvemshop; a compra é feita lá. Aqui você só escolhe o que aparece em destaque.</p>
        {p.isLoading ? <Loading /> : p.error ? <ErrorState error={p.error} /> : (
          <ul className="divide-y divide-black/5 dark:divide-white/10">
            {p.data!.data.map((x) => (
              <li key={x.id} className="flex items-center gap-3 py-2 text-sm">
                {x.image ? <img src={x.image} alt="" className="h-10 w-10 rounded object-cover" /> : <div className="h-10 w-10 rounded bg-neutral-100" />}
                <div className="min-w-0 flex-1"><a href={x.url} target="_blank" rel="noopener" className="font-medium hover:underline">{x.name}</a><p className="text-xs text-neutral-500">{x.brand ?? '—'} · {brl(x.promo_cents ?? x.price_cents)}{x.in_stock ? '' : ' · sem estoque'}</p></div>
                <button onClick={() => feat.mutate({ id: x.id, on: !x.featured })} aria-pressed={x.featured} className={`${btn} ${x.featured ? 'bg-yellow-400 text-black' : 'bg-neutral-100 dark:bg-neutral-800'}`}><Star size={14} /> {x.featured ? 'Em destaque' : 'Destacar'}</button>
              </li>
            ))}
          </ul>
        )}
      </div>
    </div>
  )
}

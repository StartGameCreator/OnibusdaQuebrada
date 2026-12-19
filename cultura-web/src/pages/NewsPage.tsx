import { useEffect, useState } from 'react'
import { useSearchParams } from 'react-router'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { Newspaper, Search } from 'lucide-react'
import { api } from '@/services/api'
import { NewsCard } from '@/components/NewsCard'
import { Empty } from '@/components/Bits'
import { useCatalog } from '@/lib'
import type { NewsItem, NewsSource } from '@/types'

const SCOPES: Record<string, string> = { federal: 'Federal', estadual: 'Estadual', municipal: 'Municipal', outro: 'Outros órgãos' }

/** Notícias da cultura vindas dos feeds RSS de sites oficiais cadastrados pela equipe. */
export function NewsPage() {
  const c = useCatalog()
  const [params, setParams] = useSearchParams()
  const [q, setQ] = useState(params.get('q') ?? '')
  const list = useQuery({ queryKey: ['news', params.toString()], queryFn: () => api<{ data: NewsItem[]; meta: { total: number; page: number; last_page: number } }>(`/cultura/news?${params}`), placeholderData: keepPreviousData })
  const sources = useQuery({ queryKey: ['news-sources'], queryFn: () => api<{ data: (NewsSource & { items: number })[] }>('/cultura/news/sources'), staleTime: 5 * 60_000 }).data?.data
  useEffect(() => { document.title = 'Notícias da cultura | Cultura da Quebrada' }, [])
  const set = (k: string, v: string | null) => { const p = new URLSearchParams(params); if (v) p.set(k, v); else p.delete(k); p.delete('page'); setParams(p) }
  const sel = 'field min-h-10 w-auto max-w-56 py-0 text-sm'
  const meta = list.data?.meta
  const page = meta?.page ?? 1
  return (
    <div className="mx-auto max-w-3xl px-3 py-6 sm:px-4">
      <h1 className="flex items-center gap-2 text-3xl font-black"><Newspaper /> Notícias da cultura</h1>
      <p className="mt-1 text-sm text-neutral-600">Editais, leis de incentivo, programas e ações culturais publicados nos sites oficiais do governo. Aqui fica o título e um resumo curto; a matéria completa está no site de cada órgão.</p>

      <form onSubmit={(e) => { e.preventDefault(); set('q', q.trim() || null) }} className="mt-4 flex flex-wrap items-center gap-2" role="search">
        <label className="relative min-w-48 flex-1"><span className="sr-only">Buscar notícia</span><Search size={16} className="absolute left-3 top-3 text-neutral-500" aria-hidden /><input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Buscar: edital, PNAB, Rouanet…" className="field min-h-10 py-0 pl-9 text-sm" /></label>
        <select aria-label="Esfera" value={params.get('scope') ?? ''} onChange={(e) => set('scope', e.target.value || null)} className={sel}><option value="">Todas as esferas</option>{Object.entries(SCOPES).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select>
        <select aria-label="Estado" value={params.get('uf') ?? ''} onChange={(e) => set('uf', e.target.value || null)} className={sel}><option value="">Todos os estados</option>{c?.ufs.map((u) => <option key={u.uf} value={u.uf}>{u.name}</option>)}</select>
        <select aria-label="Fonte" value={params.get('source') ?? ''} onChange={(e) => set('source', e.target.value || null)} className={sel}><option value="">Todas as fontes</option>{sources?.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</select>
      </form>
      {params.get('uf') && <p className="mt-2 text-xs text-neutral-500">Com um estado escolhido, aparecem as fontes daquele estado e as federais.</p>}

      <div className="mt-5 space-y-3">
        {list.data?.data.map((n) => <NewsCard key={n.id} n={n} />)}
        {list.data && !list.data.data.length && <Empty title={sources?.length ? 'Nenhuma notícia com esses filtros.' : 'As fontes de notícias ainda estão sendo cadastradas.'} />}
      </div>
      {meta && meta.last_page > 1 && (
        <nav aria-label="Páginas" className="mt-5 flex items-center justify-between text-sm">
          <button disabled={page <= 1} onClick={() => { const p = new URLSearchParams(params); p.set('page', String(page - 1)); setParams(p) }} className="btn-ghost min-h-10 border border-neutral-300 px-3 disabled:opacity-40">Mais recentes</button>
          <span>Página {page} de {meta.last_page}</span>
          <button disabled={page >= meta.last_page} onClick={() => { const p = new URLSearchParams(params); p.set('page', String(page + 1)); setParams(p) }} className="btn-ghost min-h-10 border border-neutral-300 px-3 disabled:opacity-40">Mais antigas</button>
        </nav>
      )}

      {!!sources?.length && (
        <section className="mt-10 rounded-3xl bg-white p-4 text-sm ring-1 ring-black/5">
          <h2 className="font-black">De onde vêm as notícias</h2>
          <ul className="mt-2 space-y-1">{sources.map((s) => <li key={s.id}>{s.site_url ? <a href={s.site_url} target="_blank" rel="noopener noreferrer nofollow" className="font-semibold underline">{s.name}</a> : <span className="font-semibold">{s.name}</span>} <span className="text-neutral-500">· {[s.scope_label, s.municipality, s.uf].filter(Boolean).join(' · ')}</span></li>)}</ul>
          <p className="mt-2 text-xs text-neutral-500">Conteúdo e direitos de cada órgão (o portal gov.br, por exemplo, usa licença Creative Commons com atribuição). Confira prazos e regras sempre no edital oficial.</p>
        </section>
      )}
    </div>
  )
}

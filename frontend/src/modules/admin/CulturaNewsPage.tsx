import { useState, type FormEvent } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { CheckCircle2, ExternalLink, EyeOff, Eye, FlaskConical, Pencil, RefreshCw, Rss, Trash2, TriangleAlert } from 'lucide-react'
import { api } from '@/services/api'
import { ErrorState, Loading, PageHeader } from '@/components/States'

interface Source {
  id: number; name: string; feed_url: string; site_url: string | null; scope: string; scope_label: string; uf: string | null; municipality_id: number | null; municipality: string | null
  segment: string | null; segment_label: string | null; include_keywords: string[] | null; exclude_keywords: string[] | null; fetch_every_minutes: number; is_active: boolean
  status: 'new' | 'ok' | 'error' | 'paused'; last_error: string | null; consecutive_failures: number; items_count: number; last_fetched_at: string | null; last_success_at: string | null; next_fetch_at: string | null
}
interface Suggested { name: string; feed_url: string; site_url?: string; scope: string; exclude_keywords?: string[]; include_keywords?: string[] }
interface Meta { allowed_suffixes: string[]; scopes: Record<string, string>; suggested: Suggested[]; min_interval: number }
interface Preview { title: string | null; site_url: string | null; final_url: string; count: number; items: { title: string; summary: string | null; url: string | null; published_at: string | null; categories: string[]; kept: boolean }[] }
interface Item { id: number; title: string; summary: string | null; url: string; published_at: string; status: 'visible' | 'hidden'; hidden_reason: string | null; clicks: number; source: { id: number; name: string } }
interface Catalog { segments: Record<string, string>; ufs: { uf: string; name: string }[] }

const when = (iso: string | null) => (iso ? new Date(iso).toLocaleString('pt-BR', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit', timeZone: 'America/Sao_Paulo' }) : '—')
const empty = { id: 0, name: '', feed_url: '', site_url: '', scope: 'federal', uf: '', municipality_id: '', segment: '', include_keywords: '', exclude_keywords: '', fetch_every_minutes: '60', is_active: true }
const STATUS: Record<Source['status'], [string, string]> = { new: ['Aguardando leitura', 'bg-neutral-100 text-neutral-700'], ok: ['Lendo normalmente', 'bg-green-50 text-green-800'], error: ['Com erro', 'bg-amber-50 text-amber-900'], paused: ['Pausada (erros seguidos)', 'bg-red-50 text-red-800'] }

/** Painel: fontes RSS das Notícias da cultura (só sites oficiais), teste antes de salvar e moderação dos itens. */
export function CulturaNewsPage() {
  const qc = useQueryClient()
  const src = useQuery({ queryKey: ['cul-news-src'], queryFn: () => api<{ data: Source[]; meta: Meta }>('/admin/cultura/news/sources') })
  const cat = useQuery({ queryKey: ['cul-catalog'], queryFn: () => api<{ data: Catalog }>('/cultura/catalog'), staleTime: 30 * 60_000 }).data?.data
  const [f, setF] = useState(empty)
  const [preview, setPreview] = useState<Preview | null>(null)
  const [msg, setMsg] = useState('')
  const [itemFilter, setItemFilter] = useState({ source: '', status: '', q: '' })
  const items = useQuery({ queryKey: ['cul-news-items', itemFilter], queryFn: () => api<{ data: Item[]; meta: { total: number } }>(`/admin/cultura/news/items?${new URLSearchParams((Object.entries(itemFilter) as [string, string][]).filter(([, v]) => v))}`) })
  const refresh = () => { void qc.invalidateQueries({ queryKey: ['cul-news-src'] }); void qc.invalidateQueries({ queryKey: ['cul-news-items'] }) }
  const body = () => ({ name: f.name, feed_url: f.feed_url, site_url: f.site_url || null, scope: f.scope, uf: f.uf || null, municipality_id: f.municipality_id ? Number(f.municipality_id) : null,
    segment: f.segment || null, include_keywords: f.include_keywords, exclude_keywords: f.exclude_keywords, fetch_every_minutes: Number(f.fetch_every_minutes) || 60, is_active: f.is_active })
  const test = useMutation({ mutationFn: () => api<{ data: Preview }>('/admin/cultura/news/test', { method: 'POST', body: { feed_url: f.feed_url, include_keywords: f.include_keywords, exclude_keywords: f.exclude_keywords } }),
    onSuccess: (r) => { setPreview(r.data); if (!f.name && r.data.title) setF((s) => ({ ...s, name: r.data.title ?? '' })); if (!f.site_url && r.data.site_url) setF((s) => ({ ...s, site_url: r.data.site_url ?? '' })) } })
  const save = useMutation({
    mutationFn: () => (f.id ? api<{ data: Source }>(`/admin/cultura/news/sources/${f.id}`, { method: 'PUT', body: body() }) : api<{ data: Source; run?: { new: number; status: string } }>('/admin/cultura/news/sources', { method: 'POST', body: body() })),
    onSuccess: (r) => { const run = (r as { run?: { new: number; status: string } }).run; setMsg(run ? `Fonte salva. Primeira leitura: ${run.status}, ${run.new} notícia(s).` : 'Fonte salva.'); setF(empty); setPreview(null); refresh() },
  })
  const fetchNow = useMutation({ mutationFn: (id: number) => api<{ run: { new: number; status: string } }>(`/admin/cultura/news/sources/${id}/fetch`, { method: 'POST' }), onSuccess: (r) => { setMsg(`Leitura: ${r.run.status}, ${r.run.new} nova(s).`); refresh() } })
  const toggle = useMutation({ mutationFn: (s: Source) => api(`/admin/cultura/news/sources/${s.id}`, { method: 'PUT', body: { ...toForm(s), is_active: !s.is_active } }), onSuccess: refresh })
  const remove = useMutation({ mutationFn: (id: number) => api(`/admin/cultura/news/sources/${id}`, { method: 'DELETE' }), onSuccess: refresh })
  const hide = useMutation({ mutationFn: ({ id, hidden, reason }: { id: number; hidden: boolean; reason?: string }) => api(`/admin/cultura/news/items/${id}/hide`, { method: 'POST', body: { hidden, reason } }), onSuccess: refresh })
  const err = (test.error || save.error || fetchNow.error || toggle.error || remove.error || hide.error) as Error | null
  const meta = src.data?.meta
  const field = 'mt-1 w-full rounded-lg border border-neutral-300 bg-white px-2 py-2 text-sm dark:border-neutral-700 dark:bg-neutral-900'
  const box = 'rounded-xl bg-white p-4 ring-1 ring-black/5 dark:bg-neutral-900'

  return (
    <div className="space-y-6">
      <PageHeader title="Cultura: notícias (RSS)" subtitle="Cadastre feeds RSS ou Atom de sites oficiais. O sistema lê cada fonte no intervalo escolhido e mostra título, resumo curto e link para a matéria no site do órgão." />
      {err && <p role="alert" className="rounded bg-red-50 p-2 text-sm text-red-800">{err.message}</p>}
      {msg && <p role="status" className="flex items-center gap-1 rounded bg-green-50 p-2 text-sm text-green-800"><CheckCircle2 size={16} /> {msg}</p>}

      <form onSubmit={(e: FormEvent) => { e.preventDefault(); save.mutate() }} className={`${box} space-y-3`}>
        <h2 className="flex items-center gap-2 font-bold"><Rss size={18} /> {f.id ? 'Editar fonte' : 'Nova fonte'}</h2>
        {!f.id && !!meta?.suggested.length && (
          <div className="text-sm">
            <span className="font-semibold">Sugestões conferidas: </span>
            {meta.suggested.map((s) => <button type="button" key={s.feed_url} onClick={() => { setF({ ...empty, name: s.name, feed_url: s.feed_url, site_url: s.site_url ?? '', scope: s.scope, exclude_keywords: (s.exclude_keywords ?? []).join(', '), include_keywords: (s.include_keywords ?? []).join(', ') }); setPreview(null) }} className="mr-2 underline">{s.name}</button>)}
          </div>
        )}
        <div className="grid gap-3 md:grid-cols-2">
          <label className="text-sm font-semibold md:col-span-2">Endereço do feed (RSS ou Atom)
            <div className="flex gap-2"><input required type="url" value={f.feed_url} onChange={(e) => { setF({ ...f, feed_url: e.target.value }); setPreview(null) }} placeholder="https://www.gov.br/…/RSS" className={field} />
              <button type="button" onClick={() => test.mutate()} disabled={!f.feed_url || test.isPending} className="mt-1 inline-flex shrink-0 items-center gap-1 rounded-lg border border-neutral-300 px-3 text-sm font-semibold dark:border-neutral-700"><FlaskConical size={16} /> {test.isPending ? 'Testando…' : 'Testar'}</button></div>
            <span className="mt-1 block text-xs font-normal text-neutral-500">Aceitos: domínios {meta?.allowed_suffixes.map((s) => `.${s}`).join(', ')} (https). Em sites gov.br, o feed costuma ser o endereço da seção de notícias com <code>/RSS</code> no fim.</span>
          </label>
          <label className="text-sm font-semibold">Nome da fonte<input required minLength={3} maxLength={120} value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} placeholder="Ex.: Secretaria de Cultura do DF" className={field} /></label>
          <label className="text-sm font-semibold">Site (opcional)<input type="url" value={f.site_url} onChange={(e) => setF({ ...f, site_url: e.target.value })} className={field} /></label>
          <label className="text-sm font-semibold">Esfera<select value={f.scope} onChange={(e) => setF({ ...f, scope: e.target.value })} className={field}>{meta && Object.entries(meta.scopes).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></label>
          <label className="text-sm font-semibold">Estado{['estadual', 'municipal'].includes(f.scope) && ' *'}<select value={f.uf} required={['estadual', 'municipal'].includes(f.scope)} onChange={(e) => setF({ ...f, uf: e.target.value, municipality_id: '' })} className={field}><option value="">—</option>{cat?.ufs.map((u) => <option key={u.uf} value={u.uf}>{u.name}</option>)}</select></label>
          {f.scope === 'municipal' && f.uf && <MunicipalitySelect uf={f.uf} value={f.municipality_id} onChange={(v) => setF({ ...f, municipality_id: v })} cls={field} />}
          <label className="text-sm font-semibold">Segmento (se a fonte for de um só)<select value={f.segment} onChange={(e) => setF({ ...f, segment: e.target.value })} className={field}><option value="">Vários / geral</option>{cat && (Object.entries(cat.segments) as [string, string][]).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></label>
          <label className="text-sm font-semibold">Só notícias com estas palavras (opcional)<input value={f.include_keywords} onChange={(e) => { setF({ ...f, include_keywords: e.target.value }); setPreview(null) }} placeholder="cultur, edita, PNAB, Rouanet, artist" className={field} /></label>
          <label className="text-sm font-semibold">Descartar notícias com estas palavras<input value={f.exclude_keywords} onChange={(e) => { setF({ ...f, exclude_keywords: e.target.value }); setPreview(null) }} placeholder="futebol, campeonato" className={field} /></label>
          <label className="text-sm font-semibold">Ler a cada (minutos)<input type="number" min={meta?.min_interval ?? 30} max={1440} value={f.fetch_every_minutes} onChange={(e) => setF({ ...f, fetch_every_minutes: e.target.value })} className={field} /></label>
          <label className="flex items-center gap-2 self-end pb-2 text-sm"><input type="checkbox" checked={f.is_active} onChange={(e) => setF({ ...f, is_active: e.target.checked })} /> Ativa</label>
        </div>
        <p className="text-xs text-neutral-500">Palavras separadas por vírgula, sem diferença de acento ou maiúscula. A busca casa o começo da palavra: "edita" pega edital e editais; "cultur" pega cultura e cultural.</p>

        {preview && (
          <div className="rounded-lg border border-neutral-200 p-3 dark:border-neutral-700">
            <p className="text-sm font-semibold">Feed lido: {preview.title ?? 'sem título'} · {preview.count} item(ns) · {preview.items.filter((i) => i.kept).length} entrariam com os filtros</p>
            {preview.final_url !== f.feed_url && <p className="text-xs text-neutral-500">O site redirecionou para {preview.final_url}.</p>}
            <ul className="mt-2 max-h-72 space-y-1 overflow-auto text-sm">
              {preview.items.map((i, k) => <li key={k} className={i.kept ? '' : 'text-neutral-400 line-through'}>{i.title} <span className="text-xs text-neutral-500">{i.published_at ? when(i.published_at) : ''}</span></li>)}
            </ul>
          </div>
        )}
        <div className="flex gap-2">
          <button className="rounded-lg bg-neutral-900 px-4 py-2 text-sm font-bold text-white disabled:opacity-50 dark:bg-white dark:text-neutral-900" disabled={save.isPending}>{f.id ? 'Salvar' : 'Cadastrar e ler agora'}</button>
          {(f.id > 0 || f.feed_url) && <button type="button" onClick={() => { setF(empty); setPreview(null) }} className="px-3 text-sm underline">Cancelar</button>}
        </div>
      </form>

      <section className={box}>
        <h2 className="mb-2 font-bold">Fontes cadastradas</h2>
        {src.isLoading ? <Loading /> : src.isError ? <ErrorState error={src.error} /> : !src.data?.data.length ? <p className="text-sm text-neutral-500">Nenhuma fonte ainda. Use uma sugestão acima ou cole o endereço RSS de um site oficial.</p> : (
          <ul className="divide-y divide-neutral-100 dark:divide-neutral-800">
            {src.data.data.map((s) => (
              <li key={s.id} className="flex flex-wrap items-start gap-3 py-3 text-sm">
                <div className="min-w-0 flex-1">
                  <p className="font-semibold">{s.name} <span className={`ml-1 rounded-full px-2 py-0.5 text-xs ${STATUS[s.status][1]}`}>{s.is_active ? STATUS[s.status][0] : 'Desligada'}</span></p>
                  <p className="truncate text-xs text-neutral-500">{s.feed_url}</p>
                  <p className="text-xs text-neutral-500">{[s.scope_label, s.municipality, s.uf, s.segment_label].filter(Boolean).join(' · ')} · {s.items_count} notícia(s) · a cada {s.fetch_every_minutes} min · última leitura {when(s.last_fetched_at)}{s.is_active ? ` · próxima ${when(s.next_fetch_at)}` : ''}</p>
                  {s.last_error && <p className="mt-0.5 flex items-center gap-1 text-xs text-amber-800"><TriangleAlert size={13} /> {s.last_error} ({s.consecutive_failures} falha(s) seguida(s))</p>}
                </div>
                <div className="flex flex-wrap gap-2">
                  <button onClick={() => fetchNow.mutate(s.id)} disabled={fetchNow.isPending} className="inline-flex items-center gap-1 underline"><RefreshCw size={14} /> Ler agora</button>
                  <button onClick={() => { setF(toForm(s)); setPreview(null); window.scrollTo(0, 0) }} className="inline-flex items-center gap-1 underline"><Pencil size={14} /> Editar</button>
                  <button onClick={() => toggle.mutate(s)} className="underline">{s.is_active ? 'Desligar' : 'Ligar'}</button>
                  <button onClick={() => { if (confirm(`Apagar "${s.name}" e as ${s.items_count} notícia(s) dela?`)) remove.mutate(s.id) }} className="inline-flex items-center gap-1 text-red-700 underline"><Trash2 size={14} /> Apagar</button>
                </div>
              </li>
            ))}
          </ul>
        )}
      </section>

      <section className={box}>
        <div className="mb-2 flex flex-wrap items-end gap-2">
          <h2 className="mr-auto font-bold">Notícias recebidas {items.data && <span className="font-normal text-neutral-500">({items.data.meta.total})</span>}</h2>
          <input aria-label="Buscar título" value={itemFilter.q} onChange={(e) => setItemFilter({ ...itemFilter, q: e.target.value })} placeholder="Buscar título" className="rounded-lg border border-neutral-300 px-2 py-1.5 text-sm dark:border-neutral-700 dark:bg-neutral-900" />
          <select aria-label="Fonte" value={itemFilter.source} onChange={(e) => setItemFilter({ ...itemFilter, source: e.target.value })} className="rounded-lg border border-neutral-300 px-2 py-1.5 text-sm dark:border-neutral-700 dark:bg-neutral-900"><option value="">Todas as fontes</option>{src.data?.data.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</select>
          <select aria-label="Situação" value={itemFilter.status} onChange={(e) => setItemFilter({ ...itemFilter, status: e.target.value })} className="rounded-lg border border-neutral-300 px-2 py-1.5 text-sm dark:border-neutral-700 dark:bg-neutral-900"><option value="">Visíveis e ocultas</option><option value="visible">Visíveis</option><option value="hidden">Ocultas</option></select>
        </div>
        {items.isLoading ? <Loading /> : (
          <ul className="divide-y divide-neutral-100 text-sm dark:divide-neutral-800">
            {items.data?.data.map((i) => (
              <li key={i.id} className={`flex flex-wrap items-start gap-3 py-2 ${i.status === 'hidden' ? 'opacity-60' : ''}`}>
                <div className="min-w-0 flex-1">
                  <a href={i.url} target="_blank" rel="noopener noreferrer nofollow" className="font-semibold hover:underline">{i.title} <ExternalLink size={12} className="inline" /></a>
                  <p className="text-xs text-neutral-500">{i.source.name} · {when(i.published_at)} · {i.clicks} clique(s){i.status === 'hidden' && ` · oculta${i.hidden_reason ? `: ${i.hidden_reason}` : ''}`}</p>
                </div>
                {i.status === 'visible'
                  ? <button onClick={() => { const reason = prompt('Por que ocultar? (ex.: fora do tema da cultura)') ?? undefined; hide.mutate({ id: i.id, hidden: true, reason }) }} className="inline-flex items-center gap-1 underline"><EyeOff size={14} /> Ocultar</button>
                  : <button onClick={() => hide.mutate({ id: i.id, hidden: false })} className="inline-flex items-center gap-1 underline"><Eye size={14} /> Mostrar</button>}
              </li>
            ))}
            {items.data && !items.data.data.length && <li className="py-2 text-neutral-500">Nada por aqui.</li>}
          </ul>
        )}
      </section>
    </div>
  )
}

function toForm(s: Source) {
  return { id: s.id, name: s.name, feed_url: s.feed_url, site_url: s.site_url ?? '', scope: s.scope, uf: s.uf ?? '', municipality_id: s.municipality_id ? String(s.municipality_id) : '', segment: s.segment ?? '',
    include_keywords: (s.include_keywords ?? []).join(', '), exclude_keywords: (s.exclude_keywords ?? []).join(', '), fetch_every_minutes: String(s.fetch_every_minutes), is_active: s.is_active }
}

function MunicipalitySelect({ uf, value, onChange, cls }: { uf: string; value: string; onChange: (v: string) => void; cls: string }) {
  const q = useQuery({ queryKey: ['geo-cities', uf], queryFn: () => api<{ data: { id: number; name: string }[] }>(`/geo/states/${uf}/municipalities`), staleTime: 60 * 60_000 })
  return (
    <label className="text-sm font-semibold">Município *
      <select required value={value} onChange={(e) => onChange(e.target.value)} className={cls}><option value="">Escolha</option>{q.data?.data.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}</select>
    </label>
  )
}

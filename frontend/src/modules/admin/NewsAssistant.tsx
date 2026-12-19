import { useState, type FormEvent } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { CheckCheck, FileText, KeyRound, LogOut, Search, Sparkles, Type } from 'lucide-react'
import { api, ApiError } from '@/services/api'
import { Markdown } from '@/modules/news/Markdown'

interface Status { connected: boolean; mode: 'google_oauth' | 'api_key' | null; google_email: string | null; model: string; modes: string[]; google_available: boolean; used_today: number; daily_limit: number }
interface Source { title: string; uri: string }
interface Research { briefing: string; sources: Source[]; queries: string[]; search_widget: string | null; remaining_today: number }
export interface Draft { title: string; subtitle: string; body: string; tags: string[] }

type Tab = 'pesquisa' | 'rascunho' | 'titulos' | 'revisao' | 'checagem'
const btn = 'btn min-h-9 bg-mist px-3 text-xs dark:bg-neutral-700'

/**
 * Assistente Gemini da redação. Pesquisa com busca do Google (fontes citadas), rascunho, títulos,
 * revisão e checagem. Tudo o que ele produz é sugestão: o jornalista revisa antes de salvar.
 */
export function NewsAssistant({ articleId, title, body, category, seed, onDraft, onTitle, onSubtitle, onBody }: {
  articleId: number | null
  title: string
  body: string
  category: string | null
  seed?: { topic: string; tipId?: number } | null
  onDraft: (d: Draft) => void
  onTitle: (t: string) => void
  onSubtitle: (t: string) => void
  onBody: (b: string) => void
}) {
  const qc = useQueryClient()
  const status = useQuery({ queryKey: ['ai-status'], queryFn: () => api<{ data: Status }>('/admin/ai/status') })
  const [tab, setTab] = useState<Tab>('pesquisa')
  const [topic, setTopic] = useState(seed?.topic ?? title)
  const [research, setResearch] = useState<Research | null>(null)
  const [size, setSize] = useState<'curta' | 'media' | 'longa'>('media')
  const [key, setKey] = useState('')
  const refresh = () => qc.invalidateQueries({ queryKey: ['ai-status'] })
  const base = articleId ? { article_id: articleId } : {}

  const connect = useMutation({ mutationFn: () => api<{ data: { url: string } }>('/admin/ai/google/connect', { method: 'POST' }), onSuccess: (r) => { window.location.href = r.data.url } })
  const saveKey = useMutation({ mutationFn: () => api('/admin/ai/api-key', { method: 'PUT', body: { api_key: key } }), onSuccess: () => { setKey(''); refresh() } })
  const disconnect = useMutation({ mutationFn: () => api('/admin/ai/credentials', { method: 'DELETE' }), onSuccess: refresh })
  const doResearch = useMutation({
    mutationFn: () => api<{ data: Research }>('/admin/ai/research', { method: 'POST', body: { topic, context: body.length > 40 ? body : null, tip_id: seed?.tipId ?? null, ...base } }),
    onSuccess: (r) => { setResearch(r.data); refresh() },
  })
  const doDraft = useMutation({
    mutationFn: () => api<{ data: Draft }>('/admin/ai/draft', { method: 'POST', body: { topic, briefing: research?.briefing ?? null, sources: research?.sources ?? [], category, size, ...base } }),
    onSuccess: (r) => { refresh(); if (!body.trim() || window.confirm('Substituir título, linha fina, texto e tags pelo rascunho do Gemini?')) onDraft(r.data) },
  })
  const doTitles = useMutation({ mutationFn: () => api<{ data: { titles: string[]; subtitles: string[] } }>('/admin/ai/headlines', { method: 'POST', body: { title, body, ...base } }), onSuccess: refresh })
  const doReview = useMutation({ mutationFn: () => api<{ data: { revised_body: string; notes: string[] } }>('/admin/ai/review', { method: 'POST', body: { body, ...base } }), onSuccess: refresh })
  const doCheck = useMutation({ mutationFn: () => api<{ data: { report: string; sources: Source[]; search_widget: string | null } }>('/admin/ai/factcheck', { method: 'POST', body: { body, ...base } }), onSuccess: refresh })
  const anyErr = (connect.error ?? saveKey.error ?? doResearch.error ?? doDraft.error ?? doTitles.error ?? doReview.error ?? doCheck.error) as ApiError | null

  const s = status.data?.data
  if (status.isLoading) return null

  if (!s?.connected) {
    return (
      <section className="surface space-y-3 p-4 text-sm">
        <h2 className="flex items-center gap-2 font-bold"><Sparkles size={16} className="text-brand-strong" /> Assistente Gemini</h2>
        <p className="text-neutral-500">Pesquisa a pauta com fontes da web, sugere rascunho, títulos, revisão e checagem. Use a sua conta Google — a mesma do login no painel — ou a sua chave de API do Google AI Studio.</p>
        {s?.google_available && <button className="btn-primary w-full" disabled={connect.isPending} onClick={() => connect.mutate()}>Conectar com minha conta Google</button>}
        {s?.modes.includes('api_key') && (
          <form onSubmit={(e: FormEvent) => { e.preventDefault(); saveKey.mutate() }} className="space-y-2">
            <label className="label">Ou use sua chave de API (aistudio.google.com)
              <input className="field" type="password" autoComplete="off" placeholder="Cole aqui sua chave" value={key} onChange={(e) => setKey(e.target.value)} />
            </label>
            <button className={`${btn} w-full`} disabled={key.length < 20 || saveKey.isPending}><KeyRound size={14} /> Salvar e testar chave</button>
          </form>
        )}
        {anyErr && <p role="alert" className="text-alert">{anyErr.message}</p>}
      </section>
    )
  }

  const tabs: [Tab, string, typeof Search][] = [['pesquisa', 'Pesquisar', Search], ['rascunho', 'Rascunho', FileText], ['titulos', 'Títulos', Type], ['revisao', 'Revisar', Sparkles], ['checagem', 'Checar fatos', CheckCheck]]

  return (
    <section className="surface space-y-3 p-4 text-sm">
      <div className="flex items-center justify-between gap-2">
        <h2 className="flex items-center gap-2 font-bold"><Sparkles size={16} className="text-brand-strong" /> Assistente Gemini</h2>
        <button className="text-xs underline" onClick={() => { if (window.confirm('Desconectar o Gemini da sua conta?')) disconnect.mutate() }} aria-label="Desconectar Gemini"><LogOut size={14} /></button>
      </div>
      <p className="text-xs text-neutral-500">{s.mode === 'google_oauth' ? `Conta Google: ${s.google_email}` : 'Sua chave de API'} · {s.model} · {s.used_today}/{s.daily_limit} pedidos hoje</p>
      <nav className="flex flex-wrap gap-1" aria-label="Ações do assistente">
        {tabs.map(([t, label, Icon]) => <button key={t} onClick={() => setTab(t)} className={`chip min-h-8 gap-1 text-xs ${tab === t ? 'chip-active' : ''}`}><Icon size={12} /> {label}</button>)}
      </nav>

      {tab === 'pesquisa' && (
        <div className="space-y-2">
          <textarea className="field min-h-16 py-2" maxLength={300} placeholder="Sobre o que é a matéria? Ex.: mudança no horário da linha 0.130 em Ceilândia" value={topic} onChange={(e) => setTopic(e.target.value)} />
          <button className="btn-dark w-full" disabled={topic.trim().length < 5 || doResearch.isPending} onClick={() => doResearch.mutate()}>{doResearch.isPending ? 'Pesquisando na web…' : 'Pesquisar com fontes'}</button>
          {research && <ResearchResult r={research} />}
        </div>
      )}

      {tab === 'rascunho' && (
        <div className="space-y-2">
          <p className="text-xs text-neutral-500">{research ? `Usa a pesquisa feita (${research.sources.length} fontes).` : 'Dica: faça a pesquisa antes — sem ela o rascunho só usa o que você escreveu no tema.'}</p>
          <input className="field" maxLength={300} placeholder="Tema" value={topic} onChange={(e) => setTopic(e.target.value)} />
          <select className="field" value={size} onChange={(e) => setSize(e.target.value as typeof size)} aria-label="Tamanho">
            <option value="curta">Nota curta (250–350 palavras)</option><option value="media">Matéria (450–650)</option><option value="longa">Reportagem (800–1.100)</option>
          </select>
          <button className="btn-dark w-full" disabled={topic.trim().length < 5 || doDraft.isPending} onClick={() => doDraft.mutate()}>{doDraft.isPending ? 'Escrevendo…' : 'Gerar rascunho no editor'}</button>
          <p className="text-xs text-neutral-500">O rascunho marca com [VERIFICAR] o que precisa ser confirmado. Nada é publicado sem a sua revisão.</p>
        </div>
      )}

      {tab === 'titulos' && (
        <div className="space-y-2">
          <button className="btn-dark w-full" disabled={body.trim().length < 50 || doTitles.isPending} onClick={() => doTitles.mutate()}>{doTitles.isPending ? 'Pensando…' : 'Sugerir títulos e linhas finas'}</button>
          {doTitles.data && (
            <>
              <p className="font-semibold">Títulos</p>
              {doTitles.data.data.titles.map((t) => <button key={t} className="block w-full rounded-lg border border-black/10 p-2 text-left hover:bg-mist dark:border-white/10 dark:hover:bg-neutral-800" onClick={() => onTitle(t)}>{t}</button>)}
              <p className="font-semibold">Linhas finas</p>
              {doTitles.data.data.subtitles.map((t) => <button key={t} className="block w-full rounded-lg border border-black/10 p-2 text-left hover:bg-mist dark:border-white/10 dark:hover:bg-neutral-800" onClick={() => onSubtitle(t)}>{t}</button>)}
            </>
          )}
        </div>
      )}

      {tab === 'revisao' && (
        <div className="space-y-2">
          <button className="btn-dark w-full" disabled={body.trim().length < 50 || doReview.isPending} onClick={() => doReview.mutate()}>{doReview.isPending ? 'Revisando…' : 'Revisar ortografia e clareza'}</button>
          {doReview.data && (
            <>
              <ul className="ml-4 list-disc space-y-1">{doReview.data.data.notes.map((n, i) => <li key={i}>{n}</li>)}</ul>
              <button className="btn-primary w-full" onClick={() => { if (window.confirm('Substituir o texto pelo revisado?')) onBody(doReview.data!.data.revised_body) }}>Aplicar texto revisado</button>
            </>
          )}
        </div>
      )}

      {tab === 'checagem' && (
        <div className="space-y-2">
          <button className="btn-dark w-full" disabled={body.trim().length < 50 || doCheck.isPending} onClick={() => doCheck.mutate()}>{doCheck.isPending ? 'Checando na web…' : 'Checar fatos do texto'}</button>
          {doCheck.data && <ResearchResult r={{ briefing: doCheck.data.data.report, sources: doCheck.data.data.sources, queries: [], search_widget: doCheck.data.data.search_widget, remaining_today: 0 }} />}
        </div>
      )}

      {anyErr && <p role="alert" className="text-alert">{anyErr.message}</p>}
      <p className="text-[11px] text-neutral-500">A IA pode errar. Confira cada informação nas fontes antes de publicar. Matérias em que o assistente foi usado recebem a marcação "feita com auxílio de IA".</p>
    </section>
  )
}

function ResearchResult({ r }: { r: Research }) {
  return (
    <div className="space-y-3 rounded-xl border border-black/10 p-3 dark:border-white/10">
      <div className="max-h-96 overflow-y-auto text-sm [&_h2]:text-base"><Markdown source={r.briefing} /></div>
      {r.sources.length > 0 && (
        <div>
          <p className="font-semibold">Fontes encontradas</p>
          <ol className="ml-4 list-decimal space-y-0.5 text-xs">
            {r.sources.map((s, i) => <li key={i}><a href={s.uri} target="_blank" rel="noopener noreferrer nofollow" className="underline">{s.title}</a></li>)}
          </ol>
        </div>
      )}
      {/* Sugestões de pesquisa do Google: exibição exigida pelos termos da busca do Google; HTML do Google isolado, sem scripts */}
      {r.search_widget && <iframe title="Sugestões de pesquisa do Google" sandbox="allow-popups allow-popups-to-escape-sandbox" srcDoc={r.search_widget} className="h-16 w-full rounded border-0" />}
    </div>
  )
}

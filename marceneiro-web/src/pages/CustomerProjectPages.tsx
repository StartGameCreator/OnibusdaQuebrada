import { useEffect, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router'
import { useMutation, useQuery } from '@tanstack/react-query'
import { Search, Send, Wand2 } from 'lucide-react'
import { api } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { day } from '@/lib'
import { Box, Empty, ErrorNote, LoginHint, Page } from '@/components/Bits'
import { ProjectResult } from '@/components/ProjectResult'
import { REQ_LABEL } from '@/labels'
import { ProjectQuotes } from './PurchasePages'
import type { EngineResult, ProjectCard, ProjectView } from '@/types'

export function MyProjectsPage() {
  const token = useAuthStore((s) => s.token)
  const r = useQuery({ queryKey: ['mcq-my-projects'], queryFn: () => api<{ data: ProjectCard[] }>('/marceneiro/meus-projetos'), enabled: !!token })
  if (!token) return <Page title="Meus projetos"><LoginHint /></Page>
  return (
    <Page title="Meus projetos" lead="Projetos que as marcenarias prepararam para você.">
      {r.data && !r.data.data.length && <Empty title="Nenhum projeto ainda.">Depois do pedido de orçamento, a marcenaria monta o projeto e ele aparece aqui.</Empty>}
      <ul className="space-y-3">{r.data?.data.map((p) => (
        <li key={p.id}><Link to={`/meus-projetos/${p.id}`} className="surface block p-4 hover:-translate-y-0.5"><b>{p.title}</b><p className="text-sm muted">{p.workshop?.trade_name} · {p.status_label} · {day(p.updated_at)}</p>
          <p className="text-xs font-semibold">{p.is_preliminary ? 'Preliminar (ainda não conferido no local)' : 'Conferido tecnicamente'}</p></Link></li>
      ))}</ul>
    </Page>
  )
}

export function MyProjectPage() {
  const { id } = useParams()
  const token = useAuthStore((s) => s.token)
  const r = useQuery({ queryKey: ['mcq-my-project', id], queryFn: () => api<{ data: ProjectView }>(`/marceneiro/meus-projetos/${id}`), enabled: !!token })
  if (!token) return <Page title="Projeto"><LoginHint /></Page>
  const p = r.data?.data
  if (!p) return <Page title="Projeto"><ErrorNote error={r.error} />{r.isLoading && <p className="muted">Carregando…</p>}</Page>
  return (
    <Page title={p.title} lead={`${p.workshop?.trade_name ?? ''} · ${p.status_label}`} wide>
      <ProjectQuotes projectId={p.id} />
      {p.result ? <Box><ProjectResult result={p.result} /></Box> : <Empty title="A marcenaria ainda não gerou o desenho." />}
      {p.workshop && <Link to={`/profissionais/${p.workshop.slug}`} className="btn-ghost">Falar com {p.workshop.trade_name}</Link>}
    </Page>
  )
}

/** Assistente público: descreva o móvel; regras extraem requisitos (sem IA, sem custo) e mostram uma prévia quando há medidas. */
export function AssistantPage() {
  const navigate = useNavigate()
  const [text, setText] = useState(() => { try { return sessionStorage.getItem('mcq-assistente') ?? '' } catch { return '' } })
  useEffect(() => { document.title = 'Assistente de projeto | Marceneiros da Quebrada' }, [])
  const run = useMutation({ mutationFn: () => api<{ data: { requirements: { key: string; value: unknown; unit: string | null; evidence: string; notes: string | null }[]; questions: string[]; preview: EngineResult | null; note: string } }>('/marceneiro/assistente', { method: 'POST', body: { text } }) })
  const out = run.data?.data
  const keep = () => { try { sessionStorage.setItem('mcq-assistente', text) } catch { /* */ } }
  return (
    <Page title="Assistente de projeto" lead="Descreva o móvel com suas palavras. A gente organiza o pedido — sem inventar medidas: o que faltar vira pergunta." wide>
      <Box>
        <form onSubmit={(e) => { e.preventDefault(); keep(); run.mutate() }}>
          <label htmlFor="desc" className="label">O que você precisa?</label>
          <textarea id="desc" value={text} onChange={(e) => setText(e.target.value)} rows={5} minLength={10} maxLength={4000} required className="field py-3"
            placeholder="Ex.: Quero um guarda-roupa branco para o quarto, com largura de 1,80 m, altura 2,40 m e profundidade de 58 cm, 3 portas, cabideiro e maleiro." />
          <ErrorNote error={run.error} />
          <button className="btn-primary mt-3" disabled={run.isPending}><Wand2 size={18} /> Organizar meu pedido</button>
        </form>
      </Box>
      {out && <>
        <Box>
          <h2 className="text-lg font-black">O que entendemos</h2>
          {!out.requirements.length && <p className="muted">Não conseguimos tirar nada concreto do texto. Diga o tipo de móvel e as medidas com unidade (cm ou m).</p>}
          <ul className="mt-2 grid gap-1 sm:grid-cols-2">{out.requirements.map((r, i) => (
            <li key={i} className="text-sm"><b>{REQ_LABEL[r.key] ?? r.key}:</b> {typeof r.value === 'number' && r.unit === 'mm' ? `${r.value.toLocaleString('pt-BR')} mm` : String(r.value)} <span className="muted">(“{r.evidence}”)</span>{r.notes && <span className="block text-xs text-amber-700">{r.notes}</span>}</li>
          ))}</ul>
          {out.questions.length > 0 && <div className="mt-3 rounded-xl bg-sky-50 p-3 text-sm text-sky-900 dark:bg-sky-950 dark:text-sky-100"><b>Para completar:</b><ul className="ml-5 list-disc">{out.questions.map((q) => <li key={q}>{q}</li>)}</ul></div>}
        </Box>
        {out.preview && <Box><p className="mb-2 text-sm muted">{out.note}</p><ProjectResult result={out.preview} /></Box>}
        <div className="flex flex-wrap gap-2">
          <button onClick={() => { keep(); navigate('/busca') }} className="btn-primary"><Search size={18} /> Escolher marceneiro e pedir orçamento</button>
          <span className="self-center text-sm muted"><Send size={14} className="inline" /> Seu texto já vai preenchido no pedido de orçamento.</span>
        </div>
      </>}
    </Page>
  )
}

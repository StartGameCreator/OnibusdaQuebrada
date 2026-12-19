import { useEffect, useMemo, useState, type FormEvent, type ReactNode } from 'react'
import { Link, useNavigate, useParams } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { AlertTriangle, CheckCircle2, FileText, MessageSquare, Plus, Printer, Send, Trash2 } from 'lucide-react'
import { api } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { MemberGate } from '@/components/MemberGate'
import { Empty } from '@/components/Bits'
import { brl, parseMoney, useCatalog } from '@/lib'
import type { BudgetItem, Plan, Project, ProjectCard, ScheduleItem, TeamItem } from '@/types'

const LAWS: [string, string, string][] = [
  ['Política Nacional Aldir Blanc (PNAB)', 'Lei nº 14.399/2022 · repasses contínuos da União', 'Dinheiro federal que chega todo ano ao DF e aos municípios do Entorno e vira editais locais: prêmios, bolsas e apoio a projetos, com cotas e ações afirmativas. É a porta de entrada mais comum para quem está começando.'],
  ['Fundo de Apoio à Cultura do DF (FAC)', 'Secretaria de Cultura e Economia Criativa do DF', 'Principal fomento direto do DF, por editais públicos com áreas e faixas de valor. Para concorrer, o agente cultural precisa estar com o cadastro exigido pelo edital em dia (no FAC, o CEAC).'],
  ['Lei de Incentivo à Cultura do DF (LIC)', 'Incentivo fiscal previsto na Lei Orgânica da Cultura do DF (LC nº 934/2017)', 'O projeto é aprovado pela Secretaria e depois capta patrocínio de empresas que abatem parte do ICMS/ISS. Tem período de inscrição definido a cada ano.'],
  ['Lei Rouanet', 'Lei federal nº 8.313/1991 · Ministério da Cultura', 'Projeto aprovado pode captar patrocínio e doação de empresas e pessoas que abatem parte do Imposto de Renda. Exige planejamento, orçamento detalhado e prestação de contas rigorosa.'],
  ['Editais municipais e privados', 'Prefeituras do Entorno, institutos, fundações e empresas', 'Cada um tem regras, valores e prazos próprios. Muitos aceitam pessoa física e pedem portfólio simples.'],
]

/** /incentivo — guia das leis e editais + como funciona a assessoria. */
export function IncentivePage() {
  const plans = useQuery({ queryKey: ['plans'], queryFn: () => api<{ data: Plan[] }>('/cultura/plans') })
  useEffect(() => { document.title = 'Incentivo à cultura e assessoria de projetos | Cultura da Quebrada' }, [])
  return (
    <div className="pb-10">
      <section className="bg-ink text-paper">
        <div className="mx-auto max-w-5xl px-3 py-12 sm:px-4">
          <p className="text-xs font-extrabold uppercase tracking-[0.25em] text-brand">Incentivo à cultura</p>
          <h1 className="mt-2 max-w-3xl text-4xl font-black leading-tight tracking-tight sm:text-5xl">Edital também é pra quebrada. Bora montar seu projeto.</h1>
          <p className="mt-3 max-w-2xl text-lg text-neutral-300">Uma ferramenta para escrever, orçar e organizar seu projeto, e uma equipe de assessoria para acompanhar do diagnóstico à prestação de contas.</p>
          <div className="mt-5 flex flex-wrap gap-2"><Link to="/projetos/novo" className="btn-primary"><Plus size={18} /> Começar meu projeto</Link><Link to="/projetos" className="btn bg-white/10 text-paper hover:bg-white/20">Meus projetos</Link></div>
        </div>
      </section>
      <div className="mx-auto max-w-5xl space-y-10 px-3 pt-8 sm:px-4">
        <section>
          <h2 className="mb-3 text-2xl font-black">Os caminhos mais usados no DF e Entorno</h2>
          <div className="grid gap-3 md:grid-cols-2">{LAWS.map(([t, s, d]) => <article key={t} className="rounded-2xl bg-white p-5 ring-1 ring-black/5"><h3 className="font-black">{t}</h3><p className="text-xs font-bold uppercase tracking-wide text-neutral-500">{s}</p><p className="mt-2 text-sm leading-relaxed">{d}</p></article>)}</div>
          <p className="mt-3 flex items-start gap-2 rounded-xl bg-amber-50 p-3 text-sm text-amber-950"><AlertTriangle size={18} className="shrink-0" /> Valores, prazos, documentos e regras mudam a cada edital. O texto oficial do edital publicado (DODF, Diário Oficial da União ou site do órgão) é o que vale. A assessoria confere tudo no edital vigente antes de inscrever.</p>
        </section>
        <section>
          <h2 className="mb-3 text-2xl font-black">Como funciona</h2>
          <ol className="grid gap-3 md:grid-cols-4">{[['Monte o rascunho', 'Objetivo, justificativa, público, acessibilidade, contrapartida, orçamento, cronograma e equipe. A ferramenta mostra o que falta.'], ['Peça assessoria', 'Escolha um plano (ou peça orçamento). A equipe faz o diagnóstico e indica o edital que combina com você.'], ['Escrita e revisão', 'Ajustes no texto, no orçamento e nos documentos, com mensagens dentro do projeto.'], ['Inscrição e execução', 'Apoio na inscrição e, se aprovado, na execução e na prestação de contas.']].map(([t, d], i) => <li key={t} className="rounded-2xl bg-white p-4 ring-1 ring-black/5"><span className="grid size-9 place-items-center rounded-full bg-brand font-black">{i + 1}</span><b className="mt-2 block">{t}</b><span className="text-sm text-neutral-600">{d}</span></li>)}</ol>
        </section>
        <section>
          <h2 className="mb-3 text-2xl font-black">Planos de assessoria</h2>
          {plans.data?.data.length === 0 && <p className="rounded-2xl bg-white p-5 ring-1 ring-black/5">Os planos ainda estão sendo definidos. Você já pode montar o projeto e pedir um orçamento da assessoria.</p>}
          <div className="grid gap-3 md:grid-cols-3">{plans.data?.data.map((p) => <article key={p.id} className="flex flex-col rounded-2xl bg-white p-5 ring-1 ring-black/5"><h3 className="text-lg font-black">{p.name}</h3><p className="mt-1 flex-1 whitespace-pre-line text-sm">{p.description}</p><p className="mt-3 text-2xl font-black">{p.price_cents !== null ? brl(p.price_cents) : 'Sob consulta'}</p></article>)}</div>
          <p className="mt-3 text-xs text-neutral-500">A assessoria não garante aprovação: quem seleciona é a comissão de cada edital. Desconfie de quem promete "aprovação garantida" ou cobra para "liberar" recurso.</p>
        </section>
      </div>
    </div>
  )
}

export function ProjectsPage() {
  const token = useAuthStore((s) => s.token)
  const q = useQuery({ queryKey: ['projects'], queryFn: () => api<{ data: ProjectCard[] }>('/cultura/me/projects'), enabled: !!token })
  useEffect(() => { document.title = 'Meus projetos | Cultura da Quebrada' }, [])
  return (
    <MemberGate adult what="Montar projeto para edital">
      <div className="mx-auto max-w-4xl px-3 py-6 sm:px-4">
        <div className="mb-4 flex flex-wrap items-center gap-3"><h1 className="mr-auto text-3xl font-black">Meus projetos</h1><Link to="/incentivo" className="text-sm font-bold underline">Leis e editais</Link><Link to="/projetos/novo" className="btn-primary"><Plus size={18} /> Novo projeto</Link></div>
        {q.data?.data.length === 0 && <Empty title="Nenhum projeto ainda."><Link to="/projetos/novo" className="font-bold underline">Comece pelo rascunho</Link>: a ferramenta mostra o que falta.</Empty>}
        <ul className="space-y-3">{q.data?.data.map((p) => (
          <li key={p.id}><Link to={`/projetos/${p.id}`} className="block rounded-2xl bg-white p-4 ring-1 ring-black/5 hover:ring-ink">
            <p className="flex flex-wrap items-center gap-2"><span className="rounded bg-mist px-2 py-0.5 text-xs font-bold">{p.status_label}</span><b>{p.title}</b></p>
            <p className="text-sm text-neutral-600">{p.program_label}{p.call_name && ` · ${p.call_name}`} · {p.area_label} · orçamento {brl(p.total_cents)}{p.call_deadline && ` · prazo ${new Date(`${p.call_deadline}T12:00:00`).toLocaleDateString('pt-BR')}`}</p>
            {p.advisory && <p className="mt-1 text-xs font-bold">Assessoria: {p.advisory.status === 'requested' ? 'pedido enviado' : p.advisory.stage_label ?? p.advisory.status}{p.advisory.advisor && ` · com ${p.advisory.advisor}`}</p>}
          </Link></li>
        ))}</ul>
      </div>
    </MemberGate>
  )
}

const TABS = [['dados', 'Dados'], ['textos', 'Textos'], ['orcamento', 'Orçamento'], ['cronograma', 'Cronograma'], ['equipe', 'Equipe'], ['documentos', 'Documentos'], ['assessoria', 'Assessoria']] as const
const ADV: Record<string, string> = { requested: 'Pedido enviado', accepted: 'Aceito pela equipe', in_progress: 'Em andamento', done: 'Concluído', cancelled: 'Cancelado' }

function Field({ label, hint, children }: { label: string; hint?: string; children: ReactNode }) {
  return <label className="block text-sm font-semibold">{label}{hint && <span className="block text-xs font-normal text-neutral-500">{hint}</span>}{children}</label>
}

/** /projetos/novo e /projetos/:id */
export function ProjectEditorPage() {
  const { id } = useParams()
  const pid = id ? Number(id) : null
  const c = useCatalog()
  const qc = useQueryClient()
  const navigate = useNavigate()
  const [tab, setTab] = useState<(typeof TABS)[number][0]>('dados')
  const q = useQuery({ queryKey: ['project', pid], queryFn: () => api<{ data: Project }>(`/cultura/me/projects/${pid}`), enabled: !!pid })
  const plans = useQuery({ queryKey: ['plans'], queryFn: () => api<{ data: Plan[] }>('/cultura/plans') })
  const p = q.data?.data
  const blank = { title: '', program: 'pnab', call_name: '', call_deadline: '', area: 'musica', summary: '', objectives: '', justification: '', target_audience: '', accessibility: '', democratization: '', communication: '', start_month: '', duration_months: '', status: 'draft' }
  const [f, setF] = useState(blank)
  const [budget, setBudget] = useState<(BudgetItem & { price: string })[]>([])
  const [schedule, setSchedule] = useState<ScheduleItem[]>([])
  const [team, setTeam] = useState<TeamItem[]>([])
  const [checklist, setChecklist] = useState<string[]>([])
  const [note, setNote] = useState('')
  const [adv, setAdv] = useState({ plan_id: '', message: '', accept: false })
  useEffect(() => {
    if (!p) return
    setF({ title: p.title, program: p.program, call_name: p.call_name ?? '', call_deadline: p.call_deadline ?? '', area: p.area, summary: p.summary ?? '', objectives: p.objectives ?? '', justification: p.justification ?? '', target_audience: p.target_audience ?? '', accessibility: p.accessibility ?? '', democratization: p.democratization ?? '', communication: p.communication ?? '', start_month: p.start_month ?? '', duration_months: p.duration_months ? String(p.duration_months) : '', status: p.status })
    setBudget(p.budget.map((b) => ({ ...b, price: (b.unit_cents / 100).toLocaleString('pt-BR') }))); setSchedule(p.schedule); setTeam(p.team); setChecklist(p.checklist)
  }, [p?.id, p?.updated_at]) // eslint-disable-line react-hooks/exhaustive-deps
  const total = useMemo(() => budget.reduce((s, b) => s + Math.round((Number(b.qty) || 0) * (parseMoney(b.price) ?? 0)), 0), [budget])
  const body = () => ({ ...f, call_name: f.call_name || null, call_deadline: f.call_deadline || null, start_month: f.start_month ? `${f.start_month}-01` : null, duration_months: f.duration_months ? Number(f.duration_months) : null,
    status: ['advising'].includes(f.status) ? undefined : f.status,
    budget: budget.map(({ price, ...b }) => ({ ...b, qty: Number(b.qty) || 0, unit_cents: parseMoney(price) ?? 0 })), schedule, team, checklist })
  const save = useMutation({ mutationFn: () => (pid ? api<{ data: Project }>(`/cultura/me/projects/${pid}`, { method: 'PATCH', body: body() }) : api<{ data: Project }>('/cultura/me/projects', { method: 'POST', body: body() })),
    onSuccess: (r) => { void qc.invalidateQueries({ queryKey: ['projects'] }); if (!pid) navigate(`/projetos/${r.data.id}`, { replace: true }); else qc.setQueryData(['project', pid], r) } })
  const sendNote = useMutation({ mutationFn: () => api(`/cultura/me/projects/${pid}/notes`, { method: 'POST', body: { body: note } }), onSuccess: () => { setNote(''); void qc.invalidateQueries({ queryKey: ['project', pid] }) } })
  const ask = useMutation({ mutationFn: () => api(`/cultura/me/projects/${pid}/advisory`, { method: 'POST', body: { plan_id: adv.plan_id ? Number(adv.plan_id) : null, message: adv.message || null, accept_terms: adv.accept } }), onSuccess: () => void qc.invalidateQueries({ queryKey: ['project', pid] }) })
  const del = useMutation({ mutationFn: () => api(`/cultura/me/projects/${pid}`, { method: 'DELETE' }), onSuccess: () => navigate('/projetos') })
  useEffect(() => { document.title = `${p?.title ?? 'Novo projeto'} | Cultura da Quebrada` }, [p?.title])
  const box = 'space-y-4 rounded-3xl bg-white p-5 ring-1 ring-black/5'
  const ta = (k: keyof typeof f, label: string, hint: string, rows = 5, max = 5000) => <Field label={label} hint={hint}><textarea rows={rows} maxLength={max} value={f[k]} onChange={(e) => setF({ ...f, [k]: e.target.value })} className="field mt-1 min-h-28 py-2" /><span className="block text-right text-xs font-normal text-neutral-400">{f[k].length}/{max}</span></Field>
  const months = Math.max(1, Number(f.duration_months) || 12)

  return (
    <MemberGate adult what="Montar projeto para edital">
      <div className="mx-auto max-w-5xl px-3 py-6 sm:px-4 print:max-w-none print:p-0">
        <div className="mb-3 flex flex-wrap items-center gap-3 print:hidden"><Link to="/projetos" className="text-sm underline">Meus projetos</Link><h1 className="mr-auto text-3xl font-black">{p?.title || 'Novo projeto'}</h1>
          {p && <button onClick={() => window.print()} className="btn-ghost min-h-10 border border-neutral-300 bg-white px-3 text-sm"><Printer size={16} /> Imprimir / PDF</button>}</div>
        {p && p.missing.length > 0 && <p className="mb-4 rounded-xl bg-amber-50 p-3 text-sm text-amber-950 print:hidden"><b>Falta completar:</b> {p.missing.join(', ')}.</p>}
        {p && p.missing.length === 0 && <p className="mb-4 flex items-center gap-2 rounded-xl bg-[#0aac23]/10 p-3 text-sm print:hidden"><CheckCircle2 size={16} /> Todas as partes principais estão preenchidas. Confira com o edital antes de inscrever.</p>}
        <nav className="mb-4 flex flex-wrap gap-1.5 print:hidden" aria-label="Partes do projeto">{TABS.map(([k, v]) => <button key={k} onClick={() => setTab(k)} aria-pressed={tab === k} disabled={!pid && k !== 'dados'} className={`chip ${tab === k ? 'chip-active' : ''} disabled:opacity-40`}>{v}{k === 'assessoria' && p?.notes.length ? ` (${p.notes.length})` : ''}</button>)}</nav>

        <form onSubmit={(e: FormEvent) => { e.preventDefault(); save.mutate() }} className="space-y-4">
          {tab === 'dados' && <section className={box}>
            <Field label="Nome do projeto"><input required minLength={5} maxLength={150} value={f.title} onChange={(e) => setF({ ...f, title: e.target.value })} placeholder="Ex.: Circulação do rap do Sol Nascente nas escolas" className="field mt-1" /></Field>
            <div className="grid gap-3 sm:grid-cols-2">
              <Field label="Lei ou programa"><select value={f.program} onChange={(e) => setF({ ...f, program: e.target.value })} className="field mt-1">{c && Object.entries(c.programs).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></Field>
              <Field label="Área"><select value={f.area} onChange={(e) => setF({ ...f, area: e.target.value })} className="field mt-1">{c && Object.entries(c.areas).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></Field>
              <Field label="Edital (nome ou número)" hint="Se ainda não sabe, deixe em branco: a assessoria ajuda a escolher."><input maxLength={150} value={f.call_name} onChange={(e) => setF({ ...f, call_name: e.target.value })} className="field mt-1" /></Field>
              <Field label="Prazo de inscrição"><input type="date" value={f.call_deadline} onChange={(e) => setF({ ...f, call_deadline: e.target.value })} className="field mt-1" /></Field>
              <Field label="Início previsto"><input type="month" value={f.start_month} onChange={(e) => setF({ ...f, start_month: e.target.value })} className="field mt-1" /></Field>
              <Field label="Duração (meses)"><input inputMode="numeric" value={f.duration_months} onChange={(e) => setF({ ...f, duration_months: e.target.value.replace(/\D/g, '').slice(0, 2) })} className="field mt-1" /></Field>
            </div>
            {p && <Field label="Situação"><select value={f.status} onChange={(e) => setF({ ...f, status: e.target.value })} disabled={f.status === 'advising'} className="field mt-1">{c && Object.entries(c.project_statuses).filter(([k]) => k !== 'advising' || f.status === 'advising').map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></Field>}
          </section>}

          {tab === 'textos' && <section className={box}>
            {ta('summary', 'Resumo', 'Em poucas linhas: o que é, onde, para quem e quando.', 4, 3000)}
            {ta('objectives', 'Objetivos', 'Objetivo geral e específicos. Use verbos de ação e metas que dá pra medir (quantas apresentações, oficinas, pessoas).')}
            {ta('justification', 'Justificativa', 'Por que esse projeto importa para a sua comunidade e para a cultura. Conte sua trajetória.', 7, 8000)}
            {ta('target_audience', 'Público', 'Quem participa e quantas pessoas você espera alcançar.', 3, 3000)}
            {ta('accessibility', 'Acessibilidade', 'Libras, audiodescrição, legendas, espaço acessível, transporte, preço popular… A maioria dos editais exige.')}
            {ta('democratization', 'Democratização do acesso e contrapartida', 'Como o projeto chega a quem tem menos acesso: gratuidade, escolas, quebradas, oficinas.')}
            {ta('communication', 'Divulgação', 'Onde e como vai divulgar (redes, rádio comunitária, cartazes, a própria Cultura da Quebrada).', 3)}
          </section>}

          {tab === 'orcamento' && <section className={box}>
            <p className="text-sm text-neutral-600">Coloque cada item com quantidade e valor. Use orçamentos reais e confira no edital os limites (por exemplo, teto para custos administrativos e divulgação).</p>
            <div className="space-y-2">{budget.map((b, i) => (
              <div key={i} className="grid grid-cols-2 gap-2 rounded-xl bg-mist p-2 sm:grid-cols-[150px_1fr_90px_70px_120px_auto]">
                <select value={b.category} onChange={(e) => setBudget(budget.map((x, k) => (k === i ? { ...x, category: e.target.value } : x)))} className="field min-h-10" aria-label="Categoria">{c && Object.entries(c.budget_categories).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select>
                <input value={b.description} maxLength={200} onChange={(e) => setBudget(budget.map((x, k) => (k === i ? { ...x, description: e.target.value } : x)))} placeholder="Item (ex.: cachê do músico)" aria-label="Item" className="field min-h-10" />
                <input value={b.unit} maxLength={30} onChange={(e) => setBudget(budget.map((x, k) => (k === i ? { ...x, unit: e.target.value } : x)))} placeholder="Unidade" aria-label="Unidade" className="field min-h-10" />
                <input inputMode="decimal" value={String(b.qty)} onChange={(e) => setBudget(budget.map((x, k) => (k === i ? { ...x, qty: Number(e.target.value.replace(',', '.')) || 0 } : x)))} aria-label="Quantidade" className="field min-h-10" />
                <input inputMode="decimal" value={b.price} onChange={(e) => setBudget(budget.map((x, k) => (k === i ? { ...x, price: e.target.value } : x)))} placeholder="R$ unitário" aria-label="Valor unitário" className="field min-h-10" />
                <span className="flex items-center justify-end gap-2 text-sm font-bold">{brl(Math.round((Number(b.qty) || 0) * (parseMoney(b.price) ?? 0)))}<button type="button" onClick={() => setBudget(budget.filter((_, k) => k !== i))} aria-label="Tirar item" className="p-1 text-red-700"><Trash2 size={16} /></button></span>
              </div>
            ))}</div>
            <button type="button" onClick={() => setBudget([...budget, { category: 'production', description: '', unit: 'unidade', qty: 1, unit_cents: 0, price: '' }])} className="btn-ghost min-h-10 border border-neutral-300 px-3 text-sm"><Plus size={16} /> Adicionar item</button>
            <div className="rounded-xl bg-ink p-4 text-paper"><p className="text-sm text-neutral-300">Total do projeto</p><p className="text-3xl font-black text-brand">{brl(total)}</p>
              {p && p.totals.length > 0 && <ul className="mt-2 grid gap-1 text-sm sm:grid-cols-2">{p.totals.map((t) => <li key={t.key}>{t.label}: <b>{brl(t.cents)}</b> ({p.total_cents ? Math.round((t.cents / p.total_cents) * 100) : 0}%)</li>)}</ul>}</div>
          </section>}

          {tab === 'cronograma' && <section className={box}>
            <p className="text-sm text-neutral-600">Etapas por mês do projeto (1 = primeiro mês). Duração: {months} mês(es).</p>
            {schedule.map((s, i) => (
              <div key={i} className="grid gap-2 rounded-xl bg-mist p-2 sm:grid-cols-[1fr_80px_80px_auto]">
                <input value={s.stage} maxLength={120} onChange={(e) => setSchedule(schedule.map((x, k) => (k === i ? { ...x, stage: e.target.value } : x)))} placeholder="Etapa (ex.: pré-produção)" aria-label="Etapa" className="field min-h-10" />
                <input inputMode="numeric" value={s.from} onChange={(e) => setSchedule(schedule.map((x, k) => (k === i ? { ...x, from: Number(e.target.value) || 1 } : x)))} aria-label="Do mês" className="field min-h-10" />
                <input inputMode="numeric" value={s.to} onChange={(e) => setSchedule(schedule.map((x, k) => (k === i ? { ...x, to: Number(e.target.value) || 1 } : x)))} aria-label="Até o mês" className="field min-h-10" />
                <button type="button" onClick={() => setSchedule(schedule.filter((_, k) => k !== i))} aria-label="Tirar etapa" className="p-1 text-red-700"><Trash2 size={16} /></button>
                <input value={s.activities} maxLength={1000} onChange={(e) => setSchedule(schedule.map((x, k) => (k === i ? { ...x, activities: e.target.value } : x)))} placeholder="Atividades" aria-label="Atividades" className="field min-h-10 sm:col-span-4" />
              </div>
            ))}
            <button type="button" onClick={() => setSchedule([...schedule, { stage: '', from: 1, to: 1, activities: '' }])} className="btn-ghost min-h-10 border border-neutral-300 px-3 text-sm"><Plus size={16} /> Adicionar etapa</button>
            {schedule.length > 0 && <div className="overflow-x-auto"><table className="w-full text-xs"><thead><tr><th className="text-left">Etapa</th>{Array.from({ length: months }, (_, m) => <th key={m} className="w-6">{m + 1}</th>)}</tr></thead>
              <tbody>{schedule.map((s, i) => <tr key={i}><td className="pr-2">{s.stage}</td>{Array.from({ length: months }, (_, m) => <td key={m} className={`h-5 border border-white ${m + 1 >= s.from && m + 1 <= s.to ? 'bg-brand' : 'bg-mist'}`} />)}</tr>)}</tbody></table></div>}
          </section>}

          {tab === 'equipe' && <section className={box}>
            {team.map((t, i) => (
              <div key={i} className="grid gap-2 rounded-xl bg-mist p-2 sm:grid-cols-[1fr_1fr_auto]">
                <input value={t.name} maxLength={80} onChange={(e) => setTeam(team.map((x, k) => (k === i ? { ...x, name: e.target.value } : x)))} placeholder="Nome" aria-label="Nome" className="field min-h-10" />
                <input value={t.role} maxLength={80} onChange={(e) => setTeam(team.map((x, k) => (k === i ? { ...x, role: e.target.value } : x)))} placeholder="Função no projeto" aria-label="Função" className="field min-h-10" />
                <button type="button" onClick={() => setTeam(team.filter((_, k) => k !== i))} aria-label="Tirar" className="p-1 text-red-700"><Trash2 size={16} /></button>
                <textarea value={t.bio} maxLength={600} rows={2} onChange={(e) => setTeam(team.map((x, k) => (k === i ? { ...x, bio: e.target.value } : x)))} placeholder="Mini currículo" aria-label="Mini currículo" className="field min-h-14 py-2 sm:col-span-3" />
              </div>
            ))}
            <button type="button" onClick={() => setTeam([...team, { name: '', role: '', bio: '' }])} className="btn-ghost min-h-10 border border-neutral-300 px-3 text-sm"><Plus size={16} /> Adicionar pessoa</button>
          </section>}

          {tab === 'documentos' && <section className={box}>
            <p className="text-sm text-neutral-600">Marque o que você já tem. É uma lista de apoio: o que vale é o que o edital pede.</p>
            <ul className="space-y-2">{c && Object.entries(c.checklist).map(([k, v]) => <li key={k}><label className="flex items-start gap-2 text-sm"><input type="checkbox" className="mt-0.5 size-4 accent-ink" checked={checklist.includes(k)} onChange={() => setChecklist(checklist.includes(k) ? checklist.filter((x) => x !== k) : [...checklist, k])} />{v}</label></li>)}</ul>
          </section>}

          {tab !== 'assessoria' && <div className="flex flex-wrap items-center gap-3 print:hidden">
            <button className="btn-dark" disabled={save.isPending}>{pid ? 'Salvar' : 'Criar projeto'}</button>
            {save.isSuccess && <span className="text-sm font-semibold text-[#0a7d1b]">Salvo.</span>}
            {save.error && <p role="alert" className="w-full rounded bg-red-50 p-2 text-sm text-red-800">{(save.error as Error).message}</p>}
            {p && ['draft', 'archived'].includes(p.status) && <button type="button" onClick={() => { if (confirm('Apagar este projeto?')) del.mutate() }} className="ml-auto text-sm text-red-700 underline">Apagar projeto</button>}
          </div>}
        </form>

        {tab === 'assessoria' && p && <section className="space-y-4">
          {!p.advisory || ['done', 'cancelled'].includes(p.advisory.status) ? (
            <form onSubmit={(e: FormEvent) => { e.preventDefault(); ask.mutate() }} className={box}>
              <h2 className="text-lg font-black">Pedir assessoria</h2>
              <Field label="Plano"><select value={adv.plan_id} onChange={(e) => setAdv({ ...adv, plan_id: e.target.value })} className="field mt-1"><option value="">Quero um orçamento da equipe</option>{plans.data?.data.map((pl) => <option key={pl.id} value={pl.id}>{pl.name} · {pl.price_cents !== null ? brl(pl.price_cents) : 'sob consulta'}</option>)}</select></Field>
              <Field label="Conte o que você precisa"><textarea rows={3} maxLength={2000} value={adv.message} onChange={(e) => setAdv({ ...adv, message: e.target.value })} placeholder="Ex.: Nunca inscrevi projeto, quero ajuda para escolher o edital e montar o orçamento." className="field mt-1 min-h-20 py-2" /></Field>
              <label className="flex items-start gap-2 text-sm"><input type="checkbox" required checked={adv.accept} onChange={(e) => setAdv({ ...adv, accept: e.target.checked })} className="mt-0.5 size-4 accent-ink" /> Entendo que a assessoria não garante aprovação, que a equipe vai ler meu projeto e que o valor do serviço é combinado antes de começar.</label>
              {ask.error && <p role="alert" className="rounded bg-red-50 p-2 text-sm text-red-800">{(ask.error as Error).message}</p>}
              <button className="btn-primary" disabled={ask.isPending}><Send size={16} /> Enviar pedido</button>
            </form>
          ) : (
            <div className={box}>
              <h2 className="text-lg font-black">Assessoria</h2>
              <p><b>{ADV[p.advisory.status] ?? p.advisory.status}</b>{p.advisory.stage_label && ` · etapa: ${p.advisory.stage_label}`}{p.advisory.advisor && ` · com ${p.advisory.advisor}`}</p>
              {p.advisory.plan && <p className="text-sm">Plano: {p.advisory.plan.name}{p.advisory.plan.price_cents !== null && ` · ${brl(p.advisory.plan.price_cents)}`}</p>}
              {p.advisory.quote_cents !== null && <p className="text-sm">Orçamento da equipe para este projeto: <b>{brl(p.advisory.quote_cents)}</b></p>}
              {c && <ol className="flex flex-wrap gap-1 text-xs">{Object.entries(c.advisory_stages).map(([k, v]) => <li key={k} className={`rounded-full px-2 py-1 ${k === p.advisory!.stage ? 'bg-ink font-bold text-brand' : 'bg-mist'}`}>{v}</li>)}</ol>}
            </div>
          )}
          <div className={box}>
            <h2 className="flex items-center gap-2 text-lg font-black"><MessageSquare size={18} /> Conversa com a equipe</h2>
            {p.notes.length === 0 && <p className="text-sm text-neutral-600">Nenhuma mensagem ainda.</p>}
            <ol className="space-y-2">{p.notes.map((n) => <li key={n.id} className={`rounded-xl p-3 text-sm ${n.from_team ? 'bg-brand/30' : 'bg-mist'}`}><p className="text-xs font-bold">{n.from_team ? `Equipe · ${n.author ?? ''}` : 'Você'} · {new Date(n.created_at).toLocaleString('pt-BR')}</p><p className="whitespace-pre-line">{n.body}</p></li>)}</ol>
            <form onSubmit={(e: FormEvent) => { e.preventDefault(); sendNote.mutate() }} className="flex gap-2"><textarea rows={2} maxLength={5000} value={note} onChange={(e) => setNote(e.target.value)} placeholder="Escreva para a equipe" aria-label="Mensagem para a equipe" className="field min-h-14 py-2" /><button className="btn-dark self-end" disabled={!note.trim() || sendNote.isPending} aria-label="Enviar"><Send size={16} /></button></form>
          </div>
        </section>}

        {p && <section className="mt-10 hidden space-y-4 text-sm print:block">
          <h1 className="text-2xl font-black"><FileText className="inline" /> {p.title}</h1>
          <p>{p.program_label}{p.call_name && ` · ${p.call_name}`} · {p.area_label} · Total {brl(p.total_cents)}</p>
          {(['summary', 'objectives', 'justification', 'target_audience', 'accessibility', 'democratization', 'communication'] as const).map((k) => p[k] && <div key={k}><h2 className="font-black">{{ summary: 'Resumo', objectives: 'Objetivos', justification: 'Justificativa', target_audience: 'Público', accessibility: 'Acessibilidade', democratization: 'Democratização do acesso', communication: 'Divulgação' }[k]}</h2><p className="whitespace-pre-line">{p[k]}</p></div>)}
          <h2 className="font-black">Orçamento</h2><table className="w-full"><tbody>{p.budget.map((b, i) => <tr key={i}><td>{c?.budget_categories[b.category]}</td><td>{b.description}</td><td>{b.qty} {b.unit}</td><td className="text-right">{brl(Math.round(b.qty * b.unit_cents))}</td></tr>)}</tbody></table>
          <h2 className="font-black">Equipe</h2><ul>{p.team.map((t, i) => <li key={i}><b>{t.name}</b> · {t.role}{t.bio && ` — ${t.bio}`}</li>)}</ul>
        </section>}
      </div>
    </MemberGate>
  )
}

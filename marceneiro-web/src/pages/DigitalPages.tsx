import { lazy, Suspense, useState } from 'react'
import { Link, useNavigate, useParams, useSearchParams } from 'react-router'
import { useMutation, useQuery } from '@tanstack/react-query'
import { Download, FileText, Printer, Search, ShieldCheck } from 'lucide-react'
import { api } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { brl } from '@/lib'
import { Box, Empty, ErrorNote, LoginHint, Page } from '@/components/Bits'
import { SheetSvg } from '@/components/SheetSvg'
import { AdBanner } from '@/components/Ads'
import type { DigitalContent, DigitalProductV, EngineResult, OrderV } from '@/types'

const Viewer3D = lazy(() => import('@/components/Viewer3D'))

const LICENSE: Record<string, string> = { pessoal: 'Uso pessoal (fabricar para você)', comercial: 'Uso comercial (fabricar para vender)' }
const kb = (b: number) => (b > 1_048_576 ? `${(b / 1_048_576).toLocaleString('pt-BR', { maximumFractionDigits: 1 })} MB` : `${Math.max(1, Math.round(b / 1024))} KB`)

/** Prévia 3D: só a geometria (o resto do pacote é liberado depois do pagamento). */
function Preview({ p }: { p: NonNullable<DigitalProductV['preview']> }) {
  if (!p.overall || !p.components.length) return null
  const result = { overall: p.overall, components: p.components } as unknown as EngineResult
  return <Suspense fallback={<p className="muted">Carregando 3D…</p>}><Viewer3D result={result} height={360} /></Suspense>
}

export function DigitalStorePage() {
  const [sp, setSp] = useSearchParams()
  const q = sp.get('q') ?? ''
  const [text, setText] = useState(q)
  const r = useQuery({ queryKey: ['mcq-digital-store', q], queryFn: () => api<{ data: DigitalProductV[]; meta: { total: number } }>(`/marceneiro/projetos-digitais${q ? `?q=${encodeURIComponent(q)}` : ''}`) })
  return (
    <Page title="Projetos prontos" lead="Projetos validados por marceneiros, com plano de corte, lista de materiais e manual de montagem. Você compra, baixa e fabrica.">
      <form onSubmit={(e) => { e.preventDefault(); setSp(text ? { q: text } : {}) }} className="flex gap-2">
        <label className="sr-only" htmlFor="dq">Buscar</label>
        <input id="dq" value={text} onChange={(e) => setText(e.target.value)} placeholder="Guarda-roupa, balcão, estante…" className="field" />
        <button className="btn-primary px-4" aria-label="Buscar"><Search size={18} /></button>
      </form>
      <AdBanner />
      <ErrorNote error={r.error} />
      {r.data && !r.data.data.length && <Empty title="Nenhum projeto encontrado." />}
      <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">{r.data?.data.map((d) => (
        <li key={d.id}><Link to={`/projetos-prontos/${d.slug}`} className="surface block h-full overflow-hidden hover:ring-2 hover:ring-brand">
          {d.cover ? <img src={d.cover} alt="" className="aspect-video w-full object-cover" loading="lazy" /> : <div className="grid aspect-video place-items-center bg-wood-pale text-wood dark:bg-wood/20"><FileText size={40} /></div>}
          <div className="p-4"><p className="font-black">{d.title}</p><p className="text-sm muted">{d.workshop?.trade_name}</p>
            <p className="mt-2 flex items-center justify-between"><b className="text-lg">{brl(d.price_cents)}</b><span className="text-xs muted">{d.includes.length} itens no pacote</span></p></div>
        </Link></li>))}
      </ul>
    </Page>
  )
}

export function DigitalProductPage() {
  const { slug } = useParams()
  const nav = useNavigate()
  const token = useAuthStore((s) => s.token)
  const r = useQuery({ queryKey: ['mcq-digital', slug], queryFn: () => api<{ data: DigitalProductV }>(`/marceneiro/projetos-digitais/${slug}`) })
  const buy = useMutation({ mutationFn: () => api<{ data: OrderV }>(`/marceneiro/projetos-digitais/${slug}/comprar`, { method: 'POST' }), onSuccess: (x) => nav(`/minhas-compras/${x.data.id}`) })
  const d = r.data?.data
  if (!d) return <Page title="Projeto"><ErrorNote error={r.error} />{r.isLoading && <p className="muted">Carregando…</p>}</Page>
  const o = d.summary?.overall
  return (
    <Page title={d.title} lead={`por ${d.workshop?.trade_name ?? ''}`}>
      <div className="grid gap-5 lg:grid-cols-[1fr_320px]">
        <div className="space-y-4">
          {d.preview ? <Box><h2 className="mb-2 font-black">Prévia 3D</h2><Preview p={d.preview} /></Box> : d.cover && <img src={d.cover} alt="" className="w-full rounded-2xl" />}
          {d.description && <Box><p className="whitespace-pre-line">{d.description}</p></Box>}
        </div>
        <aside className="space-y-4">
          <Box>
            <p className="text-3xl font-black">{brl(d.price_cents)}</p>
            {o && <p className="mt-1 text-sm">Medidas: {o.width} × {o.height} × {o.depth} mm</p>}
            {d.summary && <p className="text-sm">{d.summary.pieces ?? '—'} peças · {d.summary.sheets} chapa(s)</p>}
            <h3 className="mt-3 font-bold">O que vem</h3>
            <ul className="mt-1 list-inside list-disc text-sm">{d.includes.map((i) => <li key={i}>{i}</li>)}</ul>
            <p className="mt-3 flex items-start gap-2 text-sm"><ShieldCheck size={16} className="mt-0.5 shrink-0" />{LICENSE[d.license] ?? d.license}</p>
            {d.license_terms && <p className="mt-1 whitespace-pre-line text-xs muted">{d.license_terms}</p>}
            <ErrorNote error={buy.error} />
            {token ? <button onClick={() => buy.mutate()} disabled={buy.isPending} className="btn-primary mt-4 w-full">Comprar projeto</button> : <div className="mt-4"><LoginHint text="Entre para comprar." /></div>}
            <p className="mt-2 text-xs muted">Os arquivos são liberados quando o pagamento é confirmado. O primeiro acesso ao conteúdo conclui a compra.</p>
          </Box>
          {d.customizable && d.workshop && <Box><p className="text-sm">Quer outras medidas ou acabamento? Este projeto pode ser adaptado.</p>
            <Link to={`/profissionais/${d.workshop.slug}`} className="btn-ghost mt-2 w-full">Pedir personalização</Link></Box>}
        </aside>
      </div>
    </Page>
  )
}

/** Conteúdo comprado: 3D, plano de corte, materiais, manual, arquivos e licença. */
export function DigitalOwnedPage() {
  const { id } = useParams()
  const token = useAuthStore((s) => s.token)
  const [tab, setTab] = useState<'3d' | 'plano' | 'materiais' | 'manual' | 'arquivos'>('3d')
  const r = useQuery({ queryKey: ['mcq-digital-owned', id], queryFn: () => api<{ data: DigitalContent }>(`/marceneiro/meus-projetos-digitais/${id}`), enabled: !!token, retry: false })
  const link = useMutation({ mutationFn: (fid: string) => api<{ data: { url: string } }>(`/marceneiro/meus-projetos-digitais/${id}/arquivos/${fid}/link`, { method: 'POST' }),
    onSuccess: (x) => { window.location.assign(x.data.url) } })
  if (!token) return <Page title="Projeto digital"><LoginHint /></Page>
  const c = r.data?.data
  if (!c) return <Page title="Projeto digital"><ErrorNote error={r.error} />{r.isLoading && <p className="muted">Carregando…</p>}</Page>
  const pkg = c.package
  const tabs = ([['3d', 'Modelo 3D'], ['plano', 'Plano de corte'], ['materiais', 'Materiais'], ['manual', 'Manual'], ['arquivos', `Arquivos (${c.files.length})`]] as const)
    .filter(([k]) => k === 'arquivos' || !!pkg)
  const print = (kind: string) => window.open(`/imprimir-digital/${id}/${kind}`, '_blank', 'noopener')
  return (
    <Page title={c.product.title} lead={`${c.product.workshop?.trade_name ?? ''} · ${c.order.code} · licença ${c.license.kind} para ${c.license.licensee}`}>
      <div className="flex flex-wrap gap-2">{tabs.map(([k, l]) => <button key={k} onClick={() => setTab(k)} aria-pressed={tab === k} className={`rounded-xl px-3 py-2 text-sm font-semibold ${tab === k ? 'bg-ink text-paper dark:bg-brand dark:text-ink' : 'bg-black/5 dark:bg-white/10'}`}>{l}</button>)}</div>
      {pkg && tab === '3d' && (pkg.result ? <Box><Suspense fallback={<p className="muted">Carregando 3D…</p>}><Viewer3D result={pkg.result} /></Suspense></Box> : <p className="muted">Sem modelo 3D.</p>)}
      {pkg && tab === 'plano' && <div className="space-y-3"><button onClick={() => print('plano')} className="btn-ghost"><Printer size={16} /> Imprimir / PDF</button>
        {pkg.plan?.sheets.map((s) => <Box key={s.index}><p className="mb-2 font-bold">Chapa {s.index} · {s.material}</p><SheetSvg sheet={s} showCuts /></Box>)}</div>}
      {pkg && tab === 'materiais' && <Box><button onClick={() => print('materiais')} className="btn-ghost mb-3"><Printer size={16} /> Imprimir / PDF</button>
        <table className="w-full text-sm"><tbody>{pkg.bom.lines.map((l, i) => <tr key={i} className="border-t border-black/5 dark:border-white/10"><td className="py-1">{l.name}</td><td className="py-1 text-right tabular-nums">{l.quantity.toLocaleString('pt-BR')} {l.unit}</td></tr>)}</tbody></table>
        <p className="mt-2 text-xs muted">{pkg.bom.note}</p></Box>}
      {pkg && tab === 'manual' && <Box><button onClick={() => print('manual')} className="btn-ghost mb-3"><Printer size={16} /> Imprimir / PDF</button>
        {pkg.assembly.safety.map((s) => <p key={s} className="mb-2 rounded-xl border border-amber-500 p-2 text-sm">⚠ {s}</p>)}
        <ol className="space-y-3">{pkg.assembly.steps.map((s) => <li key={s.number}><b>{s.number}. {s.title}</b><p className="text-sm">{s.description}</p>
          {s.hardware.length > 0 && <p className="text-xs muted">Ferragens: {s.hardware.map((h) => `${h.quantity} × ${h.name}`).join('; ')}</p>}</li>)}</ol></Box>}
      {tab === 'arquivos' && <Box>
        {c.files.length ? <ul className="divide-y divide-black/5 dark:divide-white/10">{c.files.map((f) => <li key={f.id} className="flex items-center gap-3 py-2">
          <FileText size={18} /><span className="min-w-0 flex-1 truncate">{f.name}</span><span className="text-xs muted">{kb(f.bytes)}</span>
          <button onClick={() => link.mutate(f.id)} disabled={link.isPending} className="btn-primary min-h-9 text-sm"><Download size={16} /> Baixar</button></li>)}</ul>
          : <p className="muted">Sem arquivos extras: use as abas para imprimir o plano, a lista e o manual.</p>}
        <ErrorNote error={link.error} />
        <p className="mt-2 text-xs muted">Cada link vale por 10 minutos e é só seu.</p>
      </Box>}
      <Box><h2 className="font-black">Licença</h2><p className="text-sm">{LICENSE[c.license.kind] ?? c.license.kind} — {c.license.licensee}, pedido {c.license.order}.</p>
        {c.license.terms && <p className="mt-1 whitespace-pre-line text-sm muted">{c.license.terms}</p>}</Box>
    </Page>
  )
}

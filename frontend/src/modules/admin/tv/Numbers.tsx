import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Download } from 'lucide-react'
import { api } from '@/services/api'
import { ErrorState, Loading } from '@/components/States'
import { box, CsvButton, danger, day, input, plain, when } from '@/modules/admin/botecos'
import { A, clock, line, num, Pager, send, soft, useAct, type Meta, type Overview, type Top } from './shared'

export const Cards = ({ items }: { items: [string, string | number][] }) => <div className="grid grid-cols-2 gap-3 md:grid-cols-4">{items.map(([l, v]) => <div key={l} className={box}><p className="text-2xl font-black tabular-nums">{typeof v === 'number' ? num(v) : v}</p><p className={soft}>{l}</p></div>)}</div>

const Table = ({ head, rows, empty }: { head: string[]; rows: (string | number)[][]; empty: string }) => rows.length ? <div className="overflow-x-auto"><table className="w-full text-sm"><thead><tr>{head.map((h, i) => <th key={h} className={`whitespace-nowrap py-2 pr-3 text-xs font-semibold text-neutral-500 ${i ? 'text-right' : 'text-left'}`}>{h}</th>)}</tr></thead><tbody className={line}>{rows.map((r, i) => <tr key={i}>{r.map((c, k) => <td key={k} className={`py-2 pr-3 ${k ? 'whitespace-nowrap text-right tabular-nums' : 'font-semibold'}`}>{typeof c === 'number' ? num(c) : c}</td>)}</tr>)}</tbody></table></div> : <p className="text-sm text-neutral-500">{empty}</p>

export function Summary({ d }: { d: Overview }) {
  const c = d.cards
  return (
    <div className="space-y-4">
      <Cards items={[['Programas', c.programs ?? 0], ['No ar', c.published ?? 0], ['Agendados', c.scheduled ?? 0], ['Rascunhos', c.drafts ?? 0], ['Aguardando aprovação', c.review ?? 0], ['Vídeos', c.videos ?? 0], ['Canais e categorias', c.categories ?? 0], ['Ao vivo agora', c.live ?? 0], ...(c.views_30d !== undefined ? [['Visualizações em 30 dias', c.views_30d] as [string, number]] : [])]} />
      {d.top && <div className={box}><h2 className="mb-2 font-bold">Mais assistidos em 30 dias</h2><Table head={['Programa', 'Canal', 'Visualizações']} rows={d.top.filter((t) => t.views > 0).map((t) => [t.title, t.channel ?? '', t.views])} empty="Ainda não há visualizações." /></div>}
    </div>
  )
}

interface Report { days: number; totals: Top & { visits: number; seconds: number }; series: { day: string; views: number; plays: number; visits: number }[]; programs: Top[]; categories: { name: string; visits: number; views: number }[]; streams: Top[]; devices: (Top & { device: string })[] }
const DEVICE: Record<string, string> = { phone: 'Celular', tablet: 'Tablet', desktop: 'Computador', tv: 'Televisão' }

export function Audience() {
  const [days, setDays] = useState('30')
  const r = useQuery({ queryKey: ['tv-admin', 'audiencia', days], queryFn: () => api<{ data: Report }>(`${A}/audiencia?dias=${days}`).then((x) => x.data) })
  const avg = (t: Top) => clock(t.average_seconds) || '—'
  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center gap-2"><select value={days} onChange={(e) => setDays(e.target.value)} aria-label="Período" className={`${input} !w-auto`}><option value="7">7 dias</option><option value="30">30 dias</option><option value="90">90 dias</option><option value="365">1 ano</option></select><CsvButton path={`${A}/audiencia.csv?dias=${days}`} prefix="tv" name={`audiencia-${days}-dias`}><Download size={14} /> Planilha</CsvButton></div>
      {r.isLoading ? <Loading /> : r.error ? <ErrorState error={r.error} /> : r.data && <>
        <Cards items={[['Visitas ao site', r.data.totals.visits], ['Reproduções iniciadas', r.data.totals.plays], ['Visualizações', r.data.totals.views], ['Assistidas até o fim', r.data.totals.completes], ['Tempo médio por reprodução', avg(r.data.totals)]]} />
        <p className={soft}>Reprodução é o vídeo que começou. Visualização é quando a pessoa assistiu 30 segundos, ou metade de um vídeo curto. O tempo é medido pelo relógio do servidor, e quem recarrega a página não conta de novo. Guardamos só as somas do dia, sem identificar ninguém.</p>
        <div className={box}><h2 className="mb-2 font-bold">Programas</h2><Table head={['Programa', 'Canal', 'Iniciadas', 'Visualizações', 'Até o fim', 'Tempo médio']} rows={r.data.programs.map((t) => [t.title, t.channel ?? '', t.plays, t.views, t.completes, avg(t)])} empty="Nenhuma reprodução no período." /></div>
        <div className="grid gap-4 lg:grid-cols-2">
          <div className={box}><h2 className="mb-2 font-bold">Canais</h2><Table head={['Canal', 'Visitas', 'Visualizações']} rows={r.data.categories.map((t) => [t.name, t.visits, t.views])} empty="Sem visitas." /></div>
          <div className={box}><h2 className="mb-2 font-bold">Aparelhos</h2><Table head={['Aparelho', 'Iniciadas', 'Tempo médio']} rows={r.data.devices.map((t) => [DEVICE[t.device] ?? 'Outro', t.plays, avg(t)])} empty="Nenhuma reprodução no período." /></div>
          {r.data.streams.length > 0 && <div className={box}><h2 className="mb-2 font-bold">Transmissões ao vivo</h2><Table head={['Transmissão', 'Iniciadas', 'Visualizações', 'Tempo médio']} rows={r.data.streams.map((t) => [t.title, t.plays, t.views, avg(t)])} empty="" /></div>}
        </div>
        <details className={box}><summary className="cursor-pointer font-bold">Dia a dia</summary><Table head={['Dia', 'Visitas', 'Iniciadas', 'Visualizações']} rows={[...r.data.series].reverse().map((x) => [day(x.day), x.visits, x.plays, x.views])} empty="" /></details>
      </>}
    </div>
  )
}

// ------------------------------------------------------------------ denúncias

interface Rep { id: number; kind: 'report' | 'removal'; reason: string; note: string | null; contact: string | null; snapshot: string; status: string; decision_note: string | null; program: { slug: string; title: string; status: string } | null; stream_id: number | null; created_at: string; rights: { owner: string | null; basis: string | null; origin: string | null; note: string | null } | null }

export function Reports({ site }: { site: string }) {
  const [status, setStatus] = useState('open'); const [page, setPage] = useState(1)
  const r = useQuery({ queryKey: ['tv-admin', 'denuncias', status, page], queryFn: () => api<{ data: Rep[]; meta: Meta }>(`${A}/denuncias?status=${status}&page=${page}`) })
  const m = useAct((v: { id: number; accept: boolean; note: string }) => send(`denuncias/${v.id}`, 'POST', { accept: v.accept, note: v.note || null }))
  return (
    <div className={box}>
      <select value={status} onChange={(e) => { setStatus(e.target.value); setPage(1) }} aria-label="Situação" className={`${input} mb-3 !w-auto`}><option value="open">Abertas</option><option value="accepted">Aceitas</option><option value="dismissed">Recusadas</option></select>
      {m.error && <ErrorState error={m.error} />}
      {r.isLoading ? <Loading /> : r.error ? <ErrorState error={r.error} /> : !r.data!.data.length ? <p className="text-sm text-neutral-500">Nada por aqui.</p> : <ul className={line}>{r.data!.data.map((x) => <Item key={x.id} x={x} site={site} busy={m.isPending} onDecide={(accept, note) => m.mutate({ id: x.id, accept, note })} />)}</ul>}
      <Pager meta={r.data?.meta} onPage={setPage} />
    </div>
  )
}
function Item({ x, site, busy, onDecide }: { x: Rep; site: string; busy: boolean; onDecide: (accept: boolean, note: string) => void }) {
  const [note, setNote] = useState('')
  const url = x.program ? (x.program.status === 'published' ? `${site}/programa/${x.program.slug}` : null) : x.stream_id ? `${site}/ao-vivo/${x.stream_id}` : null
  return (
    <li className="space-y-1.5 py-3 text-sm">
      <p className="font-semibold">{x.kind === 'removal' ? 'Pedido de remoção' : 'Denúncia'}: {x.snapshot} {url && <a href={url} target="_blank" rel="noopener" className="font-normal underline">abrir</a>}</p>
      <p className={soft}>{x.reason} · {when(x.created_at)}</p>
      {x.note && <p className="whitespace-pre-line">{x.note}</p>}
      {x.contact && <p><b>Contato:</b> {x.contact}</p>}
      {x.rights && <p className={soft}>Declarado no cadastro: {[x.rights.owner, x.rights.basis, x.rights.origin, x.rights.note].filter(Boolean).join(' · ')}</p>}
      {x.status === 'open' ? <div className="flex flex-wrap gap-2 pt-1"><input value={note} onChange={(e) => setNote(e.target.value)} maxLength={400} placeholder="Anotação da decisão (opcional)" aria-label="Anotação da decisão" className={`${input} max-w-sm`} /><button disabled={busy} onClick={() => onDecide(true, note)} className={danger}>Procede: tirar do ar</button><button disabled={busy} onClick={() => onDecide(false, note)} className={plain}>Não procede</button></div> : x.decision_note && <p>Decisão: {x.decision_note}</p>}
    </li>
  )
}

// ------------------------------------------------------------------ auditoria

interface Log { id: number; action: string; user: string; subject_id: number | null; context: Record<string, unknown> | null; at: string }
const ACTION: Record<string, string> = {
  program_created: 'cadastrou o programa', program_updated: 'alterou o programa', program_submit: 'enviou para aprovação', program_publish: 'publicou', program_unpublish: 'tirou do ar', program_reject: 'devolveu', program_duplicated: 'duplicou um programa', program_deleted: 'excluiu o programa', program_unpublished_incomplete: 'salvou incompleto e o programa saiu do ar', programs_ordered: 'mudou a ordem dos destaques',
  episode_created: 'cadastrou o episódio', episode_updated: 'alterou o episódio', episode_submit: 'enviou o episódio para aprovação', episode_publish: 'publicou o episódio', episode_unpublish: 'tirou o episódio do ar', episode_reject: 'devolveu o episódio', episode_deleted: 'excluiu o episódio', episodes_ordered: 'mudou a ordem dos episódios',
  person_saved: 'salvou a pessoa', person_deleted: 'excluiu a pessoa', image_saved: 'trocou uma imagem', image_removed: 'tirou uma imagem', slot_created: 'incluiu na grade', slot_updated: 'alterou a grade', slot_deleted: 'tirou da grade', grid_copied: 'repetiu um dia da grade',
  stream_created: 'cadastrou a transmissão', stream_updated: 'alterou a transmissão', stream_start: 'pôs ao vivo', stream_stop: 'encerrou a transmissão', stream_cancel: 'cancelou a transmissão', stream_deleted: 'excluiu a transmissão',
  category_saved: 'salvou o canal', category_deleted: 'excluiu o canal', categories_ordered: 'mudou a ordem dos canais', banner_saved: 'salvou o banner', banner_deleted: 'excluiu o banner', banners_ordered: 'mudou a ordem dos banners', block_saved: 'salvou a fileira', block_deleted: 'excluiu a fileira', blocks_ordered: 'mudou a ordem do início',
  report_accepted: 'aceitou a denúncia sobre', report_dismissed: 'recusou a denúncia sobre', report_exported: 'baixou a planilha de audiência', member_added: 'incluiu alguém na equipe', member_removed: 'tirou alguém da equipe', settings_saved: 'mudou as configurações',
}

export function Audit() {
  const [page, setPage] = useState(1)
  const r = useQuery({ queryKey: ['tv-admin', 'auditoria', page], queryFn: () => api<{ data: Log[]; meta: Meta }>(`${A}/auditoria?page=${page}`) })
  if (r.isLoading) return <Loading />
  if (r.error) return <ErrorState error={r.error} />
  const what = (c: Log['context']) => ['title', 'name', 'content', 'note'].map((k) => c?.[k]).filter((v) => typeof v === 'string').join(' · ')
  return <div className={box}><ul className={line}>{r.data!.data.map((x) => <li key={x.id} className="py-2 text-sm"><b>{x.user}</b> {ACTION[x.action] ?? x.action} {what(x.context) && <span>“{what(x.context)}”</span>} <span className={soft}>{when(x.at)}</span></li>)}</ul><Pager meta={r.data!.meta} onPage={setPage} /></div>
}

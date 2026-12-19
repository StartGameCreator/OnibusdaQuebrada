import { useCallback, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Camera, Check, Pause, Play, ScanLine } from 'lucide-react'
import { api } from '@/services/api'
import { can } from '@/lib'
import { Box, Empty, ErrorNote } from '@/components/Bits'
import { usePanel } from '@/pages/PanelPages'
import { CameraModal, hasCamera } from '@/pages/pos/PosModals'
import { mins, type Op, OP_TONE, usePcpMeta, when } from './common'

type ScanResult = { kind: 'piece' | 'order'; recorded?: boolean | null; order: { id: number; code: string; released: boolean }
  piece?: { uid: string; name: string; length_mm: number; width_mm: number; thickness_mm: number | null; last_step_label: string | null; status: string } }
type History = { piece: { uid: string; name: string; material: string | null; length_mm: number; width_mm: number; status: string }; sheet: { code: string; lot: string | null; manufacturer: string | null } | null
  events: { step: string; label: string; user: string | null; note: string | null; at: string | null }[]; inspections: { kind: string; passed: boolean; at: string | null }[]
  nonconformities: { code: string; cause: string; status: string }[]; order: { code: string; stage: string }; sale: { code: string; status: string; customer: string | null } | null }

/** Chão de fábrica (ADR-077, seção 24): leitura do QR da peça para registrar o passo, e as etapas em andamento com botões grandes. */
export function PanelShopFloor() {
  const { id, perms } = usePanel()
  const qc = useQueryClient()
  const meta = usePcpMeta()
  const [code, setCode] = useState('')
  const [step, setStep] = useState(() => { try { return localStorage.getItem('mc-floor-step') ?? 'cut' } catch { return 'cut' } })
  const [cam, setCam] = useState(false)
  const [hist, setHist] = useState<string | null>(null)
  const manage = can(perms, 'production.manage')
  const scan = useMutation({ mutationFn: (c: string) => api<{ data: ScanResult }>(`/marceneiro/painel/${id}/pcp/rastreio/ler`, { method: 'POST', body: { code: c, step: manage ? step : null } }),
    onSuccess: () => setCode('') })
  const history = useQuery({ queryKey: ['mc-trace', id, hist], enabled: !!hist, queryFn: () => api<{ data: History }>(`/marceneiro/painel/${id}/pcp/rastreio/${encodeURIComponent(hist!)}`) })
  const ops = useQuery({ queryKey: ['mc-pcp-ops', id, 'floor'], queryFn: () => api<{ data: Op[] }>(`/marceneiro/painel/${id}/pcp/etapas?status=in_progress,paused,pending`) })
  const act = useMutation({ mutationFn: (v: { op: number; a: string }) => api(`/marceneiro/painel/${id}/pcp/etapas/${v.op}/${v.a}`, { method: 'POST', body: {} }),
    onSuccess: () => { void qc.invalidateQueries({ predicate: (q) => String(q.queryKey[0]).startsWith('mc-pcp') }) } })
  const { mutate: doScan } = scan
  const onCam = useCallback((c: string) => { setCam(false); doScan(c) }, [doScan])
  if (!can(perms, 'production.view')) return <Empty title="Seu acesso não inclui a produção." />
  const res = scan.data?.data
  const running = (ops.data?.data ?? []).filter((o) => o.status === 'in_progress' || o.status === 'paused' || (o.status === 'pending' && (o.order?.released && o.planned_start && new Date(o.planned_start).toDateString() === new Date().toDateString())))
  return (
    <>
      <h2 className="text-xl font-black">Chão de fábrica</h2>
      <Box>
        <p className="text-sm font-bold">Ler etiqueta da peça</p>
        {manage && <div className="mt-2 flex flex-wrap gap-1">{Object.entries(meta.data?.data.piece_steps ?? {}).map(([k, l]) => <button key={k} type="button" aria-pressed={step === k}
          onClick={() => { setStep(k); try { localStorage.setItem('mc-floor-step', k) } catch { /* sem armazenamento */ } }} className={`chip ${step === k ? 'chip-active' : ''}`}>{l}</button>)}</div>}
        <form onSubmit={(e) => { e.preventDefault(); if (code.trim()) scan.mutate(code.trim()) }} className="mt-3 flex gap-2">
          <input autoFocus value={code} onChange={(e) => setCode(e.target.value)} placeholder="Leitor ou código PC-…" aria-label="Código da peça" className="field font-mono" />
          <button className="btn-primary min-h-11 shrink-0"><ScanLine size={18} /> Ler</button>
          {hasCamera() && <button type="button" onClick={() => setCam(true)} aria-label="Ler pela câmera" className="btn-ghost min-h-11 shrink-0 px-3"><Camera size={18} /></button>}
        </form>
        <ErrorNote error={scan.error} />
        {res?.kind === 'piece' && res.piece && <div className={`mt-3 rounded-xl p-3 ${res.recorded ? 'bg-ok/15' : 'bg-black/5 dark:bg-white/5'}`}>
          <p className="text-lg font-black">{res.recorded ? `✓ ${meta.data?.data.piece_steps[step] ?? step}` : res.recorded === false ? 'Este passo já estava registrado' : 'Peça encontrada'}</p>
          <p className="text-sm"><b>{res.piece.uid}</b> · {res.piece.name} · {res.piece.length_mm} × {res.piece.width_mm} mm · ordem {res.order.code}</p>
          <p className="text-xs muted">Último passo: {res.piece.last_step_label ?? '—'}{res.piece.status !== 'ok' ? ` · ${res.piece.status === 'scrapped' ? 'descartada' : 'com não conformidade'}` : ''}</p>
          <button type="button" onClick={() => setHist(res.piece!.uid)} className="mt-1 text-sm underline">Ver histórico completo</button></div>}
        {res?.kind === 'order' && <p className="mt-3 text-sm">Etiqueta da ordem <b>{res.order.code}</b>{res.order.released ? '' : ' (ainda não liberada)'}. Abra em PCP para ver as etapas.</p>}
      </Box>
      {hist && history.data && <Box><div className="flex items-center gap-2"><h3 className="font-black">Rastreio da peça {history.data.data.piece.uid}</h3><button type="button" onClick={() => setHist(null)} className="ml-auto text-sm underline">fechar</button></div>
        <ol className="mt-2 space-y-1 border-l-2 border-wood/40 pl-3 text-sm">
          {history.data.data.sheet && <li>Chapa de origem <b>{history.data.data.sheet.code}</b>{history.data.data.sheet.lot ? ` · lote ${history.data.data.sheet.lot}` : ''}{history.data.data.sheet.manufacturer ? ` · ${history.data.data.sheet.manufacturer}` : ''}</li>}
          {history.data.data.events.map((e, i) => <li key={i}>{e.label} · {e.user} · {when(e.at)}{e.note ? <span className="muted"> ({e.note})</span> : null}</li>)}
          {history.data.data.inspections.map((x, i) => <li key={`i${i}`}>Inspeção {x.passed ? 'aprovada' : 'reprovada'} · {when(x.at)}</li>)}
          {history.data.data.nonconformities.map((x) => <li key={x.code} className="text-alert">{x.code} · {x.cause} · {x.status}</li>)}
          <li>Ordem {history.data.data.order.code}{history.data.data.sale ? ` · pedido ${history.data.data.sale.code}${history.data.data.sale.customer ? ` · ${history.data.data.sale.customer}` : ''}` : ''}</li>
        </ol></Box>}
      <ErrorNote error={history.error} />
      <h3 className="font-black">Etapas em andamento e de hoje</h3>
      <ErrorNote error={ops.error ?? act.error} />
      {ops.data && !running.length && <p className="text-sm muted">Nada em andamento nem programado para hoje.</p>}
      <ul className="grid gap-2 md:grid-cols-2">{running.map((o) => <li key={o.id} className="surface min-w-0 p-3">
        <div className="flex items-center gap-2"><b className="min-w-0 flex-1 truncate">{o.order?.code} · {o.name}</b><span className={`chip ${OP_TONE[o.status]}`}>{o.status_label}</span></div>
        <p className="text-xs muted">{[o.assigned, o.work_center, o.estimated_minutes != null ? `prev. ${mins(o.estimated_minutes)}` : null, o.actual_minutes ? `feito ${mins(o.actual_minutes)}` : null].filter(Boolean).join(' · ')}</p>
        {manage && <div className="mt-2 flex gap-2">
          {o.status === 'pending' && <button type="button" onClick={() => act.mutate({ op: o.id, a: 'iniciar' })} className="btn-primary min-h-12 flex-1"><Play size={18} /> Iniciar</button>}
          {o.status === 'paused' && <button type="button" onClick={() => act.mutate({ op: o.id, a: 'retomar' })} className="btn-primary min-h-12 flex-1"><Play size={18} /> Retomar</button>}
          {o.status === 'in_progress' && <button type="button" onClick={() => act.mutate({ op: o.id, a: 'pausar' })} className="btn-ghost min-h-12 flex-1"><Pause size={18} /> Pausar</button>}
          {(o.status === 'in_progress' || o.status === 'paused') && <button type="button" onClick={() => act.mutate({ op: o.id, a: 'concluir' })} className="btn-primary min-h-12 flex-1"><Check size={18} /> Concluir</button>}
        </div>}</li>)}</ul>
      {cam && <CameraModal onClose={() => setCam(false)} onCode={onCam} />}
    </>
  )
}

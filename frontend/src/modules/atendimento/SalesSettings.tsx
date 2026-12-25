import { useEffect, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowDown, ArrowUp, Plus, Trash2 } from 'lucide-react'
import { ErrorState, Loading } from '@/components/States'
import { wa } from '@/services/wacrm'
import { box, btnDark, btnLine, inp } from './common'

interface SalesCfg { pipeline: { key?: string; name: string }[]; lost_reasons: string[]; auto_deal: boolean }

export function SalesSettings() {
  const qc = useQueryClient()
  const r = useQuery({ queryKey: ['wa-settings'], queryFn: () => wa<{ data: { sales: SalesCfg } }>('/settings') })
  const [f, setF] = useState<SalesCfg | null>(null)
  const [reasons, setReasons] = useState('')
  useEffect(() => { if (r.data) { setF(r.data.data.sales); setReasons(r.data.data.sales.lost_reasons.join('\n')) } }, [r.data])
  const save = useMutation({ mutationFn: () => wa('/settings', { method: 'PUT', body: { sales: { ...f, lost_reasons: reasons.split('\n') } } }),
    onSuccess: () => { for (const k of ['wa-settings', 'wa-me', 'wa-deals']) void qc.invalidateQueries({ queryKey: [k] }) } })
  if (r.error) return <ErrorState error={r.error} />
  if (!f) return <Loading />
  const rows = f.pipeline
  const setRows = (pipeline: SalesCfg['pipeline']) => setF({ ...f, pipeline })
  const swap = (i: number, j: number) => { const n = [...rows]; [n[i], n[j]] = [n[j], n[i]]; setRows(n) }
  const ic = 'rounded-full p-2 disabled:opacity-30'
  return (
    <form className="space-y-3" onSubmit={(e) => { e.preventDefault(); save.mutate() }}>
      <div className={box}>
        <h2 className="font-bold">Etapas do funil</h2>
        <p className="text-xs text-neutral-500">Do primeiro contato até a proposta. "Ganho" e "Perdido" sempre ficam no fim.</p>
        <ol className="mt-2 space-y-1">{rows.map((p, i) => <li key={p.key ?? `n${i}`} className="flex items-center gap-1">
          <input value={p.name} maxLength={30} required onChange={(e) => setRows(rows.map((x, j) => j === i ? { ...x, name: e.target.value } : x))} className={inp} aria-label={`Etapa ${i + 1}`} />
          <button type="button" className={ic} aria-label="Subir" disabled={!i} onClick={() => swap(i, i - 1)}><ArrowUp className="h-4 w-4" /></button>
          <button type="button" className={ic} aria-label="Descer" disabled={i === rows.length - 1} onClick={() => swap(i, i + 1)}><ArrowDown className="h-4 w-4" /></button>
          <button type="button" className={ic} aria-label={`Remover ${p.name}`} disabled={rows.length <= 2} onClick={() => setRows(rows.filter((_, j) => j !== i))}><Trash2 className="h-4 w-4" /></button></li>)}</ol>
        <button type="button" className={`${btnLine} mt-2`} disabled={rows.length >= 8} onClick={() => setRows([...rows, { name: '' }])}><Plus className="h-3.5 w-3.5" /> Etapa</button>
      </div>
      <label className={`${box} block text-sm font-bold`}>Motivos de perda (um por linha)
        <textarea value={reasons} onChange={(e) => setReasons(e.target.value)} rows={6} className={`${inp} mt-1 font-normal`} /></label>
      <label className={`${box} flex items-start gap-2 text-sm`}><input type="checkbox" className="mt-1" checked={f.auto_deal} onChange={(e) => setF({ ...f, auto_deal: e.target.checked })} />
        <span>Criar negócio sozinho quando o cliente pedir ao robô para anunciar ou um orçamento de móveis</span></label>
      {save.error && <ErrorState error={save.error} />}
      <button type="submit" className={`${btnDark} min-h-11 px-4`} disabled={save.isPending}>{save.isSuccess ? 'Salvo ✓' : 'Salvar'}</button>
    </form>
  )
}

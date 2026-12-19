import { useId, useMemo, useState } from 'react'
import { Calculator } from 'lucide-react'
import { brl, installment, parseMoney } from '@/lib'

const TERMS = [12, 24, 36, 48, 60]

/**
 * Simulador pela Tabela Price. A taxa vem de quem simula (a que o banco ofereceu): o portal
 * não sugere nem inventa taxa de juros. Não inclui IOF, tarifas e seguros.
 */
export function FinancingSimulator({ priceCents, compact = false }: { priceCents?: number; compact?: boolean }) {
  const id = useId()
  const [price, setPrice] = useState(priceCents ? String(priceCents / 100) : '')
  const [down, setDown] = useState(priceCents ? String(Math.round(priceCents / 100 / 5)) : '')
  const [months, setMonths] = useState(48)
  const [rate, setRate] = useState('')
  const r = useMemo(() => {
    const p = parseMoney(price) ?? 0
    const d = parseMoney(down) ?? 0
    const i = Number(rate.replace(',', '.'))
    const fin = p - d
    const pmt = rate.trim() ? installment(fin, i, months) : null
    return { fin, pmt, total: pmt !== null ? pmt * months + d : null, interest: pmt !== null ? pmt * months - fin : null, downPct: p ? Math.round((d / p) * 100) : 0 }
  }, [price, down, months, rate])

  return (
    <section className={`rounded-2xl bg-white ring-1 ring-black/5 ${compact ? 'p-4' : 'p-5'}`} aria-labelledby={`${id}-t`}>
      <h2 id={`${id}-t`} className="flex items-center gap-2 text-lg font-black"><Calculator size={20} /> Simular financiamento</h2>
      <div className="mt-3 grid gap-3 sm:grid-cols-2">
        {!priceCents && <label className="text-sm font-semibold">Valor do veículo (R$)<input inputMode="decimal" value={price} onChange={(e) => setPrice(e.target.value)} placeholder="60.000" className="field mt-1" /></label>}
        <label className="text-sm font-semibold">Entrada (R$){r.downPct > 0 && <span className="font-normal text-neutral-500"> · {r.downPct}%</span>}<input inputMode="decimal" value={down} onChange={(e) => setDown(e.target.value)} className="field mt-1" /></label>
        <label className="text-sm font-semibold">Taxa de juros ao mês (%)<input inputMode="decimal" value={rate} onChange={(e) => setRate(e.target.value)} placeholder="Taxa que o banco te ofereceu" className="field mt-1" /></label>
        <fieldset className={priceCents ? '' : 'sm:col-span-2'}>
          <legend className="mb-1 text-sm font-semibold">Prazo</legend>
          <div className="flex flex-wrap gap-1.5">{TERMS.map((t) => <button type="button" key={t} onClick={() => setMonths(t)} aria-pressed={months === t} className={`chip ${months === t ? 'chip-active' : ''}`}>{t}x</button>)}</div>
        </fieldset>
      </div>
      <div className="mt-4 rounded-xl bg-mist p-4" aria-live="polite">
        {r.fin <= 0 ? <p className="text-sm text-neutral-600">Informe o valor e uma entrada menor que ele.</p>
          : r.pmt === null ? <p className="text-sm text-neutral-600">Valor financiado: <b>{brl(r.fin)}</b>. Informe a taxa mensal que o banco te passou para ver a parcela.</p>
            : <dl className="grid grid-cols-2 gap-3 sm:grid-cols-4">
              <div className="col-span-2 sm:col-span-1"><dt className="text-xs text-neutral-500">Parcela</dt><dd className="text-2xl font-black">{brl(r.pmt)}</dd><dd className="text-xs">{months}x</dd></div>
              <div><dt className="text-xs text-neutral-500">Financiado</dt><dd className="font-bold">{brl(r.fin)}</dd></div>
              <div><dt className="text-xs text-neutral-500">Juros no período</dt><dd className="font-bold">{brl(Math.max(0, r.interest ?? 0))}</dd></div>
              <div><dt className="text-xs text-neutral-500">Total pago</dt><dd className="font-bold">{brl(r.total ?? 0)}</dd></div>
            </dl>}
      </div>
      <p className="mt-2 text-xs text-neutral-500">Simulação pela Tabela Price, só para ter uma ideia. Não é proposta de crédito e não inclui IOF, tarifas e seguros: compare sempre o CET informado pelo banco.</p>
    </section>
  )
}

import { useEffect, useMemo, useRef, useState, type ReactNode } from 'react'
import { Camera, Loader2, Plus, Trash2, X } from 'lucide-react'
import { api } from '@/services/api'
import { brl, parseMoney } from '@/lib'
import { ErrorNote } from '@/components/Bits'
import { cutPiece, PricingError, settle } from './pricing'
import type { CutSpec, PayLine, PosProduct, Snapshot } from './types'

export function Modal({ title, onClose, children, wide = false }: { title: string; onClose: () => void; children: ReactNode; wide?: boolean }) {
  useEffect(() => {
    const k = (e: KeyboardEvent) => { if (e.key === 'Escape') onClose() }
    window.addEventListener('keydown', k)
    return () => window.removeEventListener('keydown', k)
  }, [onClose])
  return (
    <div className="fixed inset-0 z-50 flex items-end justify-center bg-black/60 sm:items-center sm:p-4" onClick={onClose}>
      <div role="dialog" aria-modal="true" aria-label={title} onClick={(e) => e.stopPropagation()}
        className={`max-h-[92vh] w-full overflow-y-auto rounded-t-2xl bg-neutral-900 p-5 text-paper shadow-2xl sm:rounded-2xl ${wide ? 'sm:max-w-3xl' : 'sm:max-w-lg'}`}>
        <div className="mb-4 flex items-center gap-2"><h2 className="text-lg font-black">{title}</h2>
          <button type="button" onClick={onClose} aria-label="Fechar" className="ml-auto rounded-lg p-2 hover:bg-white/10"><X size={20} /></button></div>
        {children}
      </div>
    </div>
  )
}

const num = (v: string) => (v === '' ? 0 : Math.max(0, Math.trunc(Number(v))))

/** Peça cortada (seção 8): medidas, quantidade, fitas e política; preço calculado na hora (o servidor recalcula). */
export function CutModal({ product, snap, tablePrice, onClose, onAdd }: { product: PosProduct; snap: Snapshot; tablePrice: number; onClose: () => void; onAdd: (c: CutSpec | null) => void }) {
  const mat = snap.materials.find((m) => m.id === product.material_id)
  const [c, setC] = useState({ length_mm: '', width_mm: '', quantity: '1', edges_long: 0, edges_short: 0, policy: snap.settings.cut_policy })
  const res = useMemo(() => {
    if (!c.length_mm || !c.width_mm) return null
    try {
      return cutPiece({ length_mm: num(c.length_mm), width_mm: num(c.width_mm), quantity: num(c.quantity) || 1, sheet_length_mm: mat?.sheet_length_mm ?? 0, sheet_width_mm: mat?.sheet_width_mm ?? 0,
        grain: mat?.grain, price_sheet_cents: tablePrice, price_m2_cents: product.price_m2_cents, policy: c.policy, edges_long: c.edges_long, edges_short: c.edges_short,
        edge_price_m_cents: snap.settings.edge_price_m_cents, edge_waste_pct: snap.settings.edge_waste_pct, cut_price_cents: snap.settings.cut_price_cents })
    } catch (e) { return e instanceof PricingError ? e.message : 'Medidas inválidas.' }
  }, [c, mat, product, snap.settings, tablePrice])
  const edgeBtn = (k: 'edges_long' | 'edges_short', n: number) => (
    <button type="button" key={n} aria-pressed={c[k] === n} onClick={() => setC({ ...c, [k]: n })} className={`chip min-h-11 ${c[k] === n ? 'border-brand bg-brand text-ink' : 'border-white/20 bg-transparent text-paper'}`}>{n}</button>
  )
  return (
    <Modal title={product.name} onClose={onClose}>
      <p className="mb-3 text-sm text-neutral-400">Chapa {mat?.sheet_length_mm ?? '?'} × {mat?.sheet_width_mm ?? '?'} mm{mat?.thickness_mm ? ` · ${mat.thickness_mm} mm` : ''} · {brl(tablePrice)} a chapa
        {product.price_m2_cents != null ? ` · ${brl(product.price_m2_cents)}/m²` : ''}</p>
      <button type="button" onClick={() => onAdd(null)} className="btn-ghost mb-4 w-full border-white/20">Vender a chapa inteira ({brl(tablePrice)})</button>
      <form onSubmit={(e) => { e.preventDefault(); if (res && typeof res !== 'string') onAdd({ length_mm: num(c.length_mm), width_mm: num(c.width_mm), quantity: num(c.quantity) || 1, edges_long: c.edges_long, edges_short: c.edges_short, policy: c.policy }) }}
        className="space-y-3">
        <div className="grid grid-cols-3 gap-2">
          {(['length_mm', 'width_mm', 'quantity'] as const).map((k) => (
            <label key={k} className="text-sm text-neutral-300">{k === 'length_mm' ? 'Comprimento (mm)' : k === 'width_mm' ? 'Largura (mm)' : 'Quantidade'}
              <input inputMode="numeric" autoFocus={k === 'length_mm'} value={c[k]} onChange={(e) => setC({ ...c, [k]: e.target.value.replace(/\D/g, '') })} className="field mt-1 text-lg text-ink dark:text-paper" /></label>
          ))}
        </div>
        <div className="flex flex-wrap items-center gap-2 text-sm"><span className="w-32 text-neutral-300">Fita (lados longos)</span>{[0, 1, 2].map((n) => edgeBtn('edges_long', n))}</div>
        <div className="flex flex-wrap items-center gap-2 text-sm"><span className="w-32 text-neutral-300">Fita (lados curtos)</span>{[0, 1, 2].map((n) => edgeBtn('edges_short', n))}</div>
        <div className="flex flex-wrap gap-2 text-sm">
          {(['proportional', 'full_sheet'] as const).map((p) => <button type="button" key={p} aria-pressed={c.policy === p} onClick={() => setC({ ...c, policy: p })}
            className={`chip min-h-11 ${c.policy === p ? 'border-brand bg-brand text-ink' : 'border-white/20 bg-transparent text-paper'}`}>{p === 'proportional' ? 'Cobrar só a área' : 'Cobrar chapa inteira'}</button>)}
        </div>
        {typeof res === 'string' ? <p className="rounded-xl bg-alert/20 p-3 text-sm">{res}</p> : res && (
          <div className="rounded-xl bg-white/5 p-3 text-sm">
            {res.lines.map((l) => <p key={l.kind} className="flex justify-between"><span>{l.description}</span><span>{brl(l.total_cents)}</span></p>)}
            <p className="mt-1 flex justify-between text-lg font-black"><span>Total</span><span>{brl(res.total_cents)}</span></p>
            <p className="text-xs text-neutral-400">{res.cuts} corte(s) · {res.pieces_per_sheet} peça(s) por chapa{res.rotated ? ' · peça girada na chapa' : ''}</p>
          </div>
        )}
        <button className="btn-primary w-full" disabled={!res || typeof res === 'string'}>Adicionar peça</button>
      </form>
    </Modal>
  )
}

const today = () => new Date().toISOString().slice(0, 10)
const plus30 = () => { const d = new Date(); d.setDate(d.getDate() + 30); return d.toISOString().slice(0, 10) }

/** Pagamento: misto, troco, parcelas a prazo, crédito/vale e Pix/Point do Mercado Pago. Sem internet só aparecem formas que o operador confere na hora. */
type Charge = { id: number; method: string; amount_cents: number; status: string; status_detail: string | null; qr_code: string | null; qr_code_base64: string | null; ticket_url: string | null }
export interface PayCtx { id: number; saleUuid: string; registerId: number; customerId: number | null }

export function PaymentModal({ total, snap, online, hasCustomer, busy, error, ctx, onClose, onConfirm }: {
  total: number; snap: Snapshot; online: boolean; hasCustomer: boolean; busy: boolean; error: unknown; ctx: PayCtx; onClose: () => void; onConfirm: (p: PayLine[]) => void
}) {
  const [pays, setPays] = useState<PayLine[]>([])
  const [method, setMethod] = useState('cash')
  const [amount, setAmount] = useState('')
  const [auth, setAuth] = useState('')
  const [inst, setInst] = useState('1')
  const [due, setDue] = useState(plus30())
  const [code, setCode] = useState('')
  const [email, setEmail] = useState('')
  const [cardType, setCardType] = useState('credit_card')
  const [credit, setCredit] = useState<number | null>(null)
  const [voucher, setVoucher] = useState<{ code: string; balance_cents: number } | null>(null)
  const [charge, setCharge] = useState<Charge | null>(null)
  const [err, setErr] = useState<unknown>(null)
  const st = useMemo(() => { try { return settle(total, pays) } catch { return null } }, [total, pays])
  const remaining = st?.remaining_cents ?? total
  const point = snap.mp?.point_registers.includes(ctx.registerId)
  const methods = Object.entries(snap.methods).filter(([k, m]) => (online || m.offline) && (k !== 'point' || point))
  const cfg = snap.methods[method]
  const base = `/marceneiro/painel/${ctx.id}/pdv`
  // crédito do cliente e e-mail (para o Pix do Mercado Pago)
  useEffect(() => {
    if (!online || !ctx.customerId) { setCredit(null); return }
    api<{ data: { balance_cents: number; email: string | null } }>(`${base}/clientes/${ctx.customerId}/credito`).then((r) => { setCredit(r.data.balance_cents); if (r.data.email) setEmail((e) => e || r.data.email!) }).catch(() => setCredit(null))
  }, [online, ctx.customerId, base])
  // acompanha a cobrança: lê o estado gravado pela notificação; a cada 4ª volta pede conferência na API (o servidor limita a 1 a cada 10 s)
  useEffect(() => {
    if (!charge || !['pending', 'needs_check'].includes(charge.status)) return
    let n = 0
    const t = setInterval(() => {
      n++
      api<{ data: Charge }>(`${base}/cobrancas/${charge.id}${n % 4 === 0 ? '?check=1' : ''}`).then((r) => setCharge((c) => (c && c.id === r.data.id ? { ...c, ...r.data, qr_code: r.data.qr_code ?? c.qr_code, qr_code_base64: r.data.qr_code_base64 ?? c.qr_code_base64 } : c))).catch(() => {})
    }, 3000)
    return () => clearInterval(t)
  }, [charge, base])
  useEffect(() => {
    if (charge?.status === 'approved' && !pays.some((p) => p.charge_id === charge.id)) {
      setPays((x) => [...x, { method: charge.method, amount_cents: charge.amount_cents, charge_id: charge.id }])
      setCharge(null)
    }
  }, [charge, pays])
  const value = () => (amount ? parseMoney(amount) : remaining) ?? 0
  const add = async () => {
    setErr(null)
    let v = value()
    if (!v || v <= 0) return
    if (cfg?.confirm === 'api') { // Pix QR / Point: só entra quando o Mercado Pago confirmar
      try {
        const r = await api<{ data: Charge }>(`${base}/cobrancas`, { method: 'POST', body: { sale_client_uuid: ctx.saleUuid, register_id: ctx.registerId, method, amount_cents: v,
          ...(method === 'pix_mp' ? { payer_email: email } : { card_type: cardType }) } })
        setCharge(r.data); setAmount('')
      } catch (e) { setErr(e) }
      return
    }
    const p: PayLine = { method, amount_cents: v }
    if (method === 'store_credit') { if (credit == null || credit <= 0) { setErr(new Error('Cliente sem crédito.')); return } v = Math.min(v, credit); p.amount_cents = v }
    if (method === 'voucher') { if (!voucher) { setErr(new Error('Confira o código do vale primeiro.')); return } v = Math.min(v, voucher.balance_cents); p.amount_cents = v; p.voucher_code = voucher.code }
    if ((method === 'credit' || method === 'debit') && auth) p.auth_code = auth
    if (method === 'credit' || cfg?.confirm === 'receivable') p.installments = Math.max(1, Math.min(48, Number(inst) || 1))
    if (cfg?.confirm === 'receivable') p.first_due_on = due
    const next = [...pays, p]
    try { settle(total, next) } catch (e) { setErr(e instanceof PricingError ? e : new Error('Valor inválido.')); return }
    setPays(next); setAmount(''); setAuth(''); setInst('1'); if (method === 'voucher') { setVoucher(null); setCode('') }
  }
  const checkVoucher = async () => {
    setErr(null)
    try { const r = await api<{ data: { code: string; balance_cents: number } }>(`${base}/vales/${encodeURIComponent(code.trim().toUpperCase())}`); setVoucher(r.data) } catch (e) { setVoucher(null); setErr(e) }
  }
  const cancelCharge = async () => {
    if (!charge) return
    try { const r = await api<{ data: Charge }>(`${base}/cobrancas/${charge.id}/cancelar`, { method: 'POST' }); setCharge(r.data.status === 'pending' ? { ...charge, ...r.data } : null) } catch (e) { setErr(e) }
  }
  const removePay = (i: number) => {
    const p = pays[i]
    if (p.charge_id && !confirm('Este pagamento já foi confirmado pelo Mercado Pago. Tirar da venda deixa o valor pago sem venda (estorne em Caixa › Cobranças sem venda). Continuar?')) return
    setPays(pays.filter((_, n) => n !== i))
  }
  const label = (m: string, c?: { confirm: string }) => (m === 'store_credit' && credit != null ? `Crédito do cliente (${brl(credit)})` : snap.methods[m]?.label ?? (c ? m : m))
  return (
    <Modal title={`Receber ${brl(total)}`} onClose={() => { if (!charge || confirm('Há uma cobrança em andamento. Fechar mesmo assim? (ela continua aberta no Mercado Pago)')) onClose() }} wide>
      {!online && <p className="mb-3 rounded-xl bg-amber-500/20 p-3 text-sm">Sem internet: só dinheiro e maquininha. A venda fica guardada e sobe sozinha quando a conexão voltar.</p>}
      <div className="grid gap-4 md:grid-cols-[1fr_1fr]">
        <div className="space-y-3">
          <div className="grid grid-cols-2 gap-2">{methods.map(([k, m]) => {
            const needsCustomer = (m.confirm === 'receivable' || k === 'store_credit') && !hasCustomer
            return <button type="button" key={k} aria-pressed={method === k} disabled={needsCustomer || !!charge} onClick={() => setMethod(k)}
              title={needsCustomer ? 'Escolha o cliente antes' : undefined}
              className={`min-h-14 rounded-xl border px-3 text-left text-sm font-semibold disabled:opacity-40 ${method === k ? 'border-brand bg-brand text-ink' : 'border-white/15 hover:bg-white/10'}`}>{label(k, m)}</button>
          })}</div>
          {charge ? (
            <div className="rounded-xl bg-white/5 p-4 text-center">
              <p className="text-sm text-neutral-300">{charge.method === 'pix_mp' ? 'Peça para o cliente ler o QR com o app do banco' : 'Cobrança enviada para a maquininha'}</p>
              <p className="my-1 text-2xl font-black">{brl(charge.amount_cents)}</p>
              {charge.qr_code_base64 && <img src={`data:image/png;base64,${charge.qr_code_base64}`} alt="QR Code do Pix" className="mx-auto my-2 w-56 rounded-lg bg-white p-2" />}
              {charge.qr_code && <button type="button" onClick={() => void navigator.clipboard?.writeText(charge.qr_code!)} className="text-xs underline">Copiar Pix copia e cola</button>}
              <p className="mt-2 flex items-center justify-center gap-2 text-sm">{charge.status === 'needs_check' ? <span className="text-amber-200">Confira o resultado no visor da maquininha. Se aprovou lá, aguarde a confirmação; se não, cancele.</span>
                : ['failed', 'expired', 'cancelled'].includes(charge.status) ? <span className="text-red-300">{charge.status === 'failed' ? 'Pagamento recusado.' : charge.status === 'expired' ? 'Cobrança expirou.' : 'Cobrança cancelada.'}</span>
                  : <><Loader2 size={16} className="animate-spin" /> Aguardando confirmação do Mercado Pago…</>}</p>
              {['failed', 'expired', 'cancelled', 'refunded'].includes(charge.status)
                ? <button type="button" onClick={() => setCharge(null)} className="btn-ghost mt-3 w-full border-white/20">Escolher outra forma</button>
                : <button type="button" onClick={() => void cancelCharge()} className="btn-ghost mt-3 w-full border-white/20">Cancelar cobrança</button>}
            </div>
          ) : <>
            <label className="block text-sm text-neutral-300">Valor (vazio = {brl(remaining)})<input inputMode="decimal" value={amount} onChange={(e) => setAmount(e.target.value.replace(/[^\d,]/g, ''))}
              onKeyDown={(e) => { if (e.key === 'Enter') { e.preventDefault(); void add() } }} placeholder={brl(remaining)} className="field mt-1 text-xl text-ink dark:text-paper" /></label>
            {(method === 'credit' || method === 'debit') && <label className="block text-sm text-neutral-300">Código de autorização (comprovante da maquininha)<input value={auth} onChange={(e) => setAuth(e.target.value.slice(0, 40))} className="field mt-1 text-ink dark:text-paper" /></label>}
            {(method === 'credit' || cfg?.confirm === 'receivable') && <label className="block text-sm text-neutral-300">Parcelas<input inputMode="numeric" value={inst} onChange={(e) => setInst(e.target.value.replace(/\D/g, ''))} className="field mt-1 text-ink dark:text-paper" /></label>}
            {cfg?.confirm === 'receivable' && <label className="block text-sm text-neutral-300">Primeiro vencimento<input type="date" min={today()} value={due} onChange={(e) => setDue(e.target.value)} className="field mt-1 text-ink dark:text-paper" /></label>}
            {method === 'pix_mp' && <label className="block text-sm text-neutral-300">E-mail de quem paga (exigido pelo Mercado Pago)<input type="email" value={email} onChange={(e) => setEmail(e.target.value)} className="field mt-1 text-ink dark:text-paper" /></label>}
            {method === 'point' && <div className="flex gap-2 text-sm">{([['credit_card', 'Crédito'], ['debit_card', 'Débito'], ['qr', 'Pix na maquininha']] as const).map(([k, l]) =>
              <button type="button" key={k} aria-pressed={cardType === k} onClick={() => setCardType(k)} className={`chip min-h-11 ${cardType === k ? 'border-brand bg-brand text-ink' : 'border-white/20 bg-transparent text-paper'}`}>{l}</button>)}</div>}
            {method === 'voucher' && <div className="flex gap-2"><input aria-label="Código do vale" value={code} onChange={(e) => { setCode(e.target.value.toUpperCase().replace(/[^A-Z0-9]/g, '')); setVoucher(null) }} placeholder="Código do vale" className="field text-ink dark:text-paper" />
              <button type="button" onClick={() => void checkVoucher()} disabled={code.length < 4} className="btn-ghost border-white/20">Conferir</button></div>}
            {voucher && method === 'voucher' && <p className="text-sm">Saldo do vale: <b>{brl(voucher.balance_cents)}</b></p>}
            <button type="button" onClick={() => void add()} disabled={(remaining <= 0 && method !== 'cash') || (method === 'pix_mp' && !email)} className="btn-ghost w-full border-white/20"><Plus size={18} /> {cfg?.confirm === 'api' ? 'Gerar cobrança' : 'Lançar pagamento'}</button>
            <p className="text-xs text-neutral-400">{cfg?.confirm === 'api' ? 'Só entra na venda quando o Mercado Pago confirmar o pagamento.' : 'Cartão e Pix são conferidos por você na maquininha ou no banco — comprovante mostrado pelo cliente não confirma pagamento.'}</p>
          </>}
          <ErrorNote error={err} />
        </div>
        <div className="flex flex-col rounded-xl bg-white/5 p-4">
          <ul className="flex-1 space-y-2">{pays.map((p, i) => (
            <li key={i} className="flex items-center gap-2"><span className="flex-1">{snap.methods[p.method]?.label}{p.installments && p.installments > 1 ? ` ${p.installments}x` : ''}{p.charge_id ? ' ✓ confirmado' : ''}</span><b>{brl(p.amount_cents)}</b>
              <button type="button" onClick={() => removePay(i)} aria-label="Remover pagamento" className="rounded p-1 hover:bg-white/10"><Trash2 size={16} /></button></li>
          ))}{!pays.length && <li className="text-sm text-neutral-400">Nenhum pagamento lançado.</li>}</ul>
          <div className="mt-3 space-y-1 border-t border-white/10 pt-3 text-lg">
            <p className="flex justify-between"><span>Total</span><b>{brl(total)}</b></p>
            <p className="flex justify-between"><span>Falta</span><b className={remaining > 0 ? 'text-brand' : ''}>{brl(remaining)}</b></p>
            {!!st?.change_cents && <p className="flex justify-between text-2xl"><span>Troco</span><b className="text-brand">{brl(st.change_cents)}</b></p>}
          </div>
          <ErrorNote error={error} />
          <button type="button" onClick={() => onConfirm(pays)} disabled={busy || !st || remaining > 0 || !!charge} className="btn-primary mt-3 w-full text-lg">{busy ? <Loader2 className="animate-spin" /> : 'Concluir venda'}</button>
        </div>
      </div>
    </Modal>
  )
}

/** Cliente: busca (nome ou telefone) e cadastro rápido. Precisa de internet. */
export function CustomerModal({ id, online, onClose, onPick }: { id: number; online: boolean; onClose: () => void; onPick: (c: { id: number; name: string } | null) => void }) {
  const [q, setQ] = useState('')
  const [list, setList] = useState<{ id: number; name: string; phone_end: string | null }[]>([])
  const [form, setForm] = useState<{ name: string; phone: string } | null>(null)
  const [err, setErr] = useState<unknown>(null)
  useEffect(() => {
    if (!online || q.trim().length < 2) { setList([]); return }
    const t = setTimeout(() => { api<{ data: typeof list }>(`/marceneiro/painel/${id}/pdv/clientes?q=${encodeURIComponent(q)}`).then((r) => setList(r.data)).catch(setErr) }, 250)
    return () => clearTimeout(t)
  }, [q, id, online])
  const create = async () => {
    if (!form) return
    try { const r = await api<{ data: { id: number; name: string } }>(`/marceneiro/painel/${id}/pdv/clientes`, { method: 'POST', body: { name: form.name, phone: form.phone || null } }); onPick(r.data) } catch (e) { setErr(e) }
  }
  return (
    <Modal title="Cliente" onClose={onClose}>
      {!online ? <p className="text-sm">Sem internet não dá para buscar cliente. Venda sem cliente (consumidor) ou espere a conexão voltar.</p> : <>
        <input autoFocus value={q} onChange={(e) => setQ(e.target.value)} placeholder="Nome ou telefone" className="field text-ink dark:text-paper" />
        <ul className="mt-2 max-h-72 overflow-y-auto">{list.map((c) => <li key={c.id}><button type="button" onClick={() => onPick(c)} className="flex min-h-12 w-full items-center rounded-xl px-3 text-left hover:bg-white/10">
          {c.name}{c.phone_end && <span className="ml-auto text-sm text-neutral-400">tel. …{c.phone_end}</span>}</button></li>)}</ul>
        {form ? <form onSubmit={(e) => { e.preventDefault(); void create() }} className="mt-3 space-y-2">
          <input required minLength={2} value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} placeholder="Nome" className="field text-ink dark:text-paper" />
          <input value={form.phone} onChange={(e) => setForm({ ...form, phone: e.target.value })} inputMode="tel" placeholder="Telefone (opcional)" className="field text-ink dark:text-paper" />
          <button className="btn-primary w-full">Cadastrar e usar</button></form>
          : <button type="button" onClick={() => setForm({ name: q, phone: '' })} className="btn-ghost mt-3 w-full border-white/20"><Plus size={18} /> Cadastro rápido</button>}
        <ErrorNote error={err} />
      </>}
      <button type="button" onClick={() => onPick(null)} className="mt-3 w-full text-sm text-neutral-400 underline">Venda sem cliente (consumidor)</button>
    </Modal>
  )
}

/** Leitura de código pela câmera (BarcodeDetector do navegador, quando existir). */
type Detector = { detect: (v: HTMLVideoElement) => Promise<{ rawValue: string }[]> }
export const hasCamera = () => typeof window !== 'undefined' && 'BarcodeDetector' in window && !!navigator.mediaDevices?.getUserMedia
export function CameraModal({ onClose, onCode }: { onClose: () => void; onCode: (c: string) => void }) {
  const video = useRef<HTMLVideoElement>(null)
  const [err, setErr] = useState<string | null>(null)
  useEffect(() => {
    let stream: MediaStream | null = null
    let stop = false
    const Ctor = (window as unknown as { BarcodeDetector: new (o: { formats: string[] }) => Detector }).BarcodeDetector
    const det = new Ctor({ formats: ['ean_13', 'ean_8', 'code_128', 'qr_code', 'upc_a'] })
    navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } }).then(async (s) => {
      stream = s
      if (!video.current) return
      video.current.srcObject = s
      await video.current.play()
      const loop = async () => {
        if (stop || !video.current) return
        try { const r = await det.detect(video.current); if (r[0]?.rawValue) { onCode(r[0].rawValue); return } } catch { /* quadro ruim */ }
        setTimeout(() => { void loop() }, 200)
      }
      void loop()
    }).catch(() => setErr('Não foi possível usar a câmera. Confira a permissão do navegador.'))
    return () => { stop = true; stream?.getTracks().forEach((t) => t.stop()) }
  }, [onCode])
  return (
    <Modal title="Ler código pela câmera" onClose={onClose}>
      {err ? <p>{err}</p> : <video ref={video} playsInline muted className="aspect-video w-full rounded-xl bg-black" />}
      <p className="mt-2 flex items-center gap-1 text-sm text-neutral-400"><Camera size={14} /> Aponte para o código de barras ou QR da etiqueta.</p>
    </Modal>
  )
}

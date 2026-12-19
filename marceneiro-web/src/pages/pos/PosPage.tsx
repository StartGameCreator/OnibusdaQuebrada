import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import { Link, useParams } from 'react-router'
import { ArrowLeft, Camera, CloudOff, DraftingCompass, Expand, Layers, Minus, Pause, Play, Plus, Printer, RefreshCw, ScanLine, Search, Trash2, User, Wallet } from 'lucide-react'
import { api, ApiError } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { brl, can, fold, moneyInput, parseMoney } from '@/lib'
import { ErrorNote } from '@/components/Bits'
import { kvGet, kvSet, queueAdd, queueAll, queueDel, uuid, type QueuedSale } from './posDb'
import { cutPiece, line, milli, PricingError, scaleLabel, totals } from './pricing'
import { CameraModal, CustomerModal, CutModal, hasCamera, Modal, PaymentModal } from './PosModals'
import { Receipt } from './Receipt'
import type { CartItem, PayLine, PosProduct, SaleResult, Snapshot } from './types'

type Cart = { client_uuid: string; items: CartItem[]; customer: { id: number; name: string } | null; seller_user_id: number | null; price_table_id: number | null; discount: string; surcharge: string; notes: string }
const emptyCart = (table: number | null = null): Cart => ({ client_uuid: uuid(), items: [], customer: null, seller_user_id: null, price_table_id: table, discount: '', surcharge: '', notes: '' })

/** Tela cheia do PDV (ADR-074): toque e teclado, leitor USB, balança por etiqueta, câmera, cupom e venda sem internet. */
export function PosPage() {
  const { id: idParam } = useParams()
  const id = Number(idParam)
  const token = useAuthStore((s) => s.token)
  const [snap, setSnap] = useState<Snapshot | null>(null)
  const [snapErr, setSnapErr] = useState<unknown>(null)
  const [online, setOnline] = useState(navigator.onLine)
  const [registerId, setRegisterId] = useState<number | null>(() => Number(localStorage.getItem(`mc-pdv-reg-${idParam}`)) || null)
  const [cart, setCart] = useState<Cart>(emptyCart())
  const [q, setQ] = useState('')
  const [cat, setCat] = useState<string | null>(null)
  const [tab, setTab] = useState<'products' | 'offcuts'>('products')
  const [modal, setModal] = useState<null | 'pay' | 'customer' | 'camera' | 'suspended' | 'queue' | 'custom' | { cut: PosProduct }>(null)
  const [busy, setBusy] = useState(false)
  const [err, setErr] = useState<unknown>(null)
  const [note, setNote] = useState<string | null>(null)
  const [done, setDone] = useState<SaleResult | null>(null)
  const [queue, setQueue] = useState<QueuedSale[]>([])
  const search = useRef<HTMLInputElement>(null)

  // ---------------------------------------------------------------- catálogo (local primeiro, depois rede)
  const loadSnap = useCallback(async () => {
    try {
      const r = await api<{ data: Snapshot }>(`/marceneiro/painel/${id}/pdv/catalogo`)
      setSnap(r.data); setSnapErr(null); void kvSet(`snap:${id}`, r.data)
    } catch (e) {
      if (e instanceof ApiError) setSnapErr(e)
      else setOnline(false)
    }
  }, [id])
  useEffect(() => {
    void kvGet<Snapshot>(`snap:${id}`).then((s) => { if (s) setSnap((cur) => cur ?? s) })
    void kvGet<Cart>(`cart:${id}`).then((c) => { if (c?.items?.length) setCart(c) })
    if (token) void loadSnap()
  }, [id, token, loadSnap])
  useEffect(() => { void kvSet(`cart:${id}`, cart) }, [cart, id])
  useEffect(() => {
    const on = () => { setOnline(true); void loadSnap(); void sync() }
    const off = () => setOnline(false)
    window.addEventListener('online', on); window.addEventListener('offline', off)
    return () => { window.removeEventListener('online', on); window.removeEventListener('offline', off) }
  })

  // ---------------------------------------------------------------- fila offline
  const refreshQueue = useCallback(async () => setQueue((await queueAll()).filter((x) => x.workshop_id === id)), [id])
  const syncing = useRef(false)
  const sync = useCallback(async () => {
    if (syncing.current || !navigator.onLine) return
    const list = (await queueAll()).filter((x) => x.workshop_id === id)
    if (!list.length) return
    syncing.current = true
    try {
      const r = await api<{ data: { client_uuid: string; ok: boolean; code?: string; error?: string; retry?: boolean; warnings?: string[] }[] }>(`/marceneiro/painel/${id}/pdv/sincronizar`, { method: 'POST', body: { sales: list.slice(0, 50).map((x) => x.body) } })
      for (const res of r.data) {
        if (res.ok) await queueDel(res.client_uuid)
        else { const it = list.find((x) => x.client_uuid === res.client_uuid); if (it) await queueAdd({ ...it, error: res.error ?? 'Erro ao sincronizar.' }) }
      }
      const okN = r.data.filter((x) => x.ok).length
      if (okN) setNote(`${okN} venda(s) feita(s) sem internet sincronizada(s).${r.data.some((x) => x.warnings?.length) ? ' Há avisos para conferir em Vendas do balcão.' : ''}`)
    } catch { /* sem rede de novo: tenta depois */ } finally { syncing.current = false; void refreshQueue() }
  }, [id, refreshQueue])
  useEffect(() => { void refreshQueue(); void sync(); const t = setInterval(() => { void sync() }, 20000); return () => clearInterval(t) }, [sync, refreshQueue])

  // ---------------------------------------------------------------- caixa
  const registers = snap?.registers.filter((r) => r.active) ?? []
  const register = registers.find((r) => r.id === registerId) ?? (registers.length === 1 ? registers[0] : undefined)
  useEffect(() => { if (register) localStorage.setItem(`mc-pdv-reg-${idParam}`, String(register.id)) }, [register, idParam])
  const perms = snap?.me.permissions ?? []
  const [opening, setOpening] = useState('')
  const openCash = async () => {
    if (!register) return
    setBusy(true); setErr(null)
    try { await api(`/marceneiro/painel/${id}/pdv/caixas/${register.id}/abrir`, { method: 'POST', body: { opening_cents: parseMoney(opening) ?? 0 } }); await loadSnap() } catch (e) { setErr(e) } finally { setBusy(false) }
  }

  // ---------------------------------------------------------------- preço e carrinho
  const productById = useMemo(() => new Map((snap?.products ?? []).map((p) => [p.id, p])), [snap])
  const priceOf = useCallback((p: PosProduct, table: number | null) => (table != null && p.prices[String(table)] != null ? p.prices[String(table)] : p.price_cents), [])
  const defaultTable = snap?.tables.find((t) => t.is_default)?.id ?? null
  useEffect(() => { if (snap && cart.price_table_id == null && defaultTable != null && !cart.items.length) setCart((c) => ({ ...c, price_table_id: defaultTable })) }, [snap, defaultTable, cart.price_table_id, cart.items.length])

  const lineOf = useCallback((it: CartItem) => {
    if (it.kind === 'cut_piece' && it.cut && !it.overridden) {
      const p = productById.get(it.product_id ?? 0)
      const mat = snap?.materials.find((m) => m.id === p?.material_id)
      const gross = cutPiece({ ...it.cut, sheet_length_mm: mat?.sheet_length_mm ?? 0, sheet_width_mm: mat?.sheet_width_mm ?? 0, grain: mat?.grain, price_sheet_cents: p ? priceOf(p, cart.price_table_id) : 0,
        price_m2_cents: p?.price_m2_cents, edge_price_m_cents: snap?.settings.edge_price_m_cents, edge_waste_pct: snap?.settings.edge_waste_pct, cut_price_cents: snap?.settings.cut_price_cents }).total_cents
      if (it.discount_cents > gross) throw new PricingError('Desconto maior que o item.')
      return { gross_cents: gross, discount_cents: it.discount_cents, total_cents: gross - it.discount_cents }
    }
    if (it.kind === 'cut_piece') return { gross_cents: it.unit_price_cents, discount_cents: it.discount_cents, total_cents: it.unit_price_cents - it.discount_cents }
    return line(milli(it.quantity), it.unit_price_cents, it.discount_cents)
  }, [productById, snap, priceOf, cart.price_table_id])
  const calc = useMemo(() => {
    try {
      const lines = cart.items.map(lineOf)
      return { lines, t: totals(lines, parseMoney(cart.discount) ?? 0, parseMoney(cart.surcharge) ?? 0), error: null as string | null }
    } catch (e) { return { lines: [], t: null, error: e instanceof Error ? e.message : 'Erro no cálculo.' } }
  }, [cart, lineOf])
  const overLimit = !!calc.t && calc.t.discount_bp > (snap?.settings.discount_limit_bp ?? 0) && (calc.t.item_discount_cents + calc.t.discount_cents) > 0 && !can(perms, 'pos.discount')

  const add = useCallback((p: PosProduct, qty = 1, price?: number) => {
    setCart((c) => {
      const unit = price ?? priceOf(p, c.price_table_id)
      const same = c.items.find((i) => i.kind === 'product' && i.product_id === p.id && !i.overridden && i.unit_price_cents === unit && !p.weighable)
      if (same && qty === 1) return { ...c, items: c.items.map((i) => (i === same ? { ...i, quantity: i.quantity + 1 } : i)) }
      return { ...c, items: [...c.items, { key: uuid(), kind: 'product', product_id: p.id, name: p.name, unit: p.unit, quantity: qty, unit_price_cents: unit, overridden: price !== undefined && price !== priceOf(p, c.price_table_id), discount_cents: 0 }] }
    })
  }, [priceOf])
  const tap = (p: PosProduct) => (p.kind === 'sheet' && p.material_id ? setModal({ cut: p }) : add(p))
  const setItem = (key: string, patch: Partial<CartItem>) => setCart((c) => ({ ...c, items: c.items.map((i) => (i.key === key ? { ...i, ...patch } : i)) }))
  const removeItem = (key: string) => setCart((c) => ({ ...c, items: c.items.filter((i) => i.key !== key) }))
  const changeTable = (t: number | null) => setCart((c) => ({ ...c, price_table_id: t, items: c.items.map((i) => {
    const p = i.product_id ? productById.get(i.product_id) : undefined
    return p && i.kind === 'product' && !i.overridden ? { ...i, unit_price_cents: priceOf(p, t) } : i
  }) }))

  // ---------------------------------------------------------------- código: leitor, balança, QR, câmera
  const handleCode = async (raw: string) => {
    const code = raw.trim()
    if (!code || !snap) return
    setErr(null)
    const s = snap.settings
    const label = scaleLabel(code, s.scale_plu_digits, s.scale_mode)
    if (label) {
      const p = snap.products.find((x) => x.plu === label.plu)
      if (!p) { setNote(`Etiqueta de balança de produto não cadastrado (código ${label.plu}).`); return }
      const price = priceOf(p, cart.price_table_id)
      add(p, label.weight_g != null ? label.weight_g / 1000 : Math.round(((label.price_cents ?? 0) / Math.max(1, price)) * 1000) / 1000)
      return
    }
    const mo = code.match(/^mc:o:(\d+)$/)
    const sb = /^SB-\d+$/i.test(code) ? snap.offcuts.find((x) => x.code?.toUpperCase() === code.toUpperCase()) : undefined
    if (mo || /^SB-\d+$/i.test(code)) { const o = sb ?? snap.offcuts.find((x) => mo && x.id === Number(mo[1])); if (o) addOffcut(o.id); else setNote('Sobra não encontrada ou já vendida.'); return }
    const mp = code.match(/^mc:p:(\d+)$/)
    const p = mp ? productById.get(Number(mp[1])) : snap.products.find((x) => x.barcode === code || x.sku.toLowerCase() === code.toLowerCase())
    if (p) { tap(p); setQ(''); return }
    if (online) {
      try {
        const r = await api<{ data: { type: string; product_id?: number; quantity?: number } }>(`/marceneiro/painel/${id}/pdv/codigo?code=${encodeURIComponent(code)}`)
        const found = r.data.product_id ? productById.get(r.data.product_id) : undefined
        if (found) { add(found, r.data.quantity ?? 1); setQ(''); return }
      } catch { /* cai no aviso abaixo */ }
    }
    setNote(`Nenhum produto com o código ${code}.`)
  }

  // leitor USB funciona como teclado: digitação muito rápida terminada em Enter fora de um campo = leitura
  useEffect(() => {
    let buf = ''
    let last = 0
    const onKey = (e: KeyboardEvent) => {
      const t = e.target as HTMLElement
      const typing = ['INPUT', 'TEXTAREA', 'SELECT'].includes(t.tagName)
      if (e.key === 'F2') { e.preventDefault(); search.current?.focus(); return }
      if (e.key === 'F4') { e.preventDefault(); setModal('customer'); return }
      if (e.key === 'F8') { e.preventDefault(); void suspend(); return }
      if (e.key === 'F9' || (e.ctrlKey && e.key === 'Enter')) { e.preventDefault(); if (cart.items.length && !calc.error && !overLimit) setModal('pay'); return }
      if (typing || modal) return
      const now = Date.now()
      if (now - last > 60) buf = ''
      last = now
      if (e.key === 'Enter' && buf.length >= 6) { void handleCode(buf); buf = ''; return }
      if (e.key.length === 1) buf += e.key
    }
    window.addEventListener('keydown', onKey)
    return () => window.removeEventListener('keydown', onKey)
  })

  // ---------------------------------------------------------------- sobras
  const offcutProduct = (materialId: number) => snap?.products.find((p) => p.kind === 'sheet' && p.material_id === materialId && p.price_m2_cents != null)
  const addOffcut = (oid: number) => {
    const o = snap?.offcuts.find((x) => x.id === oid)
    if (!o) return
    if (cart.items.some((i) => i.offcut_id === oid)) { setNote('Esta sobra já está na venda.'); return }
    const p = offcutProduct(o.material_id)
    const price = p ? Math.floor((o.length_mm * o.width_mm * (p.price_m2_cents ?? 0) + 999_999) / 1_000_000) : null
    if (price == null) { setNote('Cadastre o preço do m² do material desta sobra (produto do tipo chapa).'); return }
    setCart((c) => ({ ...c, items: [...c.items, { key: uuid(), kind: 'offcut', offcut_id: o.id, name: `Sobra ${o.length_mm} × ${o.width_mm} × ${o.thickness_mm} mm`, unit: 'un', quantity: 1, unit_price_cents: price, overridden: false, discount_cents: 0 }] }))
  }

  // ---------------------------------------------------------------- envio
  const body = (payments: PayLine[], offline: boolean) => ({
    client_uuid: cart.client_uuid, register_id: register?.id, customer_id: cart.customer?.id ?? null, seller_user_id: cart.seller_user_id, price_table_id: cart.price_table_id,
    discount_cents: parseMoney(cart.discount) ?? 0, surcharge_cents: parseMoney(cart.surcharge) ?? 0, notes: cart.notes || null, payments,
    ...(offline ? { offline_created_at: new Date().toISOString() } : {}),
    items: cart.items.map((i, n) => {
      const ln = calc.lines[n]
      const base = { kind: i.kind, discount_cents: i.discount_cents }
      // online só manda preço quando foi alterado; offline manda sempre (vale o que o cliente pagou; diferença vira aviso)
      if (i.kind === 'product') return { ...base, product_id: i.product_id, quantity: i.quantity, ...(offline || i.overridden ? { unit_price_cents: i.unit_price_cents } : {}) }
      if (i.kind === 'cut_piece') return i.cut ? { ...base, product_id: i.product_id, cut: i.cut, ...(offline || i.overridden ? { unit_price_cents: ln?.gross_cents } : {}) }
        : { ...base, kind: 'product', product_id: i.product_id, quantity: i.quantity, ...(offline || i.overridden ? { unit_price_cents: i.unit_price_cents } : {}) }
      if (i.kind === 'offcut') return { ...base, offcut_id: i.offcut_id, ...(offline || i.overridden ? { unit_price_cents: i.unit_price_cents } : {}) }
      return { ...base, description: i.name, unit: i.unit, quantity: i.quantity, unit_price_cents: i.unit_price_cents }
    }),
  })
  const localReceipt = (payments: PayLine[]): SaleResult => ({
    code: `OFF-${cart.client_uuid.slice(0, 8).toUpperCase()}`, status: 'completed', total_cents: calc.t?.total_cents ?? 0, gross_cents: calc.t?.gross_cents ?? 0,
    discount_cents: (calc.t?.item_discount_cents ?? 0) + (calc.t?.discount_cents ?? 0), surcharge_cents: calc.t?.surcharge_cents ?? 0,
    paid_cents: payments.reduce((s, p) => s + p.amount_cents, 0), change_cents: Math.max(0, payments.reduce((s, p) => s + p.amount_cents, 0) - (calc.t?.total_cents ?? 0)),
    customer: cart.customer, operator: null, seller: null, completed_at: new Date().toISOString(), pending_sync: true,
    items: cart.items.map((i, n) => ({ description: i.kind === 'cut_piece' && i.cut ? `${i.name} — peça ${i.cut.length_mm} × ${i.cut.width_mm} mm` : i.name, unit: i.kind === 'cut_piece' ? 'peca' : i.unit,
      quantity: i.kind === 'cut_piece' && i.cut ? i.cut.quantity : i.quantity, unit_price_cents: i.kind === 'cut_piece' ? (calc.lines[n]?.gross_cents ?? 0) : i.unit_price_cents,
      discount_cents: i.discount_cents, total_cents: calc.lines[n]?.total_cents ?? 0 })),
    payments: payments.map((p) => ({ method: p.method, label: snap?.methods[p.method]?.label ?? p.method, amount_cents: p.amount_cents, confirmation: 'operator', installments: p.installments ?? 1, auth_code: p.auth_code ?? null })),
    receipt: { company: snap?.company?.legal_name ?? '', trade_name: snap?.company?.trade_name ?? 'Venda de balcão', document: snap?.company?.document ?? null, address: snap?.company?.address ?? null, phone: snap?.company?.phone ?? null, branch: null, register: register?.name ?? null, width: snap?.settings.receipt_width ?? 80,
      header: snap?.settings.receipt_header ?? '', footer: snap?.settings.receipt_footer ?? '', fiscal_notice: 'DOCUMENTO SEM VALOR FISCAL — não substitui nota fiscal.' },
  })
  const finish = (r: SaleResult) => { setDone(r); setModal(null); setCart(emptyCart(defaultTable)); setQ('') }
  const queueOffline = async (payments: PayLine[]) => {
    const offlineOk = payments.every((p) => snap?.methods[p.method]?.offline)
    if (!offlineOk) { setErr(new Error('Sem internet: receba em dinheiro ou na maquininha, ou espere a conexão voltar.')); return }
    await queueAdd({ client_uuid: cart.client_uuid, workshop_id: id, body: body(payments, true), queued_at: new Date().toISOString(), code_hint: `OFF-${cart.client_uuid.slice(0, 8)}`, total_cents: calc.t?.total_cents ?? 0 })
    void refreshQueue()
    finish(localReceipt(payments))
  }
  const pay = async (payments: PayLine[]) => {
    setBusy(true); setErr(null)
    try {
      if (!navigator.onLine) { await queueOffline(payments); return }
      const r = await api<{ data: SaleResult }>(`/marceneiro/painel/${id}/pdv/vendas`, { method: 'POST', body: body(payments, false) })
      finish(r.data)
      void loadSnap()
    } catch (e) {
      if (e instanceof ApiError) setErr(e)
      else { setOnline(false); await queueOffline(payments) } // rede caiu no meio: guarda (o mesmo client_uuid impede duplicar)
    } finally { setBusy(false) }
  }
  const suspend = async () => {
    if (!cart.items.length) return
    if (!navigator.onLine) { setNote('Sem internet: a venda continua guardada neste aparelho. Suspenda quando a conexão voltar.'); return }
    try {
      await api(`/marceneiro/painel/${id}/pdv/vendas/suspender`, { method: 'POST', body: body([], false) })
      setCart(emptyCart(defaultTable)); setNote('Venda suspensa. Retome em “Suspensas”.')
    } catch (e) { setErr(e) }
  }

  // ---------------------------------------------------------------- lista de produtos
  const cats = useMemo(() => [...new Set((snap?.products ?? []).map((p) => p.category).filter(Boolean) as string[])].sort(), [snap])
  const shown = useMemo(() => {
    const t = fold(q.trim())
    return (snap?.products ?? []).filter((p) => (!cat || p.category === cat) && (!t || fold(`${p.name} ${p.sku} ${p.barcode ?? ''} ${p.brand ?? ''}`).includes(t))).slice(0, 120)
  }, [snap, q, cat])

  if (!token) return <div className="grid min-h-screen place-items-center bg-ink p-6 text-paper"><p>Entre na sua conta para usar o PDV. <Link to="/entrar" className="underline">Entrar</Link></p></div>
  if (!snap) return <div className="grid min-h-screen place-items-center bg-ink p-6 text-paper">{snapErr ? <div className="max-w-md space-y-3"><ErrorNote error={snapErr} /><Link to={`/painel/${id}`} className="btn-ghost">Voltar ao painel</Link></div> : <p>Carregando PDV…</p>}</div>

  const needsSession = !register?.session
  return (
    <div className="dark min-h-screen bg-[#0f0f10] text-paper">
      <header className="flex flex-wrap items-center gap-2 border-b border-white/10 px-3 py-2">
        <Link to={`/painel/${id}`} aria-label="Voltar ao painel" className="rounded-lg p-2 hover:bg-white/10"><ArrowLeft size={20} /></Link>
        <b className="text-lg">PDV</b>
        <select aria-label="Caixa" value={register?.id ?? ''} onChange={(e) => setRegisterId(Number(e.target.value))} className="rounded-lg bg-white/10 px-2 py-1.5 text-sm">
          <option value="" disabled>Escolha o caixa</option>{registers.map((r) => <option key={r.id} value={r.id}>{r.name}{r.session ? '' : ' (fechado)'}</option>)}
        </select>
        {register?.session && <span className="text-xs text-neutral-400">aberto por {register.session.opened_by ?? '—'}</span>}
        <span className={`ml-auto flex items-center gap-1 rounded-full px-2 py-1 text-xs font-semibold ${online ? 'bg-ok/20 text-green-300' : 'bg-amber-500/20 text-amber-200'}`}>{online ? 'Online' : <><CloudOff size={14} /> Sem internet</>}</span>
        {!!queue.length && <button type="button" onClick={() => setModal('queue')} className="rounded-full bg-amber-500/20 px-2 py-1 text-xs font-semibold text-amber-200">{queue.length} para sincronizar</button>}
        <button type="button" onClick={() => setModal('suspended')} disabled={!online} className="flex items-center gap-1 rounded-lg px-2 py-1.5 text-sm hover:bg-white/10 disabled:opacity-40"><Pause size={16} /> Suspensas</button>
        <Link to={`/painel/${id}/projetos`} title="Móvel sob medida: descreva, gere o projeto, veja em 3D e faça o orçamento com o motor de engenharia" className="flex items-center gap-1 rounded-lg px-2 py-1.5 text-sm hover:bg-white/10"><DraftingCompass size={16} /> Projeto</Link>
        <Link to={`/painel/${id}/caixa`} className="flex items-center gap-1 rounded-lg px-2 py-1.5 text-sm hover:bg-white/10"><Wallet size={16} /> Caixa</Link>
        <button type="button" onClick={() => void loadSnap()} aria-label="Atualizar catálogo" className="rounded-lg p-2 hover:bg-white/10"><RefreshCw size={16} /></button>
        <button type="button" onClick={() => { void (document.fullscreenElement ? document.exitFullscreen() : document.documentElement.requestFullscreen?.()) }} aria-label="Tela cheia" className="rounded-lg p-2 hover:bg-white/10"><Expand size={16} /></button>
      </header>

      {note && <p role="status" className="mx-3 mt-2 flex items-center gap-2 rounded-xl bg-white/10 px-3 py-2 text-sm">{note}<button type="button" onClick={() => setNote(null)} className="ml-auto text-xs underline">ok</button></p>}

      {needsSession ? (
        <div className="mx-auto mt-16 max-w-sm space-y-3 p-4 text-center">
          <Wallet className="mx-auto" size={40} />
          <h1 className="text-xl font-black">{register ? `${register.name} está fechado` : 'Escolha um caixa'}</h1>
          {register && (can(perms, 'cash.operate') ? <form onSubmit={(e) => { e.preventDefault(); void openCash() }} className="space-y-2">
            <label className="block text-left text-sm text-neutral-300">Dinheiro na gaveta (troco inicial)<input inputMode="decimal" value={opening} onChange={(e) => setOpening(e.target.value.replace(/[^\d,]/g, ''))} placeholder="0,00" className="field mt-1 text-lg" /></label>
            <button className="btn-primary w-full" disabled={busy || !online}>Abrir caixa</button>
            {!online && <p className="text-xs text-neutral-400">Abrir caixa precisa de internet.</p>}
          </form> : <p className="text-sm text-neutral-400">Peça a alguém com permissão de caixa para abrir.</p>)}
          <ErrorNote error={err} />
        </div>
      ) : (
        <div className="grid gap-3 p-3 lg:h-[calc(100vh-56px)] lg:grid-cols-[1fr_420px]">
          {/* ----------------------------------------------- catálogo */}
          <section aria-label="Produtos" className="flex min-h-0 min-w-0 flex-col">
            <form onSubmit={(e) => { e.preventDefault(); void handleCode(q) }} className="flex gap-2">
              <div className="relative flex-1"><Search size={18} className="absolute left-3 top-1/2 -translate-y-1/2 text-neutral-500" />
                <input ref={search} autoFocus value={q} onChange={(e) => setQ(e.target.value)} placeholder="Buscar ou ler código (F2)" aria-label="Buscar produto ou ler código"
                  className="h-12 w-full rounded-xl bg-white/10 pl-10 pr-3 text-base outline-none focus:ring-2 focus:ring-brand" /></div>
              {hasCamera() && <button type="button" onClick={() => setModal('camera')} aria-label="Ler código pela câmera" className="rounded-xl bg-white/10 px-3"><Camera size={20} /></button>}
              <button type="submit" aria-label="Buscar código" className="rounded-xl bg-white/10 px-3"><ScanLine size={20} /></button>
            </form>
            <div className="mt-2 flex gap-1 overflow-x-auto pb-1">
              <button type="button" onClick={() => setTab('products')} aria-pressed={tab === 'products'} className={`chip ${tab === 'products' && !cat ? 'border-brand bg-brand text-ink' : 'border-white/15 bg-transparent text-paper'}`} onDoubleClick={() => setCat(null)}>Todos</button>
              {tab === 'products' && cats.map((c) => <button type="button" key={c} onClick={() => setCat(cat === c ? null : c)} aria-pressed={cat === c} className={`chip ${cat === c ? 'border-brand bg-brand text-ink' : 'border-white/15 bg-transparent text-paper'}`}>{c}</button>)}
              <button type="button" onClick={() => { setTab(tab === 'offcuts' ? 'products' : 'offcuts'); setCat(null) }} aria-pressed={tab === 'offcuts'} className={`chip ${tab === 'offcuts' ? 'border-brand bg-brand text-ink' : 'border-white/15 bg-transparent text-paper'}`}><Layers size={14} /> Sobras ({snap.offcuts.length})</button>
              {can(perms, 'prices.edit') && <button type="button" onClick={() => setModal('custom')} className="chip border-white/15 bg-transparent text-paper"><Plus size={14} /> Item avulso</button>}
            </div>
            <div className="mt-2 grid min-h-0 flex-1 auto-rows-min grid-cols-2 gap-2 overflow-y-auto sm:grid-cols-3 xl:grid-cols-4">
              {tab === 'products' ? shown.map((p) => {
                const price = priceOf(p, cart.price_table_id)
                const out = p.track_stock && (p.stock ?? 0) <= 0
                return (
                  <button type="button" key={p.id} onClick={() => tap(p)} className="flex min-h-24 flex-col rounded-xl bg-white/[0.07] p-3 text-left hover:bg-white/[0.12] active:scale-[0.98]">
                    <span className="line-clamp-2 text-sm font-semibold">{p.name}</span>
                    <span className="mt-auto pt-2 text-lg font-black">{brl(price)}<span className="text-xs font-normal text-neutral-400"> /{snap.units[p.unit]?.toLowerCase() ?? p.unit}</span></span>
                    <span className="text-xs text-neutral-400">{p.kind === 'sheet' && p.material_id ? 'chapa ou peça cortada' : p.sku}{p.track_stock ? ` · ${out ? 'sem estoque' : `estoque ${p.stock}`}` : ''}</span>
                  </button>
                )
              }) : snap.offcuts.map((o) => {
                const p = offcutProduct(o.material_id)
                const mat = snap.materials.find((m) => m.id === o.material_id)
                return (
                  <button type="button" key={o.id} onClick={() => addOffcut(o.id)} className="flex min-h-24 flex-col rounded-xl bg-white/[0.07] p-3 text-left hover:bg-white/[0.12]">
                    <span className="text-sm font-semibold">{o.length_mm} × {o.width_mm} × {o.thickness_mm}</span>
                    <span className="text-xs text-neutral-400">{mat?.name ?? 'Material'}{o.location ? ` · ${o.location}` : ''}</span>
                    <span className="mt-auto pt-2 text-lg font-black">{p ? brl(Math.floor((o.length_mm * o.width_mm * (p.price_m2_cents ?? 0) + 999_999) / 1_000_000)) : 'sem preço'}</span>
                  </button>
                )
              })}
              {tab === 'products' && !shown.length && <p className="col-span-full py-10 text-center text-neutral-400">{snap.products.length ? 'Nada encontrado.' : 'Nenhum produto cadastrado ainda. Cadastre em Produtos e preços.'}</p>}
            </div>
          </section>

          {/* ----------------------------------------------- carrinho */}
          <section id="pdv-cart" aria-label="Venda" className="flex min-h-0 min-w-0 flex-col rounded-2xl bg-white/[0.05] p-3 pb-20 lg:pb-3">
            <div className="flex flex-wrap gap-2">
              <button type="button" onClick={() => setModal('customer')} className="flex min-h-10 flex-1 items-center gap-2 rounded-xl bg-white/10 px-3 text-sm"><User size={16} />{cart.customer?.name ?? 'Consumidor (F4)'}</button>
              {snap.tables.length > 0 && <select aria-label="Tabela de preço" value={cart.price_table_id ?? ''} onChange={(e) => changeTable(e.target.value ? Number(e.target.value) : null)} className="min-h-10 rounded-xl bg-white/10 px-2 text-sm">
                <option value="">Preço base</option>{snap.tables.map((t) => <option key={t.id} value={t.id}>{t.name}</option>)}</select>}
              {snap.sellers.length > 1 && <select aria-label="Vendedor" value={cart.seller_user_id ?? ''} onChange={(e) => setCart({ ...cart, seller_user_id: e.target.value ? Number(e.target.value) : null })} className="min-h-10 rounded-xl bg-white/10 px-2 text-sm">
                <option value="">Vendedor: eu</option>{snap.sellers.map((s) => <option key={s.user_id} value={s.user_id}>{s.name}</option>)}</select>}
            </div>
            <ul className="mt-2 min-h-32 flex-1 divide-y divide-white/10 overflow-y-auto">
              {cart.items.map((i, n) => {
                const ln = calc.lines[n]
                const step = i.unit === 'un' || i.unit === 'peca' || i.unit === 'chapa' || i.unit === 'kit' ? 1 : 0.1
                return (
                  <li key={i.key} className="py-2">
                    <div className="flex items-start gap-2">
                      <p className="flex-1 text-sm font-semibold">{i.kind === 'cut_piece' && i.cut ? `${i.name} — ${i.cut.length_mm} × ${i.cut.width_mm} mm` : i.name}
                        {i.kind === 'cut_piece' && i.cut && <span className="block text-xs font-normal text-neutral-400">{i.cut.quantity} peça(s) · fita {i.cut.edges_long}L/{i.cut.edges_short}C</span>}</p>
                      <b className="tabular-nums">{ln ? brl(ln.total_cents) : '—'}</b>
                      <button type="button" onClick={() => removeItem(i.key)} aria-label={`Remover ${i.name}`} className="rounded p-1 text-neutral-400 hover:bg-white/10"><Trash2 size={16} /></button>
                    </div>
                    <div className="mt-1 flex flex-wrap items-center gap-2 text-xs text-neutral-300">
                      {i.kind !== 'cut_piece' && i.kind !== 'offcut' && <>
                        <button type="button" onClick={() => setItem(i.key, { quantity: Math.max(step, Math.round((i.quantity - step) * 1000) / 1000) })} aria-label="Menos" className="rounded-lg bg-white/10 p-1.5"><Minus size={14} /></button>
                        <input aria-label={`Quantidade de ${i.name}`} inputMode="decimal" value={String(i.quantity).replace('.', ',')} onChange={(e) => { const v = Number(e.target.value.replace(',', '.')); if (v > 0) setItem(i.key, { quantity: v }) }}
                          className="w-16 rounded-lg bg-white/10 px-2 py-1 text-center text-sm" />
                        <button type="button" onClick={() => setItem(i.key, { quantity: Math.round((i.quantity + step) * 1000) / 1000 })} aria-label="Mais" className="rounded-lg bg-white/10 p-1.5"><Plus size={14} /></button>
                        <span>{snap.units[i.unit]?.toLowerCase() ?? i.unit} × {brl(i.unit_price_cents)}</span></>}
                      <label className="ml-auto flex items-center gap-1">desc.
                        <input aria-label={`Desconto em ${i.name}`} inputMode="decimal" defaultValue={i.discount_cents ? moneyInput(i.discount_cents) : ''} onBlur={(e) => setItem(i.key, { discount_cents: parseMoney(e.target.value) ?? 0 })}
                          className="w-20 rounded-lg bg-white/10 px-2 py-1 text-right text-sm" placeholder="0,00" /></label>
                      {can(perms, 'prices.edit') && i.kind !== 'cut_piece' && <label className="flex items-center gap-1">preço
                        <input aria-label={`Preço de ${i.name}`} inputMode="decimal" defaultValue={moneyInput(i.unit_price_cents)} onBlur={(e) => { const v = parseMoney(e.target.value); if (v != null && v !== i.unit_price_cents) setItem(i.key, { unit_price_cents: v, overridden: true }) }}
                          className="w-20 rounded-lg bg-white/10 px-2 py-1 text-right text-sm" /></label>}
                    </div>
                  </li>
                )
              })}
              {!cart.items.length && <li className="py-12 text-center text-sm text-neutral-500">Toque num produto ou leia o código de barras.</li>}
            </ul>
            <div className="mt-2 grid grid-cols-2 gap-2 text-sm">
              <label className="text-neutral-400">Desconto geral<input inputMode="decimal" value={cart.discount} onChange={(e) => setCart({ ...cart, discount: e.target.value.replace(/[^\d,]/g, '') })} placeholder="0,00" className="mt-0.5 h-10 w-full rounded-lg bg-white/10 px-2 text-right text-paper" /></label>
              <label className="text-neutral-400">Acréscimo<input inputMode="decimal" value={cart.surcharge} onChange={(e) => setCart({ ...cart, surcharge: e.target.value.replace(/[^\d,]/g, '') })} placeholder="0,00" className="mt-0.5 h-10 w-full rounded-lg bg-white/10 px-2 text-right text-paper" /></label>
            </div>
            {calc.error && <p className="mt-2 rounded-lg bg-alert/20 p-2 text-sm">{calc.error}</p>}
            {overLimit && <p className="mt-2 rounded-lg bg-amber-500/20 p-2 text-sm">Desconto acima do limite ({(snap.settings.discount_limit_bp / 100).toLocaleString('pt-BR')}%). Peça a alguém com permissão.</p>}
            <div className="mt-2 space-y-0.5 border-t border-white/10 pt-2 text-sm">
              {!!calc.t && (calc.t.item_discount_cents + calc.t.discount_cents) > 0 && <p className="flex justify-between text-neutral-300"><span>Descontos</span><span>−{brl(calc.t.item_discount_cents + calc.t.discount_cents)}</span></p>}
              <p className="flex items-end justify-between"><span className="text-neutral-300">Total</span><b className="text-4xl tabular-nums">{brl(calc.t?.total_cents ?? 0)}</b></p>
            </div>
            <div className="mt-3 grid grid-cols-[auto_auto_1fr] gap-2">
              <button type="button" onClick={() => { if (!cart.items.length || confirm('Limpar a venda?')) setCart(emptyCart(defaultTable)) }} aria-label="Limpar venda" className="btn-ghost border-white/15 px-3"><Trash2 size={18} /></button>
              <button type="button" onClick={() => void suspend()} disabled={!cart.items.length} className="btn-ghost border-white/15 px-3" title="Suspender (F8)"><Pause size={18} /></button>
              <button type="button" onClick={() => setModal('pay')} disabled={!cart.items.length || !!calc.error || overLimit} className="btn-primary text-lg">Receber (F9)</button>
            </div>
            <ErrorNote error={err} />
          </section>
        </div>
      )}

      {!needsSession && !!cart.items.length && (
        <div className="fixed inset-x-0 bottom-0 z-40 flex items-center gap-3 border-t border-white/10 bg-[#0f0f10]/95 p-3 backdrop-blur lg:hidden">
          <a href="#pdv-cart" className="text-sm underline">{cart.items.length} item(ns)</a>
          <b className="ml-auto text-xl tabular-nums">{brl(calc.t?.total_cents ?? 0)}</b>
          <button type="button" onClick={() => setModal('pay')} disabled={!!calc.error || overLimit} className="btn-primary min-h-11 px-4">Receber</button>
        </div>
      )}

      {/* ----------------------------------------------- modais */}
      {modal && typeof modal === 'object' && 'cut' in modal && (
        <CutModal product={modal.cut} snap={snap} tablePrice={priceOf(modal.cut, cart.price_table_id)} onClose={() => setModal(null)} onAdd={(c) => {
          const p = modal.cut
          if (c) setCart((x) => ({ ...x, items: [...x.items, { key: uuid(), kind: 'cut_piece', product_id: p.id, name: p.name, unit: 'peca', quantity: c.quantity, unit_price_cents: 0, overridden: false, discount_cents: 0, cut: c }] }))
          else add(p)
          setModal(null)
        }} />
      )}
      {modal === 'pay' && calc.t && register && <PaymentModal total={calc.t.total_cents} snap={snap} online={online} hasCustomer={!!cart.customer} busy={busy} error={err} ctx={{ id, saleUuid: cart.client_uuid, registerId: register.id, customerId: cart.customer?.id ?? null }} onClose={() => { setModal(null); setErr(null) }} onConfirm={(p) => void pay(p)} />}
      {modal === 'customer' && <CustomerModal id={id} online={online} onClose={() => setModal(null)} onPick={(c) => { setCart({ ...cart, customer: c }); setModal(null) }} />}
      {modal === 'camera' && <CameraModal onClose={() => setModal(null)} onCode={(c) => { setModal(null); void handleCode(c) }} />}
      {modal === 'custom' && <CustomItemModal units={snap.units} onClose={() => setModal(null)} onAdd={(it) => { setCart((x) => ({ ...x, items: [...x.items, it] })); setModal(null) }} />}
      {modal === 'suspended' && <SuspendedModal id={id} onClose={() => setModal(null)} onResume={(s) => {
        const items: CartItem[] = (s.draft?.items ?? []).map((it) => {
          const p = it.product_id ? productById.get(it.product_id) : undefined
          const o = it.offcut_id ? snap.offcuts.find((x) => x.id === it.offcut_id) : undefined
          return { key: uuid(), kind: it.kind, product_id: it.product_id, offcut_id: it.offcut_id, name: p?.name ?? it.description ?? (o ? `Sobra ${o.length_mm} × ${o.width_mm}` : 'Item'), unit: p?.unit ?? it.unit ?? 'un',
            quantity: Number(it.quantity ?? it.cut?.quantity ?? 1), unit_price_cents: it.unit_price_cents ?? (p ? priceOf(p, s.draft?.price_table_id ?? null) : 0), overridden: it.unit_price_cents != null && it.kind !== 'custom',
            discount_cents: it.discount_cents ?? 0, cut: it.cut }
        })
        setCart({ client_uuid: s.client_uuid, items, customer: s.customer, seller_user_id: s.draft?.seller_user_id ?? null, price_table_id: s.draft?.price_table_id ?? null,
          discount: s.draft?.discount_cents ? moneyInput(s.draft.discount_cents) : '', surcharge: s.draft?.surcharge_cents ? moneyInput(s.draft.surcharge_cents) : '', notes: s.draft?.notes ?? '' })
        setModal(null)
      }} />}
      {modal === 'queue' && <Modal title="Vendas feitas sem internet" onClose={() => setModal(null)}>
        <ul className="space-y-2">{queue.map((x) => <li key={x.client_uuid} className="rounded-xl bg-white/5 p-3 text-sm">
          <p className="flex justify-between"><b>{x.code_hint}</b><span>{brl(x.total_cents)}</span></p>
          <p className="text-xs text-neutral-400">{new Date(x.queued_at).toLocaleString('pt-BR')}</p>
          {x.error && <p className="mt-1 text-amber-200">{x.error}</p>}
          {x.error && <button type="button" onClick={() => { if (confirm('Descartar esta venda da fila? Ela não vai para o sistema.')) void queueDel(x.client_uuid).then(refreshQueue) }} className="mt-1 text-xs underline">Descartar</button>}
        </li>)}</ul>
        <button type="button" onClick={() => void sync()} disabled={!online} className="btn-primary mt-3 w-full">Sincronizar agora</button>
      </Modal>}
      {done && <Modal title={done.pending_sync ? 'Venda guardada (sem internet)' : `Venda ${done.code} concluída`} onClose={() => { setDone(null); search.current?.focus() }}>
        {done.change_cents > 0 && <p className="mb-3 rounded-xl bg-brand p-4 text-center text-3xl font-black text-ink">Troco {brl(done.change_cents)}</p>}
        {done.pending_sync && <p className="mb-3 rounded-xl bg-amber-500/20 p-3 text-sm">Sobe para o sistema quando a internet voltar. Pagamento conferido por você — não é confirmação eletrônica.</p>}
        <div className="max-h-[50vh] overflow-y-auto rounded-xl bg-white p-2"><Receipt sale={done} width={done.receipt?.width ?? snap.settings.receipt_width} /></div>
        <div className="mt-3 grid grid-cols-2 gap-2">
          <button type="button" onClick={() => window.print()} className="btn-ghost border-white/20"><Printer size={18} /> Imprimir</button>
          <button type="button" autoFocus onClick={() => { setDone(null); search.current?.focus() }} className="btn-primary"><Play size={18} /> Nova venda</button>
        </div>
      </Modal>}
    </div>
  )
}

function CustomItemModal({ units, onClose, onAdd }: { units: Record<string, string>; onClose: () => void; onAdd: (i: CartItem) => void }) {
  const [f, setF] = useState({ name: '', unit: 'un', quantity: '1', price: '' })
  return (
    <Modal title="Item avulso" onClose={onClose}>
      <form onSubmit={(e) => { e.preventDefault(); const p = parseMoney(f.price); const qn = Number(f.quantity.replace(',', '.')); if (p != null && qn > 0) onAdd({ key: uuid(), kind: 'custom', name: f.name, unit: f.unit, quantity: qn, unit_price_cents: p, overridden: true, discount_cents: 0 }) }} className="space-y-2">
        <input required autoFocus maxLength={200} value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} placeholder="Descrição (ex.: serviço de furação)" className="field" />
        <div className="grid grid-cols-3 gap-2">
          <select aria-label="Unidade" value={f.unit} onChange={(e) => setF({ ...f, unit: e.target.value })} className="field">{Object.entries(units).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select>
          <input aria-label="Quantidade" inputMode="decimal" value={f.quantity} onChange={(e) => setF({ ...f, quantity: e.target.value })} className="field" />
          <input aria-label="Preço unitário" required inputMode="decimal" value={f.price} onChange={(e) => setF({ ...f, price: e.target.value.replace(/[^\d,]/g, '') })} placeholder="Preço" className="field" />
        </div>
        <button className="btn-primary w-full">Adicionar</button>
      </form>
    </Modal>
  )
}

type Draft = { items?: { kind: CartItem['kind']; product_id?: number; offcut_id?: number; quantity?: number; unit_price_cents?: number; discount_cents?: number; description?: string; unit?: string; cut?: CartItem['cut'] }[]
  discount_cents?: number; surcharge_cents?: number; customer_id?: number; seller_user_id?: number; price_table_id?: number; notes?: string }
type Suspended = { id: number; code: string; client_uuid: string; total_cents: number; created_at: string; customer: { id: number; name: string } | null; draft?: Draft | null }

function SuspendedModal({ id, onClose, onResume }: { id: number; onClose: () => void; onResume: (s: Suspended) => void }) {
  const [list, setList] = useState<Suspended[] | null>(null)
  const [err, setErr] = useState<unknown>(null)
  const load = useCallback(() => { api<{ data: Suspended[] }>(`/marceneiro/painel/${id}/pdv/vendas?status=suspended`).then((r) => setList(r.data)).catch(setErr) }, [id])
  useEffect(load, [load])
  const open = async (s: Suspended) => { try { const r = await api<{ data: Suspended }>(`/marceneiro/painel/${id}/pdv/vendas/${s.id}`); onResume(r.data) } catch (e) { setErr(e) } }
  return (
    <Modal title="Vendas suspensas" onClose={onClose}>
      <ErrorNote error={err} />
      {!list ? <p>Carregando…</p> : !list.length ? <p className="text-sm text-neutral-400">Nenhuma venda suspensa.</p> : <ul className="space-y-2">{list.map((s) => (
        <li key={s.id} className="flex items-center gap-2 rounded-xl bg-white/5 p-3">
          <div className="flex-1"><b>{s.code}</b> · {brl(s.total_cents)}<p className="text-xs text-neutral-400">{s.customer?.name ?? 'Consumidor'} · {new Date(s.created_at).toLocaleString('pt-BR')}</p></div>
          <button type="button" onClick={() => void open(s)} className="btn-primary min-h-10 px-3 text-sm">Retomar</button>
          <button type="button" onClick={() => { if (confirm('Descartar esta venda suspensa?')) void api(`/marceneiro/painel/${id}/pdv/vendas/${s.id}`, { method: 'DELETE' }).then(load).catch(setErr) }} aria-label="Descartar" className="rounded-lg p-2 hover:bg-white/10"><Trash2 size={16} /></button>
        </li>
      ))}</ul>}
    </Modal>
  )
}

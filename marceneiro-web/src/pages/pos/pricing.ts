/**
 * Espelho em TypeScript de Engine/PosPricing.php e Engine/Barcode.php (ADR-074) — para o PDV mostrar preço
 * na hora e funcionar sem internet. O servidor SEMPRE recalcula; aqui é só prévia. Mesmas regras de arredondamento.
 * Conferido contra os mesmos casos de tests/Marcenaria/erp_pos_cases.php (scripts/pos-pricing-check.mjs).
 */
export class PricingError extends Error {}

const idiv = (a: number, b: number) => Math.floor(a / b)

export function milli(q: number | string): number {
  const s = typeof q === 'string' ? q.trim().replace(',', '.') : String(q)
  if (s === '' || isNaN(Number(s))) throw new PricingError('Quantidade inválida.')
  return Math.round(Number(s) * 1000)
}

export function line(qtyMilli: number, unitCents: number, discountCents = 0) {
  if (qtyMilli <= 0 || unitCents < 0 || discountCents < 0) throw new PricingError('Quantidade, preço ou desconto inválido.')
  const gross = idiv(qtyMilli * unitCents + 500, 1000)
  if (discountCents > gross) throw new PricingError('O desconto não pode passar do valor do item.')
  return { gross_cents: gross, discount_cents: discountCents, total_cents: gross - discountCents }
}

export type Line = { gross_cents: number; discount_cents: number; total_cents: number }

export function totals(lines: Line[], general = 0, surcharge = 0) {
  const gross = lines.reduce((s, l) => s + l.gross_cents, 0)
  const itemDiscount = lines.reduce((s, l) => s + l.discount_cents, 0)
  const subtotal = lines.reduce((s, l) => s + l.total_cents, 0)
  if (general < 0 || surcharge < 0) throw new PricingError('Desconto ou acréscimo inválido.')
  if (general > subtotal) throw new PricingError('O desconto não pode passar do valor da venda.')
  const discount = itemDiscount + general
  const bp = gross > 0 ? idiv(discount * 10000 + gross - 1, gross) : 0
  return { gross_cents: gross, item_discount_cents: itemDiscount, subtotal_cents: subtotal, discount_cents: general, surcharge_cents: surcharge, total_cents: subtotal - general + surcharge, discount_bp: bp }
}

export function settle(total: number, payments: { method: string; amount_cents: number }[]) {
  let paid = 0
  let cash = 0
  for (const p of payments) {
    if (p.amount_cents <= 0) throw new PricingError('Valor de pagamento inválido.')
    paid += p.amount_cents
    if (p.method === 'cash') cash += p.amount_cents
  }
  const over = paid - total
  if (over > 0 && over > cash) throw new PricingError('Só pagamento em dinheiro pode passar do total (troco).')
  return { paid_cents: paid, change_cents: Math.max(0, over), remaining_cents: Math.max(0, -over) }
}

export interface CutInput {
  length_mm: number; width_mm: number; quantity: number; sheet_length_mm: number; sheet_width_mm: number; grain?: boolean
  price_sheet_cents?: number | null; price_m2_cents?: number | null; policy?: 'proportional' | 'full_sheet'
  edges_long?: number; edges_short?: number; edge_price_m_cents?: number | null; edge_waste_pct?: number; cut_price_cents?: number | null
}

export function cutPiece(p: CutInput) {
  const L = Math.trunc(p.length_mm), W = Math.trunc(p.width_mm), q = Math.trunc(p.quantity || 1), SL = p.sheet_length_mm, SW = p.sheet_width_mm
  if (!(L > 0) || !(W > 0) || !(q > 0) || q > 10000) throw new PricingError('Informe comprimento, largura e quantidade da peça.')
  if (!(SL > 0) || !(SW > 0)) throw new PricingError('O material precisa ter o tamanho da chapa cadastrado.')
  const straight = L <= SL && W <= SW
  const turned = !p.grain && L <= SW && W <= SL
  if (!straight && !turned) throw new PricingError('A peça é maior que a chapa.')
  const perSheet = Math.max(straight ? idiv(SL, L) * idiv(SW, W) : 0, turned ? idiv(SW, L) * idiv(SL, W) : 0)
  const [a, b] = straight ? [SL, SW] : [SW, SL]
  const cutsEach = (L < a ? 1 : 0) + (W < b ? 1 : 0)
  const areaTotal = L * W * q
  const sheetArea = SL * SW
  const policy = p.policy ?? 'proportional'
  const sheets = idiv(q + perSheet - 1, perSheet)
  let material: number
  if (policy === 'full_sheet') {
    if (p.price_sheet_cents == null) throw new PricingError('Cadastre o preço da chapa inteira.')
    material = sheets * p.price_sheet_cents
  } else if (p.price_m2_cents != null) {
    material = idiv(areaTotal * p.price_m2_cents + 999_999, 1_000_000)
  } else if (p.price_sheet_cents != null) {
    material = idiv(areaTotal * p.price_sheet_cents + sheetArea - 1, sheetArea)
  } else throw new PricingError('Cadastre o preço do material (chapa ou m²).')
  const lines: { kind: string; description: string; total_cents: number }[] = [{ kind: 'material', description: policy === 'full_sheet' ? `${sheets} chapa(s)` : `${(areaTotal / 1e6).toFixed(3).replace('.', ',')} m²`, total_cents: material }]
  const cuts = cutsEach * q
  if (cuts > 0 && (p.cut_price_cents ?? 0) > 0) lines.push({ kind: 'cutting', description: `${cuts} corte(s)`, total_cents: cuts * (p.cut_price_cents ?? 0) })
  const el = Math.min(2, Math.max(0, p.edges_long ?? 0)), es = Math.min(2, Math.max(0, p.edges_short ?? 0))
  const edgeMm = (el * L + es * W) * q
  const edgeW = idiv(edgeMm * (100 + Math.max(0, p.edge_waste_pct ?? 0)) + 99, 100)
  if (edgeMm > 0) {
    if (p.edge_price_m_cents == null) throw new PricingError('Cadastre o preço do metro de fita de borda (Configurações do PDV).')
    lines.push({ kind: 'edging', description: `${(edgeW / 1000).toFixed(2).replace('.', ',')} m de fita`, total_cents: idiv(edgeW * p.edge_price_m_cents + 999, 1000) })
  }
  return { area_m2: Math.round(areaTotal / 1000) / 1000, pieces_per_sheet: perSheet, sheets, cuts, edge_mm_with_waste: edgeW, rotated: !straight, lines, total_cents: lines.reduce((s, l) => s + l.total_cents, 0) }
}

// ------------------------------------------------------------------ códigos de barras (espelho de Engine/Barcode.php)
export function checkDigit(body: string): number {
  let sum = 0
  for (let i = 0; i < body.length; i++) sum += Number(body[body.length - 1 - i]) * (i % 2 === 0 ? 3 : 1)
  return (10 - (sum % 10)) % 10
}
export const validBarcode = (c: string) => /^(\d{8}|\d{12}|\d{13}|\d{14})$/.test(c) && checkDigit(c.slice(0, -1)) === Number(c.slice(-1))

export function scaleLabel(code: string, pluDigits: number, mode: 'weight' | 'price'): { plu: string; weight_g?: number; price_cents?: number } | null {
  if (!/^2\d{12}$/.test(code) || !validBarcode(code)) return null
  const value = Number(code.slice(7, 12))
  return mode === 'price' ? { plu: code.slice(1, 1 + pluDigits), price_cents: value } : { plu: code.slice(1, 1 + pluDigits), weight_g: value }
}

export const DENOMINATIONS = [20000, 10000, 5000, 2000, 1000, 500, 200, 100, 50, 25, 10, 5, 1]

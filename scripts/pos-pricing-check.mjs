// Confere o espelho TS do preço do PDV com os mesmos números do PHP (tests/Marcenaria/erp_pos_cases.php).
// Uso: node --experimental-strip-types scripts/pos-pricing-check.mjs   (Node 22.6+)
import * as P from '../marceneiro-web/src/pages/pos/pricing.ts'
const sheet = { sheet_length_mm: 2750, sheet_width_mm: 1850 }
const eq = (a, b, m) => { if (JSON.stringify(a) !== JSON.stringify(b)) { console.log('✗', m, JSON.stringify(a), '≠', JSON.stringify(b)); process.exitCode = 1 } else console.log('✓', m) }
eq(P.milli('1,5'), 1500, 'milli')
eq(P.line(1500, 1999, 999), { gross_cents: 2999, discount_cents: 999, total_cents: 2000 }, 'linha')
const t = P.totals([{ gross_cents: 2999, discount_cents: 999, total_cents: 2000 }, { gross_cents: 1000, discount_cents: 0, total_cents: 1000 }], 300, 50)
eq([t.total_cents, t.discount_bp], [2750, 3249], 'totais')
eq(P.settle(2750, [{ method: 'cash', amount_cents: 3000 }]), { paid_cents: 3000, change_cents: 250, remaining_cents: 0 }, 'troco')
const r = P.cutPiece({ ...sheet, length_mm: 800, width_mm: 450, quantity: 1, price_m2_cents: 4500, edges_long: 1, edge_price_m_cents: 250, edge_waste_pct: 10, cut_price_cents: 300 })
eq([r.area_m2, r.pieces_per_sheet, r.cuts, r.edge_mm_with_waste, r.lines.map((l) => l.total_cents), r.total_cents], [0.36, 12, 2, 880, [1620, 600, 220], 2440], 'peça 800×450')
eq(P.cutPiece({ ...sheet, length_mm: 800, width_mm: 450, quantity: 13, price_sheet_cents: 28990, policy: 'full_sheet' }).total_cents, 57980, 'chapa inteira')
eq(P.cutPiece({ ...sheet, length_mm: 800, width_mm: 450, quantity: 1, price_sheet_cents: 28990 }).total_cents, 2052, 'proporcional pela chapa')
const g = P.cutPiece({ ...sheet, length_mm: 500, width_mm: 2700, quantity: 1, price_m2_cents: 1000 })
eq([g.rotated, g.pieces_per_sheet, g.cuts], [true, 3, 2], 'girada')
eq([P.validBarcode('4006381333931'), P.validBarcode('96385074'), P.validBarcode('4006381333932')], [true, true, false], 'EAN')
eq(P.scaleLabel('2012340012504', 5, 'weight'), { plu: '01234', weight_g: 1250 }, 'balança')

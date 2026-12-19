export interface PosProduct {
  id: number; sku: string; barcode: string | null; plu: string | null; kind: string; name: string; category: string | null; unit: string
  material_id: number | null; price_cents: number; price_m2_cents: number | null; prices: Record<string, number>; track_stock: boolean; weighable: boolean; stock: number | null
  length_mm?: number | null; width_mm?: number | null; thickness_mm?: number | null; brand?: string | null; active: boolean
}
export interface PosSettings {
  discount_limit_bp: number; cut_price_cents: number | null; edge_price_m_cents: number | null; edge_waste_pct: number; cut_policy: 'proportional' | 'full_sheet'
  scale_plu_digits: number; scale_mode: 'weight' | 'price'; receipt_width: 58 | 80; receipt_header: string; receipt_footer: string; allow_negative_stock: boolean
}
export interface Register { id: number; name: string; code: string; branch_id: number | null; active: boolean; mp_terminal_id?: string | null; session: { id: number; opened_at: string; opened_by: string | null; opened_by_id: number | null } | null }
export interface Snapshot {
  version: string; generated_at: string; products: PosProduct[]; tables: { id: number; name: string; kind: string; is_default: boolean }[]
  materials: { id: number; name: string; sheet_length_mm: number | null; sheet_width_mm: number | null; thickness_mm: number | null; grain: boolean }[]
  offcuts: { id: number; code?: string | null; material_id: number; length_mm: number; width_mm: number; thickness_mm: number; location: string | null }[]
  settings: PosSettings; units: Record<string, string>; methods: Record<string, { label: string; confirm: 'operator' | 'receivable' | 'api' | 'internal'; offline: boolean }>
  company?: { trade_name: string; legal_name: string | null; document: string | null; address: string | null; phone: string | null }
  mp?: { enabled: boolean; pix: boolean; point_registers: number[] }
  registers: Register[]; sellers: { user_id: number; name: string | null }[]; me: { user_id: number; permissions: string[] }
}
export interface CutSpec { length_mm: number; width_mm: number; quantity: number; edges_long: number; edges_short: number; policy: 'proportional' | 'full_sheet' }
export interface CartItem {
  key: string; kind: 'product' | 'cut_piece' | 'offcut' | 'custom'; product_id?: number; offcut_id?: number; name: string; unit: string
  quantity: number; unit_price_cents: number; overridden: boolean; discount_cents: number; cut?: CutSpec
}
export interface PayLine { method: string; amount_cents: number; auth_code?: string; installments?: number; first_due_on?: string; charge_id?: number; voucher_code?: string }
export interface SaleResult {
  id?: number; code: string; status: string; total_cents: number; gross_cents: number; discount_cents: number; surcharge_cents: number; paid_cents: number; change_cents: number
  receivable_cents?: number; customer: { id: number; name: string } | null; operator: string | null; seller: string | null; completed_at: string | null; offline?: boolean
  sync_warnings?: string[] | null; cancel_reason?: string | null
  items: { id?: number; kind?: string; description: string; unit: string; quantity: number; unit_price_cents: number; discount_cents: number; total_cents: number; spec?: Record<string, unknown> | null; returned_quantity?: number }[]
  returns?: { id: number; refund_to: string; amount_cents: number; reason: string; at: string | null; voucher: string | null; items: { description: string; quantity: number; amount_cents: number }[] }[]
  payments: { method: string; label: string; amount_cents: number; confirmation: string; installments: number; auth_code: string | null }[]
  receivables?: { description: string; amount_cents: number; due_on: string | null }[]
  receipt?: { company: string; trade_name: string; document: string | null; address: string | null; phone: string | null; branch: string | null; register: string | null; width: 58 | 80; header: string; footer: string; fiscal_notice: string }
  pending_sync?: boolean
}

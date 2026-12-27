export interface CategoryRef { slug: string; name: string; icon: string | null }
export interface City { id: number; slug: string; name: string; uf: string; intro: string | null; count: number; courier_network: boolean; center: [number, number] | null }
export interface Catalog {
  categories: (CategoryRef & { id: number; regulated: boolean })[]; cities: City[]; pay_methods: Record<PayKey, string>; report_reasons: Record<string, string>; subjects: Record<string, string>
  store_criteria: Record<string, string>; courier_criteria: Record<string, string>; vehicles: Record<string, string>; docs: Record<string, string>; member_roles: Record<string, string>; group_kinds: Record<string, string>
  freight_modes: Record<string, string>; modes: Record<string, string>; tracking_hosts: string[]; push_key: string | null
}
export type PayKey = 'online' | 'cash' | 'card' | 'pix'
export type Week = Record<string, [string, string][]>
export interface Open { ok: boolean; reason: 'offline' | 'closed' | 'paused' | 'full' | null; label: string; until: string | null; next_day: string | null; next_at: string | null }
export interface Card {
  id: number; slug: string; name: string; logo: string | null; cover: string | null; category: CategoryRef | null; categories: CategoryRef[]; neighborhood: string | null; city: string | null; uf: string | null; city_slug: string | null; lat: number | null; lng: number | null
  open: Open; rating: number | null; reviews: number; delivers: boolean; pickup: boolean; eta: { min: number; max: number; with_ride: boolean }; min_order_cents: number; free_over_cents: number | null; fee_cents: number | null; fee_error: string | null; km: number | null; promos: string[]; sponsored: boolean
}
export interface Option { id: number; name: string; price_cents: number; max_qty: number; active?: boolean }
export interface Group { id: number; name: string; kind: string; min: number; max: number; pricing: 'sum' | 'max' | 'average'; options: Option[] }
export interface Product { id: number; name: string; description: string | null; kind: 'simple' | 'combo'; section_id: number | null; price_cents: number; promo_cents: number | null; extra_cents?: number; price_varies?: boolean; photo: string | null; available: boolean; max_qty: number | null; allow_note: boolean; adults_only: boolean; prep_min: number | null; sold_count: number; groups: Group[] }
export interface Offer { id: number; name: string; description: string | null; price_cents: number; promo_cents: number | null; extra_cents?: number; price_varies?: boolean; photo: string | null; available: boolean; store: { slug: string; name: string; open: boolean } }
export interface Method { key: PayKey; label: string }
export interface Loyalty { points_per_real: number; reward_points: number; reward_cents: number }
export interface Coupon { id: number; code: string; title: string; kind: string; value: number; min_cents: number; max_discount_cents: number | null; first_order: boolean; stackable: boolean; rule: string; ends_at: string | null; store: { slug: string; name: string } | null; category: string | null }
export interface Store extends Card { about: string | null; phone: string | null; has_whatsapp: boolean; address: string; zip: string | null; hours: Week | null; timezone: string; license_checked: boolean; sections: { id: number; name: string; products: Product[] }[]; methods: Method[]; freight_label: string | null; loyalty: Loyalty | null; url: string; coupons: Coupon[] }
export interface Review { id: number; author: string; score: number; scores: Record<string, number>; comment: string | null; reply: string | null; replied_at: string | null; created_at: string; hidden?: boolean; order?: string; courier_score?: number | null }
export interface Paged<T> { data: T[]; meta: { total: number; page: number; last: number } }
export interface Quote {
  lines: { product_id: number; name: string; qty: number; unit_cents: number; total_cents: number; options: PickedLine[]; note: string | null; photo: string | null; adults_only: boolean }[]; subtotal_cents: number; delivery: { fee: number | null; distance_m: number | null; minutes: number; error: string | null; error_code: string | null }
  discounts: { type: string; label: string; cents: number }[]; notes: string[]; total_cents: number; min_order_cents: number; missing_cents: number; coupon: Coupon | null; coupon_error: string | null; points_used: number; points_balance: number; eta: { min: number; max: number }; adults_only: boolean
  open: Open; methods: Method[]; loyalty: Loyalty | null; receiver: string
}
export interface PickedLine { id: number; group: string; name: string; qty: number; price_cents: number }
export interface Address { id: number; is_main: boolean; municipality_id: number; label: string; street: string; number: string; complement: string | null; reference: string | null; neighborhood: string; city: string; uf: string; zip: string | null; lat: number; lng: number }
export interface Position { lat: number; lng: number; recorded_at: string; state: 'live' | 'delayed' }
export interface OrderRow { id: number; code: string; status: string; status_label: string; kind: 'delivery' | 'pickup'; pay_method: PayKey; pay_method_label: string; pay_status: string; pay_status_label: string; total_cents: number; created_at: string; expected_at: string | null; delivered_at: string | null; store: { name: string; slug: string; logo: string | null; live: boolean }; items: { qty: number; name: string }[]; reviewed: boolean }
export interface OrderItem { product_id: number | null; name: string; qty: number; list_cents: number; unit_cents: number; total_cents: number; options: PickedLine[] | null; note: string | null }
export interface Order extends OrderRow {
  subtotal_cents: number; delivery_cents: number; discount_cents: number; discounts: { label: string; cents: number }[]; change_for_cents: number | null; items_full: OrderItem[]; address: Partial<Address> | null; note: string | null; close_reason: string | null; closed_by: string | null; expires_at: string | null; confirm_code: string | null
  steps: { key: string; label: string; done: boolean; current: boolean; at: string | null }[]; contact: { phone: string | null; has_whatsapp: boolean; address: string; lat: number | null; lng: number | null }
  delivery: { mode: string; mode_label: string; operator: string | null; tracking_url: string | null; courier: { name: string; vehicle: string; rating: number | null } | null; position: Position | null } | null
  payment: { status: string; status_label: string } | null; receiver: string; can: Record<'pay' | 'cancel' | 'review' | 'refund' | 'help', boolean>
}
export interface Ticket { id: number; order: string | null; order_id?: number; store: string | null; subject: string; subject_label: string; status: 'open' | 'answered' | 'closed'; updated_at: string; messages: { author: 'customer' | 'store' | 'staff'; body: string; at: string }[] }
export interface Notice { id: number; area: 'customer' | 'store' | 'courier'; event: string; title: string; body: string | null; link: string | null; read: boolean; at: string }
export interface Account { user: { id: number; name: string; email: string }; stores: number; invites: number; courier: { id: number; status: string; online: boolean } | null; staff: boolean; unread: number; phone: string | null; loyalty: { store: { slug: string; name: string }; points: number; rule: Loyalty | null }[] }

// ------------------------------------------------------------------ painel da loja
export type Perm = 'profile' | 'menu' | 'orders' | 'kitchen' | 'dispatch' | 'couriers' | 'payments' | 'mp' | 'promos' | 'reviews' | 'team' | 'reports'
export interface Freight { mode: 'fixed' | 'distance' | 'zones'; radius_km: number; base_cents: number; included_km: number; per_km_cents: number; min_cents: number; free_over_cents: number | null; extra: { from: string; to: string; cents: number } | null }
export interface Managed {
  id: number; slug: string; name: string; logo: string | null; cover: string | null; perms: Perm[]; status: 'draft' | 'pending' | 'reviewing' | 'approved' | 'rejected' | 'suspended'; status_label: string; review_note: string | null; open: Open; paused: boolean; paused_until: string | null; timezone: string; url: string
  delivers: boolean; pickup: boolean; delivery_mode: 'own' | 'network'; prep_min: number; prep_max: number; auto_accept: boolean; rating: number | null; reviews: number; network_ready: boolean
  missing: string[]; legal_name: string | null; responsible_name: string | null; document: string | null; email: string | null; phone: string | null; whatsapp: string | null; about: string | null; address: string | null; address_number: string | null; complement: string | null; neighborhood: string | null; zip: string | null
  municipality_id: number | null; lat: number | null; lng: number | null; category_ids: number[]; main_category_id: number | null; hours: Week | null; freight: Freight | null; min_order_cents: number; max_open_orders: number | null; online_payment: boolean; door_payments: PayKey[]; loyalty: (Loyalty & { enabled: boolean }) | null
  license_note: string | null; mp_ready: boolean; zones: Zone[]; plan: { id: number; name: string } | null; featured_until: string | null
  now?: { by_status: Record<string, number>; open: number; refunds: number; tickets: number; low_stock: number; unanswered_reviews: number }
}
export interface Zone { id?: number; municipality_id: number; neighborhood: string; fee_cents: number; blocked: boolean }
export interface MenuProduct extends Omit<Product, 'groups'> { sku: string | null; promo_until: string | null; track_stock: boolean; stock: number; active: boolean; sold_out: boolean; hidden: boolean; groups: Group[] }
export interface Menu { sections: { id: number; name: string; active: boolean; position: number }[]; products: MenuProduct[] }
export interface StoreOrder {
  id: number; code: string; status: string; status_label: string; kind: 'delivery' | 'pickup'; created_at: string; expected_at: string | null; expires_at: string | null; accepted_at: string | null; note: string | null; items: { name: string; qty: number; options: PickedLine[] | null; note: string | null }[]
  can: Record<'accept' | 'prepare' | 'ready' | 'cancel' | 'send' | 'finish' | 'assign' | 'network' | 'refund', boolean>
  customer?: string; phone?: string | null; address?: Partial<Address> | null; neighborhood?: string | null; distance_m?: number | null; pay_method?: PayKey; pay_method_label?: string; pay_status?: string; pay_status_label?: string; total_cents?: number; change_for_cents?: number | null; close_reason?: string | null; closed_by?: string | null
  delivery?: { mode: string; mode_label: string; status: string; pay_cents: number; operator: string | null; tracking_url: string | null; courier: { id: number; name: string; phone: string | null; vehicle: string; plate: string | null } | null; position: Position | null } | null
  subtotal_cents?: number; delivery_cents?: number; discount_cents?: number; discounts?: { label: string; cents: number }[]; items_full?: OrderItem[]; history?: { status: string; actor: string; note: string | null; at: string }[]
}
export interface ManagedCoupon extends Coupon { total_limit: number | null; per_user: number; used: number; platform_share_bp: number; listed: boolean; active: boolean; starts_at: string | null }
export interface Promotion { id: number; name: string; kind: string; value: number; min_cents: number; product_ids: number[] | null; days: string[] | null; from_time: string | null; to_time: string | null; starts_at: string | null; ends_at: string | null; active: boolean; label: string }
export interface PaymentRow { id: number; order: string | null; order_id: number; status: string; status_label: string; amount_cents: number; fee_cents: number; method: string | null; mp_payment_id: string | null; last_error: string | null; created_at: string; approved_at: string | null; refunded_at: string | null }
export interface Payments { data: { available: boolean; checkout_enabled: boolean; online_payment: boolean; can_connect: boolean; account: { status: string; mp_user_id: string | null; live_mode: boolean; connected_at: string | null; expires_at: string | null } | null; commission_mode: string; ledger: { open_cents: number; rows: { id: number; kind: string; amount_cents: number; status: string; note: string | null; order: string | null; at: string }[] }; rows: PaymentRow[] }; meta: { total: number; page: number; last: number } }
export interface Owed { id: number; name: string; count: number; open_cents: number; paid_cents: number }
export interface StoreCouriers { rows: { id: number; courier_id: number; name: string; vehicle: string; status: 'invited' | 'active' | 'removed'; online: boolean; rating: number | null; pay_cents?: number; pix_key?: string | null }[]; owed: Owed[] }
export interface Report {
  period: string; totals: Record<'orders' | 'delivered' | 'cancelled' | 'refunded' | 'open' | 'sales_cents' | 'products_cents' | 'delivery_cents' | 'discount_cents' | 'commission_cents' | 'ticket_cents' | 'cancel_bp', number>; series: { day: string; orders: number; sales_cents: number }[]; by_hour: number[]; by_kind: Record<string, number>; by_method: { label: string; cents: number }[]
  by_area: { name: string; count: number }[]; cancelled_by: Record<string, number>; products: { name: string; qty: number; cents: number }[]; customers: { total: number; returning: number; new: number }; times: { prep_min: number | null; total_min: number | null; late_bp: number | null }; visits: { views: number; carts: number; whatsapp: number; conversion_bp: number | null }
}

// ------------------------------------------------------------------ entregador
export interface Job { id: number; code: string; status: string; order_status: string; status_label: string; pay_cents: number; distance_m: number | null; store: { name: string; address: string; phone: string | null; lat: number | null; lng: number | null }; neighborhood: string | null; ready: boolean; done_at: string | null; paid_at: string | null; pay_confirmed_at: string | null; customer?: string; phone?: string | null; address?: Partial<Address> | null; note?: string | null; items?: string[]; collect_cents?: number; pay_method_label?: string; change_for_cents?: number | null }
export interface CourierInfo { id: number; code: string; name: string; phone: string; cpf: string; pix_key: string | null; municipality_id: number; vehicle: string; vehicle_model: string | null; plate: string | null; network: boolean; status: 'draft' | 'pending' | 'approved' | 'rejected' | 'blocked'; status_label: string; review_note: string | null; online: boolean; seen_at: string | null; can_work: boolean; rating: number | null; reviews: number; done_count: number; docs_needed: { key: string; label: string }[]; docs_sent: string[]; docs_missing: string[] }
export interface CourierData { courier: CourierInfo; links: { id: number; store: string; status: 'invited' | 'active' | 'removed'; pay_cents: number }[]; offers: { id: number; expires_at: string; pickup_m: number | null; job: Job }[]; jobs: Job[]; summary: Record<'today' | 'week' | 'month', { count: number; cents: number }>; owed: Owed[] }

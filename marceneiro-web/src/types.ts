export interface Photo { id: number; kind: 'photo'; status: string; url: string | null; srcset: string; thumb: string | null; width: number | null; height: number | null; placeholder: string | null; caption: string | null; error?: string | null; position?: number }
export interface Video { id: number; kind: 'video'; status: string; error?: string | null; position: number; caption: string | null; source_url: string | null; video: { provider: string; label: string; aspect: string; embed_url: string; watch_url: string; thumbnail_url: string | null } | null }
export type Media = Photo | Video

export interface Catalog {
  kinds: Record<string, string>; furniture: Record<string, string>; budget_ranges: Record<string, string>; service_units: Record<string, string>
  member_roles: Record<string, string>; lead_status: Record<string, string>; project_status: Record<string, string>; supplier_kinds: Record<string, string>
  specialties: { slug: string; name: string; icon: string | null }[]
  plans: { slug: string; name: string; description: string | null; price_cents: number; interval: string; features: string[] | null }[]
  supplier_ads_enabled?: boolean
}

export interface WorkshopCard {
  id: number; slug: string; kind: string; kind_label: string; trade_name: string; tagline: string | null; logo: Photo | null; cover: Photo | null
  city: { id: number; name: string; uf: string } | null; neighborhood: string | null; distance_km: number | null
  specialties: { slug: string; name: string }[]; rating: number; ratings: number; contracts: number
  avg_production_days: number | null; price_from_cents: number | null; accepting_orders: boolean; next_available_on: string | null; verified: boolean; featured: boolean
}

export interface Offering { id: number; name: string; description: string | null; price_from_cents: number | null; unit: string | null; active?: boolean; position?: number }

export interface WorkshopPublic extends WorkshopCard {
  about: string | null; public_email: string | null; website: string | null; instagram: string | null; service_radius_km: number; service_cities: { id: number; name: string; uf: string }[]
  warranty_policy: string | null; payment_terms: string | null; legal_name: string | null; document_type: string | null; document_masked: string | null
  has_whatsapp: boolean; since: string | null; offerings: Offering[]; portfolio_categories: Record<string, number>; has_availability: boolean
  checkout: { enabled: boolean; note: string }
}

export interface PortfolioItem { id: number; title: string; category: string; category_label: string; environment: string | null; description: string | null; materials: string | null; year: number | null; featured: boolean; status: string; position: number; cover: Media | null; media: Media[] }

export interface Review { id: number; rating: number; quality: number | null; punctuality: number | null; communication: number | null; comment: string | null; reply: string | null; created_at: string; customer: string; verified_purchase: boolean }

export interface QuoteRequest {
  id: number; title: string; description: string; category: string | null; category_label: string | null; budget_range: string | null; budget_label: string | null
  city: string | null; neighborhood: string | null; desired_date: string | null; status: string; status_label: string; lost_reason: string | null; created_at: string
  workshop: { id: number; slug: string; trade_name: string } | null; customer: { id: number; name: string; avatar: string | null } | null
}

export interface Visit { id: number; kind?: 'technical' | 'assembly'; order_id?: number | null; starts_at: string; ends_at: string; status: string; notes: string | null; cancel_reason: string | null; quote_request_id: number | null; address: string | null; workshop: { slug: string; trade_name: string } | null; customer: { name: string } | null }

export interface ChatMessage { id: number; side: 'customer' | 'workshop'; kind: string; body: string | null; at: string; meta?: { title?: string; status?: 'pending' | 'approved' | 'rejected'; comment?: string | null } | null; attachment?: { mime: string; bytes: number; name: string } | null }
export interface ConversationView { id: number; title: string | null; subject_type: string | null; subject_id: number | null; last_message_at: string | null; unread: number; workshop: { id: number; slug: string; trade_name: string; logo: Photo | null }; customer: { id: number; name: string; avatar: string | null }; messages?: ChatMessage[] }

export interface MyWorkshop extends WorkshopCard { role: string; permissions: string[]; status: string }

export interface PanelWorkshop extends WorkshopCard {
  status: string; review_note: string | null; legal_name: string | null; document_type: string | null; document_masked: string | null; about: string | null
  phone: string | null; whatsapp: string | null; public_email: string | null; website: string | null; instagram: string | null; address: string | null
  service_radius_km: number; service_municipalities: number[]; warranty_policy: string | null; payment_terms: string | null; plan_slug: string; views: number
  specialty_slugs: string[]; offerings: Offering[]; checklist: Record<string, boolean>; lat: number | null; lng: number | null
  me?: { role: string; permissions: string[]; profile_id?: number | null }
  modules?: string[]
  stats?: { leads_new: number; leads_open: number; visits_upcoming: number; unread: number; customers: number; portfolio: number }
}

// ------------------------------------------------------------------ projetos e motor paramétrico (ADR-064)
export interface ParamSchema { type: 'int' | 'enum'; label: string; unit?: string; min?: number; max?: number; options?: string[]; default: number | string | null; dimension?: boolean }
export interface TemplateDef { engine_key: string; name: string; category: string; parameters: Record<string, ParamSchema> }
export interface Library { templates: TemplateDef[]; rules: Record<string, number>; checklist: Record<string, string>; engine_version: string }
export interface Box3 { x: number; y: number; z: number; sx: number; sy: number; sz: number }
export interface EngineComponent { code: string; module: number; name: string; role: string; usage: string; length_mm: number; width_mm: number; thickness_mm: number; quantity: number; grain: string; edge_banding: Record<'l1' | 'l2' | 'w1' | 'w2', number>; placements: Box3[] }
export interface EngineHardware { key: string; name: string; category: string; quantity: number; rules: string[] }
export interface EngineIssue { code: string; module: number; message: string; param?: string }
export interface EngineModule { index: number; template: string; label: string; x: number; width: number | null; height: number | null; depth: number | null; params: Record<string, number | string>; origin: Record<string, 'given' | 'default'> }
export interface EngineResult {
  engine_version: string; ok: boolean; preliminary: boolean; rules: Record<string, number>; modules: EngineModule[]; overall: { width: number; height: number; depth: number }
  components: EngineComponent[]; hardware: EngineHardware[]; joints: { a: string; b: string; joint: string; hardware: string | null; quantity: number }[]
  totals: { pieces: number; area_m2: Record<string, number>; edge_m: Record<string, number> }; warnings: EngineIssue[]; errors: EngineIssue[]; hash: string
}
export interface ModuleInput { template: string; label?: string | null; params: Record<string, number | string | null> }
export interface Requirement { id: number; key: string; value: unknown; unit: string | null; origin: string; confidence: number | null; validation: 'pending' | 'confirmed' | 'rejected'; notes: string | null }
export interface VersionSummary { id: number; number: number; source: string; notes: string | null; hash: string | null; ok: boolean | null; pieces: number; created_at: string }
export interface ProjectCard { id: number; code: string; title: string; category: string | null; category_label: string | null; status: string; status_label: string; is_preliminary: boolean; validated_at: string | null; updated_at: string
  workshop: { id: number; slug: string; trade_name: string } | null; customer: { id: number; name: string } | null }
export interface ProjectView extends ProjectCard {
  narrative: string | null; validation_checklist: Record<string, boolean | number | string> | null; version: VersionSummary | null; modules: ModuleInput[]; rules: Record<string, number>
  result: EngineResult | null; requirements: Requirement[]; versions: VersionSummary[]; transitions: string[]; can?: { manage: boolean; validate: boolean }
  interpretation?: { questions: string[]; discarded: { key: string; value: unknown; reason: string }[]; engine: string }
}

// ------------------------------------------------------------------ produção (ADR-065)
export interface MaterialItem { id: number; own: boolean; sku: string; manufacturer: string | null; name: string; category: string; thickness_mm: number | null; sheet_length_mm: number | null; sheet_width_mm: number | null
  grain: 'none' | 'length' | 'width'; sale_unit: string; active: boolean; price: { sheet_cents: number | null; m2_cents: number | null; m_cents: number | null; updated_at: string | null } | null }
export interface MaterialsView { needs: { sheets: string[]; edges: string[] }; choices: Record<string, number> & { edge?: Record<string, number> }; materials: MaterialItem[] }
export interface PlanPiece { code: string; x: number; y: number; length: number; width: number; rotated: boolean; printed: boolean }
export interface PlanCut { dir: 'x' | 'y'; pos: number; from: number; len: number; kind: string }
export interface PlanSheet { index: number; material: string | null; material_id: number; offcut_id: number | null; length_mm: number; width_mm: number; used_area_mm2: number; waste_area_mm2: number
  cuts: PlanCut[]; leftovers: { x: number; y: number; length: number; width: number }[]; pieces: PlanPiece[] }
export interface PlanView { id: number; status: 'draft' | 'final'; algorithm: string; kerf_mm: number; trim_mm: number; sheets_count: number; utilization: number; finalized_at: string | null
  summary: { groups: { usage: string; material: string; sheets: number; offcuts_used: number; utilization: number; heuristic: string | null }[]; errors: { piece: string; message: string }[] }; sheets: PlanSheet[] }
export interface BomView { lines: { type: string; name: string; quantity: number; unit: string; note?: string; total_cents: number | null }[]; known_total_cents: number; missing_prices: string[]; complete: boolean; note: string; plan: { id: number; status: string } | null }
export interface AssemblyView { ok: boolean; steps: { number: number; module: number; module_label: string; key: string; title: string; description: string; component_codes: string[]; hardware: { key: string; name: string; quantity: number }[]; tools: string[]; depends_on: number[] }[]
  safety: string[]; project: { code: string; title: string; version: number; preliminary: boolean }; result: EngineResult | null }
export interface LabelsView { project: { code: string; title: string; version: number }; released: boolean; plan_id: number
  labels: { piece: string; code: string; i: number; of: number; name: string; module: string | number | null; length_mm: number; width_mm: number; thickness_mm: number | null; edges: Record<string, number>; grain: string; material: string | null; sheet: number; qr: string; printed: boolean }[] }
export interface TechDoc { id: number; kind: string; version: number; status: string; checksum: string; project_version_id: number; approved_at: string | null }

// ------------------------------------------------------------------ comercial (ADR-066)
export interface QuoteItemV { kind: string; description: string; quantity: number; unit: string; unit_price_cents: number; total_cents: number }
export interface QuoteV { id: number; number: string; version: number; status: string; status_label: string; commercial_mode: string; commercial_mode_label: string; valid_until: string | null
  project_id: number; project_version_id: number; subtotal_cents: number | null; discount_cents: number; tax_cents: number; total_cents: number; commission_cents: number | null
  workshop_receives_cents: number | null; notes: string | null; sent_at: string | null; accepted_at: string | null; items: QuoteItemV[]; hidden_cents: number | null
  project?: { id: number; title: string; code: string }; workshop?: { slug: string; trade_name: string; warranty_policy: string | null; payment_terms: string | null } }
export interface QuoteCalc { ok: boolean; items: QuoteItemV[]; errors: { code: string; message: string }[]; note: string
  totals: { cost_cents: number; overhead_cents: number; margin_cents: number; subtotal_cents: number; discount_cents: number; tax_cents: number; total_cents: number; commission_cents: number; commission_bp: number; workshop_receives_cents: number } }
export interface OrderV { id: number; code: string; kind: string; status: string; status_label: string; subtotal_cents: number; total_cents: number; commission_cents: number | null; currency: string
  paid_at: string | null; completed_at: string | null; cancelled_at: string | null; created_at: string; quote_id: number | null; next: string[]
  workshop: { id: number; slug: string; trade_name: string } | null; customer: { id: number; name: string } | null; project: { id: number; code: string; title: string } | null; items: { kind: string; description: string; quantity: number; unit_price_cents: number; total_cents: number }[]
  delivery_address?: string | null; payments?: { id: number; provider: string; status: string; method: string | null; amount_cents: number; fee_cents: number; marketplace_fee_cents: number; net_cents: number; approved_at: string | null }[]
  payment?: { status: string; provider: string; approved_at: string | null } | null; checkout_enabled?: boolean; warranty?: { starts_on: string; ends_on: string; terms: string | null } | null; reviewed?: boolean; note?: string; assemblies?: Visit[]; can_schedule_assembly?: boolean; digital_product?: { id: number; slug: string; title: string } | null; downloaded_at?: string | null }
export interface PayAccount { configured: boolean; checkout_enabled: boolean; status: string; live_mode: boolean; mp_user_id: string | null; connected_at: string | null; expires_at: string | null; offline_allowed: boolean }

// ADR-068: projetos digitais, fornecedores e cotações, planos
export interface DigitalProductV { id: number; slug: string; title: string; description: string | null; price_cents: number; license: 'pessoal' | 'comercial'; license_terms: string | null
  customizable: boolean; cover: string | null; sales_count: number; status: string; includes: string[]; summary: { modules: number; pieces: number | null; sheets: number; overall: { width: number; height: number; depth: number } | null } | null
  workshop: { id: number; slug: string; trade_name: string } | null; preview?: { overall: EngineResult['overall'] | null; components: EngineComponent[] } | null
  project_id?: number | null; files?: DigitalFile[]; package_version?: { number: number; hash: string; frozen_at: string } | null; sales?: number; revenue_cents?: number }
export interface DigitalFile { id: string; name: string; bytes: number; added_at: string | null }
export interface DigitalContent { order: { id: number; code: string }; product: DigitalProductV; files: DigitalFile[]
  package: { version: { number: number; hash: string; frozen_at: string }; summary: DigitalProductV['summary']; result: EngineResult | null; plan: PlanView | null
    bom: { lines: BomView['lines']; note: string }; assembly: Omit<AssemblyView, 'project' | 'result'> } | null
  license: { kind: string; terms: string | null; licensee: string; order: string } }
export interface SupplierV { id: number; slug: string; name: string; kinds: string[]; kinds_label: string[]; about: string | null; city: string | null; coverage: string[]; status: string
  document_masked: string | null; website: string | null; rating_avg: number; rating_count: number; contact_phone?: string | null; contact_email?: string | null; review_note?: string | null; municipality_id?: number | null }
export interface RfqItem { key: string; type: string; name: string; quantity: number; unit: string }
export interface RfqResponseItem { unit_price_cents: number | null; available: boolean; note?: string | null }
export interface RfqResponseV { id: number; status: string; items: Record<string, RfqResponseItem>; total_cents: number; delivery_days: number | null; valid_until: string | null; notes: string | null; updated_at: string | null; supplier?: SupplierV }
export interface RfqV { id: number; code: string; title: string; status: string; open: boolean; items: RfqItem[]; notes: string | null; closes_at: string | null; created_at: string | null; kinds: string[]; uf: string | null
  workshop: { trade_name: string | null; city: string | null }; my_response?: RfqResponseV | null; responses_count?: number; winner_response_id?: number | null; received_at?: string | null
  responses?: RfqResponseV[]; comparison?: { responses: { id: number; supplier: string; delivery_days: number | null; covered: number; of: number; complete: boolean; total_cents: number; lines: Record<string, number | null> }[]
    best_by_item: Record<string, { response_id: number; cents: number }>; cheapest_complete: { response_id: number; total_cents: number } | null; fastest_complete: { response_id: number; delivery_days: number | null } | null
    split: { total_cents: number; complete: boolean; missing: string[]; savings_vs_single_cents: number | null } } }

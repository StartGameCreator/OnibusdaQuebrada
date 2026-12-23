export type Freshness = 'live' | 'delayed' | 'stale' | 'offline_replay'

/** Posição pública de um veículo (sem dados pessoais do profissional). */
export interface LiveVehicle {
  vehicle_id: number
  vehicle_prefix: string
  vehicle_accessible: boolean
  company_name: string
  line_id: number
  line_code: string
  line_name: string
  variant_id: number
  direction: number
  origin: string
  destination: string
  lat: number
  lng: number
  speed_kmh: number | null
  heading: number | null
  accuracy_m: number | null
  recorded_at: string
  offline_replay: boolean
  is_demo: boolean
  freshness?: Freshness
  capacity?: number | null
  onboard?: OnboardInfo
}

/** Usuários do app a bordo (contagem agregada; não é a lotação real). */
export interface OnboardInfo {
  label: string
  min: number
  percent_of_capacity: number | null
}

export interface CatalogVehicle {
  id: number
  prefix: string
  company_id: number
  company: string
  model: string | null
  capacity: number | null
  is_accessible: boolean
  default_line: { id: number; code: string; name: string } | null
  is_demo: boolean
  live: {
    line_id: number
    line_code: string
    origin: string
    destination: string
    lat: number
    lng: number
    recorded_at: string
    freshness: Freshness
    onboard: OnboardInfo
  } | null
}

export interface VehicleFilters {
  companies: Array<{ id: number; name: string }>
  destinations: string[]
}

export interface LiveArrival {
  kind: 'live'
  vehicle_id: number
  vehicle_prefix: string
  vehicle_accessible: boolean
  line_id: number
  line_code: string
  destination: string
  distance_m: number
  stops_away: number
  eta_min: number
  eta_range_min: [number, number]
  arriving: boolean
  position_recorded_at: string
  freshness: Freshness
  is_demo: boolean
}

export interface StopArrivals {
  stop: { id: number; name: string }
  arrivals: LiveArrival[]
  scheduled: Array<{ kind: 'scheduled'; line_id: number; line_code: string; origin: string; destination: string; departures: string[] }>
  disclaimer: string
  generated_at: string
}

export interface Provenance {
  source: string
  updated_at: string | null
  validation_status: 'pending' | 'validated' | 'rejected'
}

export interface VariantSummary {
  id: number
  direction: number
  origin: string
  destination: string
}

export interface LineSummary {
  id: number
  code: string
  name: string
  company: string | null
  municipality: string | null
  service_type: string
  color: string | null
  variants: VariantSummary[]
  provenance: Provenance
  is_demo: boolean
}

export interface LineDetail extends LineSummary {
  fare_info: string | null
  accessibility_info: string | null
  notice: string | null
  variants: Array<
    VariantSummary & {
      direction_label: string
      headsign: string | null
      itinerary_text: string | null
      route: { type: string; coordinates: [number, number][] } | null
      route_source: string | null
      stops: StopInfo[]
      next_departures: string[]
      schedules: Array<{ calendar: string; departures: string[]; validation_status: string }>
    }
  >
}

export interface Municipality {
  id: number
  name: string
  uf: string
  is_federal_district: boolean
  center: [number, number] | null
  regions: Array<{ id: number; name: string }>
}

export interface Membership {
  id: number
  company_id: number
  company_name: string | null
  position: string
  status: 'pending' | 'approved' | 'rejected' | 'revoked'
}

export interface Me {
  id: number
  name: string
  email: string
  avatar_url: string | null
  requested_profile: string
  municipality_id: number | null
  administrative_region_id: number | null
  profile_completed: boolean
  roles: string[]
  memberships: Membership[]
}

export interface OperationalSession {
  id: string
  status: 'active' | 'ended' | 'expired'
  shift: string
  started_at: string
  ended_at: string | null
  last_position_at: string | null
  accepted_samples: number
  rejected_samples: number
  vehicle: { id: number; prefix: string }
  line: { id: number; code: string; name: string; variant_id: number; direction: number; destination: string }
  is_demo: boolean
  upload_interval_s: number
}

export interface OperatorContext {
  companies: Array<{
    id: number
    name: string
    is_demo: boolean
    vehicles: Array<{ id: number; prefix: string; plate: string; default_line_id: number | null; in_use: boolean }>
    lines: Array<{ id: number; code: string; name: string; variants: VariantSummary[] }>
  }>
  shifts: string[]
  pending_memberships: number
}

export interface PositionSampleInput {
  lat: number
  lng: number
  recorded_at: string
  accuracy?: number | null
  speed?: number | null
  heading?: number | null
  offline?: boolean
}

export interface IngestResult {
  accepted: number
  rejected: Record<string, number>
  live_updated: boolean
  next_interval_s: number
}

export interface WaitingCount {
  label: string // "0", "1–2", "7"
  min: number
}

export interface StopInfo {
  id: number
  name: string
  lat: number
  lng: number
  sequence?: number
  is_accessible?: boolean | null
  waiting: WaitingCount
}

export type OccurrenceStatus = 'pending' | 'confirmed' | 'official' | 'dismissed' | 'expired' | 'resolved'

export interface Occurrence {
  id: string
  category: string
  category_label: string
  lat: number
  lng: number
  description: string | null
  status: OccurrenceStatus
  is_official: boolean
  source_label: string
  confirmations: number
  line_code: string | null
  road_alert: boolean
  created_at: string
  expires_at: string
  is_demo: boolean
  distance_m?: number | null
}

export interface DriverOverview {
  route: { line_id: number; line_code: string; variant_id: number; destination: string; coordinates: [number, number][] }
  company_routes: Array<{ line_code: string; direction: number; color: string | null; coordinates: [number, number][] }>
  stops: StopInfo[]
  fleet: Array<{
    vehicle_id: number
    prefix: string
    line_code: string
    direction: number
    lat: number
    lng: number
    heading: number | null
    recorded_at: string
    freshness: Freshness
  }>
  occurrences: Occurrence[]
  generated_at: string
}

export interface ChatMessage {
  id: number
  conversation_id: number
  sender_side: 'company' | 'driver'
  sender_name: string | null
  body: string
  is_broadcast: boolean
  is_quick_reply: boolean
  is_automatic?: boolean
  read_at: string | null
  created_at: string
}

export interface CompanyConversationRow {
  driver_user_id: number
  name: string
  position: string
  conversation_id: number | null
  unread: number
  last_message: ChatMessage | null
  on_duty: { vehicle_prefix: string; since: string } | null
}

export interface DriverInbox {
  company_id: number
  company: string
  conversation_id: number
  unread: number
  messages: ChatMessage[]
}

export interface CompanyFleetVehicle {
  id: number
  prefix: string
  plate: string
  status: string
  capacity: number | null
  is_accessible: boolean
  default_line_code: string | null
  is_demo: boolean
  operation: {
    session_id: string
    operator_id: number
    operator: string
    shift: string
    started_at: string
    line_code: string
    direction: number
    destination: string
    onboard: OnboardInfo
    position: { lat: number; lng: number; speed_kmh: number | null; heading: number | null; recorded_at: string; freshness: Freshness } | null
  } | null
  last_terminal: { name: string; arrived_at: string; departed_at: string | null } | null
}

export interface TerminalEvent {
  id: number
  terminal_id: number
  terminal: string
  vehicle_prefix: string
  line_code: string
  check_in: string
  check_out: string | null
  dwell_min: number | null
}

export interface TripTimeRow {
  line_id: number
  line_code: string | null
  variant_id: number
  direction: number | null
  route: string
  trips: number
  avg_min: number
  median_min: number
  min_min: number
  max_min: number
  by_period: Record<string, { trips: number; avg_min: number } | null>
}

export interface CompanyOccurrence extends Occurrence {
  urgent: boolean
  own_company: boolean
  reported_by_company: string | null
  reporter: string | null
  nearest_own_vehicle: { prefix: string; distance_m: number } | null
}

export interface TerminalOption {
  id: number
  name: string
  lat: number
  lng: number
  is_demo: boolean
  departures: Array<{ line_id: number; line_code: string; destination: string }>
  arrivals: Array<{ line_id: number; line_code: string; origin: string; destination: string }>
}

export interface PassengerAlertItem {
  id: number
  terminal_id: number
  terminal: string | null
  event: 'arrival' | 'departure'
  line_id: number | null
  line_code: string | null
  destination: string | null
  repeat: boolean
  active: boolean
  active_until: string
  triggered_count: number
  last_triggered_at: string | null
}

export interface AppNotificationItem {
  id: number
  type: string
  title: string
  body: string
  data: { url?: string } | null
  read: boolean
  created_at: string
}

export interface CompanyAlertRuleItem {
  id: number
  name: string
  event: 'arrival' | 'departure'
  terminal_id: number | null
  terminal: string | null
  transit_line_id: number | null
  line_code: string | null
  message: string
  notify_driver: boolean
  notify_company: boolean
  is_active: boolean
  triggered_count: number
  last_triggered_at: string | null
}

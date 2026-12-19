export interface Photo { id: number; status: 'processing' | 'ready' | 'failed'; position: number; caption: string | null; width: number | null; height: number | null; placeholder: string | null; srcset: string; url: string | null; thumb: string | null; error: string | null }
export interface Tag { key: string; label: string }
export interface Embed { src: string; ratio: string | null; height: number | null }
export interface LinkItem { id: number; platform: string; label: string; type: string; url: string; featured: boolean; embed: Embed | null }
export interface ArtistCard {
  id: number; user_id: number; slug: string; url_path: string; kind: string; kind_label: string; segment: string | null; segment_label: string | null; segments: Tag[]; occupations: Tag[]; name: string; headline: string | null; tags: Tag[]
  region: string | null; municipality: string | null; uf: string | null; avatar: Photo | null; cover: Photo | null; verified: boolean; hireable: boolean
  fee_from_cents: number | null; fee_to_cents: number | null; followers_count: number; platforms: string[]
}
export interface Show {
  id: number; title: string; starts_at: string; venue: string; address: string | null; region: string | null; municipality: string | null; municipality_id: number | null; uf: string | null; lat: number | null; lng: number | null
  free: boolean; ticket_info: string | null; ticket_url: string | null; status: 'published' | 'cancelled' | 'hidden'; going_count: number; past: boolean
  artist: { name: string; url_path: string; avatar: string | null; kind_label: string | null } | null; going?: boolean; mine?: boolean
}
export interface ArtistDetail extends ArtistCard {
  bio: string | null; members: { name: string; role: string }[]; since_year: number | null; fee_notes: string | null; links: LinkItem[]; featured_player: LinkItem | null
  posts_count: number; shows: Show[]; following: boolean; mine: boolean; suspended: boolean
  credentials: { key: string; label: string; items: Credential[] }[]; activities: Activity[]; resume_counts: ResumeCounts; share: { url: string; text: string }
}
export interface Post {
  id: number; kind: 'post' | 'work' | 'release' | 'show'; body: string; work_title: string | null; link: { url: string; platform: string; label: string; embed: Embed | null } | null; media: Photo[]
  author: { type: 'profile' | 'member'; name: string; url_path: string | null; avatar: string | null; verified: boolean; kind_label: string | null }
  group: { slug: string; name: string; url_path: string } | null; show: Show | null; likes_count: number; comments_count: number; comments_closed: boolean
  liked: boolean; mine: boolean; hidden: boolean; created_at: string
}
export interface Comment { id: number; body: string; created_at: string; mine: boolean; author: { name: string; url_path: string | null; verified: boolean } }
export interface Group {
  id: number; slug: string; url_path: string; name: string; description: string; tags: Tag[]; visibility: 'public' | 'closed'; members_count: number; posts_count: number
  avatar: Photo | null; status: string; my_status: 'active' | 'pending' | 'banned' | null; my_role: 'owner' | 'moderator' | 'member' | null
}
export interface GroupDetail extends Group { rules: string | null; can_see_posts: boolean; moderators: { name: string; role: string }[] }
export interface Catalog {
  kinds: Record<string, string>; segments: Record<string, string>; kind_segment: Record<string, string>; ufs: { uf: string; name: string; region: string | null }[]; performers: string[]; tags: Record<string, string>; platforms: Record<string, { label: string; type: string }>; event_types: Record<string, string>
  report_reasons: Record<string, string>; programs: Record<string, string>; areas: Record<string, string>; budget_categories: Record<string, string>
  project_statuses: Record<string, string>; advisory_stages: Record<string, string>; checklist: Record<string, string>
  municipalities: { id: number; name: string; uf: string; center_lat: number | null; center_lng: number | null }[]; regions: { id: number; name: string; municipality_id: number }[]; min_age: number
}
export interface Me {
  member: { display_name: string; age_band: '16-17' | '18+'; municipality_id: number | null; municipality: { name: string; uf: string } | null; adult: boolean; banned: boolean } | null
  profile: (ArtistCard & { bio: string | null; members: { name: string; role: string }[] | null; since_year: number | null; municipality_id: number | null; administrative_region_id: number | null
    available_for_hire: boolean; fee_notes: string | null; status: string; lat: number | null; lng: number | null; geo_source: 'gps' | 'pin' | null; geo_consent: boolean; tags: string[]; segment_keys: string[]; occupation_keys: string[]; links: LinkItem[] }) | null
  counts: { new_bookings: number }
}
export interface Booking {
  id: number; status: 'new' | 'replied' | 'accepted' | 'declined' | 'cancelled'; event_type: string; event_type_label: string; event_date: string; municipality: string | null; venue: string | null
  audience: number | null; duration_min: number | null; budget_cents: number | null; message: string; reply: string | null; quote_cents: number | null; replied_at: string | null; created_at: string; read: boolean
  artist: { name: string; url_path: string } | null; contact: { name: string; phone: string | null; email: string | null } | null
}
export interface BudgetItem { category: string; description: string; unit: string; qty: number; unit_cents: number }
export interface ScheduleItem { stage: string; from: number; to: number; activities: string }
export interface TeamItem { name: string; role: string; bio: string }
export interface Advisory { id: number; status: string; stage: string | null; stage_label: string | null; quote_cents: number | null; plan: { id: number; name: string; price_cents: number | null } | null; advisor: string | null; request_message: string | null; created_at: string }
export interface ProjectCard { id: number; title: string; program: string; program_label: string; call_name: string | null; call_deadline: string | null; area: string; area_label: string; total_cents: number; status: string; status_label: string; advisory: Advisory | null; updated_at: string }
export interface Project extends ProjectCard {
  summary: string | null; objectives: string | null; justification: string | null; target_audience: string | null; accessibility: string | null; democratization: string | null; communication: string | null
  duration_months: number | null; start_month: string | null; budget: BudgetItem[]; schedule: ScheduleItem[]; team: TeamItem[]; checklist: string[]
  totals: { key: string; label: string; cents: number }[]; missing: string[]; notes: { id: number; body: string; internal: boolean; from_team: boolean; author: string | null; created_at: string }[]
}
export interface Plan { id: number; name: string; description: string; price_cents: number | null }

export interface Facets {
  segments: { key: string; label: string; count: number }[]; kinds: { key: string; label: string; segment: string | null; count: number }[]
  ufs: { uf: string; name: string; count: number }[]; municipalities: { id: number; name: string; uf: string; count: number }[]; regions: { id: number; name: string; count: number }[]
}
export interface NewsSource { id: number; name: string; site_url: string | null; scope: 'federal' | 'estadual' | 'municipal' | 'outro'; scope_label: string; uf: string | null; municipality: string | null; segment: string | null; segment_label: string | null }
export interface NewsItem { id: number; title: string; summary: string | null; url: string; categories: string[]; published_at: string; source: NewsSource }
export interface Credential {
  id: number; type: 'diploma' | 'certificate' | 'course' | 'award' | 'recognition' | 'grant'; type_label: string; title: string; issuer: string | null; year: number | null; month: number | null
  level: string | null; credential_code: string | null; url: string | null; description: string | null; sort: number; verified: boolean; image: Photo | null; image_status: string | null
}
export interface Activity {
  id: number; kind: string; kind_label: string; title: string; organization: string | null; role: string | null; place: string | null; municipality_id: number | null; municipality: { name: string; uf: string } | null
  start_year: number; start_month: number | null; end_year: number | null; end_month: number | null; current: boolean; description: string | null; url: string | null
}
export interface ResumeCounts { awards: number; diplomas: number; certificates: number; grants: number; activities: number; verified: number }

import type { EmbedVideo } from '@/components/LessonContent'

// Cursos da Quebrada (ADR-053/055)
export type CourseVideo = EmbedVideo
export interface CourseCard {
  id: number; slug: string; title: string; subtitle: string | null; area_slug: string | null; area: string | null; level: string; level_label: string; instructor: string | null
  featured: boolean; lessons_count: number; minutes: number; providers: string[]; text_lessons: number; thumbnail_url: string | null; published_at: string | null; views: number; url_path: string
  my_done: number | null; my_percent: number | null
}
export interface CourseLesson {
  id: number; module: string | null; title: string; description: string | null; duration_minutes: number | null; position: number; video: CourseVideo | null
  content: string | null; embeds: Record<string, CourseVideo>; reading_minutes: number
}
export interface CourseDetail extends CourseCard { description: string | null; lessons: CourseLesson[]; my_done_ids: number[] | null; related: CourseCard[] }
export interface Area { slug: string; name: string }

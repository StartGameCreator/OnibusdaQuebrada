import { Loader2 } from 'lucide-react'

export function Loading({ label = 'Carregando…' }: { label?: string }) {
  return <div role="status" className="flex items-center justify-center gap-2 p-10 text-neutral-500"><Loader2 className="animate-spin" size={20} /> {label}</div>
}

export function ErrorState({ error }: { error: unknown }) {
  return <p role="alert" className="surface m-4 p-4 text-sm text-alert">{error instanceof Error ? error.message : 'Algo deu errado.'}</p>
}

/** "há 5 min", "há 3 h", ou data. */
export function timeAgo(iso: string): string {
  const diff = (Date.now() - new Date(iso).getTime()) / 60000
  if (diff < 1) return 'agora'
  if (diff < 60) return `há ${Math.floor(diff)} min`
  if (diff < 24 * 60) return `há ${Math.floor(diff / 60)} h`
  return new Date(iso).toLocaleDateString('pt-BR', { day: '2-digit', month: 'short', year: diff > 300 * 24 * 60 ? 'numeric' : undefined })
}

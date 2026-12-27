import { Link } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { Lock } from 'lucide-react'
import { api } from '@/services/api'
import { Loading, PageHeader } from '@/components/States'
import type { Room } from '@/types'

export function RoomsPage() {
  const q = useQuery({ queryKey: ['rooms'], queryFn: () => api<{ data: Room[] }>('/radio-web/chat/rooms'), refetchInterval: 30_000 })
  return (
    <>
      <PageHeader title="Salas de bate-papo" subtitle="Todo mundo conversa junto, sem mensagens privadas." action={<Link to="/regras" className="text-sm text-brand underline">Regras</Link>} />
      {q.isLoading ? <Loading /> : (
        <ul className="grid gap-3 px-4 sm:grid-cols-2">
          {q.data?.data.map((r) => (
            <li key={r.slug} className="min-w-0">
              <Link to={`/salas/${r.slug}`} className="flex items-center gap-3 rounded-2xl bg-white/5 p-4 hover:bg-white/10">
                <span className="text-3xl" aria-hidden="true">{r.emoji ?? '💬'}</span>
                <span className="min-w-0 flex-1">
                  <span className="flex items-center gap-1 font-bold">{r.name}{r.is_locked && <Lock size={14} aria-label="Fechada" />}</span>
                  {r.description && <span className="block truncate text-sm text-neutral-400">{r.description}</span>}
                </span>
                {!!r.recent_messages && <span className="rounded-full bg-hype px-2 text-xs font-bold">{r.recent_messages}</span>}
              </Link>
            </li>
          ))}
        </ul>
      )}
    </>
  )
}

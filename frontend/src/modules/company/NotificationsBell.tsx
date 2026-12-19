import { useEffect, useRef, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Bell } from 'lucide-react'
import { api } from '@/services/api'
import type { AppNotificationItem } from '@/types/api'

/** Sino da central: chegadas/saídas em terminais configuradas para avisar a empresa. */
export function NotificationsBell({ companyId }: { companyId: number }) {
  const qc = useQueryClient()
  const [open, setOpen] = useState(false)
  const key = ['company', companyId, 'notifications']
  const q = useQuery({
    queryKey: key,
    queryFn: () => api<{ unread: number; data: AppNotificationItem[] }>(`/admin/companies/${companyId}/notifications`),
    refetchInterval: 20_000,
  })
  const read = useMutation({
    mutationFn: () => api(`/admin/companies/${companyId}/notifications/read`, { method: 'POST' }),
    onSuccess: () => qc.invalidateQueries({ queryKey: key }),
  })

  // Som curto quando chega aviso novo
  const last = useRef(0)
  useEffect(() => {
    const unread = q.data?.unread ?? 0
    if (unread > last.current) navigator.vibrate?.(100)
    last.current = unread
  }, [q.data?.unread])

  const unread = q.data?.unread ?? 0
  return (
    <div className="relative">
      <button className="btn-ghost relative min-h-11 px-3" aria-label={`Avisos da central (${unread} não lidos)`} aria-expanded={open}
        onClick={() => { setOpen(!open); if (!open && unread) read.mutate() }}>
        <Bell size={20} />
        {unread > 0 && <span className="absolute right-1 top-1 rounded-full bg-alert px-1.5 text-[10px] font-bold text-white">{unread}</span>}
      </button>
      {open && (
        <div className="surface absolute right-0 z-20 mt-2 max-h-96 w-80 overflow-y-auto p-2">
          {q.data?.data.length === 0 && <p className="p-3 text-sm text-neutral-500">Nenhum aviso.</p>}
          {q.data?.data.map((n) => (
            <div key={n.id} className={`rounded-xl p-2 text-sm ${n.read ? '' : 'bg-brand/20'}`}>
              <p className="font-semibold">{n.title}</p>
              <p className="text-neutral-600 dark:text-neutral-300">{n.body}</p>
              <p className="text-[11px] text-neutral-500">{new Date(n.created_at).toLocaleString('pt-BR')}</p>
            </div>
          ))}
        </div>
      )}
    </div>
  )
}

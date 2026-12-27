import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Loader2, Settings } from 'lucide-react'
import { ECOSYSTEM } from '@/ecosystem'
import { api } from '@/services/api'
import { useAuthStore, type Me } from '@/stores/authStore'

/** Papéis com acesso ao /admin: iguais ao ADMIN_ROLES do frontend (tests/adminAccess.test.ts confere). */
const ADMIN_ROLES = ['super_admin', 'regional_admin', 'transport_company', 'fleet_manager', 'inspector', 'commercial_manager', 'moderator', 'radio_admin', 'news_editor', 'news_reporter', 'culture_advisor', 'woodwork_admin', 'boteco_admin', 'boteco_coordinator', 'mechanic_admin', 'delivery_admin', 'tv_editor', 'tv_contributor']

/**
 * Atalho do menu lateral para o painel de controle, só para quem é da equipe. Abre o painel já
 * conectado com um código de uso único. Esconder aqui é conforto: quem autoriza é o servidor.
 * Arquivo idêntico nos 16 sites com menu lateral.
 */
export function AdminAccess() {
  const token = useAuthStore((s) => s.token)
  const stored = useAuthStore((s) => s.me)
  const [opening, setOpening] = useState(false)
  // Mesma chave do Messenger: a conta é buscada uma vez só
  const q = useQuery({ queryKey: ['messenger-auth-me', token], queryFn: () => api<{ data: Me }>('/me'), enabled: !!token && !stored, staleTime: Infinity, retry: false })
  const me = stored ?? q.data?.data
  if (!token || !me?.roles?.some((r) => ADMIN_ROLES.includes(r))) return null

  const enter = () => {
    setOpening(true)
    api<{ url: string }>('/auth/handoff', { method: 'POST', body: { app: 'onibus', to: 'painel' } })
      .then(({ url }) => window.location.assign(url))
      // Sem o código, o painel ainda abre e pede o login por lá
      .catch(() => window.location.assign(`${ECOSYSTEM.onibus.url}/admin`))
      .finally(() => setOpening(false))
  }

  return (
    <button type="button" onClick={enter} disabled={opening} className="mx-4 mt-4 flex shrink-0 items-center gap-3 rounded-2xl bg-ink p-3 text-left text-paper ring-2 ring-brand hover:bg-neutral-800 disabled:opacity-70">
      <span className="grid size-10 shrink-0 place-items-center rounded-xl bg-brand text-ink">{opening ? <Loader2 size={20} className="animate-spin" /> : <Settings size={20} />}</span>
      <span className="min-w-0 font-extrabold">{opening ? 'Abrindo…' : 'Configurações Administrativas'}</span>
    </button>
  )
}

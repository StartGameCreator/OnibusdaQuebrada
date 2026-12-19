import type { ReactNode } from 'react'
import { Navigate, useLocation } from 'react-router'
import { Loading } from '@/components/States'
import { hasRole } from '@/stores/authStore'
import { useMe } from './useMe'

/** Protege rotas no cliente. A autorização real é sempre do backend. */
export function RequireAuth({ roles, children }: { roles?: string[]; children: ReactNode }) {
  const { me, isLoading, isAuthenticated } = useMe()
  const location = useLocation()

  if (!isAuthenticated) return <Navigate to="/entrar" replace state={{ from: location.pathname }} />
  if (isLoading || !me) return <Loading />
  if (roles && !hasRole(me, ...roles)) {
    return (
      <div className="p-6 text-center">
        <h1 className="text-xl font-bold">Acesso restrito</h1>
        <p className="mt-1 text-sm text-neutral-500">Seu perfil ainda não tem permissão para esta área. Se você é profissional do transporte, solicite o vínculo com sua empresa no Perfil.</p>
      </div>
    )
  }
  return <>{children}</>
}

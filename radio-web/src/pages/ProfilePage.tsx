import { Link } from 'react-router'
import { useQueryClient } from '@tanstack/react-query'
import { api } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { useChatMe, useMe } from '@/hooks/useMe'
import { Loading, PageHeader } from '@/components/States'
import { ChatProfileForm } from './ChatProfileForm'

export function ProfilePage() {
  const token = useAuthStore((s) => s.token)
  const clear = useAuthStore((s) => s.clear)
  const qc = useQueryClient()
  const { me } = useMe()
  const chat = useChatMe()

  if (!token) return (
    <>
      <PageHeader title="Perfil" />
      <div className="space-y-3 px-4">
        <p className="text-neutral-300">Entre para participar das salas e pedir músicas.</p>
        <Link to="/entrar" className="btn-primary w-full">Entrar com Google</Link>
        <Links />
      </div>
    </>
  )

  const logout = async () => {
    await api('/auth/logout', { method: 'POST' }).catch(() => {})
    clear()
    qc.clear()
  }

  return (
    <>
      <PageHeader title="Perfil" subtitle={me?.name} />
      <div className="space-y-4 px-4">
        {chat.isLoading ? <Loading /> : chat.data && <ChatProfileForm me={chat.data.data} />}
        {chat.data?.data.is_moderator && <Link to="/moderacao" className="btn-dark w-full">Fila de moderação</Link>}
        <button className="btn-ghost w-full text-alert" onClick={logout}>Sair</button>
        <p className="text-xs text-neutral-500">Sua conta é a mesma do Ônibus da Quebrada. Para baixar seus dados ou pedir a exclusão, use o Perfil do app Ônibus da Quebrada (LGPD).</p>
        <Links />
      </div>
    </>
  )
}

function Links() {
  return (
    <nav className="flex flex-wrap gap-4 pt-4 text-sm text-neutral-400" aria-label="Informações">
      <Link to="/regras" className="underline">Regras das salas</Link>
      <Link to="/privacidade" className="underline">Privacidade</Link>
    </nav>
  )
}

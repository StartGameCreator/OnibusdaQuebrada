import { Link, Outlet } from 'react-router'
import { ArrowLeft } from 'lucide-react'
import { LogoMark } from '@/components/Logo'

/** Layout operacional: alto contraste, sem anúncios, sem chat, poucos elementos. */
export function OperatorLayout() {
  return (
    <div className="min-h-dvh bg-ink text-paper">
      <header className="flex items-center gap-3 px-4 py-3">
        <Link to="/" className="btn-ghost -ml-3 min-h-10 px-3" aria-label="Voltar ao início">
          <ArrowLeft size={20} />
        </Link>
        <LogoMark size={28} />
        <span className="font-bold">Área operacional</span>
      </header>
      <main className="mx-auto max-w-lg px-4 pb-10">
        <Outlet />
      </main>
    </div>
  )
}

import { Settings } from 'lucide-react'
import { isStaff, useHandoff, useMe } from '@/services/session'

/** Botão do painel de controle, só para a equipe. Abre o painel já conectado; quem autoriza é o servidor. */
export function AdminAccess({ className = '' }: { className?: string }) {
  const { me } = useMe()
  const handoff = useHandoff()
  if (!isStaff(me)) return null
  return (
    <div className={className}>
      <button type="button" onClick={() => handoff.mutate('painel')} disabled={handoff.isPending} className="flex w-full items-center gap-3 rounded-2xl bg-ink p-3 text-left text-paper transition hover:bg-neutral-800 disabled:opacity-60">
        <span className="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-brand text-ink"><Settings className="h-5 w-5" aria-hidden /></span>
        <span className="min-w-0 font-bold">{handoff.isPending ? 'Abrindo…' : 'Configurações Administrativas'}</span>
      </button>
      {handoff.error && <p className="mt-2 text-sm text-alert">{(handoff.error as Error).message}</p>}
    </div>
  )
}

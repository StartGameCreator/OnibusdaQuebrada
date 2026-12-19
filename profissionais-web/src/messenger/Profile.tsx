import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowLeft, Ban, MapPin, MessageSquare, UserMinus, UserPlus } from 'lucide-react'
import { messengerApi } from './api'
import { Avatar, PresenceLines } from './Presence'
import { useMessengerUi } from './store'

/** Perfil de uma pessoa: linha "♫ Ouvindo" em cima, de onde está conectada e ações. */
export function Profile({ userId }: { userId: number }) {
  const ui = useMessengerUi()
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['msgr', 'person', userId], queryFn: () => messengerApi.person(userId), refetchInterval: 45_000 })
  const [confirm, setConfirm] = useState<'block' | 'remove' | null>(null)
  const done = () => { void qc.invalidateQueries({ queryKey: ['msgr'] }) }
  const invite = useMutation({ mutationFn: () => messengerApi.invite(userId), onSuccess: done })
  const open = useMutation({ mutationFn: () => messengerApi.open(userId), onSuccess: (r) => ui.openConversation(r.data.id) })
  const remove = useMutation({ mutationFn: () => messengerApi.disconnect(userId), onSuccess: () => { setConfirm(null); done() } })
  const block = useMutation({ mutationFn: () => messengerApi.block(userId), onSuccess: () => { ui.showProfile(null); done() } })
  const p = q.data?.data
  const err = (invite.error || open.error || remove.error || block.error || q.error) as Error | null

  return (
    <div className="flex min-h-0 flex-1 flex-col overflow-y-auto">
      <button onClick={() => ui.showProfile(null)} className="flex items-center gap-1 px-3 py-2 text-sm font-semibold text-neutral-600 hover:text-neutral-900"><ArrowLeft size={16} /> Voltar</button>
      {p && (
        <div className="px-4 pb-4 text-center">
          {/* Linha superior, como no MSN: o que está tocando para a pessoa */}
          {p.presence?.listening && <div className="mx-auto mb-3 w-fit max-w-full rounded-full bg-[#6a4ce2]/10 px-3 py-1"><PresenceLines presence={{ ...p.presence, online: null, where: null, status_text: null }} /></div>}
          <div className="mx-auto w-fit"><Avatar person={p} presence={p.presence} size={88} /></div>
          <h3 className="mt-2 text-lg font-extrabold">{p.name}</h3>
          {p.headline && <p className="text-sm text-neutral-600">{p.headline}</p>}
          {p.city && <p className="mt-1 flex items-center justify-center gap-1 text-xs text-neutral-500"><MapPin size={12} /> {p.city}</p>}
          {p.presence && <div className="mt-2"><PresenceLines presence={{ ...p.presence, listening: null }} /></div>}
          {p.connection.status !== 'accepted' && <p className="mt-2 text-xs text-neutral-500">Presença e o que está ouvindo aparecem só para conexões.</p>}
          <div className="mt-4 flex flex-wrap justify-center gap-2">
            {p.connection.status === 'accepted' && <button onClick={() => open.mutate()} className="flex items-center gap-1 rounded-full bg-neutral-900 px-4 py-2 text-sm font-semibold text-white"><MessageSquare size={16} /> Mensagem</button>}
            {p.connection.status === 'none' && <button onClick={() => invite.mutate()} className="flex items-center gap-1 rounded-full bg-neutral-900 px-4 py-2 text-sm font-semibold text-white"><UserPlus size={16} /> Conectar</button>}
            {p.connection.status === 'pending' && <span className="rounded-full bg-neutral-100 px-4 py-2 text-sm">{p.connection.direction === 'sent' ? 'Convite enviado' : 'Convite recebido: veja em Convites'}</span>}
            {p.connection.status === 'accepted' && <button onClick={() => setConfirm('remove')} className="flex items-center gap-1 rounded-full border border-neutral-300 px-4 py-2 text-sm"><UserMinus size={16} /> Remover conexão</button>}
            <button onClick={() => setConfirm('block')} className="flex items-center gap-1 rounded-full border border-red-300 px-4 py-2 text-sm text-red-700"><Ban size={16} /> Bloquear</button>
          </div>
          {confirm && (
            <div role="alertdialog" className="mt-3 rounded-xl border border-neutral-200 p-3 text-sm">
              <p>{confirm === 'block' ? `Bloquear ${p.name}? Vocês deixam de ser conexões e ninguém consegue escrever ou convidar.` : `Remover ${p.name} das conexões? A conversa fica só para leitura.`}</p>
              <div className="mt-2 flex justify-center gap-2">
                <button onClick={() => setConfirm(null)} className="rounded-full border px-3 py-1">Cancelar</button>
                <button onClick={() => (confirm === 'block' ? block.mutate() : remove.mutate())} className="rounded-full bg-red-600 px-3 py-1 font-semibold text-white">Confirmar</button>
              </div>
            </div>
          )}
        </div>
      )}
      {err && <p role="alert" className="mx-3 rounded-lg bg-red-50 p-2 text-xs text-red-800">{err.message}</p>}
    </div>
  )
}

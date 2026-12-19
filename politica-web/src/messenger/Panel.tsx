import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Check, Search, Settings, UserPlus, X } from 'lucide-react'
import { messengerApi } from './api'
import { Avatar, PresenceLines } from './Presence'
import { useMessengerUi } from './store'
import type { MyProfile } from './types'

type Tab = 'conversas' | 'conexoes' | 'convites' | 'buscar'
const ago = (iso: string | null) => {
  if (!iso) return ''
  const m = (Date.now() - new Date(iso).getTime()) / 60000
  return m < 1 ? 'agora' : m < 60 ? `${Math.floor(m)} min` : m < 1440 ? `${Math.floor(m / 60)} h` : new Date(iso).toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit' })
}

/** Lista do Messenger: conversas, conexões (com presença), convites e busca de pessoas. */
export function Panel({ me, invitations, onSettings }: { me: MyProfile; invitations: number; onSettings: () => void }) {
  const [tab, setTab] = useState<Tab>('conversas')
  const ui = useMessengerUi()
  const qc = useQueryClient()
  const convs = useQuery({ queryKey: ['msgr', 'conversations'], queryFn: () => messengerApi.conversations(), enabled: tab === 'conversas', refetchInterval: 30_000 })
  const contacts = useQuery({ queryKey: ['msgr', 'connections'], queryFn: messengerApi.connections, enabled: tab === 'conexoes', refetchInterval: 60_000 })
  const invites = useQuery({ queryKey: ['msgr', 'invitations'], queryFn: messengerApi.invitations, enabled: tab === 'convites' })
  const [q, setQ] = useState('')
  const search = useQuery({ queryKey: ['msgr', 'search', q], queryFn: () => messengerApi.search(q), enabled: tab === 'buscar' && q.trim().length >= 2 })
  const refresh = () => { void qc.invalidateQueries({ queryKey: ['msgr'] }) }
  const respond = useMutation({ mutationFn: ({ id, accept }: { id: number; accept: boolean }) => messengerApi.respond(id, accept), onSuccess: refresh })
  const withdraw = useMutation({ mutationFn: (id: number) => messengerApi.withdraw(id), onSuccess: refresh })
  const invite = useMutation({ mutationFn: (id: number) => messengerApi.invite(id), onSuccess: refresh })
  const open = useMutation({ mutationFn: (userId: number) => messengerApi.open(userId), onSuccess: (r) => ui.openConversation(r.data.id) })

  const tabs: [Tab, string][] = [['conversas', 'Conversas'], ['conexoes', 'Conexões'], ['convites', `Convites${invitations ? ` (${invitations})` : ''}`], ['buscar', 'Buscar']]
  const row = 'flex w-full items-center gap-3 px-3 py-2.5 text-left hover:bg-neutral-50'

  return (
    <div className="flex min-h-0 flex-1 flex-col">
      <div className="flex items-center gap-2 border-b border-neutral-200 px-3 py-2">
        <Avatar person={me} presence={{ online: true, where: null, listening: null, status_text: null }} size={32} />
        <span className="min-w-0 flex-1"><span className="block truncate text-sm font-bold">{me.name}</span><span className="block truncate text-[11px] text-neutral-500">{me.status_text || me.headline || 'Messenger da Daquebrada'}</span></span>
        <button onClick={onSettings} className="rounded-full p-2 hover:bg-neutral-100" aria-label="Configurações do Messenger"><Settings size={18} /></button>
      </div>
      <div role="tablist" className="flex border-b border-neutral-200 text-xs font-semibold">
        {tabs.map(([k, l]) => <button key={k} role="tab" aria-selected={tab === k} onClick={() => setTab(k)} className={`flex-1 border-b-2 py-2 ${tab === k ? 'border-neutral-900 text-neutral-900' : 'border-transparent text-neutral-500'}`}>{l}</button>)}
      </div>
      <div className="min-h-0 flex-1 overflow-y-auto">
        {tab === 'conversas' && (
          (convs.data?.data.length ?? 0) === 0
            ? <p className="p-6 text-center text-sm text-neutral-500">Nenhuma conversa ainda. Abra uma pela aba Conexões.</p>
            : convs.data?.data.map((c) => (
              <button key={c.id} className={row} onClick={() => ui.openConversation(c.id)}>
                <Avatar person={c.person} presence={c.presence} />
                <span className="min-w-0 flex-1">
                  <span className="flex items-baseline justify-between gap-2"><span className={`truncate text-sm ${c.unread ? 'font-bold' : 'font-semibold'}`}>{c.person.name}</span><span className="shrink-0 text-[11px] text-neutral-400">{ago(c.last_message?.at ?? null)}</span></span>
                  <PresenceLines presence={c.presence ? { ...c.presence, online: null, where: null, status_text: null } : null} compact />
                  <span className={`block truncate text-xs ${c.unread ? 'font-semibold text-neutral-900' : 'text-neutral-500'}`}>{c.last_message?.deleted ? 'Mensagem apagada' : `${c.last_message?.from_me ? 'Você: ' : ''}${c.last_message?.text ?? ''}`}</span>
                </span>
                {c.unread > 0 && <span className="grid min-w-5 place-items-center rounded-full bg-[#dc3c3d] px-1.5 text-[11px] font-bold text-white">{c.unread}</span>}
              </button>
            ))
        )}
        {tab === 'conexoes' && (
          (contacts.data?.data.length ?? 0) === 0
            ? <p className="p-6 text-center text-sm text-neutral-500">Você ainda não tem conexões. Procure pessoas na aba Buscar.</p>
            : contacts.data?.data.map((p) => (
              <div key={p.user_id} className={row}>
                <button onClick={() => ui.showProfile(p.user_id)} className="flex min-w-0 flex-1 items-center gap-3 text-left">
                  <Avatar person={p} presence={p.presence} />
                  <span className="min-w-0"><span className="block truncate text-sm font-semibold">{p.name}</span><PresenceLines presence={p.presence} compact /></span>
                </button>
                <button onClick={() => open.mutate(p.user_id)} className="rounded-full border border-neutral-300 px-3 py-1 text-xs font-semibold hover:bg-neutral-100">Mensagem</button>
              </div>
            ))
        )}
        {tab === 'convites' && (
          <div>
            <p className="px-3 pt-3 text-xs font-bold uppercase text-neutral-500">Recebidos</p>
            {(invites.data?.data.received.length ?? 0) === 0 && <p className="px-3 py-2 text-sm text-neutral-500">Nenhum convite.</p>}
            {invites.data?.data.received.map((i) => i.person && (
              <div key={i.id} className={row}>
                <button className="flex min-w-0 flex-1 items-center gap-3 text-left" onClick={() => ui.showProfile(i.person!.user_id)}>
                  <Avatar person={i.person} /><span className="min-w-0"><span className="block truncate text-sm font-semibold">{i.person.name}</span><span className="block truncate text-xs text-neutral-500">{i.person.headline}</span></span>
                </button>
                <button onClick={() => respond.mutate({ id: i.id, accept: false })} className="rounded-full p-2 hover:bg-neutral-100" aria-label={`Recusar ${i.person.name}`}><X size={18} /></button>
                <button onClick={() => respond.mutate({ id: i.id, accept: true })} className="rounded-full bg-neutral-900 p-2 text-white" aria-label={`Aceitar ${i.person.name}`}><Check size={18} /></button>
              </div>
            ))}
            <p className="px-3 pt-4 text-xs font-bold uppercase text-neutral-500">Enviados</p>
            {(invites.data?.data.sent.length ?? 0) === 0 && <p className="px-3 py-2 text-sm text-neutral-500">Nenhum convite pendente.</p>}
            {invites.data?.data.sent.map((i) => i.person && (
              <div key={i.id} className={row}>
                <Avatar person={i.person} /><span className="min-w-0 flex-1 truncate text-sm">{i.person.name}</span>
                <button onClick={() => withdraw.mutate(i.id)} className="text-xs font-semibold text-neutral-500 underline">Cancelar</button>
              </div>
            ))}
          </div>
        )}
        {tab === 'buscar' && (
          <div>
            <div className="relative p-3"><Search size={16} className="absolute left-6 top-6 text-neutral-400" /><input autoFocus className="w-full rounded-full border border-neutral-300 py-2 pl-9 pr-3 text-sm" placeholder="Nome ou título" value={q} onChange={(e) => setQ(e.target.value)} aria-label="Buscar pessoas" /></div>
            {me.age_band === 'teen' && <p className="px-3 pb-2 text-xs text-neutral-500">Você pode convidar pessoas que conhece. Menores de 18 não aparecem na busca.</p>}
            {search.data?.data.map((p) => (
              <div key={p.user_id} className={row}>
                <button className="flex min-w-0 flex-1 items-center gap-3 text-left" onClick={() => ui.showProfile(p.user_id)}>
                  <Avatar person={p} /><span className="min-w-0"><span className="block truncate text-sm font-semibold">{p.name}</span><span className="block truncate text-xs text-neutral-500">{[p.headline, p.city].filter(Boolean).join(' · ')}</span></span>
                </button>
                {p.connection.status === 'none' && <button onClick={() => invite.mutate(p.user_id)} className="flex items-center gap-1 rounded-full border border-neutral-900 px-3 py-1 text-xs font-semibold"><UserPlus size={14} /> Conectar</button>}
                {p.connection.status === 'pending' && <span className="text-xs text-neutral-500">{p.connection.direction === 'sent' ? 'Convite enviado' : 'Te convidou'}</span>}
                {p.connection.status === 'accepted' && <button onClick={() => open.mutate(p.user_id)} className="rounded-full border border-neutral-300 px-3 py-1 text-xs font-semibold">Mensagem</button>}
              </div>
            ))}
            {q.trim().length >= 2 && search.data?.data.length === 0 && <p className="p-4 text-center text-sm text-neutral-500">Ninguém encontrado.</p>}
            {(invite.error || open.error) && <p role="alert" className="mx-3 rounded-lg bg-red-50 p-2 text-xs text-red-800">{((invite.error || open.error) as Error).message}</p>}
          </div>
        )}
      </div>
    </div>
  )
}

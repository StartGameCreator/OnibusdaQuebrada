import { useEffect, useRef, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { ChevronDown, ChevronUp, MessageCircle, X } from 'lucide-react'
import { useAuthStore } from '@/stores/authStore'
import { getEcho } from '@/services/realtime'
import { api } from '@/services/api'
import { messengerApi } from './api'
import { Avatar } from './Presence'
import { Panel } from './Panel'
import { Profile } from './Profile'
import { Setup } from './Setup'
import { ChatWindow } from './ChatWindow'
import { useMessengerUi } from './store'
import type { AppKey, Message } from './types'

/**
 * Messenger da Daquebrada, no estilo do LinkedIn: barra "Mensagens" no canto inferior direito
 * (desktop) que abre a lista; conversas em janelas ao lado. No celular, botão flutuante e telas
 * cheias. Montado nos três sites e no app (exceto a tela de condução do motorista).
 *
 * Presença: envia "estou aqui" a cada minuto com o app de origem e se a rádio está tocando.
 * O servidor só mostra isso a conexões e só se a pessoa ligou cada opção no perfil.
 */
export function MessengerDock({ app, listening = false, mobileOffset = 'bottom-24', desktopOffset = '' }: { app: AppKey; listening?: boolean; mobileOffset?: string; desktopOffset?: string }) {
  const token = useAuthStore((s) => s.token)
  const me = useAuthStore((s) => s.me) as { id: number; name: string } | null
  // Alguns sites não carregam a conta logada sozinhos: busca aqui quando falta
  const meQuery = useQuery({ queryKey: ['messenger-auth-me', token], queryFn: () => api<{ data: { id: number; name: string } }>('/me'), enabled: !!token && !me, staleTime: Infinity, retry: false })
  useEffect(() => {
    if (meQuery.data && !me) (useAuthStore.getState().setMe as (m: unknown) => void)(meQuery.data.data)
  }, [meQuery.data, me])
  if (!token || !me) return null
  return <Dock app={app} listening={listening} mobileOffset={mobileOffset} desktopOffset={desktopOffset} myId={me.id} myName={me.name} />
}

function Dock({ app, listening, mobileOffset, desktopOffset, myId, myName }: { app: AppKey; listening: boolean; mobileOffset: string; desktopOffset: string; myId: number; myName: string }) {
  const ui = useMessengerUi()
  const qc = useQueryClient()
  const profile = useQuery({ queryKey: ['msgr', 'me'], queryFn: messengerApi.me, staleTime: 5 * 60_000 })
  const active = !!profile.data?.data && !profile.data.data.banned
  const realtime = !!getEcho()
  const summary = useQuery({ queryKey: ['msgr', 'summary'], queryFn: messengerApi.summary, enabled: active, refetchInterval: realtime ? 90_000 : 30_000 })
  const [settings, setSettings] = useState(false)

  // Presença: a cada minuto enquanto a página está visível ou a rádio toca
  const listeningRef = useRef(listening)
  listeningRef.current = listening
  useEffect(() => {
    if (!active) return
    const beat = () => { if (document.visibilityState === 'visible' || listeningRef.current) void messengerApi.presence(app, listeningRef.current).catch(() => {}) }
    beat()
    const t = setInterval(beat, 60_000)
    document.addEventListener('visibilitychange', beat)
    return () => { clearInterval(t); document.removeEventListener('visibilitychange', beat) }
  }, [active, app])
  useEffect(() => { if (active) void messengerApi.presence(app, listening).catch(() => {}) }, [listening]) // eslint-disable-line react-hooks/exhaustive-deps

  // Tempo real no canal pessoal user.{id}
  useEffect(() => {
    const echo = getEcho()
    if (!echo || !active) return
    const ch = echo.private(`user.${myId}`)
    const onMessage = (m: Message) => {
      void qc.invalidateQueries({ queryKey: ['msgr', 'messages', m.conversation_id] })
      void qc.invalidateQueries({ queryKey: ['msgr', 'conversations'] })
      void qc.invalidateQueries({ queryKey: ['msgr', 'summary'] })
      if (m.sender_id !== myId && !useMessengerUi.getState().windows.includes(m.conversation_id) && window.innerWidth >= 1024) ui.openConversation(m.conversation_id)
    }
    ch.listen('.messenger.message', onMessage)
    ch.listen('.messenger.message.updated', (m: Message) => void qc.invalidateQueries({ queryKey: ['msgr', 'messages', m.conversation_id] }))
    ch.listen('.messenger.read', (e: { conversation_id: number }) => void qc.invalidateQueries({ queryKey: ['msgr', 'messages', e.conversation_id] }))
    ch.listen('.messenger.typing', (e: { conversation_id: number }) => ui.setTyping(e.conversation_id))
    ch.listen('.messenger.invite', () => void qc.invalidateQueries({ queryKey: ['msgr'] }))
    ch.listen('.messenger.connection', () => void qc.invalidateQueries({ queryKey: ['msgr'] }))
    return () => {
      for (const ev of ['.messenger.message', '.messenger.message.updated', '.messenger.read', '.messenger.typing', '.messenger.invite', '.messenger.connection']) ch.stopListening(ev)
    }
  }, [active, myId]) // eslint-disable-line react-hooks/exhaustive-deps

  const unread = summary.data?.data.unread ?? 0
  const invitations = summary.data?.data.invitations ?? 0
  const badge = unread + invitations
  const myCard = profile.data?.data ?? { name: myName, photo_url: null }
  const body = !profile.data ? null
    : profile.data.data?.banned ? <p className="p-4 text-sm text-neutral-600">Seu acesso ao Messenger foi suspenso pela moderação.</p>
      : !profile.data.data || settings
        ? <div className="min-h-0 flex-1 overflow-y-auto"><Setup current={profile.data.data} minAge={profile.data.meta.min_age} defaultName={myName} onDone={() => { setSettings(false); void qc.invalidateQueries({ queryKey: ['msgr'] }) }} /></div>
        : ui.profileId ? <Profile userId={ui.profileId} />
          : <Panel me={profile.data.data} invitations={invitations} onSettings={() => setSettings(true)} />

  return (
    <div className={`pointer-events-none fixed inset-x-0 bottom-0 z-[70] flex items-end justify-end gap-3 lg:right-4 lg:left-auto ${desktopOffset}`}>
      {ui.windows.map((id) => <ChatWindow key={id} id={id} myId={myId} realtime={realtime} />)}

      {/* Celular: botão flutuante */}
      {!ui.panelOpen && (
        <button onClick={() => ui.togglePanel(true)} aria-label={`Abrir Messenger${badge ? `, ${badge} novidades` : ''}`}
          className={`pointer-events-auto fixed right-4 ${mobileOffset} grid size-14 place-items-center rounded-full bg-neutral-900 text-[#FFD500] shadow-xl lg:hidden`}>
          <MessageCircle size={26} />
          {badge > 0 && <span className="absolute -right-0.5 -top-0.5 grid min-w-5 place-items-center rounded-full bg-[#dc3c3d] px-1 text-[11px] font-bold text-white">{badge}</span>}
        </button>
      )}

      {/* Painel: barra fixa no desktop; tela cheia no celular */}
      <section aria-label="Messenger" className={`pointer-events-auto flex flex-col overflow-hidden bg-white text-neutral-900 shadow-2xl ring-1 ring-black/10 lg:w-[320px] lg:rounded-t-xl ${ui.panelOpen ? 'max-lg:fixed max-lg:inset-0 max-lg:z-[75] lg:h-[540px]' : 'max-lg:hidden lg:h-12'}`}>
        <header className="flex h-12 shrink-0 cursor-pointer items-center gap-2 border-b border-neutral-200 px-3" onClick={() => ui.togglePanel()}>
          <Avatar person={myCard} size={28} />
          <span className="flex-1 text-sm font-bold">Mensagens</span>
          {badge > 0 && <span className="grid min-w-5 place-items-center rounded-full bg-[#dc3c3d] px-1.5 text-[11px] font-bold text-white">{badge}</span>}
          <span className="max-lg:hidden">{ui.panelOpen ? <ChevronDown size={18} /> : <ChevronUp size={18} />}</span>
          <button className="rounded-full p-1 lg:hidden" aria-label="Fechar Messenger" onClick={(e) => { e.stopPropagation(); ui.togglePanel(false) }}><X size={20} /></button>
        </header>
        {ui.panelOpen && body}
      </section>
    </div>
  )
}

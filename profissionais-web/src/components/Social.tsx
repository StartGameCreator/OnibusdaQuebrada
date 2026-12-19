import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import { Link } from 'react-router'
import { Check, Clock, ExternalLink, MessageCircle, MessagesSquare, UserCheck, UserPlus } from 'lucide-react'
import { API_URL } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { messengerApi } from '@/messenger/api'
import { useMessengerUi } from '@/messenger/store'

export const SOCIAL_COLOR: Record<string, string> = {
  instagram: '#E1306C', facebook: '#1877F2', tiktok: '#111111', youtube: '#FF0000', linkedin: '#0A66C2', kwai: '#FF7300', x: '#111111', threads: '#111111', pinterest: '#E60023', behance: '#1769FF',
}

/** Botão do WhatsApp: abre direto a conversa (o número passa pelo servidor, não fica na página). */
export function WhatsAppButton({ slug, full = true }: { slug: string; full?: boolean }) {
  return (
    <a href={`${API_URL}/profissionais/p/${slug}/whatsapp`} target="_blank" rel="noopener noreferrer nofollow" className={`inline-flex min-h-12 items-center justify-center gap-2 rounded-xl bg-[#25D366] px-4 font-extrabold text-ink hover:brightness-95 ${full ? 'w-full' : ''}`}>
      <MessageCircle size={20} /> Chamar no WhatsApp
    </a>
  )
}

export function SocialLinks({ items }: { items: { platform: string; label: string; url: string }[] }) {
  if (!items.length) return null
  return (
    <ul className="flex flex-wrap gap-2" aria-label="Redes sociais">
      {items.map((s) => (
        <li key={s.platform}><a href={s.url} target="_blank" rel="noopener noreferrer nofollow" className="inline-flex min-h-9 items-center gap-1.5 rounded-full px-3 text-sm font-bold text-white" style={{ background: SOCIAL_COLOR[s.platform] ?? '#171717' }}>{s.label} <ExternalLink size={13} /></a></li>
      ))}
    </ul>
  )
}

/**
 * Messenger da Daquebrada no perfil, no padrão do LinkedIn: Conectar → convite pendente → conexão aceita
 * → Mensagem (abre a conversa na janelinha do Messenger). As regras do Messenger continuam valendo.
 */
export function MessengerButtons({ userId, name }: { userId: number; name: string }) {
  const token = useAuthStore((s) => s.token)
  const me = useAuthStore((s) => s.me)
  const qc = useQueryClient()
  const ui = useMessengerUi()
  const person = useQuery({ queryKey: ['msg-person', userId], queryFn: () => messengerApi.person(userId), enabled: !!token && me?.id !== userId, retry: false })
  const refresh = () => void qc.invalidateQueries({ queryKey: ['msg-person', userId] })
  const invite = useMutation({ mutationFn: () => messengerApi.invite(userId), onSuccess: refresh })
  const respond = useMutation({ mutationFn: (id: number) => messengerApi.respond(id, true), onSuccess: refresh })
  const open = useMutation({ mutationFn: () => messengerApi.open(userId), onSuccess: (r) => { ui.openConversation(r.data.id) } })
  const btn = 'inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-xl border-2 border-[#0A66C2] px-4 font-bold'
  if (me?.id === userId) return null
  if (!token) return <Link to="/entrar" className={`${btn} text-[#0A66C2]`}><UserPlus size={18} /> Conectar no Messenger</Link>
  // Sem perfil no Messenger (ou pessoa fora da busca): abre o Messenger para configurar
  if (person.isError) return <button onClick={() => ui.togglePanel(true)} className={`${btn} text-[#0A66C2]`}><MessagesSquare size={18} /> Abrir o Messenger</button>
  const c = person.data?.data.connection
  const err = (invite.error || respond.error || open.error) as Error | null
  return (
    <div>
      {!c ? <button disabled className={`${btn} opacity-50`}><MessagesSquare size={18} /> Messenger…</button>
        : c.status === 'accepted' ? <button onClick={() => open.mutate()} disabled={open.isPending} className={`${btn} bg-[#0A66C2] text-white`}><MessagesSquare size={18} /> Mensagem</button>
        : c.status === 'pending' && c.direction === 'received' ? <button onClick={() => respond.mutate(c.id!)} className={`${btn} bg-[#0A66C2] text-white`}><UserCheck size={18} /> Aceitar conexão</button>
        : c.status === 'pending' ? <button disabled className={`${btn} text-[#0A66C2]`}><Clock size={18} /> Convite enviado</button>
        : <button onClick={() => invite.mutate()} disabled={invite.isPending} className={`${btn} text-[#0A66C2] hover:bg-[#0A66C2]/5`}><UserPlus size={18} /> Conectar</button>}
      <p className="mt-1 text-center text-xs text-neutral-500">{c?.status === 'accepted' ? <><Check size={11} className="inline" /> Vocês estão conectados no Messenger</> : `Messenger da Daquebrada: a conversa abre quando ${name.split(' ')[0]} aceitar a conexão.`}</p>
      {err && <p role="alert" className="mt-1 text-xs text-alert">{err.message}</p>}
    </div>
  )
}

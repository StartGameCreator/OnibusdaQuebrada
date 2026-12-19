import { api } from '@/services/api'
import type { Contact, ConversationItem, Invitation, Message, MyProfile, Person, Summary } from './types'

const base = '/messenger'
export const messengerApi = {
  me: () => api<{ data: MyProfile | null; meta: { min_age: number } }>(`${base}/me`),
  setup: (body: Record<string, unknown>) => api<{ data: MyProfile }>(`${base}/me`, { method: 'PUT', body }),
  summary: () => api<{ data: Summary }>(`${base}/summary`),
  presence: (app: string, listening: boolean) => api<void>(`${base}/presence`, { method: 'POST', body: { app, listening } }),
  search: (q: string) => api<{ data: (Person & { connection: Person['connection'] })[] }>(`${base}/people?q=${encodeURIComponent(q)}`),
  person: (id: number) => api<{ data: Person }>(`${base}/people/${id}`),
  connections: () => api<{ data: Contact[] }>(`${base}/connections`),
  disconnect: (id: number) => api<void>(`${base}/connections/${id}`, { method: 'DELETE' }),
  invitations: () => api<{ data: { received: Invitation[]; sent: Invitation[] } }>(`${base}/invitations`),
  invite: (userId: number) => api<{ data: { id: number; status: string } }>(`${base}/invitations`, { method: 'POST', body: { user_id: userId } }),
  respond: (id: number, accept: boolean) => api<unknown>(`${base}/invitations/${id}/respond`, { method: 'POST', body: { accept } }),
  withdraw: (id: number) => api<void>(`${base}/invitations/${id}`, { method: 'DELETE' }),
  block: (id: number) => api<void>(`${base}/blocks/${id}`, { method: 'POST' }),
  unblock: (id: number) => api<void>(`${base}/blocks/${id}`, { method: 'DELETE' }),
  blocked: () => api<{ data: Person[] }>(`${base}/blocks`),
  conversations: (archived = false) => api<{ data: ConversationItem[] }>(`${base}/conversations${archived ? '?archived=1' : ''}`),
  open: (userId: number) => api<{ data: { id: number } }>(`${base}/conversations`, { method: 'POST', body: { user_id: userId } }),
  messages: (conv: number, before?: number) => api<{ data: Message[]; meta: { other_read_id: number; person: Person | null; has_teen: boolean } }>(`${base}/conversations/${conv}/messages${before ? `?before=${before}` : ''}`),
  send: (conv: number, body: string) => api<{ data: Message }>(`${base}/conversations/${conv}/messages`, { method: 'POST', body: { body } }),
  edit: (id: number, body: string) => api<{ data: Message }>(`${base}/messages/${id}`, { method: 'PATCH', body: { body } }),
  remove: (id: number) => api<void>(`${base}/messages/${id}`, { method: 'DELETE' }),
  read: (conv: number, messageId: number) => api<void>(`${base}/conversations/${conv}/read`, { method: 'POST', body: { message_id: messageId } }),
  typing: (conv: number) => api<void>(`${base}/conversations/${conv}/typing`, { method: 'POST' }),
  state: (conv: number, body: { archived?: boolean; muted?: boolean; clear?: boolean }) => api<void>(`${base}/conversations/${conv}`, { method: 'PATCH', body }),
  report: (conv: number, body: { message_id?: number; reason: string; details?: string; block?: boolean }) => api<unknown>(`${base}/conversations/${conv}/report`, { method: 'POST', body }),
}

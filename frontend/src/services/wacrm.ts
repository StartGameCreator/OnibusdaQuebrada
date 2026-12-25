import { useEffect, useRef } from 'react'
import { useAuthStore } from '@/stores/authStore'
import { ApiError } from '@/services/api'

/** WhatsApp CRM (ADR-086): serviço Python à parte, mesmo login do ecossistema. Produção: https://api.daquebrada.app.br/whatsapp-crm/api */
export const WACRM_URL = (import.meta.env.VITE_WHATSAPP_CRM_URL ?? 'http://127.0.0.1:8090/api').replace(/\/$/, '')

type Opt = { method?: string; body?: unknown }

export async function wa<T>(path: string, { method = 'GET', body }: Opt = {}): Promise<T> {
  const token = useAuthStore.getState().token
  const res = await fetch(`${WACRM_URL}${path}`, {
    method,
    headers: {
      Accept: 'application/json',
      ...(body !== undefined ? { 'Content-Type': 'application/json' } : {}),
      ...(token ? { Authorization: `Bearer ${token}` } : {}),
    },
    body: body !== undefined ? JSON.stringify(body) : undefined,
  })
  if (res.status === 204) return undefined as T
  const data = await res.json().catch(() => ({}))
  if (!res.ok) {
    const msg = typeof data.message === 'string' ? data.message
      : Array.isArray(data.detail) ? 'Confira os campos preenchidos.' : 'Não foi possível concluir. Tente novamente.'
    throw new ApiError(res.status, data.error ?? 'http_error', msg)
  }
  return data as T
}

export async function waBlobUrl(path: string, failed = 'Sem QR code no momento.'): Promise<string> {
  const token = useAuthStore.getState().token
  const res = await fetch(`${WACRM_URL}${path}`, { headers: token ? { Authorization: `Bearer ${token}` } : {} })
  if (!res.ok) throw new ApiError(res.status, 'http_error', failed)
  return URL.createObjectURL(await res.blob())
}

/** Envia um arquivo puro no corpo; nome e legenda vão em cabeçalho, fora do endereço. */
export async function waUpload(path: string, file: Blob, o: { name: string; caption: string; voice: boolean }): Promise<void> {
  const token = useAuthStore.getState().token
  const res = await fetch(`${WACRM_URL}${path}`, {
    method: 'POST', body: file,
    headers: {
      'Content-Type': file.type || 'application/octet-stream', 'X-File-Name': encodeURIComponent(o.name),
      ...(o.caption.trim() ? { 'X-Caption': encodeURIComponent(o.caption.trim()) } : {}), ...(o.voice ? { 'X-Voice': '1' } : {}),
      ...(token ? { Authorization: `Bearer ${token}` } : {}),
    },
  })
  if (res.ok) return
  const data = await res.json().catch(() => ({}))
  throw new ApiError(res.status, data.error ?? 'http_error', data.message ?? (res.status === 413 ? 'Arquivo acima de 16 MB.' : 'Não foi possível enviar o arquivo.'))
}

export interface WaEvent { event: string; conversation_id?: number; status?: string; [k: string]: unknown }

/** Tempo real: pega um ticket de uso único (o token não vai na URL) e reconecta sozinho. */
export function useWaEvents(onEvent: (e: WaEvent) => void, enabled = true) {
  const cb = useRef(onEvent)
  cb.current = onEvent
  useEffect(() => {
    if (!enabled) return
    let ws: WebSocket | null = null
    let stop = false
    let wait = 1000
    let timer: ReturnType<typeof setTimeout> | undefined
    const open = async () => {
      try {
        const { data } = await wa<{ data: { ticket: string } }>('/ws-ticket', { method: 'POST' })
        if (stop) return
        ws = new WebSocket(`${WACRM_URL.replace(/^http/, 'ws')}/ws?ticket=${encodeURIComponent(data.ticket)}`)
        ws.onopen = () => { wait = 1000; cb.current({ event: 'ws.open' }) }
        ws.onmessage = (m) => { try { cb.current(JSON.parse(m.data)) } catch { /* ignora */ } }
        ws.onclose = () => { cb.current({ event: 'ws.closed' }); retry() }
      } catch { retry() }
    }
    const retry = () => { if (stop) return; timer = setTimeout(open, wait); wait = Math.min(wait * 2, 30000) }
    void open()
    return () => { stop = true; clearTimeout(timer); ws?.close() }
  }, [enabled])
}

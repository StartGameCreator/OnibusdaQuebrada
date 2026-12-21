import { useAuthStore } from '@/stores/authStore'
import { deviceId } from '@/pwa/deviceId'

export const API_URL = (import.meta.env.VITE_API_URL ?? 'http://127.0.0.1:8000/api/v1').replace(/\/$/, '')

export class ApiError extends Error {
  constructor(
    public status: number,
    public code: string,
    message: string,
    public details?: Record<string, string[]>,
  ) {
    super(message)
  }
}

/** device: envia o identificador anônimo do aparelho (alertas e notificações do passageiro). */
type Options = { method?: string; body?: unknown; signal?: AbortSignal; device?: boolean }

export async function api<T>(path: string, { method = 'GET', body, signal, device = false }: Options = {}): Promise<T> {
  const token = useAuthStore.getState().token
  const res = await fetch(`${API_URL}${path}`, {
    method,
    signal,
    headers: {
      Accept: 'application/json',
      ...(body !== undefined ? { 'Content-Type': 'application/json' } : {}),
      ...(token ? { Authorization: `Bearer ${token}` } : {}),
      ...(device ? { 'X-Device-Id': deviceId() } : {}),
    },
    body: body !== undefined ? JSON.stringify(body) : undefined,
  })

  if (res.status === 204) return undefined as T

  const data = await res.json().catch(() => ({}))

  if (!res.ok) {
    if (res.status === 401 && token) useAuthStore.getState().clear()
    throw new ApiError(
      res.status,
      data.error ?? (res.status === 422 ? 'validation' : 'http_error'),
      data.message ?? 'Não foi possível concluir. Tente novamente.',
      data.errors,
    )
  }
  return data as T
}

export const googleLoginUrl = () => `${API_URL}/auth/google/redirect`
/** Entrada com senha, só para o superadmin (reserva caso o Google falhe). */
export const adminPasswordLoginUrl = () => `${API_URL}/auth/dev-email`

/** Envio multipart (imagens, anexos). Não define Content-Type: o navegador gera o boundary. */
export async function apiUpload<T>(path: string, form: FormData, method = 'POST'): Promise<T> {
  const token = useAuthStore.getState().token
  const res = await fetch(`${API_URL}${path}`, {
    method,
    body: form,
    headers: { Accept: 'application/json', ...(token ? { Authorization: `Bearer ${token}` } : {}) },
  })
  const data = await res.json().catch(() => ({}))
  if (!res.ok) throw new ApiError(res.status, data.error ?? (res.status === 422 ? 'validation' : 'http_error'), data.message ?? 'Falha no envio.', data.errors)
  return data as T
}

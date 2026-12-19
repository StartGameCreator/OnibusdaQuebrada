import { useAuthStore } from '@/stores/authStore'

export const API_URL = (import.meta.env.VITE_API_URL ?? 'http://127.0.0.1:8000/api/v1').replace(/\/$/, '')

export class ApiError extends Error {
  constructor(public status: number, public code: string, message: string) { super(message) }
}

type Options = { method?: string; body?: unknown; auth?: boolean }

export async function api<T>(path: string, { method = 'GET', body, auth = true }: Options = {}): Promise<T> {
  const token = auth ? useAuthStore.getState().token : null
  const res = await fetch(`${API_URL}${path}`, {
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
    if (res.status === 401 && token) useAuthStore.getState().clear()
    throw new ApiError(res.status, data.error ?? 'http_error', data.message ?? 'Não foi possível concluir. Tente novamente.')
  }
  return data as T
}

/** Login Google pelo backend; ?app=hub faz o retorno cair no site central. */
export const googleLoginUrl = () => `${API_URL}/auth/google/redirect?app=hub`

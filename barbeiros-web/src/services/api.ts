import { useAuthStore } from '@/stores/authStore'

export const API_URL = (import.meta.env.VITE_API_URL ?? 'http://127.0.0.1:8000/api/v1').replace(/\/$/, '')

export class ApiError extends Error {
  constructor(public status: number, public code: string, message: string) { super(message) }
}

type Opt = { method?: string; body?: unknown; auth?: boolean }

async function handle<T>(res: Response, hadToken: boolean): Promise<T> {
  if (res.status === 204) return undefined as T
  const data = await res.json().catch(() => ({}))
  if (!res.ok) {
    if (res.status === 401 && hadToken) useAuthStore.getState().clear()
    const first = data.errors ? Object.values(data.errors as Record<string, string[]>)[0]?.[0] : null
    throw new ApiError(res.status, data.error ?? 'http_error', first ?? data.message ?? 'Não foi possível concluir. Tente de novo.')
  }
  return data as T
}

export async function api<T>(path: string, { method = 'GET', body, auth = true }: Opt = {}): Promise<T> {
  const token = auth ? useAuthStore.getState().token : null
  const res = await fetch(`${API_URL}${path}`, {
    method,
    headers: { Accept: 'application/json', ...(body !== undefined ? { 'Content-Type': 'application/json' } : {}), ...(token ? { Authorization: `Bearer ${token}` } : {}) },
    body: body !== undefined ? JSON.stringify(body) : undefined,
  })
  return handle<T>(res, !!token)
}

export async function upload<T>(path: string, form: FormData): Promise<T> {
  const token = useAuthStore.getState().token
  const res = await fetch(`${API_URL}${path}`, { method: 'POST', body: form, headers: { Accept: 'application/json', ...(token ? { Authorization: `Bearer ${token}` } : {}) } })
  return handle<T>(res, !!token)
}

export const qs = (o: Record<string, unknown>) => {
  const p = new URLSearchParams()
  for (const [k, v] of Object.entries(o)) {
    if (v === undefined || v === null || v === '' || v === false) continue
    if (Array.isArray(v)) v.forEach((x) => p.append(`${k}[]`, String(x)))
    else p.set(k, v === true ? '1' : String(v))
  }
  const s = p.toString()
  return s ? `?${s}` : ''
}

/** Login central: Google pelo backend com ?app=barbeiros (volta em /auth/retorno). */
export const googleLoginUrl = () => {
  try { if (typeof window !== 'undefined' && !window.location.pathname.startsWith('/auth')) sessionStorage.setItem('bq-back', window.location.pathname + window.location.search) } catch { /* modo privado */ }
  return `${API_URL}/auth/google/redirect?app=barbeiros`
}

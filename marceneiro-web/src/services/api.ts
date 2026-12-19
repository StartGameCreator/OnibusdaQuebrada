import { useAuthStore } from '@/stores/authStore'

export const API_URL = (import.meta.env.VITE_API_URL ?? 'http://127.0.0.1:8000/api/v1').replace(/\/$/, '')

export class ApiError extends Error {
  constructor(public status: number, public code: string, message: string, public details?: Record<string, string[]>) {
    super(message)
  }
}

type Options = { method?: string; body?: unknown; signal?: AbortSignal }

export async function api<T>(path: string, { method = 'GET', body, signal }: Options = {}): Promise<T> {
  const token = useAuthStore.getState().token
  const res = await fetch(`${API_URL}${path}`, {
    method,
    signal,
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
    const first = data.errors ? (Object.values(data.errors)[0] as string[] | undefined)?.[0] : undefined
    throw new ApiError(res.status, data.error ?? (res.status === 422 ? 'validation' : res.status === 429 ? 'too_many' : 'http_error'),
      first ?? data.message ?? (res.status === 429 ? 'Muitas tentativas. Espere um pouco.' : 'Não foi possível concluir. Tente novamente.'), data.errors)
  }
  return data as T
}

/** Login Google pelo backend; ?app=marceneiro faz o retorno cair neste site. */
export const googleLoginUrl = () => `${API_URL}/auth/google/redirect?app=marceneiro`

/** Envio de arquivo (fotos e documentos). */
export async function apiUpload<T>(path: string, form: FormData): Promise<T> {
  const token = useAuthStore.getState().token
  const res = await fetch(`${API_URL}${path}`, { method: 'POST', headers: { Accept: 'application/json', ...(token ? { Authorization: `Bearer ${token}` } : {}) }, body: form })
  const data = await res.json().catch(() => ({}))
  if (!res.ok) {
    const first = data.errors ? (Object.values(data.errors)[0] as string[] | undefined)?.[0] : undefined
    throw new ApiError(res.status, data.error ?? 'upload_error', first ?? data.message ?? 'Não foi possível enviar a foto.', data.errors)
  }
  return data as T
}

/** Baixa um arquivo autenticado (CSV, PDF) e entrega ao navegador. */
export async function apiDownload(path: string, filename: string): Promise<void> {
  const token = useAuthStore.getState().token
  const res = await fetch(`${API_URL}${path}`, { headers: { ...(token ? { Authorization: `Bearer ${token}` } : {}) } })
  if (!res.ok) {
    const data = await res.json().catch(() => ({}))
    throw new ApiError(res.status, data.error ?? 'http_error', data.message ?? 'Não foi possível baixar o arquivo.')
  }
  const url = URL.createObjectURL(await res.blob())
  const a = Object.assign(document.createElement('a'), { href: url, download: filename })
  document.body.appendChild(a); a.click(); a.remove()
  setTimeout(() => URL.revokeObjectURL(url), 1000)
}

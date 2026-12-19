import Constants from 'expo-constants'
import { useAuth } from './stores'

export const API_URL = String(process.env.EXPO_PUBLIC_API_URL ?? Constants.expoConfig?.extra?.apiUrl ?? 'https://api.daquebrada.app.br/api/v1').replace(/\/$/, '')
export const WEB_URL = String(Constants.expoConfig?.extra?.webUrl ?? 'https://motorista.daquebrada.app.br')

export class ApiError extends Error {
  constructor(public status: number, public code: string, message: string) { super(message) }
}

type Options = { method?: string; body?: unknown }

export async function api<T>(path: string, { method = 'GET', body }: Options = {}): Promise<T> {
  const token = useAuth.getState().token
  let res: Response
  try {
    res = await fetch(`${API_URL}${path}`, {
      method,
      headers: { Accept: 'application/json', ...(body !== undefined ? { 'Content-Type': 'application/json' } : {}), ...(token ? { Authorization: `Bearer ${token}` } : {}) },
      body: body !== undefined ? JSON.stringify(body) : undefined,
    })
  } catch {
    throw new ApiError(0, 'offline', 'Sem conexão com a internet.')
  }
  if (res.status === 204) return undefined as T
  const data = await res.json().catch(() => ({}))
  if (!res.ok) {
    if (res.status === 401 && token) void useAuth.getState().clear()
    const first = data.errors ? (Object.values(data.errors)[0] as string[] | undefined)?.[0] : undefined
    throw new ApiError(res.status, data.error ?? 'http_error', first ?? data.message ?? (res.status === 429 ? 'Muitas tentativas. Espere um pouco.' : 'Não foi possível concluir. Tente novamente.'))
  }
  return data as T
}

/** Envio de arquivo (documentos do motorista). */
export async function apiUpload<T>(path: string, fields: Record<string, string>, file: { uri: string; name: string; type: string }): Promise<T> {
  const token = useAuth.getState().token
  const form = new FormData()
  Object.entries(fields).forEach(([k, v]) => form.append(k, v))
  form.append('file', file as unknown as Blob)
  const res = await fetch(`${API_URL}${path}`, { method: 'POST', headers: { Accept: 'application/json', ...(token ? { Authorization: `Bearer ${token}` } : {}) }, body: form })
  const data = await res.json().catch(() => ({}))
  if (!res.ok) {
    const first = data.errors ? (Object.values(data.errors)[0] as string[] | undefined)?.[0] : undefined
    throw new ApiError(res.status, data.error ?? 'upload_error', first ?? data.message ?? 'Não foi possível enviar o arquivo.')
  }
  return data as T
}

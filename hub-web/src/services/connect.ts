/** "Entrar com Daquebrada" em sistemas externos (ADR-090): guarda o pedido enquanto a pessoa passa pelo Google. */
export interface ConnectRequest { client: string; state: string; challenge: string }

const KEY = 'dq-connect'
const MAX_AGE = 10 * 60_000

export function parseConnect(params: URLSearchParams): ConnectRequest | null {
  const client = params.get('client') ?? ''
  const state = params.get('state') ?? ''
  const challenge = params.get('code_challenge') ?? ''
  if (!/^[a-z]+$/.test(client) || state.length < 16 || state.length > 255 || !/^[A-Za-z0-9_-]{43}$/.test(challenge) || params.get('code_challenge_method') !== 'S256') return null
  return { client, state, challenge }
}

export function savePending(req: ConnectRequest) { sessionStorage.setItem(KEY, JSON.stringify({ ...req, at: Date.now() })) }

export function clearPending() { sessionStorage.removeItem(KEY) }

/** Caminho para retomar o pedido depois do login, ou null. Vale uma vez. */
export function takePendingPath(): string | null {
  const raw = sessionStorage.getItem(KEY)
  clearPending()
  if (!raw) return null
  try {
    const p = JSON.parse(raw) as ConnectRequest & { at: number }
    if (Date.now() - p.at > MAX_AGE) return null
    return `/auth/conectar?${new URLSearchParams({ client: p.client, state: p.state, code_challenge: p.challenge, code_challenge_method: 'S256' })}`
  } catch {
    return null
  }
}

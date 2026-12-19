/**
 * Identificador aleatório deste aparelho, usado só para o "Estou no ponto" não contar a mesma pessoa
 * duas vezes. Não contém dados pessoais; o servidor guarda apenas um hash dele.
 */
const KEY = 'odq-device-id'
const WAIT_KEY = 'odq-current-wait'

export function deviceId(): string {
  try {
    let id = localStorage.getItem(KEY)
    if (!id) {
      id = crypto.randomUUID().replace(/-/g, '')
      localStorage.setItem(KEY, id)
    }
    return id
  } catch {
    return crypto.randomUUID().replace(/-/g, '')
  }
}

export interface CurrentWait {
  stopId: number
  stopName: string
  lineId: number | null
  expiresAt: string
}

export function getCurrentWait(): CurrentWait | null {
  try {
    const w = JSON.parse(localStorage.getItem(WAIT_KEY) ?? 'null') as CurrentWait | null
    return w && new Date(w.expiresAt) > new Date() ? w : null
  } catch {
    return null
  }
}

export function setCurrentWait(w: CurrentWait | null) {
  try {
    if (w) localStorage.setItem(WAIT_KEY, JSON.stringify(w))
    else localStorage.removeItem(WAIT_KEY)
  } catch {
    /* armazenamento indisponível: segue sem lembrar */
  }
}

const ONBOARD_KEY = 'odq-onboard'

export interface CurrentOnboard {
  vehicleId: number
  prefix: string
  expiresAt: string
}

export function getOnboard(): CurrentOnboard | null {
  try {
    const o = JSON.parse(localStorage.getItem(ONBOARD_KEY) ?? 'null') as CurrentOnboard | null
    return o && new Date(o.expiresAt) > new Date() ? o : null
  } catch {
    return null
  }
}

export function setOnboard(o: CurrentOnboard | null) {
  try {
    if (o) localStorage.setItem(ONBOARD_KEY, JSON.stringify(o))
    else localStorage.removeItem(ONBOARD_KEY)
  } catch {
    /* sem armazenamento local */
  }
}

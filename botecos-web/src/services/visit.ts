import { useEffect } from 'react'
import { api } from './api'

/** Conta a visita da página uma vez (só a soma do dia; robôs e repetições ficam de fora no servidor). */
export function usePageVisit(what: { page: 'inicio' | 'busca' | 'mapa' | 'concurso' } | { city: string } | null) {
  const key = what && JSON.stringify(what)
  useEffect(() => { if (key) void api('/botecos/visitas', { method: 'POST', body: JSON.parse(key) as object, auth: false }).catch(() => {}) }, [key])
}

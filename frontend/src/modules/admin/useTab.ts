import { useSearchParams } from 'react-router'

/** Aba da tela guardada no endereço (?aba=), para o menu e a busca do painel abrirem direto nela. */
export function useTab<T extends string>(fallback: T, allowed?: readonly T[]): [T, (t: T) => void] {
  const [params, setParams] = useSearchParams()
  const raw = params.get('aba') as T | null
  const tab = raw && (!allowed || allowed.includes(raw)) ? raw : fallback
  return [tab, (t) => setParams({ aba: t }, { replace: true })]
}

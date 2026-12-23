/** Tela em que o passageiro cai ao abrir o app e logo depois de entrar: a escolha da linha. */
export const ENTRY_PATH = '/linhas'

/**
 * Endereço que deve substituir o atual quando o app é aberto pela raiz (ícone instalado, link ou site central).
 * Devolve null quando não há o que trocar: link para outra tela, ou recarregar/voltar estando no Início.
 * O start_url do manifesto continua "/": sem "id", mudá-lo faria o navegador tratar o app instalado como outro.
 */
export function entryRedirect(pathname: string, search: string, navigationType: string): string | null {
  return pathname === '/' && navigationType === 'navigate' ? ENTRY_PATH + search : null
}

export function applyEntryRedirect() {
  const nav = performance.getEntriesByType('navigation')[0] as PerformanceNavigationTiming | undefined
  const to = entryRedirect(window.location.pathname, window.location.search, nav?.type ?? 'navigate')
  if (to) window.history.replaceState(null, '', to)
}

import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { RouterProvider } from 'react-router'
import { QueryClientProvider } from '@tanstack/react-query'
import { queryClient } from '@/app/queryClient'
import { router } from '@/app/router'
import { MarketingConsent } from '@/marketing/MarketingConsent'
import '@/styles/index.css'

createRoot(document.getElementById('root')!).render(
  <StrictMode>
    <QueryClientProvider client={queryClient}>
      <RouterProvider router={router} />
      {/* Aviso de cookies e tags de marketing do painel (ADR-089) */}
      <MarketingConsent site="marceneiro" exclude={['/meu-portal', '/meus-pedidos', '/meus-projetos', '/meus-projetos-digitais', '/minhas-compras', '/minhas-horas', '/fornecedor', '/orcamentos', '/avisos']} />
    </QueryClientProvider>
  </StrictMode>,
)

// Service worker só em produção (abre a casca do site sem internet; vitrines e pedidos são sempre buscados na hora)
if ('serviceWorker' in navigator && import.meta.env.PROD) {
  window.addEventListener('load', () => { navigator.serviceWorker.register('/sw.js').catch(() => {}) })
}

import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { RouterProvider } from 'react-router'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { router } from '@/app/router'
import { MarketingConsent } from '@/marketing/MarketingConsent'
import '@/styles/index.css'

const queryClient = new QueryClient({ defaultOptions: { queries: { refetchOnWindowFocus: false, retry: 1 } } })

createRoot(document.getElementById('root')!).render(
  <StrictMode>
    <QueryClientProvider client={queryClient}>
      <RouterProvider router={router} />
      {/* Aviso de cookies e tags de marketing do painel (ADR-089) */}
      <MarketingConsent site="delivery" exclude={['/painel', '/entregador', '/pedido', '/finalizar', '/conta', '/avisos']} privacyUrl="/privacidade" />
    </QueryClientProvider>
  </StrictMode>,
)

// App instalável e avisos no aparelho
if (import.meta.env.PROD && 'serviceWorker' in navigator) window.addEventListener('load', () => { void navigator.serviceWorker.register('/sw.js').catch(() => {}) })

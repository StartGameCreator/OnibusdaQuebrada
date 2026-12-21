import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { App } from '@/app/App'
import { registerServiceWorker } from '@/pwa/registerServiceWorker'
import { MarketingConsent } from '@/marketing/MarketingConsent'
import '@/styles/index.css'

createRoot(document.getElementById('root')!).render(
  <StrictMode>
    <App />
    {/* Aviso de cookies e tags de marketing do painel (ADR-089) */}
    <MarketingConsent site="onibus" exclude={['/operacao', '/rede', '/atendimento']} />
  </StrictMode>,
)

registerServiceWorker()
console.info(`Ônibus da Quebrada v${__APP_VERSION__}`)

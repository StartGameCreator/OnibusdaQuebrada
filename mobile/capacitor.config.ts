import type { CapacitorConfig } from '@capacitor/cli'

/**
 * O app nativo empacota o build do PWA (frontend/dist). A API é a mesma do
 * PWA: defina VITE_API_URL no build do frontend apontando para o domínio
 * HTTPS de produção (o WebView não acessa http:// sem exceções).
 */
const config: CapacitorConfig = {
  appId: 'br.app.daquebrada.onibus',
  appName: 'Ônibus da Quebrada',
  webDir: '../frontend/dist',
  server: {
    androidScheme: 'https',
  },
  android: {
    // Necessário para o plugin manter o GPS com a tela bloqueada
    useLegacyBridge: true,
  },
}

export default config

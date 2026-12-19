import type { ExpoConfig } from 'expo/config'

/**
 * Motorista da Quebrada — app nativo. Chaves só por variável de ambiente (EAS "secrets" ou .env local), nunca no repositório.
 * GOOGLE_MAPS_ANDROID_KEY: chave do Maps SDK for Android, restrita ao pacote br.app.daquebrada.motorista + SHA-1 do certificado.
 * Localização só em primeiro plano (regra 6): a permissão de segundo plano é bloqueada no manifesto.
 */
const config: ExpoConfig = {
  name: 'Motorista da Quebrada',
  slug: 'motorista-da-quebrada',
  scheme: 'motoristadaquebrada',
  version: '0.1.0',
  orientation: 'portrait',
  icon: './assets/icon.png',
  userInterfaceStyle: 'light',
  android: {
    package: 'br.app.daquebrada.motorista',
    versionCode: 1,
    adaptiveIcon: { foregroundImage: './assets/adaptive-icon.png', backgroundColor: '#FFD500' },
    permissions: ['ACCESS_FINE_LOCATION', 'ACCESS_COARSE_LOCATION', 'CAMERA', 'VIBRATE'],
    blockedPermissions: ['android.permission.ACCESS_BACKGROUND_LOCATION', 'android.permission.RECORD_AUDIO'],
    intentFilters: [{ action: 'VIEW', autoVerify: true, data: [{ scheme: 'https', host: 'motorista.daquebrada.app.br', pathPrefix: '/viagem' }], category: ['BROWSABLE', 'DEFAULT'] }],
  },
  ios: {
    bundleIdentifier: 'br.app.daquebrada.motorista',
    supportsTablet: false,
    infoPlist: { NSLocationWhenInUseUsageDescription: 'Usamos sua localização para mostrar motoristas por perto e, se você dirige, para aparecer no radar enquanto o app está aberto.' },
  },
  plugins: [
    'expo-router',
    ['expo-splash-screen', { image: './assets/splash-icon.png', imageWidth: 200, resizeMode: 'contain', backgroundColor: '#171717' }],
    'expo-secure-store',
    ['expo-location', { locationWhenInUsePermission: 'Usamos sua localização para mostrar motoristas por perto e, se você dirige, para aparecer no radar enquanto o app está aberto.', isAndroidBackgroundLocationEnabled: false, isIosBackgroundLocationEnabled: false }],
    ['expo-image-picker', { cameraPermission: 'A câmera é usada para fotografar seus documentos e a selfie com a CNH.', photosPermission: 'Escolha a foto do documento na galeria.' }],
    ['react-native-maps', { androidGoogleMapsApiKey: process.env.GOOGLE_MAPS_ANDROID_KEY ?? '', iosGoogleMapsApiKey: process.env.GOOGLE_MAPS_IOS_KEY ?? '' }],
    ['expo-build-properties', { android: { usesCleartextTraffic: false } }],
  ],
  experiments: { typedRoutes: false },
  extra: {
    apiUrl: process.env.EXPO_PUBLIC_API_URL ?? 'https://api.daquebrada.app.br/api/v1',
    webUrl: 'https://motorista.daquebrada.app.br',
    eas: process.env.EAS_PROJECT_ID ? { projectId: process.env.EAS_PROJECT_ID } : undefined,
  },
}

export default config

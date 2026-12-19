/**
 * Ponte de localização: no app nativo (Capacitor) usa o plugin
 * @capacitor-community/background-geolocation, que mantém o GPS ativo com a
 * tela bloqueada (serviço em primeiro plano com notificação no Android;
 * "Location updates" no iOS). No navegador, cai para navigator.geolocation.
 *
 * O plugin é acessado via window.Capacitor.Plugins para que o PWA não precise
 * da dependência instalada — o app nativo a injeta em tempo de execução.
 */

export interface Fix {
  lat: number
  lng: number
  accuracy: number | null
  /** km/h */
  speedKmh: number | null
  heading: number | null
  timestamp: number
}

type FixHandler = (fix: Fix) => void
type ErrorHandler = (e: { denied: boolean; message: string }) => void

interface BgLocation {
  latitude: number
  longitude: number
  accuracy: number
  speed: number | null
  bearing: number | null
  time: number | null
}
interface BgPlugin {
  addWatcher(
    options: { backgroundMessage?: string; backgroundTitle?: string; requestPermissions?: boolean; stale?: boolean; distanceFilter?: number },
    callback: (location?: BgLocation, error?: { code?: string; message: string }) => void,
  ): Promise<string>
  removeWatcher(options: { id: string }): Promise<void>
  openSettings(): Promise<void>
}

function plugin(): BgPlugin | null {
  const cap = (window as unknown as { Capacitor?: { isNativePlatform?: () => boolean; Plugins?: { BackgroundGeolocation?: BgPlugin } } }).Capacitor
  return cap?.isNativePlatform?.() && cap.Plugins?.BackgroundGeolocation ? cap.Plugins.BackgroundGeolocation : null
}

/** true quando roda dentro do app nativo com rastreamento em segundo plano disponível. */
export const hasNativeBackgroundTracking = () => plugin() !== null

export const geolocationAvailable = () => hasNativeBackgroundTracking() || 'geolocation' in navigator

/** Inicia a coleta e devolve a função de parada. */
export function watchLocation(onFix: FixHandler, onError: ErrorHandler): () => void {
  const bg = plugin()
  if (bg) {
    let watcherId: string | null = null
    let stopped = false
    bg.addWatcher(
      {
        backgroundTitle: 'Ônibus da Quebrada — em operação',
        backgroundMessage: 'Compartilhando a posição do ônibus. Encerre a operação no app para parar.',
        requestPermissions: true,
        stale: false,
        distanceFilter: 10,
      },
      (loc, err) => {
        if (err) {
          onError({ denied: err.code === 'NOT_AUTHORIZED', message: err.message })
          return
        }
        if (!loc) return
        onFix({
          lat: loc.latitude,
          lng: loc.longitude,
          accuracy: loc.accuracy ?? null,
          speedKmh: loc.speed != null ? loc.speed * 3.6 : null,
          heading: loc.bearing != null && !Number.isNaN(loc.bearing) ? loc.bearing : null,
          timestamp: loc.time ?? Date.now(),
        })
      },
    ).then((id) => {
      watcherId = id
      if (stopped) void bg.removeWatcher({ id })
    }).catch((e: Error) => onError({ denied: false, message: e.message }))

    return () => {
      stopped = true
      if (watcherId) void bg.removeWatcher({ id: watcherId })
    }
  }

  const id = navigator.geolocation.watchPosition(
    (pos) => {
      const { latitude, longitude, accuracy, speed, heading } = pos.coords
      onFix({
        lat: latitude,
        lng: longitude,
        accuracy,
        speedKmh: speed != null ? speed * 3.6 : null,
        heading: heading != null && !Number.isNaN(heading) ? heading : null,
        timestamp: pos.timestamp,
      })
    },
    (err) => onError({ denied: err.code === err.PERMISSION_DENIED, message: err.message }),
    { enableHighAccuracy: true, maximumAge: 2000, timeout: 20000 },
  )
  return () => navigator.geolocation.clearWatch(id)
}

/** Abre as configurações do app (somente nativo) para conceder "Permitir o tempo todo". */
export function openNativeSettings() {
  void plugin()?.openSettings()
}

# App nativo (Capacitor) — Ônibus da Quebrada

Casca nativa do mesmo PWA. Existe por um motivo: **rastreamento GPS em segundo plano** para motoristas e cobradores, que navegadores não permitem com a tela bloqueada. Passageiros continuam usando o PWA.

> Este diretório é um ponto de partida: as pastas `android/` e `ios/` são geradas pelo Capacitor e **não** estão no repositório. Nada aqui foi compilado ou testado em aparelho.

## Requisitos

- Node 22+, Android Studio (SDK 35+) e, para iOS, macOS com Xcode 16+.
- Build do frontend com `VITE_API_URL=https://api.daquebrada.app.br/api/v1`.

## Primeira configuração

```bash
cd mobile
npm install
npm run build:web
npx cap add android
npx cap add ios        # só no macOS
npx cap sync
```

## Permissões — Android (`android/app/src/main/AndroidManifest.xml`)

```xml
<uses-permission android:name="android.permission.ACCESS_COARSE_LOCATION" />
<uses-permission android:name="android.permission.ACCESS_FINE_LOCATION" />
<uses-permission android:name="android.permission.ACCESS_BACKGROUND_LOCATION" />
<uses-permission android:name="android.permission.FOREGROUND_SERVICE" />
<uses-permission android:name="android.permission.FOREGROUND_SERVICE_LOCATION" />
<uses-permission android:name="android.permission.POST_NOTIFICATIONS" />
<uses-feature android:name="android.hardware.location.gps" />
```

O plugin cria um serviço em primeiro plano com notificação fixa ("Ônibus da Quebrada — em operação") enquanto a operação está ativa. A Google Play exige declaração de uso de localização em segundo plano e um vídeo demonstrando o recurso; a justificativa é: *"Compartilhar a posição do ônibus com passageiros enquanto o profissional está em operação iniciada manualmente; a coleta para ao encerrar a operação."*

## Permissões — iOS (`ios/App/App/Info.plist`)

```xml
<key>NSLocationWhenInUseUsageDescription</key>
<string>Usamos sua localização para mostrar o ônibus no mapa enquanto você está em operação.</string>
<key>NSLocationAlwaysAndWhenInUseUsageDescription</key>
<string>Para o ônibus continuar no mapa com a tela bloqueada durante a operação.</string>
<key>UIBackgroundModes</key>
<array><string>location</string></array>
```

## Como o app usa o plugin

`frontend/src/native/backgroundTracking.ts` detecta `window.Capacitor.Plugins.BackgroundGeolocation`. Se existir, usa `addWatcher`/`removeWatcher`; senão, cai para `navigator.geolocation` (PWA). A sessão é aberta com `source: "native"` para diferenciar nas métricas.

Regras mantidas no app nativo:

- A coleta só começa ao tocar em **Iniciar operação** e para em **Encerrar operação**.
- Sem anúncios e sem chat na tela de condução.
- O servidor continua validando cada posição (precisão, saltos e velocidade impossíveis).

## Publicação

1. Ícones e splash: `npx @capacitor/assets generate` usando `frontend/public/icons/icon-512.png`.
2. Android: `npx cap open android` → *Build > Generate Signed Bundle*. Guarde a keystore fora do repositório.
3. iOS: `npx cap open ios` → configurar o time de assinatura → *Product > Archive*.

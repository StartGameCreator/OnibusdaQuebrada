# Motorista da Quebrada — app Android (React Native + Expo)

App nativo para passageiros e motoristas, com a mesma API do site `motorista.daquebrada.app.br` (ADR-059 e ADR-060).
Expo SDK 58 · React Native 0.88 · expo-router · react-native-maps (Google) · TanStack Query · Zustand.

> Nada aqui foi instalado, compilado nem testado. O APK precisa ser gerado em uma máquina com acesso à internet,
> por um dos dois caminhos abaixo.

## Telas
- **Pedir corrida**: mapa com o radar de motoristas disponíveis, categorias (carro, moto, entrega, carro grande, frete), embarque e destino (busca do Google pelo backend ou pino no mapa), lista de motoristas com o preço de cada um, forma de pagamento, pedido, acompanhamento ao vivo, PIN, chat, compartilhar viagem, 190, cancelar.
- **Dirigir**: checklist do cadastro, ficar disponível (GPS só com o app aberto; para sozinho quando o app vai para segundo plano), pedido com contagem regressiva e vibração, aceitar/recusar, navegar no Google Maps ou Waze, "cheguei", PIN, concluir, avaliar o passageiro.
- **Conta**: minhas corridas, cupons, promoções, cadastro e veículos, documentos (câmera, galeria ou PDF), tabela de preços com simulação, Pix e Mercado Pago, ganhos, promoções com lojistas, links do ecossistema, sair.
- Link `https://motorista.daquebrada.app.br/viagem/…` abre no app (acompanhamento compartilhado).

## Antes de gerar
1. `cp .env.example .env` e preencha `EXPO_PUBLIC_API_URL` (e o Reverb, se quiser tempo real).
2. **Google Maps SDK for Android**: no Google Cloud, ative "Maps SDK for Android" e crie uma chave restrita ao pacote
   `br.app.daquebrada.motorista` + SHA-1 do certificado de assinatura. Coloque em `GOOGLE_MAPS_ANDROID_KEY`.
   Sem essa chave o mapa aparece em branco (o resto funciona).
3. Backend: já aceita `?app=motorista_app` no login Google e devolve para `motoristadaquebrada://app/auth/retorno`.
   Não é preciso mudar nada no Google Cloud do login (o retorno continua sendo a API).

## Caminho 1 — EAS Build (nuvem da Expo, mais simples, não precisa de Android Studio)
```bash
cd motorista-app
npm install
npx expo install --fix          # alinha as versões nativas com o SDK
npm i -g eas-cli && eas login   # conta gratuita em expo.dev
eas init                        # grava o projectId (EAS_PROJECT_ID)
eas env:create --name GOOGLE_MAPS_ANDROID_KEY --value "SUA_CHAVE" --environment preview --visibility sensitive
npm run apk:eas                 # perfil "preview" → gera um .apk e mostra o link para baixar
```
O SHA-1 do certificado que o EAS cria aparece em `eas credentials` (use-o na restrição da chave do Maps).
Para a Play Store: `npm run aab:eas` (gera .aab).

## Caminho 2 — Gradle local (VPS ou computador com Android SDK)
Requisitos: JDK 17, Android SDK (platform 36, build-tools), `ANDROID_HOME` definido, ~8 GB de RAM livres.
```bash
cd motorista-app
npm install && npx expo install --fix
export GOOGLE_MAPS_ANDROID_KEY="SUA_CHAVE"
npx expo prebuild --platform android --clean
# assinatura: crie a sua chave (nunca suba para o repositório)
keytool -genkeypair -v -storetype PKCS12 -keystore motorista.keystore -alias motorista -keyalg RSA -keysize 2048 -validity 10000
# configure a assinatura em android/app/build.gradle (signingConfigs.release) ou use a debug só para teste
cd android && ./gradlew assembleRelease
# APK: android/app/build/outputs/apk/release/app-release.apk
```
Para um APK de teste rápido (assinado com a chave de debug): `cd android && ./gradlew assembleDebug`.

## Regras que o app segue
- Localização só "durante o uso" (`ACCESS_BACKGROUND_LOCATION` bloqueada no manifesto); posição enviada só com o app aberto e o motorista disponível.
- Token guardado no armazenamento seguro do aparelho (`expo-secure-store`).
- Nenhuma chave no repositório: tudo por variável de ambiente.
- Pagamento direto ao motorista; o checkout do Mercado Pago continua desligado.

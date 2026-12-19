import { useEffect } from 'react'
import { Stack } from 'expo-router'
import { StatusBar } from 'expo-status-bar'
import * as SplashScreen from 'expo-splash-screen'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { GestureHandlerRootView } from 'react-native-gesture-handler'
import { SafeAreaProvider } from 'react-native-safe-area-context'
import { useAuth } from '@/stores'
import { C } from '@/theme'

void SplashScreen.preventAutoHideAsync().catch(() => {})
const qc = new QueryClient({ defaultOptions: { queries: { retry: 1, staleTime: 15_000 } } })

export default function RootLayout() {
  const ready = useAuth((s) => s.ready)
  useEffect(() => { void useAuth.getState().load() }, [])
  useEffect(() => { if (ready) void SplashScreen.hideAsync().catch(() => {}) }, [ready])
  if (!ready) return null
  return (
    <GestureHandlerRootView style={{ flex: 1 }}>
      <SafeAreaProvider>
        <QueryClientProvider client={qc}>
          <StatusBar style="dark" />
          <Stack screenOptions={{ headerStyle: { backgroundColor: C.brand }, headerTintColor: C.ink, headerTitleStyle: { fontWeight: '800' }, contentStyle: { backgroundColor: C.mist } }}>
            <Stack.Screen name="(tabs)" options={{ headerShown: false }} />
            <Stack.Screen name="corrida/[id]" options={{ title: 'Corrida' }} />
            <Stack.Screen name="viagem/[token]" options={{ title: 'Acompanhar viagem' }} />
            <Stack.Screen name="minhas-corridas" options={{ title: 'Minhas corridas' }} />
            <Stack.Screen name="cupons" options={{ title: 'Meus cupons' }} />
            <Stack.Screen name="promocoes" options={{ title: 'Promoções das lojas' }} />
            <Stack.Screen name="motorista/cadastro" options={{ title: 'Cadastro e veículos' }} />
            <Stack.Screen name="motorista/documentos" options={{ title: 'Documentos' }} />
            <Stack.Screen name="motorista/precos" options={{ title: 'Minha tabela de preços' }} />
            <Stack.Screen name="motorista/pagamentos" options={{ title: 'Pagamentos' }} />
            <Stack.Screen name="motorista/ganhos" options={{ title: 'Ganhos e corridas' }} />
            <Stack.Screen name="motorista/promocoes" options={{ title: 'Promoções com lojistas' }} />
            <Stack.Screen name="auth/retorno" options={{ headerShown: false }} />
          </Stack>
        </QueryClientProvider>
      </SafeAreaProvider>
    </GestureHandlerRootView>
  )
}

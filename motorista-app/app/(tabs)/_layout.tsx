import { Tabs } from 'expo-router'
import { Ionicons } from '@expo/vector-icons'
import { useDriver } from '@/lib'
import { C } from '@/theme'

export default function TabsLayout() {
  const d = useDriver().data?.data
  return (
    <Tabs screenOptions={{ headerStyle: { backgroundColor: C.brand }, headerTintColor: C.ink, headerTitleStyle: { fontWeight: '900' }, tabBarActiveTintColor: C.ink, tabBarInactiveTintColor: C.grey, tabBarStyle: { height: 62, paddingBottom: 8 } }}>
      <Tabs.Screen name="index" options={{ title: 'Pedir corrida', headerTitle: 'Motorista da Quebrada', tabBarIcon: ({ color, size }) => <Ionicons name="navigate" size={size} color={color as string} /> }} />
      <Tabs.Screen name="dirigir" options={{ title: d?.is_online ? 'Disponível' : 'Dirigir', tabBarIcon: ({ color, size }) => <Ionicons name={d?.is_online ? 'radio-button-on' : 'car-sport'} size={size} color={d?.is_online ? C.ok : (color as string)} /> }} />
      <Tabs.Screen name="conta" options={{ title: 'Conta', tabBarIcon: ({ color, size }) => <Ionicons name="person-circle-outline" size={size} color={color as string} /> }} />
    </Tabs>
  )
}

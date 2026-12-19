import { useEffect } from 'react'
import { QueryClientProvider } from '@tanstack/react-query'
import { RouterProvider } from 'react-router'
import { AppBanners } from '@/components/AppBanners'
import { applyTheme, useThemeStore } from '@/stores/themeStore'
import { queryClient } from './queryClient'
import { router } from './router'

export function App() {
  const mode = useThemeStore((s) => s.mode)

  useEffect(() => {
    applyTheme(mode)
    if (mode !== 'system') return
    const mq = window.matchMedia('(prefers-color-scheme: dark)')
    const onChange = () => applyTheme('system')
    mq.addEventListener('change', onChange)
    return () => mq.removeEventListener('change', onChange)
  }, [mode])

  return (
    <QueryClientProvider client={queryClient}>
      <AppBanners />
      <RouterProvider router={router} />
    </QueryClientProvider>
  )
}

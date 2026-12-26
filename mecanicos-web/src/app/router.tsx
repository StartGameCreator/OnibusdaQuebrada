import { lazy, Suspense } from 'react'
import { createBrowserRouter, Outlet, ScrollRestoration, useLocation } from 'react-router'
import { Header } from '@/components/Header'
import { Footer } from '@/components/Footer'
import { Spinner } from '@/components/Ui'
import { NotFound } from '@/components/NotFound'
import { AuthCallbackPage } from '@/pages/AuthCallbackPage'
import { HomePage } from '@/pages/HomePage'
import { CityPage, SearchPage, SpecialtyPage } from '@/pages/SearchPages'
import { WorkshopPage } from '@/pages/WorkshopPage'

const BookingPage = lazy(() => import('@/pages/BookingPage').then((m) => ({ default: m.BookingPage })))
const TrackPage = lazy(() => import('@/pages/TrackPage').then((m) => ({ default: m.TrackPage })))
const AccountPage = lazy(() => import('@/pages/AccountPage').then((m) => ({ default: m.AccountPage })))
const RegisterPage = lazy(() => import('@/pages/RegisterPage').then((m) => ({ default: m.RegisterPage })))
const PrivacyPage = lazy(() => import('@/pages/PrivacyPage').then((m) => ({ default: m.PrivacyPage })))
const PanelHome = lazy(() => import('@/panel/PanelHome'))
const WorkshopPanel = lazy(() => import('@/panel/WorkshopPanel'))

function Shell() {
  const { pathname } = useLocation()
  return (
    <div className="flex min-h-dvh flex-col">
      <a href="#conteudo" className="sr-only focus:not-sr-only focus:fixed focus:left-2 focus:top-2 focus:z-50 focus:rounded-full focus:bg-brand focus:px-4 focus:py-2 focus:font-bold">Pular para o conteúdo</a>
      <Header />
      <main id="conteudo" className="flex-1"><Suspense fallback={<Spinner />}><Outlet /></Suspense></main>
      {!pathname.startsWith('/painel/') && <Footer />}
      <ScrollRestoration getKey={(l) => l.pathname} />
    </div>
  )
}

export const router = createBrowserRouter([
  {
    element: <Shell />,
    children: [
      { index: true, element: <HomePage /> },
      { path: 'oficinas', element: <SearchPage /> },
      { path: 'oficinas/:city', element: <CityPage /> },
      { path: 'especialidade/:slug', element: <SpecialtyPage /> },
      { path: 'oficina/:slug', element: <WorkshopPage /> },
      { path: 'oficina/:slug/agendar', element: <BookingPage /> },
      { path: 'agendamento/:token', element: <TrackPage /> },
      { path: 'meus-agendamentos', element: <AccountPage /> },
      { path: 'cadastrar', element: <RegisterPage /> },
      { path: 'privacidade', element: <PrivacyPage /> },
      { path: 'auth/retorno', element: <AuthCallbackPage /> },
      { path: 'painel', element: <PanelHome /> },
      { path: 'painel/:id', element: <WorkshopPanel /> },
      { path: '*', element: <NotFound /> },
    ],
  },
])

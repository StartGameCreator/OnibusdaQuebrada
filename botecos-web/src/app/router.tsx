import { lazy, Suspense } from 'react'
import { createBrowserRouter, Outlet, ScrollRestoration, useLocation } from 'react-router'
import { Header } from '@/components/Header'
import { Footer } from '@/components/Footer'
import { Spinner } from '@/components/Ui'
import { NotFound } from '@/components/NotFound'
import { CityPage } from '@/pages/CityPage'
import { HomePage } from '@/pages/HomePage'
import { SearchPage } from '@/pages/SearchPage'
import { PlacePage } from '@/pages/PlacePage'
import { CertificatePage, ContestListPage, ContestPage } from '@/pages/ContestPages'
import { AuthCallbackPage } from '@/pages/AuthCallbackPage'
import { RegisterPage } from '@/pages/RegisterPage'

const MapPage = lazy(() => import('@/pages/MapPage'))
const PanelHome = lazy(() => import('@/panel/PanelHome'))
const PlacePanel = lazy(() => import('@/panel/PlacePanel'))
const JurorHome = lazy(() => import('@/juror/JurorPages').then((m) => ({ default: m.JurorHome })))
const JurorEdition = lazy(() => import('@/juror/JurorPages').then((m) => ({ default: m.JurorEdition })))
const JurorSheet = lazy(() => import('@/juror/SheetPage'))

function Shell() {
  // Mapa e telas de trabalho (jurado e lojista) ficam sem rodapé
  const { pathname } = useLocation()
  const bare = /^\/(mapa|jurado|painel\/)/.test(pathname)
  const map = pathname === '/mapa'
  return (
    <div className={`flex flex-col ${map ? 'h-dvh' : 'min-h-dvh'}`}>
      <a href="#conteudo" className="sr-only focus:not-sr-only focus:fixed focus:left-2 focus:top-2 focus:z-50 focus:rounded-full focus:bg-brand focus:px-4 focus:py-2 focus:font-bold">Pular para o conteúdo</a>
      <Header />
      <main id="conteudo" className={`flex-1 ${map ? 'min-h-0' : ''}`}><Suspense fallback={<Spinner />}><Outlet /></Suspense></main>
      {!bare && <Footer />}
      <ScrollRestoration getKey={(l) => l.pathname} />
    </div>
  )
}

export const router = createBrowserRouter([
  {
    element: <Shell />,
    children: [
      { index: true, element: <HomePage /> },
      { path: 'estabelecimentos', element: <SearchPage /> },
      { path: 'categoria/:slug', element: <SearchPage /> },
      { path: 'mapa', element: <MapPage /> },
      { path: 'estabelecimento/:slug', element: <PlacePage /> },
      { path: 'concurso', element: <ContestListPage /> },
      { path: 'concurso/:slug', element: <ContestPage /> },
      { path: 'certificado/:code', element: <CertificatePage /> },
      { path: 'cadastrar', element: <RegisterPage /> },
      { path: 'auth/retorno', element: <AuthCallbackPage /> },
      { path: 'painel', element: <PanelHome /> },
      { path: 'painel/:id', element: <PlacePanel /> },
      { path: 'jurado', element: <JurorHome /> },
      { path: 'jurado/:edition', element: <JurorEdition /> },
      { path: 'jurado/:edition/:visit', element: <JurorSheet /> },
      { path: ':city', element: <CityPage /> },
      { path: '*', element: <NotFound /> },
    ],
  },
])

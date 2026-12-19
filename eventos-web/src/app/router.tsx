import { createBrowserRouter } from 'react-router'
import { Layout } from '@/components/Layout'
import { HomePage } from '@/pages/HomePage'
import { AgendaPage, CoveragesPage, PartnerPage } from '@/pages/ListPages'
import { CoveragePage, EventPage } from '@/pages/DetailPages'
import { AuthCallbackPage, LoginPage, MyPhotosPage, NotFound, PrivacyPage, RemovalPage } from '@/pages/UserPages'
import { CoverageEditor, EventEditor, PanelPage } from '@/pages/PanelPages'

export const router = createBrowserRouter([
  {
    path: '/',
    element: <Layout />,
    children: [
      { index: true, element: <HomePage /> },
      { path: 'coberturas', element: <CoveragesPage /> },
      { path: 'videos', element: <CoveragesPage videos /> },
      { path: 'cobertura/:slug', element: <CoveragePage /> },
      { path: 'agenda', element: <AgendaPage /> },
      { path: 'evento/:slug', element: <EventPage /> },
      { path: 'parceiro/:slug', element: <PartnerPage /> },
      { path: 'minhas-fotos', element: <MyPhotosPage /> },
      { path: 'remocao', element: <RemovalPage /> },
      { path: 'privacidade', element: <PrivacyPage /> },
      { path: 'painel', element: <PanelPage /> },
      { path: 'painel/cobertura/:id', element: <CoverageEditor /> },
      { path: 'painel/evento/:id', element: <EventEditor /> },
      { path: 'entrar', element: <LoginPage /> },
      { path: 'auth/retorno', element: <AuthCallbackPage /> },
      { path: '*', element: <NotFound /> },
    ],
  },
])

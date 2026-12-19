import { createBrowserRouter } from 'react-router'
import { Layout } from '@/components/Layout'
import { HomePage } from '@/pages/HomePage'
import { ArticlePage } from '@/pages/ArticlePage'
import { ListPage, LegacyRegion } from '@/pages/ListPage'
import { TipPage } from '@/pages/TipPage'
import { AboutPage, AuthCallbackPage, NotFound, PrivacyPage } from '@/pages/InfoPages'

export const router = createBrowserRouter([
  {
    path: '/',
    element: <Layout />,
    children: [
      { index: true, element: <HomePage /> },
      { path: 'materia/:slug', element: <ArticlePage /> },
      { path: 'editoria/:slug', element: <ListPage mode="category" /> },
      { path: 'busca', element: <ListPage mode="search" /> },
      { path: 'videos', element: <ListPage mode="videos" /> },
      { path: 'ultimas', element: <ListPage mode="latest" /> },
      { path: 'estados', element: <ListPage mode="states" /> },
      { path: 'estado/:uf', element: <ListPage mode="place" /> },
      { path: 'estado/:uf/:id', element: <ListPage mode="place" /> },
      { path: 'nacional', element: <ListPage mode="national" /> },
      { path: 'regiao/:id', element: <LegacyRegion /> },
      { path: 'envie-sua-pauta', element: <TipPage /> },
      { path: 'expediente', element: <AboutPage /> },
      { path: 'privacidade', element: <PrivacyPage /> },
      { path: 'auth/retorno', element: <AuthCallbackPage /> },
      { path: '*', element: <NotFound /> },
    ],
  },
])

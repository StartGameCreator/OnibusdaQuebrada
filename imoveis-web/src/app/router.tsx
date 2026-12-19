import { createBrowserRouter } from 'react-router'
import { Layout } from '@/components/Layout'
import { HomePage } from '@/pages/HomePage'
import { SearchPage } from '@/pages/SearchPage'
import { PropertyPage } from '@/pages/PropertyPage'
import { AdvertisePage, DashboardPage, EditorPage, LeadsPage, ProfilePage } from '@/pages/Panel'
import { AuthCallbackPage, FavoritesPage, LoginPage, NotFound, PrivacyPage, SafetyPage } from '@/pages/InfoPages'

export const router = createBrowserRouter([
  {
    path: '/',
    element: <Layout />,
    children: [
      { index: true, element: <HomePage /> },
      { path: 'comprar', element: <SearchPage key="sale" purpose="sale" /> },
      { path: 'alugar', element: <SearchPage key="rent" purpose="rent" /> },
      { path: 'imovel/:slugId', element: <PropertyPage /> },
      { path: 'favoritos', element: <FavoritesPage /> },
      { path: 'anunciar', element: <AdvertisePage /> },
      { path: 'painel', element: <DashboardPage /> },
      { path: 'painel/novo', element: <EditorPage key="novo" /> },
      { path: 'painel/anuncio/:id', element: <EditorPage /> },
      { path: 'painel/contatos', element: <LeadsPage /> },
      { path: 'painel/perfil', element: <ProfilePage /> },
      { path: 'seguranca', element: <SafetyPage /> },
      { path: 'privacidade', element: <PrivacyPage /> },
      { path: 'entrar', element: <LoginPage /> },
      { path: 'auth/retorno', element: <AuthCallbackPage /> },
      { path: '*', element: <NotFound /> },
    ],
  },
])

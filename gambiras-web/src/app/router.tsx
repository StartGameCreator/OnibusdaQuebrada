import { createBrowserRouter } from 'react-router'
import { Layout } from '@/components/Layout'
import { HomePage } from '@/pages/HomePage'
import { SearchPage } from '@/pages/SearchPage'
import { ListingPage } from '@/pages/ListingPage'
import { SellerPage } from '@/pages/SellerPage'
import { ChatPage } from '@/pages/ChatPage'
import { EditorPage, MyListingsPage } from '@/pages/MinePages'
import { AuthCallbackPage, FavoritesPage, LoginPage, NotFound, PrivacyPage, RulesPage, SafetyPage } from '@/pages/InfoPages'

export const router = createBrowserRouter([
  {
    path: '/',
    element: <Layout />,
    children: [
      { index: true, element: <HomePage /> },
      { path: 'busca', element: <SearchPage /> },
      { path: 'categoria/:slug', element: <SearchPage /> },
      { path: 'anuncio/:slugId', element: <ListingPage /> },
      { path: 'perfil/:id', element: <SellerPage /> },
      { path: 'chat', element: <ChatPage /> },
      { path: 'chat/:id', element: <ChatPage /> },
      { path: 'meus-anuncios', element: <MyListingsPage /> },
      { path: 'anunciar', element: <EditorPage key="novo" /> },
      { path: 'anunciar/:id', element: <EditorPage /> },
      { path: 'favoritos', element: <FavoritesPage /> },
      { path: 'seguranca', element: <SafetyPage /> },
      { path: 'regras', element: <RulesPage /> },
      { path: 'privacidade', element: <PrivacyPage /> },
      { path: 'entrar', element: <LoginPage /> },
      { path: 'auth/retorno', element: <AuthCallbackPage /> },
      { path: '*', element: <NotFound /> },
    ],
  },
])

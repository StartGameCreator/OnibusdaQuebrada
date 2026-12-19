import { createBrowserRouter } from 'react-router'
import { Layout } from '@/components/Layout'
import { HomePage } from '@/pages/HomePage'
import { SearchPage } from '@/pages/SearchPage'
import { VehiclePage } from '@/pages/VehiclePage'
import { ComparePage, DealerPage, DealersPage, FinancingPage, FipePage } from '@/pages/ToolsPages'
import { AdvertiserPage, EditorPage, LeadsPage, PanelPage } from '@/pages/PanelPages'
import { AgendaPage, EventEditorPage, EventPage, MyEventsPage } from '@/pages/EventsPages'
import { AuthCallbackPage, FavoritesPage, LoginPage, NotFound, PrivacyPage, RulesPage, SafeBuyPage } from '@/pages/InfoPages'

export const router = createBrowserRouter([
  {
    path: '/',
    element: <Layout />,
    children: [
      { index: true, element: <HomePage /> },
      { path: 'comprar', element: <SearchPage /> },
      { path: 'carros', element: <SearchPage key="car" preset="car" /> },
      { path: 'motos', element: <SearchPage key="moto" preset="motorcycle" /> },
      { path: 'veiculo/:slugId', element: <VehiclePage /> },
      { path: 'revendas', element: <DealersPage /> },
      { path: 'revenda/:slugId', element: <DealerPage /> },
      { path: 'comparar', element: <ComparePage /> },
      { path: 'financiamento', element: <FinancingPage /> },
      { path: 'tabela-fipe', element: <FipePage /> },
      { path: 'vender', element: <EditorPage key="novo" /> },
      { path: 'vender/:id', element: <EditorPage /> },
      { path: 'painel', element: <PanelPage /> },
      { path: 'painel/contatos', element: <LeadsPage /> },
      { path: 'painel/cadastro', element: <AdvertiserPage /> },
      { path: 'antigos', element: <AgendaPage /> },
      { path: 'antigos/evento/:slugId', element: <EventPage /> },
      { path: 'antigos/divulgar', element: <EventEditorPage key="novo" /> },
      { path: 'antigos/divulgar/:id', element: <EventEditorPage /> },
      { path: 'painel/eventos', element: <MyEventsPage /> },
      { path: 'favoritos', element: <FavoritesPage /> },
      { path: 'compra-segura', element: <SafeBuyPage /> },
      { path: 'regras', element: <RulesPage /> },
      { path: 'privacidade', element: <PrivacyPage /> },
      { path: 'entrar', element: <LoginPage /> },
      { path: 'auth/retorno', element: <AuthCallbackPage /> },
      { path: '*', element: <NotFound /> },
    ],
  },
])

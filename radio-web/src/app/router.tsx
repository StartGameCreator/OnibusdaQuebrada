import { createBrowserRouter } from 'react-router'
import { Layout } from '@/components/Layout'
import { HomePage } from '@/pages/HomePage'
import { RoomsPage } from '@/pages/RoomsPage'
import { ChatRoomPage } from '@/pages/ChatRoomPage'
import { RequestsPage } from '@/pages/RequestsPage'
import { SchedulePage } from '@/pages/SchedulePage'
import { ProfilePage } from '@/pages/ProfilePage'
import { AuthCallbackPage, LoginPage } from '@/pages/AuthPages'
import { NotFound, PrivacyPage, RulesPage } from '@/pages/InfoPages'
import { ModerationPage } from '@/pages/ModerationPage'

export const router = createBrowserRouter([
  {
    path: '/',
    element: <Layout />,
    children: [
      { index: true, element: <HomePage /> },
      { path: 'salas', element: <RoomsPage /> },
      { path: 'salas/:slug', element: <ChatRoomPage /> },
      { path: 'pedidos', element: <RequestsPage /> },
      { path: 'programacao', element: <SchedulePage /> },
      { path: 'perfil', element: <ProfilePage /> },
      { path: 'entrar', element: <LoginPage /> },
      { path: 'auth/retorno', element: <AuthCallbackPage /> },
      { path: 'regras', element: <RulesPage /> },
      { path: 'privacidade', element: <PrivacyPage /> },
      { path: 'moderacao', element: <ModerationPage /> },
      { path: '*', element: <NotFound /> },
    ],
  },
])

import { createBrowserRouter } from 'react-router'
import { Layout } from '@/components/Layout'
import { AgendaPage, ArtistsPage, FeedPage, GroupsPage, HomePage, PostPage } from '@/pages/DiscoverPages'
import { ArtistPage } from '@/pages/ArtistPage'
import { NewsPage } from '@/pages/NewsPage'
import { ResumePage } from '@/pages/ResumePage'
import { GroupPage, NewGroupPage } from '@/pages/GroupPages'
import { MyShowsPage, ProfilePage, ReceivedBookingsPage, SentBookingsPage } from '@/pages/PanelPages'
import { IncentivePage, ProjectEditorPage, ProjectsPage } from '@/pages/IncentivePages'
import { AuthCallbackPage, LoginPage, NotFound, PrivacyPage, RulesPage } from '@/pages/InfoPages'

export const router = createBrowserRouter([
  {
    path: '/',
    element: <Layout />,
    children: [
      { index: true, element: <HomePage /> },
      { path: 'feed', element: <FeedPage /> },
      { path: 'post/:id', element: <PostPage /> },
      { path: 'artistas', element: <ArtistsPage /> },
      { path: 'agenda', element: <AgendaPage /> },
      { path: 'noticias', element: <NewsPage /> },
      { path: 'grupos', element: <GroupsPage /> },
      { path: 'grupos/novo', element: <NewGroupPage /> },
      { path: 'grupos/:slug', element: <GroupPage /> },
      { path: 'incentivo', element: <IncentivePage /> },
      { path: 'projetos', element: <ProjectsPage /> },
      { path: 'projetos/novo', element: <ProjectEditorPage key="novo" /> },
      { path: 'projetos/:id', element: <ProjectEditorPage /> },
      { path: 'painel', element: <ProfilePage /> },
      { path: 'painel/curriculo', element: <ResumePage /> },
      { path: 'painel/shows', element: <MyShowsPage /> },
      { path: 'painel/orcamentos', element: <ReceivedBookingsPage /> },
      { path: 'meus-pedidos', element: <SentBookingsPage /> },
      { path: 'regras', element: <RulesPage /> },
      { path: 'privacidade', element: <PrivacyPage /> },
      { path: 'entrar', element: <LoginPage /> },
      { path: 'auth/retorno', element: <AuthCallbackPage /> },
      // Perfil do artista: cultura.daquebrada.app.br/@nome (o componente confere o "@")
      { path: ':handle', element: <ArtistPage /> },
      { path: '*', element: <NotFound /> },
    ],
  },
])

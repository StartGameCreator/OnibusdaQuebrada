import { createBrowserRouter } from 'react-router'
import { Layout } from '@/components/Layout'
import { HomePage } from '@/pages/HomePage'
import { SearchPage } from '@/pages/SearchPage'
import { MapPage } from '@/pages/MapPage'
import { ByPlacePage } from '@/pages/ByPlacePage'
import { ResumePage } from '@/pages/ResumePage'
import { ECOSYSTEM } from '@/ecosystem'
import { useParams } from 'react-router'
import { useEffect } from 'react'

/** Os cursos agora ficam em cursos.daquebrada.app.br: links antigos são redirecionados. */
function ToCursos() {
  const { slug } = useParams()
  useEffect(() => { window.location.replace(`${ECOSYSTEM.cursos.url}${slug ? `/curso/${slug}` : '/'}`) }, [slug])
  return <p className="py-16 text-center text-neutral-500">Abrindo os Cursos da Quebrada…</p>
}
import { ProPage } from '@/pages/ProPage'
import { RequestPage } from '@/pages/RequestPage'
import { FavoritesPage, InboxPage, MyOrdersPage, MyRequestsPage, RequestDetailPage } from '@/pages/ClientPages'
import { LeadsPage, PanelHome, ProfilePage, ProOrdersPage, QuotesPage, ReviewsPage } from '@/pages/PanelPages'
import { AgendaPage, BillingPage, PortfolioPage, SealsPage, ServicesPage } from '@/pages/PanelPages2'
import { AuthCallbackPage, BecomeProPage, HowItWorksPage, LoginPage, NotFound, PrivacyPage, RulesPage, SafetyPage } from '@/pages/InfoPages'

export const router = createBrowserRouter([
  {
    path: '/',
    element: <Layout />,
    children: [
      { index: true, element: <HomePage /> },
      { path: 'buscar', element: <SearchPage /> },
      { path: 'mapa', element: <MapPage /> },
      { path: 'por-cidade', element: <ByPlacePage /> },
      { path: 'cursos', element: <ToCursos /> },
      { path: 'cursos/:slug', element: <ToCursos /> },
      { path: 'servicos/:slug', element: <SearchPage /> },
      { path: 'p/:slug', element: <ProPage /> },
      { path: 'pedir', element: <RequestPage /> },
      { path: 'meus-pedidos', element: <MyRequestsPage /> },
      { path: 'meus-pedidos/:id', element: <RequestDetailPage /> },
      { path: 'meus-servicos', element: <MyOrdersPage /> },
      { path: 'favoritos', element: <FavoritesPage /> },
      { path: 'mensagens', element: <InboxPage /> },
      { path: 'mensagens/:id', element: <InboxPage /> },
      { path: 'painel', element: <PanelHome /> },
      { path: 'painel/perfil', element: <ProfilePage /> },
      { path: 'painel/curriculo', element: <ResumePage /> },
      { path: 'painel/pedidos', element: <LeadsPage /> },
      { path: 'painel/propostas', element: <QuotesPage /> },
      { path: 'painel/servicos', element: <ProOrdersPage /> },
      { path: 'painel/precos', element: <ServicesPage /> },
      { path: 'painel/agenda', element: <AgendaPage /> },
      { path: 'painel/portfolio', element: <PortfolioPage /> },
      { path: 'painel/selos', element: <SealsPage /> },
      { path: 'painel/avaliacoes', element: <ReviewsPage /> },
      { path: 'painel/plano', element: <BillingPage /> },
      { path: 'como-funciona', element: <HowItWorksPage /> },
      { path: 'seja-profissional', element: <BecomeProPage /> },
      { path: 'seguranca', element: <SafetyPage /> },
      { path: 'regras', element: <RulesPage /> },
      { path: 'privacidade', element: <PrivacyPage /> },
      { path: 'entrar', element: <LoginPage /> },
      { path: 'auth/retorno', element: <AuthCallbackPage /> },
      { path: '*', element: <NotFound /> },
    ],
  },
])

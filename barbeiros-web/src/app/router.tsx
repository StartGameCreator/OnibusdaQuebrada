import { createBrowserRouter, Link, Navigate, Outlet, ScrollRestoration } from 'react-router'
import { Header } from '@/components/Header'
import { Footer } from '@/components/Footer'
import { HomePage } from '@/pages/HomePage'
import { ShopsPage } from '@/pages/ShopsPage'
import { ShopPage } from '@/pages/ShopPage'
import { BookingPage } from '@/pages/BookingPage'
import { MyAppointmentsPage, NoticesPage, QueueStatusPage } from '@/pages/CustomerPages'
import { FeedPage, NewPostPage, ProductPage, StorePage } from '@/pages/FeedStorePages'
import { ForBarbersPage } from '@/pages/ForBarbersPage'
import { AuthCallbackPage } from '@/pages/AuthCallbackPage'
import { PanelHome, PanelLayout } from '@/panel/PanelLayout'
import { AgendaPage, TodayPage } from '@/panel/AgendaPages'
import { CashPage, QueuePage } from '@/panel/QueueCashPages'
import { CampaignsPage, CatalogPage, ClientsPage, PaymentsPage, ReviewsPage, ShowcasePage, TeamPage } from '@/panel/ManagePages'

function Shell() {
  return (
    <div className="flex min-h-dvh flex-col">
      <a href="#conteudo" className="sr-only focus:not-sr-only focus:fixed focus:left-2 focus:top-2 focus:z-50 focus:bg-brand focus:px-3 focus:py-2 focus:font-semibold">Pular para o conteúdo</a>
      <Header />
      <main id="conteudo" className="flex-1"><Outlet /></main>
      <Footer />
      <ScrollRestoration />
    </div>
  )
}

function NotFound() {
  return (
    <section className="mx-auto max-w-md px-4 py-24 text-center">
      <div className="mx-auto mb-5 h-1.5 w-16 pole" aria-hidden />
      <h1 className="display text-5xl font-bold">Página não encontrada</h1>
      <Link to="/barbearias" className="btn-brass mt-6">Ver barbearias</Link>
    </section>
  )
}

export const router = createBrowserRouter([
  {
    element: <Shell />,
    children: [
      { index: true, element: <HomePage /> },
      { path: 'barbearias', element: <ShopsPage /> },
      { path: 'b/:slug', element: <ShopPage /> },
      { path: 'b/:slug/agendar', element: <BookingPage /> },
      { path: 'fila/:token', element: <QueueStatusPage /> },
      { path: 'feed', element: <FeedPage /> },
      { path: 'feed/novo', element: <NewPostPage /> },
      { path: 'loja', element: <StorePage /> },
      { path: 'loja/:id', element: <ProductPage /> },
      { path: 'meus-horarios', element: <MyAppointmentsPage /> },
      { path: 'avisos', element: <NoticesPage /> },
      { path: 'para-barbearias', element: <ForBarbersPage /> },
      { path: 'auth/retorno', element: <AuthCallbackPage /> },
      { path: 'painel', element: <PanelHome /> },
      {
        path: 'painel/:id',
        element: <PanelLayout />,
        children: [
          { index: true, element: <Navigate to="hoje" replace /> },
          { path: 'hoje', element: <TodayPage /> },
          { path: 'agenda', element: <AgendaPage /> },
          { path: 'fila', element: <QueuePage /> },
          { path: 'caixa', element: <CashPage /> },
          { path: 'clientes', element: <ClientsPage /> },
          { path: 'campanhas', element: <CampaignsPage /> },
          { path: 'avaliacoes', element: <ReviewsPage /> },
          { path: 'servicos', element: <CatalogPage /> },
          { path: 'equipe', element: <TeamPage /> },
          { path: 'vitrine', element: <ShowcasePage /> },
          { path: 'pagamentos', element: <PaymentsPage /> },
        ],
      },
      { path: '*', element: <NotFound /> },
    ],
  },
])

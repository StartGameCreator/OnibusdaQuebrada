import { lazy, Suspense } from 'react'
import { createBrowserRouter, Outlet, ScrollRestoration, useLocation } from 'react-router'
import { Header } from '@/components/Header'
import { Footer } from '@/components/Footer'
import { PlaceModal } from '@/components/PlaceModal'
import { Spinner } from '@/components/Ui'
import { NotFound } from '@/components/NotFound'
import { AuthCallbackPage } from '@/pages/AuthCallbackPage'
import { HomePage } from '@/pages/HomePage'
import { CouponsPage } from '@/pages/CouponsPage'
import { CategoryPage, CityPage, SearchPage } from '@/pages/SearchPages'
import { StorePage } from '@/pages/StorePage'
import { CartPage } from '@/pages/CartPage'

const CheckoutPage = lazy(() => import('@/pages/CheckoutPage').then((m) => ({ default: m.CheckoutPage })))
const OrderPage = lazy(() => import('@/pages/OrderPage').then((m) => ({ default: m.OrderPage })))
const account = () => import('@/pages/AccountPages')
const OrdersPage = lazy(() => account().then((m) => ({ default: m.OrdersPage })))
const FavoritesPage = lazy(() => account().then((m) => ({ default: m.FavoritesPage })))
const NoticesPage = lazy(() => account().then((m) => ({ default: m.NoticesPage })))
const AccountPage = lazy(() => account().then((m) => ({ default: m.AccountPage })))
const RegisterPage = lazy(() => import('@/pages/RegisterPage').then((m) => ({ default: m.RegisterPage })))
const PrivacyPage = lazy(() => import('@/pages/PrivacyPage').then((m) => ({ default: m.PrivacyPage })))
const CourierPage = lazy(() => import('@/pages/CourierPage').then((m) => ({ default: m.CourierPage })))
const PanelHome = lazy(() => import('@/panel/PanelHome'))
const StorePanel = lazy(() => import('@/panel/StorePanel'))

function Shell() {
  const { pathname } = useLocation()
  const work = pathname.startsWith('/painel/') || pathname === '/entregador'
  return (
    <div className="flex min-h-dvh flex-col">
      <a href="#conteudo" className="sr-only focus:not-sr-only focus:fixed focus:left-2 focus:top-2 focus:z-50 focus:rounded-full focus:bg-brand focus:px-4 focus:py-2 focus:font-bold">Pular para o conteúdo</a>
      <Header />
      <main id="conteudo" className="flex-1"><Suspense fallback={<Spinner />}><Outlet /></Suspense></main>
      {!work && <Footer />}
      <PlaceModal />
      <ScrollRestoration getKey={(l) => l.pathname} />
    </div>
  )
}

export const router = createBrowserRouter([
  {
    element: <Shell />,
    children: [
      { index: true, element: <HomePage /> },
      { path: 'lojas', element: <SearchPage /> },
      { path: 'busca', element: <SearchPage /> },
      { path: 'mapa', element: <SearchPage map /> },
      { path: 'cidade/:slug', element: <CityPage /> },
      { path: 'categoria/:slug', element: <CategoryPage /> },
      { path: 'loja/:slug', element: <StorePage /> },
      { path: 'cupons', element: <CouponsPage /> },
      { path: 'sacola', element: <CartPage /> },
      { path: 'finalizar', element: <CheckoutPage /> },
      { path: 'pedido/:code', element: <OrderPage /> },
      { path: 'pedidos', element: <OrdersPage /> },
      { path: 'favoritos', element: <FavoritesPage /> },
      { path: 'avisos', element: <NoticesPage /> },
      { path: 'conta', element: <AccountPage /> },
      { path: 'cadastrar', element: <RegisterPage /> },
      { path: 'privacidade', element: <PrivacyPage /> },
      { path: 'auth/retorno', element: <AuthCallbackPage /> },
      { path: 'entregador', element: <CourierPage /> },
      { path: 'painel', element: <PanelHome /> },
      { path: 'painel/:id', element: <StorePanel /> },
      { path: '*', element: <NotFound /> },
    ],
  },
])

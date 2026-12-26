import { createBrowserRouter, Link, Outlet, ScrollRestoration } from 'react-router'
import { Header } from '@/components/Header'
import { Footer } from '@/components/Footer'
import { HomePage } from '@/pages/HomePage'
import { AccountPage } from '@/pages/AccountPage'
import { AuthCallbackPage } from '@/pages/AuthCallbackPage'
import { ConnectPage } from '@/pages/ConnectPage'
import { AboutPage } from '@/pages/AboutPage'
import { PresentationPage } from '@/pages/PresentationPage'
import { CategoryPage, ServicesPage } from '@/pages/ServicesPages'
import { OneAccountPage } from '@/pages/OneAccountPage'

function Shell() {
  return (
    <div className="flex min-h-dvh flex-col">
      <a href="#conteudo" className="sr-only focus:not-sr-only focus:fixed focus:left-2 focus:top-2 focus:z-50 focus:rounded-lg focus:bg-brand focus:px-3 focus:py-2 focus:font-semibold">Pular para o conteúdo</a>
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
      <p className="eyebrow">Erro 404</p>
      <h1 className="mt-3 text-4xl font-semibold tracking-tight">Esta página não existe.</h1>
      <Link to="/servicos" className="mt-8 inline-flex rounded-full bg-ink px-6 py-3.5 font-semibold text-paper">Ver os serviços</Link>
    </section>
  )
}

export const router = createBrowserRouter([
  {
    element: <Shell />,
    children: [
      { index: true, element: <HomePage /> },
      { path: 'conheca', element: <PresentationPage /> },
      { path: 'sobre', element: <AboutPage /> },
      { path: 'servicos', element: <ServicesPage /> },
      { path: 'servicos/:area', element: <CategoryPage /> },
      { path: 'conta-unica', element: <OneAccountPage /> },
      { path: 'conta', element: <AccountPage /> },
      { path: 'entrar', element: <AccountPage /> },
      { path: 'auth/retorno', element: <AuthCallbackPage /> },
      { path: 'auth/conectar', element: <ConnectPage /> },
      { path: '*', element: <NotFound /> },
    ],
  },
])

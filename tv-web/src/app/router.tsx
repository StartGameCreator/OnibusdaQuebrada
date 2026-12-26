import { lazy, Suspense } from 'react'
import { createBrowserRouter, Outlet, ScrollRestoration } from 'react-router'
import { Footer } from '@/components/Footer'
import { Header } from '@/components/Header'
import { NotFound } from '@/components/NotFound'
import { Spinner } from '@/components/Ui'
import { AuthCallbackPage } from '@/pages/AuthCallbackPage'
import { ChannelPage } from '@/pages/ChannelPage'
import { HomePage } from '@/pages/HomePage'
import { useSyncLocalTv } from '@/services/myTv'
import { useRemote } from './remote'

const ProgramPage = lazy(() => import('@/pages/ProgramPage').then((m) => ({ default: m.ProgramPage })))
const LivePage = lazy(() => import('@/pages/LivePages').then((m) => ({ default: m.LivePage })))
const LiveListPage = lazy(() => import('@/pages/LivePages').then((m) => ({ default: m.LiveListPage })))
const GuidePage = lazy(() => import('@/pages/GuidePage').then((m) => ({ default: m.GuidePage })))
const SearchPage = lazy(() => import('@/pages/SearchPage').then((m) => ({ default: m.SearchPage })))
const MyTvPage = lazy(() => import('@/pages/MyTvPage').then((m) => ({ default: m.MyTvPage })))
const PrivacyPage = lazy(() => import('@/pages/PrivacyPage').then((m) => ({ default: m.PrivacyPage })))

function Shell() {
  useRemote()
  useSyncLocalTv()
  return (
    <div className="flex min-h-dvh flex-col">
      <a href="#conteudo" tabIndex={0} className="sr-only focus:not-sr-only focus:fixed focus:left-2 focus:top-2 focus:z-50 focus:rounded-lg focus:bg-brand focus:px-4 focus:py-2 focus:font-bold focus:text-ink">Pular para o conteúdo</a>
      <Header />
      <main id="conteudo" tabIndex={-1} className="flex-1 outline-none"><Suspense fallback={<Spinner />}><Outlet /></Suspense></main>
      <Footer />
      {/* Cada entrada do histórico guarda a própria rolagem: voltar devolve a tela como estava */}
      <ScrollRestoration />
    </div>
  )
}

// Endereços fixos repetidos em TvCatalog::RESERVED e no Nginx: um canal criado no painel não pode usar estes nomes
export const router = createBrowserRouter([
  {
    element: <Shell />,
    children: [
      { index: true, element: <HomePage /> },
      { path: 'programa/:slug/:episode?', element: <ProgramPage /> },
      { path: 'ao-vivo', element: <LiveListPage /> },
      { path: 'ao-vivo/:id', element: <LivePage /> },
      { path: 'programacao', element: <GuidePage /> },
      { path: 'pesquisa', element: <SearchPage /> },
      { path: 'minha-tv', element: <MyTvPage /> },
      { path: 'privacidade', element: <PrivacyPage /> },
      { path: 'auth/retorno', element: <AuthCallbackPage /> },
      { path: ':channel', element: <ChannelPage /> },
      { path: '*', element: <NotFound /> },
    ],
  },
])

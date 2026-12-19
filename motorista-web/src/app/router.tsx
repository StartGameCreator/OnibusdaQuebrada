import { createBrowserRouter } from 'react-router'
import { Layout } from '@/components/Layout'
import { HomePage } from '@/pages/HomePage'
import { CouponsPage, MyRidesPage, PromosPage, RideSummaryPage, SharePage } from '@/pages/PassengerPages'
import { DriverConsole } from '@/pages/DriverConsole'
import { DriverDocsPage, DriverEarningsPage, DriverPaymentsPage, DriverProfilePage, DriverPromosPage, DriverRidesPage, DriverTariffsPage } from '@/pages/DriverPages'
import { AuthCallbackPage, BecomeDriverPage, HowItWorksPage, LoginPage, NotFound, PrivacyPage, SafetyPage } from '@/pages/InfoPages'

export const router = createBrowserRouter([
  {
    path: '/',
    element: <Layout />,
    children: [
      { index: true, element: <HomePage /> },
      { path: 'corrida/:id', element: <RideSummaryPage /> },
      { path: 'minhas-corridas', element: <MyRidesPage /> },
      { path: 'cupons', element: <CouponsPage /> },
      { path: 'promocoes', element: <PromosPage /> },
      { path: 'viagem/:token', element: <SharePage /> },
      { path: 'painel', element: <DriverConsole /> },
      { path: 'painel/cadastro', element: <DriverProfilePage /> },
      { path: 'painel/documentos', element: <DriverDocsPage /> },
      { path: 'painel/precos', element: <DriverTariffsPage /> },
      { path: 'painel/pagamentos', element: <DriverPaymentsPage /> },
      { path: 'painel/corridas', element: <DriverRidesPage /> },
      { path: 'painel/ganhos', element: <DriverEarningsPage /> },
      { path: 'painel/promocoes', element: <DriverPromosPage /> },
      { path: 'como-funciona', element: <HowItWorksPage /> },
      { path: 'seja-motorista', element: <BecomeDriverPage /> },
      { path: 'seguranca', element: <SafetyPage /> },
      { path: 'privacidade', element: <PrivacyPage /> },
      { path: 'entrar', element: <LoginPage /> },
      { path: 'auth/retorno', element: <AuthCallbackPage /> },
      { path: '*', element: <NotFound /> },
    ],
  },
])

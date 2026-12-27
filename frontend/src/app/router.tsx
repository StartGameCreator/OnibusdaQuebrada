import { lazy, Suspense, type ReactNode } from 'react'
import { createBrowserRouter, Link } from 'react-router'
import { PassengerLayout } from '@/layouts/PassengerLayout'
import { OperatorLayout } from '@/layouts/OperatorLayout'
import { AdminLayout } from '@/layouts/AdminLayout'
import { Loading } from '@/components/States'
import { RequireAuth } from '@/modules/auth/RequireAuth'
import { HomePage } from '@/modules/passenger/HomePage'
import { LinesPage } from '@/modules/transit/LinesPage'
import { LineDetailPage } from '@/modules/transit/LineDetailPage'
import { ProfilePage } from '@/modules/passenger/ProfilePage'
import { InstallGuidePage } from '@/modules/passenger/InstallGuidePage'
import { RadioPage } from '@/modules/radio/RadioPage'
import { OccurrencesPage } from '@/modules/occurrences/OccurrencesPage'
import { VehiclesCatalogPage } from '@/modules/fleet/VehiclesCatalogPage'
import { AlertsPage } from '@/modules/alerts/AlertsPage'
import { PrivacyPage, TermsPage } from '@/modules/legal/LegalPages'
import { LoginPage } from '@/modules/auth/LoginPage'
import { AuthCallbackPage } from '@/modules/auth/AuthCallbackPage'
import { ADMIN_ROLES, OPERATOR_ROLES } from '@/stores/authStore'
import { applyEntryRedirect } from './entry'

// Módulos pesados carregados sob demanda
const LiveMapPage = lazy(() => import('@/modules/maps/LiveMapPage').then((m) => ({ default: m.LiveMapPage })))
const OperationPage = lazy(() => import('@/modules/tracking/OperationPage').then((m) => ({ default: m.OperationPage })))
const ControlCenterPage = lazy(() => import('@/modules/admin/ControlCenterPage').then((m) => ({ default: m.ControlCenterPage })))
const DashboardPage = lazy(() => import('@/modules/admin/DashboardPage').then((m) => ({ default: m.DashboardPage })))
const CompaniesPage = lazy(() => import('@/modules/admin/CompaniesPage').then((m) => ({ default: m.CompaniesPage })))
const VehiclesPage = lazy(() => import('@/modules/admin/VehiclesPage').then((m) => ({ default: m.VehiclesPage })))
const OccurrencesAdminPage = lazy(() => import('@/modules/admin/OccurrencesAdminPage').then((m) => ({ default: m.OccurrencesAdminPage })))
const CompanyOperationsPage = lazy(() => import('@/modules/company/CompanyOperationsPage').then((m) => ({ default: m.CompanyOperationsPage })))
const StopsTerminalsPage = lazy(() => import('@/modules/admin/StopsTerminalsPage').then((m) => ({ default: m.StopsTerminalsPage })))
const SchedulesAdminPage = lazy(() => import('@/modules/admin/SchedulesAdminPage').then((m) => ({ default: m.SchedulesAdminPage })))
const ImportsPage = lazy(() => import('@/modules/admin/ImportsPage').then((m) => ({ default: m.ImportsPage })))
const RadioAdminPage = lazy(() => import('@/modules/admin/RadioAdminPage').then((m) => ({ default: m.RadioAdminPage })))
const NetworkPage = lazy(() => import('@/modules/network/NetworkPage').then((m) => ({ default: m.NetworkPage })))
const ChatModerationPage = lazy(() => import('@/modules/admin/ChatModerationPage').then((m) => ({ default: m.ChatModerationPage })))
const MeetingsPage = lazy(() => import('@/modules/admin/MeetingsPage').then((m) => ({ default: m.MeetingsPage })))
const NewsAdminPage = lazy(() => import('@/modules/admin/NewsAdminPage').then((m) => ({ default: m.NewsAdminPage })))
const CulturaModerationPage = lazy(() => import('@/modules/admin/CulturaPages').then((m) => ({ default: m.CulturaModerationPage })))
const CulturaAssessoriaPage = lazy(() => import('@/modules/admin/CulturaPages').then((m) => ({ default: m.CulturaAssessoriaPage })))
const ProfissionaisModerationPage = lazy(() => import('@/modules/admin/ProfissionaisPages').then((m) => ({ default: m.ProfissionaisModerationPage })))
const ProfissionaisBillingPage = lazy(() => import('@/modules/admin/ProfissionaisPages').then((m) => ({ default: m.ProfissionaisBillingPage })))
const ProfissionaisCategoriesPage = lazy(() => import('@/modules/admin/ProfissionaisPages').then((m) => ({ default: m.ProfissionaisCategoriesPage })))
const CulturaNewsPage = lazy(() => import('@/modules/admin/CulturaNewsPage').then((m) => ({ default: m.CulturaNewsPage })))
const ProfissionaisOnlinePage = lazy(() => import('@/modules/admin/ProfissionaisOnlinePage').then((m) => ({ default: m.ProfissionaisOnlinePage })))
const AtendimentoPage = lazy(() => import('@/modules/atendimento/AtendimentoPage').then((m) => ({ default: m.AtendimentoPage })))
const BotecosAdminPage = lazy(() => import('@/modules/admin/BotecosAdminPage').then((m) => ({ default: m.BotecosAdminPage })))
const DeliveryAdminPage = lazy(() => import('@/modules/admin/DeliveryAdminPage').then((m) => ({ default: m.DeliveryAdminPage })))
const MecanicosAdminPage = lazy(() => import('@/modules/admin/MecanicosAdminPage').then((m) => ({ default: m.MecanicosAdminPage })))
const TvAdminPage = lazy(() => import('@/modules/admin/TvAdminPage').then((m) => ({ default: m.TvAdminPage })))
const BotecosContestPage = lazy(() => import('@/modules/admin/BotecosContestPage').then((m) => ({ default: m.BotecosContestPage })))
const BarbeariaAdminPage = lazy(() => import('@/modules/admin/BarbeariaAdminPage').then((m) => ({ default: m.BarbeariaAdminPage })))
const MarcenariaAdminPage = lazy(() => import('@/modules/admin/MarcenariaAdminPage').then((m) => ({ default: m.MarcenariaAdminPage })))
const MotoristaAdminPage = lazy(() => import('@/modules/admin/MotoristaAdminPage').then((m) => ({ default: m.MotoristaAdminPage })))
const EventosAdminPage = lazy(() => import('@/modules/admin/EventosAdminPage').then((m) => ({ default: m.EventosAdminPage })))
const CursosAdminPage = lazy(() => import('@/modules/admin/CursosAdminPage').then((m) => ({ default: m.CursosAdminPage })))
const CulturaMapPage = lazy(() => import('@/modules/admin/CulturaMapPage').then((m) => ({ default: m.CulturaMapPage })))
const CarangosModerationPage = lazy(() => import('@/modules/admin/CarangosModerationPage').then((m) => ({ default: m.CarangosModerationPage })))
const GambirasModerationPage = lazy(() => import('@/modules/admin/GambirasModerationPage').then((m) => ({ default: m.GambirasModerationPage })))
const RealEstateModerationPage = lazy(() => import('@/modules/admin/RealEstateModerationPage').then((m) => ({ default: m.RealEstateModerationPage })))
const MessengerReportsPage = lazy(() => import('@/modules/admin/MessengerReportsPage').then((m) => ({ default: m.MessengerReportsPage })))
const BrandSettingsPage = lazy(() => import('@/modules/admin/BrandSettingsPage').then((m) => ({ default: m.BrandSettingsPage })))
const GoogleSettingsPage = lazy(() => import('@/modules/admin/GoogleSettingsPage').then((m) => ({ default: m.GoogleSettingsPage })))
const PresentationVideosPage = lazy(() => import('@/modules/admin/PresentationVideosPage').then((m) => ({ default: m.PresentationVideosPage })))
const ModerationSettingsPage = lazy(() => import('@/modules/admin/ModerationSettingsPage').then((m) => ({ default: m.ModerationSettingsPage })))
const MarketingSettingsPage = lazy(() => import('@/modules/admin/MarketingSettingsPage').then((m) => ({ default: m.MarketingSettingsPage })))
const SystemHealthPage = lazy(() => import('@/modules/admin/SystemHealthPage').then((m) => ({ default: m.SystemHealthPage })))
const RadioAudiencePage = lazy(() => import('@/modules/admin/RadioAudiencePage').then((m) => ({ default: m.RadioAudiencePage })))
const RadioEnginePage = lazy(() => import('@/modules/admin/RadioEnginePage').then((m) => ({ default: m.RadioEnginePage })))
const RadioServicesPage = lazy(() => import('@/modules/admin/RadioServicesPage').then((m) => ({ default: m.RadioServicesPage })))
const CommercialAdminPage = lazy(() => import('@/modules/admin/CommercialAdminPage').then((m) => ({ default: m.CommercialAdminPage })))
const MarketplaceAdminPage = lazy(() => import('@/modules/admin/MarketplaceAdminPage').then((m) => ({ default: m.MarketplaceAdminPage })))
const AdvertiserPage = lazy(() => import('@/modules/advertising/AdvertiserPage').then((m) => ({ default: m.AdvertiserPage })))
const MarketplacePage = lazy(() => import('@/modules/marketplace/MarketplacePage').then((m) => ({ default: m.MarketplacePage })))
const LinesAdminPage = lazy(() => import('@/modules/admin/LinesAdminPage').then((m) => ({ default: m.LinesAdminPage })))

const s = (node: ReactNode) => <Suspense fallback={<Loading />}>{node}</Suspense>

function NotFound() {
  return (
    <div className="p-8 text-center">
      <h1 className="text-xl font-bold">Página não encontrada</h1>
      <Link to="/" className="btn-primary mt-4">Voltar ao início</Link>
    </div>
  )
}

// Antes de criar o roteador, que lê o endereço atual
applyEntryRedirect()

export const router = createBrowserRouter([
  {
    element: <PassengerLayout />,
    children: [
      { index: true, element: <HomePage /> },
      { path: 'mapa', element: s(<LiveMapPage />) },
      { path: 'linhas', element: <LinesPage /> },
      { path: 'linhas/:id', element: <LineDetailPage /> },
      { path: 'radio', element: <RadioPage /> },
      { path: 'perfil', element: <ProfilePage /> },
      { path: 'instalar', element: <InstallGuidePage /> },
      { path: 'ocorrencias', element: <OccurrencesPage /> },
      { path: 'onibus', element: <VehiclesCatalogPage /> },
      { path: 'alertas', element: <AlertsPage /> },
      { path: 'lojas', element: s(<MarketplacePage />) },
      { path: 'anuncie', element: <RequireAuth>{s(<AdvertiserPage />)}</RequireAuth> },
    ],
  },
  { path: 'entrar', element: <LoginPage /> },
  // WhatsApp CRM (ADR-086): acesso decidido pelo serviço (atendentes cadastrados e superadmin)
  { path: 'atendimento', element: <RequireAuth>{s(<AtendimentoPage />)}</RequireAuth> },
  { path: 'privacidade', element: <PrivacyPage /> },
  { path: 'termos', element: <TermsPage /> },
  { path: 'auth/retorno', element: <AuthCallbackPage /> },
  {
    path: 'operacao',
    element: <RequireAuth roles={OPERATOR_ROLES}><OperatorLayout /></RequireAuth>,
    children: [{ index: true, element: s(<OperationPage />) }],
  },
  {
    path: 'rede',
    element: <RequireAuth><OperatorLayout /></RequireAuth>,
    children: [{ index: true, element: s(<NetworkPage />) }],
  },
  {
    path: 'admin',
    element: <RequireAuth roles={ADMIN_ROLES}><AdminLayout /></RequireAuth>,
    children: [
      { index: true, element: s(<ControlCenterPage />) },
      { path: 'painel', element: s(<DashboardPage />) },
      { path: 'operacao', element: s(<CompanyOperationsPage />) },
      { path: 'empresas', element: s(<CompaniesPage />) },
      { path: 'veiculos', element: s(<VehiclesPage />) },
      { path: 'linhas', element: s(<LinesAdminPage />) },
      { path: 'ocorrencias', element: s(<OccurrencesAdminPage />) },
      { path: 'pontos', element: s(<StopsTerminalsPage />) },
      { path: 'horarios', element: s(<SchedulesAdminPage />) },
      { path: 'importacoes', element: s(<ImportsPage />) },
      { path: 'radio', element: s(<RadioAdminPage />) },
      { path: 'radio/motor', element: s(<RadioEnginePage />) },
      { path: 'radio/servicos', element: s(<RadioServicesPage />) },
      { path: 'radio/audiencia', element: s(<RadioAudiencePage />) },
      { path: 'saude', element: s(<SystemHealthPage />) },
      { path: 'logo', element: s(<BrandSettingsPage />) },
      { path: 'apresentacao', element: s(<PresentationVideosPage />) },
      { path: 'google', element: s(<GoogleSettingsPage />) },
      { path: 'moderacao-previa', element: s(<ModerationSettingsPage />) },
      { path: 'marketing', element: s(<MarketingSettingsPage />) },
      { path: 'messenger', element: s(<MessengerReportsPage />) },
      { path: 'imoveis', element: s(<RealEstateModerationPage />) },
      { path: 'gambiras', element: s(<GambirasModerationPage />) },
      { path: 'carangos', element: s(<CarangosModerationPage />) },
      { path: 'cultura', element: s(<CulturaModerationPage />) },
      { path: 'cultura/assessoria', element: s(<CulturaAssessoriaPage />) },
      { path: 'cultura/mapa', element: s(<CulturaMapPage />) },
      { path: 'cultura/noticias', element: s(<CulturaNewsPage />) },
      { path: 'profissionais', element: s(<ProfissionaisModerationPage />) },
      { path: 'profissionais/online', element: s(<ProfissionaisOnlinePage />) },
      { path: 'cursos', element: s(<CursosAdminPage />) },
      { path: 'eventos', element: s(<EventosAdminPage />) },
      { path: 'motorista', element: s(<MotoristaAdminPage />) },
      { path: 'marcenaria', element: s(<MarcenariaAdminPage />) },
      { path: 'barbeiros', element: s(<BarbeariaAdminPage />) },
      { path: 'botecos', element: s(<BotecosAdminPage />) },
      { path: 'delivery', element: s(<DeliveryAdminPage />) },
      { path: 'mecanicos', element: s(<MecanicosAdminPage />) },
      { path: 'tv', element: s(<TvAdminPage />) },
      { path: 'botecos/concurso', element: s(<BotecosContestPage />) },
      { path: 'profissionais/cobranca', element: s(<ProfissionaisBillingPage />) },
      { path: 'profissionais/areas', element: s(<ProfissionaisCategoriesPage />) },
      { path: 'noticias', element: s(<NewsAdminPage />) },
      { path: 'reunioes', element: s(<MeetingsPage />) },
      { path: 'reunioes/:id', element: s(<MeetingsPage />) },
      { path: 'rede', element: s(<NetworkPage />) },
      { path: 'moderacao', element: s(<ChatModerationPage />) },
      { path: 'comercial', element: s(<CommercialAdminPage />) },
      { path: 'marketplace', element: s(<MarketplaceAdminPage />) },
    ],
  },
  { path: '*', element: <NotFound /> },
])

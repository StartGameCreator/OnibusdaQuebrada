import { Link } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { AlertTriangle, BellRing, Bus, BusFront, Download, HelpCircle, Megaphone, Map, Settings, ShieldCheck, ShoppingBag, Tag } from 'lucide-react'
import { Logo } from '@/components/Logo'
import { api } from '@/services/api'
import { useInstallPrompt } from '@/pwa/useInstallPrompt'
import { hasRole, OPERATOR_ROLES, ADMIN_ROLES, useAuthStore } from '@/stores/authStore'
import type { LiveVehicle } from '@/types/api'
import { getCurrentWait, getOnboard } from '@/pwa/deviceId'
import { ArrivalsCard } from '@/modules/transit/ArrivalsCard'
import { FavoritesSection } from '@/modules/favorites/FavoritesSection'
import { AdSlot } from '@/modules/advertising/AdSlot'

export function HomePage() {
  const me = useAuthStore((s) => s.me)
  const { installed } = useInstallPrompt()
  const wait = getCurrentWait()
  const onboard = getOnboard()
  const live = useQuery({ queryKey: ['live', 'all'], queryFn: () => api<{ data: LiveVehicle[] }>('/live/vehicles'), refetchInterval: 30_000 })

  return (
    <div className="space-y-5 p-4">
      <header className="flex items-center justify-between pt-2">
        <Logo />
      </header>

      <section className="overflow-hidden rounded-3xl bg-ink p-5 text-paper">
        <p className="text-sm text-brand">DF e Entorno</p>
        <h1 className="mt-1 text-2xl font-extrabold leading-tight">Onde está o seu ônibus agora?</h1>
        <p className="mt-1 text-sm text-neutral-300">
          {live.data ? `${live.data.data.length} ônibus transmitindo localização neste momento.` : 'Veja os ônibus em operação no mapa.'}
        </p>
        <div className="mt-4 grid grid-cols-2 gap-2">
          <Link to="/mapa" className="btn-primary"><Map size={18} /> Mapa</Link>
          <Link to="/linhas" className="btn bg-white/10 text-paper"><Bus size={18} /> Linhas</Link>
        </div>
      </section>

      <FavoritesSection />

      {wait && (
        <section className="surface p-4" aria-label="Seu ponto">
          <p className="text-xs text-neutral-500">Você está aguardando em</p>
          <p className="font-bold">{wait.stopName}</p>
          <div className="mt-2"><ArrivalsCard stopId={wait.stopId} lineId={wait.lineId ?? undefined} compact /></div>
        </section>
      )}
      {onboard && (
        <p className="surface p-3 text-sm">Você marcou que está no ônibus <strong>{onboard.prefix}</strong>. <Link to={`/mapa?onibus=${onboard.vehicleId}`} className="underline">Ver no mapa</Link></p>
      )}

      {hasRole(me, ...OPERATOR_ROLES) && (
        <Link to="/operacao" className="surface flex items-center justify-between p-4 font-semibold">
          Área operacional — Iniciar operação <Bus size={20} />
        </Link>
      )}
      {hasRole(me, ...ADMIN_ROLES) && (
        <Link to="/admin" className="surface flex items-center justify-between p-4 font-semibold">
          Painel administrativo <Settings size={20} />
        </Link>
      )}

      {!installed && (
        <Link to="/instalar" className="surface flex items-center gap-3 p-4">
          <Download className="text-ink dark:text-brand" />
          <span>
            <span className="block font-semibold">Instale o app</span>
            <span className="block text-sm text-neutral-500">Acesso rápido pela tela inicial, sem loja de aplicativos.</span>
          </span>
        </Link>
      )}

      <AdSlot placement="home_banner" />

      <section aria-labelledby="mais">
        <h2 id="mais" className="mb-2 text-sm font-semibold text-neutral-500">Mais</h2>
        <ul className="grid grid-cols-2 gap-2 text-sm">
          <li><Link to="/lojas" className="surface flex min-h-14 items-center gap-2 p-3 font-medium"><ShoppingBag size={18} /> Lojas da Quebrada</Link></li>
          <li><Link to="/alertas" className="surface flex min-h-14 items-center gap-2 p-3 font-medium"><BellRing size={18} /> Meus alertas</Link></li>
          <li><Link to="/onibus" className="surface flex min-h-14 items-center gap-2 p-3 font-medium"><BusFront size={18} /> Todos os ônibus</Link></li>
          <li><Link to="/linhas" className="surface flex min-h-14 items-center gap-2 p-3 font-medium"><Bus size={18} /> Horários</Link></li>
          <li><Link to="/ocorrencias" className="surface flex min-h-14 items-center gap-2 p-3 font-medium"><AlertTriangle size={18} /> Ocorrências</Link></li>
          <li><Link to="/instalar" className="surface flex min-h-14 items-center gap-2 p-3 font-medium"><HelpCircle size={18} /> Ajuda</Link></li>
          <li><Link to="/perfil" className="surface flex min-h-14 items-center gap-2 p-3 font-medium"><Settings size={18} /> Configurações</Link></li>
          <li><Link to="/privacidade" className="surface flex min-h-14 items-center gap-2 p-3 font-medium"><ShieldCheck size={18} /> Privacidade</Link></li>
          <li><Link to="/lojas#ofertas" className="surface flex min-h-14 items-center gap-2 p-3 font-medium"><Tag size={18} /> Ofertas e cupons</Link></li>
          <li><Link to="/anuncie" className="surface flex min-h-14 items-center gap-2 p-3 font-medium"><Megaphone size={18} /> Anuncie conosco</Link></li>
        </ul>
      </section>
    </div>
  )
}

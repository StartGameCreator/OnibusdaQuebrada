import { useEffect, useMemo, useRef, useState, type ReactNode } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { AlertTriangle, CircleStop, Megaphone, MessagesSquare, Play, Satellite, Users, WifiOff } from 'lucide-react'
import { Link } from 'react-router'
import { api, ApiError } from '@/services/api'
import { DemoBadge } from '@/components/Badges'
import { ErrorState, Loading } from '@/components/States'
import { useNow } from '@/hooks/useNow'
import { timeAgo } from '@/modules/maps/freshness'
import type { DriverOverview, Occurrence, OperationalSession, OperatorContext, StopInfo } from '@/types/api'
import { formatDistance, iconFor, MAX_REPORT_SPEED_KMH } from '@/modules/occurrences/categories'
import { useOccurrenceStream } from '@/modules/occurrences/useOccurrenceStream'
import { DriverMap } from './DriverMap'
import { ReportOccurrenceSheet } from './ReportOccurrenceSheet'
import { DriverMessages } from './DriverMessages'
import { playAlert, unlockAudio } from './alertSound'
import { useGpsTracker, type TrackerStatus } from './useGpsTracker'
import { hasNativeBackgroundTracking } from '@/native/backgroundTracking'

const SHIFT_LABEL: Record<string, string> = { dawn: 'Madrugada', morning: 'Manhã', afternoon: 'Tarde', night: 'Noite' }

/**
 * Fluxo: empresa → ônibus → linha → sentido → turno → Iniciar Operação.
 * Durante a operação a tela mostra só o essencial, com botões grandes, para não incentivar
 * o uso do celular durante a condução. Sem anúncios e sem mensagens nesta tela.
 */
export function OperationPage() {
  const current = useQuery({
    queryKey: ['operational', 'current'],
    queryFn: () => api<{ data: OperationalSession | null }>('/operational/sessions/current'),
  })

  if (current.isLoading) return <Loading />
  if (current.error) return <ErrorState error={current.error} />

  return current.data?.data ? <ActiveOperation session={current.data.data} /> : <StartOperation />
}

function StartOperation() {
  const qc = useQueryClient()
  const ctx = useQuery({ queryKey: ['operational', 'context'], queryFn: () => api<OperatorContext>('/operational/context') })
  const [companyId, setCompanyId] = useState<number | null>(null)
  const [vehicleId, setVehicleId] = useState<number | null>(null)
  const [lineId, setLineId] = useState<number | null>(null)
  const [variantId, setVariantId] = useState<number | null>(null)
  const [shift, setShift] = useState('morning')

  const companies = ctx.data?.companies ?? []
  const company = companies.find((c) => c.id === companyId) ?? (companies.length === 1 ? companies[0] : undefined)
  const line = company?.lines.find((l) => l.id === lineId)

  const start = useMutation({
    mutationFn: () =>
      api<{ data: OperationalSession }>('/operational/sessions', {
        method: 'POST',
        body: { vehicle_id: vehicleId, line_variant_id: variantId, shift, device_label: navigator.userAgent.slice(0, 100), source: hasNativeBackgroundTracking() ? 'native' : 'pwa' },
      }),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['operational', 'current'] }),
  })

  if (ctx.isLoading) return <Loading />
  if (ctx.error) return <ErrorState error={ctx.error} />

  if (!companies.length) {
    return (
      <div className="mt-6 rounded-2xl bg-white/10 p-5">
        <h1 className="text-xl font-bold">Vínculo pendente</h1>
        <p className="mt-2 text-sm text-neutral-300">
          {ctx.data?.pending_memberships
            ? 'Sua solicitação de vínculo está aguardando aprovação da empresa ou da administração.'
            : 'Você ainda não tem vínculo aprovado com uma empresa. Solicite no seu Perfil.'}
        </p>
      </div>
    )
  }

  const ready = company && vehicleId && variantId

  return (
    <div className="space-y-5 pt-2">
      <h1 className="text-2xl font-extrabold">Iniciar operação</h1>

      {companies.length > 1 && (
        <Step n={1} title="Empresa">
          <select className="field text-ink" value={company?.id ?? ''} onChange={(e) => { setCompanyId(Number(e.target.value)); setVehicleId(null); setLineId(null); setVariantId(null) }}>
            <option value="">Selecione</option>
            {companies.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
          </select>
        </Step>
      )}

      {company && (
        <>
          <Step n={2} title="Ônibus">
            <select
              className="field text-ink"
              value={vehicleId ?? ''}
              onChange={(e) => {
                const id = Number(e.target.value)
                setVehicleId(id)
                const def = company.vehicles.find((v) => v.id === id)?.default_line_id
                if (def) { setLineId(def); setVariantId(null) }
              }}
            >
              <option value="">Selecione o prefixo</option>
              {company.vehicles.map((v) => (
                <option key={v.id} value={v.id} disabled={v.in_use}>{v.prefix} · {v.plate}{v.in_use ? ' (em operação)' : ''}</option>
              ))}
            </select>
            <p className="mt-1 text-xs text-neutral-400">Não encontrou o ônibus? Peça ao gestor da frota para cadastrá-lo ou aprovar sua solicitação.</p>
          </Step>

          <Step n={3} title="Linha">
            <select className="field text-ink" value={lineId ?? ''} onChange={(e) => { setLineId(Number(e.target.value)); setVariantId(null) }}>
              <option value="">Selecione</option>
              {company.lines.map((l) => <option key={l.id} value={l.id}>{l.code} — {l.name}</option>)}
            </select>
          </Step>

          {line && (
            <Step n={4} title="Sentido">
              <div className="grid gap-2">
                {line.variants.map((v) => (
                  <button key={v.id} onClick={() => setVariantId(v.id)} aria-pressed={variantId === v.id}
                    className={`btn justify-start text-left ${variantId === v.id ? 'bg-brand text-ink' : 'bg-white/10'}`}>
                    {v.origin} → {v.destination}
                  </button>
                ))}
              </div>
            </Step>
          )}

          <Step n={5} title="Turno">
            <div className="grid grid-cols-4 gap-2">
              {(ctx.data?.shifts ?? []).map((s) => (
                <button key={s} onClick={() => setShift(s)} aria-pressed={shift === s} className={`btn min-h-11 px-1 text-sm ${shift === s ? 'bg-brand text-ink' : 'bg-white/10'}`}>
                  {SHIFT_LABEL[s] ?? s}
                </button>
              ))}
            </div>
          </Step>
        </>
      )}

      <Link to="/rede" className="btn w-full bg-white/10"><MessagesSquare size={18} /> Rede de profissionais</Link>

      <div className="rounded-xl bg-white/5 p-3 text-xs text-neutral-300">
        Ao iniciar, o navegador pedirá acesso à localização. Ela é usada só durante esta operação e aparece no mapa como o <strong>ônibus</strong>, nunca com seu nome. Configure tudo <strong>antes de partir</strong>.
      </div>

      {start.error && <p role="alert" className="rounded-xl bg-alert/20 p-3 text-sm">{(start.error as ApiError).message}</p>}

      <button className="btn-primary min-h-16 w-full text-lg" disabled={!ready || start.isPending} onClick={() => { unlockAudio(); start.mutate() }}>
        <Play size={22} /> Iniciar operação
      </button>
    </div>
  )
}

function Step({ n, title, children }: { n: number; title: string; children: ReactNode }) {
  return (
    <section>
      <h2 className="mb-2 flex items-center gap-2 text-sm font-semibold text-neutral-300">
        <span className="grid size-6 place-items-center rounded-full bg-brand text-xs font-bold text-ink">{n}</span> {title}
      </h2>
      {children}
    </section>
  )
}

const STATUS_UI: Record<TrackerStatus, { label: string; tone: string }> = {
  idle: { label: 'Preparando', tone: 'bg-neutral-600' },
  requesting_permission: { label: 'Aguardando GPS', tone: 'bg-delayed' },
  tracking: { label: 'Transmitindo', tone: 'bg-live' },
  paused_background: { label: 'Pausado — app em segundo plano', tone: 'bg-alert' },
  offline_buffering: { label: 'Sem internet — guardando posições', tone: 'bg-delayed' },
  permission_denied: { label: 'Localização bloqueada', tone: 'bg-alert' },
  unsupported: { label: 'GPS indisponível', tone: 'bg-alert' },
  error: { label: 'Operação interrompida', tone: 'bg-alert' },
}

function ActiveOperation({ session }: { session: OperationalSession }) {
  const qc = useQueryClient()
  const now = useNow(1000)
  const gps = useGpsTracker(session.id, session.upload_interval_s)
  const ui = STATUS_UI[gps.status]
  const [confirming, setConfirming] = useState(false)
  const [reporting, setReporting] = useState(false)

  // Libera o áudio dos alertas no primeiro toque (exigência dos navegadores)
  useEffect(() => {
    window.addEventListener('pointerdown', unlockAudio, { once: true })
    return () => window.removeEventListener('pointerdown', unlockAudio)
  }, [])

  // Visão da tela do motorista: rota, pontos, frota da empresa e ocorrências (atualiza a cada 15 s + WebSocket)
  const overview = useQuery({
    queryKey: ['operational', 'overview', session.id],
    queryFn: () => api<{ data: DriverOverview }>(`/operational/sessions/${session.id}/overview`),
    refetchInterval: 15_000,
  })
  useOccurrenceStream([['operational', 'overview']])
  const data = overview.data?.data

  // Parado = velocidade do GPS conhecida e abaixo do limite
  const stopped = gps.speedKmh != null && gps.speedKmh <= MAX_REPORT_SPEED_KMH

  const end = useMutation({
    mutationFn: async () => {
      await gps.flush()
      return api(`/operational/sessions/${session.id}/end`, { method: 'POST' })
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: ['operational'] }),
  })

  const stalled = useMemo(() => gps.lastFixAt && now.getTime() - gps.lastFixAt.getTime() > 30_000, [gps.lastFixAt, now])
  const waitingTotal = data?.stops.reduce((sum, s) => sum + s.waiting.min, 0) ?? 0

  return (
    <div className="space-y-3 pt-2">
      <div className={`flex items-center gap-3 rounded-2xl p-3 text-white ${ui.tone}`} role="status" aria-live="polite">
        {gps.status === 'offline_buffering' ? <WifiOff size={24} /> : <Satellite size={24} />}
        <div className="min-w-0 flex-1">
          <p className="font-bold">{ui.label}</p>
          {gps.message && <p className="text-sm opacity-90">{gps.message}</p>}
        </div>
        <span className="rounded-lg bg-brand px-2 py-1 text-lg font-extrabold text-ink">{session.line.code}</span>
        {session.is_demo && <DemoBadge />}
      </div>

      {stalled && gps.status === 'tracking' && (
        <p role="alert" className="flex items-center gap-2 rounded-xl bg-alert p-3 text-sm font-semibold">
          <AlertTriangle size={18} /> Sem nova posição há mais de 30 s. Mantenha esta tela aberta.
        </p>
      )}

      <RouteAlerts occurrences={data?.occurrences ?? []} stopped={stopped} speedKmh={gps.speedKmh} />

      <DriverMessages stopped={stopped} speedKmh={gps.speedKmh} />

      <DriverMap data={data} me={gps.position} />

      <div className="grid grid-cols-3 gap-2 text-center text-sm">
        <div className="rounded-xl bg-white/10 p-2">
          <p className="text-2xl font-extrabold text-blue-400">{waitingTotal}{waitingTotal > 0 && data?.stops.some((s) => s.waiting.label.includes('–')) ? '+' : ''}</p>
          <p className="text-xs text-neutral-400">aguardando na rota</p>
        </div>
        <div className="rounded-xl bg-white/10 p-2">
          <p className="text-2xl font-extrabold">{data?.fleet.length ?? 0}</p>
          <p className="text-xs text-neutral-400">ônibus da empresa</p>
        </div>
        <div className="rounded-xl bg-white/10 p-2">
          <p className={`text-2xl font-extrabold ${data?.occurrences.length ? 'text-alert' : ''}`}>{data?.occurrences.length ?? 0}</p>
          <p className="text-xs text-neutral-400">alertas na rota</p>
        </div>
      </div>

      <WaitingStops stops={data?.stops ?? []} />

      <details className="rounded-2xl bg-white/10 p-4 text-sm">
        <summary className="cursor-pointer font-semibold">Ônibus {session.vehicle.prefix} → {session.line.destination}</summary>
        <dl className="mt-3 grid grid-cols-2 gap-3">
          <div><dt className="text-neutral-400">Turno</dt><dd className="font-semibold">{SHIFT_LABEL[session.shift] ?? session.shift}</dd></div>
          <div><dt className="text-neutral-400">Último GPS</dt><dd className="font-semibold">{gps.lastFixAt ? timeAgo(gps.lastFixAt.toISOString(), now) : '—'}</dd></div>
          <div><dt className="text-neutral-400">Precisão</dt><dd className="font-semibold">{gps.accuracy != null ? `${Math.round(gps.accuracy)} m` : '—'}</dd></div>
          <div><dt className="text-neutral-400">Pendentes</dt><dd className="font-semibold">{gps.pending}</dd></div>
        </dl>
      </details>

      <button
        className="btn min-h-16 w-full bg-delayed text-lg text-white"
        disabled={!stopped || !gps.position}
        onClick={() => setReporting(true)}
      >
        <Megaphone size={22} /> {stopped ? 'Registrar ocorrência' : 'Registrar ocorrência (pare o ônibus)'}
      </button>

      <p className="text-center text-xs text-neutral-400">Não use o celular enquanto dirige. Alertas na rota tocam um aviso sonoro.</p>

      {!confirming ? (
        <button className="btn-danger min-h-16 w-full text-lg" onClick={() => setConfirming(true)}>
          <CircleStop size={22} /> Encerrar operação
        </button>
      ) : (
        <div className="grid grid-cols-2 gap-2">
          <button className="btn min-h-16 bg-white/10" onClick={() => setConfirming(false)}>Continuar</button>
          <button className="btn-danger min-h-16" disabled={end.isPending} onClick={() => end.mutate()}>Confirmar</button>
        </div>
      )}

      {reporting && gps.position && (
        <ReportOccurrenceSheet position={gps.position} speedKmh={gps.speedKmh} onClose={() => setReporting(false)} />
      )}
    </div>
  )
}

/** Alerta de ocorrências na rota: aviso sonoro na primeira vez que cada uma aparece. */
function RouteAlerts({ occurrences, stopped, speedKmh }: { occurrences: Occurrence[]; stopped: boolean; speedKmh: number | null }) {
  const qc = useQueryClient()
  const seen = useRef<Set<string> | null>(null)
  const alertKey = occurrences.filter((o) => o.road_alert).map((o) => o.id).join(',')

  useEffect(() => {
    const ids = alertKey ? alertKey.split(',') : []
    if (seen.current === null) {
      seen.current = new Set(ids) // os que já existiam ao abrir a tela não tocam
      return
    }
    const fresh = ids.filter((id) => !seen.current!.has(id))
    fresh.forEach((id) => seen.current!.add(id))
    if (fresh.length) playAlert()
  }, [alertKey])

  const vote = useMutation({
    mutationFn: ({ id, v }: { id: string; v: 'confirm' | 'dismiss' }) =>
      api(`/operational/occurrences/${id}/vote`, { method: 'POST', body: { vote: v, speed: speedKmh } }),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['operational', 'overview'] }),
  })

  if (!occurrences.length) return null

  return (
    <section aria-label="Alertas na rota" className="space-y-2">
      {occurrences.slice(0, 3).map((o) => {
        const Icon = iconFor(o.category)
        return (
          <div key={o.id} className={`rounded-2xl p-3 ${o.is_official ? 'bg-alert' : 'bg-orange-600'} text-white`}>
            <div className="flex items-center gap-3">
              <Icon size={28} className="shrink-0" />
              <div className="min-w-0 flex-1">
                <p className="text-lg font-bold leading-tight">{o.category_label}{o.distance_m != null && ` · ${formatDistance(o.distance_m)}`}</p>
                <p className="text-xs opacity-90">{o.source_label}{o.confirmations > 0 && ` · ${o.confirmations} confirmação(ões)`}</p>
                {o.description && <p className="mt-1 text-sm">{o.description}</p>}
              </div>
            </div>
            {stopped && !o.is_official && (
              <div className="mt-2 grid grid-cols-2 gap-2">
                <button className="btn min-h-11 bg-white/20 text-sm" disabled={vote.isPending} onClick={() => vote.mutate({ id: o.id, v: 'confirm' })}>Ainda está lá</button>
                <button className="btn min-h-11 bg-white/20 text-sm" disabled={vote.isPending} onClick={() => vote.mutate({ id: o.id, v: 'dismiss' })}>Não está mais</button>
              </div>
            )}
          </div>
        )
      })}
      {vote.error && <p role="alert" className="text-sm text-alert">{(vote.error as ApiError).message}</p>}
    </section>
  )
}

/** Próximos pontos com gente esperando (contagem anônima). */
function WaitingStops({ stops }: { stops: StopInfo[] }) {
  const withPeople = stops.filter((s) => s.waiting.min > 0)
  if (!stops.length) return null
  return (
    <section className="rounded-2xl bg-white/10 p-3">
      <h2 className="mb-2 flex items-center gap-2 text-sm font-semibold"><Users size={16} /> Passageiros aguardando nos pontos</h2>
      {withPeople.length === 0 ? (
        <p className="text-sm text-neutral-400">Nenhum passageiro avisou que está esperando na sua rota.</p>
      ) : (
        <ul className="space-y-1">
          {withPeople.map((s) => (
            <li key={s.id} className="flex items-center justify-between text-sm">
              <span className="truncate">{s.sequence}. {s.name}</span>
              <span className="rounded-full bg-blue-600 px-2.5 py-0.5 font-bold">{s.waiting.label}</span>
            </li>
          ))}
        </ul>
      )}
      <p className="mt-2 text-[11px] text-neutral-500">Contagem de quem usa o botão "Estou no ponto" no app. Não representa todos os passageiros.</p>
    </section>
  )
}

import { useEffect, useMemo, useRef, useState } from 'react'
import { Link } from 'react-router'
import { useMutation, useQuery, useQueryClient, type UseMutationResult } from '@tanstack/react-query'
import { Check, ChevronRight, CircleAlert, Loader2, MapPin, Navigation, Power, X } from 'lucide-react'
import { api } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { CAT_ICON, STATUS_LABEL, brl, decodePolyline, km, mins, moneyInput, parseMoney, useCatalog, useDriver, useUser } from '@/lib'
import { RideMap, type MapMarker } from '@/components/RideMap'
import { Avatar, ErrorNote, LoginHint, StatusPill } from '@/components/Bits'
import { RateBox, RideChat, useCountdown } from '@/components/RideBits'
import { KmPriceSlider } from '@/components/KmPriceSlider'
import { useRideEvents } from '@/services/rideEvents'
import type { Driver, Ride } from '@/types'

const CHECK_LABEL: Record<string, [string, string]> = {
  profile: ['Dados pessoais', '/painel/cadastro'], vehicle: ['Veículo', '/painel/cadastro'], cnh: ['CNH com EAR', '/painel/documentos'], crlv: ['CRLV de cada veículo', '/painel/documentos'],
  criminal: ['Antecedentes criminais', '/painel/documentos'], selfie: ['Selfie com a CNH', '/painel/documentos'], tariff: ['Tabela de preços', '/painel/precos'], payment: ['Formas de pagamento', '/painel/pagamentos'],
}

/** Painel "Dirigir agora": ficar disponível, receber e conduzir corridas. Localização só com esta tela aberta. */
export function DriverConsole() {
  const token = useAuthStore((s) => s.token)
  const dq = useDriver()
  const d = dq.data?.data
  useEffect(() => { document.title = 'Dirigir | Motorista da Quebrada' }, [])
  if (!token) return <div className="px-4 py-10"><LoginHint text="Entre com sua conta Google para dirigir." /></div>
  if (dq.isLoading) return <p className="py-16 text-center text-neutral-500">Carregando…</p>
  if (!d) return (
    <div className="mx-auto max-w-md px-4 py-12 text-center">
      <h1 className="text-3xl font-black">Seja motorista da quebrada</h1>
      <p className="mt-2 text-neutral-600">Você define seu preço, escolhe quando trabalhar e recebe direto do passageiro.</p>
      <Link to="/painel/cadastro" className="btn-primary mt-6 w-full">Começar meu cadastro</Link>
    </div>
  )
  if (d.status !== 'approved') return <Onboarding d={d} />
  return <Console d={d} />
}

function Onboarding({ d }: { d: Driver }) {
  const qc = useQueryClient()
  const submit = useMutation({ mutationFn: () => api('/motorista/painel/enviar', { method: 'POST' }), onSuccess: () => void qc.invalidateQueries({ queryKey: ['mdq-driver'] }) })
  const done = Object.values(d.checklist).filter(Boolean).length
  const all = Object.keys(d.checklist).length
  return (
    <div className="mx-auto max-w-xl px-4 py-8">
      <h1 className="text-3xl font-black">Olá, {d.display_name.split(' ')[0]}</h1>
      <p className="mt-1 flex items-center gap-2">Cadastro: <StatusPill status={d.status} /></p>
      {d.review_note && <p className="mt-3 rounded-2xl bg-red-50 p-3 text-sm text-red-800">Recado da equipe: {d.review_note}</p>}
      {d.status === 'pending' && <p className="mt-3 rounded-2xl bg-amber-50 p-3 text-sm">A equipe está conferindo seus documentos. Você recebe um aviso aqui quando for aprovado.</p>}
      <div className="mt-5 rounded-3xl bg-white p-5 shadow-[var(--shadow-fluent)]">
        <div className="mb-3 flex items-center justify-between"><p className="font-bold">O que falta</p><span className="text-sm text-neutral-500">{done}/{all}</span></div>
        <div className="mb-4 h-2 overflow-hidden rounded-full bg-mist"><div className="h-full bg-ok" style={{ width: `${(done / all) * 100}%` }} /></div>
        <ul className="space-y-1">
          {Object.entries(d.checklist).map(([k, ok]) => (
            <li key={k}><Link to={CHECK_LABEL[k][1]} className="flex items-center gap-3 rounded-xl px-2 py-2 hover:bg-mist">
              <span className={`grid size-6 place-items-center rounded-full ${ok ? 'bg-ok text-white' : 'border-2 border-black/20'}`}>{ok && <Check size={14} />}</span>
              <span className="flex-1">{CHECK_LABEL[k][0]}</span><ChevronRight size={16} className="text-neutral-400" />
            </Link></li>
          ))}
        </ul>
        {['draft', 'rejected'].includes(d.status) && <>
          <ErrorNote error={submit.error} />
          <button disabled={done < all || submit.isPending} onClick={() => submit.mutate()} className="btn-dark mt-4 w-full">Enviar para a equipe conferir</button>
        </>}
      </div>
    </div>
  )
}

function Console({ d }: { d: Driver }) {
  const qc = useQueryClient()
  const c = useCatalog()
  const user = useUser()
  const [pos, setPos] = useState<{ lat: number; lng: number; heading: number | null; accuracy: number } | null>(null)
  const [gpsErr, setGpsErr] = useState<string | null>(null)
  const [vehicleId, setVehicleId] = useState<number | null>(d.online_vehicle_id ?? d.vehicles.find((v) => v.status === 'approved')?.id ?? null)
  const [ride, setRide] = useState<Ride | null>(null)
  const [finished, setFinished] = useState<Ride | null>(null)
  const posRef = useRef(pos)
  posRef.current = pos

  // GPS enquanto a tela está aberta (sem rastreio em segundo plano)
  useEffect(() => {
    if (!('geolocation' in navigator)) { setGpsErr('Seu aparelho não tem GPS disponível.'); return }
    const id = navigator.geolocation.watchPosition(
      (p) => { setGpsErr(null); setPos({ lat: p.coords.latitude, lng: p.coords.longitude, heading: p.coords.heading != null && !Number.isNaN(p.coords.heading) ? Math.round(p.coords.heading) % 360 : null, accuracy: Math.round(p.coords.accuracy) }) },
      (e) => setGpsErr(e.code === 1 ? 'Permita o acesso à localização para ficar disponível.' : 'Sem sinal de GPS.'),
      { enableHighAccuracy: true, maximumAge: 3_000, timeout: 20_000 },
    )
    return () => navigator.geolocation.clearWatch(id)
  }, [])

  // Tela acesa enquanto disponível
  useEffect(() => {
    if (!d.is_online || !('wakeLock' in navigator)) return
    let lock: { release: () => Promise<void> } | null = null
    void (navigator as unknown as { wakeLock: { request: (t: 'screen') => Promise<{ release: () => Promise<void> }> } }).wakeLock.request('screen').then((l) => { lock = l }).catch(() => {})
    return () => { void lock?.release().catch(() => {}) }
  }, [d.is_online])

  // Envia a posição e recebe a corrida atual
  const ping = async () => {
    const p = posRef.current
    if (!p) return
    try {
      const r = await api<{ data: { ride: Ride | null } }>('/motorista/painel/posicao', { method: 'POST', body: { lat: p.lat, lng: p.lng, heading: p.heading, accuracy: p.accuracy } })
      setRide((old) => {
        const nr = r.data.ride
        if (old && !nr && ['in_progress'].includes(old.status)) void qc.invalidateQueries({ queryKey: ['mdq-driver'] })
        return nr ? { ...nr, messages: old?.id === nr.id ? old.messages : nr.messages } : null
      })
    } catch { /* sem rede: tenta de novo no próximo ciclo */ }
  }
  useEffect(() => {
    if (!d.is_online) return
    void ping()
    const t = setInterval(() => void ping(), (c?.ping_seconds ?? 10) * 1000)
    return () => clearInterval(t)
  }, [d.is_online, c?.ping_seconds]) // eslint-disable-line react-hooks/exhaustive-deps

  // Detalhe (mensagens) da corrida aceita
  const detail = useQuery({ queryKey: ['mdq-drv-ride', ride?.id], queryFn: () => api<{ data: Ride }>(`/motorista/painel/corridas/${ride!.id}`), enabled: !!ride && ride.status !== 'requested', refetchInterval: 8_000 })
  useEffect(() => { if (detail.data?.data) setRide((r) => (r && r.id === detail.data!.data.id ? { ...detail.data!.data } : r)) }, [detail.data])

  useRideEvents(user?.id, (name, e) => {
    const r = e.ride as Ride | undefined
    if (name === 'ride.requested' && r) { setRide(r); try { navigator.vibrate?.([400, 150, 400, 150, 400]) } catch { /* */ } }
    if (r && ['ride.cancelled', 'ride.expired'].includes(name)) { setRide(null); setFinished(r) }
    if (name === 'ride.message') void detail.refetch()
  })

  const online = useMutation({
    mutationFn: (on: boolean) => on
      ? api('/motorista/painel/online', { method: 'POST', body: { vehicle_id: vehicleId, lat: pos!.lat, lng: pos!.lng } })
      : api('/motorista/painel/offline', { method: 'POST' }),
    onSuccess: () => void qc.invalidateQueries({ queryKey: ['mdq-driver'] }),
  })
  const act = useMutation({
    mutationFn: ({ action, body }: { action: string; body?: Record<string, unknown> }) => api<{ data: Ride | null }>(`/motorista/painel/corridas/${ride!.id}/${action}`, { method: 'POST', body: body ?? {} }),
    onSuccess: (r, v) => {
      if (v.action === 'recusar' || v.action === 'cancelar') { setRide(null); if (r.data) setFinished(r.data) }
      else if (v.action === 'concluir' && r.data) { setRide(null); setFinished(r.data) }
      else if (r.data) setRide((old) => ({ ...r.data!, messages: old?.messages }))
      void qc.invalidateQueries({ queryKey: ['mdq-driver'] })
    },
  })

  const markers = useMemo(() => {
    const m: MapMarker[] = []
    const v = d.vehicles.find((x) => x.id === vehicleId)
    if (pos) m.push({ id: 'me', lat: pos.lat, lng: pos.lng, kind: d.is_online ? ((v?.kind as MapMarker['kind']) ?? 'car') : 'me', heading: pos.heading })
    if (ride) { m.push({ id: 'o', lat: ride.origin.lat, lng: ride.origin.lng, kind: 'origin' }); m.push({ id: 'd', lat: ride.dest.lat, lng: ride.dest.lng, kind: 'dest' }) }
    return m
  }, [pos, ride, d.is_online, d.vehicles, vehicleId])
  const route = useMemo(() => (ride?.polyline ? decodePolyline(ride.polyline) : null), [ride?.polyline])
  const fit = ride && pos ? (ride.status === 'in_progress' ? [pos, ride.dest] : [pos, ride.origin]) : null

  const approvedVehicles = d.vehicles.filter((v) => v.status === 'approved')
  return (
    <div className="relative h-[calc(100dvh-56px)] overflow-hidden">
      <RideMap center={!ride ? pos : null} markers={markers} route={route} fitTo={fit} zoom={15} label="Mapa do motorista" />
      <div className="absolute inset-x-0 bottom-0 z-20 max-h-[80%] overflow-y-auto rounded-t-3xl bg-white p-4 shadow-2xl safe-bottom">
        <div className="mx-auto max-w-xl space-y-3">
          {gpsErr && <p className="flex items-center gap-2 rounded-xl bg-amber-50 p-2 text-sm"><CircleAlert size={16} /> {gpsErr}</p>}
          {ride ? <ActiveRide ride={ride} act={act} pos={pos} onRefresh={() => void detail.refetch()} reasons={c?.cancel_reasons.driver ?? []} timeout={c?.request_timeout_seconds ?? 40} />
            : finished ? <Finished ride={finished} onClose={() => setFinished(null)} tags={c?.rating_tags.passenger ?? []} />
            : <>
              <div className="flex items-center justify-between gap-3">
                <div><p className="text-xl font-black">{d.is_online ? 'Você está disponível' : 'Você está indisponível'}</p>
                  <p className="text-sm text-neutral-600">{d.is_online ? 'Passageiros perto de você veem seu carro no radar e o seu preço.' : 'Fique disponível para aparecer no radar dos passageiros.'}</p></div>
                <button onClick={() => online.mutate(!d.is_online)} disabled={online.isPending || (!d.is_online && (!pos || !vehicleId))} aria-pressed={d.is_online}
                  className={`grid size-16 shrink-0 place-items-center rounded-full text-white shadow-lg disabled:opacity-50 ${d.is_online ? 'bg-alert' : 'bg-ok'}`} aria-label={d.is_online ? 'Ficar indisponível' : 'Ficar disponível'}>
                  {online.isPending ? <Loader2 className="animate-spin" /> : <Power size={28} />}
                </button>
              </div>
              {!d.is_online && (
                <label className="block"><span className="label">Veículo de hoje</span>
                  <select value={vehicleId ?? ''} onChange={(e) => setVehicleId(Number(e.target.value) || null)} className="field">
                    {!approvedVehicles.length && <option value="">Nenhum veículo aprovado</option>}
                    {approvedVehicles.map((v) => <option key={v.id} value={v.id}>{v.make} {v.model} · {v.plate} · {v.categories.map((k) => c?.categories.find((x) => x.key === k)?.name ?? k).join(', ')}</option>)}
                  </select>
                </label>
              )}
              {d.is_online && (() => { const v = d.vehicles.find((x) => x.id === d.online_vehicle_id); return v && <div className="flex flex-wrap gap-1.5">{v.categories.map((k) => { const I = CAT_ICON[k]; return <span key={k} className="chip gap-1"><I size={14} /> {c?.categories.find((x) => x.key === k)?.name}</span> })}</div> })()}
              <ErrorNote error={online.error} />
              <KmPriceSlider d={d} vehicleId={d.is_online ? d.online_vehicle_id : vehicleId} />
              <div className="grid grid-cols-3 gap-2 text-center text-sm">
                <Link to="/painel/ganhos" className="rounded-2xl bg-mist p-3"><b className="block text-lg">{d.rides_done}</b>corridas</Link>
                <Link to="/painel/corridas" className="rounded-2xl bg-mist p-3"><b className="block text-lg">{d.rating ? d.rating.toFixed(1).replace('.', ',') : '—'}</b>nota</Link>
                <Link to="/painel/promocoes" className="rounded-2xl bg-mist p-3"><b className="block text-lg">%</b>promoções</Link>
              </div>
              <p className="text-xs text-neutral-500">Sua localização só é enviada com esta tela aberta e é apagada quando você fica indisponível.</p>
            </>}
        </div>
      </div>
    </div>
  )
}

type Act = UseMutationResult<{ data: Ride | null }, Error, { action: string; body?: Record<string, unknown> }>

function ActiveRide({ ride, act, pos, onRefresh, reasons, timeout }: { ride: Ride; act: Act; pos: { lat: number; lng: number } | null; onRefresh: () => void; reasons: string[]; timeout: number }) {
  const left = useCountdown(ride.status === 'requested' ? ride.expires_at : null)
  const [pin, setPin] = useState('')
  const [final, setFinal] = useState('')
  const [cancelOpen, setCancelOpen] = useState(false)
  const target = ride.status === 'in_progress' ? ride.dest : ride.origin
  const nav = `https://www.google.com/maps/dir/?api=1&destination=${target.lat},${target.lng}&travelmode=driving`
  const waze = `https://waze.com/ul?ll=${target.lat},${target.lng}&navigate=yes`
  const distToPickup = pos ? Math.round(Math.hypot((pos.lat - ride.origin.lat) * 111_000, (pos.lng - ride.origin.lng) * 111_000 * Math.cos((pos.lat * Math.PI) / 180))) : null
  const due = ride.final_cents ?? 0

  if (ride.status === 'requested') return (
    <div className="space-y-3">
      <div className="flex items-center justify-between"><p className="text-xl font-black">Nova corrida · {ride.category_label}</p><span className="grid size-14 place-items-center rounded-full bg-brand text-xl font-black tabular-nums">{left}</span></div>
      <div className="h-1.5 overflow-hidden rounded-full bg-mist"><div className="h-full bg-ink transition-[width] duration-500" style={{ width: `${(left / timeout) * 100}%` }} /></div>
      <div className="rounded-2xl bg-mist p-3 text-sm">
        <p className="flex items-start gap-2"><MapPin size={16} className="mt-0.5 text-ok" />{ride.origin.address}{distToPickup != null && <span className="ml-auto shrink-0 text-neutral-500">{km(distToPickup)} de você</span>}</p>
        <p className="mt-1 flex items-start gap-2"><MapPin size={16} className="mt-0.5" />{ride.dest.address}</p>
        <p className="mt-2 text-neutral-600">{km(ride.distance_m)} · {mins(ride.duration_s)} · {ride.payment_label}</p>
        {ride.delivery?.what && <p className="mt-1"><b>Levar:</b> {ride.delivery.what}{ride.helpers ? ` · ${ride.helpers} ajudante(s)` : ''}</p>}
        {ride.notes && <p className="mt-1"><b>Recado:</b> {ride.notes}</p>}
      </div>
      <p className="text-center text-3xl font-black">{brl(due)}</p>
      {!!ride.discount_cents && <p className="text-center text-xs text-neutral-500">Já com {brl(ride.discount_cents)} de desconto da promoção que você aderiu.</p>}
      <ErrorNote error={act.error} />
      <div className="flex gap-2">
        <button onClick={() => act.mutate({ action: 'recusar' })} disabled={act.isPending} className="btn-ghost flex-1 border border-black/10"><X size={18} /> Recusar</button>
        <button onClick={() => act.mutate({ action: 'aceitar' })} disabled={act.isPending || left === 0} className="btn-primary flex-[2] text-lg"><Check size={20} /> Aceitar</button>
      </div>
    </div>
  )

  return (
    <div className="space-y-3">
      <div className="flex items-center justify-between"><p className="text-xl font-black">{STATUS_LABEL[ride.status]}</p><span className="text-sm text-neutral-500">{ride.code}</span></div>
      {ride.passenger && <div className="flex items-center gap-3 rounded-2xl bg-mist p-3"><Avatar url={ride.passenger.avatar} name={ride.passenger.name} size={44} /><div className="flex-1"><p className="font-bold">{ride.passenger.name}</p><p className="text-xs text-neutral-600">{ride.payment_label} · {brl(due)}</p></div></div>}
      <p className="flex items-start gap-2 text-sm"><MapPin size={16} className={`mt-0.5 ${ride.status === 'in_progress' ? '' : 'text-ok'}`} /><span><b>{ride.status === 'in_progress' ? 'Destino' : 'Embarque'}:</b> {target.address}</span></p>
      {ride.delivery?.what && <p className="text-sm"><b>Levar:</b> {ride.delivery.what}{ride.delivery.receiver_name && ` · recebe: ${ride.delivery.receiver_name}`}{ride.delivery.receiver_phone && ` (${ride.delivery.receiver_phone})`}</p>}
      {ride.notes && <p className="text-sm"><b>Recado:</b> {ride.notes}</p>}
      <div className="flex gap-2"><a href={nav} target="_blank" rel="noopener noreferrer" className="btn-ghost flex-1 border border-black/10"><Navigation size={17} /> Google Maps</a><a href={waze} target="_blank" rel="noopener noreferrer" className="btn-ghost flex-1 border border-black/10">Waze</a></div>
      <ErrorNote error={act.error} />
      {ride.status === 'accepted' && <button onClick={() => act.mutate({ action: 'cheguei' })} disabled={act.isPending} className="btn-dark w-full">Cheguei no embarque</button>}
      {['accepted', 'arrived'].includes(ride.status) && (
        <form onSubmit={(e) => { e.preventDefault(); act.mutate({ action: 'iniciar', body: { pin } }) }} className="flex gap-2">
          <input value={pin} onChange={(e) => setPin(e.target.value.replace(/\D/g, '').slice(0, 4))} inputMode="numeric" placeholder="Código do passageiro" aria-label="Código de 4 números do passageiro" className="field text-center font-mono text-xl tracking-[0.3em]" />
          <button disabled={pin.length !== 4 || act.isPending} className="btn-primary shrink-0">Iniciar</button>
        </form>
      )}
      {ride.status === 'in_progress' && (
        <div className="space-y-2">
          <label className="block"><span className="label">Valor recebido (pode ser menor que {brl(due)} se deu desconto)</span>
            <input value={final} onChange={(e) => setFinal(e.target.value)} inputMode="decimal" placeholder={moneyInput(due)} className="field" /></label>
          <button onClick={() => act.mutate({ action: 'concluir', body: final ? { final_cents: parseMoney(final) } : {} })} disabled={act.isPending} className="btn-primary w-full text-lg">Concluir corrida</button>
        </div>
      )}
      <RideChat ride={ride} me="driver" url={`/motorista/painel/corridas/${ride.id}/mensagens`} onSent={onRefresh} />
      {ride.status !== 'in_progress' && (!cancelOpen ? <button onClick={() => setCancelOpen(true)} className="text-sm text-neutral-500 underline">Cancelar corrida</button> : (
        <div className="rounded-2xl border border-black/10 p-3"><p className="font-bold">Motivo do cancelamento</p>
          <div className="mt-2 flex flex-wrap gap-1.5">{reasons.map((r) => <button key={r} disabled={act.isPending} onClick={() => act.mutate({ action: 'cancelar', body: { reason: r } })} className="chip text-xs">{r}</button>)}</div>
          <p className="mt-2 text-xs text-neutral-500">Cancelar depois de aceitar conta no seu histórico.</p></div>
      ))}
    </div>
  )
}

function Finished({ ride, onClose, tags }: { ride: Ride; onClose: () => void; tags: string[] }) {
  const [rated, setRated] = useState(false)
  return (
    <div className="space-y-3">
      <p className="text-xl font-black">{STATUS_LABEL[ride.status]}</p>
      {ride.status === 'completed' && <div className="rounded-2xl bg-[#e6f4ea] p-4 text-center"><p className="text-sm">Receba do passageiro ({ride.payment_label})</p><p className="text-3xl font-black">{brl(ride.final_cents ?? 0)}</p></div>}
      {ride.status === 'cancelled' && <p className="text-sm text-neutral-600">Cancelada{ride.cancelled_by === 'passenger' ? ' pelo passageiro' : ''}{ride.cancel_reason ? `: ${ride.cancel_reason}` : ''}.</p>}
      {ride.status === 'expired' && <p className="text-sm text-neutral-600">O tempo para aceitar acabou.</p>}
      {ride.status === 'completed' && !rated && <RateBox url={`/motorista/painel/corridas/${ride.id}/avaliar`} tags={tags} who={`o passageiro ${ride.passenger?.name ?? ''}`} onDone={() => setRated(true)} />}
      <button onClick={onClose} className="btn-dark w-full">Voltar a ficar disponível</button>
    </div>
  )
}

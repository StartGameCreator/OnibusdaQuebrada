import { useMemo, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Loader2, Phone, Share2, ShieldCheck, X } from 'lucide-react'
import { api } from '@/services/api'
import { STATUS_LABEL, brl, decodePolyline, useCatalog, useUser } from '@/lib'
import { RideMap, type MapMarker, type MarkerKind } from './RideMap'
import { Avatar, Stars } from './Bits'
import { CopyText, RideChat, useCountdown } from './RideBits'
import { useRideEvents } from '@/services/rideEvents'
import type { Ride } from '@/types'

/** Acompanhamento da corrida pelo passageiro. */
export function RideTracker({ ride: initial, live }: { ride: Ride; live: boolean }) {
  const qc = useQueryClient()
  const c = useCatalog()
  const user = useUser()
  const detail = useQuery({ queryKey: ['mdq-ride', initial.id], queryFn: () => api<{ data: Ride }>(`/motorista/corridas/${initial.id}`), refetchInterval: live ? 15_000 : 4_000, initialData: { data: initial } })
  const [pos, setPos] = useState<{ lat: number; lng: number; heading: number | null } | null>(null)
  useRideEvents(user?.id, (name, e) => {
    if (name === 'ride.driver_location' && e.ride_id === initial.id) setPos({ lat: Number(e.lat), lng: Number(e.lng), heading: (e.heading as number | null) ?? null })
    if (name === 'ride.message' || name.startsWith('ride.')) void qc.invalidateQueries({ queryKey: ['mdq-ride', initial.id] })
  })
  const ride = detail.data.data
  const left = useCountdown(ride.status === 'requested' ? ride.expires_at : null)
  const [cancelOpen, setCancelOpen] = useState(false)
  const cancel = useMutation({ mutationFn: (reason: string) => api(`/motorista/corridas/${ride.id}/cancelar`, { method: 'POST', body: { reason } }), onSuccess: () => { void qc.invalidateQueries({ queryKey: ['mdq-current'] }) } })

  const drv = pos ?? ride.driver_live
  const markers = useMemo(() => {
    const m: MapMarker[] = [{ id: 'o', lat: ride.origin.lat, lng: ride.origin.lng, kind: 'origin' }, { id: 'd', lat: ride.dest.lat, lng: ride.dest.lng, kind: 'dest' }]
    if (drv) m.push({ id: 'drv', lat: drv.lat, lng: drv.lng, kind: (ride.vehicle?.kind as MarkerKind) ?? 'car', heading: drv.heading })
    return m
  }, [ride, drv])
  const route = useMemo(() => (ride.polyline ? decodePolyline(ride.polyline) : [[ride.origin.lng, ride.origin.lat], [ride.dest.lng, ride.dest.lat]] as [number, number][]), [ride.polyline, ride.origin, ride.dest])
  const fit = ride.status === 'in_progress' ? [ride.origin, ride.dest] : drv ? [ride.origin, drv] : [ride.origin, ride.dest]
  const shareUrl = ride.share_token ? `${window.location.origin}/viagem/${ride.share_token}` : null

  return (
    <div className="relative h-[calc(100dvh-56px)] overflow-hidden">
      <RideMap markers={markers} route={route} fitTo={fit} label="Mapa da sua corrida" />
      <div className="absolute inset-x-0 bottom-0 z-20 max-h-[75%] overflow-y-auto rounded-t-3xl bg-white p-4 shadow-2xl safe-bottom">
        <div className="mx-auto max-w-xl space-y-3">
          <div className="flex items-center justify-between gap-2">
            <div><p className="text-xs font-bold uppercase tracking-widest text-neutral-500">{ride.category_label} · {ride.code}</p><p className="text-xl font-black" aria-live="polite">{STATUS_LABEL[ride.status]}</p></div>
            {ride.status === 'requested' && <span className="grid size-14 place-items-center rounded-full bg-brand text-xl font-black tabular-nums" aria-label={`${left} segundos`}>{left}</span>}
          </div>
          {ride.status === 'requested' && <p className="flex items-center gap-2 text-sm text-neutral-600"><Loader2 size={16} className="animate-spin" /> Se {ride.driver?.name} não aceitar a tempo, você escolhe outro motorista.</p>}

          {ride.driver && (
            <div className="flex items-center gap-3 rounded-2xl bg-mist p-3">
              <Avatar url={ride.driver.avatar} name={ride.driver.name} size={52} />
              <div className="min-w-0 flex-1"><p className="font-bold">{ride.driver.name} <Stars value={ride.driver.rating} small /></p>
                <p className="truncate text-sm text-neutral-600">{ride.vehicle?.make} {ride.vehicle?.model} · {ride.vehicle?.color}</p></div>
              {ride.vehicle?.plate && <span className="rounded-lg border-2 border-ink bg-white px-2 py-1 font-mono text-lg font-black tracking-wider">{ride.vehicle.plate}</span>}
            </div>
          )}

          {['accepted', 'arrived'].includes(ride.status) && ride.pin && (
            <div className="flex items-center gap-3 rounded-2xl bg-ink p-3 text-paper">
              <ShieldCheck className="shrink-0 text-brand" />
              <p className="flex-1 text-sm">Confira a placa. Diga este código ao motorista para começar a viagem:</p>
              <span className="font-mono text-3xl font-black tracking-[0.3em] text-brand">{ride.pin}</span>
            </div>
          )}

          <div className="flex items-center justify-between rounded-2xl border border-black/10 p-3 text-sm">
            <span>{ride.payment_label}</span>
            <span className="text-right">{!!ride.discount_cents && <span className="mr-2 text-xs text-neutral-500 line-through">{brl(ride.price_cents ?? 0)}</span>}<b className="text-lg">{brl(ride.final_cents ?? 0)}</b></span>
          </div>
          {ride.pix && (
            <div className="rounded-2xl bg-[#e6f4ea] p-3 text-sm">
              <p className="font-bold">Pix do motorista</p>
              <p className="break-all font-mono">{ride.pix.pix_key}</p>{ride.pix.pix_name && <p className="text-xs">Em nome de {ride.pix.pix_name}</p>}
              <div className="mt-2"><CopyText text={ride.pix.pix_key} label="Copiar chave Pix" /></div>
              <p className="mt-1 text-xs text-neutral-600">Confira o nome antes de confirmar o Pix no app do seu banco.</p>
            </div>
          )}
          {ride.promo && <p className="rounded-xl bg-brand/30 p-2 text-sm">Promoção aplicada: <b>{ride.promo.title}</b> ({ride.promo.merchant_name})</p>}

          {['accepted', 'arrived', 'in_progress'].includes(ride.status) && <RideChat ride={ride} me="passenger" url={`/motorista/corridas/${ride.id}/mensagens`} onSent={() => void detail.refetch()} />}

          <div className="flex flex-wrap gap-2">
            {shareUrl && <button onClick={() => { if (typeof navigator.share === 'function') void navigator.share({ title: 'Acompanhe minha corrida', url: shareUrl }).catch(() => {}); else void navigator.clipboard?.writeText(shareUrl) }} className="chip gap-1.5"><Share2 size={15} /> Compartilhar viagem</button>}
            <a href="tel:190" className="chip gap-1.5 text-alert"><Phone size={15} /> Emergência 190</a>
            {ride.status !== 'in_progress' && <button onClick={() => setCancelOpen(true)} className="chip ml-auto gap-1.5"><X size={15} /> Cancelar</button>}
          </div>
          {cancelOpen && (
            <div className="rounded-2xl border border-black/10 p-3">
              <p className="font-bold">Por que cancelar?</p>
              <div className="mt-2 flex flex-wrap gap-1.5">{(c?.cancel_reasons.passenger ?? ['Outro motivo']).map((r) => <button key={r} disabled={cancel.isPending} onClick={() => cancel.mutate(r)} className="chip text-xs">{r}</button>)}</div>
              {cancel.error && <p className="mt-1 text-sm text-alert">{(cancel.error as Error).message}</p>}
            </div>
          )}
        </div>
      </div>
    </div>
  )
}

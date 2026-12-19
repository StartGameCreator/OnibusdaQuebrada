import { useEffect, useRef, useState } from 'react'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { Briefcase, CheckCircle2, Loader2, MapPin, Navigation, Power, X } from 'lucide-react'
import { api } from '@/services/api'
import { readGps } from './IbgeLocation'
import { useMe } from '@/lib'

const km = (a: [number, number], b: [number, number]) => {
  const r = 6371, dLat = ((b[0] - a[0]) * Math.PI) / 180, dLng = ((b[1] - a[1]) * Math.PI) / 180
  const x = Math.sin(dLat / 2) ** 2 + Math.cos((a[0] * Math.PI) / 180) * Math.cos((b[0] * Math.PI) / 180) * Math.sin(dLng / 2) ** 2
  return 2 * r * Math.asin(Math.min(1, Math.sqrt(x)))
}

/**
 * Botão "Estou disponível". Ficar disponível exige a localização do aparelho: o aviso explica isso e
 * não há opção de desligar a localização continuando disponível. Para parar, só "Ficar indisponível".
 */
export function AvailableButton({ big = false }: { big?: boolean }) {
  const me = useMe().data?.data
  const qc = useQueryClient()
  const [ask, setAsk] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const start = useMutation({
    mutationFn: async () => { const g = await readGps(); return api('/profissionais/me/available', { method: 'POST', body: { lat: Number(g.lat.toFixed(5)), lng: Number(g.lng.toFixed(5)), accuracy: g.accuracy } }) },
    onSuccess: () => { setAsk(false); setError(null); void qc.invalidateQueries({ queryKey: ['pros-me'] }) },
    onError: (e: Error) => setError(`${e.message} Sem a localização não é possível ficar disponível.`),
  })
  if (!me?.profile || me.profile.status !== 'active') return null
  if (me.availability?.available) return null
  return (
    <>
      <button onClick={() => { setError(null); setAsk(true) }} className={big ? 'btn-primary w-full text-base' : 'inline-flex min-h-10 items-center gap-1.5 rounded-xl border-2 border-ink bg-white px-3 text-sm font-bold'}>
        <Power size={big ? 20 : 16} /> Estou disponível
      </button>
      {ask && (
        <div role="alertdialog" aria-modal="true" aria-labelledby="av-title" aria-describedby="av-desc" className="fixed inset-0 z-[80] grid place-items-center bg-black/60 p-4">
          <div className="w-full max-w-md rounded-3xl bg-white p-6">
            <span className="grid size-14 place-items-center rounded-2xl bg-brand"><MapPin size={28} /></span>
            <h2 id="av-title" className="mt-4 text-2xl font-black">Sua localização será usada</h2>
            <div id="av-desc" className="mt-2 space-y-2 text-[15px] text-neutral-700">
              <p>Para ficar <b>disponível</b>, o Profissionais da Quebrada usa a localização deste aparelho <b>o tempo todo enquanto você estiver disponível</b>. Assim os clientes mais perto encontram você e os pedidos chegam por distância real.</p>
              <p>Não dá para ficar disponível com a localização desligada. Para parar de compartilhar, toque em <b>"Ficar indisponível"</b>.</p>
              <p className="text-sm text-neutral-500">Os clientes veem só que você está disponível e a distância aproximada, nunca o ponto exato. Mantenha o site aberto: se fechar ou ficar sem sinal por alguns minutos, você fica indisponível sozinho.</p>
            </div>
            {error && <p role="alert" className="mt-3 rounded-xl bg-red-50 p-3 text-sm text-red-800">{error}</p>}
            <div className="mt-5 flex gap-2">
              <button onClick={() => setAsk(false)} className="btn-ghost flex-1 border border-black/10">Agora não</button>
              <button onClick={() => start.mutate()} disabled={start.isPending} className="btn-dark flex-1">{start.isPending ? <Loader2 size={18} className="animate-spin" /> : <Navigation size={18} />} Entendi, ficar disponível</button>
            </div>
          </div>
        </div>
      )}
    </>
  )
}

/**
 * Enquanto disponível: acompanha a posição (watchPosition), manda ao servidor a cada X s ou ao andar 150 m,
 * mostra a faixa fixa "Localização em uso" e desliga a disponibilidade se a permissão for retirada.
 */
export function AvailabilityBar() {
  const me = useMe().data?.data
  const qc = useQueryClient()
  const av = me?.availability
  const on = !!(me?.profile && av?.available)
  const last = useRef<{ at: number; p: [number, number] } | null>(null)
  const [notice, setNotice] = useState<string | null>(null)
  const [, tick] = useState(0)
  const busy = useMutation({ mutationFn: (on: boolean) => api('/profissionais/me/busy', { method: 'POST', body: { on } }), onSettled: () => void qc.invalidateQueries({ queryKey: ['pros-me'] }) })
  const stop = useMutation({ mutationFn: (reason: 'manual' | 'gps_denied') => api('/profissionais/me/unavailable', { method: 'POST', body: { reason } }), onSettled: () => void qc.invalidateQueries({ queryKey: ['pros-me'] }) })

  useEffect(() => {
    if (!on || !('geolocation' in navigator)) return
    const every = (av?.ping_seconds ?? 60) * 1000
    const send = (lat: number, lng: number, accuracy: number) => {
      last.current = { at: Date.now(), p: [lat, lng] }
      api('/profissionais/me/available/ping', { method: 'POST', body: { lat: Number(lat.toFixed(5)), lng: Number(lng.toFixed(5)), accuracy: Math.round(accuracy) } })
        .catch((e: Error & { status?: number }) => { if (e.status === 409 || /indispon/i.test(e.message)) { setNotice('Você ficou indisponível (sem posição por alguns minutos ou tempo máximo). Toque em "Estou disponível" para voltar.'); void qc.invalidateQueries({ queryKey: ['pros-me'] }) } })
    }
    const id = navigator.geolocation.watchPosition(
      (pos) => {
        const p: [number, number] = [pos.coords.latitude, pos.coords.longitude]
        const l = last.current
        if (!l || Date.now() - l.at >= every || km(l.p, p) >= 0.15) send(p[0], p[1], pos.coords.accuracy)
      },
      (err) => {
        if (err.code === 1) { stop.mutate('gps_denied'); setNotice('A permissão de localização foi retirada, então você ficou indisponível.') }
      },
      { enableHighAccuracy: true, maximumAge: 30_000, timeout: 60_000 },
    )
    // Mesmo parado, manda a posição de tempos em tempos (o servidor desliga quem some)
    const keep = setInterval(() => {
      navigator.geolocation.getCurrentPosition((pos) => { if (!last.current || Date.now() - last.current.at >= every) send(pos.coords.latitude, pos.coords.longitude, pos.coords.accuracy) }, () => {}, { enableHighAccuracy: true, maximumAge: 30_000, timeout: 30_000 })
      tick((n) => n + 1)
    }, every)
    return () => { navigator.geolocation.clearWatch(id); clearInterval(keep) }
  }, [on, av?.ping_seconds]) // eslint-disable-line react-hooks/exhaustive-deps

  if (!on) return notice ? (
    <div role="alert" className="fixed inset-x-3 bottom-20 z-[45] mx-auto flex max-w-lg items-center gap-2 rounded-2xl bg-ink px-4 py-3 text-sm text-paper shadow-2xl"><MapPin size={16} className="text-brand" /><span className="flex-1">{notice}</span><button onClick={() => setNotice(null)} aria-label="Fechar"><X size={16} /></button></div>
  ) : null
  const since = av?.since ? new Date(av.since) : null
  const mins = since ? Math.max(0, Math.round((Date.now() - since.getTime()) / 60000)) : 0
  const isBusy = !!av?.busy
  const busyMins = av?.busy_since ? Math.max(0, Math.round((Date.now() - new Date(av.busy_since).getTime()) / 60000)) : 0
  return (
    <div role="status" className={`flex flex-wrap items-center gap-x-3 gap-y-1 px-4 py-2 text-sm ${isBusy ? 'bg-[#eab308] text-ink' : 'bg-[#0A7D1B] text-white'}`}>
      <span className="relative flex size-3"><span className={`absolute inline-flex size-full animate-ping rounded-full motion-reduce:animate-none ${isBusy ? 'bg-ink/40' : 'bg-white/70'}`} /><span className={`relative inline-flex size-3 rounded-full ${isBusy ? 'bg-ink' : 'bg-white'}`} /></span>
      <b>{isBusy ? `Em atendimento${busyMins ? ` há ${busyMins < 60 ? `${busyMins} min` : `${Math.floor(busyMins / 60)} h`}` : ''}` : 'Você está disponível'}</b>
      {isBusy && <span>Clientes veem você online, mas ocupado (bolinha amarela).</span>}
      <span className="inline-flex items-center gap-1"><MapPin size={14} /> Sua localização está sendo usada{av?.accuracy_m ? ` (±${av.accuracy_m} m)` : ''}</span>
      <span className={isBusy ? 'text-ink/70' : 'text-white/80'}>online há {mins < 60 ? `${mins} min` : `${Math.floor(mins / 60)} h ${mins % 60} min`} · mantenha o site aberto</span>
      <button onClick={() => busy.mutate(!isBusy)} disabled={busy.isPending} className={`ml-auto inline-flex min-h-9 items-center gap-1 rounded-lg px-3 font-bold ${isBusy ? 'bg-[#0A7D1B] text-white' : 'bg-[#eab308] text-ink'}`}>
        {busy.isPending ? <Loader2 size={15} className="animate-spin" /> : isBusy ? <CheckCircle2 size={15} /> : <Briefcase size={15} />} {isBusy ? 'Terminei, estou livre' : 'Em atendimento'}
      </button>
      <button onClick={() => { if (confirm('Ficar indisponível? Você para de receber clientes por perto e sua localização deixa de ser usada.')) stop.mutate('manual') }} className="inline-flex min-h-9 items-center gap-1 rounded-lg bg-white px-3 font-bold text-[#0A7D1B]">
        <Power size={15} /> Ficar indisponível
      </button>
    </div>
  )
}

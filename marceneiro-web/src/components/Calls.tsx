import { useEffect, useRef, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { create } from 'zustand'
import { Mic, MicOff, Phone, PhoneOff, Video, VideoOff } from 'lucide-react'
import { api } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { useUser } from '@/lib'
import { useMcEvents } from '@/services/mcEvents'

/**
 * Chamadas de voz e vídeo da conversa (ADR-071): WebRTC ponto a ponto; o servidor só repassa a sinalização
 * (evento mc.call no canal privado). Nada é gravado. Só aparece com WEBRTC_ENABLED no servidor.
 */
type Phase = 'idle' | 'outgoing' | 'incoming' | 'connecting' | 'active' | 'ended'
interface CallState {
  phase: Phase; callId: string | null; convUrl: string | null; video: boolean; peerName: string; peerUserId: number | null; startedAt: number | null; note: string | null
  set: (p: Partial<CallState>) => void
}
const useCall = create<CallState>((set) => ({ phase: 'idle', callId: null, convUrl: null, video: false, peerName: '', peerUserId: null, startedAt: null, note: null, set: (p) => set(p) }))

type Cfg = { enabled: boolean; ice_servers: RTCIceServer[] }
export function useCallConfig() {
  const token = useAuthStore((s) => s.token)
  return useQuery({ queryKey: ['mcq-call-cfg'], queryFn: () => api<{ data: Cfg }>('/marceneiro/chamadas/config'), enabled: !!token, staleTime: 30 * 60_000, retry: false }).data?.data
}

// estado de mídia fora do React (uma chamada por vez)
let pc: RTCPeerConnection | null = null
let local: MediaStream | null = null
let remote: MediaStream | null = null
let pending: RTCIceCandidateInit[] = []
let iceServers: RTCIceServer[] = []
let ringTimer: ReturnType<typeof setTimeout> | null = null

const signal = (body: Record<string, unknown>) => {
  const s = useCall.getState()
  if (!s.convUrl || !s.callId) return Promise.resolve()
  return api(`${s.convUrl}/chamada`, { method: 'POST', body: { call_id: s.callId, video: s.video, ...body } }).catch(() => {})
}

function cleanup(note: string | null) {
  if (ringTimer) clearTimeout(ringTimer)
  ringTimer = null
  pc?.close()
  pc = null
  local?.getTracks().forEach((t) => t.stop())
  local = null
  remote = null
  pending = []
  useCall.getState().set({ phase: note ? 'ended' : 'idle', callId: null, peerUserId: null, startedAt: null, note })
  if (note) setTimeout(() => { if (useCall.getState().phase === 'ended') useCall.getState().set({ phase: 'idle', note: null }) }, 3500)
}

async function media(video: boolean) {
  local = await navigator.mediaDevices.getUserMedia({ audio: true, video: video ? { width: { ideal: 1280 }, height: { ideal: 720 } } : false })
  return local
}

function makePc(peer: number) {
  pc = new RTCPeerConnection({ iceServers })
  remote = new MediaStream()
  local?.getTracks().forEach((t) => pc!.addTrack(t, local!))
  pc.ontrack = (e) => { e.streams[0]?.getTracks().forEach((t) => remote!.addTrack(t)); useCall.getState().set({}) }
  pc.onicecandidate = (e) => { if (e.candidate) void signal({ action: 'ice', candidate: e.candidate.toJSON(), to_user_id: peer }) }
  pc.onconnectionstatechange = () => {
    if (pc?.connectionState === 'connected' && !useCall.getState().startedAt) useCall.getState().set({ phase: 'active', startedAt: Date.now() })
    if (pc?.connectionState === 'failed') { void signal({ action: 'hangup' }); cleanup('A conexão caiu.') }
  }
  return pc
}

async function flushIce() {
  for (const c of pending) { try { await pc?.addIceCandidate(c) } catch { /* candidato antigo */ } }
  pending = []
}

/** Inicia a chamada a partir de uma conversa. */
export async function startCall(convUrl: string, peerName: string, video: boolean, cfg: Cfg) {
  if (useCall.getState().phase !== 'idle') return
  iceServers = cfg.ice_servers
  try { await media(video) } catch { useCall.getState().set({ phase: 'ended', note: 'Sem acesso ao microfone/câmera. Libere a permissão no navegador.' }); setTimeout(() => cleanup(null), 3500); return }
  useCall.getState().set({ phase: 'outgoing', callId: crypto.randomUUID(), convUrl, video, peerName, note: null })
  await signal({ action: 'ring' })
  ringTimer = setTimeout(() => { if (useCall.getState().phase === 'outgoing') { void signal({ action: 'hangup' }); cleanup('Ninguém atendeu.') } }, 45_000)
}

function hangup() {
  const s = useCall.getState()
  void signal({ action: s.phase === 'incoming' ? 'decline' : 'hangup', duration_s: s.startedAt ? Math.round((Date.now() - s.startedAt) / 1000) : 0 })
  cleanup(null)
}

async function accept() {
  const s = useCall.getState()
  try { await media(s.video) } catch { void signal({ action: 'decline' }); cleanup('Sem acesso ao microfone/câmera.'); return }
  makePc(s.peerUserId!)
  s.set({ phase: 'connecting' })
  await signal({ action: 'accept', to_user_id: s.peerUserId })
}

export function CallManager() {
  const user = useUser()
  const cfg = useCallConfig()
  const call = useCall()
  const [muted, setMuted] = useState(false)
  const [camOff, setCamOff] = useState(false)
  const [, tick] = useState(0)
  const remoteRef = useRef<HTMLVideoElement>(null)
  const localRef = useRef<HTMLVideoElement>(null)
  const audioRef = useRef<HTMLAudioElement>(null)

  useMcEvents(user?.id, (name, e) => {
    if (name !== 'mc.call' || !user || !cfg?.enabled) return
    const s = useCall.getState()
    const callId = String(e.call_id)
    const from = Number(e.from_user_id)
    const to = e.to_user_id ? Number(e.to_user_id) : null
    if (to && to !== user.id) {
      if (e.action === 'accept' && s.phase === 'incoming' && s.callId === callId) cleanup(null) // outra pessoa da equipe atendeu
      return
    }
    const convUrl = Number(e.customer_user_id) === user.id ? `/marceneiro/conversas/${e.conversation_id}` : `/marceneiro/painel/${e.workshop_id}/conversas/${e.conversation_id}`
    void (async () => {
      if (e.action === 'ring') {
        if (s.phase !== 'idle') return
        iceServers = cfg.ice_servers
        s.set({ phase: 'incoming', callId, convUrl, video: !!e.video, peerName: String(e.from_name ?? ''), peerUserId: from, note: null })
        ringTimer = setTimeout(() => { if (useCall.getState().phase === 'incoming') cleanup(null) }, 45_000)
        return
      }
      if (s.callId !== callId) return
      if (e.action === 'accept' && s.phase === 'outgoing') {
        if (ringTimer) clearTimeout(ringTimer)
        s.set({ phase: 'connecting', peerUserId: from, peerName: s.peerName })
        const p = makePc(from)
        const offer = await p.createOffer()
        await p.setLocalDescription(offer)
        await signal({ action: 'offer', sdp: offer.sdp, to_user_id: from })
      } else if (e.action === 'offer' && pc) {
        await pc.setRemoteDescription({ type: 'offer', sdp: String(e.sdp) })
        await flushIce()
        const answer = await pc.createAnswer()
        await pc.setLocalDescription(answer)
        await signal({ action: 'answer', sdp: answer.sdp, to_user_id: from })
      } else if (e.action === 'answer' && pc) {
        await pc.setRemoteDescription({ type: 'answer', sdp: String(e.sdp) })
        await flushIce()
      } else if (e.action === 'ice' && e.candidate) {
        const c = e.candidate as RTCIceCandidateInit
        if (pc?.remoteDescription) { try { await pc.addIceCandidate(c) } catch { /* ignora */ } } else pending.push(c)
      } else if (e.action === 'decline' && s.phase === 'outgoing') {
        cleanup('Chamada recusada.')
      } else if (e.action === 'hangup') {
        cleanup(s.phase === 'incoming' ? 'Chamada perdida.' : 'Chamada encerrada.')
      }
    })()
  })

  useEffect(() => {
    if (remoteRef.current && remote && remoteRef.current.srcObject !== remote) remoteRef.current.srcObject = remote
    if (audioRef.current && remote && audioRef.current.srcObject !== remote) audioRef.current.srcObject = remote
    if (localRef.current && local && localRef.current.srcObject !== local) localRef.current.srcObject = local
  })
  useEffect(() => { if (call.phase !== 'active') return; const t = setInterval(() => tick((n) => n + 1), 1000); return () => clearInterval(t) }, [call.phase])
  useEffect(() => { if (call.phase === 'idle') { setMuted(false); setCamOff(false) } }, [call.phase])

  if (call.phase === 'idle') return null
  const secs = call.startedAt ? Math.floor((Date.now() - call.startedAt) / 1000) : 0
  const clock = `${Math.floor(secs / 60)}:${String(secs % 60).padStart(2, '0')}`
  const label = { outgoing: 'Chamando…', incoming: call.video ? 'Chamada de vídeo' : 'Chamada de voz', connecting: 'Conectando…', active: clock, ended: call.note ?? '' }[call.phase]
  return (
    <div role="dialog" aria-label="Chamada" className={`fixed z-[80] ${call.video && call.phase !== 'incoming' && call.phase !== 'ended' ? 'inset-0 bg-black' : 'inset-x-3 bottom-4 mx-auto max-w-sm rounded-2xl bg-ink shadow-2xl'} text-paper`}>
      {call.video && call.phase !== 'incoming' && call.phase !== 'ended' && <>
        <video ref={remoteRef} autoPlay playsInline className="absolute inset-0 h-full w-full object-contain" />
        <video ref={localRef} autoPlay playsInline muted className="absolute right-3 top-3 h-40 w-28 rounded-xl border-2 border-white/40 object-cover" />
      </>}
      {!call.video && <audio ref={audioRef} autoPlay />}
      <div className={`${call.video && call.phase !== 'incoming' && call.phase !== 'ended' ? 'absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/80 p-6' : 'p-4'}`}>
        <p className="text-lg font-black">{call.peerName || 'Chamada'}</p>
        <p className="text-sm opacity-80" aria-live="polite">{label}</p>
        {call.phase !== 'ended' && <div className="mt-3 flex justify-center gap-3">
          {call.phase === 'incoming' ? <>
            <button onClick={() => void accept()} className="grid size-14 place-items-center rounded-full bg-green-600" aria-label="Atender">{call.video ? <Video /> : <Phone />}</button>
            <button onClick={hangup} className="grid size-14 place-items-center rounded-full bg-red-600" aria-label="Recusar"><PhoneOff /></button>
          </> : <>
            <button onClick={() => { local?.getAudioTracks().forEach((t) => { t.enabled = muted }); setMuted(!muted) }} aria-pressed={muted} className="grid size-12 place-items-center rounded-full bg-white/15" aria-label={muted ? 'Ligar microfone' : 'Desligar microfone'}>{muted ? <MicOff /> : <Mic />}</button>
            {call.video && <button onClick={() => { local?.getVideoTracks().forEach((t) => { t.enabled = camOff }); setCamOff(!camOff) }} aria-pressed={camOff} className="grid size-12 place-items-center rounded-full bg-white/15" aria-label={camOff ? 'Ligar câmera' : 'Desligar câmera'}>{camOff ? <VideoOff /> : <Video />}</button>}
            <button onClick={hangup} className="grid size-14 place-items-center rounded-full bg-red-600" aria-label="Desligar"><PhoneOff /></button>
          </>}
        </div>}
      </div>
    </div>
  )
}

/** Botões de chamada no topo da conversa (somem se as chamadas estiverem desligadas). */
export function CallButtons({ url, peerName }: { url: string; peerName: string }) {
  const cfg = useCallConfig()
  const phase = useCall((s) => s.phase)
  if (!cfg?.enabled || typeof RTCPeerConnection === 'undefined') return null
  return (
    <div data-tour="chat-call" className="ml-auto flex gap-1">
      <button onClick={() => void startCall(url, peerName, false, cfg)} disabled={phase !== 'idle'} className="rounded-lg p-2 hover:bg-black/5" aria-label="Chamada de voz"><Phone size={20} /></button>
      <button onClick={() => void startCall(url, peerName, true, cfg)} disabled={phase !== 'idle'} className="rounded-lg p-2 hover:bg-black/5" aria-label="Chamada de vídeo"><Video size={20} /></button>
    </div>
  )
}

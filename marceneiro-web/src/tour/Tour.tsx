import { useCallback, useEffect, useLayoutEffect, useMemo, useRef, useState } from 'react'
import { useLocation } from 'react-router'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { create } from 'zustand'
import { HelpCircle, X } from 'lucide-react'
import { api } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { tourFor, type Tour, type TourStep } from './tours'

/**
 * Tutorial com balões (ADR-072): destaca um elemento da tela e mostra uma dica ao lado.
 * Aparece sozinho na primeira visita de cada tela com roteiro; "Pular" ou "Concluir" grava (na conta, se logado;
 * no aparelho, se não) e não repete. O botão "?" reabre as dicas da tela atual.
 */
type Seen = Record<string, { status: 'done' | 'skipped'; version: number }>
const LOCAL = 'mcq-tours'
const readLocal = (): Seen => { try { return JSON.parse(localStorage.getItem(LOCAL) ?? '{}') as Seen } catch { return {} } }
const writeLocal = (s: Seen) => { try { localStorage.setItem(LOCAL, JSON.stringify(s)) } catch { /* modo privado */ } }

interface TourState { tour: Tour | null; step: number; open: (t: Tour) => void; go: (n: number) => void; close: () => void }
const useTourStore = create<TourState>((set) => ({ tour: null, step: 0, open: (tour) => set({ tour, step: 0 }), go: (step) => set({ step }), close: () => set({ tour: null, step: 0 }) }))

const reduceMotion = () => typeof window !== 'undefined' && window.matchMedia?.('(prefers-reduced-motion: reduce)').matches

/** Primeiro elemento visível entre os alvos do passo. */
function findTarget(step: TourStep | undefined): HTMLElement | null {
  if (!step?.target) return null
  for (const t of Array.isArray(step.target) ? step.target : [step.target]) {
    for (const el of Array.from(document.querySelectorAll<HTMLElement>(`[data-tour="${t}"]`))) {
      const r = el.getBoundingClientRect()
      if (r.width > 0 && r.height > 0 && getComputedStyle(el).visibility !== 'hidden') return el
    }
  }
  return null
}

/** Passos que existem na tela agora (os opcionais sem alvo somem). */
function visibleSteps(t: Tour): TourStep[] {
  return t.steps.filter((s) => !s.optional || findTarget(s))
}

export function TourHost() {
  const { pathname } = useLocation()
  const token = useAuthStore((s) => s.token)
  const qc = useQueryClient()
  const { tour, open } = useTourStore()
  const server = useQuery({ queryKey: ['mcq-tours', token], queryFn: () => api<{ data: Seen }>('/marceneiro/tutoriais'), enabled: !!token, staleTime: Infinity, retry: false })
  // localRev muda quando o aparelho grava "visto": sem ele, o memo ficava com a leitura antiga e o tour reabria
  // ao fechar (sem login, ou enquanto o POST não volta / quando ele falha)
  const [localRev, setLocalRev] = useState(0)
  const seen = useMemo<Seen>(() => {
    void localRev
    const out = readLocal()
    for (const [k, v] of Object.entries(server.data?.data ?? {})) if (!out[k] || out[k].version <= v.version) out[k] = v
    return out
  }, [server.data, localRev])

  // ao entrar na conta, leva para o servidor o que foi visto antes (ex.: o tour inicial sem login)
  useEffect(() => {
    if (!token || !server.data) return
    const local = readLocal()
    const items = Object.entries(local).filter(([k, v]) => !server.data!.data[k] || server.data!.data[k].version < v.version).map(([tour, v]) => ({ tour, ...v }))
    if (items.length) void api<{ data: Seen }>('/marceneiro/tutoriais', { method: 'POST', body: { items } }).then((x) => qc.setQueryData(['mcq-tours', token], x)).catch(() => {})
  }, [token, server.data, qc])

  // primeira visita da tela: abre sozinho depois que a tela desenha
  useEffect(() => {
    if (tour) return
    const t = tourFor(pathname)
    if (!t || (t.login && !token) || (token && !server.data && !server.error)) return
    const s = seen[t.id]
    if (s && s.version >= t.version) return
    const timer = setTimeout(() => { if (!useTourStore.getState().tour && tourFor(window.location.pathname)?.id === t.id) open(t) }, 900)
    return () => clearTimeout(timer)
  }, [pathname, token, seen, server.data, server.error, tour, open])

  // trocou de tela no meio: fecha sem marcar
  useEffect(() => { const t = useTourStore.getState().tour; if (t && !t.match(pathname)) useTourStore.getState().close() }, [pathname])

  const finish = useCallback((status: 'done' | 'skipped') => {
    const t = useTourStore.getState().tour
    useTourStore.getState().close()
    if (!t) return
    const local = readLocal()
    local[t.id] = { status, version: t.version }
    writeLocal(local)
    setLocalRev((n) => n + 1)
    if (token) {
      void api<{ data: Seen }>('/marceneiro/tutoriais', { method: 'POST', body: { items: [{ tour: t.id, status, version: t.version }] } })
        .then((x) => qc.setQueryData(['mcq-tours', token], x)).catch(() => {})
    }
  }, [token, qc])

  const here = tourFor(pathname)
  return (
    <>
      <button data-tour="help-button" onClick={() => { if (here) open(here) }}
        disabled={!here} title={here ? `Dicas: ${here.label}` : 'Sem dicas para esta tela'}
        className={`fixed bottom-5 left-4 z-[65] grid size-12 place-items-center rounded-full bg-ink text-brand shadow-xl transition-opacity print:hidden ${here ? 'opacity-100' : 'pointer-events-none opacity-0'}`}
        aria-label={here ? `Rever dicas desta tela: ${here.label}` : 'Sem dicas para esta tela'}><HelpCircle size={26} /></button>
      {tour && <Balloon tour={tour} onFinish={finish} />}
    </>
  )
}

type Rect = { top: number; left: number; width: number; height: number }

function Balloon({ tour, onFinish }: { tour: Tour; onFinish: (s: 'done' | 'skipped') => void }) {
  const { step, go } = useTourStore()
  const steps = useMemo(() => visibleSteps(tour), [tour])
  const cur = steps[Math.min(step, steps.length - 1)]
  const [rect, setRect] = useState<Rect | null>(null)
  const [box, setBox] = useState<{ top: number; left: number; arrow: 'top' | 'bottom' | null; arrowX: number }>({ top: 0, left: 0, arrow: null, arrowX: 0 })
  const ref = useRef<HTMLDivElement>(null)
  const last = step >= steps.length - 1

  // leva o alvo para a tela e mede
  useEffect(() => {
    const el = findTarget(cur)
    if (el) el.scrollIntoView({ block: 'center', inline: 'center', behavior: reduceMotion() ? 'auto' : 'smooth' })
    ref.current?.focus()
  }, [cur])

  const measure = useCallback(() => {
    const el = findTarget(cur)
    if (!el) { setRect(null); return }
    const r = el.getBoundingClientRect()
    setRect({ top: r.top - 6, left: r.left - 6, width: r.width + 12, height: r.height + 12 })
  }, [cur])

  useEffect(() => {
    measure()
    const t = setInterval(measure, 250) // acompanha rolagem suave e telas que mudam de tamanho
    window.addEventListener('resize', measure)
    window.addEventListener('scroll', measure, true)
    return () => { clearInterval(t); window.removeEventListener('resize', measure); window.removeEventListener('scroll', measure, true) }
  }, [measure])

  // posiciona o balão: abaixo do alvo se couber, senão acima; centralizado sem alvo
  useLayoutEffect(() => {
    const b = ref.current
    if (!b) return
    const vw = window.innerWidth
    const vh = window.innerHeight
    const bw = b.offsetWidth
    const bh = b.offsetHeight
    const m = 12
    if (!rect) { setBox({ top: Math.max(m, (vh - bh) / 2), left: Math.max(m, (vw - bw) / 2), arrow: null, arrowX: 0 }); return }
    const cx = rect.left + rect.width / 2
    const left = Math.min(Math.max(m, cx - bw / 2), vw - bw - m)
    const below = rect.top + rect.height + 14
    const above = rect.top - bh - 14
    const useBelow = below + bh <= vh - m || above < m
    const top = useBelow ? Math.min(below, vh - bh - m) : above
    setBox({ top, left, arrow: useBelow ? 'top' : 'bottom', arrowX: Math.min(Math.max(18, cx - left), bw - 18) })
  }, [rect, cur])

  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') onFinish('skipped')
      else if (e.key === 'ArrowRight') (last ? onFinish('done') : go(step + 1))
      else if (e.key === 'ArrowLeft' && step > 0) go(step - 1)
    }
    window.addEventListener('keydown', onKey)
    return () => window.removeEventListener('keydown', onKey)
  }, [step, last, go, onFinish])

  if (!cur) return null
  return (
    <div className="fixed inset-0 z-[90] print:hidden" aria-live="polite">
      {/* escurece a tela e deixa um "buraco" no alvo */}
      {rect ? <div className="pointer-events-none fixed rounded-xl ring-4 ring-brand transition-all duration-200 motion-reduce:transition-none"
        style={{ top: rect.top, left: rect.left, width: rect.width, height: rect.height, boxShadow: '0 0 0 9999px rgba(0,0,0,0.55)' }} />
        : <div className="fixed inset-0 bg-black/55" />}
      <div className="fixed inset-0" onClick={(e) => e.stopPropagation()} />
      <div ref={ref} role="dialog" aria-modal="true" aria-labelledby="tour-title" aria-describedby="tour-body" tabIndex={-1}
        className="fixed w-[min(22rem,calc(100vw-1.5rem))] rounded-2xl bg-paper p-4 text-ink shadow-2xl outline-none dark:bg-neutral-800 dark:text-paper"
        style={{ top: box.top, left: box.left }}>
        {box.arrow && <span aria-hidden className={`absolute size-3 rotate-45 bg-paper dark:bg-neutral-800 ${box.arrow === 'top' ? '-top-1.5' : '-bottom-1.5'}`} style={{ left: box.arrowX - 6 }} />}
        <div className="flex items-start gap-2">
          <h2 id="tour-title" className="flex-1 text-base font-black leading-snug">{cur.title}</h2>
          <button onClick={() => onFinish('skipped')} className="-m-1 rounded-lg p-1 hover:bg-black/5" aria-label="Fechar dicas"><X size={18} /></button>
        </div>
        <p id="tour-body" className="mt-1 text-sm leading-relaxed">{cur.body}</p>
        <div className="mt-3 flex items-center gap-2">
          <span className="flex gap-1" aria-label={`Dica ${step + 1} de ${steps.length}`}>{steps.map((_, i) => <span key={i} className={`size-1.5 rounded-full ${i === step ? 'bg-ink dark:bg-brand' : 'bg-black/20 dark:bg-white/25'}`} />)}</span>
          <span className="sr-only">{step + 1} de {steps.length}</span>
          <div className="ml-auto flex gap-2">
            {step === 0 ? <button onClick={() => onFinish('skipped')} className="btn-ghost min-h-9 px-3 text-sm">Pular</button>
              : <button onClick={() => go(step - 1)} className="btn-ghost min-h-9 px-3 text-sm">Voltar</button>}
            <button onClick={() => (last ? onFinish('done') : go(step + 1))} className="btn-primary min-h-9 px-3 text-sm">{last ? 'Entendi' : 'Próximo'}</button>
          </div>
        </div>
      </div>
    </div>
  )
}

/** Para a página de Avisos/ajuda: mostrar todas as dicas de novo. */
export async function resetTours(token: string | null) {
  writeLocal({})
  if (token) await api('/marceneiro/tutoriais', { method: 'DELETE' }).catch(() => {})
}

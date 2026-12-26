import { useEffect } from 'react'
import { useLocation, useNavigate, useNavigationType } from 'react-router'

/**
 * Controle remoto e teclado: as setas levam o foco ao vizinho mais próximo naquela direção, Enter abre
 * (comportamento do navegador) e Voltar/Esc volta uma tela. Tab continua funcionando como sempre.
 * - Janela aberta (aria-modal) prende as setas nela.
 * - [data-row] é uma fileira: para os lados o foco não sai dela, e ela lembra o último cartão.
 * - [data-keys="x"] fica com as setas ← → (barras de progresso e volume); [data-keys="xy"], com todas.
 */
type Dir = 'left' | 'right' | 'up' | 'down'
const ARROWS: Record<string, Dir> = { ArrowLeft: 'left', ArrowRight: 'right', ArrowUp: 'up', ArrowDown: 'down' }
const FOCUSABLE = 'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), summary, [tabindex="0"]'
/** Voltar do controle: Tizen (10009) e webOS (461). */
const BACK = new Set([10009, 461])

const scopeOf = () => [...document.querySelectorAll<HTMLElement>('[aria-modal="true"]')].filter((d) => !d.closest('[aria-hidden="true"], [inert]')).pop() ?? (document.fullscreenElement as HTMLElement | null) ?? document.body
const shown = (el: HTMLElement) => !el.closest('[inert], [aria-hidden="true"]') && el.checkVisibility({ visibilityProperty: true }) && el.getBoundingClientRect().width > 2

/** Quanto falta andar até o candidato: o desvio para o lado pesa mais que a distância. Null: não está naquela direção. */
export function distance(from: DOMRect, to: DOMRect, dir: Dir): number | null {
  const h = dir === 'left' || dir === 'right'
  const [a1, a2, b1, b2] = h ? [from.left, from.right, to.left, to.right] : [from.top, from.bottom, to.top, to.bottom]
  const ahead = dir === 'right' || dir === 'down' ? b1 - a2 : a1 - b2
  const size = Math.min(a2 - a1, b2 - b1)
  if (ahead < -size / 2) return null
  const [c1, c2, d1, d2] = h ? [from.top, from.bottom, to.top, to.bottom] : [from.left, from.right, to.left, to.right]
  const gap = Math.max(0, d1 - c2, c1 - d2)
  return Math.max(0, ahead) + gap * 3 + Math.abs(c1 - d1) * 0.05
}

function target(from: HTMLElement, dir: Dir): HTMLElement | null {
  const row = from.closest<HTMLElement>('[data-row]')
  const side = dir === 'left' || dir === 'right'
  const box = from.getBoundingClientRect()
  let best: HTMLElement | null = null, score = Infinity
  for (const el of (side && row ? row : scopeOf()).querySelectorAll<HTMLElement>(FOCUSABLE)) {
    if (el === from || el.tabIndex < 0 || !shown(el)) continue
    const r = el.getBoundingClientRect()
    const other = el.closest<HTMLElement>('[data-row]')
    // Cartão escondido pela rolagem da fileira só é alcançado andando dentro dela
    if (other && other !== row) { const v = other.getBoundingClientRect(); if (r.left > v.right - 8 || r.right < v.left + 8) continue }
    if (!side && other && other === row) continue
    const d = distance(box, r, dir)
    if (d !== null && d < score) { score = d; best = el }
  }
  const into = best?.closest<HTMLElement>('[data-row]')
  if (into && into !== row && !side) {
    const last = into.querySelector<HTMLElement>('[data-last]')
    if (last && shown(last)) return last
  }
  return best
}

let moved = 0
export function focusOn(el: HTMLElement) {
  // Tecla segurada: rola de uma vez, senão a próxima conta é feita com a tela no meio do caminho
  const fast = performance.now() - moved < 350
  moved = performance.now()
  el.focus({ preventScroll: true })
  el.scrollIntoView({ block: el.closest('header, .player') ? 'nearest' : 'center', inline: 'nearest', behavior: fast || matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' })
}

const editing = (el: Element | null) => el instanceof HTMLTextAreaElement || (el instanceof HTMLInputElement && !['checkbox', 'radio', 'range', 'button', 'submit'].includes(el.type))
let keyboard = false
const spots = new Map<string, string>()   // tela (entrada do histórico) → onde o foco estava

export function useRemote() {
  const navigate = useNavigate()
  const { key, pathname } = useLocation()
  const type = useNavigationType()

  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      if (e.defaultPrevented || e.altKey || e.ctrlKey || e.metaKey) return
      const on = document.activeElement as HTMLElement | null
      const back = BACK.has(e.keyCode) || e.key === 'GoBack' || e.key === 'BrowserBack' || e.key === 'Escape' || (e.key === 'Backspace' && !editing(on))
      if (back) {
        if (scopeOf() !== document.body || (e.key === 'Escape' && document.fullscreenElement)) return   // janela ou tela cheia tratam o próprio Esc
        e.preventDefault()
        if (editing(on)) { on!.blur(); return }
        if ((window.history.state as { idx?: number } | null)?.idx) void navigate(-1)
        else if (pathname !== '/') void navigate('/')
        else document.querySelector<HTMLElement>('header nav a')?.focus()
        return
      }
      const dir = ARROWS[e.key]
      if (!dir || e.shiftKey) return
      const side = dir === 'left' || dir === 'right'
      const keys = on?.closest<HTMLElement>('[data-keys]')?.dataset.keys
      if (keys === 'xy' || (keys === 'x' && side) || (side && editing(on)) || on instanceof HTMLTextAreaElement || (on instanceof HTMLSelectElement && !side)) return
      keyboard = true
      const start = !on || on === document.body || on.id === 'conteudo' || !scopeOf().contains(on)
      const next = start ? [...scopeOf().querySelectorAll<HTMLElement>(`main [data-first], main :is(${FOCUSABLE}), ${FOCUSABLE}`)].sort((a, b) => Number(!a.closest('main')) - Number(!b.closest('main')) || Number(!a.matches('[data-first]')) - Number(!b.matches('[data-first]'))).find((el) => shown(el) && el.getBoundingClientRect().bottom > 0) : target(on, dir)
      if (next) {
        // Longe demais (texto comprido no caminho): deixa a página rolar primeiro
        const r = next.getBoundingClientRect()
        if (!side && !start && (r.top > innerHeight * 1.8 || r.bottom < -innerHeight * 0.8)) return
        e.preventDefault()
        focusOn(next)
      } else if (side) e.preventDefault()
    }
    const onFocus = (e: FocusEvent) => {
      const el = e.target as HTMLElement
      const row = el.closest?.('[data-row]')
      if (row) { row.querySelector('[data-last]')?.removeAttribute('data-last'); el.setAttribute('data-last', '') }
    }
    const onPointer = () => { keyboard = false }
    document.addEventListener('keydown', onKey)
    document.addEventListener('focusin', onFocus)
    document.addEventListener('pointerdown', onPointer)
    return () => { document.removeEventListener('keydown', onKey); document.removeEventListener('focusin', onFocus); document.removeEventListener('pointerdown', onPointer) }
  }, [navigate, pathname])

  // Guarda onde o foco estava e devolve ao voltar para a tela
  useEffect(() => {
    const save = (e: FocusEvent) => { const k = (e.target as HTMLElement).closest?.<HTMLElement>('[data-spot]')?.dataset.spot; if (k) spots.set(key, k) }
    document.addEventListener('focusin', save)
    const spot = type === 'POP' && keyboard ? spots.get(key) : undefined
    let tries = 0
    const timer = spot ? window.setInterval(() => {
      const el = document.querySelector<HTMLElement>(`[data-spot="${CSS.escape(spot)}"]`)
      if (el) el.focus({ preventScroll: true })
      if (el || ++tries > 20) window.clearInterval(timer)
    }, 50) : undefined
    return () => { document.removeEventListener('focusin', save); window.clearInterval(timer) }
  }, [key, type])
}

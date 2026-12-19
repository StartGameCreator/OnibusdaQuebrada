/**
 * Alerta sonoro e vibração para ocorrências na rota — o motorista é avisado sem precisar olhar/tocar.
 * Usa Web Audio (sem arquivos). O navegador só libera áudio após uma interação: o toque em
 * "Iniciar operação" já conta, e `unlockAudio()` é chamado nesse momento.
 */
let ctx: AudioContext | null = null

export function unlockAudio() {
  try {
    ctx ??= new AudioContext()
    if (ctx.state === 'suspended') void ctx.resume()
  } catch {
    ctx = null
  }
}

export function playAlert() {
  navigator.vibrate?.([300, 150, 300])
  if (!ctx) return
  const now = ctx.currentTime
  ;[0, 0.35].forEach((offset) => {
    const osc = ctx!.createOscillator()
    const gain = ctx!.createGain()
    osc.type = 'square'
    osc.frequency.value = 880
    gain.gain.setValueAtTime(0.0001, now + offset)
    gain.gain.exponentialRampToValueAtTime(0.25, now + offset + 0.02)
    gain.gain.exponentialRampToValueAtTime(0.0001, now + offset + 0.25)
    osc.connect(gain).connect(ctx!.destination)
    osc.start(now + offset)
    osc.stop(now + offset + 0.3)
  })
}

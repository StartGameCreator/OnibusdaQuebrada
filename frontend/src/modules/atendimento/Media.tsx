import { useEffect, useRef, useState } from 'react'
import { useMutation } from '@tanstack/react-query'
import { Download, FileText, ImageOff, Loader2, Mic, Paperclip, Play, Send, Trash2 } from 'lucide-react'
import { ErrorState } from '@/components/States'
import { waBlobUrl, waUpload } from '@/services/wacrm'
import { Sheet } from './Sheet'
import { btnDark, btnLine, fileSize, inp, type WaMedia } from './common'

const NAMES: Record<string, string> = { image: 'Foto', audio: 'Áudio', video: 'Vídeo', document: 'Documento', sticker: 'Figurinha' }
const WHY: Record<string, string> = {
  pending: 'baixando…', failed: 'não foi baixado. Veja no celular do atendimento.', too_big: 'tem mais de 16 MB. Veja no celular do atendimento.',
  once: 'é de visualização única e não fica guardado. Veja no celular do atendimento.',
}
const SHOW_IMAGE = ['image/jpeg', 'image/png', 'image/webp', 'image/gif']
const PLAY = /^(audio\/(ogg|mpeg|mp4|aac|amr)|video\/mp4)$/

/** Arquivo da mensagem. A foto carrega ao aparecer na tela; o resto, só ao tocar. */
export function MediaView({ id, kind, media }: { id: number; kind: string; media: WaMedia }) {
  const [url, setUrl] = useState<string | null>(null)
  const [state, setState] = useState<'idle' | 'loading' | 'error'>('idle')
  const [zoom, setZoom] = useState(false)
  const ref = useRef<HTMLDivElement>(null)
  const photo = SHOW_IMAGE.includes(media.mime)
  const name = media.name || NAMES[kind] || 'Arquivo'

  const load = async () => {
    setState('loading')
    try { const u = await waBlobUrl(`/messages/${id}/media`, 'Não foi possível abrir o arquivo.'); setState('idle'); return u } catch { setState('error'); return null }
  }
  useEffect(() => {
    if (!photo || media.state !== 'ready' || !ref.current) return
    let gone = false
    const seen = new IntersectionObserver(([e]) => {
      if (!e.isIntersecting) return
      seen.disconnect()
      void load().then((u) => { if (u && gone) URL.revokeObjectURL(u); else setUrl(u) })
    }, { rootMargin: '200px' })
    seen.observe(ref.current)
    return () => { gone = true; seen.disconnect() }
  }, [id, photo, media.state])
  useEffect(() => () => { if (url) URL.revokeObjectURL(url) }, [url])

  if (media.state !== 'ready') return <p className="flex items-center gap-1.5 text-xs italic text-neutral-500">{media.state === 'pending' ? <Loader2 className="h-3.5 w-3.5 animate-spin" /> : <ImageOff className="h-3.5 w-3.5 shrink-0" />}<span>{NAMES[kind] ?? 'Arquivo'} {WHY[media.state]}</span></p>
  if (photo) {
    return (
      <div ref={ref} className="min-h-24">
        {url ? <button type="button" onClick={() => setZoom(true)} aria-label="Ampliar foto"><img src={url} alt={kind === 'sticker' ? 'Figurinha' : 'Foto enviada na conversa'} className={`rounded-md object-contain ${kind === 'sticker' ? 'h-28' : 'max-h-72 max-w-full'}`} /></button>
          : state === 'error' ? <button type="button" className="text-xs underline" onClick={() => void load().then(setUrl)}>Não abriu. Tentar de novo</button>
            : <Loader2 className="m-8 h-5 w-5 animate-spin text-neutral-400" aria-label="Carregando foto" />}
        {zoom && url && <Sheet title={kind === 'sticker' ? 'Figurinha' : 'Foto'} onClose={() => setZoom(false)}>
          <img src={url} alt="" className="mx-auto max-h-[70dvh] object-contain" /><a href={url} download={media.name || 'foto.jpg'} className={`${btnLine} mt-3 min-h-10 px-4`}><Download className="h-4 w-4" /> Baixar</a></Sheet>}
      </div>
    )
  }
  if (PLAY.test(media.mime)) {
    if (url) return media.mime === 'video/mp4' ? <video src={url} controls autoPlay playsInline className="max-h-72 max-w-full rounded-md" /> : <audio src={url} controls autoPlay className="w-64 max-w-full" />
    return <button type="button" disabled={state === 'loading'} onClick={() => void load().then(setUrl)} className="flex min-h-11 items-center gap-2 font-semibold">
      <span className="grid h-9 w-9 place-items-center rounded-full bg-emerald-600 text-white">{state === 'loading' ? <Loader2 className="h-4 w-4 animate-spin" /> : <Play className="h-4 w-4" />}</span>{state === 'error' ? 'Não abriu. Tentar de novo' : NAMES[kind]}</button>
  }
  const download = () => void load().then((u) => { if (!u) return; const a = document.createElement('a'); a.href = u; a.download = name; a.click(); setTimeout(() => URL.revokeObjectURL(u), 10000) })
  return (
    <button type="button" disabled={state === 'loading'} onClick={download} className="flex min-h-11 w-full items-center gap-2 text-left">
      <FileText className="h-7 w-7 shrink-0 text-emerald-700 dark:text-emerald-400" /><span className="min-w-0 flex-1"><b className="block break-words">{name}</b>
        <span className="text-xs text-neutral-500">{state === 'error' ? 'Não baixou. Toque para tentar de novo' : state === 'loading' ? 'Baixando…' : fileSize(media.size)}</span></span><Download className="h-4 w-4 shrink-0" /></button>
  )
}

const ACCEPT = 'image/jpeg,image/png,image/webp,audio/*,video/mp4,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.odt,.ods,.txt,.csv'
const MAX = 16 * 1024 * 1024
type Pick = { file: Blob; name: string; voice: boolean; url: string }

/** Anexar arquivo ou gravar voz. Sempre mostra o que vai sair antes de enviar. */
export function Attach({ conversation, onSent, onFail }: { conversation: number; onSent: () => void; onFail: () => void }) {
  const input = useRef<HTMLInputElement>(null)
  const rec = useRef<MediaRecorder | null>(null)
  const [pick, setPick] = useState<Pick | null>(null)
  const [caption, setCaption] = useState('')
  const [secs, setSecs] = useState<number | null>(null)
  const [error, setError] = useState('')
  const choose = (file: Blob, name: string, voice: boolean) => {
    if (file.size > MAX) { setError('O arquivo passa de 16 MB.'); return }
    setError(''); setCaption(''); setPick({ file, name, voice, url: URL.createObjectURL(file) })
  }
  const close = () => { if (pick) URL.revokeObjectURL(pick.url); setPick(null); send.reset() }
  const send = useMutation({ mutationFn: () => waUpload(`/conversations/${conversation}/media`, pick!.file, { name: pick!.name, caption, voice: pick!.voice }), onSuccess: () => { close(); onSent() }, onError: onFail })

  useEffect(() => {
    if (secs === null) return
    if (secs >= 300) { rec.current?.stop(); return }
    const t = setTimeout(() => setSecs(secs + 1), 1000)
    return () => clearTimeout(t)
  }, [secs])
  // sair da conversa desliga o microfone e descarta a gravação
  useEffect(() => () => { const r = rec.current; if (r) { r.onstop = null; if (r.state !== 'inactive') r.stop(); r.stream.getTracks().forEach((t) => t.stop()) } }, [])

  const record = async () => {
    setError('')
    if (!navigator.mediaDevices || typeof MediaRecorder === 'undefined') { setError('Este navegador não grava áudio.'); return }
    try {
      const stream = await navigator.mediaDevices.getUserMedia({ audio: true })
      const r = new MediaRecorder(stream)
      const parts: Blob[] = []
      r.ondataavailable = (e) => { if (e.data.size) parts.push(e.data) }
      r.onstop = () => { stream.getTracks().forEach((t) => t.stop()); setSecs(null); rec.current = null; if (parts.length) choose(new Blob(parts, { type: r.mimeType || 'audio/webm' }), 'voz', true) }
      rec.current = r
      r.start()
      setSecs(0)
    } catch { setError('Libere o microfone nas permissões do navegador para gravar.') }
  }
  const discard = () => { const r = rec.current; if (r) { r.onstop = null; r.stop(); r.stream.getTracks().forEach((t) => t.stop()) } rec.current = null; setSecs(null) }
  const ic = 'grid h-10 w-10 shrink-0 place-items-center rounded-full text-neutral-600 hover:bg-black/5 dark:text-neutral-300 dark:hover:bg-white/10'

  if (secs !== null) {
    return <div className="flex h-10 items-center gap-2 rounded-full bg-red-50 px-2 text-sm font-semibold text-red-800 dark:bg-red-900/30 dark:text-red-200">
      <button type="button" aria-label="Descartar gravação" className="p-1.5" onClick={discard}><Trash2 className="h-4 w-4" /></button>
      <span role="status" className="tabular-nums">{Math.floor(secs / 60)}:{String(secs % 60).padStart(2, '0')}</span>
      <button type="button" className={`${btnDark} min-h-8`} onClick={() => rec.current?.stop()}>Parar</button></div>
  }
  return (
    <>
      <input ref={input} type="file" accept={ACCEPT} hidden aria-label="Escolher arquivo" onChange={(e) => { const f = e.target.files?.[0]; if (f) choose(f, f.name, false); e.target.value = '' }} />
      <button type="button" className={ic} aria-label="Anexar arquivo" title="Foto, documento, áudio ou vídeo" onClick={() => input.current?.click()}><Paperclip className="h-5 w-5" /></button>
      <button type="button" className={ic} aria-label="Gravar áudio" title="Gravar áudio" onClick={() => void record()}><Mic className="h-5 w-5" /></button>
      {error && <p role="alert" className="absolute bottom-full left-2 right-2 mb-1 rounded-lg bg-red-700 px-3 py-2 text-sm text-white">{error}</p>}
      {pick && (
        <Sheet title={pick.voice ? 'Enviar áudio' : 'Enviar arquivo'} onClose={close}>
          <form className="grid gap-3" onSubmit={(e) => { e.preventDefault(); e.stopPropagation(); send.mutate() }}>
            {pick.file.type.startsWith('image/') ? <img src={pick.url} alt="Foto escolhida" className="mx-auto max-h-[45dvh] rounded-lg object-contain" />
              : pick.file.type.startsWith('audio/') ? <audio src={pick.url} controls className="w-full" />
                : <p className="flex items-center gap-2 text-sm"><FileText className="h-7 w-7 shrink-0" /><span className="min-w-0 break-words"><b>{pick.name}</b><span className="block text-xs text-neutral-500">{fileSize(pick.file.size)}</span></span></p>}
            {!pick.file.type.startsWith('audio/') && <input value={caption} onChange={(e) => setCaption(e.target.value)} maxLength={300} placeholder="Legenda (opcional)" aria-label="Legenda" className={inp} />}
            {send.error && <ErrorState error={send.error} />}
            <button type="submit" disabled={send.isPending} className={`${btnDark} min-h-11 text-sm`}>{send.isPending ? <><Loader2 className="h-4 w-4 animate-spin" /> Enviando…</> : <><Send className="h-4 w-4" /> Enviar ao cliente</>}</button>
          </form>
        </Sheet>)}
    </>
  )
}

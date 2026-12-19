import { useRef, useState, type ReactNode } from 'react'
import { Loader2 } from 'lucide-react'
import { apiUpload } from '@/services/api'

/** Reduz a foto no aparelho (até 2560 px, JPEG 90%) antes de enviar; o servidor converte para WebP. */
export async function prepare(file: File): Promise<File> {
  if (!file.type.startsWith('image/')) return file
  try {
    const bmp = await createImageBitmap(file, { imageOrientation: 'from-image' })
    const scale = Math.min(1, 2560 / Math.max(bmp.width, bmp.height))
    if (scale === 1 && file.size < 3_000_000 && /jpe?g|png|webp/i.test(file.type)) { bmp.close(); return file }
    const c = document.createElement('canvas')
    c.width = Math.round(bmp.width * scale); c.height = Math.round(bmp.height * scale)
    c.getContext('2d')!.drawImage(bmp, 0, 0, c.width, c.height); bmp.close()
    const blob = await new Promise<Blob | null>((r) => c.toBlob(r, 'image/jpeg', 0.9))
    return blob ? new File([blob], file.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }) : file
  } catch { return file }
}

/** Botão de envio. fields: campos extras do formulário; field: nome do arquivo ("photo" ou "file"). */
export function UploadButton({ url, field = 'photo', fields = {}, accept = 'image/*', multiple = false, onDone, children, className = 'btn-ghost border border-black/10' }: {
  url: string; field?: string; fields?: Record<string, string>; accept?: string; multiple?: boolean; onDone?: () => void; children: ReactNode; className?: string
}) {
  const input = useRef<HTMLInputElement>(null)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const go = async (files: FileList | null) => {
    if (!files?.length) return
    setBusy(true); setError(null)
    for (const f of Array.from(files)) {
      try {
        const form = new FormData()
        form.append(field, await prepare(f))
        Object.entries(fields).forEach(([k, v]) => form.append(k, v))
        await apiUpload(url, form)
      } catch (e) { setError((e as Error).message); break }
    }
    setBusy(false)
    if (input.current) input.current.value = ''
    onDone?.()
  }
  return (
    <span className="inline-flex flex-col">
      <button type="button" disabled={busy} onClick={() => input.current?.click()} className={className}>{busy ? <><Loader2 size={16} className="animate-spin" /> Enviando…</> : children}</button>
      <input ref={input} type="file" accept={accept} multiple={multiple} className="sr-only" onChange={(e) => void go(e.target.files)} aria-hidden tabIndex={-1} />
      {error && <span role="alert" className="mt-1 text-xs text-alert">{error}</span>}
    </span>
  )
}

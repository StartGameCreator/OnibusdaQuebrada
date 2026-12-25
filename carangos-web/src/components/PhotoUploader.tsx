import { useRef, useState, type DragEvent } from 'react'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { ArrowLeft, ArrowRight, Camera, ImagePlus, Loader2, Trash2, TriangleAlert } from 'lucide-react'
import { api, apiUpload } from '@/services/api'
import type { Photo } from '@/types'

/**
 * Antes de enviar, reduz a foto no próprio aparelho para no máximo 2560 px (JPEG 90%): a
 * internet do anunciante e o servidor agradecem, e o servidor ainda converte para WebP.
 * Também resolve fotos HEIC do iPhone quando o navegador consegue abri-las (Safari).
 */
async function prepare(file: File): Promise<File> {
  const MAX = 2560
  try {
    const bmp = await createImageBitmap(file, { imageOrientation: 'from-image' })
    const scale = Math.min(1, MAX / Math.max(bmp.width, bmp.height))
    if (scale === 1 && file.size < 3_000_000 && /jpe?g|png|webp/i.test(file.type)) { bmp.close(); return file }
    const canvas = document.createElement('canvas')
    canvas.width = Math.round(bmp.width * scale)
    canvas.height = Math.round(bmp.height * scale)
    canvas.getContext('2d')!.drawImage(bmp, 0, 0, canvas.width, canvas.height)
    bmp.close()
    const blob = await new Promise<Blob | null>((r) => canvas.toBlob(r, 'image/jpeg', 0.9))
    return blob ? new File([blob], file.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }) : file
  } catch {
    return file   // navegador não abriu (ex.: HEIC fora do Safari): o servidor explica o erro
  }
}

/** base: rota das fotos (veículo ou evento); queryKey: o que recarregar depois de cada mudança. */
export function PhotoUploader({ base, queryKey, photos, hint }: { base: string; queryKey: unknown[]; photos: Photo[]; hint?: string }) {
  const coverId = photos.find((p) => p.status === 'ready')?.id ?? null
  const qc = useQueryClient()
  const input = useRef<HTMLInputElement>(null)
  const camera = useRef<HTMLInputElement>(null)
  const [busy, setBusy] = useState(0)
  const [error, setError] = useState<string | null>(null)
  const [drag, setDrag] = useState<number | null>(null)
  const refresh = () => qc.invalidateQueries({ queryKey })
  const order = useMutation({ mutationFn: (ids: number[]) => api(`${base}/photos/order`, { method: 'PUT', body: { ids } }), onSuccess: refresh })
  const del = useMutation({ mutationFn: (id: number) => api(`${base}/photos/${id}`, { method: 'DELETE' }), onSuccess: refresh })

  const upload = async (files: FileList | File[]) => {
    setError(null)
    const list = Array.from(files).filter((f) => f.type.startsWith('image/') || /\.(heic|heif)$/i.test(f.name))
    setBusy((b) => b + list.length)
    for (const f of list) {
      try {
        const ready = await prepare(f)
        const form = new FormData()
        form.append('photo', ready)
        await apiUpload(`${base}/photos`, form)
      } catch (e) {
        setError(`${f.name}: ${(e as Error).message}`)
      } finally {
        setBusy((b) => b - 1)
        void refresh()
      }
    }
  }
  const move = (from: number, to: number) => {
    if (to < 0 || to >= photos.length || from === to) return
    const ids = photos.map((p) => p.id)
    const [x] = ids.splice(from, 1)
    ids.splice(to, 0, x)
    order.mutate(ids)
  }
  const onDrop = (e: DragEvent) => { e.preventDefault(); if (e.dataTransfer.files.length) void upload(e.dataTransfer.files) }

  return (
    <div className="space-y-3">
      <div onDragOver={(e) => e.preventDefault()} onDrop={onDrop} className="rounded-2xl border-2 border-dashed border-neutral-300 p-6 text-center">
        <ImagePlus className="mx-auto text-neutral-400" size={36} />
        <p className="mt-2 font-semibold">Arraste as fotos aqui ou</p>
        <div className="mt-2 flex flex-wrap justify-center gap-2">
          <button type="button" onClick={() => camera.current?.click()} className="btn-dark"><Camera size={18} /> Tirar foto</button>
          <button type="button" onClick={() => input.current?.click()} className="btn-dark">Escolher fotos</button>
        </div>
        <input ref={input} type="file" accept="image/jpeg,image/png,image/webp,image/heic,image/heif" multiple hidden onChange={(e) => { if (e.target.files) void upload(e.target.files); e.target.value = '' }} />
        {/* Abre direto a câmera traseira do celular; no computador, vira um seletor de arquivo comum */}
        <input ref={camera} type="file" accept="image/*" capture="environment" hidden onChange={(e) => { if (e.target.files) void upload(e.target.files); e.target.value = '' }} />
        <p className="mt-2 text-xs text-neutral-500">{hint ?? 'De 3 a 20 fotos (JPG, PNG ou WebP, mínimo 600 px no menor lado). A primeira é a capa: arraste para mudar a ordem. Mostre frente, traseira, as duas laterais, o interior, o painel com a quilometragem, o motor e os pneus. Esconda a placa se quiser.'} As fotos viram WebP (mais leves, sem perder qualidade) e a localização gravada pela câmera é removida.</p>
        {busy > 0 && <p className="mt-2 flex items-center justify-center gap-2 text-sm font-semibold"><Loader2 className="animate-spin" size={16} /> Enviando {busy} foto(s)…</p>}
        {error && <p role="alert" className="mt-2 rounded bg-red-50 p-2 text-sm text-red-800">{error}</p>}
      </div>
      {photos.length > 0 && (
        <ol className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
          {photos.map((p, i) => (
            <li key={p.id} draggable onDragStart={() => setDrag(i)} onDragOver={(e) => e.preventDefault()} onDrop={(e) => { e.preventDefault(); e.stopPropagation(); if (drag !== null) move(drag, i); setDrag(null) }}
              className={`relative overflow-hidden rounded-xl bg-mist ring-2 ${p.id === coverId ? 'ring-brand' : 'ring-transparent'}`}>
              <div className="aspect-[4/3]">
                {p.status === 'ready' && p.thumb && <img src={p.thumb} alt={`Foto ${i + 1}`} className="size-full object-cover" />}
                {p.status === 'processing' && <div className="grid size-full place-items-center text-sm text-neutral-500"><span className="flex items-center gap-2"><Loader2 className="animate-spin" size={16} /> Convertendo…</span></div>}
                {p.status === 'failed' && <div className="grid size-full place-items-center p-2 text-center text-xs text-red-700"><span><TriangleAlert className="mx-auto mb-1" size={18} />{p.error}</span></div>}
              </div>
              {p.id === coverId && <span className="absolute left-1 top-1 rounded bg-brand px-1.5 text-[11px] font-extrabold">Capa</span>}
              <div className="flex items-center justify-between gap-1 p-1">
                <span className="flex">
                  <button type="button" onClick={() => move(i, i - 1)} disabled={i === 0} aria-label="Mover para a esquerda" className="rounded p-1.5 hover:bg-white disabled:opacity-30"><ArrowLeft size={16} /></button>
                  <button type="button" onClick={() => move(i, i + 1)} disabled={i === photos.length - 1} aria-label="Mover para a direita" className="rounded p-1.5 hover:bg-white disabled:opacity-30"><ArrowRight size={16} /></button>
                </span>
                <span className="flex">
                  <button type="button" onClick={() => del.mutate(p.id)} aria-label="Apagar foto" className="rounded p-1.5 text-red-700 hover:bg-white"><Trash2 size={16} /></button>
                </span>
              </div>
            </li>
          ))}
        </ol>
      )}
    </div>
  )
}

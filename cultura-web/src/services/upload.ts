import { apiUpload } from './api'
import type { Photo } from '@/types'

/**
 * Reduz a imagem no aparelho (até 2560 px, JPEG 90%) antes de enviar: economiza internet de
 * quem posta e o servidor ainda converte para WebP sem metadados (inclusive GPS).
 */
export async function prepare(file: File): Promise<File> {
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
    return file
  }
}

export async function uploadImage(path: string, file: File, extra: Record<string, string> = {}): Promise<Photo> {
  const form = new FormData()
  form.append('photo', await prepare(file))
  for (const [k, v] of Object.entries(extra)) form.append(k, v)
  return (await apiUpload<{ data: Photo }>(path, form)).data
}

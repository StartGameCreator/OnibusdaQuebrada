import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ExternalLink, Trash2, Video } from 'lucide-react'
import { api, ApiError } from '@/services/api'
import { ErrorState, Loading, PageHeader } from '@/components/States'

interface Slot {
  slot: string; label: string; where: string; length: string; hint: string; has_caption: boolean
  video: { watch_url: string; thumbnail_url: string; caption: string | null } | null
}
type Response = { data: Slot[] }

const PAGE = 'https://daquebrada.app.br/conheca'

/** Vídeos do YouTube da página de apresentação do site central — só superadmin (ADR-106). */
export function PresentationVideosPage() {
  const q = useQuery({ queryKey: ['admin-presentation'], queryFn: () => api<Response>('/admin/apresentacao') })
  if (q.isLoading) return <Loading />
  if (q.error) return <ErrorState error={q.error} />
  const slots = q.data!.data

  return (
    <div className="space-y-4">
      <PageHeader title="Vídeos da apresentação" subtitle="Cole o link do YouTube em cada espaço. O vídeo entra na página na hora; espaço vazio não aparece para o público." />
      <p className="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm">
        <span><b>{slots.filter((s) => s.video).length}</b> de {slots.length} espaços com vídeo</span>
        <a href={PAGE} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 font-semibold underline">Abrir a página <ExternalLink size={14} aria-hidden /></a>
      </p>
      <div className="grid gap-3 lg:grid-cols-2">{slots.map((s) => <SlotCard key={s.slot} s={s} />)}</div>
    </div>
  )
}

function SlotCard({ s }: { s: Slot }) {
  const qc = useQueryClient()
  const [url, setUrl] = useState(s.video?.watch_url ?? '')
  const [caption, setCaption] = useState(s.video?.caption ?? '')
  const save = useMutation({
    mutationFn: (link: string | null) => api<Response>('/admin/apresentacao', { method: 'PUT', body: { slot: s.slot, url: link, caption: s.has_caption ? caption.trim() || null : null } }),
    onSuccess: (r) => {
      qc.setQueryData(['admin-presentation'], r)
      const v = r.data.find((x) => x.slot === s.slot)?.video
      setUrl(v?.watch_url ?? ''); setCaption(v?.caption ?? '')
    },
  })
  const remove = () => { if (window.confirm(`Tirar o vídeo "${s.label}" da página? Ele continua no YouTube.`)) save.mutate(null) }

  return (
    <form className="surface space-y-3 p-4" onSubmit={(e) => { e.preventDefault(); save.mutate(url.trim()) }}>
      <div className="flex gap-3">
        {s.video
          ? <img src={s.video.thumbnail_url} alt="" className="h-16 w-28 shrink-0 rounded-lg bg-mist object-cover" />
          : <span className="grid h-16 w-28 shrink-0 place-items-center rounded-lg bg-mist text-neutral-500 dark:bg-neutral-800"><Video size={22} aria-hidden /></span>}
        <div className="min-w-0">
          <h2 className="font-bold">{s.label}</h2>
          <p className="text-xs text-neutral-500">{s.where} · até {s.length}</p>
          <p className="mt-1 text-sm">{s.hint}</p>
        </div>
      </div>
      <label className="block text-sm font-semibold">Link do YouTube
        <input className="field mt-1 font-normal" value={url} onChange={(e) => setUrl(e.target.value)} placeholder="https://youtu.be/…" inputMode="url" autoComplete="off" required />
      </label>
      {s.has_caption && (
        <label className="block text-sm font-semibold">Quem fala e de onde é
          <input className="field mt-1 font-normal" value={caption} onChange={(e) => setCaption(e.target.value)} placeholder="Nome, o que faz, cidade" maxLength={80} />
        </label>
      )}
      <div className="flex gap-2">
        <button type="submit" className="btn-primary flex-1" disabled={save.isPending}>{save.isPending ? 'Salvando…' : 'Salvar'}</button>
        {s.video && <button type="button" className="btn bg-mist dark:bg-neutral-800" disabled={save.isPending} onClick={remove} aria-label={`Tirar o vídeo ${s.label}`}><Trash2 size={18} aria-hidden /></button>}
      </div>
      {save.isSuccess && <p role="status" className="text-sm text-live">Pronto, a página já mudou.</p>}
      {save.error && <p role="alert" className="text-sm text-alert">{(save.error as ApiError).message}</p>}
    </form>
  )
}

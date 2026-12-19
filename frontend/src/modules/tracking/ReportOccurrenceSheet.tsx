import { useState } from 'react'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { Camera, X } from 'lucide-react'
import { api, API_URL, ApiError } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { DRIVER_CATEGORIES } from '@/modules/occurrences/categories'
import type { Occurrence } from '@/types/api'

/**
 * Registro com um toque: categoria → enviado com a posição atual do GPS. Sem digitação obrigatória.
 * Só abre com o ônibus parado (a tela que chama confere a velocidade; o servidor confere de novo).
 */
export function ReportOccurrenceSheet({
  position, speedKmh, onClose,
}: { position: { lat: number; lng: number }; speedKmh: number | null; onClose: () => void }) {
  const qc = useQueryClient()
  const [done, setDone] = useState<string | null>(null)
  const [occurrenceId, setOccurrenceId] = useState<string | null>(null)
  const [photoSent, setPhotoSent] = useState(false)

  const photo = useMutation({
    mutationFn: async (file: File) => {
      const form = new FormData()
      form.append('photo', file)
      if (speedKmh != null) form.append('speed', String(speedKmh))
      const res = await fetch(`${API_URL}/operational/occurrences/${occurrenceId}/photos`, { method: 'POST', body: form, headers: { Accept: 'application/json', Authorization: `Bearer ${useAuthStore.getState().token}` } })
      const data = await res.json().catch(() => ({}))
      if (!res.ok) throw new ApiError(res.status, data.error ?? 'photo', data.message ?? 'Falha ao enviar a foto.')
    },
    onSuccess: () => { setPhotoSent(true); setTimeout(onClose, 1200) },
  })

  const report = useMutation({
    mutationFn: (category: string) =>
      api<{ data: Occurrence; message: string }>('/operational/occurrences', {
        method: 'POST',
        body: { category, lat: position.lat, lng: position.lng, speed: speedKmh },
      }),
    onSuccess: (res) => {
      setDone(res.message)
      setOccurrenceId(res.data.id)
      qc.invalidateQueries({ queryKey: ['operational', 'overview'] })
    },
  })

  return (
    <div role="dialog" aria-modal="true" aria-label="Registrar ocorrência" className="fixed inset-0 z-50 flex items-end bg-black/60">
      <div className="safe-bottom w-full rounded-t-3xl bg-neutral-900 p-4 text-paper">
        <div className="mb-3 flex items-center justify-between">
          <h2 className="text-lg font-bold">O que está acontecendo aqui?</h2>
          <button onClick={onClose} className="btn-ghost min-h-12 px-3" aria-label="Fechar"><X /></button>
        </div>
        {done ? (
          <div className="space-y-2">
            <p role="status" className="rounded-xl bg-live p-4 text-center text-lg font-semibold">{done}</p>
            {photoSent ? <p className="text-center text-sm text-live">Foto enviada. Só profissionais e a moderação veem.</p> : (
              <label className="btn min-h-14 w-full cursor-pointer bg-white/10">
                <Camera size={20} /> {photo.isPending ? 'Enviando…' : 'Adicionar foto (opcional)'}
                <input type="file" accept="image/*" capture="environment" hidden onChange={(e) => { const f = e.target.files?.[0]; if (f) photo.mutate(f) }} />
              </label>
            )}
            {photo.error && <p role="alert" className="text-sm text-alert">{(photo.error as ApiError).message}</p>}
            <button className="btn-ghost w-full" onClick={onClose}>Concluir</button>
          </div>
        ) : (
          <div className="grid grid-cols-2 gap-2">
            {DRIVER_CATEGORIES.map(({ value, label, icon: Icon }) => (
              <button
                key={value}
                disabled={report.isPending}
                onClick={() => report.mutate(value)}
                className="btn min-h-20 flex-col gap-1 bg-white/10 text-center text-sm leading-tight"
              >
                <Icon size={26} className="text-brand" /> {label}
              </button>
            ))}
          </div>
        )}
        {report.error && <p role="alert" className="mt-3 rounded-xl bg-alert p-3 text-sm">{(report.error as ApiError).message}</p>}
        <p className="mt-3 text-center text-xs text-neutral-400">O local é o da posição atual do ônibus. Outros motoristas poderão confirmar.</p>
      </div>
    </div>
  )
}

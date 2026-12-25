import type { Mine } from '@/types'

/** Diz ao vendedor por que o anúncio ainda não aparece no site e o que falta. No ar ou vendido, não mostra nada. */
export function ListingStatusNote({ l, className = '' }: { l: Pick<Mine, 'status' | 'review_reasons' | 'rejection_reason'>; className?: string }) {
  const box = `rounded-lg p-2 text-sm ${className}`
  if (l.status === 'draft') return <p className={`bg-mist ${box}`}><b>Ainda não está no ar.</b> É só um rascunho: falta tocar em Publicar.</p>
  if (l.status === 'review') {
    return (
      <p className={`bg-amber-50 text-amber-950 ${box}`}><b>Enviado, esperando a liberação da moderação.</b> Entra no ar assim que for liberado; você não precisa fazer mais nada.
        {!!l.review_reasons?.length && ` Motivo da conferência: ${l.review_reasons.join('; ')}.`}</p>
    )
  }
  if (l.status === 'rejected') return <p className={`bg-red-50 text-red-800 ${box}`}><b>Não foi liberado.</b>{l.rejection_reason && ` Motivo: ${l.rejection_reason}.`} Corrija e publique de novo.</p>
  if (l.status === 'paused') return <p className={`bg-mist ${box}`}><b>Pausado, fora do ar.</b> Toque em Publicar para voltar.</p>
  if (l.status === 'expired') return <p className={`bg-mist ${box}`}><b>O prazo acabou e o anúncio saiu do ar.</b> Toque em Publicar para voltar.</p>
  return null
}

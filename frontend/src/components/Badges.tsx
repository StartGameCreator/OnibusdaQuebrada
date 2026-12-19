import { FRESHNESS_COLOR, FRESHNESS_LABEL } from '@/modules/maps/freshness'
import type { Freshness, Provenance } from '@/types/api'

export function FreshnessBadge({ value }: { value: Freshness }) {
  return (
    <span
      className="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold text-white"
      style={{ backgroundColor: FRESHNESS_COLOR[value] }}
    >
      {value === 'live' && <span className="size-1.5 animate-pulse rounded-full bg-white" />}
      {FRESHNESS_LABEL[value]}
    </span>
  )
}

/** Selo obrigatório em tudo que for dado fictício. */
export function DemoBadge() {
  return (
    <span className="rounded-md border border-dashed border-current px-1.5 py-0.5 text-[10px] font-bold uppercase tracking-wide text-delayed">
      Demonstração
    </span>
  )
}

/** Mostra a fonte e o estado de validação de dados de linhas/horários. */
export function ProvenanceNote({ p }: { p: Provenance }) {
  const status = { pending: 'aguardando validação', validated: 'validado', rejected: 'rejeitado' }[p.validation_status]
  return (
    <p className="text-xs text-neutral-500 dark:text-neutral-400">
      Fonte: {p.source}
      {p.updated_at && ` · atualizado em ${new Date(p.updated_at).toLocaleDateString('pt-BR')}`} · {status}
    </p>
  )
}

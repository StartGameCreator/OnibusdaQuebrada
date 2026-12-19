import { useState } from 'react'
import { useSearchParams } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { BellRing, Bus, Clock, MessageSquare, MapPinned, TriangleAlert } from 'lucide-react'
import { api } from '@/services/api'
import { Empty, ErrorState, Loading } from '@/components/States'
import { FleetTab } from './FleetTab'
import { MessagesTab } from './MessagesTab'
import { TerminalsTab } from './TerminalsTab'
import { TripTimesTab } from './TripTimesTab'
import { OccurrencesTab } from './OccurrencesTab'
import { useCompanyRealtime } from './useCompanyRealtime'
import { AlertRulesTab } from './AlertRulesTab'
import { NotificationsBell } from './NotificationsBell'

type Tab = 'frota' | 'mensagens' | 'avisos' | 'terminais' | 'tempos' | 'ocorrencias'

const TABS: Array<{ id: Tab; label: string; icon: typeof Bus }> = [
  { id: 'frota', label: 'Frota e mapa', icon: MapPinned },
  { id: 'mensagens', label: 'Mensagens', icon: MessageSquare },
  { id: 'avisos', label: 'Avisos automáticos', icon: BellRing },
  { id: 'terminais', label: 'Rodoviárias', icon: Bus },
  { id: 'tempos', label: 'Tempo de percurso', icon: Clock },
  { id: 'ocorrencias', label: 'Ocorrências', icon: TriangleAlert },
]

/** Painel de operação da empresa dona dos ônibus. */
export function CompanyOperationsPage() {
  const [params, setParams] = useSearchParams()
  const companies = useQuery({
    queryKey: ['admin', 'companies'],
    queryFn: () => api<{ data: Array<{ id: number; trade_name: string }> }>('/admin/companies'),
  })
  const list = companies.data?.data ?? []
  const companyId = Number(params.get('empresa')) || list[0]?.id || null
  const tab = (params.get('aba') as Tab) || 'frota'
  const [selectedDriver, setSelectedDriver] = useState<number | 'all' | null>(null)

  useCompanyRealtime(companyId)

  const go = (next: Partial<{ empresa: number; aba: Tab }>) => {
    const p = new URLSearchParams(params)
    if (next.empresa) p.set('empresa', String(next.empresa))
    if (next.aba) p.set('aba', next.aba)
    setParams(p, { replace: true })
  }

  if (companies.isLoading) return <Loading />
  if (companies.error) return <ErrorState error={companies.error} />
  if (!companyId) return <Empty title="Nenhuma empresa vinculada ao seu perfil" />

  return (
    <div className="space-y-4">
      <header className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="text-2xl font-extrabold">Central de operação</h1>
          <p className="text-sm text-neutral-500">{list.find((c) => c.id === companyId)?.trade_name}</p>
        </div>
        <div className="flex items-center gap-2">
        <NotificationsBell companyId={companyId} />
        {list.length > 1 && (
          <select className="field w-auto min-h-11" value={companyId} onChange={(e) => go({ empresa: Number(e.target.value) })} aria-label="Empresa">
            {list.map((c) => <option key={c.id} value={c.id}>{c.trade_name}</option>)}
          </select>
        )}
        </div>
      </header>

      <nav role="tablist" aria-label="Seções do painel" className="flex gap-1 overflow-x-auto rounded-xl bg-black/5 p-1 dark:bg-white/10">
        {TABS.map(({ id, label, icon: Icon }) => (
          <button key={id} role="tab" aria-selected={tab === id} onClick={() => go({ aba: id })}
            className={`flex min-h-10 shrink-0 items-center gap-2 rounded-lg px-3 text-sm font-semibold ${tab === id ? 'bg-white shadow dark:bg-neutral-800' : ''}`}>
            <Icon size={16} /> {label}
          </button>
        ))}
      </nav>

      {tab === 'frota' && <FleetTab companyId={companyId} onMessage={(id) => { setSelectedDriver(id); go({ aba: 'mensagens' }) }} />}
      {tab === 'mensagens' && <MessagesTab companyId={companyId} selected={selectedDriver} onSelect={setSelectedDriver} />}
      {tab === 'avisos' && <AlertRulesTab companyId={companyId} />}
      {tab === 'terminais' && <TerminalsTab companyId={companyId} />}
      {tab === 'tempos' && <TripTimesTab companyId={companyId} />}
      {tab === 'ocorrencias' && <OccurrencesTab companyId={companyId} />}
    </div>
  )
}

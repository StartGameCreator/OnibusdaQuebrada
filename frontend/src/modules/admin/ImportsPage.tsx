import { useState, type FormEvent } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Upload } from 'lucide-react'
import { api, API_URL, ApiError } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { Empty } from '@/components/States'
import type { Municipality } from '@/types/api'

interface ImportRunRow {
  id: number; source: string; status: 'queued' | 'running' | 'done' | 'failed'
  stats: Record<string, number> | null; warnings: string[] | null; error: string | null; created_at: string; finished_at: string | null
}

const STATUS = { queued: 'Na fila', running: 'Importando…', done: 'Concluída', failed: 'Falhou' }

/** Importação de dados oficiais (GTFS): linhas, pontos, trajetos, terminais e horários. */
export function ImportsPage() {
  const qc = useQueryClient()
  const runs = useQuery({
    queryKey: ['admin', 'imports'],
    queryFn: () => api<{ data: ImportRunRow[] }>('/admin/imports'),
    refetchInterval: (q) => (q.state.data?.data.some((r) => r.status === 'queued' || r.status === 'running') ? 5000 : false),
  })
  const municipalities = useQuery({ queryKey: ['municipalities'], queryFn: () => api<{ data: Municipality[] }>('/municipalities'), staleTime: 86_400_000 })
  const [file, setFile] = useState<File | null>(null)
  const [source, setSource] = useState('')
  const [municipality, setMunicipality] = useState('')

  const upload = useMutation({
    mutationFn: async () => {
      const body = new FormData()
      body.append('file', file!)
      body.append('source', source)
      body.append('municipality_id', municipality)
      const res = await fetch(`${API_URL}/admin/imports/gtfs`, {
        method: 'POST', body,
        headers: { Accept: 'application/json', Authorization: `Bearer ${useAuthStore.getState().token}` },
      })
      const data = await res.json().catch(() => ({}))
      if (!res.ok) throw new ApiError(res.status, data.error ?? 'upload', data.message ?? 'Falha no envio.')
      return data
    },
    onSuccess: () => { setFile(null); qc.invalidateQueries({ queryKey: ['admin', 'imports'] }) },
  })
  const submit = (e: FormEvent) => { e.preventDefault(); upload.mutate() }

  return (
    <div className="space-y-4">
      <h1 className="text-2xl font-extrabold">Importar dados oficiais (GTFS)</h1>
      <form onSubmit={submit} className="surface space-y-3 p-4">
        <p className="text-sm text-neutral-600 dark:text-neutral-300">
          Envie o arquivo <strong>.zip</strong> no padrão GTFS publicado pelo órgão gestor (ex.: SEMOB-DF). São importados pontos, terminais, linhas,
          sentidos com trajeto, sequência de paradas, calendários e horários. Tudo entra <strong>aguardando validação</strong>; reenviar o mesmo feed atualiza os dados.
        </p>
        <input type="file" accept=".zip,application/zip" required onChange={(e) => setFile(e.target.files?.[0] ?? null)} className="block w-full text-sm" />
        <div className="grid gap-2 sm:grid-cols-2">
          <input className="field" required placeholder="Fonte oficial (ex.: SEMOB-DF)" value={source} onChange={(e) => setSource(e.target.value)} />
          <select className="field" required value={municipality} onChange={(e) => setMunicipality(e.target.value)}>
            <option value="">Município principal do feed</option>
            {municipalities.data?.data.map((m) => <option key={m.id} value={m.id}>{m.name} ({m.uf})</option>)}
          </select>
        </div>
        {upload.error && <p role="alert" className="text-sm text-alert">{(upload.error as Error).message}</p>}
        <button className="btn-primary w-full" disabled={!file || upload.isPending}><Upload size={16} /> {upload.isPending ? 'Enviando…' : 'Importar'}</button>
      </form>

      <section className="space-y-2">
        <h2 className="font-bold">Histórico</h2>
        {runs.data?.data.length === 0 && <Empty title="Nenhuma importação ainda" />}
        {runs.data?.data.map((r) => (
          <div key={r.id} className="surface p-3 text-sm">
            <p className="font-semibold">{r.source} · <span className={r.status === 'failed' ? 'text-alert' : r.status === 'done' ? 'text-live' : 'text-delayed'}>{STATUS[r.status]}</span></p>
            <p className="text-xs text-neutral-500">{new Date(r.created_at).toLocaleString('pt-BR')}</p>
            {r.stats && <p className="mt-1">{Object.entries(r.stats).map(([k, v]) => `${k}: ${v}`).join(' · ')}</p>}
            {r.error && <p className="mt-1 text-alert">{r.error}</p>}
            {!!r.warnings?.length && (
              <details className="mt-1"><summary className="cursor-pointer text-xs">{r.warnings.length} aviso(s)</summary>
                <ul className="mt-1 list-disc pl-5 text-xs">{r.warnings.map((w, i) => <li key={i}>{w}</li>)}</ul>
              </details>
            )}
          </div>
        ))}
      </section>
    </div>
  )
}

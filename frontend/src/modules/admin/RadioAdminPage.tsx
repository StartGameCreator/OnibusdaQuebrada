import { useEffect, useState, type FormEvent } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Trash2 } from 'lucide-react'
import { api, ApiError } from '@/services/api'
import type { RadioInfo } from '@/modules/radio/radioStore'

export const WEEKDAYS = ['Domingo', 'Segunda', 'Terça', 'Quarta', 'Quinta', 'Sexta', 'Sábado']

/** Administração da rádio web: URL oficial do streaming (AzuraCast) e grade de programação. */
export function RadioAdminPage() {
  const qc = useQueryClient()
  const radio = useQuery({ queryKey: ['radio'], queryFn: () => api<{ data: RadioInfo | null }>('/radio') })
  const [st, setSt] = useState({ name: '', stream_url: '', nowplaying_api_url: '', logo_url: '', description: '' })
  useEffect(() => {
    const r = radio.data?.data
    if (r) setSt({ name: r.name, stream_url: r.stream_url, nowplaying_api_url: r.nowplaying_api_url ?? '', logo_url: r.logo_url ?? '', description: r.description ?? '' })
  }, [radio.data])
  const [pg, setPg] = useState({ name: '', host: '', weekday: '1', starts_at: '', ends_at: '' })

  const saveStation = useMutation({
    mutationFn: () => api('/admin/radio', { method: 'PUT', body: { ...st, nowplaying_api_url: st.nowplaying_api_url || null, logo_url: st.logo_url || null } }),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['radio'] }),
  })
  const addProgram = useMutation({
    mutationFn: () => api('/admin/radio/programs', { method: 'POST', body: { ...pg, weekday: Number(pg.weekday) } }),
    onSuccess: () => { setPg({ ...pg, name: '', host: '' }); qc.invalidateQueries({ queryKey: ['radio'] }) },
  })
  const removeProgram = useMutation({
    mutationFn: (id: number) => api(`/admin/radio/programs/${id}`, { method: 'DELETE' }),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['radio'] }),
  })

  return (
    <div className="space-y-4">
      <h1 className="text-2xl font-extrabold">Rádio web</h1>
      <form onSubmit={(e: FormEvent) => { e.preventDefault(); saveStation.mutate() }} className="surface space-y-3 p-4">
        <h2 className="font-bold">Estação</h2>
        <input className="field" required placeholder="Nome da rádio" value={st.name} onChange={(e) => setSt({ ...st, name: e.target.value })} />
        <input className="field" required type="url" placeholder="URL do streaming (https://…/radio.mp3)" value={st.stream_url} onChange={(e) => setSt({ ...st, stream_url: e.target.value })} />
        <input className="field" type="url" placeholder="API Now Playing do AzuraCast (opcional) — https://…/api/nowplaying/estacao" value={st.nowplaying_api_url} onChange={(e) => setSt({ ...st, nowplaying_api_url: e.target.value })} />
        <input className="field" type="url" placeholder="URL do logotipo (opcional)" value={st.logo_url} onChange={(e) => setSt({ ...st, logo_url: e.target.value })} />
        <input className="field" placeholder="Descrição" value={st.description} onChange={(e) => setSt({ ...st, description: e.target.value })} />
        {saveStation.error && <p role="alert" className="text-sm text-alert">{(saveStation.error as ApiError).message}</p>}
        {saveStation.isSuccess && <p role="status" className="text-sm text-live">Estação salva.</p>}
        <button className="btn-primary w-full" disabled={saveStation.isPending}>Salvar estação</button>
      </form>

      {radio.data?.data && <StudioVideoForm />}

      {radio.data?.data && (
        <section className="surface space-y-3 p-4">
          <h2 className="font-bold">Programação</h2>
          <form onSubmit={(e: FormEvent) => { e.preventDefault(); addProgram.mutate() }} className="grid gap-2 sm:grid-cols-6">
            <input className="field sm:col-span-2" required placeholder="Programa" value={pg.name} onChange={(e) => setPg({ ...pg, name: e.target.value })} />
            <input className="field" placeholder="Apresentação" value={pg.host} onChange={(e) => setPg({ ...pg, host: e.target.value })} />
            <select className="field" value={pg.weekday} onChange={(e) => setPg({ ...pg, weekday: e.target.value })}>
              {WEEKDAYS.map((d, i) => <option key={d} value={i}>{d}</option>)}
            </select>
            <input type="time" className="field" required value={pg.starts_at} onChange={(e) => setPg({ ...pg, starts_at: e.target.value })} aria-label="Início" />
            <input type="time" className="field" required value={pg.ends_at} onChange={(e) => setPg({ ...pg, ends_at: e.target.value })} aria-label="Fim" />
            <button className="btn-dark sm:col-span-6" disabled={addProgram.isPending}>Adicionar programa</button>
          </form>
          {addProgram.error && <p role="alert" className="text-sm text-alert">{(addProgram.error as ApiError).message}</p>}
          <ul className="divide-y divide-black/5 text-sm dark:divide-white/10">
            {radio.data.data.programs.map((p) => (
              <li key={p.id} className="flex items-center justify-between py-2">
                <span><strong>{WEEKDAYS[p.weekday]}</strong> {p.starts_at.slice(0, 5)}–{p.ends_at.slice(0, 5)} · {p.name}{p.host ? ` com ${p.host}` : ''}</span>
                <button className="btn-ghost min-h-9 px-2 text-alert" onClick={() => removeProgram.mutate(p.id)} aria-label="Remover programa"><Trash2 size={16} /></button>
              </li>
            ))}
          </ul>
        </section>
      )}
    </div>
  )
}

interface StudioVideoConfig { enabled: boolean; url: string | null; title: string | null; preview: { label: string; kind: string } | null }

/** Câmera do estúdio: janela de vídeo do locutor no topo do site da rádio. */
function StudioVideoForm() {
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['radio', 'video'], queryFn: () => api<{ data: StudioVideoConfig }>('/admin/radio/video') })
  const [f, setF] = useState({ enabled: false, url: '', title: '' })
  useEffect(() => { const d = q.data?.data; if (d) setF({ enabled: d.enabled, url: d.url ?? '', title: d.title ?? '' }) }, [q.data])
  const save = useMutation({
    mutationFn: () => api<{ data: StudioVideoConfig }>('/admin/radio/video', { method: 'PUT', body: { enabled: f.enabled, url: f.url || null, title: f.title || null } }),
    onSuccess: (r) => qc.setQueryData(['radio', 'video'], r),
  })
  const preview = q.data?.data.preview

  return (
    <form onSubmit={(e: FormEvent) => { e.preventDefault(); save.mutate() }} className="surface space-y-3 p-4">
      <h2 className="font-bold">Câmera do estúdio (vídeo do locutor)</h2>
      <p className="text-xs text-neutral-500">Aparece no topo do site da rádio, sem som (o áudio vem do player). Aceita a live do YouTube (link do vídeo ou do canal: youtube.com/channel/UC…/live), Vimeo, Facebook ou uma transmissão própria em HTTPS (.m3u8, .mp4, .webm). Você pode colar o link ou o código &lt;iframe&gt;.</p>
      <label className="label">Link do vídeo<input className="field" placeholder="https://www.youtube.com/channel/UC…/live" value={f.url} onChange={(e) => setF({ ...f, url: e.target.value })} /></label>
      <label className="label">Título da janela (opcional)<input className="field" maxLength={80} placeholder="Estúdio ao vivo" value={f.title} onChange={(e) => setF({ ...f, title: e.target.value })} /></label>
      <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={f.enabled} onChange={(e) => setF({ ...f, enabled: e.target.checked })} /> Mostrar o vídeo no site</label>
      {preview && <p className="text-xs text-neutral-500">Fonte reconhecida: {preview.label}</p>}
      {save.error && <p role="alert" className="text-sm text-alert">{(save.error as ApiError).message}</p>}
      {save.isSuccess && <p role="status" className="text-sm text-live">Câmera salva.</p>}
      <button className="btn-primary w-full" disabled={save.isPending}>Salvar câmera</button>
    </form>
  )
}

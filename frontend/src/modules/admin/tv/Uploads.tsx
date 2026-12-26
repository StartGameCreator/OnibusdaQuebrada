import { useEffect, useRef, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Copy, Upload as UploadIcon, X } from 'lucide-react'
import type { Upload as TusUpload } from 'tus-js-client'
import { api } from '@/services/api'
import { ErrorState, Loading } from '@/components/States'
import { box, danger, Field, input, plain, primary } from '@/modules/admin/botecos'
import { A, clock, DeleteButton, line, Pager, send, soft, sub, useAct, type Meta, type Overview } from './shared'

interface Row { id: number; title: string; status: 'uploading' | 'processing' | 'ready' | 'failed'; progress: number; size_bytes: number; stored_bytes: number | null; duration: number | null; url: string; created_at: string | null; author?: string | null; used_in?: string | null }
interface Ticket { endpoint: string; headers: Record<string, string>; expires_at: number }

export const size = (b: number) => (b >= 1024 ** 3 ? `${(b / 1024 ** 3).toLocaleString('pt-BR', { maximumFractionDigits: 1 })} GB` : `${Math.max(1, Math.round(b / 1024 ** 2)).toLocaleString('pt-BR')} MB`)
const waiting = (s?: string) => s === 'uploading' || s === 'processing'

/** Manda o arquivo do navegador direto ao serviço de vídeo; o servidor só autoriza. Se a internet cair, continua de onde parou. */
export function UploadField({ upload, onSending, onDone, onDuration }: { upload: NonNullable<Overview['upload']>; onSending: (v: boolean) => void; onDone: (url: string) => void; onDuration: (d: string) => void }) {
  const file = useRef<HTMLInputElement>(null)
  const tus = useRef<TusUpload | null>(null)
  const alive = useRef(true)
  const [pct, setPct] = useState<number | null>(null)
  const [error, setError] = useState<Error | null>(null)
  const [id, setId] = useState<number | null>(null)
  const state = useQuery({ queryKey: ['tv-upload', id], enabled: !!id, queryFn: () => api<{ data: Row }>(`${A}/envios/${id}`).then((r) => r.data), refetchInterval: (q) => (!q.state.data || waiting(q.state.data.status) ? 8000 : false) })
  const sending = pct !== null

  useEffect(() => { alive.current = true; return () => { alive.current = false; void tus.current?.abort() } }, [])
  useEffect(() => { onSending(sending) }, [sending]) // eslint-disable-line react-hooks/exhaustive-deps
  useEffect(() => {
    if (!sending) return
    const warn = (e: BeforeUnloadEvent) => e.preventDefault()
    window.addEventListener('beforeunload', warn)
    return () => window.removeEventListener('beforeunload', warn)
  }, [sending])
  const seconds = state.data?.status === 'ready' ? state.data.duration : null
  useEffect(() => { if (seconds) onDuration(clock(seconds)) }, [seconds]) // eslint-disable-line react-hooks/exhaustive-deps

  const stop = (e: Error | null) => { tus.current = null; if (alive.current) { setPct(null); setError(e) } }
  const start = async (f: File) => {
    setError(null); setId(null); setPct(0)
    try {
      const [r, lib] = await Promise.all([send<{ data: Row; ticket: Ticket }>('envios', 'POST', { name: f.name, size: f.size }), import('tus-js-client')])
      if (!alive.current) return
      const up = new lib.Upload(f, {
        endpoint: r.ticket.endpoint, headers: r.ticket.headers, retryDelays: [0, 3000, 8000, 20000, 60000], storeFingerprintForResuming: false,
        metadata: { filetype: f.type || 'video/mp4', title: r.data.title },
        onProgress: (sent, total) => { if (alive.current) setPct(total ? Math.floor((sent / total) * 100) : 0) },
        onError: () => stop(new Error('O envio foi interrompido. Confira a internet e envie de novo.')),
        onSuccess: () => { stop(null); if (alive.current) { setId(r.data.id); onDone(r.data.url) } },
      })
      tus.current = up
      up.start()
    } catch (e) { stop(e as Error) }
  }
  const s = state.data
  return (
    <div className="text-sm sm:col-span-2">
      <input ref={file} type="file" accept={`video/*,${upload.types.map((t) => `.${t}`).join(',')}`} className="sr-only" tabIndex={-1} aria-hidden onChange={(e) => { const f = e.target.files?.[0]; if (f) void start(f); e.target.value = '' }} />
      <div className="flex flex-wrap items-center gap-2">
        {sending ? <button type="button" onClick={() => { void tus.current?.abort(); stop(null) }} className={danger}><X size={14} /> Cancelar envio</button>
          : <button type="button" onClick={() => file.current?.click()} className={primary}><UploadIcon size={14} /> Enviar arquivo de vídeo</button>}
        <span className={soft}>Até {upload.max_gb} GB. Toca no site e no aplicativo da Roku.</span>
      </div>
      {sending && <div className="mt-2"><div role="progressbar" aria-label="Envio do vídeo" aria-valuenow={pct} aria-valuemin={0} aria-valuemax={100} className="h-2 overflow-hidden rounded-full bg-neutral-200 dark:bg-neutral-700"><div className="h-full bg-yellow-400" style={{ width: `${pct}%` }} /></div><p className="mt-1">Enviando: {pct}%. Deixe esta tela aberta até terminar.</p></div>}
      {id && <p role="status" className="mt-2">{!s || waiting(s.status) ? `Vídeo enviado. O serviço está preparando as qualidades${s?.progress ? ` (${s.progress}%)` : ''}. Já pode salvar; para publicar, espere ficar pronto.` : s.status === 'ready' ? 'Vídeo pronto.' : 'O serviço não conseguiu preparar este arquivo. Envie outro.'}</p>}
      {error && <ErrorState error={error} />}
    </div>
  )
}

const STATUS: Record<Row['status'], string> = { uploading: 'Enviando', processing: 'Preparando', ready: 'Pronto', failed: 'Falhou' }

export function Uploads({ d }: { d: Overview }) {
  const [page, setPage] = useState(1)
  const r = useQuery({ queryKey: ['tv-admin', 'envios', page], queryFn: () => api<{ data: Row[]; meta: Meta & { stored_bytes: number } }>(`${A}/envios?page=${page}`), refetchInterval: (q) => (q.state.data?.data.some((x) => waiting(x.status)) ? 20000 : false) })
  const del = useAct((id: number) => send(`envios/${id}`, 'DELETE'))
  if (r.isLoading) return <Loading />
  if (r.error) return <ErrorState error={r.error} />
  const { data: rows, meta } = r.data!
  return (
    <div className={box}>
      <p className="text-sm">{meta.total > 0 ? `${meta.total} vídeo(s), ocupando ${size(meta.stored_bytes)} no serviço. Apague o que não usa para não pagar por espaço parado.` : 'Nenhum vídeo enviado ainda.'}{!d.upload && ' O envio de arquivo está desligado.'}{d.upload && meta.total === 0 && ' O botão Enviar arquivo de vídeo fica no cadastro do programa ou do episódio.'}</p>
      {del.error && <ErrorState error={del.error} />}
      <ul className={`mt-2 ${line}`}>{rows.map((x) => (
        <li key={x.id} className="flex flex-wrap items-center gap-2 py-3 text-sm">
          <div className="min-w-0 flex-1 basis-56"><p className="truncate font-semibold">{x.title} <span className="rounded bg-neutral-100 px-1.5 py-0.5 text-[11px] font-bold dark:bg-neutral-800">{STATUS[x.status]}{x.status === 'processing' && x.progress > 0 ? ` ${x.progress}%` : ''}</span></p>
            <p className={soft}>{[clock(x.duration), size(x.stored_bytes ?? x.size_bytes), x.author, x.used_in ? `em “${x.used_in}”` : 'sem uso'].filter(Boolean).join(' · ')}</p></div>
          {x.status !== 'failed' && <button type="button" onClick={() => void navigator.clipboard.writeText(x.url)} className={plain}><Copy size={14} /> Copiar endereço</button>}
          {!x.used_in && <DeleteButton busy={del.isPending} ask="Apagar do serviço? Não tem volta." label="Apagar" onYes={() => del.mutate(x.id)} />}
        </li>
      ))}</ul>
      <Pager meta={meta} onPage={setPage} />
    </div>
  )
}

interface Key { key: string; label: string; secret: boolean; source: 'panel' | 'env' | 'none'; configured: boolean; value: string | null; hint: string | null }

/** Chaves do serviço de vídeo. Segredo vai ao servidor e não volta inteiro. */
export function VideoService() {
  const r = useQuery({ queryKey: ['tv-admin', 'servico-de-video'], queryFn: () => api<{ data: { keys: Key[]; notice_url: string } }>(`${A}/servico-de-video`).then((x) => x.data) })
  const [v, setV] = useState<Record<string, string>>({})
  const m = useAct((b: { values: Record<string, string>; clear?: string[] }) => send('servico-de-video', 'PUT', b), () => setV({}))
  if (r.isLoading) return <Loading />
  if (r.error) return <ErrorState error={r.error} />
  const { keys, notice_url } = r.data!
  const on = keys.filter((k) => k.key !== 'tv_bunny_read_key').every((k) => k.configured)
  return (
    <form onSubmit={(e) => { e.preventDefault(); m.mutate({ values: v }) }} className={`${box} max-w-3xl space-y-3`}>
      <h3 className="font-bold">Envio de arquivo de vídeo: {on ? 'ligado' : 'desligado'}</h3>
      <p className="text-sm">O arquivo vai do navegador direto para o Bunny Stream, que prepara as qualidades e entrega o vídeo ao site e à Roku. O serviço é pago por quem tem a conta. No painel do Bunny, os dados ficam na biblioteca de vídeo, em API.</p>
      <div className="grid gap-3 sm:grid-cols-2">{keys.map((k) => (
        <Field key={k.key} label={k.label} hint={k.configured ? `Atual: ${k.value ?? k.hint}${k.source === 'env' ? ' (arquivo do servidor)' : ''}` : 'Não preenchido.'}>
          <span className="flex gap-2"><input value={v[k.key] ?? ''} onChange={(e) => setV({ ...v, [k.key]: e.target.value })} type={k.secret ? 'password' : 'text'} autoComplete="off" maxLength={200} placeholder={k.configured ? 'Digite para trocar' : ''} className={input} />
            {k.source === 'panel' && <button type="button" disabled={m.isPending} onClick={() => m.mutate({ values: {}, clear: [k.key] })} className={danger}>Apagar</button>}</span>
        </Field>
      ))}</div>
      <p className={`${sub} text-sm`}>Cadastre este endereço em Webhook, na biblioteca do Bunny, para a TV saber na hora que o vídeo ficou pronto: <b className="break-all">{notice_url}</b></p>
      {m.error && <ErrorState error={m.error} />}
      <button disabled={m.isPending || !Object.values(v).some((x) => x.trim())} className={primary}>{m.isPending ? 'Salvando…' : 'Salvar chaves'}</button>
    </form>
  )
}

import { useEffect, useState, type FormEvent } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Copy, KeyRound, Link2, Plus, Radio, Star, Trash2, Video } from 'lucide-react'
import { api, ApiError } from '@/services/api'
import { Loading } from '@/components/States'
import { RadioStationPicker, useAdminStations } from './RadioStationPicker'
import { useRadioStation, withStation, type AdminStation } from './radioStation'

export const WEEKDAYS = ['Domingo', 'Segunda', 'Terça', 'Quarta', 'Quinta', 'Sexta', 'Sábado']
const err = (e: unknown) => (e ? <p role="alert" className="text-sm text-alert">{(e as ApiError).message}</p> : null)
const HEALTH: Record<string, string> = { online: 'no ar', offline: 'fora do ar', unreachable: 'AzuraCast sem resposta', unknown: 'sem verificação' }

/** Rádios por cidade: cadastro das estações (município do IBGE), ligação com o AzuraCast, câmera e grade. */
export function RadioAdminPage() {
  const stations = useAdminStations()
  const id = useRadioStation((s) => s.id)
  const list = stations.data?.data ?? []
  const current = list.find((s) => s.id === id) ?? list.find((s) => s.is_default) ?? list[0]

  if (stations.isLoading) return <Loading />
  return (
    <div className="space-y-4">
      <h1 className="text-2xl font-extrabold">Rádios por cidade</h1>
      <p className="text-sm text-neutral-500">Cada quebrada pode ter a própria rádio. O ouvinte escolhe a da cidade dele no site; quem não escolher ouve a rádio padrão (estrela).</p>
      <RadioStationPicker />
      <NewStationForm first={list.length === 0} />
      {current && (
        <>
          <StationForm key={current.id} st={current} total={list.length} />
          <AzuraCastLink key={`az-${current.id}`} st={current} />
          <StudioVideoForm key={`v-${current.id}`} />
          <OwnCamera key={`c-${current.id}`} />
          <Programs st={current} />
        </>
      )}
    </div>
  )
}

function CityPicker({ value, onChange }: { value: number | null; onChange: (id: number | null) => void }) {
  const [uf, setUf] = useState('')
  const states = useQuery({ queryKey: ['geo-states'], queryFn: () => api<{ data: { uf: string; name: string }[] }>('/geo/states'), staleTime: 24 * 3600_000 })
  const towns = useQuery({ queryKey: ['geo-towns', uf], queryFn: () => api<{ data: { id: number; name: string }[] }>(`/geo/states/${uf}/municipalities`), enabled: !!uf, staleTime: 24 * 3600_000 })
  return (
    <div className="grid gap-2 sm:grid-cols-3">
      <select className="field" aria-label="Estado" value={uf} onChange={(e) => { setUf(e.target.value); onChange(null) }}>
        <option value="">Estado (UF)</option>
        {states.data?.data.map((s) => <option key={s.uf} value={s.uf}>{s.uf} — {s.name}</option>)}
      </select>
      <select className="field sm:col-span-2" aria-label="Município" value={value ?? ''} disabled={!uf} onChange={(e) => onChange(e.target.value ? Number(e.target.value) : null)}>
        <option value="">Município (lista do IBGE)</option>
        {towns.data?.data.map((t) => <option key={t.id} value={t.id}>{t.name}</option>)}
      </select>
    </div>
  )
}

function NewStationForm({ first }: { first: boolean }) {
  const qc = useQueryClient()
  const set = useRadioStation((s) => s.set)
  const [open, setOpen] = useState(first)
  const [f, setF] = useState({ name: '', municipality_id: null as number | null, stream_url: '' })
  const save = useMutation({
    mutationFn: () => api<{ data: AdminStation }>('/admin/radio/stations', { method: 'POST', body: { ...f, stream_url: f.stream_url || null } }),
    onSuccess: (r) => { set(r.data.id); setF({ name: '', municipality_id: null, stream_url: '' }); setOpen(false); qc.removeQueries({ queryKey: ['radio'] }); qc.invalidateQueries({ queryKey: ['radio-stations'] }) },
  })
  if (!open) return <button className="btn-dark" onClick={() => setOpen(true)}><Plus size={16} /> Nova rádio de uma cidade</button>
  return (
    <form onSubmit={(e: FormEvent) => { e.preventDefault(); save.mutate() }} className="surface space-y-3 p-4">
      <h2 className="font-bold">{first ? 'Cadastrar a primeira rádio' : 'Nova rádio'}</h2>
      <input className="field" required maxLength={120} placeholder="Nome (ex.: Rádio da Quebrada Ceilândia)" value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} />
      <CityPicker value={f.municipality_id} onChange={(m) => setF({ ...f, municipality_id: m })} />
      {first && <p className="text-xs text-neutral-500">Na primeira rádio a cidade é opcional (ela vira a rádio geral, padrão).</p>}
      <input className="field" type="url" placeholder="Endereço do áudio (opcional: ao criar no AzuraCast ele é preenchido sozinho)" value={f.stream_url} onChange={(e) => setF({ ...f, stream_url: e.target.value })} />
      {err(save.error)}
      <div className="flex gap-2">
        <button className="btn-primary flex-1" disabled={save.isPending}>Cadastrar</button>
        {!first && <button type="button" className="btn-ghost" onClick={() => setOpen(false)}>Cancelar</button>}
      </div>
    </form>
  )
}

function StationForm({ st, total }: { st: AdminStation; total: number }) {
  const qc = useQueryClient()
  const [f, setF] = useState({ name: st.name, slug: st.slug, stream_url: st.stream_url, logo_url: st.logo_url ?? '', description: st.description ?? '', is_active: st.is_active, sort: st.sort, municipality_id: st.municipality_id })
  const [changeCity, setChangeCity] = useState(false)
  const done = () => qc.invalidateQueries({ queryKey: ['radio-stations'] })
  const save = useMutation({
    mutationFn: () => api(`/admin/radio/stations/${st.id}`, { method: 'PUT', body: { ...f, stream_url: f.stream_url || null, logo_url: f.logo_url || null, description: f.description || null } }),
    onSuccess: done,
  })
  const makeDefault = useMutation({ mutationFn: () => api(`/admin/radio/stations/${st.id}/default`, { method: 'PUT' }), onSuccess: done })
  const remove = useMutation({ mutationFn: () => api(`/admin/radio/stations/${st.id}`, { method: 'DELETE' }), onSuccess: () => { qc.removeQueries({ queryKey: ['radio'] }); done() } })

  return (
    <form onSubmit={(e: FormEvent) => { e.preventDefault(); save.mutate() }} className="surface space-y-3 p-4">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h2 className="flex items-center gap-2 font-bold"><Radio size={18} /> {st.name}{st.is_default && <span className="chip chip-active"><Star size={12} /> padrão</span>}</h2>
        <span className="text-xs text-neutral-500">{st.city ? `${st.city}/${st.uf}` : 'Rádio geral'} · {st.has_api_key ? HEALTH[st.health_status] ?? st.health_status : 'sem AzuraCast'}</span>
      </div>
      <label className="label">Nome<input className="field" required maxLength={120} value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} /></label>
      <label className="label">Endereço curto (radio.daquebrada.app.br/?radio=…)<input className="field" pattern="[a-z0-9]+(-[a-z0-9]+)*" maxLength={80} value={f.slug} onChange={(e) => setF({ ...f, slug: e.target.value.toLowerCase() })} /></label>
      {changeCity
        ? <CityPicker value={f.municipality_id} onChange={(m) => setF({ ...f, municipality_id: m })} />
        : <p className="text-sm">Cidade: <b>{st.city ? `${st.city}/${st.uf}` : 'nenhuma (rádio geral)'}</b> <button type="button" className="text-brand underline" onClick={() => setChangeCity(true)}>trocar</button></p>}
      <label className="label">Endereço do áudio (https)<input className="field" type="url" placeholder="https://azuracast.daquebrada.app.br/listen/…/radio.mp3" value={f.stream_url} onChange={(e) => setF({ ...f, stream_url: e.target.value })} /></label>
      <label className="label">Logotipo (https, opcional)<input className="field" type="url" value={f.logo_url} onChange={(e) => setF({ ...f, logo_url: e.target.value })} /></label>
      <label className="label">Descrição<input className="field" maxLength={500} value={f.description} onChange={(e) => setF({ ...f, description: e.target.value })} /></label>
      <label className="label">Ordem na lista<input className="field" type="number" min={0} max={9999} value={f.sort} onChange={(e) => setF({ ...f, sort: Number(e.target.value) })} /></label>
      <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={f.is_active} onChange={(e) => setF({ ...f, is_active: e.target.checked })} /> Rádio ligada (aparece no site)</label>
      {err(save.error ?? makeDefault.error ?? remove.error)}
      {save.isSuccess && <p role="status" className="text-sm text-live">Rádio salva.</p>}
      <div className="flex flex-wrap gap-2">
        <button className="btn-primary flex-1" disabled={save.isPending}>Salvar rádio</button>
        {!st.is_default && <button type="button" className="btn-dark" disabled={makeDefault.isPending} onClick={() => makeDefault.mutate()}><Star size={14} /> Tornar padrão</button>}
        {(!st.is_default || total === 1) && (
          <button type="button" className="btn-ghost text-alert" disabled={remove.isPending}
            onClick={() => { if (confirm(`Apagar o cadastro de "${st.name}" aqui? A programação desta rádio vai junto. A estação no AzuraCast NÃO é apagada.`)) remove.mutate() }}>
            <Trash2 size={14} /> Apagar
          </button>
        )}
      </div>
    </form>
  )
}

interface AzStation { id: number; name: string; short_name: string; timezone: string | null; is_enabled: boolean; enable_requests: boolean; linked: boolean }

/** Liga a rádio a uma estação do AzuraCast: cria lá (fuso de Brasília, pedidos ligados) ou usa uma que já existe. */
function AzuraCastLink({ st }: { st: AdminStation }) {
  const qc = useQueryClient()
  const [f, setF] = useState({ short_name: st.slug.replace(/-/g, '_'), base_url: '', api_key: '' })
  const [show, setShow] = useState(!st.azuracast_station)
  const body = (extra: object) => ({ ...extra, base_url: f.base_url || null, api_key: f.api_key || null })
  const existing = useMutation({ mutationFn: () => api<{ data: AzStation[] }>(`/admin/radio/stations/${st.id}/azuracast/list`, { method: 'POST', body: body({}) }) })
  const provision = useMutation({
    mutationFn: (v: { mode: 'create' | 'link'; short_name: string }) => api(`/admin/radio/stations/${st.id}/azuracast`, { method: 'POST', body: body(v) }),
    onSuccess: () => { setShow(false); qc.removeQueries({ queryKey: ['radio'] }); qc.invalidateQueries({ queryKey: ['radio-stations'] }) },
  })
  useEffect(() => { setShow(!st.azuracast_station) }, [st.azuracast_station])

  if (!show) {
    return (
      <section className="surface flex flex-wrap items-center justify-between gap-2 p-4 text-sm">
        <span><b>AzuraCast:</b> estação <code>{st.azuracast_station}</code>{st.has_api_key ? ' · chave salva' : ' · sem chave'}. Controle em <b>Rádio: AzuraCast e salas</b>.</span>
        <button className="btn-ghost" onClick={() => setShow(true)}><Link2 size={14} /> Trocar estação</button>
      </section>
    )
  }
  return (
    <section className="surface space-y-3 p-4">
      <h2 className="font-bold">Estação no AzuraCast</h2>
      <p className="text-xs text-neutral-500">Criar aqui já deixa a estação no fuso de Brasília, com pedidos de música e locutores ligados. Usa o endereço e a chave de administrador da rádio padrão; preencha abaixo só se for outro servidor ou outra chave.</p>
      <label className="label">Nome curto da estação (letras minúsculas, números e _)<input className="field" pattern="[a-z0-9_]+" maxLength={60} value={f.short_name} onChange={(e) => setF({ ...f, short_name: e.target.value })} /></label>
      <details className="text-sm">
        <summary className="cursor-pointer">Outro servidor ou outra chave</summary>
        <div className="mt-2 space-y-2">
          <input className="field" type="url" placeholder="https://azuracast.daquebrada.app.br" value={f.base_url} onChange={(e) => setF({ ...f, base_url: e.target.value })} />
          <input className="field" type="password" autoComplete="off" placeholder="Chave de API de um administrador do AzuraCast" value={f.api_key} onChange={(e) => setF({ ...f, api_key: e.target.value })} />
        </div>
      </details>
      <div className="flex flex-wrap gap-2">
        <button className="btn-primary flex-1" disabled={provision.isPending} onClick={() => provision.mutate({ mode: 'create', short_name: f.short_name })}><Plus size={14} /> Criar estação no AzuraCast</button>
        <button className="btn-dark" disabled={existing.isPending} onClick={() => existing.mutate()}><Link2 size={14} /> Ver estações que já existem</button>
      </div>
      {existing.data && (
        <ul className="divide-y divide-black/5 text-sm dark:divide-white/10">
          {existing.data.data.length === 0 && <li className="py-2 text-neutral-500">Nenhuma estação no AzuraCast.</li>}
          {existing.data.data.map((a) => (
            <li key={a.id} className="flex items-center justify-between gap-2 py-2">
              <span><b>{a.name}</b> <code>{a.short_name}</code> · {a.timezone ?? '—'}{a.timezone && a.timezone !== 'America/Sao_Paulo' && ' (ajuste o fuso no motor)'}{!a.enable_requests && ' · pedidos desligados'}</span>
              {a.linked ? <span className="text-xs text-neutral-500">já ligada</span>
                : <button className="btn-ghost" disabled={provision.isPending} onClick={() => provision.mutate({ mode: 'link', short_name: a.short_name })}>Ligar</button>}
            </li>
          ))}
        </ul>
      )}
      {err(existing.error ?? provision.error)}
    </section>
  )
}

function Programs({ st }: { st: AdminStation }) {
  const qc = useQueryClient()
  const [pg, setPg] = useState({ name: '', host: '', weekday: '1', starts_at: '', ends_at: '' })
  const done = () => qc.invalidateQueries({ queryKey: ['radio-stations'] })
  const addProgram = useMutation({
    mutationFn: () => api(withStation('/admin/radio/programs'), { method: 'POST', body: { ...pg, weekday: Number(pg.weekday) } }),
    onSuccess: () => { setPg({ ...pg, name: '', host: '' }); done() },
  })
  const removeProgram = useMutation({ mutationFn: (id: number) => api(`/admin/radio/programs/${id}`, { method: 'DELETE' }), onSuccess: done })

  return (
    <section className="surface space-y-3 p-4">
      <h2 className="font-bold">Programação de {st.name}</h2>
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
      {err(addProgram.error)}
      <ul className="divide-y divide-black/5 text-sm dark:divide-white/10">
        {st.programs.length === 0 && <li className="py-2 text-neutral-500">Nenhum programa cadastrado.</li>}
        {st.programs.map((p) => (
          <li key={p.id} className="flex items-center justify-between py-2">
            <span><strong>{WEEKDAYS[p.weekday]}</strong> {p.starts_at.slice(0, 5)}–{p.ends_at.slice(0, 5)} · {p.name}{p.host ? ` com ${p.host}` : ''}</span>
            <button className="btn-ghost min-h-9 px-2 text-alert" onClick={() => removeProgram.mutate(p.id)} aria-label="Remover programa"><Trash2 size={16} /></button>
          </li>
        ))}
      </ul>
    </section>
  )
}

interface StudioVideoConfig { enabled: boolean; url: string | null; title: string | null; preview: { label: string; kind: string } | null }

/** Câmera do estúdio: janela de vídeo do locutor no topo do site da rádio. */
function StudioVideoForm() {
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['radio', 'video'], queryFn: () => api<{ data: StudioVideoConfig }>(withStation('/admin/radio/video')) })
  const [f, setF] = useState({ enabled: false, url: '', title: '' })
  useEffect(() => { const d = q.data?.data; if (d) setF({ enabled: d.enabled, url: d.url ?? '', title: d.title ?? '' }) }, [q.data])
  const save = useMutation({
    mutationFn: () => api<{ data: StudioVideoConfig }>(withStation('/admin/radio/video'), { method: 'PUT', body: { enabled: f.enabled, url: f.url || null, title: f.title || null } }),
    onSuccess: (r) => qc.setQueryData(['radio', 'video'], r),
  })
  const preview = q.data?.data.preview

  return (
    <form onSubmit={(e: FormEvent) => { e.preventDefault(); save.mutate() }} className="surface space-y-3 p-4">
      <h2 className="font-bold">Câmera do estúdio (vídeo do locutor)</h2>
      <p className="text-xs text-neutral-500">Aparece no topo do site da rádio, sem som (o áudio vem do player). Aceita a live do YouTube (link do vídeo ou do canal: youtube.com/channel/UC…/live), Vimeo, Facebook, a live do TikTok (tiktok.com/@perfil/live, que abre no TikTok porque ele não deixa embutir) ou uma transmissão própria em HTTPS (.m3u8, .mp4, .webm). Você pode colar o link ou o código &lt;iframe&gt;.</p>
      <label className="label">Link do vídeo<input className="field" placeholder="https://www.youtube.com/channel/UC…/live" value={f.url} onChange={(e) => setF({ ...f, url: e.target.value })} /></label>
      <label className="label">Título da janela (opcional)<input className="field" maxLength={80} placeholder="Estúdio ao vivo" value={f.title} onChange={(e) => setF({ ...f, title: e.target.value })} /></label>
      <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={f.enabled} onChange={(e) => setF({ ...f, enabled: e.target.checked })} /> Mostrar o vídeo no site</label>
      {preview && <p className="text-xs text-neutral-500">Fonte reconhecida: {preview.label}</p>}
      {err(save.error)}
      {save.isSuccess && <p role="status" className="text-sm text-live">Câmera salva.</p>}
      <button className="btn-primary w-full" disabled={save.isPending}>Salvar câmera</button>
    </form>
  )
}

interface VideoServer { configured: boolean; has_key: boolean; key_set_at: string | null; rtmp_server: string | null; stream_name: string; hls_url: string | null; stream_key?: string }

/** Câmera própria (servidor de vídeo da Daquebrada, sem YouTube): chave de transmissão e dados para o OBS. */
function OwnCamera() {
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['radio', 'video-server'], queryFn: () => api<{ data: VideoServer }>(withStation('/admin/radio/video-server')) })
  const [shown, setShown] = useState<string | null>(null)
  const [copied, setCopied] = useState<string | null>(null)
  const rotate = useMutation({
    mutationFn: () => api<{ data: VideoServer }>(withStation('/admin/radio/video-server/key'), { method: 'POST' }),
    onSuccess: (r) => { setShown(r.data.stream_key ?? null); qc.setQueryData(['radio', 'video-server'], { data: { ...r.data, stream_key: undefined } }) },
  })
  const revoke = useMutation({
    mutationFn: () => api<{ data: VideoServer }>(withStation('/admin/radio/video-server/key'), { method: 'DELETE' }),
    onSuccess: (r) => { setShown(null); qc.setQueryData(['radio', 'video-server'], r) },
  })
  const use = useMutation({
    mutationFn: () => api(withStation('/admin/radio/video'), { method: 'PUT', body: { enabled: true, url: q.data?.data.hls_url, title: 'Estúdio ao vivo' } }),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['radio', 'video'] }),
  })
  const copy = (label: string, text: string) => { void navigator.clipboard?.writeText(text).then(() => { setCopied(label); setTimeout(() => setCopied(null), 2000) }) }
  if (q.isLoading) return <Loading />
  if (q.error) return err(q.error)
  const d = q.data!.data
  const Row = ({ label, value }: { label: string; value: string }) => (
    <div className="flex items-center gap-2">
      <span className="w-28 shrink-0 text-xs text-neutral-500">{label}</span>
      <code className="min-w-0 flex-1 truncate rounded bg-black/5 px-2 py-1 text-xs dark:bg-white/10">{value}</code>
      <button type="button" className="btn-ghost min-h-9 px-2" aria-label={`Copiar ${label}`} onClick={() => copy(label, value)}><Copy size={14} /></button>
      {copied === label && <span className="text-xs text-live">copiado</span>}
    </div>
  )

  return (
    <section className="surface space-y-3 p-4">
      <h2 className="flex items-center gap-2 font-bold"><Video size={18} /> Câmera própria (sem YouTube)</h2>
      <p className="text-xs text-neutral-500">O locutor transmite do OBS direto para o servidor de vídeo da Daquebrada, e o site da rádio mostra a imagem sem passar pelo YouTube. O som continua saindo pelo AzuraCast.</p>
      {!d.configured ? (
        <p className="rounded-xl bg-black/5 p-3 text-sm dark:bg-white/10">O servidor de vídeo ainda não foi ligado na VPS. Quando ele estiver no ar, a chave e os dados do OBS aparecem aqui.</p>
      ) : (
        <>
          <Row label="Servidor (OBS)" value={d.rtmp_server ?? ''} />
          {shown ? <Row label="Chave (OBS)" value={shown} /> : (
            <p className="text-sm">{d.has_key ? <>Chave ativa desde {d.key_set_at ? new Date(d.key_set_at).toLocaleString('pt-BR') : '—'}. Por segurança, ela só aparece quando é gerada.</> : 'Nenhuma chave ainda: gere uma para o locutor transmitir.'}</p>
          )}
          {shown && <p role="status" className="text-xs font-semibold text-alert">Copie a chave agora: ela não aparece de novo. Quem tiver a chave consegue transmitir nesta rádio.</p>}
          <div className="flex flex-wrap gap-2">
            <button type="button" className="btn min-h-10 bg-mist px-3 text-sm dark:bg-neutral-700" disabled={rotate.isPending}
              onClick={() => { if (!d.has_key || confirm('Gerar uma chave nova? A atual para de funcionar na hora.')) rotate.mutate() }}>
              <KeyRound size={14} /> {d.has_key ? 'Trocar a chave' : 'Gerar chave'}
            </button>
            {d.has_key && <button type="button" className="btn min-h-10 bg-mist px-3 text-sm dark:bg-neutral-700" disabled={revoke.isPending} onClick={() => { if (confirm('Desligar a chave? Ninguém transmite até gerar outra.')) revoke.mutate() }}>Desligar a chave</button>}
            <button type="button" className="btn-primary min-h-10 px-3 text-sm" disabled={use.isPending || !d.hls_url} onClick={() => use.mutate()}>Mostrar esta câmera no site</button>
          </div>
          {use.isSuccess && <p role="status" className="text-sm text-live">Pronto: a janela do estúdio usa a câmera própria.</p>}
          {err(rotate.error ?? revoke.error ?? use.error)}
          <details className="text-xs text-neutral-500">
            <summary className="cursor-pointer font-semibold">Como configurar o OBS</summary>
            <ol className="mt-2 list-decimal space-y-1 pl-5">
              <li>Em Configurações → Transmissão, escolha o serviço "Personalizado".</li>
              <li>Cole o Servidor e a Chave acima.</li>
              <li>Em Saída: codificador x264 ou do hardware, taxa de bits de vídeo até 2500 kbps, intervalo de quadro-chave 2 s.</li>
              <li>Em Vídeo: 1280×720 e 30 quadros por segundo.</li>
              <li>Clique em "Iniciar transmissão". A imagem aparece no site em alguns segundos, sem som (o áudio vem do player da rádio).</li>
            </ol>
          </details>
        </>
      )}
    </section>
  )
}
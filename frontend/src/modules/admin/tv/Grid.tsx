import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { ChevronLeft, ChevronRight, Copy, ExternalLink, Pencil, Plus, Radio } from 'lucide-react'
import { api, ApiError } from '@/services/api'
import { ErrorState, Loading } from '@/components/States'
import { box, btn, danger, day, Field, input, plain, primary, when } from '@/modules/admin/botecos'
import { A, addDays, at, CategorySelect, DeleteButton, ImageField, line, ProgramPicker, send, soft, sub, useAct, type Overview } from './shared'

// ------------------------------------------------------------------ grade

interface Slot { id: number; program_id: number | null; episode_id: number | null; category_id: number | null; title: string | null; description: string | null; cancelled: boolean; starts_local: string; ends_local: string; minutes: number; label: string; episode: string | null; category: string | null; status: string; warning: string | null }
const STATUS: Record<string, string> = { scheduled: 'Programado', on_air: 'No ar agora', ended: 'Encerrado', cancelled: 'Cancelado' }

export function Grid({ d }: { d: Overview }) {
  const [on, setOn] = useState(d.today); const [open, setOpen] = useState<number | 'new' | null>(null); const [copying, setCopying] = useState(false)
  const r = useQuery({ queryKey: ['tv-admin', 'grade', on], queryFn: () => api<{ data: Slot[] }>(`${A}/grade?de=${on}&dias=1`) })
  const del = useAct((id: number) => send(`grade/${id}`, 'DELETE'))
  // Programa que atravessa a meia-noite aparece nos dois dias
  const rows = r.data?.data ?? []
  const end = rows.filter((x) => !x.cancelled).at(-1)?.ends_local
  const go = (n: number) => { setOn(addDays(on, n)); setOpen(null) }
  return (
    <div className={box}>
      <div className="mb-3 flex flex-wrap items-center gap-2">
        <button onClick={() => go(-1)} aria-label="Dia anterior" className={plain}><ChevronLeft size={16} /></button><input type="date" value={on} onChange={(e) => e.target.value && setOn(e.target.value)} aria-label="Dia da grade" className={`${input} !w-auto`} /><button onClick={() => go(1)} aria-label="Próximo dia" className={plain}><ChevronRight size={16} /></button>
        {on !== d.today && <button onClick={() => setOn(d.today)} className={plain}>Hoje</button>}
        <span className="ml-auto flex flex-wrap gap-2">{rows.length > 0 && <button onClick={() => setCopying(!copying)} aria-expanded={copying} className={plain}><Copy size={14} /> Repetir este dia</button>}<button onClick={() => setOpen('new')} className={primary}><Plus size={14} /> Incluir na grade</button></span>
      </div>
      <p className={`mb-3 ${soft}`}>Horários no fuso {d.timezone}. A grade diz o que está “no ar” para acompanhar junto. “Ao vivo” é só para transmissões com sinal, na aba Transmissões.</p>
      {copying && <CopyDay key={on} from={on} onDone={() => setCopying(false)} />}
      {open === 'new' && <SlotForm key={on} d={d} start={end && end.slice(0, 10) === on ? end : `${on}T08:00`} onDone={() => setOpen(null)} />}
      {del.error && <ErrorState error={del.error} />}
      {r.isLoading ? <Loading /> : r.error ? <ErrorState error={r.error} /> : !rows.length ? <p className="text-sm text-neutral-500">Nada na grade de {day(on)}.</p> : (
        <ul className={line}>{rows.map((x) => (
          <li key={x.id} className="py-3 text-sm">
            <div className="flex flex-wrap items-center gap-3">
              <span className="w-24 shrink-0 font-bold tabular-nums">{x.starts_local.slice(11)} – {x.ends_local.slice(11)}</span>
              <div className="min-w-0 flex-1 basis-48"><p className={`font-semibold ${x.cancelled ? 'line-through' : ''}`}>{x.label}{x.episode && <span className="font-normal"> · {x.episode}</span>}</p><p className={soft}>{[x.category, STATUS[x.status], `${x.minutes} min`].filter(Boolean).join(' · ')}</p>{x.warning && <p className="text-xs font-semibold text-amber-700 dark:text-amber-400">{x.warning}</p>}</div>
              <button onClick={() => setOpen(open === x.id ? null : x.id)} aria-expanded={open === x.id} className={plain}><Pencil size={14} /> {open === x.id ? 'Fechar' : 'Editar'}</button><DeleteButton busy={del.isPending} onYes={() => del.mutate(x.id)} />
            </div>
            {open === x.id && <SlotForm d={d} x={x} start={x.starts_local} onDone={() => setOpen(null)} />}
          </li>
        ))}</ul>
      )}
    </div>
  )
}

function SlotForm({ d, x, start, onDone }: { d: Overview; x?: Slot; start: string; onDone: () => void }) {
  const [f, setF] = useState({ starts_at: start, minutes: String(x?.minutes ?? 60), program_id: x?.program_id ?? null, episode_id: x?.episode_id ?? null, category_id: x?.category_id ?? null, title: x?.title ?? '', description: x?.description ?? '', cancelled: x?.cancelled ?? false })
  const [name, setName] = useState<string | null>(null)
  const p = useQuery({ queryKey: ['tv-admin', 'programa', f.program_id], enabled: !!f.program_id, queryFn: () => api<{ data: { title: string; kind: string; video: { duration: number | null }; episodes: { id: number; title: string; duration: number | null }[] } }>(`${A}/programas/${f.program_id}`).then((r) => r.data) })
  const m = useAct(() => send(x ? `grade/${x.id}` : 'grade', x ? 'PUT' : 'POST', { ...f, minutes: Number(f.minutes), title: f.title || null, description: f.description || null }), onDone)
  const seconds = p.data?.kind === 'series' ? p.data.episodes.find((e) => e.id === f.episode_id)?.duration : p.data?.video.duration
  const fit = seconds ? Math.ceil(seconds / 60) : null
  return (
    <form onSubmit={(e) => { e.preventDefault(); m.mutate(undefined) }} className={`${sub} my-3 grid gap-3 sm:grid-cols-2`}>
      <Field label="Começa em"><input type="datetime-local" required value={f.starts_at} onChange={(e) => setF({ ...f, starts_at: e.target.value })} className={input} /></Field>
      <Field label="Duração na grade (minutos)" hint={fit && fit !== Number(f.minutes) ? `O vídeo tem ${fit} min.` : undefined}><span className="flex gap-2"><input type="number" required min={1} max={1440} value={f.minutes} onChange={(e) => setF({ ...f, minutes: e.target.value })} className={input} />{fit !== null && fit !== Number(f.minutes) && <button type="button" onClick={() => setF({ ...f, minutes: String(fit) })} className={plain}>Usar {fit}</button>}</span></Field>
      <div className="text-sm"><p className="mb-1 font-semibold">Programa</p><ProgramPicker value={f.program_id} name={name ?? p.data?.title ?? null} onPick={(v) => { setName(v?.title ?? null); setF({ ...f, program_id: v?.id ?? null, episode_id: null }) }} /><p className={`mt-1 ${soft}`}>Sem programa cadastrado, preencha o título abaixo.</p></div>
      {p.data?.kind === 'series' ? <Field label="Episódio" hint="Sem episódio, a grade mostra só o nome da série."><select value={f.episode_id ?? ''} onChange={(e) => setF({ ...f, episode_id: e.target.value ? Number(e.target.value) : null })} className={input}><option value="">Sem episódio definido</option>{p.data.episodes.map((e) => <option key={e.id} value={e.id}>{e.title}</option>)}</select></Field> : <span className="hidden sm:block" />}
      <Field label="Título na grade" hint={f.program_id ? 'Opcional. Vazio usa o nome do programa.' : undefined}><input required={!f.program_id} maxLength={120} value={f.title} onChange={(e) => setF({ ...f, title: e.target.value })} className={input} /></Field>
      <Field label="Canal" hint={f.program_id ? 'Opcional. Vazio usa o canal do programa.' : undefined}><CategorySelect onlyChannels channels={d.lists.channels} value={f.category_id} onChange={(v) => setF({ ...f, category_id: v })} empty="Sem canal" /></Field>
      <Field label="Descrição curta (opcional)" className="sm:col-span-2"><input maxLength={400} value={f.description} onChange={(e) => setF({ ...f, description: e.target.value })} className={input} /></Field>
      {x && <label className="flex items-center gap-2 text-sm font-semibold sm:col-span-2"><input type="checkbox" checked={f.cancelled} onChange={(e) => setF({ ...f, cancelled: e.target.checked })} /> Cancelado (aparece riscado no site)</label>}
      {m.error && <div className="sm:col-span-2"><ErrorState error={m.error} /></div>}
      <div className="flex gap-2 sm:col-span-2"><button disabled={m.isPending} className={primary}>{m.isPending ? 'Salvando…' : 'Salvar'}</button><button type="button" onClick={onDone} className={plain}>Cancelar</button></div>
    </form>
  )
}

function CopyDay({ from, onDone }: { from: string; onDone: () => void }) {
  const [until, setUntil] = useState(addDays(from, 6)); const [wd, setWd] = useState([0, 1, 2, 3, 4, 5, 6])
  const days: string[] = []
  for (let x = addDays(from, 1); x <= until && days.length < 62; x = addDays(x, 1)) if (wd.includes(new Date(`${x}T12:00:00Z`).getUTCDay())) days.push(x)
  const m = useAct(() => send<{ data: { created: number; skipped: number } }>('grade/copiar', 'POST', { de: from, para: days }))
  return (
    <div className={`${sub} mb-3 space-y-3 text-sm`}>
      <p>Repetir a grade de <b>{day(from)}</b> até <input type="date" value={until} min={addDays(from, 1)} max={addDays(from, 62)} onChange={(e) => e.target.value && setUntil(e.target.value)} aria-label="Repetir até" className={`${input} !w-auto`} /> nos dias:</p>
      <div className="flex flex-wrap gap-3">{['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'].map((l, i) => <label key={l} className="flex items-center gap-1"><input type="checkbox" checked={wd.includes(i)} onChange={(e) => setWd(e.target.checked ? [...wd, i] : wd.filter((x) => x !== i))} /> {l}</label>)}</div>
      {m.error && <ErrorState error={m.error} />}
      {m.data ? <p role="status"><b>{m.data.data.created}</b> horário(s) criado(s){m.data.data.skipped > 0 && ` e ${m.data.data.skipped} pulado(s) porque o horário já estava ocupado`}. <button onClick={onDone} className={plain}>Fechar</button></p>
        : <div className="flex gap-2"><button disabled={!days.length || m.isPending} onClick={() => m.mutate(undefined)} className={primary}>Repetir em {days.length} dia(s)</button><button onClick={onDone} className={plain}>Cancelar</button></div>}
    </div>
  )
}

// ------------------------------------------------------------------ transmissões

interface Stream { id: number; title: string; description: string | null; category_id: number | null; program_id: number | null; provider: string; url: string; rating: string; owner_name: string; rights: string; rights_note: string | null; status: string; status_label: string; signal: string | null; starts_at: string; ends_at: string | null; live_at: string | null; ended_at: string | null; checked_at: string | null; on_air: boolean; cover: string | null; cover_own: boolean; auto: boolean; site_url: string }

export function Streams({ d }: { d: Overview }) {
  const [open, setOpen] = useState<number | 'new' | null>(null); const [ask, setAsk] = useState<number | null>(null)
  const r = useQuery({ queryKey: ['tv-admin', 'transmissoes'], queryFn: () => api<{ data: Stream[]; meta: { youtube_check: boolean } }>(`${A}/transmissoes`), refetchInterval: 30_000 })
  const act = useAct((v: { id: number; action: string; confirmed?: boolean }) => send(`transmissoes/${v.id}/acao`, 'POST', { action: v.action, confirmed: v.confirmed ?? false }), () => setAsk(null))
  const del = useAct((id: number) => send(`transmissoes/${id}`, 'DELETE'))
  const start = (id: number) => act.mutate({ id, action: 'start' }, { onError: (e) => { if (e instanceof ApiError && e.code === 'needs_confirmation') setAsk(id) } })
  const err = act.error && !(act.error instanceof ApiError && act.error.code === 'needs_confirmation') ? act.error : del.error
  return (
    <div className={box}>
      <div className="mb-3 flex flex-wrap items-center gap-2"><p className={`${soft} min-w-0 flex-1 basis-64`}>O selo “Ao vivo” só aparece no site quando a fonte tem sinal. O sistema confere a cada minuto e tira o selo se o sinal cair.{r.data && !r.data.meta.youtube_check && ' Sem a chave da API do YouTube, as transmissões de lá precisam da sua confirmação e param no horário de término.'}</p><button onClick={() => setOpen('new')} className={primary}><Plus size={14} /> Nova transmissão</button></div>
      {open === 'new' && <StreamForm d={d} onDone={() => setOpen(null)} />}
      {err && <ErrorState error={err} />}
      {r.isLoading ? <Loading /> : r.error ? <ErrorState error={r.error} /> : !r.data!.data.length ? <p className="text-sm text-neutral-500">Nenhuma transmissão cadastrada.</p> : (
        <ul className={line}>{r.data!.data.map((s) => (
          <li key={s.id} className="py-3 text-sm">
            <div className="flex flex-wrap items-center gap-2">
              <div className="min-w-0 flex-1 basis-56"><p className="font-semibold">{s.title} <span className={`rounded px-1.5 py-0.5 text-[11px] font-bold ${s.on_air ? 'bg-red-600 text-white' : 'bg-neutral-100 dark:bg-neutral-800'}`}>{s.status === 'live' && !s.on_air ? 'Sem sinal' : s.status_label}</span></p>
                <p className={soft}>{[s.provider === 'youtube' ? 'YouTube Live' : 'HLS', at(s.starts_at) + (s.ends_at ? ` até ${at(s.ends_at)}` : ''), s.status === 'live' && (s.signal === 'ok' ? `sinal conferido ${when(s.checked_at)}` : s.signal === 'unchecked' ? 'sinal confirmado por você, sem conferência automática' : 'sem sinal')].filter(Boolean).join(' · ')}</p></div>
              {s.status !== 'cancelled' && <a href={s.site_url} target="_blank" rel="noopener" className={plain}><ExternalLink size={14} /> Ver</a>}
              {s.status === 'scheduled' && <><button disabled={act.isPending} onClick={() => start(s.id)} className={`${btn} bg-red-600 text-white`}><Radio size={14} /> Pôr ao vivo</button><button disabled={act.isPending} onClick={() => act.mutate({ id: s.id, action: 'cancel' })} className={plain}>Cancelar</button></>}
              {s.status === 'live' && <button disabled={act.isPending} onClick={() => act.mutate({ id: s.id, action: 'stop' })} className={danger}>Encerrar</button>}
              {['scheduled', 'live'].includes(s.status) && <button onClick={() => setOpen(open === s.id ? null : s.id)} aria-expanded={open === s.id} className={plain}><Pencil size={14} /> {open === s.id ? 'Fechar' : 'Editar'}</button>}
              {s.status !== 'live' && <DeleteButton busy={del.isPending} onYes={() => del.mutate(s.id)} />}
            </div>
            {ask === s.id && <div className={`${sub} mt-2`}><p>O sistema não consegue conferir o sinal desta fonte. Abra o endereço e só confirme se a transmissão já estiver no ar.</p><div className="mt-2 flex flex-wrap gap-2"><a href={s.url} target="_blank" rel="noopener" className={plain}><ExternalLink size={14} /> Abrir a fonte</a><button disabled={act.isPending} onClick={() => act.mutate({ id: s.id, action: 'start', confirmed: true })} className={`${btn} bg-red-600 text-white`}>Conferi, está ao vivo</button><button onClick={() => setAsk(null)} className={plain}>Ainda não</button></div></div>}
            {open === s.id && <div className="mt-3 space-y-3"><StreamForm d={d} s={s} onDone={() => setOpen(null)} /><ImageField type="transmissao" id={s.id} url={s.cover} own={s.cover_own} label="Capa da transmissão (opcional)" /></div>}
          </li>
        ))}</ul>
      )}
    </div>
  )
}

function StreamForm({ d, s, onDone }: { d: Overview; s?: Stream; onDone: () => void }) {
  const [f, setF] = useState({ title: s?.title ?? '', description: s?.description ?? '', url: s?.url ?? '', category_id: s?.category_id ?? null, program_id: s?.program_id ?? null, rating: s?.rating ?? 'L', owner_name: s?.owner_name ?? '', rights: s?.rights ?? '', rights_note: s?.rights_note ?? '', starts_at: s?.starts_at ?? '', ends_at: s?.ends_at ?? '' })
  const [name, setName] = useState<string | null>(null)
  const m = useAct(() => send(s ? `transmissoes/${s.id}` : 'transmissoes', s ? 'PUT' : 'POST', { ...f, description: f.description || null, rights_note: f.rights_note || null, ends_at: f.ends_at || null }), onDone)
  return (
    <form onSubmit={(e) => { e.preventDefault(); m.mutate(undefined) }} className={`${sub} grid gap-3 sm:grid-cols-2`}>
      <Field label="Título"><input required minLength={2} maxLength={120} value={f.title} onChange={(e) => setF({ ...f, title: e.target.value })} className={input} /></Field>
      <Field label="Endereço" hint={`Link da transmissão no YouTube${d.media_hosts.length ? `, ou lista .m3u8 em ${d.media_hosts.join(', ')}` : ''}.`}><input required maxLength={600} value={f.url} disabled={s?.status === 'live'} onChange={(e) => setF({ ...f, url: e.target.value })} className={input} /></Field>
      <Field label="Começa em"><input type="datetime-local" required value={f.starts_at} onChange={(e) => setF({ ...f, starts_at: e.target.value })} className={input} /></Field>
      <Field label="Termina em (opcional)"><input type="datetime-local" value={f.ends_at} onChange={(e) => setF({ ...f, ends_at: e.target.value })} className={input} /></Field>
      <Field label="Canal (opcional)"><CategorySelect onlyChannels channels={d.lists.channels} value={f.category_id} onChange={(v) => setF({ ...f, category_id: v })} empty="Sem canal" /></Field>
      <Field label="Classificação indicativa"><select value={f.rating} onChange={(e) => setF({ ...f, rating: e.target.value })} className={input}>{['L', '10', '12', '14', '16', '18'].map((k) => <option key={k} value={k}>{d.lists.ratings[k]}</option>)}</select></Field>
      <Field label="Responsável pelo conteúdo"><input required maxLength={160} value={f.owner_name} onChange={(e) => setF({ ...f, owner_name: e.target.value })} className={input} /></Field>
      <Field label="Autorização de exibição"><select required value={f.rights} onChange={(e) => setF({ ...f, rights: e.target.value })} className={input}><option value="">Escolha</option>{Object.entries(d.lists.rights).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select></Field>
      <Field label="Descrição (opcional)" className="sm:col-span-2"><textarea rows={3} maxLength={600} value={f.description} onChange={(e) => setF({ ...f, description: e.target.value })} className={input} /></Field>
      <Field label="Observações sobre a autorização (opcional)"><input maxLength={500} value={f.rights_note} onChange={(e) => setF({ ...f, rights_note: e.target.value })} className={input} /></Field>
      <div className="text-sm"><p className="mb-1 font-semibold">Programa ligado (opcional)</p><ProgramPicker value={f.program_id} name={name} onPick={(p) => { setName(p?.title ?? null); setF({ ...f, program_id: p?.id ?? null }) }} /></div>
      {m.error && <div className="sm:col-span-2"><ErrorState error={m.error} /></div>}
      <div className="flex gap-2 sm:col-span-2"><button disabled={m.isPending} className={primary}>{m.isPending ? 'Salvando…' : 'Salvar'}</button><button type="button" onClick={onDone} className={plain}>Cancelar</button></div>
    </form>
  )
}

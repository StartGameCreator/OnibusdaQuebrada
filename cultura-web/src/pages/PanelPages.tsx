import { useEffect, useMemo, useRef, useState, type FormEvent, type ReactNode } from 'react'
import { Link, NavLink } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowDown, ArrowUp, Ban, Camera, Check, Crosshair, Loader2, MapPinned, Plus, Star, Trash2 } from 'lucide-react'
import { api } from '@/services/api'
import { uploadImage } from '@/services/upload'
import { MemberGate } from '@/components/MemberGate'
import { Avatar, Empty } from '@/components/Bits'
import { ShowCard } from '@/components/Cards'
import { PinPicker } from '@/components/PinPicker'
import { CityPicker } from '@/components/CityPicker'
import { brl, parseMoney, tz, useCatalog, useMe, type GeoCity } from '@/lib'
import type { Booking, Show } from '@/types'

export function Shell({ title, children }: { title: string; children: ReactNode }) {
  const me = useMe().data?.data
  const tab = ({ isActive }: { isActive: boolean }) => `chip ${isActive ? 'chip-active' : ''}`
  return (
    <div className="mx-auto max-w-4xl px-3 py-6 sm:px-4">
      <div className="mb-3 flex flex-wrap items-center gap-3"><h1 className="mr-auto text-3xl font-black">{title}</h1>{me?.profile && <Link to={me.profile.url_path} className="text-sm font-bold underline">Ver meu perfil</Link>}</div>
      <nav aria-label="Painel" className="mb-5 flex flex-wrap gap-2">
        <NavLink to="/painel" end className={tab}>Perfil e links</NavLink>
        <NavLink to="/painel/curriculo" className={tab}>Currículo</NavLink>
        <NavLink to="/painel/shows" className={tab}>Meus shows</NavLink>
        <NavLink to="/painel/orcamentos" className={tab}>Pedidos recebidos{me?.counts.new_bookings ? ` (${me.counts.new_bookings})` : ''}</NavLink>
        <NavLink to="/meus-pedidos" className={tab}>Pedidos que fiz</NavLink>
        <NavLink to="/projetos" className={tab}>Projetos</NavLink>
      </nav>
      {children}
    </div>
  )
}

function PhotoButton({ role, label }: { role: 'avatar' | 'cover'; label: string }) {
  const qc = useQueryClient()
  const input = useRef<HTMLInputElement>(null)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const pick = async (file: File) => {
    setBusy(true); setError(null)
    try { await uploadImage('/cultura/me/profile/photo', file, { role }); setTimeout(() => void qc.invalidateQueries({ queryKey: ['cme'] }), 1500) } catch (e) { setError((e as Error).message) } finally { setBusy(false) }
  }
  return (
    <span>
      <button type="button" onClick={() => input.current?.click()} className="btn-ghost min-h-10 border border-neutral-300 bg-white px-3 text-sm">{busy ? <Loader2 size={16} className="animate-spin" /> : <Camera size={16} />} {label}</button>
      <input ref={input} type="file" accept="image/jpeg,image/png,image/webp,image/heic" hidden onChange={(e) => { const f = e.target.files?.[0]; if (f) void pick(f); e.target.value = '' }} />
      {error && <span role="alert" className="block text-xs text-red-700">{error}</span>}
    </span>
  )
}

function LinksEditor() {
  const c = useCatalog()
  const me = useMe().data?.data
  const qc = useQueryClient()
  const [rows, setRows] = useState<{ platform: string; url: string; featured: boolean }[]>([])
  useEffect(() => { if (me?.profile) setRows(me.profile.links.map((l) => ({ platform: l.platform, url: l.url, featured: l.featured }))) }, [me?.profile?.id]) // eslint-disable-line react-hooks/exhaustive-deps
  const save = useMutation({ mutationFn: () => api('/cultura/me/profile/links', { method: 'PUT', body: { links: rows.filter((r) => r.url.trim()) } }), onSuccess: () => void qc.invalidateQueries({ queryKey: ['cme'] }) })
  const move = (i: number, d: number) => { const r = [...rows]; const [x] = r.splice(i, 1); r.splice(i + d, 0, x); setRows(r) }
  if (!me?.profile) return null
  return (
    <section className="space-y-3 rounded-3xl bg-white p-5 ring-1 ring-black/5">
      <h2 className="text-lg font-black">Onde encontrar seu trabalho</h2>
      <p className="text-sm text-neutral-600">Coloque quantas redes e plataformas quiser: Instagram, TikTok, YouTube, Spotify, Deezer, SoundCloud, Bandcamp… Marque <Star size={12} className="inline" /> no link que deve virar o player de destaque do perfil.</p>
      <ul className="space-y-2">
        {rows.map((r, i) => (
          <li key={i} className="flex flex-wrap items-center gap-2 rounded-xl bg-mist p-2">
            <select value={r.platform} onChange={(e) => setRows(rows.map((x, k) => (k === i ? { ...x, platform: e.target.value } : x)))} className="field min-h-10 w-40" aria-label="Plataforma">{c && (Object.entries(c.platforms) as [string, { label: string; type: string }][]).map(([k, p]) => <option key={k} value={k}>{p.label}</option>)}</select>
            <input value={r.url} onChange={(e) => setRows(rows.map((x, k) => (k === i ? { ...x, url: e.target.value } : x)))} placeholder="Cole o endereço do seu perfil ou obra" aria-label="Endereço" className="field min-h-10 min-w-0 flex-1" />
            <button type="button" onClick={() => setRows(rows.map((x, k) => ({ ...x, featured: k === i ? !x.featured : false })))} aria-pressed={r.featured} aria-label="Player de destaque" className="rounded p-2 hover:bg-white"><Star size={16} className={r.featured ? 'fill-brand text-ink' : ''} /></button>
            <button type="button" onClick={() => move(i, -1)} disabled={i === 0} aria-label="Subir" className="rounded p-2 hover:bg-white disabled:opacity-30"><ArrowUp size={16} /></button>
            <button type="button" onClick={() => move(i, 1)} disabled={i === rows.length - 1} aria-label="Descer" className="rounded p-2 hover:bg-white disabled:opacity-30"><ArrowDown size={16} /></button>
            <button type="button" onClick={() => setRows(rows.filter((_, k) => k !== i))} aria-label="Tirar link" className="rounded p-2 text-red-700 hover:bg-white"><Trash2 size={16} /></button>
          </li>
        ))}
      </ul>
      <div className="flex flex-wrap gap-2"><button type="button" onClick={() => setRows([...rows, { platform: 'instagram', url: '', featured: false }])} className="btn-ghost min-h-10 border border-neutral-300 px-3 text-sm"><Plus size={16} /> Adicionar link</button>
        <button type="button" onClick={() => save.mutate()} disabled={save.isPending} className="btn-dark min-h-10 px-4 text-sm">Salvar links</button></div>
      {save.error && <p role="alert" className="rounded bg-red-50 p-2 text-sm text-red-800">{(save.error as Error).message}</p>}
      {save.isSuccess && <p className="text-sm font-semibold text-[#0a7d1b]">Links salvos.</p>}
    </section>
  )
}

/** /painel — perfil de artista, fotos, cachê e links. */
export function ProfilePage() {
  const c = useCatalog()
  const me = useMe()
  const qc = useQueryClient()
  const p = me.data?.data.profile
  const member = me.data?.data.member
  const [f, setF] = useState({ kind: 'band', segments: [] as string[], occupations: [] as string[], name: '', slug: '', headline: '', bio: '', tags: [] as string[], members: [] as { name: string; role: string }[], since_year: '', municipality_id: '', region: '', available_for_hire: false, fee_from: '', fee_to: '', fee_notes: '' })
  useEffect(() => {
    if (p) setF({ kind: p.kind, segments: p.segment_keys ?? [], occupations: p.occupation_keys ?? [], name: p.name, slug: p.slug, headline: p.headline ?? '', bio: p.bio ?? '', tags: p.tags, members: p.members ?? [], since_year: p.since_year ? String(p.since_year) : '', municipality_id: p.municipality_id ? String(p.municipality_id) : '', region: p.administrative_region_id ? String(p.administrative_region_id) : '', available_for_hire: p.available_for_hire, fee_from: p.fee_from_cents ? String(p.fee_from_cents / 100) : '', fee_to: p.fee_to_cents ? String(p.fee_to_cents / 100) : '', fee_notes: p.fee_notes ?? '' })
    else if (member) setF((s) => ({ ...s, name: s.name || member.display_name, municipality_id: s.municipality_id || (member.municipality_id ? String(member.municipality_id) : '') }))
  }, [p?.id, member]) // eslint-disable-line react-hooks/exhaustive-deps
  const [city, setCity] = useState<GeoCity | null>(null)
  const [geo, setGeo] = useState<{ consent: boolean; pin: { lat: number; lng: number } | null; source: 'gps' | 'pin' }>({ consent: false, pin: null, source: 'pin' })
  const [gpsMsg, setGpsMsg] = useState('')
  useEffect(() => { if (p) setGeo({ consent: p.geo_consent, pin: p.lat !== null && p.lng !== null ? { lat: p.lat, lng: p.lng } : null, source: p.geo_source ?? 'pin' }) }, [p?.id]) // eslint-disable-line react-hooks/exhaustive-deps
  const useGps = () => {
    setGpsMsg('Procurando sua localização…')
    if (!('geolocation' in navigator)) { setGpsMsg('Este aparelho não informa a localização. Marque no mapa.'); return }
    navigator.geolocation.getCurrentPosition(
      (pos) => { setGeo({ consent: true, pin: { lat: pos.coords.latitude, lng: pos.coords.longitude }, source: 'gps' }); setGpsMsg('Pronto. Confira o ponto no mapa e salve.') },
      () => setGpsMsg('Não deu para pegar a localização (permissão negada ou sem sinal). Marque no mapa.'),
      { enableHighAccuracy: false, timeout: 15_000, maximumAge: 300_000 },
    )
  }
  const performer = c ? [f.kind, ...f.occupations].some((k) => c.performers.includes(k)) : false
  const groups = useMemo(() => { const g: Record<string, [string, string][]> = {}; if (c) for (const [k, v] of Object.entries(c.kinds) as [string, string][]) (g[c.kind_segment[k] ?? 'outros'] ??= []).push([k, v]); return g }, [c])
  const toggleSeg = (k: string) => setF({ ...f, segments: f.segments.includes(k) ? f.segments.filter((x) => x !== k) : f.segments.length < 4 ? [...f.segments, k] : f.segments })
  const toggleOcc = (k: string) => setF({ ...f, occupations: f.occupations.includes(k) ? f.occupations.filter((x) => x !== k) : f.occupations.length < 4 ? [...f.occupations, k] : f.occupations })
  const regions = useMemo(() => (city && String(city.id) === f.municipality_id ? city.regions : c?.regions.filter((r) => String(r.municipality_id) === f.municipality_id)) ?? [], [c, city, f.municipality_id])
  const cityCenter: [number, number] | null = city?.center ? [Number(city.center[1]), Number(city.center[0])] : null
  const save = useMutation({ mutationFn: () => api('/cultura/me/profile', { method: 'PUT', body: {
    kind: f.kind, segments: f.segments.length ? f.segments : [c?.kind_segment[f.kind] ?? 'outros'], occupations: f.occupations.filter((o) => o !== f.kind), name: f.name, slug: f.slug || null, headline: f.headline || null, bio: f.bio || null, tags: f.tags, members: f.members.filter((m) => m.name.trim()),
    since_year: f.since_year ? Number(f.since_year) : null, municipality_id: f.municipality_id ? Number(f.municipality_id) : null, administrative_region_id: f.region ? Number(f.region) : null,
    available_for_hire: performer && f.available_for_hire, fee_from_cents: parseMoney(f.fee_from), fee_to_cents: parseMoney(f.fee_to), fee_notes: f.fee_notes || null,
    geo_consent: geo.consent && !!geo.pin, lat: geo.consent ? geo.pin?.lat ?? null : null, lng: geo.consent ? geo.pin?.lng ?? null : null, geo_source: geo.source,
  } }), onSuccess: () => void qc.invalidateQueries({ queryKey: ['cme'] }) })
  const upgrade = useMutation({ mutationFn: () => api('/cultura/me/member', { method: 'PUT', body: { display_name: member?.display_name, age_band: '18+', municipality_id: member?.municipality_id } }), onSuccess: () => void qc.invalidateQueries({ queryKey: ['cme'] }) })
  useEffect(() => { document.title = 'Meu perfil de artista | Cultura da Quebrada' }, [])
  const box = 'space-y-4 rounded-3xl bg-white p-5 ring-1 ring-black/5'
  return (
    <MemberGate>
      <Shell title={p ? 'Meu perfil de artista' : 'Criar perfil de artista'}>
        <div className="space-y-5">
          {p && (
            <section className={box}>
              <div className="flex flex-wrap items-center gap-4"><Avatar src={p.avatar?.thumb} name={p.name} size={72} /><div className="flex flex-wrap gap-2"><PhotoButton role="avatar" label="Trocar foto" /><PhotoButton role="cover" label="Trocar capa" /></div></div>
              {p.status !== 'active' && <p className="rounded-xl bg-red-100 p-3 text-sm text-red-900">Perfil suspenso pela moderação.</p>}
            </section>
          )}
          <form onSubmit={(e: FormEvent) => { e.preventDefault(); save.mutate() }} className="space-y-5">
            <section className={box}>
              <h2 className="text-lg font-black">Quem é você na cena</h2>
              <fieldset>
                <legend className="mb-1 text-sm font-semibold">Atuação principal</legend>
                <select value={f.kind} onChange={(e) => { const k = e.target.value; const seg = c?.kind_segment[k]; setF({ ...f, kind: k, occupations: f.occupations.filter((o) => o !== k), segments: f.segments.length ? f.segments : seg ? [seg] : [] }) }} className="field" aria-label="Atuação principal">
                  {c && (Object.entries(groups) as [string, [string, string][]][]).map(([seg, items]) => <optgroup key={seg} label={c.segments[seg] ?? seg}>{items.map(([k, v]) => <option key={k} value={k}>{v}</option>)}</optgroup>)}
                </select>
              </fieldset>
              {c && <fieldset>
                <legend className="mb-1 text-sm font-semibold">Segmento cultural (até 4; o primeiro marcado é o principal)</legend>
                <p className="mb-2 text-xs text-neutral-500">Lista oficial do padrão de dados da Política Nacional Aldir Blanc (Ministério da Cultura). É assim que editais e cadastros classificam os agentes culturais.</p>
                <div className="flex flex-wrap gap-1.5">{Object.entries(c.segments).map(([k, v]) => <button type="button" key={k} onClick={() => toggleSeg(k)} aria-pressed={f.segments.includes(k)} className={`chip ${f.segments.includes(k) ? 'chip-active' : ''}`}>{f.segments[0] === k && '★ '}{v}</button>)}</div>
              </fieldset>}
              {c && <details className="rounded-xl bg-mist p-3">
                <summary className="cursor-pointer text-sm font-semibold">Outras atuações ({f.occupations.length}/4)</summary>
                <div className="mt-2 space-y-2">{(Object.entries(groups) as [string, [string, string][]][]).map(([seg, items]) => <div key={seg}><p className="text-[11px] font-bold uppercase tracking-wide text-neutral-500">{c.segments[seg]}</p><div className="mt-1 flex flex-wrap gap-1.5">{items.filter(([k]) => k !== f.kind).map(([k, v]) => <button type="button" key={k} onClick={() => toggleOcc(k)} aria-pressed={f.occupations.includes(k)} className={`chip ${f.occupations.includes(k) ? 'chip-active' : ''}`}>{v}</button>)}</div></div>)}</div>
              </details>}
              <div className="grid gap-3 sm:grid-cols-2">
                <label className="text-sm font-semibold">Nome artístico<input required minLength={2} maxLength={80} value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} className="field mt-1" /></label>
                <label className="text-sm font-semibold">Endereço do perfil<span className="mt-1 flex items-center rounded-xl border border-black/10 bg-white pl-3 text-sm text-neutral-500">cultura…/@<input maxLength={50} value={f.slug} onChange={(e) => setF({ ...f, slug: e.target.value.toLowerCase() })} placeholder="nome-artistico" className="min-h-12 min-w-0 flex-1 bg-transparent px-1 text-base text-ink focus:outline-none" /></span></label>
              </div>
              <label className="block text-sm font-semibold">Frase de apresentação<input maxLength={140} value={f.headline} onChange={(e) => setF({ ...f, headline: e.target.value })} placeholder="Ex.: Rap consciente direto do Sol Nascente" className="field mt-1" /></label>
              <label className="block text-sm font-semibold">Sua história<textarea maxLength={3000} rows={6} value={f.bio} onChange={(e) => setF({ ...f, bio: e.target.value })} placeholder="Trajetória, influências, prêmios, onde já tocou ou expôs, projetos…" className="field mt-1 min-h-32 py-2" /></label>
              {c && <fieldset><legend className="mb-1 text-sm font-semibold">Gêneros e técnicas (até 8)</legend><div className="flex flex-wrap gap-1.5">{Object.entries(c.tags).map(([k, v]) => <button type="button" key={k} onClick={() => setF({ ...f, tags: f.tags.includes(k) ? f.tags.filter((t) => t !== k) : f.tags.length < 8 ? [...f.tags, k] : f.tags })} aria-pressed={f.tags.includes(k)} className={`chip ${f.tags.includes(k) ? 'chip-active' : ''}`}>{v}</button>)}</div></fieldset>}
              <div className="grid gap-3 sm:grid-cols-3">
                <label className="text-sm font-semibold">Na ativa desde<input inputMode="numeric" maxLength={4} value={f.since_year} onChange={(e) => setF({ ...f, since_year: e.target.value.replace(/\D/g, '') })} className="field mt-1" /></label>
                <div className="sm:col-span-2"><CityPicker value={f.municipality_id ? Number(f.municipality_id) : null} current={p?.municipality && p.uf ? { name: p.municipality, uf: p.uf } : member?.municipality ?? null} onChange={(id, m) => { setCity(m); setF({ ...f, municipality_id: id ? String(id) : '', region: '' }) }} /></div>
                {regions.length > 0 && <label className="text-sm font-semibold">Região<select value={f.region} onChange={(e) => setF({ ...f, region: e.target.value })} className="field mt-1"><option value="">Escolha</option>{regions.map((r) => <option key={r.id} value={r.id}>{r.name}</option>)}</select></label>}
              </div>
              {['band', 'collective', 'theater', 'dancer', 'circus', 'folk_group', 'carnival', 'quadrilha'].includes(f.kind) && (
                <fieldset className="space-y-2"><legend className="mb-1 text-sm font-semibold">Formação</legend>
                  {f.members.map((m, i) => <div key={i} className="flex gap-2"><input value={m.name} maxLength={60} onChange={(e) => setF({ ...f, members: f.members.map((x, k) => (k === i ? { ...x, name: e.target.value } : x)) })} placeholder="Nome" aria-label="Nome" className="field min-h-10" /><input value={m.role} maxLength={60} onChange={(e) => setF({ ...f, members: f.members.map((x, k) => (k === i ? { ...x, role: e.target.value } : x)) })} placeholder="Função (voz, baixo…)" aria-label="Função" className="field min-h-10" /><button type="button" onClick={() => setF({ ...f, members: f.members.filter((_, k) => k !== i) })} aria-label="Tirar" className="rounded p-2 text-red-700"><Trash2 size={16} /></button></div>)}
                  <button type="button" onClick={() => setF({ ...f, members: [...f.members, { name: '', role: '' }] })} className="btn-ghost min-h-10 border border-neutral-300 px-3 text-sm"><Plus size={16} /> Adicionar integrante</button>
                </fieldset>
              )}
            </section>

            <section className={box}>
              <h2 className="flex items-center gap-2 text-lg font-black"><MapPinned size={20} /> Mapa da cultura</h2>
              <p className="text-sm text-neutral-600">A equipe da Daquebrada monta um mapa dos fazedores de cultura para entender onde vocês estão, apoiar editais e levar ações para cada quebrada. Esse mapa fica <b>só no painel administrativo</b>: o ponto não aparece no seu perfil público e ninguém vê seu endereço.</p>
              <label className="flex items-start gap-2 text-sm"><input type="checkbox" className="mt-0.5 size-4 shrink-0 accent-ink" checked={geo.consent} onChange={(e) => setGeo({ ...geo, consent: e.target.checked, pin: e.target.checked ? geo.pin : null })} />
                <span>Autorizo a Daquebrada a guardar <b>um ponto aproximado</b> (arredondado para cerca de 1 km) de onde eu faço cultura, para o mapa interno dos agentes culturais. Posso tirar quando quiser. Sem autorização, entro no mapa só pela minha cidade.</span></label>
              {geo.consent && <>
                <div className="flex flex-wrap items-center gap-2">
                  <button type="button" onClick={useGps} className="btn-ghost min-h-10 border border-neutral-300 px-3 text-sm"><Crosshair size={16} /> Usar minha localização</button>
                  <span className="text-xs text-neutral-500">ou toque no mapa para marcar (pode ser o bairro, o ateliê, o espaço cultural).</span>
                </div>
                {gpsMsg && <p className="text-xs text-neutral-600" role="status">{gpsMsg}</p>}
                <PinPicker value={geo.pin} center={cityCenter} onChange={(pt) => setGeo({ ...geo, pin: pt, source: 'pin' })} />
                {geo.pin && <p className="text-xs text-neutral-500">Ponto: {geo.pin.lat.toFixed(2)}, {geo.pin.lng.toFixed(2)} (é gravado assim, arredondado). <button type="button" onClick={() => setGeo({ consent: false, pin: null, source: 'pin' })} className="font-bold text-red-700 underline">Tirar do mapa</button></p>}
              </>}
            </section>

            {performer && (
              <section className={box}>
                <h2 className="text-lg font-black">Shows e cachê</h2>
                {member && !member.adult ? <div className="text-sm"><p>Mostrar cachê e receber pedidos de show é só para maiores de 18 anos.</p><button type="button" onClick={() => { if (confirm('Confirmar que você já tem 18 anos ou mais?')) upgrade.mutate() }} className="mt-2 font-bold underline">Já fiz 18 anos</button></div> : <>
                  <label className="flex items-center gap-2 text-sm font-semibold"><input type="checkbox" className="size-4 accent-ink" checked={f.available_for_hire} onChange={(e) => setF({ ...f, available_for_hire: e.target.checked })} /> Aceito convites para show (aparece em "Contratar show" e recebo pedidos de orçamento)</label>
                  {f.available_for_hire && <div className="grid gap-3 sm:grid-cols-3">
                    <label className="text-sm font-semibold">Cachê a partir de (R$)<input inputMode="decimal" value={f.fee_from} onChange={(e) => setF({ ...f, fee_from: e.target.value })} placeholder="800" className="field mt-1" /></label>
                    <label className="text-sm font-semibold">Até (R$, opcional)<input inputMode="decimal" value={f.fee_to} onChange={(e) => setF({ ...f, fee_to: e.target.value })} className="field mt-1" /></label>
                    <label className="text-sm font-semibold sm:col-span-3">O que inclui<input maxLength={200} value={f.fee_notes} onChange={(e) => setF({ ...f, fee_notes: e.target.value })} placeholder="Ex.: 1h30 de show, som próprio até 200 pessoas, transporte no DF" className="field mt-1" /></label>
                  </div>}
                  <p className="text-xs text-neutral-500">O valor é seu e aparece como "a partir de". Deixe em branco para "cachê sob consulta". A Daquebrada não cobra comissão.</p>
                </>}
              </section>
            )}
            {save.error && <p role="alert" className="rounded-xl bg-red-50 p-3 text-sm text-red-800">{(save.error as Error).message}</p>}
            {save.isSuccess && <p className="flex items-center gap-1 rounded bg-[#0aac23]/10 p-3 text-sm font-semibold"><Check size={16} /> Perfil salvo.{!p && ' Agora coloque foto, capa e seus links.'}</p>}
            <button className="btn-dark" disabled={save.isPending}>{p ? 'Salvar perfil' : 'Criar meu perfil'}</button>
          </form>
          <LinksEditor />
        </div>
      </Shell>
    </MemberGate>
  )
}

const toLocal = (iso: string) => new Intl.DateTimeFormat('sv-SE', { timeZone: tz, year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit' }).format(new Date(iso)).replace(' ', 'T')

export function MyShowsPage() {
  const qc = useQueryClient()
  const me = useMe().data?.data
  const q = useQuery({ queryKey: ['myshows'], queryFn: () => api<{ data: Show[] }>('/cultura/me/shows'), enabled: !!me?.profile })
  const empty = { id: 0, title: '', starts: '', venue: '', address: '', municipality_id: '', free: false, ticket_info: '', ticket_url: '' }
  const [f, setF] = useState(empty)
  const [pin, setPin] = useState<{ lat: number; lng: number } | null>(null)
  const body = () => ({ title: f.title, starts_at: `${f.starts}:00-03:00`, venue: f.venue, address: f.address || null, municipality_id: Number(f.municipality_id), lat: pin?.lat ?? null, lng: pin?.lng ?? null, free: f.free, ticket_info: f.ticket_info || null, ticket_url: f.ticket_url || null })
  const save = useMutation({ mutationFn: () => (f.id ? api(`/cultura/me/shows/${f.id}`, { method: 'PUT', body: body() }) : api('/cultura/me/shows', { method: 'POST', body: body() })), onSuccess: () => { setF(empty); setPin(null); setShowCur(null); void qc.invalidateQueries({ queryKey: ['myshows'] }) } })
  const cancel = useMutation({ mutationFn: (id: number) => api(`/cultura/me/shows/${id}/cancel`, { method: 'POST' }), onSuccess: () => void qc.invalidateQueries({ queryKey: ['myshows'] }) })
  const [showCity, setShowCity] = useState<GeoCity | null>(null)
  const [showCur, setShowCur] = useState<{ name: string; uf: string } | null>(null)
  const muni = showCity && String(showCity.id) === f.municipality_id ? showCity : null
  useEffect(() => { document.title = 'Meus shows | Cultura da Quebrada' }, [])
  return (
    <MemberGate>
      <Shell title="Meus shows">
        {!me?.profile ? <Empty title="Crie seu perfil de artista primeiro."><Link to="/painel" className="font-bold underline">Criar perfil</Link></Empty> : <>
          <form onSubmit={(e: FormEvent) => { e.preventDefault(); save.mutate() }} className="mb-6 space-y-3 rounded-3xl bg-white p-5 ring-1 ring-black/5">
            <h2 className="text-lg font-black">{f.id ? 'Editar show' : 'Divulgar show'}</h2>
            <div className="grid gap-3 sm:grid-cols-2">
              <label className="text-sm font-semibold">Nome do show<input required minLength={3} maxLength={120} value={f.title} onChange={(e) => setF({ ...f, title: e.target.value })} placeholder="Ex.: Lançamento do EP no Sesc" className="field mt-1" /></label>
              <label className="text-sm font-semibold">Quando<input required type="datetime-local" value={f.starts} onChange={(e) => setF({ ...f, starts: e.target.value })} className="field mt-1" /></label>
              <label className="text-sm font-semibold">Lugar<input required maxLength={120} value={f.venue} onChange={(e) => setF({ ...f, venue: e.target.value })} className="field mt-1" /></label>
              <label className="text-sm font-semibold">Endereço<input maxLength={160} value={f.address} onChange={(e) => setF({ ...f, address: e.target.value })} className="field mt-1" /></label>
              <CityPicker required value={f.municipality_id ? Number(f.municipality_id) : null} current={showCur ?? (me?.profile?.uf ? { name: '', uf: me.profile.uf } : null)} onChange={(id, m) => { setShowCity(m); setF({ ...f, municipality_id: id ? String(id) : '' }) }} />
              <label className="text-sm font-semibold">Ingresso (texto)<input maxLength={120} value={f.ticket_info} onChange={(e) => setF({ ...f, ticket_info: e.target.value })} placeholder="R$ 20 na porta / 1 kg de alimento" className="field mt-1" /></label>
              <label className="text-sm font-semibold">Link do ingresso (https)<input type="url" maxLength={255} value={f.ticket_url} onChange={(e) => setF({ ...f, ticket_url: e.target.value })} className="field mt-1" /></label>
              <label className="flex items-center gap-2 self-end pb-3 text-sm"><input type="checkbox" className="size-4 accent-ink" checked={f.free} onChange={(e) => setF({ ...f, free: e.target.checked })} /> Entrada grátis</label>
            </div>
            <PinPicker value={pin} center={muni?.center ? [Number(muni.center[1]), Number(muni.center[0])] : null} onChange={setPin} />
            {save.error && <p role="alert" className="rounded bg-red-50 p-2 text-sm text-red-800">{(save.error as Error).message}</p>}
            <div className="flex gap-2"><button className="btn-dark" disabled={save.isPending}>{f.id ? 'Salvar' : 'Publicar na agenda'}</button>{f.id > 0 && <button type="button" onClick={() => { setF(empty); setPin(null) }} className="btn-ghost">Cancelar edição</button>}</div>
            <p className="text-xs text-neutral-500">Mudou data ou lugar? Quem marcou "Vou" recebe o aviso.</p>
          </form>
          {q.data?.data.length === 0 && <Empty title="Nenhum show ainda." />}
          <ul className="space-y-2">{q.data?.data.map((s) => <li key={s.id} className="space-y-1"><ShowCard s={s} showArtist={false} />{s.status === 'published' && !s.past && <div className="flex gap-3 pl-2 text-sm"><button onClick={() => { setF({ id: s.id, title: s.title, starts: toLocal(s.starts_at), venue: s.venue, address: s.address ?? '', municipality_id: s.municipality_id ? String(s.municipality_id) : '', free: s.free, ticket_info: s.ticket_info ?? '', ticket_url: s.ticket_url ?? '' }); setPin(s.lat !== null && s.lng !== null ? { lat: s.lat, lng: s.lng } : null); setShowCur(s.municipality && s.uf ? { name: s.municipality, uf: s.uf } : null); window.scrollTo(0, 0) }} className="underline">Editar</button><button onClick={() => { if (confirm('Cancelar este show? Quem vai recebe o aviso.')) cancel.mutate(s.id) }} className="inline-flex items-center gap-1 text-red-700 underline"><Ban size={14} /> Cancelar</button></div>}</li>)}</ul>
        </>}
      </Shell>
    </MemberGate>
  )
}

const BSTATUS: Record<string, [string, string]> = { new: ['Novo', 'bg-[#FF2E88] text-white'], replied: ['Respondido', 'bg-brand'], accepted: ['Fechado', 'bg-[#0aac23] text-white'], declined: ['Recusado', 'bg-neutral-300'], cancelled: ['Cancelado', 'bg-neutral-300'] }

function BookingInfo({ b }: { b: Booking }) {
  return (
    <>
      <p className="flex flex-wrap items-center gap-2"><span className={`rounded px-2 py-0.5 text-xs font-bold ${BSTATUS[b.status][1]}`}>{BSTATUS[b.status][0]}</span><b>{b.event_type_label}</b><span className="text-sm text-neutral-600">{new Date(`${b.event_date}T12:00:00`).toLocaleDateString('pt-BR')} · {b.municipality}{b.venue && ` · ${b.venue}`}</span></p>
      <p className="text-sm text-neutral-600">{b.audience && `${b.audience} pessoas · `}{b.duration_min && `${b.duration_min} min · `}{b.budget_cents !== null && `pode pagar ${brl(b.budget_cents)}`}</p>
      <p className="whitespace-pre-line text-sm">{b.message}</p>
    </>
  )
}

export function ReceivedBookingsPage() {
  const qc = useQueryClient()
  const me = useMe().data?.data
  const q = useQuery({ queryKey: ['received'], queryFn: () => api<{ data: Booking[] }>('/cultura/me/bookings/received'), enabled: !!me?.profile })
  const [reply, setReply] = useState<Record<number, { text: string; quote: string }>>({})
  const send = useMutation({ mutationFn: ({ id, status }: { id: number; status: string }) => api(`/cultura/me/bookings/${id}/reply`, { method: 'POST', body: { status, reply: reply[id]?.text ?? '', quote_cents: parseMoney(reply[id]?.quote ?? '') } }), onSuccess: () => { void qc.invalidateQueries({ queryKey: ['received'] }); void qc.invalidateQueries({ queryKey: ['cme'] }) } })
  const read = useMutation({ mutationFn: (id: number) => api(`/cultura/me/bookings/${id}/read`, { method: 'POST' }) })
  useEffect(() => { document.title = 'Pedidos de show | Cultura da Quebrada' }, [])
  return (
    <MemberGate>
      <Shell title="Pedidos de show recebidos">
        {!me?.profile ? <Empty title="Crie seu perfil de artista para receber pedidos." /> : q.data?.data.length === 0 ? <Empty title="Nenhum pedido ainda.">Marque "Aceito convites" no perfil e informe seu cachê "a partir de".</Empty> : (
          <ul className="space-y-3">{q.data?.data.map((b) => (
            <li key={b.id} className={`space-y-2 rounded-2xl bg-white p-4 ring-1 ${b.read ? 'ring-black/5' : 'ring-ink'}`} onMouseEnter={() => !b.read && read.mutate(b.id)}>
              <BookingInfo b={b} />
              {b.contact && <p className="flex flex-wrap gap-3 rounded-xl bg-mist p-2 text-sm"><b>{b.contact.name}</b>{b.contact.phone && <a href={`https://wa.me/${b.contact.phone.length <= 11 ? '55' + b.contact.phone : b.contact.phone}`} target="_blank" rel="noopener noreferrer" className="font-semibold text-[#128C7E] underline">WhatsApp {b.contact.phone}</a>}{b.contact.email && <a href={`mailto:${b.contact.email}`} className="underline">{b.contact.email}</a>}</p>}
              {b.reply ? <p className="rounded-xl bg-brand/30 p-2 text-sm"><b>Sua resposta:</b> {b.reply}{b.quote_cents !== null && ` · ${brl(b.quote_cents)}`}</p> : b.status !== 'cancelled' && (
                <div className="space-y-2">
                  <textarea rows={2} maxLength={2000} value={reply[b.id]?.text ?? ''} onChange={(e) => setReply({ ...reply, [b.id]: { quote: reply[b.id]?.quote ?? '', text: e.target.value } })} placeholder="Resposta (horário, som, transporte, forma de pagamento…)" aria-label="Resposta" className="field min-h-16 py-2" />
                  <div className="flex flex-wrap items-center gap-2"><input inputMode="decimal" value={reply[b.id]?.quote ?? ''} onChange={(e) => setReply({ ...reply, [b.id]: { text: reply[b.id]?.text ?? '', quote: e.target.value } })} placeholder="Valor proposto (R$)" aria-label="Valor proposto" className="field min-h-10 w-44" />
                    <button onClick={() => send.mutate({ id: b.id, status: 'accepted' })} disabled={!reply[b.id]?.text} className="btn-primary min-h-10 px-3 text-sm">Topo / proposta</button>
                    <button onClick={() => send.mutate({ id: b.id, status: 'replied' })} disabled={!reply[b.id]?.text} className="btn-ghost min-h-10 border border-neutral-300 px-3 text-sm">Só responder</button>
                    <button onClick={() => send.mutate({ id: b.id, status: 'declined' })} disabled={!reply[b.id]?.text} className="btn-ghost min-h-10 px-3 text-sm text-red-700">Recusar</button></div>
                </div>
              )}
            </li>
          ))}</ul>
        )}
        {send.error && <p role="alert" className="mt-2 rounded bg-red-50 p-2 text-sm text-red-800">{(send.error as Error).message}</p>}
      </Shell>
    </MemberGate>
  )
}

export function SentBookingsPage() {
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['sent'], queryFn: () => api<{ data: Booking[] }>('/cultura/me/bookings/sent') })
  const cancel = useMutation({ mutationFn: (id: number) => api(`/cultura/me/bookings/${id}/cancel`, { method: 'POST' }), onSuccess: () => void qc.invalidateQueries({ queryKey: ['sent'] }) })
  useEffect(() => { document.title = 'Pedidos que fiz | Cultura da Quebrada' }, [])
  return (
    <MemberGate>
      <Shell title="Pedidos de show que fiz">
        {q.data?.data.length === 0 && <Empty title="Você ainda não pediu orçamento.">Ache artistas em <Link to="/artistas?hire=1" className="font-bold underline">Contratar show</Link>.</Empty>}
        <ul className="space-y-3">{q.data?.data.map((b) => (
          <li key={b.id} className="space-y-2 rounded-2xl bg-white p-4 ring-1 ring-black/5">
            {b.artist && <Link to={b.artist.url_path} className="font-black hover:underline">{b.artist.name}</Link>}
            <BookingInfo b={b} />
            {b.reply && <p className="rounded-xl bg-brand/30 p-2 text-sm"><b>Resposta:</b> {b.reply}{b.quote_cents !== null && <> · <b>{brl(b.quote_cents)}</b></>}</p>}
            {['new', 'replied'].includes(b.status) && <button onClick={() => cancel.mutate(b.id)} className="text-sm text-red-700 underline">Cancelar pedido</button>}
          </li>
        ))}</ul>
      </Shell>
    </MemberGate>
  )
}

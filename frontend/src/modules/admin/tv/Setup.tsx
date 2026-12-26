import { useState, type ReactNode } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Pencil, Plus } from 'lucide-react'
import { api } from '@/services/api'
import { ErrorState, Loading } from '@/components/States'
import { box, danger, Field, input, plain, primary } from '@/modules/admin/botecos'
import { A, at, CategorySelect, DeleteButton, ImageField, line, Order, ProgramPicker, send, soft, sub, useAct, type Overview } from './shared'
import { VideoService } from './Uploads'

const Check = ({ label, on, set }: { label: string; on: boolean; set: (v: boolean) => void }) => <label className="flex items-center gap-2 text-sm font-semibold"><input type="checkbox" checked={on} onChange={(e) => set(e.target.checked)} /> {label}</label>
const Buttons = ({ busy, onCancel }: { busy: boolean; onCancel: () => void }) => <div className="flex gap-2 sm:col-span-2"><button disabled={busy} className={primary}>{busy ? 'Salvando…' : 'Salvar'}</button><button type="button" onClick={onCancel} className={plain}>Cancelar</button></div>
const off = <span className="rounded bg-neutral-100 px-1.5 py-0.5 text-[11px] font-bold dark:bg-neutral-800">Desligado</span>

// ------------------------------------------------------------------ canais e categorias

interface Channel { id: number; parent_id: number | null; slug: string; name: string; description: string | null; icon: string; in_menu: boolean; active: boolean; image: string | null; programs: number }

export function Channels({ d }: { d: Overview }) {
  const r = useQuery({ queryKey: ['tv-admin', 'canais'], queryFn: () => api<{ data: Channel[] }>(`${A}/canais`) })
  const [open, setOpen] = useState<number | 'new' | `in${number}` | null>(null)
  if (r.isLoading) return <Loading />
  if (r.error) return <ErrorState error={r.error} />
  const all = r.data!.data, tops = all.filter((c) => !c.parent_id)
  const item = (c: Channel, list: Channel[], i: number) => (
    <>
      <div className="flex flex-wrap items-center gap-2 text-sm">
        <div className="min-w-0 flex-1 basis-48"><p className="font-semibold">{c.name} {!c.active && off}</p><p className={soft}>{[c.parent_id ? null : `/${c.slug}`, `${c.programs} programa(s)`, !c.parent_id && !c.in_menu && c.active ? 'fora do menu' : null].filter(Boolean).join(' · ')}</p></div>
        <Order ids={list.map((x) => x.id)} i={i} path="canais/ordem" name={c.name} />
        <button onClick={() => setOpen(open === c.id ? null : c.id)} aria-expanded={open === c.id} className={plain}><Pencil size={14} /> {open === c.id ? 'Fechar' : 'Editar'}</button>
        <Remove c={c} others={list.filter((x) => x.id !== c.id)} />
      </div>
      {open === c.id && <div className="mt-3 space-y-3"><ChannelForm d={d} c={c} onDone={() => setOpen(null)} />{!c.parent_id && <ImageField type="canal" id={c.id} url={c.image} label="Imagem de fundo do canal (opcional)" hint="Deitada (16:9), a partir de 1920 × 1080." />}</div>}
    </>
  )
  return (
    <div className={box}>
      <div className="mb-3 flex flex-wrap items-center gap-2"><p className={`${soft} min-w-0 flex-1 basis-64`}>Os canais formam o menu do site. As categorias viram filtros dentro de cada canal. O endereço do canal não muda quando o nome muda.</p><button onClick={() => setOpen('new')} className={primary}><Plus size={14} /> Novo canal</button></div>
      {open === 'new' && <ChannelForm d={d} onDone={() => setOpen(null)} />}
      <ul className="space-y-3">{tops.map((c, i) => {
        const kids = all.filter((x) => x.parent_id === c.id)
        return (
          <li key={c.id} className="rounded-lg p-3 ring-1 ring-black/10 dark:ring-white/10">
            {item(c, tops, i)}
            <ul className={`mt-2 border-t border-black/5 pl-4 dark:border-white/10 ${line}`}>{kids.map((x, k) => <li key={x.id} className="py-2">{item(x, kids, k)}</li>)}</ul>
            {open === `in${c.id}` ? <div className="pl-4"><ChannelForm d={d} parent={c} onDone={() => setOpen(null)} /></div> : <button onClick={() => setOpen(`in${c.id}`)} className={`${plain} ml-4 mt-2`}><Plus size={14} /> Nova categoria em {c.name}</button>}
          </li>
        )
      })}</ul>
    </div>
  )
}

function ChannelForm({ d, c, parent, onDone }: { d: Overview; c?: Channel; parent?: Channel; onDone: () => void }) {
  const child = !!parent || !!c?.parent_id
  const [f, setF] = useState({ name: c?.name ?? '', description: c?.description ?? '', icon: c?.icon ?? parent?.icon ?? 'tv', in_menu: c?.in_menu ?? true, active: c?.active ?? true })
  const m = useAct(() => send(c ? `canais/${c.id}` : 'canais', c ? 'PUT' : 'POST', { ...f, description: f.description || null, ...(c ? {} : { parent_id: parent?.id ?? null }) }), onDone)
  return (
    <form onSubmit={(e) => { e.preventDefault(); m.mutate(undefined) }} className={`${sub} mb-3 grid gap-3 sm:grid-cols-2`}>
      <Field label={child ? 'Nome da categoria' : 'Nome do canal'}><input required minLength={2} maxLength={60} value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} className={input} /></Field>
      {!child && <Field label="Ícone"><select value={f.icon} onChange={(e) => setF({ ...f, icon: e.target.value })} className={input}>{d.lists.icons.map((k) => <option key={k} value={k}>{ICON[k] ?? k}</option>)}</select></Field>}
      {!child && <Field label="Descrição" className="sm:col-span-2"><textarea rows={2} maxLength={300} value={f.description} onChange={(e) => setF({ ...f, description: e.target.value })} className={input} /></Field>}
      <div className="flex flex-wrap gap-4 sm:col-span-2">{!child && <Check label="Mostrar no menu" on={f.in_menu} set={(v) => setF({ ...f, in_menu: v })} />}<Check label="Ligado" on={f.active} set={(v) => setF({ ...f, active: v })} />{c && !f.active && <span className={soft}>{child ? 'A categoria some dos filtros.' : 'O canal e os programas dele saem do site até você ligar de novo.'}</span>}</div>
      {m.error && <div className="sm:col-span-2"><ErrorState error={m.error} /></div>}
      <Buttons busy={m.isPending} onCancel={onDone} />
    </form>
  )
}
const ICON: Record<string, string> = { tv: 'Televisão', newspaper: 'Jornal', music: 'Música', party: 'Festa', mountain: 'Montanha', utensils: 'Talheres', shirt: 'Roupa', mic: 'Microfone', film: 'Filme', trophy: 'Troféu', heart: 'Coração', book: 'Livro', star: 'Estrela', users: 'Pessoas', camera: 'Câmera', store: 'Loja' }

/** Excluir com segurança: se há programas, a pessoa escolhe para onde eles vão. */
function Remove({ c, others }: { c: Channel; others: Channel[] }) {
  const [to, setTo] = useState(''); const [open, setOpen] = useState(false)
  const m = useAct((v: number | null) => send(`canais/${c.id}`, 'DELETE', { move_to: v }))
  if (!c.programs) return <span><DeleteButton busy={m.isPending} onYes={() => m.mutate(null)} />{m.error && <ErrorState error={m.error} />}</span>
  if (!open) return <button onClick={() => setOpen(true)} className={danger}>Excluir</button>
  return (
    <form onSubmit={(e) => { e.preventDefault(); m.mutate(Number(to)) }} className="flex w-full flex-wrap items-center gap-2 text-sm">
      <span>Levar {c.programs} programa(s) para</span><select required value={to} onChange={(e) => setTo(e.target.value)} aria-label="Destino dos programas" className={`${input} !w-auto`}><option value="">Escolha</option>{others.map((x) => <option key={x.id} value={x.id}>{x.name}</option>)}</select>
      <button disabled={m.isPending || !others.length} className={danger}>Mover e excluir</button><button type="button" onClick={() => setOpen(false)} className={plain}>Cancelar</button>{m.error && <ErrorState error={m.error} />}
    </form>
  )
}

// ------------------------------------------------------------------ banners

interface Banner { id: number; title: string; subtitle: string | null; program_id: number | null; program: string | null; active: boolean; image: string | null; starts_at: string | null; ends_at: string | null; showing: boolean }

export function Banners() {
  const r = useQuery({ queryKey: ['tv-admin', 'banners'], queryFn: () => api<{ data: Banner[] }>(`${A}/banners`) })
  const [open, setOpen] = useState<number | 'new' | null>(null)
  const del = useAct((id: number) => send(`banners/${id}`, 'DELETE'))
  if (r.isLoading) return <Loading />
  if (r.error) return <ErrorState error={r.error} />
  const rows = r.data!.data
  return (
    <div className={box}>
      <div className="mb-3 flex flex-wrap items-center gap-2"><p className={`${soft} min-w-0 flex-1 basis-64`}>Destaques grandes no topo do início. Sem nenhum no ar, o site mostra a abertura da TV.</p><button onClick={() => setOpen('new')} className={primary}><Plus size={14} /> Novo banner</button></div>
      {open === 'new' && <BannerForm onDone={(id) => setOpen(id ?? null)} />}
      {del.error && <ErrorState error={del.error} />}
      {!rows.length && open !== 'new' && <p className="text-sm text-neutral-500">Nenhum banner cadastrado.</p>}
      <ul className={line}>{rows.map((b, i) => (
        <li key={b.id} className="py-3 text-sm">
          <div className="flex flex-wrap items-center gap-3">
            {b.image ? <img src={b.image} alt="" className="aspect-video w-24 rounded object-cover" /> : <span className="aspect-video w-24 rounded bg-neutral-100 dark:bg-neutral-800" />}
            <div className="min-w-0 flex-1 basis-48"><p className="font-semibold">{b.title} <span className={`rounded px-1.5 py-0.5 text-[11px] font-bold ${b.showing ? 'bg-green-700 text-white' : 'bg-neutral-100 dark:bg-neutral-800'}`}>{b.showing ? 'No ar' : !b.image ? 'Falta a imagem' : !b.active ? 'Desligado' : 'Fora do período'}</span></p><p className={soft}>{[b.program ? `leva para ${b.program}` : 'sem programa ligado', b.starts_at && `de ${at(b.starts_at)}`, b.ends_at && `até ${at(b.ends_at)}`].filter(Boolean).join(' · ')}</p></div>
            <Order ids={rows.map((x) => x.id)} i={i} path="banners/ordem" name={b.title} />
            <button onClick={() => setOpen(open === b.id ? null : b.id)} aria-expanded={open === b.id} className={plain}><Pencil size={14} /> {open === b.id ? 'Fechar' : 'Editar'}</button><DeleteButton busy={del.isPending} onYes={() => del.mutate(b.id)} />
          </div>
          {open === b.id && <div className="mt-3 space-y-3"><ImageField type="banner" id={b.id} url={b.image} label="Imagem" hint="Deitada (16:9), a partir de 1920 × 1080, com o assunto do lado direito: o texto fica na esquerda." /><BannerForm b={b} onDone={() => setOpen(null)} /></div>}
        </li>
      ))}</ul>
    </div>
  )
}

function BannerForm({ b, onDone }: { b?: Banner; onDone: (id?: number) => void }) {
  const [f, setF] = useState({ title: b?.title ?? '', subtitle: b?.subtitle ?? '', program_id: b?.program_id ?? null, starts_at: b?.starts_at ?? '', ends_at: b?.ends_at ?? '', active: b?.active ?? true })
  const [name, setName] = useState(b?.program ?? null)
  const m = useAct(() => send<{ data: { id: number } }>(b ? `banners/${b.id}` : 'banners', b ? 'PUT' : 'POST', { ...f, subtitle: f.subtitle || null, starts_at: f.starts_at || null, ends_at: f.ends_at || null }), (r) => onDone(b ? undefined : r.data.id))
  return (
    <form onSubmit={(e) => { e.preventDefault(); m.mutate(undefined) }} className={`${sub} grid gap-3 sm:grid-cols-2`}>
      <Field label="Título"><input required minLength={2} maxLength={120} value={f.title} onChange={(e) => setF({ ...f, title: e.target.value })} className={input} /></Field>
      <div className="text-sm"><p className="mb-1 font-semibold">Programa (opcional)</p><ProgramPicker value={f.program_id} name={name} onPick={(p) => { setName(p?.title ?? null); setF({ ...f, program_id: p?.id ?? null }) }} /><p className={`mt-1 ${soft}`}>É ele que abre no botão “Assistir”.</p></div>
      <Field label="Texto (opcional)" className="sm:col-span-2"><input maxLength={240} value={f.subtitle} onChange={(e) => setF({ ...f, subtitle: e.target.value })} className={input} /></Field>
      <Field label="Entra no ar em (opcional)"><input type="datetime-local" value={f.starts_at} onChange={(e) => setF({ ...f, starts_at: e.target.value })} className={input} /></Field>
      <Field label="Sai do ar em (opcional)"><input type="datetime-local" value={f.ends_at} onChange={(e) => setF({ ...f, ends_at: e.target.value })} className={input} /></Field>
      <Check label="Ligado" on={f.active} set={(v) => setF({ ...f, active: v })} />
      {m.error && <div className="sm:col-span-2"><ErrorState error={m.error} /></div>}
      {!b && <p className={`${soft} sm:col-span-2`}>Depois de salvar, envie a imagem.</p>}
      <Buttons busy={m.isPending} onCancel={() => onDone()} />
    </form>
  )
}

// ------------------------------------------------------------------ blocos do início

interface Block { id: number; type: string; type_label: string; title: string; category_id: number | null; category: string | null; items: number; active: boolean }

export function Blocks({ d }: { d: Overview }) {
  const r = useQuery({ queryKey: ['tv-admin', 'blocos'], queryFn: () => api<{ data: Block[] }>(`${A}/blocos`) })
  const [open, setOpen] = useState<number | 'new' | null>(null)
  const del = useAct((id: number) => send(`blocos/${id}`, 'DELETE'))
  if (r.isLoading) return <Loading />
  if (r.error) return <ErrorState error={r.error} />
  const rows = r.data!.data
  return (
    <div className={box}>
      <div className="mb-3 flex flex-wrap items-center gap-2"><p className={`${soft} min-w-0 flex-1 basis-64`}>As fileiras do início, na ordem em que aparecem. Fileira sem programa no ar não é mostrada.</p><button onClick={() => setOpen('new')} className={primary}><Plus size={14} /> Nova fileira</button></div>
      {open === 'new' && <BlockForm d={d} used={rows.map((b) => b.type)} onDone={() => setOpen(null)} />}
      {del.error && <ErrorState error={del.error} />}
      <ul className={line}>{rows.map((b, i) => (
        <li key={b.id} className="py-3 text-sm">
          <div className="flex flex-wrap items-center gap-2">
            <div className="min-w-0 flex-1 basis-48"><p className="font-semibold">{b.title} {!b.active && off}</p><p className={soft}>{[b.type_label, b.category, !['hero', 'live'].includes(b.type) && `até ${b.items} programas`].filter(Boolean).join(' · ')}</p></div>
            <Order ids={rows.map((x) => x.id)} i={i} path="blocos/ordem" name={b.title} />
            <button onClick={() => setOpen(open === b.id ? null : b.id)} aria-expanded={open === b.id} className={plain}><Pencil size={14} /> {open === b.id ? 'Fechar' : 'Editar'}</button><DeleteButton busy={del.isPending} onYes={() => del.mutate(b.id)} />
          </div>
          {open === b.id && <div className="mt-3"><BlockForm d={d} b={b} used={[]} onDone={() => setOpen(null)} /></div>}
        </li>
      ))}</ul>
    </div>
  )
}

function BlockForm({ d, b, used, onDone }: { d: Overview; b?: Block; used: string[]; onDone: () => void }) {
  const [f, setF] = useState({ type: b?.type ?? 'category', title: b?.title ?? '', category_id: b?.category_id ?? null, items: String(b?.items ?? 12), active: b?.active ?? true })
  const m = useAct(() => send(b ? `blocos/${b.id}` : 'blocos', b ? 'PUT' : 'POST', { ...(b ? {} : { type: f.type }), title: f.title, category_id: f.category_id, items: Number(f.items), active: f.active }), onDone)
  return (
    <form onSubmit={(e) => { e.preventDefault(); m.mutate(undefined) }} className={`${sub} mb-3 grid gap-3 sm:grid-cols-2`}>
      {!b && <Field label="O que mostrar"><select value={f.type} onChange={(e) => setF({ ...f, type: e.target.value })} className={input}>{Object.entries(d.lists.blocks).filter(([k]) => !['hero', 'live'].includes(k) || !used.includes(k)).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select></Field>}
      <Field label="Título da fileira"><input required minLength={2} maxLength={80} value={f.title} onChange={(e) => setF({ ...f, title: e.target.value })} className={input} /></Field>
      {f.type === 'category' && <Field label="Canal ou categoria"><CategorySelect required channels={d.lists.channels} value={f.category_id} onChange={(v) => setF({ ...f, category_id: v })} empty="Escolha" /></Field>}
      {!['hero', 'live'].includes(f.type) && <Field label="Quantos programas"><input type="number" required min={3} max={30} value={f.items} onChange={(e) => setF({ ...f, items: e.target.value })} className={input} /></Field>}
      <Check label="Ligada" on={f.active} set={(v) => setF({ ...f, active: v })} />
      {m.error && <div className="sm:col-span-2"><ErrorState error={m.error} /></div>}
      <Buttons busy={m.isPending} onCancel={onDone} />
    </form>
  )
}

// ------------------------------------------------------------------ pessoas

interface Person { id: number; name: string; bio: string | null; photo: string | null; programs: number }

export function People({ d }: { d: Overview }) {
  const r = useQuery({ queryKey: ['tv-admin', 'pessoas'], queryFn: () => api<{ data: Person[] }>(`${A}/pessoas`) })
  const [open, setOpen] = useState<number | 'new' | null>(null); const [q, setQ] = useState('')
  const del = useAct((id: number) => send(`pessoas/${id}`, 'DELETE'))
  if (r.isLoading) return <Loading />
  if (r.error) return <ErrorState error={r.error} />
  const rows = r.data!.data.filter((x) => x.name.toLowerCase().includes(q.trim().toLowerCase()))
  return (
    <div className={box}>
      <div className="mb-3 flex flex-wrap items-center gap-2"><input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Buscar pessoa" aria-label="Buscar pessoa" className={`${input} max-w-xs`} /><button onClick={() => setOpen('new')} className={`${primary} ml-auto`}><Plus size={14} /> Nova pessoa</button></div>
      {open === 'new' && <PersonForm onDone={() => setOpen(null)} />}
      {del.error && <ErrorState error={del.error} />}
      {!rows.length && <p className="text-sm text-neutral-500">Ninguém por aqui.</p>}
      <ul className={line}>{rows.map((x) => (
        <li key={x.id} className="py-3 text-sm">
          <div className="flex flex-wrap items-center gap-3">{x.photo ? <img src={x.photo} alt="" className="size-10 rounded-full object-cover" /> : <span aria-hidden className="grid size-10 place-items-center rounded-full bg-neutral-100 font-bold dark:bg-neutral-800">{x.name.charAt(0)}</span>}
            <div className="min-w-0 flex-1"><p className="font-semibold">{x.name}</p><p className={soft}>{[`${x.programs} programa(s)`, x.bio].filter(Boolean).join(' · ')}</p></div>
            {d.sees_all && <><button onClick={() => setOpen(open === x.id ? null : x.id)} aria-expanded={open === x.id} className={plain}><Pencil size={14} /> {open === x.id ? 'Fechar' : 'Editar'}</button>{!x.programs && <DeleteButton busy={del.isPending} onYes={() => del.mutate(x.id)} />}</>}</div>
          {open === x.id && <div className="mt-3 space-y-3"><PersonForm x={x} onDone={() => setOpen(null)} /><ImageField type="pessoa" id={x.id} url={x.photo} label="Foto (opcional)" /></div>}
        </li>
      ))}</ul>
    </div>
  )
}

function PersonForm({ x, onDone }: { x?: Person; onDone: () => void }) {
  const [f, setF] = useState({ name: x?.name ?? '', bio: x?.bio ?? '' })
  const m = useAct(() => send(x ? `pessoas/${x.id}` : 'pessoas', x ? 'PUT' : 'POST', { name: f.name, bio: f.bio || null }), onDone)
  return (
    <form onSubmit={(e) => { e.preventDefault(); m.mutate(undefined) }} className={`${sub} mb-3 grid gap-3 sm:grid-cols-2`}>
      <Field label="Nome"><input required minLength={2} maxLength={100} value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} className={input} /></Field><Field label="Quem é (opcional)"><input maxLength={600} value={f.bio} onChange={(e) => setF({ ...f, bio: e.target.value })} className={input} /></Field>
      {m.error && <div className="sm:col-span-2"><ErrorState error={m.error} /></div>}<Buttons busy={m.isPending} onCancel={onDone} />
    </form>
  )
}

// ------------------------------------------------------------------ equipe

interface Member { id: number; name: string; email: string; roles: string[]; programs: number }
const ROLE: Record<string, [string, string]> = { tv_editor: ['Editor', 'Cadastra e publica programas, monta a grade e vê a audiência.'], tv_contributor: ['Colaborador', 'Cadastra os próprios programas e envia para aprovação.'] }

export function Team() {
  const r = useQuery({ queryKey: ['tv-admin', 'equipe'], queryFn: () => api<{ data: Member[] }>(`${A}/equipe`) })
  const [email, setEmail] = useState(''); const [role, setRole] = useState('tv_contributor')
  const add = useAct((v: { email: string; role: string }) => send('equipe', 'POST', v), () => setEmail(''))
  const del = useAct((id: number) => send(`equipe/${id}`, 'DELETE'))
  if (r.isLoading) return <Loading />
  if (r.error) return <ErrorState error={r.error} />
  return (
    <div className={box}>
      <form onSubmit={(e) => { e.preventDefault(); add.mutate({ email, role }) }} className={`${sub} mb-3 flex flex-wrap items-end gap-3`}>
        <Field label="E-mail da pessoa"><input type="email" required maxLength={190} value={email} onChange={(e) => setEmail(e.target.value)} className={input} /></Field>
        <Field label="Papel"><select value={role} onChange={(e) => setRole(e.target.value)} className={input}>{Object.entries(ROLE).map(([k, [l]]) => <option key={k} value={k}>{l}</option>)}</select></Field>
        <button disabled={add.isPending} className={primary}>Incluir na equipe</button><p className={`w-full ${soft}`}>{ROLE[role]![1]} A pessoa precisa ter entrado uma vez na Daquebrada com este e-mail.</p>
      </form>
      {(add.error ?? del.error) && <ErrorState error={(add.error ?? del.error)!} />}
      {!r.data!.data.length && <p className="text-sm text-neutral-500">Só os superadministradores cuidam da TV por enquanto.</p>}
      <ul className={line}>{r.data!.data.map((u) => <li key={u.id} className="flex flex-wrap items-center gap-2 py-3 text-sm"><div className="min-w-0 flex-1"><p className="font-semibold">{u.name}</p><p className={soft}>{u.email} · {u.programs} programa(s)</p></div>{u.roles.map((k) => <b key={k}>{ROLE[k]?.[0]}</b>)}<DeleteButton label="Tirar" ask="Tirar da equipe?" busy={del.isPending} onYes={() => del.mutate(u.id)} /></li>)}</ul>
    </div>
  )
}

// ------------------------------------------------------------------ configurações

interface Conf { slogan: string; timezone: string; require_approval: boolean; editors_publish: boolean; editors_approve: boolean; contributors_upload: boolean; upload_max_gb: number; media_hosts: string[]; youtube_check: boolean }
const ZONES: [string, string][] = [['America/Sao_Paulo', 'Brasília'], ['America/Noronha', 'Fernando de Noronha'], ['America/Manaus', 'Manaus'], ['America/Cuiaba', 'Cuiabá'], ['America/Campo_Grande', 'Campo Grande'], ['America/Porto_Velho', 'Porto Velho'], ['America/Boa_Vista', 'Boa Vista'], ['America/Rio_Branco', 'Rio Branco']]

export function Settings() {
  const r = useQuery({ queryKey: ['tv-admin', 'configuracoes'], queryFn: () => api<{ data: Conf }>(`${A}/configuracoes`) })
  if (r.isLoading) return <Loading />
  if (r.error) return <ErrorState error={r.error} />
  return <div className="space-y-4"><SettingsForm c={r.data!.data} /><VideoService /></div>
}
function SettingsForm({ c }: { c: Conf }) {
  const [f, setF] = useState({ ...c, hosts: c.media_hosts.join('\n') })
  const m = useAct(() => send('configuracoes', 'PUT', { slogan: f.slogan, timezone: f.timezone, require_approval: f.require_approval, editors_publish: f.editors_publish, editors_approve: f.editors_approve, contributors_upload: f.contributors_upload, upload_max_gb: Number(f.upload_max_gb), media_hosts: f.hosts.split(/[\s,]+/).filter(Boolean) }))
  const Rule = ({ children }: { children: ReactNode }) => <div className="space-y-1">{children}</div>
  return (
    <form onSubmit={(e) => { e.preventDefault(); m.mutate(undefined) }} className={`${box} max-w-3xl space-y-4`}>
      <div className="grid gap-3 sm:grid-cols-2"><Field label="Frase da TV"><input required minLength={2} maxLength={120} value={f.slogan} onChange={(e) => setF({ ...f, slogan: e.target.value })} className={input} /></Field>
        <Field label="Fuso da programação"><select value={f.timezone} onChange={(e) => setF({ ...f, timezone: e.target.value })} className={input}>{(ZONES.some(([k]) => k === f.timezone) ? ZONES : [...ZONES, [f.timezone, f.timezone] as [string, string]]).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select></Field></div>
      <Rule><Check label="Colaborador precisa de aprovação para publicar" on={f.require_approval} set={(v) => setF({ ...f, require_approval: v })} /></Rule>
      <Rule><Check label="Editor pode publicar os programas da equipe" on={f.editors_publish} set={(v) => setF({ ...f, editors_publish: v })} /></Rule>
      <Rule><Check label="Editor também aprova o que o colaborador envia" on={f.editors_approve} set={(v) => setF({ ...f, editors_approve: v })} /><p className={soft}>Desligado, só o superadministrador aprova.</p></Rule>
      <Rule><Check label="Colaborador pode enviar arquivo de vídeo" on={f.contributors_upload} set={(v) => setF({ ...f, contributors_upload: v })} /><p className={soft}>Cada vídeo enviado gera custo no serviço de vídeo.</p></Rule>
      <Field label="Tamanho máximo de cada arquivo, em GB" className="max-w-xs"><input type="number" required min={1} max={100} value={f.upload_max_gb} onChange={(e) => setF({ ...f, upload_max_gb: Number(e.target.value) })} className={input} /></Field>
      <Field label="Domínios liberados para arquivos MP4 e listas HLS" hint="Um por linha, como videos.exemplo.com.br. Vale para os subdomínios. O vídeo vai direto dessa fonte para quem assiste, sem passar pelo nosso servidor, e ela precisa permitir acesso de outros sites (CORS) para HLS. YouTube já é aceito."><textarea rows={4} value={f.hosts} onChange={(e) => setF({ ...f, hosts: e.target.value })} className={input} /></Field>
      <p className="text-sm">Conferência automática de sinal do YouTube: <b>{c.youtube_check ? 'ligada' : 'desligada'}</b>.{!c.youtube_check && ' Precisa da chave da API do YouTube no servidor (YOUTUBE_API_KEY).'}</p>
      {m.error && <ErrorState error={m.error} />}
      <div className="flex items-center gap-3"><button disabled={m.isPending} className={primary}>{m.isPending ? 'Salvando…' : 'Salvar configurações'}</button>{m.isSuccess && !m.isPending && <span role="status" className="text-sm">Salvo.</span>}</div>
    </form>
  )
}

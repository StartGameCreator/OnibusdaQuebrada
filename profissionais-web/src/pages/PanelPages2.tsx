import { useEffect, useState, type FormEvent } from 'react'
import { Link } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { BadgeCheck, CalendarX, Check, Clock, CreditCard, FileUp, ImagePlus, Pencil, Plus, ShieldCheck, Trash2, X } from 'lucide-react'
import { api, apiUpload } from '@/services/api'
import { Empty, ErrorNote, Field } from '@/components/Bits'
import { Photo } from '@/components/Photo'
import { UploadButton } from '@/components/Upload'
import { brl, moneyInput, parseMoney, useCatalog, useMe, when, WEEKDAYS } from '@/lib'
import { Shell, card } from './PanelPages'
import type { Billing, Order, Plan, Service } from '@/types'

const emptyService = { id: 0, title: '', description: '', pro_category_id: '', price: '', price_type: 'fixed', unit: 'servico', duration_minutes: '', bookable: false, is_active: true }

export function ServicesPage() {
  const c = useCatalog()
  const qc = useQueryClient()
  const me = useMe().data?.data
  const q = useQuery({ queryKey: ['my-services'], queryFn: () => api<{ data: Service[] }>('/profissionais/me/services') })
  const [f, setF] = useState(emptyService)
  const mine = c?.areas.flatMap((a) => a.children).filter((s) => me?.profile?.categories.includes(s.id)) ?? []
  const save = useMutation({
    mutationFn: () => { const body = { title: f.title, description: f.description || null, pro_category_id: f.pro_category_id ? Number(f.pro_category_id) : null, price_cents: parseMoney(f.price), price_type: f.price_type, unit: f.unit, duration_minutes: f.duration_minutes ? Number(f.duration_minutes) : null, bookable: f.bookable, is_active: f.is_active }
      return f.id ? api(`/profissionais/me/services/${f.id}`, { method: 'PUT', body }) : api('/profissionais/me/services', { method: 'POST', body }) },
    onSuccess: () => { setF(emptyService); void qc.invalidateQueries({ queryKey: ['my-services'] }) },
  })
  const del = useMutation({ mutationFn: (id: number) => api(`/profissionais/me/services/${id}`, { method: 'DELETE' }), onSuccess: () => qc.invalidateQueries({ queryKey: ['my-services'] }) })
  return (
    <Shell title="Serviços com preço">
      <p className="mb-4 max-w-2xl text-sm text-neutral-600">Publique serviços com preço para o cliente contratar sem esperar orçamento. Com duração definida, você pode deixar a <b>agenda online</b> e o cliente escolhe o horário livre (veja a aba Agenda).</p>
      <form onSubmit={(e: FormEvent) => { e.preventDefault(); save.mutate() }} className={`${card} mb-5 space-y-3`}>
        <h2 className="text-lg font-black">{f.id ? 'Editar serviço' : 'Novo serviço'}</h2>
        <div className="grid gap-3 sm:grid-cols-2">
          <Field label="Nome do serviço *"><input required minLength={3} maxLength={100} value={f.title} onChange={(e) => setF({ ...f, title: e.target.value })} placeholder="Ex.: Instalação de chuveiro" className="field" /></Field>
          <Field label="Área"><select value={f.pro_category_id} onChange={(e) => setF({ ...f, pro_category_id: e.target.value })} className="field"><option value="">—</option>{mine.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</select></Field>
          <Field label="O que está incluso" className="sm:col-span-2"><textarea maxLength={600} rows={2} value={f.description} onChange={(e) => setF({ ...f, description: e.target.value })} className="field min-h-16 py-2" /></Field>
          <Field label="Preço *"><div className="flex gap-2"><select value={f.price_type} onChange={(e) => setF({ ...f, price_type: e.target.value })} className="field w-36"><option value="fixed">Fechado</option><option value="from">A partir de</option></select><input required inputMode="decimal" value={f.price} onChange={(e) => setF({ ...f, price: e.target.value })} placeholder="R$" className="field" /></div></Field>
          <Field label="Cobrança"><select value={f.unit} onChange={(e) => setF({ ...f, unit: e.target.value })} className="field">{c && Object.entries(c.units).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></Field>
          <Field label="Duração (minutos)" hint="Necessária para a agenda online."><input inputMode="numeric" value={f.duration_minutes} onChange={(e) => setF({ ...f, duration_minutes: e.target.value.replace(/\D/g, '') })} className="field" /></Field>
          <div className="space-y-2 self-end pb-2">
            <label className="flex items-center gap-2 text-sm"><input type="checkbox" disabled={!f.duration_minutes} checked={f.bookable && !!f.duration_minutes} onChange={(e) => setF({ ...f, bookable: e.target.checked })} className="size-4 accent-ink" /> Cliente marca horário na agenda</label>
            <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={f.is_active} onChange={(e) => setF({ ...f, is_active: e.target.checked })} className="size-4 accent-ink" /> Visível no perfil</label>
          </div>
        </div>
        <ErrorNote error={save.error} />
        <div className="flex gap-2"><button disabled={save.isPending} className="btn-dark">{f.id ? 'Salvar' : <><Plus size={16} /> Adicionar</>}</button>{f.id > 0 && <button type="button" onClick={() => setF(emptyService)} className="btn-ghost">Cancelar</button>}</div>
      </form>
      {q.data?.data.length === 0 && <Empty title="Nenhum serviço com preço ainda." />}
      <ul className="space-y-2">{q.data?.data.map((s) => (
        <li key={s.id} className={`${card} flex flex-wrap items-center gap-3 ${s.is_active ? '' : 'opacity-60'}`}>
          <div className="min-w-0 flex-1"><p className="font-black">{s.title}</p><p className="text-sm text-neutral-600">{s.price_type === 'from' ? 'a partir de ' : ''}{brl(s.price_cents)} {s.unit_label}{s.duration_minutes ? ` · ${s.duration_minutes} min` : ''}{s.bookable ? ' · agenda online' : ''}{!s.is_active ? ' · oculto' : ''}</p></div>
          <button onClick={() => { setF({ id: s.id, title: s.title, description: s.description ?? '', pro_category_id: s.pro_category_id ? String(s.pro_category_id) : '', price: moneyInput(s.price_cents), price_type: s.price_type, unit: s.unit, duration_minutes: s.duration_minutes ? String(s.duration_minutes) : '', bookable: s.bookable, is_active: s.is_active }); window.scrollTo(0, 0) }} aria-label="Editar" className="rounded-lg p-2 hover:bg-black/5"><Pencil size={18} /></button>
          <button onClick={() => { if (confirm('Apagar este serviço?')) del.mutate(s.id) }} aria-label="Apagar" className="rounded-lg p-2 text-alert hover:bg-black/5"><Trash2 size={18} /></button>
        </li>
      ))}</ul>
    </Shell>
  )
}

type Window = { weekday: number; start: string; end: string }

export function AgendaPage() {
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['agenda'], queryFn: () => api<{ data: { windows: Window[]; time_off: { id: number; starts_at: string; ends_at: string; note: string | null }[]; bookings: Order[] } }>('/profissionais/me/agenda') })
  const [w, setW] = useState<Window[] | null>(null)
  useEffect(() => { if (q.data && w === null) setW(q.data.data.windows) }, [q.data, w])
  const [off, setOff] = useState({ starts_at: '', ends_at: '', note: '' })
  const save = useMutation({ mutationFn: () => api('/profissionais/me/agenda', { method: 'PUT', body: { windows: w ?? [] } }), onSuccess: () => qc.invalidateQueries({ queryKey: ['agenda'] }) })
  const addOff = useMutation({ mutationFn: () => api('/profissionais/me/time-off', { method: 'POST', body: { starts_at: off.starts_at.replace('T', ' '), ends_at: off.ends_at.replace('T', ' '), note: off.note || null } }), onSuccess: () => { setOff({ starts_at: '', ends_at: '', note: '' }); void qc.invalidateQueries({ queryKey: ['agenda'] }) } })
  const delOff = useMutation({ mutationFn: (id: number) => api(`/profissionais/me/time-off/${id}`, { method: 'DELETE' }), onSuccess: () => qc.invalidateQueries({ queryKey: ['agenda'] }) })
  const act = useMutation({ mutationFn: ({ id, action }: { id: number; action: string }) => api(`/profissionais/me/orders/${id}/${action}`, { method: 'POST', body: {} }), onSuccess: () => qc.invalidateQueries({ queryKey: ['agenda'] }) })
  const list = w ?? []
  const preset = (days: number[], start: string, end: string) => setW([...list.filter((x) => !days.includes(x.weekday)), ...days.map((d) => ({ weekday: d, start, end }))].sort((a, b) => a.weekday - b.weekday || a.start.localeCompare(b.start)))
  return (
    <Shell title="Agenda">
      <div className="grid gap-5 lg:grid-cols-2">
        <section className={card}>
          <h2 className="text-lg font-black">Horário de atendimento</h2>
          <p className="mb-3 text-sm text-neutral-600">Aparece no perfil e define os horários livres dos serviços com agenda online.</p>
          <div className="mb-3 flex flex-wrap gap-2"><button type="button" onClick={() => preset([1, 2, 3, 4, 5], '08:00', '18:00')} className="chip">Seg–sex 8h–18h</button><button type="button" onClick={() => preset([6], '08:00', '12:00')} className="chip">Sábado manhã</button><button type="button" onClick={() => setW([])} className="chip">Limpar</button></div>
          <ul className="space-y-2">{WEEKDAYS.map((d, i) => {
            const rows = list.filter((x) => x.weekday === i)
            return (
              <li key={d} className="flex flex-wrap items-center gap-2 border-t border-black/5 pt-2">
                <span className="w-20 text-sm font-bold">{d}</span>
                {rows.length === 0 && <span className="text-sm text-neutral-400">Fechado</span>}
                {rows.map((r, k) => (
                  <span key={k} className="inline-flex items-center gap-1 rounded-xl bg-mist px-2 py-1">
                    <input type="time" value={r.start} aria-label={`${d}: início`} onChange={(e) => setW(list.map((x) => (x === r ? { ...x, start: e.target.value } : x)))} className="bg-transparent text-sm" />–
                    <input type="time" value={r.end} aria-label={`${d}: fim`} onChange={(e) => setW(list.map((x) => (x === r ? { ...x, end: e.target.value } : x)))} className="bg-transparent text-sm" />
                    <button type="button" onClick={() => setW(list.filter((x) => x !== r))} aria-label="Tirar horário"><X size={14} /></button>
                  </span>
                ))}
                <button type="button" onClick={() => setW([...list, { weekday: i, start: '08:00', end: '12:00' }])} className="text-sm font-bold underline">+ horário</button>
              </li>
            )
          })}</ul>
          <ErrorNote error={save.error} />
          <button onClick={() => save.mutate()} disabled={save.isPending} className="btn-dark mt-4"><Check size={16} /> Salvar horários</button>
          {save.isSuccess && <span className="ml-3 text-sm font-bold text-ok">Salvo.</span>}
        </section>
        <section className="space-y-5">
          <div className={card}>
            <h2 className="text-lg font-black">Próximos horários marcados</h2>
            {q.data?.data.bookings.length === 0 && <p className="mt-2 text-sm text-neutral-600">Nenhum horário marcado.</p>}
            <ul className="mt-2 space-y-2">{q.data?.data.bookings.map((o) => (
              <li key={o.id} className="flex flex-wrap items-center gap-2 rounded-2xl bg-mist p-3 text-sm">
                <Clock size={16} /><span className="min-w-0 flex-1"><b>{o.starts_at && when(o.starts_at)}</b> · {o.title} · {o.client_first_name}<br /><span className="text-xs text-neutral-500">{o.status_label}</span></span>
                {o.status === 'requested' && <><button onClick={() => act.mutate({ id: o.id, action: 'accept' })} className="btn-primary min-h-9 px-3 text-sm">Aceitar</button><button onClick={() => act.mutate({ id: o.id, action: 'decline' })} className="btn-ghost min-h-9 px-3 text-sm">Recusar</button></>}
              </li>
            ))}</ul>
          </div>
          <form onSubmit={(e: FormEvent) => { e.preventDefault(); addOff.mutate() }} className={card}>
            <h2 className="text-lg font-black">Folgas e bloqueios</h2>
            <div className="mt-2 grid gap-2 sm:grid-cols-2"><Field label="De"><input type="datetime-local" required value={off.starts_at} onChange={(e) => setOff({ ...off, starts_at: e.target.value })} className="field" /></Field><Field label="Até"><input type="datetime-local" required value={off.ends_at} onChange={(e) => setOff({ ...off, ends_at: e.target.value })} className="field" /></Field></div>
            <input value={off.note} onChange={(e) => setOff({ ...off, note: e.target.value })} maxLength={100} placeholder="Motivo (só você vê)" className="field mt-2" aria-label="Motivo" />
            <ErrorNote error={addOff.error} />
            <button disabled={addOff.isPending} className="btn-ghost mt-2 border border-black/10"><CalendarX size={16} /> Bloquear período</button>
            <ul className="mt-3 space-y-1 text-sm">{q.data?.data.time_off.map((t) => <li key={t.id} className="flex items-center gap-2">{when(t.starts_at)} → {when(t.ends_at)}{t.note ? ` · ${t.note}` : ''}<button onClick={() => delOff.mutate(t.id)} aria-label="Apagar bloqueio" className="text-alert"><Trash2 size={14} /></button></li>)}</ul>
          </form>
        </section>
      </div>
    </Shell>
  )
}

export function PortfolioPage() {
  const qc = useQueryClient()
  const me = useMe().data?.data
  const c = useCatalog()
  const [caption, setCaption] = useState('')
  const [cat, setCat] = useState('')
  const del = useMutation({ mutationFn: (id: number) => api(`/profissionais/me/portfolio/${id}`, { method: 'DELETE' }), onSuccess: () => qc.invalidateQueries({ queryKey: ['pros-me'] }) })
  const items = me?.profile?.portfolio ?? []
  const max = me?.billing.plan?.max_portfolio
  const mine = c?.areas.flatMap((a) => a.children).filter((s) => me?.profile?.categories.includes(s.id)) ?? []
  return (
    <Shell title="Portfólio">
      <section className={`${card} mb-5 space-y-3`}>
        <p className="text-sm text-neutral-600">Fotos de trabalhos que você fez (antes e depois funcionam muito bem). Não mostre rosto de cliente, placa de carro, documento ou endereço sem autorização.{max ? ` Seu plano permite ${max} fotos.` : ''}</p>
        <div className="grid gap-3 sm:grid-cols-2"><Field label="Legenda (opcional)"><input value={caption} onChange={(e) => setCaption(e.target.value)} maxLength={160} placeholder="Ex.: Banheiro reformado em Ceilândia" className="field" /></Field>
          <Field label="Serviço"><select value={cat} onChange={(e) => setCat(e.target.value)} className="field"><option value="">—</option>{mine.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</select></Field></div>
        <UploadButton url="/profissionais/me/photo" fields={{ role: 'portfolio', ...(caption ? { caption } : {}), ...(cat ? { category_id: cat } : {}) }} multiple className="btn-dark" onDone={() => { setCaption(''); setTimeout(() => void qc.invalidateQueries({ queryKey: ['pros-me'] }), 3000) }}><ImagePlus size={18} /> Enviar fotos</UploadButton>
      </section>
      {items.length === 0 ? <Empty title="Nenhuma foto ainda." /> : (
        <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">{items.map((ph) => (
          <figure key={ph.id} className="overflow-hidden rounded-2xl bg-white shadow-[var(--shadow-fluent)]">
            {ph.status === 'ready' ? <Photo photo={ph} sizes="25vw" className="aspect-square" /> : <div className="grid aspect-square place-items-center bg-mist text-sm text-neutral-500">{ph.status === 'failed' ? ph.error ?? 'Falhou' : 'Processando…'}</div>}
            <figcaption className="flex items-center gap-2 p-2 text-xs"><span className="min-w-0 flex-1 truncate">{ph.caption ?? '—'}</span><button onClick={() => { if (confirm('Apagar esta foto?')) del.mutate(ph.id) }} aria-label="Apagar foto" className="text-alert"><Trash2 size={14} /></button></figcaption>
          </figure>
        ))}</div>
      )}
    </Shell>
  )
}

export function SealsPage() {
  const qc = useQueryClient()
  const c = useCatalog()
  const p = useMe().data?.data.profile
  const [doc, setDoc] = useState({ type: 'cpf', number: '' })
  const [docFile, setDocFile] = useState<File | null>(null)
  const [lic, setLic] = useState({ council: '', number: '', uf: 'DF' })
  const [licFile, setLicFile] = useState<File | null>(null)
  const refresh = () => qc.invalidateQueries({ queryKey: ['pros-me'] })
  const sendDoc = useMutation({ mutationFn: () => { const f = new FormData(); f.append('type', doc.type); f.append('number', doc.number); f.append('file', docFile!); return apiUpload('/profissionais/me/document', f) }, onSuccess: () => { setDocFile(null); setDoc({ ...doc, number: '' }); void refresh() } })
  const sendLic = useMutation({ mutationFn: () => { const f = new FormData(); (Object.entries(lic) as [string, string][]).forEach(([k, v]) => f.append(k, v)); if (licFile) f.append('file', licFile); return apiUpload('/profissionais/me/licenses', f) }, onSuccess: () => { setLicFile(null); setLic({ council: '', number: '', uf: lic.uf }); void refresh() } })
  const delLic = useMutation({ mutationFn: (id: number) => api(`/profissionais/me/licenses/${id}`, { method: 'DELETE' }), onSuccess: refresh })
  if (!p) return <Shell title="Selos"><div /></Shell>
  const st: Record<string, [string, string]> = { none: ['Sem selo', 'bg-neutral-200'], pending: ['Em conferência', 'bg-brand'], verified: ['Conferido', 'bg-[#e6f4ea] text-ok'], rejected: ['Não aprovado', 'bg-red-100 text-red-800'] }
  return (
    <Shell title="Selos e registro profissional">
      <div className="grid gap-5 lg:grid-cols-2">
        <section className={card}>
          <h2 className="flex items-center gap-2 text-lg font-black"><BadgeCheck size={20} className="text-ok" /> Documento conferido</h2>
          <p className="mt-1 text-sm text-neutral-600">Mande seu CPF (ou CNPJ, se for empresa) e uma foto do documento. A equipe confere, a foto é apagada depois e o número <b>nunca aparece</b> no perfil: só o selo verde.</p>
          <p className="mt-3 text-sm">Situação: <span className={`rounded-full px-2 py-0.5 text-xs font-bold ${st[p.document.status][1]}`}>{st[p.document.status][0]}</span>{p.document.last && <span className="ml-2 text-neutral-500">{p.document.type?.toUpperCase()} final {p.document.last}</span>}</p>
          {p.document.note && <p className="mt-2 rounded-xl bg-red-50 p-3 text-sm text-red-800">Motivo: {p.document.note}</p>}
          {p.document.status !== 'verified' && p.document.status !== 'pending' && (
            <form onSubmit={(e: FormEvent) => { e.preventDefault(); sendDoc.mutate() }} className="mt-4 space-y-3">
              <div className="flex gap-2">{['cpf', 'cnpj'].map((t) => <button type="button" key={t} onClick={() => setDoc({ ...doc, type: t })} className={`chip ${doc.type === t ? 'chip-active' : ''}`}>{t.toUpperCase()}</button>)}</div>
              <Field label={`Número do ${doc.type.toUpperCase()} *`}><input required inputMode="numeric" value={doc.number} onChange={(e) => setDoc({ ...doc, number: e.target.value })} className="field" /></Field>
              <Field label="Foto ou PDF do documento *" hint="RG/CNH com o CPF, ou cartão CNPJ. Até 8 MB."><input required type="file" accept="image/jpeg,image/png,image/webp,application/pdf" onChange={(e) => setDocFile(e.target.files?.[0] ?? null)} className="block w-full text-sm" /></Field>
              <ErrorNote error={sendDoc.error} />
              <button disabled={!docFile || sendDoc.isPending} className="btn-dark"><FileUp size={16} /> Enviar para conferência</button>
            </form>
          )}
        </section>
        <section className={card}>
          <h2 className="flex items-center gap-2 text-lg font-black"><ShieldCheck size={20} /> Registro no conselho</h2>
          <p className="mt-1 text-sm text-neutral-600">Obrigatório para serviços regulamentados (engenharia, arquitetura, advocacia, contabilidade, saúde, corretagem…). Sem o registro conferido, você não aparece nem recebe pedidos desses serviços.</p>
          {p.needs_license.length > 0 && <ul className="mt-2 space-y-1 text-sm">{p.needs_license.map((n) => <li key={n.category} className="flex items-center gap-2">{n.ok ? <Check size={16} className="text-ok" /> : <X size={16} className="text-alert" />}{n.category} pede {n.council}</li>)}</ul>}
          <ul className="mt-3 space-y-2">{p.licenses.map((l) => (
            <li key={l.id} className="flex flex-wrap items-center gap-2 rounded-2xl bg-mist p-3 text-sm"><span className="min-w-0 flex-1"><b>{l.council}</b> nº {l.number}/{l.uf}<br /><span className={`text-xs font-bold ${l.verified ? 'text-ok' : l.status === 'rejected' ? 'text-alert' : 'text-neutral-600'}`}>{l.verified ? 'Conferido' : l.status === 'rejected' ? `Não aprovado${l.note ? `: ${l.note}` : ''}` : 'Em conferência'}</span></span>
              <button onClick={() => { if (confirm('Apagar este registro?')) delLic.mutate(l.id) }} aria-label="Apagar registro" className="text-alert"><Trash2 size={16} /></button></li>
          ))}</ul>
          <form onSubmit={(e: FormEvent) => { e.preventDefault(); sendLic.mutate() }} className="mt-4 grid gap-3 sm:grid-cols-3">
            <Field label="Conselho *"><select required value={lic.council} onChange={(e) => setLic({ ...lic, council: e.target.value })} className="field"><option value="">—</option>{c && Object.entries(c.councils).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></Field>
            <Field label="Número *"><input required maxLength={30} value={lic.number} onChange={(e) => setLic({ ...lic, number: e.target.value })} className="field" /></Field>
            <Field label="UF *"><select value={lic.uf} onChange={(e) => setLic({ ...lic, uf: e.target.value })} className="field">{c?.ufs.map((u) => <option key={u.uf} value={u.uf}>{u.uf}</option>)}</select></Field>
            <Field label="Carteira do conselho (foto/PDF, ajuda a conferir)" className="sm:col-span-3"><input type="file" accept="image/jpeg,image/png,image/webp,application/pdf" onChange={(e) => setLicFile(e.target.files?.[0] ?? null)} className="block w-full text-sm" /></Field>
            <div className="sm:col-span-3"><ErrorNote error={sendLic.error} /><button disabled={sendLic.isPending} className="btn-dark"><Plus size={16} /> Enviar registro</button></div>
          </form>
        </section>
      </div>
    </Shell>
  )
}

export function BillingPage() {
  const q = useQuery({ queryKey: ['billing'], queryFn: () => api<{ data: Billing & { plans: Plan[]; packages: { id: number; name: string; credits: number; price_cents: number }[]; ledger: { id: number; delta: number; balance_after: number; reason: string; note: string | null; created_at: string }[]; subscriptions: { plan: string; starts_at: string; ends_at: string; status: string; price_cents: number }[] } }>('/profissionais/me/billing') })
  const b = q.data?.data
  const reason: Record<string, string> = { plan: 'Plano', purchase: 'Compra', quote: 'Proposta', refund: 'Devolução', grant: 'Bônus', adjust: 'Ajuste' }
  return (
    <Shell title="Plano e créditos">
      {!b ? <div /> : !b.billing_enabled ? (
        <section className={`${card} max-w-2xl`}>
          <p className="text-xs font-extrabold uppercase tracking-widest text-ok">Gratuito por enquanto</p>
          <h2 className="mt-1 text-2xl font-black">Você não paga nada para usar o Profissionais da Quebrada.</h2>
          <p className="mt-2 text-neutral-700">Neste momento as propostas são liberadas e sem limite de plano. Se um dia houver planos pagos, você vai ser avisado aqui com antecedência, e o que já está no seu perfil continua.</p>
        </section>
      ) : <>
        <div className="grid gap-3 sm:grid-cols-3">
          <div className={card}><p className="text-sm text-neutral-600">Plano atual</p><p className="text-2xl font-black">{b.plan?.name ?? '—'}</p>{b.plan_expires_at && <p className="text-xs text-neutral-500">até {new Date(b.plan_expires_at).toLocaleDateString('pt-BR')}</p>}</div>
          <div className={card}><p className="text-sm text-neutral-600">Propostas no período</p><p className="text-2xl font-black">{b.quotes_used}{b.quotes_included != null ? ` / ${b.quotes_included}` : ''}</p><p className="text-xs text-neutral-500">{b.quotes_included == null ? 'sem limite no plano' : 'depois, usa créditos'}</p></div>
          <div className={card}><p className="text-sm text-neutral-600">Créditos</p><p className="text-2xl font-black">{b.credits}</p></div>
        </div>
        {b.plans.length > 0 && <section className="mt-6"><h2 className="mb-3 text-xl font-black">Planos</h2><div className="grid gap-3 md:grid-cols-3">{b.plans.map((pl) => (
          <div key={pl.id} className={`${card} ${b.plan?.id === pl.id ? 'ring-2 ring-ink' : ''}`}>
            <p className="font-black">{pl.name}{pl.badge && <span className="ml-2 rounded-full bg-brand px-2 py-0.5 text-xs">{pl.badge}</span>}</p>
            <p className="mt-1 text-3xl font-black">{pl.price_cents ? brl(pl.price_cents) : 'Grátis'}<span className="text-sm font-semibold text-neutral-500">{pl.price_cents ? ` / ${pl.period_days} dias` : ''}</span></p>
            <ul className="mt-3 space-y-1 text-sm">
              <li>{pl.monthly_quotes == null ? 'Propostas sem limite' : `${pl.monthly_quotes} propostas no período`}</li>
              {pl.credits_included > 0 && <li>{pl.credits_included} créditos incluídos</li>}
              <li>Até {pl.max_services} serviços com preço e {pl.max_portfolio} fotos</li>
              {pl.search_boost && <li>Destaque na busca</li>}
            </ul>
            {pl.description && <p className="mt-2 text-xs text-neutral-500">{pl.description}</p>}
          </div>
        ))}</div></section>}
        {b.packages.length > 0 && <section className="mt-6"><h2 className="mb-3 text-xl font-black">Pacotes de créditos</h2><div className="flex flex-wrap gap-3">{b.packages.map((k) => <div key={k.id} className={card}><p className="font-black">{k.name}</p><p>{k.credits} créditos · <b>{brl(k.price_cents)}</b></p></div>)}</div></section>}
        <p className="mt-6 flex items-start gap-2 rounded-2xl bg-white p-4 text-sm shadow-[var(--shadow-fluent)]"><CreditCard size={18} className="shrink-0" /> Ainda não há pagamento online. Para contratar um plano ou créditos, fale com a equipe{b.support_contact ? `: ${b.support_contact}` : ' pelo atendimento da Daquebrada'}. Depois do pagamento, a equipe ativa aqui e tudo fica registrado no extrato.</p>
        <section className="mt-6"><h2 className="mb-3 text-xl font-black">Extrato de créditos</h2>
          {b.ledger.length === 0 ? <p className="text-sm text-neutral-600">Sem movimentação.</p> : <table className="w-full rounded-3xl bg-white text-sm shadow-[var(--shadow-fluent)]"><thead><tr className="text-left text-neutral-500"><th className="p-3">Data</th><th className="p-3">Tipo</th><th className="p-3 text-right">Créditos</th><th className="p-3 text-right">Saldo</th></tr></thead>
            <tbody>{b.ledger.map((e) => <tr key={e.id} className="border-t border-black/5"><td className="p-3">{new Date(e.created_at).toLocaleDateString('pt-BR')}</td><td className="p-3">{reason[e.reason] ?? e.reason}{e.note ? <span className="block text-xs text-neutral-500">{e.note}</span> : null}</td><td className={`p-3 text-right font-bold ${e.delta > 0 ? 'text-ok' : ''}`}>{e.delta > 0 ? '+' : ''}{e.delta}</td><td className="p-3 text-right">{e.balance_after}</td></tr>)}</tbody></table>}
        </section>
      </>}
      <p className="mt-6 text-sm"><Link to="/regras" className="underline">Regras da plataforma</Link></p>
    </Shell>
  )
}

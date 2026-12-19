import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Camera, Loader2, Pencil, Plus, Trash2, X } from 'lucide-react'
import { api, apiUpload } from '@/services/api'
import { useCatalog, useMe, useUfCities } from '@/lib'
import { Field } from '@/components/Bits'
import { prepare } from '@/components/Upload'
import { CredentialItem, ExperienceItem, ResumeHighlights, Timeline } from '@/components/Resume'
import { Shell, card } from './PanelPages'
import type { Credential, Experience, Resume } from '@/types'

interface Meta { credential_types: Record<string, string>; experience_kinds: Record<string, string> }
const YEARS = Array.from({ length: new Date().getFullYear() - 1949 }, (_, i) => new Date().getFullYear() - i)
const MONTHS = ['Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro']

function MonthYear({ label, m, y, onM, onY, required = false }: { label: string; m: string; y: string; onM: (v: string) => void; onY: (v: string) => void; required?: boolean }) {
  return (
    <fieldset>
      <legend className="label">{label}</legend>
      <div className="flex gap-2">
        <select aria-label={`${label}: mês`} value={m} onChange={(e) => onM(e.target.value)} className="field"><option value="">Mês</option>{MONTHS.map((n, i) => <option key={n} value={i + 1}>{n}</option>)}</select>
        <select aria-label={`${label}: ano`} value={y} onChange={(e) => onY(e.target.value)} required={required} className="field"><option value="">Ano</option>{YEARS.map((n) => <option key={n} value={n}>{n}</option>)}</select>
      </div>
    </fieldset>
  )
}

/** Painel → Currículo: certificados (com foto), vida profissional e a linha do tempo. */
export function ResumePage() {
  const qc = useQueryClient()
  const me = useMe().data?.data.profile
  const q = useQuery({ queryKey: ['pros-resume'], queryFn: () => api<{ data: Resume; meta: Meta }>('/profissionais/me/resume'), refetchInterval: (s) => (s.state.data?.data.credentials.some((c) => c.photo?.status === 'processing') ? 4000 : false) })
  const r = q.data?.data
  const meta = q.data?.meta
  const [cred, setCred] = useState<Credential | 'new' | null>(null)
  const [exp, setExp] = useState<Experience | 'new' | null>(null)
  const refresh = () => { void qc.invalidateQueries({ queryKey: ['pros-resume'] }); void qc.invalidateQueries({ queryKey: ['timeline'] }) }
  const delCred = useMutation({ mutationFn: (id: number) => api(`/profissionais/me/credentials/${id}`, { method: 'DELETE' }), onSuccess: refresh })
  const delExp = useMutation({ mutationFn: (id: number) => api(`/profissionais/me/experiences/${id}`, { method: 'DELETE' }), onSuccess: refresh })
  const small = 'inline-flex min-h-9 items-center gap-1 rounded-lg px-2 text-sm font-bold hover:bg-black/5'

  return (
    <Shell title="Currículo e linha do tempo">
      <div className="grid gap-5 lg:grid-cols-[1fr_380px]">
        <div className="space-y-5">
          {r && <section className={card}><h2 className="text-lg font-black">Seu currículo</h2><p className="mb-2 text-sm text-neutral-600">Aparece no seu perfil, como no LinkedIn. Cada serviço que o cliente confirmar entra sozinho na sua linha do tempo.</p><ResumeHighlights c={r.counts} /></section>}

          <section className={card}>
            <div className="flex items-center justify-between gap-2"><h2 className="text-lg font-black">Certificados e cursos</h2><button onClick={() => setCred('new')} className="btn-primary min-h-10"><Plus size={16} /> Adicionar</button></div>
            <p className="text-sm text-neutral-600">Cursos, certificações, diplomas, NRs, cursos técnicos e prêmios. Mande a foto do certificado: a equipe pode conferir e marcar como <b>conferido</b>.</p>
            {cred && meta && <CredentialForm c={cred === 'new' ? null : cred} types={meta.credential_types} onClose={() => setCred(null)} onSaved={() => { setCred(null); refresh() }} />}
            {q.isLoading ? <p className="py-4 text-sm text-neutral-500">Carregando…</p> : !r?.credentials.length ? <p className="py-4 text-sm text-neutral-500">Nenhum certificado ainda.</p> : (
              <ul className="divide-y divide-black/5">{r.credentials.map((c) => (
                <CredentialItem key={c.id} c={c} actions={<div className="mt-1 flex gap-1">
                  {c.photo?.status === 'processing' && <span className="inline-flex items-center gap-1 text-xs text-neutral-500"><Loader2 size={12} className="animate-spin" /> preparando a foto…</span>}
                  <button onClick={() => setCred(c)} className={small}><Pencil size={14} /> Editar</button>
                  <button onClick={() => { if (confirm('Apagar este certificado?')) delCred.mutate(c.id) }} className={`${small} text-alert`}><Trash2 size={14} /> Apagar</button>
                </div>} />
              ))}</ul>
            )}
          </section>

          <section className={card}>
            <div className="flex items-center justify-between gap-2"><h2 className="text-lg font-black">Vida profissional</h2><button onClick={() => setExp('new')} className="btn-primary min-h-10"><Plus size={16} /> Adicionar</button></div>
            <p className="text-sm text-neutral-600">Onde você já trabalhou, como autônomo ou empregado, sua empresa/MEI e seus estudos. Conte o que você fazia.</p>
            {exp && meta && <ExperienceForm e={exp === 'new' ? null : exp} kinds={meta.experience_kinds} defaultUf={me?.uf ?? null} onClose={() => setExp(null)} onSaved={() => { setExp(null); refresh() }} />}
            {!r?.experiences.length ? <p className="py-4 text-sm text-neutral-500">Nenhuma experiência ainda.</p> : (
              <ul className="divide-y divide-black/5">{r.experiences.map((e) => (
                <ExperienceItem key={e.id} e={e} actions={<div className="mt-1 flex gap-1">
                  <button onClick={() => setExp(e)} className={small}><Pencil size={14} /> Editar</button>
                  <button onClick={() => { if (confirm('Apagar esta experiência?')) delExp.mutate(e.id) }} className={`${small} text-alert`}><Trash2 size={14} /> Apagar</button>
                </div>} />
              ))}</ul>
            )}
          </section>
          {(delCred.error || delExp.error) && <p role="alert" className="text-sm text-alert">{((delCred.error || delExp.error) as Error).message}</p>}
        </div>

        <section className={card} aria-labelledby="tl">
          <h2 id="tl" className="text-lg font-black">Sua linha do tempo</h2>
          <p className="mb-3 text-sm text-neutral-600">Do jeito que os clientes veem. Você pode ocultar do público um serviço feito (a avaliação continua contando).</p>
          <Timeline url="/profissionais/me/timeline" owner onToggleJob={(id, show) => api(`/profissionais/me/orders/${id}/history`, { method: 'POST', body: { show } })} />
        </section>
      </div>
    </Shell>
  )
}

function CredentialForm({ c, types, onClose, onSaved }: { c: Credential | null; types: Record<string, string>; onClose: () => void; onSaved: () => void }) {
  const [f, setF] = useState({
    type: c?.type ?? 'certificate', title: c?.title ?? '', issuer: c?.issuer ?? '', year: c ? String(c.year) : '', month: c?.month ? String(c.month) : '',
    hours: c?.hours ? String(c.hours) : '', valid_until: c?.valid_until ?? '', credential_code: c?.credential_code ?? '', description: c?.description ?? '',
  })
  const [photo, setPhoto] = useState<File | null>(null)
  const [removePhoto, setRemovePhoto] = useState(false)
  const save = useMutation({
    mutationFn: async () => {
      const form = new FormData()
      for (const [k, v] of Object.entries(f) as [string, string][]) if (v !== '') form.append(k, v)
      if (photo) form.append('photo', await prepare(photo))
      if (removePhoto) form.append('remove_photo', '1')
      return apiUpload(c ? `/profissionais/me/credentials/${c.id}` : '/profissionais/me/credentials', form)
    },
    onSuccess: onSaved,
  })
  return (
    <form onSubmit={(e) => { e.preventDefault(); save.mutate() }} className="my-3 space-y-3 rounded-2xl bg-mist p-4">
      <div className="flex items-center justify-between"><h3 className="font-black">{c ? 'Editar certificado' : 'Novo certificado'}</h3><button type="button" onClick={onClose} aria-label="Fechar"><X size={18} /></button></div>
      <div className="grid gap-3 sm:grid-cols-2">
        <Field label="Tipo"><select value={f.type} onChange={(e) => setF({ ...f, type: e.target.value })} className="field">{Object.entries(types).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></Field>
        <Field label="Nome do curso / certificado"><input required minLength={3} maxLength={160} value={f.title} onChange={(e) => setF({ ...f, title: e.target.value })} placeholder="Ex.: NR-10 Segurança em Eletricidade" className="field" /></Field>
        <Field label="Instituição (opcional)"><input maxLength={160} value={f.issuer} onChange={(e) => setF({ ...f, issuer: e.target.value })} placeholder="Ex.: SENAI, SENAC, fabricante" className="field" /></Field>
        <MonthYear label="Quando concluiu" m={f.month} y={f.year} onM={(v) => setF({ ...f, month: v })} onY={(v) => setF({ ...f, year: v })} required />
        <Field label="Carga horária (opcional)"><input inputMode="numeric" value={f.hours} onChange={(e) => setF({ ...f, hours: e.target.value.replace(/\D/g, '').slice(0, 5) })} placeholder="Ex.: 40" className="field" /></Field>
        <Field label="Válido até (opcional)" hint="NRs e algumas certificações vencem."><input type="date" value={f.valid_until} onChange={(e) => setF({ ...f, valid_until: e.target.value })} className="field" /></Field>
        <Field label="Código de validação (opcional)" className="sm:col-span-2"><input maxLength={80} value={f.credential_code} onChange={(e) => setF({ ...f, credential_code: e.target.value })} placeholder="Código impresso no certificado" className="field" /></Field>
        <Field label="Descrição (opcional)" className="sm:col-span-2"><textarea maxLength={600} rows={2} value={f.description} onChange={(e) => setF({ ...f, description: e.target.value })} className="field" /></Field>
      </div>
      <div>
        <p className="label">Foto do certificado</p>
        <p className="mb-2 text-xs text-neutral-600">Foto ou print (JPG, PNG ou WebP). <b>Cubra o CPF e o RG</b> antes de enviar: a foto aparece no seu perfil. Se mudar o nome, a instituição ou a foto, o certificado volta a esperar conferência.</p>
        <div className="flex flex-wrap items-center gap-2">
          <label className="btn-ghost min-h-10 cursor-pointer border border-black/10 bg-white"><Camera size={16} /> {photo ? photo.name : c?.photo ? 'Trocar foto' : 'Escolher foto'}<input type="file" accept="image/jpeg,image/png,image/webp" className="sr-only" onChange={(e) => { setPhoto(e.target.files?.[0] ?? null); setRemovePhoto(false) }} /></label>
          {c?.photo && !photo && <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={removePhoto} onChange={(e) => setRemovePhoto(e.target.checked)} className="size-4 accent-ink" /> Tirar a foto</label>}
        </div>
      </div>
      {save.error && <p role="alert" className="text-sm text-alert">{(save.error as Error).message}</p>}
      <div className="flex gap-2"><button type="button" onClick={onClose} className="btn-ghost border border-black/10 bg-white">Cancelar</button><button disabled={save.isPending} className="btn-dark">{save.isPending && <Loader2 size={16} className="animate-spin" />} Salvar</button></div>
    </form>
  )
}

function ExperienceForm({ e, kinds, defaultUf, onClose, onSaved }: { e: Experience | null; kinds: Record<string, string>; defaultUf: string | null; onClose: () => void; onSaved: () => void }) {
  const cat = useCatalog()
  const [uf, setUf] = useState(e?.municipality?.slice(-2) ?? defaultUf ?? '')
  const cities = useUfCities(uf)
  const [f, setF] = useState({
    kind: e?.kind ?? 'self', title: e?.title ?? '', organization: e?.organization ?? '', municipality_id: e?.municipality_id ? String(e.municipality_id) : '',
    start_year: e ? String(e.start_year) : '', start_month: e?.start_month ? String(e.start_month) : '', end_year: e?.end_year ? String(e.end_year) : '', end_month: e?.end_month ? String(e.end_month) : '',
    current: e?.current ?? false, description: e?.description ?? '',
  })
  const save = useMutation({
    mutationFn: () => {
      const n = (v: string) => (v ? Number(v) : null)
      const body = { ...f, municipality_id: n(f.municipality_id), start_year: n(f.start_year), start_month: n(f.start_month), end_year: f.current ? null : n(f.end_year), end_month: f.current ? null : n(f.end_month) }
      return e ? api(`/profissionais/me/experiences/${e.id}`, { method: 'PUT', body }) : api('/profissionais/me/experiences', { method: 'POST', body })
    },
    onSuccess: onSaved,
  })
  return (
    <form onSubmit={(ev) => { ev.preventDefault(); save.mutate() }} className="my-3 space-y-3 rounded-2xl bg-mist p-4">
      <div className="flex items-center justify-between"><h3 className="font-black">{e ? 'Editar experiência' : 'Nova experiência'}</h3><button type="button" onClick={onClose} aria-label="Fechar"><X size={18} /></button></div>
      <div className="grid gap-3 sm:grid-cols-2">
        <Field label="Tipo"><select value={f.kind} onChange={(ev) => setF({ ...f, kind: ev.target.value })} className="field">{Object.entries(kinds).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></Field>
        <Field label={f.kind === 'education' ? 'Curso' : 'Cargo / função'}><input required minLength={2} maxLength={120} value={f.title} onChange={(ev) => setF({ ...f, title: ev.target.value })} placeholder={f.kind === 'education' ? 'Ex.: Técnico em Eletrotécnica' : 'Ex.: Eletricista predial'} className="field" /></Field>
        <Field label={f.kind === 'education' ? 'Escola' : 'Empresa / onde (opcional)'}><input maxLength={160} value={f.organization} onChange={(ev) => setF({ ...f, organization: ev.target.value })} className="field" /></Field>
        <fieldset>
          <legend className="label">Cidade (IBGE, opcional)</legend>
          <div className="flex gap-2">
            <select aria-label="Estado" value={uf} onChange={(ev) => { setUf(ev.target.value); setF({ ...f, municipality_id: '' }) }} className="field w-24"><option value="">UF</option>{cat?.ufs.map((u) => <option key={u.uf} value={u.uf}>{u.uf}</option>)}</select>
            <select aria-label="Município" value={f.municipality_id} onChange={(ev) => setF({ ...f, municipality_id: ev.target.value })} disabled={!uf} className="field"><option value="">Município</option>{cities?.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</select>
          </div>
        </fieldset>
        <MonthYear label="Início" m={f.start_month} y={f.start_year} onM={(v) => setF({ ...f, start_month: v })} onY={(v) => setF({ ...f, start_year: v })} required />
        {f.current ? <div className="flex items-end pb-3 text-sm font-semibold">Até hoje</div> : <MonthYear label="Fim" m={f.end_month} y={f.end_year} onM={(v) => setF({ ...f, end_month: v })} onY={(v) => setF({ ...f, end_year: v })} />}
        <label className="flex items-center gap-2 text-sm sm:col-span-2"><input type="checkbox" checked={f.current} onChange={(ev) => setF({ ...f, current: ev.target.checked })} className="size-4 accent-ink" /> Ainda faço isso</label>
        <Field label="O que você fazia (opcional)" className="sm:col-span-2"><textarea maxLength={1000} rows={3} value={f.description} onChange={(ev) => setF({ ...f, description: ev.target.value })} placeholder="Ex.: instalações residenciais, quadros de distribuição, manutenção em condomínios." className="field" /></Field>
      </div>
      {save.error && <p role="alert" className="text-sm text-alert">{(save.error as Error).message}</p>}
      <div className="flex gap-2"><button type="button" onClick={onClose} className="btn-ghost border border-black/10 bg-white">Cancelar</button><button disabled={save.isPending} className="btn-dark">{save.isPending && <Loader2 size={16} className="animate-spin" />} Salvar</button></div>
    </form>
  )
}

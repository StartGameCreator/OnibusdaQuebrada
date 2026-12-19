import { useEffect, useState, type FormEvent } from 'react'
import { Link } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowDown, ArrowUp, Camera, Loader2, Pencil, Plus, Trash2 } from 'lucide-react'
import { api } from '@/services/api'
import { uploadImage } from '@/services/upload'
import { MemberGate } from '@/components/MemberGate'
import { Empty } from '@/components/Bits'
import { CityPicker } from '@/components/CityPicker'
import { ActivityTimeline, CredentialSections, ShareButtons, period } from '@/components/Resume'
import { useMe } from '@/lib'
import { Shell } from '@/pages/PanelPages'
import type { Activity, Credential, ResumeCounts } from '@/types'

interface ResumeData { credentials: Credential[]; activities: Activity[]; counts: ResumeCounts }
interface ResumeMeta { credential_types: Record<string, string>; sections: Record<string, { label: string; types: string[] }>; diploma_levels: string[]; activity_kinds: Record<string, string>; official_suffixes: string[] }

const MONTHS = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro']
const box = 'space-y-3 rounded-3xl bg-white p-5 ring-1 ring-black/5'
const num = (v: string) => (v ? Number(v) : null)

function MonthYear({ label, month, year, onMonth, onYear, required = false }: { label: string; month: string; year: string; onMonth: (v: string) => void; onYear: (v: string) => void; required?: boolean }) {
  return (
    <fieldset className="text-sm font-semibold"><legend>{label}{required && ' *'}</legend>
      <div className="mt-1 flex gap-2">
        <select aria-label={`${label}: mês`} value={month} onChange={(e) => onMonth(e.target.value)} className="field"><option value="">Mês</option>{MONTHS.map((m, i) => <option key={m} value={i + 1}>{m}</option>)}</select>
        <input aria-label={`${label}: ano`} inputMode="numeric" maxLength={4} required={required} value={year} onChange={(e) => onYear(e.target.value.replace(/\D/g, ''))} placeholder="Ano" className="field w-24" />
      </div>
    </fieldset>
  )
}

const emptyCred = { id: 0, type: 'certificate', title: '', issuer: '', level: '', month: '', year: '', credential_code: '', url: '', description: '' }
const emptyAct = { id: 0, kind: 'show', title: '', organization: '', role: '', place: '', municipality_id: '', start_month: '', start_year: '', end_month: '', end_year: '', current: false, description: '', url: '' }

/** Currículo do agente: trajetória, formação, certificados, prêmios e editais (estilo LinkedIn). */
export function ResumePage() {
  const me = useMe().data?.data
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['resume'], queryFn: () => api<{ data: ResumeData; meta: ResumeMeta }>('/cultura/me/resume'), enabled: !!me?.profile })
  const meta = q.data?.meta
  const data = q.data?.data
  const [c, setC] = useState(emptyCred)
  const [a, setA] = useState(emptyAct)
  const [actCity, setActCity] = useState<{ name: string; uf: string } | null>(null)
  const [upId, setUpId] = useState<number | null>(null)
  const refresh = () => { void qc.invalidateQueries({ queryKey: ['resume'] }); void qc.invalidateQueries({ queryKey: ['artist'] }) }
  useEffect(() => { document.title = 'Meu currículo | Cultura da Quebrada' }, [])

  const saveC = useMutation({
    mutationFn: () => { const body = { type: c.type, title: c.title, issuer: c.issuer || null, level: c.level || null, month: num(c.month), year: num(c.year), credential_code: c.credential_code || null, url: c.url || null, description: c.description || null }
      return c.id ? api(`/cultura/me/credentials/${c.id}`, { method: 'PUT', body }) : api('/cultura/me/credentials', { method: 'POST', body }) },
    onSuccess: () => { setC(emptyCred); refresh() },
  })
  const delC = useMutation({ mutationFn: (id: number) => api(`/cultura/me/credentials/${id}`, { method: 'DELETE' }), onSuccess: refresh })
  const order = useMutation({ mutationFn: (ids: number[]) => api('/cultura/me/credentials/order', { method: 'POST', body: { ids } }), onSuccess: refresh })
  const photo = useMutation({ mutationFn: ({ id, file }: { id: number; file: File }) => uploadImage(`/cultura/me/credentials/${id}/photo`, file), onMutate: ({ id }) => setUpId(id), onSettled: () => { setUpId(null); setTimeout(refresh, 2500) } })
  const saveA = useMutation({
    mutationFn: () => { const body = { kind: a.kind, title: a.title, organization: a.organization || null, role: a.role || null, place: a.place || null, municipality_id: num(a.municipality_id),
      start_month: num(a.start_month), start_year: Number(a.start_year), end_month: a.current ? null : num(a.end_month), end_year: a.current ? null : num(a.end_year), current: a.current, description: a.description || null, url: a.url || null }
      return a.id ? api(`/cultura/me/activities/${a.id}`, { method: 'PUT', body }) : api('/cultura/me/activities', { method: 'POST', body }) },
    onSuccess: () => { setA(emptyAct); setActCity(null); refresh() },
  })
  const delA = useMutation({ mutationFn: (id: number) => api(`/cultura/me/activities/${id}`, { method: 'DELETE' }), onSuccess: refresh })
  const move = (list: Credential[], i: number, d: -1 | 1) => { const ids = list.map((x) => x.id); const j = i + d; if (j < 0 || j >= ids.length) return; [ids[i], ids[j]] = [ids[j], ids[i]]; const others = (data?.credentials ?? []).filter((x) => !ids.includes(x.id)).map((x) => x.id); order.mutate([...ids, ...others]) }
  const err = (saveC.error || delC.error || saveA.error || delA.error || photo.error || order.error) as Error | null
  const sections = meta ? (Object.entries(meta.sections) as [string, { label: string; types: string[] }][]).map(([key, s]) => ({ key, label: s.label, items: (data?.credentials ?? []).filter((x) => s.types.includes(x.type)) })) : []
  const isAward = c.type === 'award' || c.type === 'recognition'

  return (
    <MemberGate>
      <Shell title="Meu currículo">
        {!me?.profile ? <Empty title="Crie seu perfil de artista primeiro."><Link to="/painel" className="font-bold underline">Criar perfil</Link></Empty> : <div className="space-y-6">
          <p className="text-sm text-neutral-600">Como no LinkedIn: sua trajetória, formação, cursos, certificados, prêmios e editais aparecem no seu perfil público. Tudo é <b>informado por você</b>; a equipe pode marcar um item como <b>conferido</b> depois de ver o documento ou o link oficial. Se você mudar um item conferido, o selo sai até nova conferência.</p>
          {err && <p role="alert" className="rounded-xl bg-red-50 p-3 text-sm text-red-800">{err.message}</p>}

          {/* Trajetória */}
          <form onSubmit={(e: FormEvent) => { e.preventDefault(); saveA.mutate() }} className={box}>
            <h2 className="text-lg font-black">{a.id ? 'Editar atividade' : 'Adicionar atividade'}</h2>
            <div className="grid gap-3 sm:grid-cols-2">
              <label className="text-sm font-semibold">Tipo<select value={a.kind} onChange={(e) => setA({ ...a, kind: e.target.value })} className="field mt-1">{meta && Object.entries(meta.activity_kinds).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></label>
              <label className="text-sm font-semibold">Título *<input required minLength={2} maxLength={160} value={a.title} onChange={(e) => setA({ ...a, title: e.target.value })} placeholder="Ex.: Circulação pelas escolas do DF" className="field mt-1" /></label>
              <label className="text-sm font-semibold">Onde / com quem<input maxLength={160} value={a.organization} onChange={(e) => setA({ ...a, organization: e.target.value })} placeholder="Festival, casa, coletivo, órgão, empresa" className="field mt-1" /></label>
              <label className="text-sm font-semibold">Sua função<input maxLength={120} value={a.role} onChange={(e) => setA({ ...a, role: e.target.value })} placeholder="Vocalista, curadora, oficineiro…" className="field mt-1" /></label>
              <MonthYear label="Início" required month={a.start_month} year={a.start_year} onMonth={(v) => setA({ ...a, start_month: v })} onYear={(v) => setA({ ...a, start_year: v })} />
              {a.current ? <p className="self-end pb-3 text-sm text-neutral-600">Atividade atual</p> : <MonthYear label="Fim" month={a.end_month} year={a.end_year} onMonth={(v) => setA({ ...a, end_month: v })} onYear={(v) => setA({ ...a, end_year: v })} />}
              <label className="flex items-center gap-2 text-sm sm:col-span-2"><input type="checkbox" className="size-4 accent-ink" checked={a.current} onChange={(e) => setA({ ...a, current: e.target.checked })} /> Faço isso até hoje</label>
              <label className="text-sm font-semibold">Local (opcional)<input maxLength={120} value={a.place} onChange={(e) => setA({ ...a, place: e.target.value })} placeholder="Praça, teatro, escola" className="field mt-1" /></label>
              <CityPicker label="Cidade (opcional)" value={a.municipality_id ? Number(a.municipality_id) : null} current={actCity} onChange={(id) => setA({ ...a, municipality_id: id ? String(id) : '' })} />
              <label className="text-sm font-semibold sm:col-span-2">Descrição<textarea maxLength={1000} rows={3} value={a.description} onChange={(e) => setA({ ...a, description: e.target.value })} className="field mt-1 min-h-20 py-2" /></label>
              <label className="text-sm font-semibold sm:col-span-2">Link do registro (opcional)<input value={a.url} onChange={(e) => setA({ ...a, url: e.target.value })} placeholder="Vídeo no YouTube, post no Instagram, página gov.br…" className="field mt-1" /></label>
            </div>
            {a.start_year.length === 4 && <p className="text-xs text-neutral-500">Vai aparecer como: {period({ start_year: Number(a.start_year), start_month: num(a.start_month), end_year: num(a.end_year), end_month: num(a.end_month), current: a.current })}</p>}
            <div className="flex gap-3"><button className="btn-dark" disabled={saveA.isPending}>{a.id ? 'Salvar atividade' : <><Plus size={16} /> Adicionar</>}</button>{a.id > 0 && <button type="button" onClick={() => { setA(emptyAct); setActCity(null) }} className="text-sm underline">Cancelar</button>}</div>
          </form>
          {!!data?.activities.length && (
            <ul className="space-y-2">{data.activities.map((x) => (
              <li key={x.id} className="flex items-start gap-3 rounded-2xl bg-white p-3 text-sm ring-1 ring-black/5">
                <div className="min-w-0 flex-1"><p className="font-bold">{x.title}</p><p className="text-neutral-500">{[x.kind_label, x.role, x.organization, period(x)].filter(Boolean).join(' · ')}</p></div>
                <button onClick={() => { setA({ id: x.id, kind: x.kind, title: x.title, organization: x.organization ?? '', role: x.role ?? '', place: x.place ?? '', municipality_id: x.municipality_id ? String(x.municipality_id) : '', start_month: x.start_month ? String(x.start_month) : '', start_year: String(x.start_year), end_month: x.end_month ? String(x.end_month) : '', end_year: x.end_year ? String(x.end_year) : '', current: x.current, description: x.description ?? '', url: x.url ?? '' }); setActCity(x.municipality); window.scrollTo(0, 0) }} aria-label="Editar" className="p-1"><Pencil size={16} /></button>
                <button onClick={() => { if (confirm('Apagar esta atividade?')) delA.mutate(x.id) }} aria-label="Apagar" className="p-1 text-red-700"><Trash2 size={16} /></button>
              </li>))}</ul>
          )}

          {/* Formação, certificados, prêmios, editais */}
          <form onSubmit={(e: FormEvent) => { e.preventDefault(); saveC.mutate() }} className={box}>
            <h2 className="text-lg font-black">{c.id ? 'Editar' : 'Adicionar'} formação, certificado, prêmio ou edital</h2>
            <div className="grid gap-3 sm:grid-cols-2">
              <label className="text-sm font-semibold">Tipo<select value={c.type} onChange={(e) => setC({ ...c, type: e.target.value, level: '' })} className="field mt-1">{meta && Object.entries(meta.credential_types).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></label>
              <label className="text-sm font-semibold">{isAward ? 'Prêmio / título' : c.type === 'grant' ? 'Edital / projeto' : 'Curso'} *<input required minLength={2} maxLength={160} value={c.title} onChange={(e) => setC({ ...c, title: e.target.value })} placeholder={isAward ? 'Ex.: Prêmio Hip-Hop DF 2023' : c.type === 'grant' ? 'Ex.: PNAB 2024 · Circulação' : 'Ex.: Licenciatura em Música'} className="field mt-1" /></label>
              <label className="text-sm font-semibold">{isAward ? 'Quem concedeu' : c.type === 'grant' ? 'Órgão / programa' : 'Instituição'}<input maxLength={160} value={c.issuer} onChange={(e) => setC({ ...c, issuer: e.target.value })} className="field mt-1" /></label>
              {c.type === 'diploma'
                ? <label className="text-sm font-semibold">Nível<select value={c.level} onChange={(e) => setC({ ...c, level: e.target.value })} className="field mt-1"><option value="">—</option>{meta?.diploma_levels.map((l) => <option key={l}>{l}</option>)}</select></label>
                : <label className="text-sm font-semibold">{isAward ? 'Colocação / categoria' : 'Carga horária / nível'}<input maxLength={30} value={c.level} onChange={(e) => setC({ ...c, level: e.target.value })} placeholder={isAward ? '1º lugar, menção honrosa…' : '40 h'} className="field mt-1" /></label>}
              <MonthYear label={c.type === 'diploma' ? 'Conclusão' : 'Data'} month={c.month} year={c.year} onMonth={(v) => setC({ ...c, month: v })} onYear={(v) => setC({ ...c, year: v })} />
              <label className="text-sm font-semibold">Código de validação<input maxLength={80} value={c.credential_code} onChange={(e) => setC({ ...c, credential_code: e.target.value })} className="field mt-1" /></label>
              <label className="text-sm font-semibold sm:col-span-2">Link do comprovante (opcional)<input value={c.url} onChange={(e) => setC({ ...c, url: e.target.value })} placeholder="Resultado no gov.br, validação no .edu.br, vídeo da premiação…" className="field mt-1" />
                <span className="mt-1 block text-xs font-normal text-neutral-500">Aceitos: sites oficiais ({meta?.official_suffixes.map((x) => `.${x}`).join(', ')}) e as plataformas da lista (YouTube, Instagram…). Para outros sites, use o código ou a foto do documento.</span></label>
              <label className="text-sm font-semibold sm:col-span-2">Descrição<textarea maxLength={600} rows={2} value={c.description} onChange={(e) => setC({ ...c, description: e.target.value })} className="field mt-1 min-h-16 py-2" /></label>
            </div>
            <div className="flex gap-3"><button className="btn-dark" disabled={saveC.isPending}>{c.id ? 'Salvar' : <><Plus size={16} /> Adicionar</>}</button>{c.id > 0 && <button type="button" onClick={() => setC(emptyCred)} className="text-sm underline">Cancelar</button>}</div>
            <p className="text-xs text-neutral-500">Depois de salvar, você pode pôr a foto do certificado ou diploma. <b>Cubra CPF, RG, endereço e assinatura antes de enviar</b>: a foto fica pública no seu perfil.</p>
          </form>
          {sections.filter((s) => s.items.length).map((s) => (
            <section key={s.key}><h3 className="mb-2 font-black">{s.label}</h3>
              <ul className="space-y-2">{s.items.map((x, i) => (
                <li key={x.id} className="flex items-start gap-2 rounded-2xl bg-white p-3 text-sm ring-1 ring-black/5">
                  <div className="min-w-0 flex-1"><p className="font-bold">{x.title}{x.verified && <span className="ml-2 text-xs text-[#0a7d1b]">conferido</span>}</p><p className="text-neutral-500">{[x.issuer, x.year, x.type_label].filter(Boolean).join(' · ')}{x.image_status === 'processing' && ' · foto processando…'}{x.image && ' · com foto'}</p></div>
                  <label className="cursor-pointer p-1" aria-label="Foto do documento">{upId === x.id ? <Loader2 size={16} className="animate-spin" /> : <Camera size={16} />}<input type="file" accept="image/jpeg,image/png,image/webp" className="sr-only" onChange={(e) => { const f = e.target.files?.[0]; if (f) photo.mutate({ id: x.id, file: f }); e.target.value = '' }} /></label>
                  <button onClick={() => move(s.items, i, -1)} disabled={i === 0} aria-label="Subir" className="p-1 disabled:opacity-30"><ArrowUp size={16} /></button>
                  <button onClick={() => move(s.items, i, 1)} disabled={i === s.items.length - 1} aria-label="Descer" className="p-1 disabled:opacity-30"><ArrowDown size={16} /></button>
                  <button onClick={() => { setC({ id: x.id, type: x.type, title: x.title, issuer: x.issuer ?? '', level: x.level ?? '', month: x.month ? String(x.month) : '', year: x.year ? String(x.year) : '', credential_code: x.credential_code ?? '', url: x.url ?? '', description: x.description ?? '' }); window.scrollTo(0, document.body.scrollHeight / 2) }} aria-label="Editar" className="p-1"><Pencil size={16} /></button>
                  <button onClick={() => { if (confirm('Apagar este item?')) delC.mutate(x.id) }} aria-label="Apagar" className="p-1 text-red-700"><Trash2 size={16} /></button>
                </li>))}</ul>
            </section>
          ))}

          {/* Como aparece no perfil */}
          {data && (data.activities.length > 0 || data.credentials.length > 0) && <div className="space-y-4">
            <h2 className="text-lg font-black">Como aparece no seu perfil</h2>
            <ActivityTimeline items={data.activities} />
            <CredentialSections sections={sections} />
          </div>}
          <ShareButtons url={`${location.origin}${me.profile.url_path}`} text={`${me.profile.name} na Cultura da Quebrada`} />
        </div>}
      </Shell>
    </MemberGate>
  )
}

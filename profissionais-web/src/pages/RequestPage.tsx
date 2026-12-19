import { useEffect, useMemo, useState } from 'react'
import { Link, useSearchParams } from 'react-router'
import { useMutation, useQuery } from '@tanstack/react-query'
import { ArrowLeft, ArrowRight, Camera, CheckCircle2, ImagePlus, Lightbulb, Loader2, Search, Send } from 'lucide-react'
import { api } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { Avatar, ErrorNote, Field, LoginHint } from '@/components/Bits'
import { IbgeLocation } from '@/components/IbgeLocation'
import { UploadButton } from '@/components/Upload'
import { areaIcon, fold, parseMoney, savedPlace, savePlace, useCatalog, useUfCities, type SavedPlace } from '@/lib'
import type { Lead, ProDetail } from '@/types'

interface Draft { serviceId: number | null; title: string; description: string; answers: Record<string, string>; urgency: string; budget: string; remote: boolean; place: SavedPlace | null; regionId: string; neighborhood: string; gps?: { lat: number; lng: number; accuracy?: number } | null }
const empty = (): Draft => ({ serviceId: null, title: '', description: '', answers: {}, urgency: 'week', budget: '', remote: false, place: savedPlace(), regionId: '', neighborhood: '' })
const loadDraft = (): Draft | null => { try { return JSON.parse(sessionStorage.getItem('pdq-draft') ?? 'null') } catch { return null } }

/** Pedido de orçamento em 4 passos. O rascunho fica no aparelho até enviar (sobrevive ao login). */
export function RequestPage() {
  const c = useCatalog()
  const [params] = useSearchParams()
  const token = useAuthStore((s) => s.token)
  const target = params.get('para')
  const targetPro = useQuery({ queryKey: ['pro', target], queryFn: () => api<{ data: ProDetail }>(`/profissionais/p/${target}`), enabled: !!target }).data?.data
  const [d, setD] = useState<Draft>(() => loadDraft() ?? empty())
  const [step, setStep] = useState(() => (loadDraft()?.serviceId ? 1 : 0))
  const [areaSlug, setAreaSlug] = useState<string | null>(null)
  const [find, setFind] = useState('')
  const [adult, setAdult] = useState(false)
  const [done, setDone] = useState<Lead | null>(null)
  useEffect(() => { document.title = 'Pedir orçamento grátis | Profissionais da Quebrada' }, [])
  useEffect(() => { try { sessionStorage.setItem('pdq-draft', JSON.stringify(d)) } catch { /* */ } }, [d])
  // ?servico=slug já escolhe o serviço
  useEffect(() => {
    const slug = params.get('servico')
    if (!c || !slug || d.serviceId) return
    const s = c.areas.flatMap((a) => a.children).find((x) => x.slug === slug)
    if (s) { setD((x) => ({ ...x, serviceId: s.id })); setStep(1) } else if (c.areas.some((a) => a.slug === slug)) setAreaSlug(slug)
  }, [c, params]) // eslint-disable-line react-hooks/exhaustive-deps
  const service = useMemo(() => c?.areas.flatMap((a) => a.children.map((s) => ({ ...s, area: a }))).find((s) => s.id === d.serviceId) ?? null, [c, d.serviceId])
  const all = useMemo(() => c?.areas.flatMap((a) => a.children.map((s) => ({ ...s, area: a }))) ?? [], [c])
  const hits = useMemo(() => { const t = fold(find.trim()); return t.length < 2 ? [] : all.filter((s) => fold(s.name).includes(t) || fold(s.area.name).includes(t)).slice(0, 12) }, [all, find])
  const cities = useUfCities(d.place?.uf)
  const regions = cities?.find((m) => m.id === d.place?.id)?.regions ?? []
  const questions = service?.area.questions ?? []
  const set = (patch: Partial<Draft>) => setD((x) => ({ ...x, ...patch }))
  const send = useMutation({
    mutationFn: () => api<{ data: Lead }>('/profissionais/requests', { method: 'POST', body: {
      pro_category_id: d.serviceId, title: d.title, description: d.description, answers: d.answers, municipality_id: d.place?.id, administrative_region_id: d.regionId ? Number(d.regionId) : null,
      neighborhood: d.neighborhood || null, lat: d.gps ? Number(d.gps.lat.toFixed(5)) : null, lng: d.gps ? Number(d.gps.lng.toFixed(5)) : null, urgency: d.urgency, budget_cents: parseMoney(d.budget), remote_ok: d.remote, target: target || null, adult } }),
    onSuccess: (r) => { setDone(r.data); try { sessionStorage.removeItem('pdq-draft') } catch { /* */ } },
  })
  const steps = ['Serviço', 'Detalhes', 'Onde', 'Enviar']
  const canNext = [!!d.serviceId, d.title.trim().length >= 5 && d.description.trim().length >= 20, !!d.place, true][step]

  if (done) return (
    <div className="mx-auto max-w-xl px-4 py-12 text-center">
      <CheckCircle2 size={56} className="mx-auto text-ok" />
      <h1 className="mt-3 text-3xl font-black">Pedido enviado!</h1>
      <p className="mt-2 text-neutral-700">{done.direct ? `Avisamos ${targetPro?.name ?? 'o profissional'}.` : done.notified ? `Avisamos ${done.notified} profissiona${done.notified === 1 ? 'l' : 'is'} da sua região. As propostas chegam em "Meus pedidos" e você recebe aviso aqui no site.` : 'Ainda não há profissionais desse serviço na sua região. Seu pedido fica aberto e quem chegar pode responder.'}</p>
      <div className="mt-6 rounded-3xl bg-white p-5 text-left shadow-[var(--shadow-fluent)]">
        <p className="flex items-center gap-2 font-black"><Camera size={18} /> Quer mandar fotos? (opcional)</p>
        <p className="mt-1 text-sm text-neutral-600">Uma foto do local ou do problema ajuda muito a receber propostas certas. Não mostre documentos nem rostos.</p>
        <div className="mt-3"><UploadButton url={`/profissionais/requests/${done.id}/photos`} multiple><ImagePlus size={18} /> Adicionar fotos</UploadButton></div>
      </div>
      <Link to={`/meus-pedidos/${done.id}`} className="btn-dark mt-6">Acompanhar meu pedido</Link>
    </div>
  )

  return (
    <div className="mx-auto max-w-3xl px-4 py-8">
      <h1 className="text-3xl font-black tracking-tight">Pedir orçamento grátis</h1>
      {targetPro ? (
        <p className="mt-2 flex items-center gap-2 rounded-2xl bg-white p-3 shadow-[var(--shadow-fluent)]"><Avatar photo={targetPro.avatar} name={targetPro.name} size={36} className="size-9" /><span>Pedido direto para <b>{targetPro.name}</b></span></p>
      ) : <p className="mt-1 text-neutral-600">Conte o que precisa e receba até 5 propostas de profissionais da sua região.</p>}
      <ol className="mt-5 flex gap-2" aria-label="Passos">{steps.map((s, i) => <li key={s} className={`flex-1 rounded-full py-1 text-center text-xs font-bold ${i === step ? 'bg-ink text-brand' : i < step ? 'bg-brand' : 'bg-white text-neutral-500'}`} aria-current={i === step ? 'step' : undefined}>{i + 1}. {s}</li>)}</ol>

      <div className="mt-6 rounded-3xl bg-white p-5 shadow-[var(--shadow-fluent)] sm:p-6">
        {step === 0 && (
          <div>
            <h2 className="text-xl font-black">Qual serviço?</h2>
            <label className="relative mt-3 block"><span className="sr-only">Buscar serviço</span><Search size={18} className="absolute left-4 top-1/2 -translate-y-1/2 text-neutral-500" /><input value={find} onChange={(e) => setFind(e.target.value)} placeholder="Ex.: encanador, bolo, aula de inglês" className="field pl-11" autoFocus /></label>
            {hits.length > 0 ? (
              <div className="mt-3 flex flex-wrap gap-2">{hits.map((s) => <button key={s.id} onClick={() => { set({ serviceId: s.id }); setStep(1) }} className="chip hover:border-ink">{s.name} <span className="ml-1 text-xs text-neutral-500">· {s.area.name}</span></button>)}</div>
            ) : areaSlug ? (
              <div className="mt-4">
                <button onClick={() => setAreaSlug(null)} className="mb-2 inline-flex items-center gap-1 text-sm font-bold"><ArrowLeft size={16} /> Todas as áreas</button>
                <div className="flex flex-wrap gap-2">{c?.areas.find((a) => a.slug === areaSlug)?.children.map((s) => <button key={s.id} onClick={() => { set({ serviceId: s.id }); setStep(1) }} className={`chip ${d.serviceId === s.id ? 'chip-active' : ''}`}>{s.name}</button>)}</div>
              </div>
            ) : (
              <div className="mt-4 grid grid-cols-2 gap-2 sm:grid-cols-3">{c?.areas.map((a) => { const I = areaIcon(a.icon); return <button key={a.slug} onClick={() => setAreaSlug(a.slug)} className="flex items-center gap-2 rounded-2xl border border-black/10 p-3 text-left text-sm font-bold hover:border-ink hover:bg-brand/20"><I size={20} className="shrink-0" />{a.name}</button> })}</div>
            )}
          </div>
        )}
        {step === 1 && service && (
          <div className="space-y-4">
            <p className="text-sm"><span className="text-neutral-500">Serviço:</span> <b>{service.name}</b> · <button onClick={() => setStep(0)} className="underline">trocar</button></p>
            {service.council && <p className="rounded-xl bg-mist p-3 text-sm">Serviço regulamentado: só vão responder profissionais com registro no {service.council} conferido.</p>}
            <Field label="Resumo do que precisa *" hint="Ex.: Trocar a fiação da cozinha e instalar 4 tomadas"><input value={d.title} onChange={(e) => set({ title: e.target.value })} maxLength={120} className="field" /></Field>
            <Field label="Detalhes *" hint="Quanto mais claro, melhores as propostas. Não coloque telefone nem endereço completo aqui."><textarea value={d.description} onChange={(e) => set({ description: e.target.value })} maxLength={3000} rows={5} className="field min-h-32 py-2" placeholder="O que é, quantidade ou tamanho, material, se já tem algo pronto, melhor horário…" /></Field>
            {questions.length > 0 && <div className="grid gap-3 sm:grid-cols-2">{questions.map((q) => (
              <Field key={q.key} label={q.label}>{q.options ? <select value={d.answers[q.label] ?? ''} onChange={(e) => set({ answers: { ...d.answers, [q.label]: e.target.value } })} className="field"><option value="">—</option>{q.options.map((o) => <option key={o}>{o}</option>)}</select>
                : <input value={d.answers[q.label] ?? ''} onChange={(e) => set({ answers: { ...d.answers, [q.label]: e.target.value } })} maxLength={120} className="field" />}</Field>
            ))}</div>}
            <fieldset><legend className="label">Para quando?</legend><div className="grid grid-cols-2 gap-2 sm:grid-cols-4">{c && Object.entries(c.urgency).map(([k, v]) => <button type="button" key={k} onClick={() => set({ urgency: k })} className={`rounded-xl border p-3 text-sm font-bold ${d.urgency === k ? 'border-ink bg-ink text-paper' : 'border-black/10 hover:border-ink'}`}>{v}</button>)}</div></fieldset>
            <div className="grid gap-3 sm:grid-cols-2">
              <Field label="Quanto pretende gastar? (opcional)" hint="Ajuda o profissional, mas não é obrigatório."><input inputMode="decimal" value={d.budget} onChange={(e) => set({ budget: e.target.value })} placeholder="R$" className="field" /></Field>
              <label className="flex items-center gap-2 self-end pb-3 text-sm"><input type="checkbox" checked={d.remote} onChange={(e) => set({ remote: e.target.checked })} className="size-4 accent-ink" /> Pode ser online / a distância</label>
            </div>
            <p className="flex items-start gap-2 rounded-xl bg-[#fff8d6] p-3 text-sm"><Lightbulb size={18} className="mt-0.5 shrink-0" /> Depois de enviar, você pode mandar fotos do local ou do problema.</p>
          </div>
        )}
        {step === 2 && (
          <div className="space-y-4">
            <h2 className="text-xl font-black">Onde é o serviço?</h2>
            <IbgeLocation
              value={{ municipality_id: d.place?.id ?? null, city: d.place, region_id: d.regionId, neighborhood: d.neighborhood, gps: d.gps ?? null }}
              onChange={(v) => { const place = v.municipality_id && v.city?.name ? { id: v.municipality_id, name: v.city.name, uf: v.city.uf } : null; set({ place, regionId: v.region_id, neighborhood: v.neighborhood, gps: v.gps }); if (place) savePlace(place) }}
              gpsLabel="Usar o GPS do local do serviço (opcional)"
              gpsHelp="Se você estiver no local, o GPS ajuda a avisar quem está mais perto. Os profissionais não veem o ponto: só o bairro e a distância aproximada. O endereço completo você passa depois, para quem contratar." />
          </div>
        )}
        {step === 3 && (
          <div className="space-y-4">
            <h2 className="text-xl font-black">Confira e envie</h2>
            <dl className="space-y-2 rounded-2xl bg-mist p-4 text-sm">
              <div><dt className="font-bold">Serviço</dt><dd>{service?.name}</dd></div>
              <div><dt className="font-bold">Resumo</dt><dd>{d.title}</dd></div>
              <div><dt className="font-bold">Detalhes</dt><dd className="whitespace-pre-line">{d.description}</dd></div>
              {Object.entries(d.answers).filter(([, v]) => v).map(([k, v]) => <div key={k}><dt className="font-bold">{k}</dt><dd>{v}</dd></div>)}
              <div><dt className="font-bold">Onde</dt><dd>{[d.neighborhood, regions.find((r) => String(r.id) === d.regionId)?.name, d.place && `${d.place.name} - ${d.place.uf}`].filter(Boolean).join(', ')}{d.gps ? ' · com GPS' : ''}</dd></div>
              <div><dt className="font-bold">Quando</dt><dd>{c?.urgency[d.urgency]}</dd></div>
            </dl>
            {!token ? <LoginHint text="Entre para enviar o pedido (o rascunho fica guardado)." /> : <>
              <label className="flex items-start gap-2 text-sm"><input type="checkbox" checked={adult} onChange={(e) => setAdult(e.target.checked)} className="mt-0.5 size-4 accent-ink" /> Tenho 18 anos ou mais e li as <Link to="/regras" target="_blank" className="underline">regras</Link>. Entendo que o pagamento é combinado direto com o profissional.</label>
              <ErrorNote error={send.error} />
              <button disabled={!adult || send.isPending} onClick={() => send.mutate()} className="btn-primary w-full text-base">{send.isPending ? <Loader2 className="animate-spin" size={18} /> : <Send size={18} />} Enviar pedido grátis</button>
            </>}
          </div>
        )}
        {step < 3 && (
          <div className="mt-6 flex justify-between gap-3">
            <button onClick={() => setStep((s) => Math.max(0, s - 1))} disabled={step === 0} className="btn-ghost border border-black/10"><ArrowLeft size={18} /> Voltar</button>
            {step > 0 && <button onClick={() => setStep((s) => s + 1)} disabled={!canNext} className="btn-dark">Continuar <ArrowRight size={18} /></button>}
          </div>
        )}
        {step === 3 && <button onClick={() => setStep(2)} className="btn-ghost mt-3 border border-black/10"><ArrowLeft size={18} /> Voltar</button>}
      </div>
    </div>
  )
}

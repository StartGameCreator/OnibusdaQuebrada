import { useEffect, useState, type FormEvent } from 'react'
import { Link, useParams } from 'react-router'
import { useMutation, useQuery } from '@tanstack/react-query'
import { BadgeCheck, Bus, Calendar, Check, ChevronRight, Clock, Flag, Fuel, Gauge, MapPin, MessageCircle, Navigation, Palette, Pencil, Repeat2, Settings2, Share2, ShieldAlert, Store, TriangleAlert } from 'lucide-react'
import { api } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { Gallery } from '@/components/Gallery'
import { LocationMap } from '@/components/LocationMap'
import { CarCard, CompareToggle, FavoriteButton } from '@/components/CarCard'
import { FinancingSimulator } from '@/components/Financing'
import { FipeLine } from '@/components/FipeLine'
import { fipeYear } from '@/components/FipePicker'
import { fipeDiff, fipeDiffText } from '@/fipe'
import { brl, HISTORY_WARN_TEXT, km, parseMoney, useCatalog, years } from '@/lib'
import { ECOSYSTEM } from '@/ecosystem'
import type { Advertiser, Card, Detail } from '@/types'

function LeadForm({ id, price, advertiser }: { id: number; price: number; advertiser: Advertiser }) {
  const [f, setF] = useState({ name: '', phone: '', email: '', message: 'Olá! Tenho interesse no veículo. Ainda está disponível?', offer: '', trade: '', financing: false, accept: false, website: '' })
  const send = useMutation({ mutationFn: () => api(`/carangos/${id}/leads`, { method: 'POST', body: { name: f.name, phone: f.phone || null, email: f.email || null, message: f.message, offer_cents: parseMoney(f.offer), trade_vehicle: f.trade || null, wants_financing: f.financing, accept_privacy: f.accept, website: f.website } }) })
  const wa = useMutation({ mutationFn: () => api<{ data: { url: string } }>(`/carangos/${id}/whatsapp`, { method: 'POST' }), onSuccess: (r) => window.open(r.data.url, '_blank', 'noopener') })
  const submit = (e: FormEvent) => { e.preventDefault(); send.mutate() }
  if (send.isSuccess) return <div className="rounded-2xl bg-[#0aac23]/10 p-4"><p className="flex items-center gap-2 font-bold"><Check /> Mensagem enviada!</p><p className="text-sm">{advertiser.name} vai receber seu contato. Antes de pagar qualquer coisa, leia a <Link to="/compra-segura" className="underline">compra segura</Link>.</p></div>
  return (
    <form onSubmit={submit} className="space-y-2">
      {advertiser.whatsapp && <button type="button" onClick={() => wa.mutate()} disabled={wa.isPending} className="btn w-full bg-[#128C7E] text-white hover:bg-[#0e7266]"><MessageCircle size={18} /> Conversar no WhatsApp</button>}
      {wa.error && <p role="alert" className="text-sm text-red-700">{(wa.error as Error).message}</p>}
      <p className="pt-1 text-center text-xs font-bold uppercase tracking-widest text-neutral-500">ou mande uma proposta</p>
      <input required minLength={2} maxLength={80} value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} placeholder="Seu nome" aria-label="Seu nome" className="field" />
      <div className="grid grid-cols-2 gap-2"><input inputMode="tel" value={f.phone} onChange={(e) => setF({ ...f, phone: e.target.value })} placeholder="Celular" aria-label="Celular" className="field" /><input type="email" value={f.email} onChange={(e) => setF({ ...f, email: e.target.value })} placeholder="E-mail" aria-label="E-mail" className="field" /></div>
      <textarea required minLength={5} maxLength={2000} rows={3} value={f.message} onChange={(e) => setF({ ...f, message: e.target.value })} aria-label="Mensagem" className="field min-h-24 py-2" />
      <details className="rounded-xl bg-mist p-3 text-sm">
        <summary className="cursor-pointer font-bold">Fazer proposta, oferecer troca ou financiar</summary>
        <div className="mt-2 space-y-2">
          <label className="block font-semibold">Minha proposta (R$)<input inputMode="decimal" value={f.offer} onChange={(e) => setF({ ...f, offer: e.target.value })} placeholder={(price / 100).toLocaleString('pt-BR')} className="field mt-1" /></label>
          <label className="block font-semibold">Tenho um veículo para dar na troca<input maxLength={120} value={f.trade} onChange={(e) => setF({ ...f, trade: e.target.value })} placeholder="Ex.: Uno Way 2014, 98 mil km" className="field mt-1" /></label>
          <label className="flex items-center gap-2"><input type="checkbox" className="size-4 accent-ink" checked={f.financing} onChange={(e) => setF({ ...f, financing: e.target.checked })} /> Quero financiar</label>
        </div>
      </details>
      <input tabIndex={-1} autoComplete="off" value={f.website} onChange={(e) => setF({ ...f, website: e.target.value })} className="hidden" aria-hidden="true" />
      <label className="flex items-start gap-2 text-xs"><input type="checkbox" required checked={f.accept} onChange={(e) => setF({ ...f, accept: e.target.checked })} className="mt-0.5 size-4 accent-ink" /> Concordo em enviar meus dados para o anunciante responder. <Link to="/privacidade" className="underline">Privacidade</Link></label>
      {send.error && <p role="alert" className="rounded bg-red-50 p-2 text-sm text-red-800">{(send.error as Error).message}</p>}
      <button className="btn-dark w-full" disabled={send.isPending}>Enviar mensagem</button>
    </form>
  )
}

export function VehiclePage() {
  const { slugId = '' } = useParams()
  const id = Number(slugId.split('-').pop())
  const token = useAuthStore((s) => s.token)
  const c = useCatalog()
  const q = useQuery({ queryKey: ['vehicle', id, !!token], queryFn: () => api<{ data: Detail }>(`/carangos/${id}`), enabled: id > 0, retry: false })
  const l = q.data?.data
  const [reporting, setReporting] = useState(false)
  const [reason, setReason] = useState('scam')
  const [details, setDetails] = useState('')
  const [copied, setCopied] = useState(false)
  const report = useMutation({ mutationFn: () => api(`/carangos/${id}/report`, { method: 'POST', body: { reason, details: details || null } }) })
  useEffect(() => { if (l) document.title = `${l.title} · ${brl(l.price_cents)} | Carangos da Quebrada` }, [l])

  if (q.isLoading) return <div className="mx-auto max-w-6xl animate-pulse px-4 py-6"><div className="h-[420px] rounded-2xl bg-white" /></div>
  if (q.error || !l) return <div className="mx-auto max-w-xl px-4 py-16 text-center"><h1 className="text-3xl font-black">{(q.error as Error | null)?.message?.includes('vendido') ? 'Este veículo foi vendido' : 'Anúncio não encontrado'}</h1><p className="mt-2 text-neutral-600">Veja outras ofertas parecidas.</p><Link to="/comprar" className="btn-dark mt-6">Ver ofertas</Link></div>
  // Celular: abre a folha de compartilhar do aparelho (WhatsApp, Instagram…). Computador: copia o link.
  const share = () => {
    const url = `${location.origin}${l.url_path}`
    if (navigator.share) void navigator.share({ title: l.title, text: `${l.title} · ${brl(l.price_cents)}`, url }).catch(() => {})
    else void navigator.clipboard?.writeText(url).then(() => { setCopied(true); setTimeout(() => setCopied(false), 2500) })
  }
  const waShare = `https://wa.me/?text=${encodeURIComponent(`${l.title} · ${brl(l.price_cents)} ${location.origin}${l.url_path}`)}`
  const where = [l.neighborhood, l.region && l.region !== l.neighborhood ? l.region : null, l.municipality].filter(Boolean).join(', ')
  const specs: [typeof Gauge, string, string | null][] = [
    [Calendar, 'Ano', years(l)], [Gauge, 'Quilometragem', km(l.km)], [Settings2, 'Câmbio', l.transmission_label], [Fuel, 'Combustível', l.fuel_label],
    [Palette, 'Cor', l.color_label], [Store, l.type === 'motorcycle' ? 'Estilo' : 'Carroceria', l.body_label],
  ]
  const extra: [string, string | null][] = [['Portas', l.doors ? String(l.doors) : null], ['Cilindrada', l.engine_cc ? `${l.engine_cc} cc` : null], ['Final da placa', l.plate_final !== null ? String(l.plate_final) : null]]
  const warns = l.history.filter((h) => h.warning)
  const diff = l.fipe?.price_cents ? fipeDiff(l.price_cents, l.fipe.price_cents) : null

  return (
    <div className="mx-auto max-w-6xl px-3 py-4 sm:px-4 sm:py-6">
      <nav aria-label="Caminho" className="mb-3 flex flex-wrap items-center gap-1 text-sm text-neutral-500"><Link to="/" className="hover:underline">Início</Link><ChevronRight size={14} /><Link to={l.type === 'motorcycle' ? '/motos' : '/carros'} className="hover:underline">{c?.types[l.type] ?? 'Veículos'}</Link><ChevronRight size={14} /><span>{l.brand}</span></nav>
      {l.mine && <p className="mb-3 flex flex-wrap items-center justify-between gap-2 rounded-xl bg-ink p-3 text-paper">Este anúncio é seu. <Link to={`/vender/${l.id}`} className="inline-flex items-center gap-1 font-bold text-brand underline"><Pencil size={14} /> Editar</Link></p>}
      <div className="grid gap-6 lg:grid-cols-[1fr_380px]">
        <div className="min-w-0 space-y-6">
          <Gallery photos={l.photos ?? []} title={l.title} />

          <header className="rounded-2xl bg-white p-5 ring-1 ring-black/5 lg:hidden">
            <h1 className="text-2xl font-black uppercase leading-tight">{l.brand} {l.model}</h1>
            <p className="text-neutral-600">{l.version}</p>
            <div className="mt-2 flex items-center justify-between gap-2"><p className="text-3xl font-black">{brl(l.price_cents)}</p><button onClick={share} aria-label="Compartilhar anúncio" className="btn-dark min-h-10 px-3 text-sm"><Share2 size={16} /> {copied ? 'Copiado!' : 'Compartilhar'}</button></div>
            <FipeLine c={l} className="mt-1" />
          </header>

          <section className="rounded-2xl bg-white p-5 ring-1 ring-black/5">
            <h2 className="mb-3 text-lg font-black">Ficha do veículo</h2>
            <dl className="grid grid-cols-2 gap-3 sm:grid-cols-3">
              {specs.filter(([, , v]) => v).map(([I, t, v]) => <div key={t} className="rounded-xl bg-mist p-3"><dt className="flex items-center gap-1 text-xs text-neutral-500"><I size={14} /> {t}</dt><dd className="font-bold">{v}</dd></div>)}
              {extra.filter(([, v]) => v).map(([t, v]) => <div key={t} className="rounded-xl bg-mist p-3"><dt className="text-xs text-neutral-500">{t}</dt><dd className="font-bold">{v}</dd></div>)}
            </dl>
            {l.features.length > 0 && <><h3 className="mb-2 mt-5 font-black">Itens</h3><ul className="grid grid-cols-1 gap-1.5 text-sm sm:grid-cols-2">{l.features.map((f) => <li key={f.key} className="flex items-center gap-2"><Check size={16} className="text-[#0a7d1b]" />{f.label}</li>)}</ul></>}
          </section>

          {l.history.length > 0 && (
            <section className="rounded-2xl bg-white p-5 ring-1 ring-black/5">
              <h2 className="text-lg font-black">Histórico</h2>
              <p className="mb-3 text-xs text-neutral-500">Declarado pelo anunciante. Confira tudo no documento (CRLV), na consulta do Detran e numa vistoria cautelar.</p>
              <ul className="flex flex-wrap gap-2">{l.history.map((h) => <li key={h.key} className={`rounded-full px-3 py-1 text-sm font-bold ${h.warning ? 'bg-amber-100 text-amber-900' : 'bg-mist'}`}>{h.warning ? <TriangleAlert size={14} className="mr-1 inline" /> : <Check size={14} className="mr-1 inline text-[#0a7d1b]" />}{h.label}</li>)}</ul>
              {warns.map((w) => <p key={w.key} className="mt-3 rounded-xl bg-amber-50 p-3 text-sm text-amber-950"><b>{w.label}.</b> {HISTORY_WARN_TEXT[w.key]}</p>)}
            </section>
          )}

          <section className="rounded-2xl bg-white p-5 ring-1 ring-black/5">
            <h2 className="mb-2 text-lg font-black">Sobre o veículo</h2>
            <p className="whitespace-pre-line leading-relaxed">{l.description}</p>
            <p className="mt-3 text-xs text-neutral-500">Anúncio {l.id} · {l.views ?? 0} visualizações · as informações são de responsabilidade do anunciante.</p>
          </section>

          {l.fipe?.price_cents && (
            <section className="rounded-2xl bg-white p-5 ring-1 ring-black/5">
              <h2 className="text-lg font-black">Tabela FIPE</h2>
              <p className="mt-1 text-sm text-neutral-600">{l.fipe.brand} {l.fipe.model} · {fipeYear(l.fipe)} · {l.fipe.fuel} · referência {l.fipe.reference_month} · código {l.fipe.fipe_code}</p>
              <p className="mt-2 text-2xl font-black">{brl(l.fipe.price_cents)}</p>
              {diff !== null && <p className="text-sm">Este anúncio está <b>{fipeDiffText(diff)}</b>.{diff <= -25 && ' Preço muito abaixo da FIPE é sinal comum de golpe: veja o carro pessoalmente antes de qualquer pagamento.'}</p>}
              <p className="mt-2 text-xs text-neutral-500">A FIPE é uma média de preços de referência, não o valor exato deste veículo. A versão foi escolhida pelo anunciante: confira se é a mesma do documento.</p>
            </section>
          )}

          {(l.point || l.advertiser?.maps_url) && (
            <section className="rounded-2xl bg-white p-5 ring-1 ring-black/5">
              <h2 className="mb-1 flex items-center gap-2 text-lg font-black"><MapPin /> {l.point?.store || (!l.point && l.advertiser?.maps_url) ? 'Onde fica a loja' : 'Onde está'}</h2>
              <p className="mb-3 text-sm text-neutral-600">
                {l.point?.store ? [l.advertiser?.name, l.advertiser?.address].filter(Boolean).join(' · ')
                  : l.point?.exact ? `${where}. Local marcado pelo vendedor: combine a visita antes de ir.`
                  : l.point ? `${where}. Área aproximada: o endereço do vendedor não aparece aqui.` : where}
              </p>
              {l.point && <LocationMap point={l.point} />}
              <div className="mt-3 flex flex-wrap gap-2">
                {l.point?.exact && <a href={`https://www.google.com/maps/dir/?api=1&destination=${l.point.lat},${l.point.lng}`} target="_blank" rel="noopener noreferrer nofollow" className="btn-dark"><Navigation size={18} /> Como chegar</a>}
                {l.advertiser?.maps_url && <a href={l.advertiser.maps_url} target="_blank" rel="noopener noreferrer nofollow" className="btn-ghost border border-neutral-300"><Store size={18} /> Ver a loja no Google</a>}
              </div>
            </section>
          )}
          {!!l.meeting_points?.length && (
            <section className="rounded-2xl bg-white p-5 ring-1 ring-black/5">
              <h2 className="mb-1 flex items-center gap-2 text-lg font-black"><Bus /> Primeiro encontro em lugar movimentado</h2>
              <p className="mb-3 text-sm text-neutral-600">Para ver o veículo pela primeira vez, combine num terminal de ônibus perto (tem gente e câmera). O test drive e a vistoria vêm depois.</p>
              <ul className="space-y-2">{l.meeting_points.map((m) => <li key={m.id} className="flex items-center justify-between gap-3 rounded-xl bg-mist p-3"><span><b className="block">{m.name}</b><span className="text-xs text-neutral-500">{m.distance_km.toLocaleString('pt-BR')} km da área do anúncio</span></span><a href={`${ECOSYSTEM.onibus.url}/mapa?lat=${m.lat}&lng=${m.lng}`} className="text-sm font-bold underline">Como chegar</a></li>)}</ul>
            </section>
          )}

          <FinancingSimulator priceCents={l.price_cents} />
        </div>

        <aside className="space-y-4 lg:sticky lg:top-32 lg:self-start">
          <div className="rounded-2xl bg-white p-5 ring-1 ring-black/5">
            <div className="hidden lg:block">
              {l.condition === 'new' && <span className="rounded bg-ink px-1.5 text-[11px] font-extrabold uppercase text-brand">0 km</span>}
              <h1 className="text-2xl font-black uppercase leading-tight">{l.brand} {l.model}</h1>
              <p className="text-neutral-600">{l.version}</p>
              <p className="mt-3 text-4xl font-black tracking-tight">{brl(l.price_cents)}</p>
              <FipeLine c={l} className="mt-1" />
            </div>
            <div className="mt-2 flex flex-wrap gap-1.5 text-xs font-bold">
              {l.negotiable && <span className="rounded bg-mist px-2 py-1">Aceita proposta</span>}
              {l.accepts_trade && <span className="inline-flex items-center gap-1 rounded bg-mist px-2 py-1"><Repeat2 size={12} /> Aceita troca</span>}
              {l.accepts_financing && <span className="rounded bg-mist px-2 py-1">Facilita financiamento</span>}
            </div>
            <div className="mt-3 flex items-center gap-2"><FavoriteButton id={l.id} initial={l.favorite} className="ring-1 ring-black/10" /><CompareToggle id={l.id} className="min-h-9" /><button onClick={share} className="ml-auto inline-flex min-h-9 items-center gap-1 rounded-lg px-2 text-sm font-bold hover:bg-mist"><Share2 size={16} /> {copied ? 'Link copiado!' : 'Compartilhar'}</button></div>
            <a href={waShare} target="_blank" rel="noopener noreferrer" className="mt-2 inline-flex min-h-9 w-full items-center justify-center gap-2 rounded-lg bg-mist text-sm font-bold hover:bg-neutral-200"><MessageCircle size={16} /> Mandar para um amigo no WhatsApp</a>
          </div>

          {l.advertiser && (
            <div className="space-y-3 rounded-2xl bg-white p-5 ring-1 ring-black/5">
              <div>
                <p className="flex items-center gap-1 text-lg font-black">{l.advertiser.url_path ? <Link to={l.advertiser.url_path} className="hover:underline">{l.advertiser.name}</Link> : l.advertiser.name}{l.advertiser.verified && <BadgeCheck size={18} className="text-[#0a7d1b]" aria-label="Revenda com CNPJ conferido" />}</p>
                <p className="text-sm text-neutral-600">{l.advertiser.verified ? 'Revenda com CNPJ conferido' : l.advertiser.kind_label}{l.advertiser.city && ` · ${l.advertiser.city}`} · desde {l.advertiser.member_since}</p>
                {l.advertiser.address && <p className="mt-1 flex items-start gap-1 text-sm"><MapPin size={14} className="mt-0.5 shrink-0" />{l.advertiser.address}</p>}
                {l.advertiser.hours && <p className="flex items-start gap-1 text-sm"><Clock size={14} className="mt-0.5 shrink-0" />{l.advertiser.hours}</p>}
                {l.advertiser.new_account && <p className="mt-2 rounded bg-amber-100 px-2 py-1 text-xs font-bold text-amber-900">Conta nova: redobre a atenção.</p>}
              </div>
              {!l.mine && <LeadForm id={l.id} price={l.price_cents} advertiser={l.advertiser} />}
            </div>
          )}

          <div className="rounded-2xl bg-ink p-5 text-sm text-paper">
            <p className="flex items-center gap-2 font-black text-brand"><ShieldAlert size={18} /> Antes de pagar</p>
            <ul className="mt-2 list-disc space-y-1 pl-5 text-neutral-200">
              <li>Veja o carro e o documento pessoalmente, com o dono.</li>
              <li>Nunca pague sinal por Pix para “segurar”.</li>
              <li>O dinheiro vai para a conta de quem está no documento.</li>
              <li>Faça vistoria cautelar e consulte débitos no Detran.</li>
            </ul>
            <Link to="/compra-segura" className="mt-2 inline-block font-bold text-brand underline">Checklist completo</Link>
          </div>

          <div className="text-center">
            {!reporting ? <button onClick={() => setReporting(true)} className="inline-flex items-center gap-1 text-sm text-neutral-500 underline"><Flag size={14} /> Denunciar anúncio</button> : report.isSuccess ? <p className="text-sm">Obrigado. A moderação vai analisar.</p> : (
              <form onSubmit={(e) => { e.preventDefault(); report.mutate() }} className="space-y-2 rounded-2xl bg-white p-4 text-left ring-1 ring-black/5">
                <select value={reason} onChange={(e) => setReason(e.target.value)} className="field" aria-label="Motivo">{c && Object.entries(c.report_reasons).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select>
                <textarea maxLength={500} value={details} onChange={(e) => setDetails(e.target.value)} placeholder="Detalhes (opcional)" aria-label="Detalhes" className="field min-h-20 py-2" />
                <button className="btn-danger w-full" disabled={report.isPending}>Enviar denúncia</button>
              </form>
            )}
          </div>
        </aside>
      </div>

      {!!l.similar?.length && (
        <section className="mt-10">
          <h2 className="mb-3 text-2xl font-black">Outros {l.brand} na quebrada</h2>
          <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">{l.similar.slice(0, 8).map((x: Card) => <CarCard key={x.id} c={x} />)}</div>
        </section>
      )}
    </div>
  )
}

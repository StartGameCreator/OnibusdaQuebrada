import { useEffect, useState, type FormEvent } from 'react'
import { Link, useParams } from 'react-router'
import { useMutation, useQuery } from '@tanstack/react-query'
import { BadgeCheck, Check, ChevronRight, Flag, MapPin, MessageCircle, Share2, ShieldAlert } from 'lucide-react'
import { api, ApiError } from '@/services/api'
import { Gallery } from '@/components/Gallery'
import { LocationMap } from '@/components/LocationMap'
import { FavoriteButton, Features, PropertyCard } from '@/components/PropertyCard'
import { brl, KIND_LABEL, priceLabel, purposePath, useCatalog } from '@/lib'
import type { Card, Detail } from '@/types'

export function PropertyPage() {
  const { slugId = '' } = useParams()
  const id = Number(slugId.split('-').pop())
  const q = useQuery({ queryKey: ['property', id], queryFn: () => api<{ data: Detail }>(`/imoveis/${id}`), enabled: id > 0, retry: false })
  const p = q.data?.data
  useEffect(() => { if (p) document.title = `${p.title} · ${priceLabel(p.price_cents, p.purpose)} | Imóveis da Quebrada` }, [p])

  if (q.isLoading) return <div className="mx-auto max-w-7xl animate-pulse px-4 py-6"><div className="h-[460px] rounded-2xl bg-mist" /></div>
  if (q.error) {
    const e = q.error as ApiError & { similar?: Card[] }
    return (
      <div className="mx-auto max-w-3xl px-4 py-16 text-center">
        <h1 className="text-3xl font-black">{e.status === 410 ? e.message : 'Anúncio não encontrado'}</h1>
        <p className="mt-2 text-neutral-600">Veja outros imóveis parecidos na mesma região.</p>
        <Link to="/comprar" className="btn-dark mt-6">Buscar imóveis</Link>
      </div>
    )
  }
  if (!p) return null
  const where = [p.neighborhood, p.region && p.region !== p.neighborhood ? p.region : null, p.municipality ? `${p.municipality} - ${p.uf}` : null].filter(Boolean).join(', ')
  const monthly = p.purpose === 'rent' ? p.price_cents + (p.condo_fee_cents ?? 0) + Math.round((p.iptu_cents ?? 0) / 12) : null

  return (
    <div className="mx-auto max-w-7xl px-4 py-4 sm:py-6">
      <nav aria-label="Caminho" className="mb-3 flex flex-wrap items-center gap-1 text-sm text-neutral-500">
        <Link to="/" className="hover:underline">Início</Link><ChevronRight size={14} />
        <Link to={purposePath(p.purpose)} className="hover:underline">{p.purpose === 'rent' ? 'Alugar' : 'Comprar'}</Link><ChevronRight size={14} />
        <span>{p.type_label}</span>
      </nav>
      <Gallery photos={p.photos} title={p.title} />

      <div className="mt-6 grid gap-8 lg:grid-cols-[1fr_380px]">
        <div className="min-w-0 space-y-8">
          <header>
            <p className="text-sm font-bold uppercase tracking-wide text-neutral-500">{p.type_label} {p.purpose === 'rent' ? 'para alugar' : 'à venda'}</p>
            <h1 className="mt-1 text-2xl font-black leading-tight tracking-tight sm:text-3xl">{p.title}</h1>
            <p className="mt-2 flex items-center gap-1 text-neutral-600"><MapPin size={16} /> {p.address && p.address !== p.neighborhood ? `${p.address} · ` : ''}{where}</p>
            <div className="mt-4"><Features p={p} size={20} /></div>
          </header>

          <section aria-labelledby="desc-h">
            <h2 id="desc-h" className="mb-2 text-xl font-black">Sobre o imóvel</h2>
            <p className="whitespace-pre-line leading-relaxed text-neutral-800">{p.description}</p>
          </section>

          <section aria-labelledby="car-h">
            <h2 id="car-h" className="mb-3 text-xl font-black">Características</h2>
            <dl className="grid grid-cols-2 gap-3 sm:grid-cols-3">
              {[['Área', p.area_m2 ? `${p.area_m2} m²` : null], ['Área do terreno', p.land_area_m2 ? `${p.land_area_m2} m²` : null], ['Quartos', p.bedrooms || null], ['Suítes', p.suites || null], ['Banheiros', p.bathrooms || null], ['Vagas', p.parking || null],
                ['Mobiliado', p.furnished ? 'Sim' : null], ['Aceita pets', p.pets ? 'Sim' : null], ['Financiamento', p.accepts_financing ? 'Aceita' : null]]
                .filter(([, v]) => v !== null).map(([k, v]) => <div key={String(k)} className="rounded-xl bg-mist p-3"><dt className="text-xs text-neutral-500">{k}</dt><dd className="font-bold">{v}</dd></div>)}
            </dl>
            {p.amenities.length > 0 && <ul className="mt-4 grid grid-cols-1 gap-2 sm:grid-cols-2">{p.amenities.map((a) => <li key={a.key} className="flex items-center gap-2"><Check size={16} className="text-[#0aac23]" /> {a.label}</li>)}</ul>}
          </section>

          {p.point && (
            <section aria-labelledby="loc-h">
              <h2 id="loc-h" className="mb-1 text-xl font-black">Localização</h2>
              <p className="mb-3 text-sm text-neutral-600">{p.point.exact ? where : `Região aproximada (cerca de ${p.point.radius_m ?? 300} m). O endereço exato é informado pelo anunciante.`}</p>
              <LocationMap point={p.point} />
            </section>
          )}

          <div className="flex flex-wrap gap-3 text-sm text-neutral-500">
            <span>Código {p.id}</span><span>· {p.views.toLocaleString('pt-BR')} visualizações</span>{p.published_at && <span>· Publicado em {new Date(p.published_at).toLocaleDateString('pt-BR')}</span>}
            <ReportButton id={p.id} />
          </div>
        </div>

        <aside className="space-y-4 lg:sticky lg:top-20 lg:self-start">
          <div className="rounded-2xl border border-neutral-200 p-5 shadow-sm">
            <div className="flex items-start justify-between gap-2">
              <div><p className="text-sm text-neutral-500">{p.purpose === 'rent' ? 'Aluguel' : 'Venda'}</p><p className="text-3xl font-black tracking-tight">{priceLabel(p.price_cents, p.purpose)}</p></div>
              <div className="flex gap-2"><ShareButton title={p.title} /><FavoriteButton id={p.id} initial={p.favorite} className="ring-1 ring-black/10" /></div>
            </div>
            <dl className="mt-3 space-y-1 text-sm">
              {p.condo_fee_cents ? <div className="flex justify-between"><dt className="text-neutral-500">Condomínio</dt><dd>{brl(p.condo_fee_cents)}</dd></div> : null}
              {p.iptu_cents ? <div className="flex justify-between"><dt className="text-neutral-500">IPTU (ano)</dt><dd>{brl(p.iptu_cents)}</dd></div> : null}
              {monthly && (p.condo_fee_cents || p.iptu_cents) ? <div className="flex justify-between border-t border-neutral-200 pt-1 font-bold"><dt>Total por mês (aprox.)</dt><dd>{brl(monthly)}</dd></div> : null}
            </dl>
            <ContactBox id={p.id} title={p.title} whatsapp={!!p.advertiser?.whatsapp} />
          </div>
          {p.advertiser && (
            <div className="rounded-2xl bg-mist p-4 text-sm">
              <p className="text-xs uppercase text-neutral-500">Anunciado por</p>
              <p className="text-lg font-bold">{p.advertiser.name}</p>
              <p>{KIND_LABEL[p.advertiser.kind]}{p.advertiser.creci && ` · CRECI ${p.advertiser.creci}`}{p.advertiser.creci_verified && <span className="ml-1 inline-flex items-center gap-0.5 text-[#0aac23]"><BadgeCheck size={14} /> conferido</span>}</p>
              {p.advertiser.member_since && <p className="text-neutral-500">Anuncia desde {p.advertiser.member_since}</p>}
            </div>
          )}
          <p className="flex gap-2 rounded-2xl border border-amber-300 bg-amber-50 p-3 text-xs text-amber-900"><ShieldAlert size={16} className="shrink-0" /> Nunca faça depósito ou pague "sinal" antes de visitar o imóvel e conferir os documentos. <Link to="/seguranca" className="font-bold underline">Mais dicas</Link></p>
        </aside>
      </div>

      {p.similar.length > 0 && (
        <section className="mt-12" aria-labelledby="sim-h">
          <h2 id="sim-h" className="mb-4 text-2xl font-black">Parecidos na região</h2>
          <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">{p.similar.map((s) => <PropertyCard key={s.id} p={s} />)}</div>
        </section>
      )}
    </div>
  )
}

function ShareButton({ title }: { title: string }) {
  const [ok, setOk] = useState(false)
  const share = async () => {
    const url = location.href
    if (navigator.share) { try { await navigator.share({ title, url }); return } catch { /* cancelado */ } }
    await navigator.clipboard?.writeText(url)
    setOk(true); setTimeout(() => setOk(false), 2000)
  }
  return <button onClick={share} aria-label="Compartilhar" className="grid size-9 place-items-center rounded-full bg-white shadow ring-1 ring-black/10">{ok ? <Check size={18} /> : <Share2 size={18} />}</button>
}

function ContactBox({ id, title, whatsapp }: { id: number; title: string; whatsapp: boolean }) {
  const [f, setF] = useState({ name: '', email: '', phone: '', message: `Olá! Tenho interesse no imóvel "${title}". Ainda está disponível?`, website: '', accept_privacy: false })
  const send = useMutation({ mutationFn: () => api('/imoveis/' + id + '/leads', { method: 'POST', body: { ...f, email: f.email || undefined, phone: f.phone || undefined } }) })
  const wa = useMutation({ mutationFn: () => api<{ data: { url: string } }>(`/imoveis/${id}/whatsapp`, { method: 'POST' }), onSuccess: (r) => { window.open(r.data.url, '_blank', 'noopener') } })
  if (send.isSuccess) return <p className="mt-4 rounded-xl bg-[#0aac23]/10 p-4 text-sm font-semibold text-[#065f13]">Mensagem enviada! O anunciante vai responder pelo contato que você informou.</p>
  const submit = (e: FormEvent) => { e.preventDefault(); send.mutate() }
  return (
    <div className="mt-4 space-y-3">
      {whatsapp && <button onClick={() => wa.mutate()} disabled={wa.isPending} className="btn w-full bg-[#25D366] text-white hover:bg-[#1ebe5a]"><MessageCircle size={20} /> Conversar no WhatsApp</button>}
      <form onSubmit={submit} className="space-y-2 text-sm">
        <p className="font-bold">{whatsapp ? 'Ou envie uma mensagem' : 'Envie uma mensagem'}</p>
        <input required minLength={2} maxLength={80} placeholder="Seu nome" value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} className="h-11 w-full rounded-lg border border-neutral-300 px-3" aria-label="Seu nome" />
        <div className="grid grid-cols-2 gap-2">
          <input type="email" placeholder="E-mail" value={f.email} onChange={(e) => setF({ ...f, email: e.target.value })} className="h-11 w-full rounded-lg border border-neutral-300 px-3" aria-label="E-mail" />
          <input type="tel" placeholder="Telefone" value={f.phone} onChange={(e) => setF({ ...f, phone: e.target.value })} className="h-11 w-full rounded-lg border border-neutral-300 px-3" aria-label="Telefone" />
        </div>
        <textarea required minLength={5} maxLength={2000} rows={3} value={f.message} onChange={(e) => setF({ ...f, message: e.target.value })} className="w-full rounded-lg border border-neutral-300 px-3 py-2" aria-label="Mensagem" />
        <input tabIndex={-1} autoComplete="off" value={f.website} onChange={(e) => setF({ ...f, website: e.target.value })} className="hidden" aria-hidden="true" />
        <label className="flex items-start gap-2 text-xs text-neutral-600"><input type="checkbox" required checked={f.accept_privacy} onChange={(e) => setF({ ...f, accept_privacy: e.target.checked })} className="mt-0.5 size-4 accent-ink" /> Autorizo enviar meus dados de contato ao anunciante deste imóvel. <Link to="/privacidade" className="underline">Privacidade</Link></label>
        {(send.error || wa.error) && <p role="alert" className="rounded bg-red-50 p-2 text-xs text-red-800">{((send.error || wa.error) as Error).message}</p>}
        <button disabled={send.isPending || (!f.email && !f.phone)} className="btn-dark w-full">Enviar mensagem</button>
        {!f.email && !f.phone && <p className="text-xs text-neutral-500">Informe e-mail ou telefone para receber a resposta.</p>}
      </form>
    </div>
  )
}

function ReportButton({ id }: { id: number }) {
  const c = useCatalog()
  const [open, setOpen] = useState(false)
  const [reason, setReason] = useState('scam')
  const m = useMutation({ mutationFn: () => api(`/imoveis/${id}/report`, { method: 'POST', body: { reason } }) })
  if (m.isSuccess) return <span className="text-[#0aac23]">· Denúncia enviada. Obrigado!</span>
  return open ? (
    <span className="flex items-center gap-2">· <select value={reason} onChange={(e) => setReason(e.target.value)} className="rounded border border-neutral-300 px-1 py-0.5 text-sm">{c && Object.entries(c.report_reasons).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select><button onClick={() => m.mutate()} className="font-semibold text-red-700 underline">Enviar</button></span>
  ) : <button onClick={() => setOpen(true)} className="flex items-center gap-1 hover:text-red-700">· <Flag size={14} /> Denunciar anúncio</button>
}

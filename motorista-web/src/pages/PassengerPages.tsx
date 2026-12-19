import { useEffect, useMemo, useState } from 'react'
import { Link, useParams } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { BadgePercent, ExternalLink, MapPin, Ticket } from 'lucide-react'
import { api } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { STATUS_LABEL, brl, clock, day, decodePolyline, km, mins, useCatalog } from '@/lib'
import { Avatar, Box, Empty, ErrorNote, LoginHint, Page, Stars } from '@/components/Bits'
import { CopyText, RateBox } from '@/components/RideBits'
import { RideMap, type MapMarker, type MarkerKind } from '@/components/RideMap'
import { CityPicker } from '@/components/CityPicker'
import type { Promo, Ride } from '@/types'

function RideLine({ r }: { r: Ride }) {
  return (
    <Link to={`/corrida/${r.id}`} className="flex items-center gap-3 rounded-2xl bg-white p-3 shadow-[var(--shadow-fluent)] hover:ring-2 hover:ring-brand">
      <div className="min-w-0 flex-1">
        <p className="text-xs text-neutral-500">{day(r.times.created)} · {clock(r.times.created)} · {r.category_label}</p>
        <p className="truncate font-semibold">{r.dest.address}</p>
        <p className="text-xs text-neutral-500">{r.driver?.name ?? '—'} · {STATUS_LABEL[r.status]}</p>
      </div>
      <b className="tabular-nums">{r.status === 'completed' ? brl(r.final_cents ?? 0) : ''}</b>
    </Link>
  )
}

/** Resumo de uma corrida (avaliar, Pix do motorista, cupons). */
export function RideSummaryPage() {
  const { id } = useParams()
  const token = useAuthStore((s) => s.token)
  const c = useCatalog()
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['mdq-ride', Number(id)], queryFn: () => api<{ data: Ride }>(`/motorista/corridas/${id}`), enabled: !!token })
  const coupons = useQuery({ queryKey: ['mdq-coupons'], queryFn: () => api<{ data: { id: number; code: string; title: string; benefit: string | null; merchant_name: string; valid: boolean; created_at: string }[] }>('/motorista/cupons'), enabled: !!token })
  if (!token) return <div className="px-4 py-10"><LoginHint /></div>
  const r = q.data?.data
  if (!r) return <div className="px-4 py-10"><ErrorNote error={q.error} /></div>
  const mine = (coupons.data?.data ?? []).filter((x) => x.valid).slice(0, 3)
  return (
    <Page title={STATUS_LABEL[r.status]} lead={`${r.category_label} · ${day(r.times.created)} · código ${r.code}`}>
      {['expired', 'declined'].includes(r.status) && <Box><p>{r.driver?.name ?? 'O motorista'} não pôde aceitar. Escolha outro motorista — sua rota está salva nos recentes.</p><Link to="/" className="btn-primary mt-3 w-full">Escolher outro motorista</Link></Box>}
      {r.status === 'cancelled' && <Box><p>Corrida cancelada{r.cancelled_by === 'driver' ? ' pelo motorista' : r.cancelled_by === 'passenger' ? ' por você' : ''}{r.cancel_reason ? `: ${r.cancel_reason}` : ''}.</p><Link to="/" className="btn-primary mt-3 w-full">Pedir outra corrida</Link></Box>}
      <Box>
        <p className="flex items-start gap-2 text-sm"><MapPin size={16} className="mt-0.5 text-ok" />{r.origin.address}</p>
        <p className="mt-1 flex items-start gap-2 text-sm"><MapPin size={16} className="mt-0.5" />{r.dest.address}</p>
        <p className="mt-2 text-xs text-neutral-500">{km(r.distance_m)} · {mins(r.duration_s)}{r.times.started && r.times.completed && ` · embarque ${clock(r.times.started)}, chegada ${clock(r.times.completed)}`}</p>
        {r.driver && <div className="mt-3 flex items-center gap-3 border-t pt-3"><Avatar url={r.driver.avatar} name={r.driver.name} size={44} /><div className="flex-1"><p className="font-bold">{r.driver.name} <Stars value={r.driver.rating} small /></p><p className="text-xs text-neutral-500">{r.vehicle?.make} {r.vehicle?.model} · {r.vehicle?.plate}</p></div>
          {r.status === 'completed' && <div className="text-right"><p className="text-xs text-neutral-500">{r.payment_label}</p><p className="text-xl font-black">{brl(r.final_cents ?? 0)}</p></div>}</div>}
      </Box>
      {r.status === 'completed' && r.pix && <Box><p className="font-bold">Pix do motorista</p><p className="break-all font-mono">{r.pix.pix_key}</p>{r.pix.pix_name && <p className="text-xs">Em nome de {r.pix.pix_name}</p>}<div className="mt-2"><CopyText text={r.pix.pix_key} label="Copiar chave Pix" /></div></Box>}
      {r.status === 'completed' && !r.rated?.includes('passenger') && c && <RateBox url={`/motorista/corridas/${r.id}/avaliar`} tags={c.rating_tags.driver} who={`a corrida com ${r.driver?.name ?? 'o motorista'}`} onDone={() => void qc.invalidateQueries({ queryKey: ['mdq-ride', r.id] })} />}
      {r.status === 'completed' && r.rated?.includes('passenger') && <p className="rounded-2xl bg-[#e6f4ea] p-3 text-sm text-ok">Obrigado pela avaliação!</p>}
      {r.status === 'completed' && !!mine.length && <Box><p className="flex items-center gap-2 font-bold"><Ticket size={18} /> Cupons de lojas liberados</p>{mine.map((x) => <p key={x.id} className="mt-2 text-sm"><b>{x.merchant_name}</b>: {x.benefit} — código <span className="font-mono font-bold">{x.code}</span></p>)}<Link to="/cupons" className="mt-2 inline-block text-sm font-bold underline">Ver todos os cupons</Link></Box>}
    </Page>
  )
}

export function MyRidesPage() {
  const token = useAuthStore((s) => s.token)
  const q = useQuery({ queryKey: ['mdq-my-rides'], queryFn: () => api<{ data: Ride[] }>('/motorista/corridas'), enabled: !!token })
  if (!token) return <div className="px-4 py-10"><LoginHint /></div>
  return (
    <Page title="Minhas corridas">
      <ErrorNote error={q.error} />
      {q.data && !q.data.data.length && <Empty title="Nenhuma corrida ainda."><Link to="/" className="font-bold underline">Pedir a primeira</Link></Empty>}
      <div className="space-y-2">{q.data?.data.map((r) => <RideLine key={r.id} r={r} />)}</div>
    </Page>
  )
}

export function CouponsPage() {
  const token = useAuthStore((s) => s.token)
  const qc = useQueryClient()
  type Coupon = { id: number; code: string; title: string; benefit: string | null; merchant_name: string; merchant_url: string | null; merchant_address: string | null; valid: boolean; used_at: string | null; ends_at: string | null; created_at: string }
  const q = useQuery({ queryKey: ['mdq-coupons'], queryFn: () => api<{ data: Coupon[] }>('/motorista/cupons'), enabled: !!token })
  const used = useMutation({ mutationFn: (id: number) => api(`/motorista/cupons/${id}/usado`, { method: 'POST' }), onSuccess: () => void qc.invalidateQueries({ queryKey: ['mdq-coupons'] }) })
  if (!token) return <div className="px-4 py-10"><LoginHint /></div>
  return (
    <Page title="Meus cupons" lead="Cupons de lojistas da quebrada liberados nas suas corridas. Mostre o código na loja.">
      {q.data && !q.data.data.length && <Empty title="Nenhum cupom ainda.">Faça corridas para liberar benefícios das lojas parceiras. <Link to="/promocoes" className="font-bold underline">Ver promoções</Link></Empty>}
      <div className="grid gap-3 sm:grid-cols-2">
        {q.data?.data.map((x) => (
          <div key={x.id} className={`rounded-3xl border-2 border-dashed p-4 ${x.valid ? 'border-ink bg-white' : 'border-black/10 bg-white/60 opacity-70'}`}>
            <p className="text-xs font-bold uppercase tracking-widest text-neutral-500">{x.merchant_name}</p>
            <p className="font-black">{x.title}</p>{x.benefit && <p className="text-sm">{x.benefit}</p>}
            <p className="mt-2 font-mono text-2xl font-black tracking-widest">{x.code}</p>
            {x.merchant_address && <p className="mt-1 text-xs text-neutral-500">{x.merchant_address}</p>}
            <div className="mt-2 flex flex-wrap gap-2">
              {x.merchant_url && <a href={x.merchant_url} target="_blank" rel="noopener noreferrer" className="chip gap-1">Ver loja <ExternalLink size={13} /></a>}
              {x.valid ? <button onClick={() => used.mutate(x.id)} className="chip">Marcar como usado</button> : <span className="chip">{x.used_at ? 'Usado' : 'Vencido'}</span>}
            </div>
          </div>
        ))}
      </div>
    </Page>
  )
}

export function PromosPage() {
  const [city, setCity] = useState<{ id: number; uf: string; name: string } | null>(() => { try { return JSON.parse(localStorage.getItem('mdq-city') ?? 'null') } catch { return null } })
  useEffect(() => { try { if (city) localStorage.setItem('mdq-city', JSON.stringify(city)) } catch { /* */ } }, [city])
  const q = useQuery({ queryKey: ['mdq-promos', city?.id], queryFn: () => api<{ data: Promo[] }>(`/motorista/promocoes${city ? `?municipality_id=${city.id}&uf=${city.uf}` : ''}`) })
  const list = q.data?.data ?? []
  return (
    <Page title="Promoções das lojas da quebrada" lead="Lojistas parceiros dão benefícios para quem anda com os motoristas da quebrada. Alguns motoristas também dão desconto na corrida." wide>
      <div className="max-w-md"><CityPicker value={city?.id ?? null} current={city} onChange={(id, m) => setCity(id && m ? { id, uf: m.uf, name: m.name } : null)} label="Sua cidade" /></div>
      {q.data && !list.length && <Empty title="Nenhuma promoção ativa por aqui agora." />}
      <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
        {list.map((p) => (
          <div key={p.id} className="flex flex-col rounded-3xl bg-white p-4 shadow-[var(--shadow-fluent)]">
            <span className={`self-start rounded-full px-2 py-0.5 text-[11px] font-bold ${p.kind === 'store_coupon' ? 'bg-brand' : 'bg-ink text-brand'}`}>{p.kind === 'store_coupon' ? 'Cupom na loja' : 'Desconto na corrida'}</span>
            <p className="mt-2 text-xs font-bold uppercase tracking-widest text-neutral-500">{p.merchant_name}</p>
            <p className="text-lg font-black">{p.title}</p>
            {p.description && <p className="text-sm text-neutral-700">{p.description}</p>}
            <p className="mt-2 text-sm font-semibold">{p.kind === 'store_coupon' ? p.benefit : p.discount_percent ? `${p.discount_percent}% de desconto${p.max_discount_cents ? ` (até ${brl(p.max_discount_cents)})` : ''}` : p.discount_cents ? `${brl(p.discount_cents)} de desconto` : ''}</p>
            <p className="mt-1 text-xs text-neutral-500">{p.kind === 'store_coupon' ? `Liberado ao terminar uma corrida${p.radius_m ? ` a até ${km(p.radius_m)} da loja` : ''}.` : `Vale com os ${p.drivers ?? 0} motorista(s) que aderiram — aparece no preço deles.`}{p.ends_at && ` Até ${day(p.ends_at)}.`}</p>
            {p.used && <p className="mt-1 text-xs font-bold text-ok">Você já usou esta promoção.</p>}
            <div className="mt-auto flex gap-2 pt-3">{p.merchant_url && <a href={p.merchant_url} target="_blank" rel="noopener noreferrer" className="chip gap-1"><BadgePercent size={14} /> Ver loja</a>}<Link to="/" className="chip">Pedir corrida</Link></div>
          </div>
        ))}
      </div>
    </Page>
  )
}

/** Acompanhamento compartilhado (família e amigos, sem login). */
export function SharePage() {
  const { token } = useParams()
  const q = useQuery({ queryKey: ['mdq-share', token], queryFn: () => api<{ data: Ride }>(`/motorista/viagem/${token}`), refetchInterval: 8_000, retry: false })
  const r = q.data?.data
  const markers = useMemo(() => {
    if (!r) return []
    const m: MapMarker[] = [{ id: 'o', lat: r.origin.lat, lng: r.origin.lng, kind: 'origin' }, { id: 'd', lat: r.dest.lat, lng: r.dest.lng, kind: 'dest' }]
    if (r.driver_live) m.push({ id: 'drv', lat: r.driver_live.lat, lng: r.driver_live.lng, kind: (r.vehicle?.kind as MarkerKind) ?? 'car', heading: r.driver_live.heading })
    return m
  }, [r])
  useEffect(() => { document.title = 'Acompanhar viagem | Motorista da Quebrada' }, [])
  if (q.error) return <div className="px-4 py-16"><Empty title="Este acompanhamento não está mais disponível.">A viagem terminou ou o link está errado.</Empty></div>
  if (!r) return <p className="py-16 text-center text-neutral-500">Carregando…</p>
  return (
    <div className="mx-auto max-w-3xl px-4 py-6">
      <h1 className="text-2xl font-black">{STATUS_LABEL[r.status]}</h1>
      <p className="text-sm text-neutral-600">{r.category_label} · {r.origin.address} → {r.dest.address}</p>
      <div className="mt-3 h-[55vh] overflow-hidden rounded-3xl"><RideMap markers={markers} route={r.polyline ? decodePolyline(r.polyline) : null} fitTo={[r.origin, r.dest, ...(r.driver_live ? [r.driver_live] : [])]} label="Mapa da viagem" /></div>
      {r.driver && <div className="mt-3 flex items-center gap-3 rounded-2xl bg-white p-3"><Avatar url={r.driver.avatar} name={r.driver.name} size={44} /><div className="flex-1"><p className="font-bold">{r.driver.name}</p><p className="text-sm text-neutral-600">{r.vehicle?.make} {r.vehicle?.model} · {r.vehicle?.color} · <b>{r.vehicle?.plate}</b></p></div></div>}
      <p className="mt-3 text-xs text-neutral-500">Em caso de emergência, ligue 190. Este link para de funcionar 1 hora depois do fim da viagem.</p>
    </div>
  )
}

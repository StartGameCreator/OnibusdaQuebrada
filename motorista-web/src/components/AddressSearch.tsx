import { useEffect, useMemo, useRef, useState } from 'react'
import { Clock, Loader2, MapPin, Search, X } from 'lucide-react'
import { api } from '@/services/api'
import { recentSpots, type SavedSpot } from '@/lib'
import type { Point } from '@/types'

interface Suggestion { place_id: string; main: string; secondary: string; distance_m: number | null }

/**
 * Busca de endereço (Google Places pelo backend). Sem a chave do Google, mostra só os lugares recentes e pede para
 * marcar o ponto no mapa.
 */
export function AddressSearch({ label, value, near, onPick, onMapPick, autoFocus = false, google }: {
  label: string; value: Point | null; near: { lat: number; lng: number } | null; onPick: (p: Point) => void; onMapPick: () => void; autoFocus?: boolean; google: boolean
}) {
  const [q, setQ] = useState('')
  const [open, setOpen] = useState(false)
  const [list, setList] = useState<Suggestion[]>([])
  const [busy, setBusy] = useState(false)
  const [err, setErr] = useState<string | null>(null)
  const session = useMemo(() => (crypto.randomUUID?.() ?? String(Math.random()).slice(2)), [])
  const t = useRef<ReturnType<typeof setTimeout> | null>(null)
  useEffect(() => {
    if (!google || q.trim().length < 3) { setList([]); return }
    if (t.current) clearTimeout(t.current)
    t.current = setTimeout(() => {
      setBusy(true)
      const p = new URLSearchParams({ q: q.trim(), session, ...(near ? { lat: String(near.lat), lng: String(near.lng) } : {}) })
      api<{ data: Suggestion[] }>(`/motorista/geo/autocomplete?${p}`).then((r) => setList(r.data)).catch(() => setList([])).finally(() => setBusy(false))
    }, 300)
    return () => { if (t.current) clearTimeout(t.current) }
  }, [q, google, session, near?.lat, near?.lng]) // eslint-disable-line react-hooks/exhaustive-deps

  const choose = async (s: Suggestion) => {
    setErr(null)
    try {
      const r = await api<{ data: Point }>(`/motorista/geo/place/${encodeURIComponent(s.place_id)}?session=${session}`)
      onPick({ ...r.data, address: s.secondary ? `${s.main}, ${s.secondary}` : s.main }); setOpen(false); setQ('')
    } catch (e) { setErr((e as Error).message) }
  }
  const recent = recentSpots()

  return (
    <div className="relative">
      <label className="relative block">
        <span className="sr-only">{label}</span>
        <Search size={17} className="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-neutral-500" />
        <input value={open ? q : value?.address ?? q} onChange={(e) => { setQ(e.target.value); setOpen(true) }} onFocus={() => { setOpen(true); setQ('') }} autoFocus={autoFocus}
          placeholder={label} className="field h-12 pl-10 pr-10" role="combobox" aria-expanded={open} aria-autocomplete="list" />
        {busy && <Loader2 size={17} className="absolute right-3 top-1/2 -translate-y-1/2 animate-spin text-neutral-500" />}
        {!busy && open && <button type="button" onClick={() => { setOpen(false); setQ('') }} aria-label="Fechar sugestões" className="absolute right-2 top-1/2 -translate-y-1/2 rounded p-1"><X size={16} /></button>}
      </label>
      {open && (
        <ul className="absolute z-30 mt-1 max-h-80 w-full overflow-auto rounded-2xl bg-white py-1 shadow-xl ring-1 ring-black/10" role="listbox">
          <li><button type="button" onClick={() => { setOpen(false); onMapPick() }} className="flex w-full items-center gap-3 px-3 py-2.5 text-left font-semibold hover:bg-brand/30"><MapPin size={17} /> Marcar no mapa</button></li>
          {list.map((s) => (
            <li key={s.place_id}><button type="button" onClick={() => void choose(s)} className="flex w-full items-start gap-3 px-3 py-2 text-left hover:bg-brand/30">
              <MapPin size={17} className="mt-0.5 shrink-0 text-neutral-500" /><span className="min-w-0"><span className="block truncate font-semibold">{s.main}</span><span className="block truncate text-xs text-neutral-500">{s.secondary}</span></span>
            </button></li>
          ))}
          {!q && recent.map((r: SavedSpot) => (
            <li key={r.address}><button type="button" onClick={() => { onPick(r); setOpen(false) }} className="flex w-full items-center gap-3 px-3 py-2 text-left hover:bg-brand/30"><Clock size={16} className="shrink-0 text-neutral-500" /><span className="truncate">{r.address}</span></button></li>
          ))}
          {!google && <li className="px-3 py-2 text-xs text-neutral-500">Busca por endereço ainda não ativada. Use "Marcar no mapa".</li>}
          {google && q.trim().length >= 3 && !busy && !list.length && <li className="px-3 py-2 text-sm text-neutral-500">Nada encontrado. Tente o nome da rua e o bairro, ou marque no mapa.</li>}
          {err && <li className="px-3 py-2 text-sm text-alert">{err}</li>}
        </ul>
      )}
    </div>
  )
}

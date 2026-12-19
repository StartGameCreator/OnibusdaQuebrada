import { useState } from 'react'
import { Crosshair, Loader2, MapPin, X } from 'lucide-react'
import { api } from '@/services/api'
import { CityPicker } from './CityPicker'
import { useCatalog, useUfCities, type GeoCity } from '@/lib'

export interface IbgeValue {
  municipality_id: number | null; city: { name: string; uf: string } | null; region_id: string; neighborhood: string
  gps: { lat: number; lng: number; accuracy?: number } | null
}
interface Nearest { municipality: { id: number; name: string; ibge_code: string | null; distance_km: number }; state: { uf: string; name: string | null; ibge_code: string | null }; regions: { id: number; name: string }[] }

/** Lê o GPS do aparelho (alta precisão, até 20 s). */
export function readGps(): Promise<{ lat: number; lng: number; accuracy: number }> {
  return new Promise((resolve, reject) => {
    if (!('geolocation' in navigator)) { reject(new Error('Este aparelho não informa a localização.')); return }
    navigator.geolocation.getCurrentPosition(
      (p) => resolve({ lat: p.coords.latitude, lng: p.coords.longitude, accuracy: Math.round(p.coords.accuracy) }),
      (e) => reject(new Error(e.code === 1 ? 'Permissão de localização negada. Libere nas configurações do navegador.' : 'Não deu para pegar o GPS agora. Tente perto de uma janela ou ao ar livre.')),
      { enableHighAccuracy: true, timeout: 20_000, maximumAge: 60_000 },
    )
  })
}

/**
 * Localização no formato do IBGE: Estado (UF e código IBGE de 2 dígitos), Município (código IBGE de
 * 7 dígitos), região administrativa, bairro e posição GPS opcional. O GPS sugere o município mais
 * próximo do cadastro do IBGE; a pessoa confirma. As coordenadas nunca aparecem para outros usuários.
 */
export function IbgeLocation({ value, onChange, gpsLabel, gpsHelp, required = true }: { value: IbgeValue; onChange: (v: IbgeValue) => void; gpsLabel: string; gpsHelp: string; required?: boolean }) {
  const c = useCatalog()
  const cities = useUfCities(value.city?.uf)
  const city = cities?.find((m) => m.id === value.municipality_id)
  const regions = city?.regions ?? []
  const state = c?.ufs.find((u) => u.uf === value.city?.uf)
  const [busy, setBusy] = useState(false)
  const [msg, setMsg] = useState<string | null>(null)
  const [suggest, setSuggest] = useState<Nearest | null>(null)

  const useGps = async () => {
    setBusy(true); setMsg(null); setSuggest(null)
    try {
      const g = await readGps()
      const near = (await api<{ data: Nearest | null }>(`/geo/nearest?lat=${g.lat.toFixed(5)}&lng=${g.lng.toFixed(5)}`)).data
      const next = { ...value, gps: g }
      if (near && near.municipality.id !== value.municipality_id) {
        if (!value.municipality_id) { onChange({ ...next, municipality_id: near.municipality.id, city: { name: near.municipality.name, uf: near.state.uf }, region_id: '' }); setMsg(`Município preenchido pelo GPS: ${near.municipality.name} - ${near.state.uf}. Confira.`) }
        else { onChange(next); setSuggest(near) }
      } else onChange(next)
      if (!near) setMsg('GPS registrado. Não achamos o município pelo GPS (o cadastro do IBGE ainda sem centros); escolha na lista.')
      else if (g.accuracy > 200) setMsg(`GPS registrado com precisão de ~${g.accuracy} m. Se puder, tente de novo ao ar livre.`)
    } catch (e) { setMsg((e as Error).message) }
    setBusy(false)
  }

  return (
    <div className="space-y-4">
      <CityPicker required={required} label="Estado e município (IBGE)" value={value.municipality_id} current={value.city}
        onChange={(id, m: GeoCity | null) => { onChange({ ...value, municipality_id: id, city: m ? { name: m.name, uf: m.uf } : value.city && !id ? { name: '', uf: value.city.uf } : null, region_id: '' }); setSuggest(null) }} />
      {(state || city) && (
        <dl className="grid grid-cols-2 gap-2 rounded-2xl bg-mist p-3 text-xs sm:grid-cols-4">
          <div><dt className="text-neutral-500">UF</dt><dd className="font-bold">{state?.uf ?? value.city?.uf}{state?.name ? ` · ${state.name}` : ''}</dd></div>
          <div><dt className="text-neutral-500">Código IBGE da UF</dt><dd className="font-mono font-bold">{state?.ibge_code ?? '—'}</dd></div>
          <div><dt className="text-neutral-500">Município</dt><dd className="font-bold">{city?.name ?? value.city?.name ?? '—'}</dd></div>
          <div><dt className="text-neutral-500">Código IBGE do município</dt><dd className="font-mono font-bold">{city?.ibge_code ?? '—'}</dd></div>
        </dl>
      )}
      <div className="grid gap-3 sm:grid-cols-2">
        {regions.length > 0 && <label className="block"><span className="label">Região administrativa</span><select value={value.region_id} onChange={(e) => onChange({ ...value, region_id: e.target.value })} className="field"><option value="">—</option>{regions.map((r) => <option key={r.id} value={r.id}>{r.name}</option>)}</select></label>}
        <label className="block"><span className="label">Bairro / setor</span><input value={value.neighborhood} onChange={(e) => onChange({ ...value, neighborhood: e.target.value })} maxLength={80} className="field" /></label>
      </div>
      <div className="rounded-2xl border border-black/10 p-4">
        <p className="flex items-center gap-2 font-bold"><MapPin size={18} /> {gpsLabel}</p>
        <p className="mt-1 text-xs text-neutral-600">{gpsHelp}</p>
        {value.gps ? (
          <div className="mt-3 flex flex-wrap items-center gap-3 text-sm">
            <span className="rounded-xl bg-[#e6f4ea] px-3 py-1.5 font-bold text-ok">GPS registrado{value.gps.accuracy ? ` (±${value.gps.accuracy} m)` : ''}</span>
            <span className="font-mono text-xs text-neutral-500">{value.gps.lat.toFixed(3)}, {value.gps.lng.toFixed(3)}</span>
            <button type="button" onClick={() => void useGps()} disabled={busy} className="text-sm font-bold underline">Atualizar</button>
            <button type="button" onClick={() => { onChange({ ...value, gps: null }); setSuggest(null) }} className="inline-flex items-center gap-1 text-sm font-bold text-alert"><X size={14} /> Tirar GPS</button>
          </div>
        ) : (
          <button type="button" onClick={() => void useGps()} disabled={busy} className="btn-dark mt-3">{busy ? <Loader2 size={16} className="animate-spin" /> : <Crosshair size={16} />} Usar meu GPS</button>
        )}
        {suggest && (
          <p className="mt-3 rounded-xl bg-[#fff8d6] p-3 text-sm">Pelo GPS, você está mais perto de <b>{suggest.municipality.name} - {suggest.state.uf}</b> (IBGE {suggest.municipality.ibge_code}).{' '}
            <button type="button" className="font-bold underline" onClick={() => { onChange({ ...value, municipality_id: suggest.municipality.id, city: { name: suggest.municipality.name, uf: suggest.state.uf }, region_id: '' }); setSuggest(null) }}>Usar este município</button></p>
        )}
        {msg && <p role="status" className="mt-2 text-xs text-neutral-600">{msg}</p>}
      </div>
    </div>
  )
}

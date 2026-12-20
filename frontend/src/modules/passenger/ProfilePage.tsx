import { useEffect, useState, type FormEvent } from 'react'
import { Link } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Download, LogOut, Moon, Smartphone, Sun, Trash2 } from 'lucide-react'
import { api, ApiError } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { useThemeStore, type ThemeMode } from '@/stores/themeStore'
import { useMe } from '@/modules/auth/useMe'
import { Loading, PageHeader } from '@/components/States'
import type { Me, Municipality } from '@/types/api'

const PROFILES = [
  ['passenger', 'Passageiro'],
  ['driver', 'Motorista'],
  ['conductor', 'Cobrador'],
  ['fleet_manager', 'Gestor de frota'],
  ['transport_company', 'Empresa de transporte'],
  ['advertiser', 'Lojista anunciante'],
] as const

const MEMBERSHIP_STATUS = { pending: 'Aguardando aprovação', approved: 'Aprovado', rejected: 'Recusado', revoked: 'Revogado' }

export function ProfilePage() {
  const { me, isLoading, isAuthenticated } = useMe()
  const { mode, setMode } = useThemeStore()

  return (
    <>
      <PageHeader title="Perfil" />
      <div className="space-y-4 px-4">
        <ThemePicker mode={mode} setMode={setMode} />
        {!isAuthenticated ? (
          <div className="surface p-4">
            <p className="text-sm">Entre para salvar preferências e, se for profissional do transporte, operar seu veículo.</p>
            <Link to="/entrar" className="btn-primary mt-3 w-full">Entrar com Google</Link>
          </div>
        ) : isLoading || !me ? (
          <Loading />
        ) : (
          <>
            <div className="surface flex items-center gap-3 p-4">
              {me.avatar_url ? <img src={me.avatar_url} alt="" className="size-12 rounded-full" referrerPolicy="no-referrer" /> : null}
              <div>
                <p className="font-bold">{me.name}</p>
                <p className="text-sm text-neutral-500">{me.email}</p>
              </div>
            </div>
            {/* "me" vem da consulta: o store só é preenchido depois deste render (logo após entrar, ele ainda é null) */}
            <ProfileForm me={me} />
            <MembershipSection me={me} />
            <DevicesSection />
            <PrivacySection />
          </>
        )}
      </div>
    </>
  )
}

function ThemePicker({ mode, setMode }: { mode: ThemeMode; setMode: (m: ThemeMode) => void }) {
  const opts: Array<[ThemeMode, string, typeof Sun]> = [['light', 'Claro', Sun], ['dark', 'Escuro', Moon], ['system', 'Sistema', Smartphone]]
  return (
    <fieldset className="surface p-4">
      <legend className="sr-only">Tema</legend>
      <p className="label">Tema</p>
      <div className="grid grid-cols-3 gap-2">
        {opts.map(([value, label, Icon]) => (
          <button key={value} onClick={() => setMode(value)} aria-pressed={mode === value} className={`btn min-h-11 text-sm ${mode === value ? 'bg-brand text-ink' : 'bg-black/5 dark:bg-white/10'}`}>
            <Icon size={16} /> {label}
          </button>
        ))}
      </div>
    </fieldset>
  )
}

function ProfileForm({ me }: { me: Me }) {
  const qc = useQueryClient()
  const municipalities = useQuery({ queryKey: ['municipalities'], queryFn: () => api<{ data: Municipality[] }>('/municipalities'), staleTime: 86_400_000 })
  const [form, setForm] = useState({ name: me.name, phone: '', requested_profile: me.requested_profile, municipality_id: me.municipality_id ?? '', administrative_region_id: me.administrative_region_id ?? '' })
  useEffect(() => setForm((f) => ({ ...f, name: me.name })), [me.name])

  const save = useMutation({
    mutationFn: () => api('/me/profile', { method: 'PUT', body: { ...form, phone: form.phone || undefined, administrative_region_id: form.administrative_region_id || null } }),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['me'] }),
  })
  const regions = municipalities.data?.data.find((m) => String(m.id) === String(form.municipality_id))?.regions ?? []

  const submit = (e: FormEvent) => {
    e.preventDefault()
    save.mutate()
  }

  return (
    <form onSubmit={submit} className="surface space-y-3 p-4">
      <h2 className="font-bold">{me.profile_completed ? 'Seus dados' : 'Complete seu perfil'}</h2>
      <label className="block"><span className="label">Nome</span><input className="field" required value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} /></label>
      <label className="block"><span className="label">Telefone (opcional)</span><input className="field" inputMode="tel" value={form.phone} onChange={(e) => setForm({ ...form, phone: e.target.value })} /></label>
      <label className="block">
        <span className="label">Tipo de usuário</span>
        <select className="field" value={form.requested_profile} onChange={(e) => setForm({ ...form, requested_profile: e.target.value })}>
          {PROFILES.map(([v, l]) => <option key={v} value={v}>{l}</option>)}
        </select>
      </label>
      <label className="block">
        <span className="label">Cidade</span>
        <select className="field" required value={form.municipality_id} onChange={(e) => setForm({ ...form, municipality_id: e.target.value, administrative_region_id: '' })}>
          <option value="">Selecione</option>
          {municipalities.data?.data.map((m) => <option key={m.id} value={m.id}>{m.name} ({m.uf})</option>)}
        </select>
      </label>
      {regions.length > 0 && (
        <label className="block">
          <span className="label">Região administrativa</span>
          <select className="field" value={form.administrative_region_id} onChange={(e) => setForm({ ...form, administrative_region_id: e.target.value })}>
            <option value="">Selecione</option>
            {regions.map((r) => <option key={r.id} value={r.id}>{r.name}</option>)}
          </select>
        </label>
      )}
      {save.error && <p role="alert" className="text-sm text-alert">{(save.error as Error).message}</p>}
      {save.isSuccess && <p role="status" className="text-sm text-live">Perfil salvo.</p>}
      <button className="btn-primary w-full" disabled={save.isPending}>Salvar</button>
    </form>
  )
}

function MembershipSection({ me }: { me: Me }) {
  const qc = useQueryClient()
  const [companyId, setCompanyId] = useState('')
  const [position, setPosition] = useState('driver')
  const [code, setCode] = useState('')

  const request = useMutation({
    mutationFn: () => api<{ company: string }>('/me/memberships', { method: 'POST', body: { invite_code: companyId.trim(), position, employee_code: code || null } }),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['me'] }),
  })

  if (!['driver', 'conductor', 'fleet_manager'].includes(me.requested_profile) && me.memberships.length === 0) return null

  return (
    <section className="surface space-y-3 p-4">
      <h2 className="font-bold">Vínculo profissional</h2>
      {me.memberships.map((m) => (
        <p key={m.id} className="text-sm">
          <strong>{m.company_name}</strong> — {m.position} · <span className={m.status === 'approved' ? 'text-live' : 'text-delayed'}>{MEMBERSHIP_STATUS[m.status]}</span>
        </p>
      ))}
      <p className="text-xs text-neutral-500">Informe o código de convite fornecido pelo gestor da sua empresa. O vínculo só vale depois da aprovação.</p>
      <div className="grid grid-cols-2 gap-2">
        <input className="field uppercase" maxLength={12} placeholder="Código de convite" value={companyId} onChange={(e) => setCompanyId(e.target.value.replace(/[^A-Za-z0-9]/g, '').toUpperCase())} aria-label="Código de convite da empresa" />
        <select className="field" value={position} onChange={(e) => setPosition(e.target.value)} aria-label="Cargo">
          <option value="driver">Motorista</option>
          <option value="conductor">Cobrador</option>
          <option value="fleet_manager">Gestor de frota</option>
          <option value="inspector">Fiscal</option>
        </select>
      </div>
      <input className="field" placeholder="Matrícula (opcional)" value={code} onChange={(e) => setCode(e.target.value)} aria-label="Matrícula" />
      {request.error && <p role="alert" className="text-sm text-alert">{(request.error as ApiError).message}</p>}
      {request.isSuccess && <p role="status" className="text-sm text-live">Pedido enviado para {request.data.company}. Aguarde a aprovação.</p>}
      <button className="btn-dark w-full" disabled={!companyId || request.isPending} onClick={() => request.mutate()}>Solicitar vínculo</button>
    </section>
  )
}

function DevicesSection() {
  const qc = useQueryClient()
  const devices = useQuery({
    queryKey: ['devices'],
    queryFn: () => api<{ data: Array<{ id: number; name: string; last_used_at: string | null; current: boolean }> }>('/me/devices'),
  })
  const revoke = useMutation({
    mutationFn: (id: number) => api(`/me/devices/${id}`, { method: 'DELETE' }),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['devices'] }),
  })

  return (
    <section className="surface p-4">
      <h2 className="font-bold">Dispositivos conectados</h2>
      <ul className="mt-2 divide-y divide-black/5 dark:divide-white/10">
        {devices.data?.data.map((d) => (
          <li key={d.id} className="flex items-center justify-between gap-2 py-2 text-sm">
            <span>
              {d.name} {d.current && <span className="text-xs text-live">(este aparelho)</span>}
              <span className="block text-xs text-neutral-500">{d.last_used_at ? `Último uso ${new Date(d.last_used_at).toLocaleString('pt-BR')}` : 'Nunca usado'}</span>
            </span>
            {!d.current && <button className="btn-ghost min-h-10 px-3 text-sm text-alert" onClick={() => revoke.mutate(d.id)}>Encerrar</button>}
          </li>
        ))}
      </ul>
    </section>
  )
}

function PrivacySection() {
  const clear = useAuthStore((s) => s.clear)
  const logout = async () => {
    await api('/auth/logout', { method: 'POST' }).catch(() => {})
    clear()
  }
  const exportData = async () => {
    const data = await api('/me/export')
    const url = URL.createObjectURL(new Blob([JSON.stringify(data, null, 2)], { type: 'application/json' }))
    const a = Object.assign(document.createElement('a'), { href: url, download: 'meus-dados-onibus-da-quebrada.json' })
    a.click()
    URL.revokeObjectURL(url)
  }
  const requestDeletion = async () => {
    if (!window.confirm('Solicitar a exclusão da sua conta? Esta ação será analisada e não poderá ser desfeita.')) return
    const res = await api<{ message: string }>('/me', { method: 'DELETE' })
    window.alert(res.message)
  }

  return (
    <section className="surface space-y-2 p-4">
      <h2 className="font-bold">Privacidade (LGPD)</h2>
      <button className="btn-ghost w-full justify-start" onClick={exportData}><Download size={18} /> Baixar meus dados</button>
      <button className="btn-ghost w-full justify-start text-alert" onClick={requestDeletion}><Trash2 size={18} /> Solicitar exclusão da conta</button>
      <p className="text-xs"><Link to="/privacidade" className="underline">Política de Privacidade</Link> · <Link to="/termos" className="underline">Termos de Uso</Link></p>
      <button className="btn-dark w-full" onClick={logout}><LogOut size={18} /> Sair</button>
    </section>
  )
}

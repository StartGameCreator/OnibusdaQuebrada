import { useState, type FormEvent, type ReactNode } from 'react'
import { Link } from 'react-router'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { api } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { useCatalog, useMe } from '@/lib'
import { CityPicker } from '@/components/CityPicker'
import { LoginPage } from '@/pages/InfoPages'

/** Entrada na rede (16+). Bloqueia o conteúdo filho até a pessoa entrar. */
export function MemberGate({ children, adult = false, what = 'Isso' }: { children: ReactNode; adult?: boolean; what?: string }) {
  const token = useAuthStore((s) => s.token)
  const me = useMe()
  if (!token) return <LoginPage />
  if (me.isLoading) return <p className="p-10 text-center text-neutral-500">Carregando…</p>
  const m = me.data?.data.member
  if (!m) return <JoinForm />
  if (m.banned) return <p className="mx-auto max-w-lg p-10 text-center">Sua participação na Cultura da Quebrada foi suspensa pela moderação.</p>
  if (adult && !m.adult) return <p className="mx-auto max-w-lg p-10 text-center">{what} é só para maiores de 18 anos. Quando fizer 18, atualize sua faixa de idade no <Link to="/painel" className="underline">painel</Link>.</p>
  return <>{children}</>
}

export function JoinForm() {
  const c = useCatalog()
  const me = useAuthStore((s) => s.me)
  const qc = useQueryClient()
  const [f, setF] = useState({ display_name: me?.name ?? '', age_band: '', municipality_id: '', accept_terms: false })
  const save = useMutation({ mutationFn: () => api('/cultura/me/member', { method: 'PUT', body: { ...f, municipality_id: f.municipality_id ? Number(f.municipality_id) : null } }), onSuccess: () => void qc.invalidateQueries({ queryKey: ['cme'] }) })
  const submit = (e: FormEvent) => { e.preventDefault(); save.mutate() }
  return (
    <form onSubmit={submit} className="mx-auto max-w-md space-y-4 px-4 py-10">
      <h1 className="text-3xl font-black">Chega junto na rede</h1>
      <p className="text-neutral-600">Para seguir artistas, curtir, comentar, entrar em grupos e publicar. Leva um minuto.</p>
      <label className="block text-sm font-semibold">Nome que aparece<input required minLength={2} maxLength={60} value={f.display_name} onChange={(e) => setF({ ...f, display_name: e.target.value })} className="field mt-1" /></label>
      <fieldset><legend className="mb-1 text-sm font-semibold">Sua idade</legend><div className="flex gap-2">{[['16-17', '16 ou 17 anos'], ['18+', '18 anos ou mais']].map(([k, v]) => <button type="button" key={k} onClick={() => setF({ ...f, age_band: k })} aria-pressed={f.age_band === k} className={`chip min-h-11 px-4 ${f.age_band === k ? 'chip-active' : ''}`}>{v}</button>)}</div>
        <p className="mt-1 text-xs text-neutral-500">A rede é para {c?.min_age ?? 16} anos ou mais. Com 16 ou 17, não dá para mostrar cachê, receber pedido de show nem montar projeto de edital.</p></fieldset>
      <CityPicker value={f.municipality_id ? Number(f.municipality_id) : null} onChange={(id) => setF({ ...f, municipality_id: id ? String(id) : '' })} />
      <label className="flex items-start gap-2 text-sm"><input type="checkbox" required checked={f.accept_terms} onChange={(e) => setF({ ...f, accept_terms: e.target.checked })} className="mt-0.5 size-4 accent-ink" /> Li e aceito as <Link to="/regras" className="underline">regras da rede</Link>: respeito, sem ódio, sem golpe e só obra que é minha ou que posso divulgar.</label>
      {save.error && <p role="alert" className="rounded bg-red-50 p-2 text-sm text-red-800">{(save.error as Error).message}</p>}
      <button className="btn-dark w-full" disabled={save.isPending || !f.age_band}>Entrar na rede</button>
    </form>
  )
}

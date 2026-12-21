import { Link, useNavigate } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { LogIn, LogOut, MonitorSmartphone, ShieldAlert } from 'lucide-react'
import { api, googleLoginUrl } from '@/services/api'
import { SERVICES } from '@/services/catalog'
import { useHandoff, useMe } from '@/services/session'
import { useAuthStore } from '@/stores/authStore'
import { Avatar } from '@/components/Header'

interface Connection { client: string; name: string; consented_at: string; last_used_at: string | null }
interface Device { id: number; name: string; last_used_at: string | null; created_at: string; current: boolean }

const ADMIN = ['super_admin', 'regional_admin', 'transport_company', 'fleet_manager', 'inspector', 'commercial_manager', 'moderator', 'radio_admin', 'news_editor', 'news_reporter', 'culture_advisor', 'woodwork_admin']

export function AccountPage() {
  const { me, logged, loading } = useMe()
  const clear = useAuthStore((s) => s.clear)
  const qc = useQueryClient()
  const navigate = useNavigate()
  const handoff = useHandoff()
  const devices = useQuery({ queryKey: ['devices'], queryFn: () => api<{ data: Device[] }>('/me/devices'), enabled: logged })
  const revoke = useMutation({ mutationFn: (id: number) => api(`/me/devices/${id}`, { method: 'DELETE' }), onSuccess: () => qc.invalidateQueries({ queryKey: ['devices'] }) })
  const connections = useQuery({ queryKey: ['connections'], queryFn: () => api<{ data: Connection[] }>('/me/connections'), enabled: logged })
  const disconnect = useMutation({ mutationFn: (c: string) => api(`/me/connections/${c}`, { method: 'DELETE' }), onSuccess: () => qc.invalidateQueries({ queryKey: ['connections'] }) })
  const out = useMutation({
    mutationFn: (all: boolean) => api(all ? '/auth/logout-all' : '/auth/logout', { method: 'POST' }),
    onSettled: () => { clear(); qc.clear(); navigate('/', { replace: true }) },
  })

  if (!logged) {
    return (
      <section className="mx-auto max-w-lg px-5 py-24 text-center">
        <p className="eyebrow">Minha conta</p>
        <h1 className="mt-4 text-4xl font-semibold tracking-tight">Entre para usar todos os serviços.</h1>
        <p className="mt-3 text-lg text-neutral-600">Uma conta Google, um login só para toda a Daquebrada.</p>
        <a href={googleLoginUrl()} className="mt-8 inline-flex items-center gap-2 rounded-full bg-ink px-6 py-3.5 font-semibold text-paper hover:bg-neutral-800"><LogIn className="h-4 w-4" />Entrar com Google</a>
        <p className="mt-6"><Link to="/conta-unica" className="text-sm text-neutral-600 underline underline-offset-4">Como funciona</Link></p>
      </section>
    )
  }
  if (loading || !me) return <div className="mx-auto max-w-6xl px-5 py-20"><div className="h-40 animate-pulse rounded-3xl bg-white" /></div>

  const apps = SERVICES.filter((s) => s.app && s.id !== 'pro')
  const isAdmin = me.roles.some((r) => ADMIN.includes(r))
  return (
    <section className="mx-auto max-w-6xl space-y-6 px-5 py-10">
      <div className="soft-card flex flex-wrap items-center gap-5 p-7 md:p-9">
        <Avatar name={me.name} url={me.avatar_url} size={64} />
        <div className="min-w-0">
          <p className="eyebrow">Minha conta</p>
          <h1 className="mt-1 text-3xl font-semibold tracking-tight">Olá, {me.name.split(' ')[0]}!</h1>
          <p className="text-sm text-neutral-500">{me.email}</p>
        </div>
        <div className="ml-auto flex flex-wrap gap-2">
          <button type="button" className="inline-flex items-center gap-2 rounded-full border border-ink/15 px-5 py-2.5 text-sm font-semibold hover:border-ink/40" onClick={() => out.mutate(false)} disabled={out.isPending}><LogOut className="h-4 w-4" />Sair daqui</button>
        </div>
      </div>

      <div className="soft-card p-7 md:p-9">
        <h2 className="text-2xl font-semibold tracking-tight">Seus serviços</h2>
        <p className="text-sm text-neutral-600">Toque para abrir já conectado com esta conta.</p>
        <div className="mt-4 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
          {apps.map((s) => { const Icon = s.icon; return (
            <button key={s.id} type="button" disabled={handoff.isPending} onClick={() => handoff.mutate(s.app!)}
              className="flex items-center gap-3 rounded-2xl border border-line bg-white p-3 text-left transition hover:border-ink/30 hover:bg-cream disabled:opacity-60">
              <span className="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-brand"><Icon className="h-5 w-5" aria-hidden /></span>
              <span className="min-w-0"><span className="block font-bold">{s.name}</span><span className="block truncate text-xs text-neutral-500">{handoff.isPending && handoff.variables === s.app ? 'Abrindo…' : s.tagline}</span></span>
            </button>) })}
        </div>
        {handoff.error && <p className="mt-2 text-sm text-alert">{(handoff.error as Error).message}</p>}
        {isAdmin && <p className="mt-5 rounded-2xl bg-cream px-5 py-4 text-sm">Você tem acesso administrativo. Abra o <button type="button" className="font-bold underline" onClick={() => handoff.mutate('onibus')}>Ônibus da Quebrada conectado</button> e vá em <b>/admin</b> para o painel.</p>}
      </div>

      <div className="grid gap-6 lg:grid-cols-[1.4fr_1fr]">
        <div className="soft-card p-7">
          <h2 className="flex items-center gap-2 text-xl font-semibold"><MonitorSmartphone className="h-5 w-5" aria-hidden />Aparelhos e sites conectados</h2>
          <p className="text-sm text-neutral-600">Cada login em um site ou aparelho aparece aqui. Encerre o que você não reconhece.</p>
          <ul className="mt-4 divide-y divide-black/5">
            {devices.data?.data.map((d) => (
              <li key={d.id} className="flex items-center gap-3 py-2.5 text-sm">
                <span className="min-w-0 flex-1"><span className="block font-semibold">{d.name}{d.current && <span className="ml-2 rounded-full bg-brand px-2 py-0.5 text-[11px] font-bold">este</span>}</span>
                  <span className="text-xs text-neutral-500">Último uso: {d.last_used_at ? new Date(d.last_used_at).toLocaleString('pt-BR') : 'ainda não usado'}</span></span>
                {!d.current && <button type="button" className="rounded-full border border-line px-3 py-1.5 text-xs font-semibold hover:border-ink/30" onClick={() => revoke.mutate(d.id)} disabled={revoke.isPending}>Encerrar</button>}
              </li>
            ))}
            {devices.isLoading && <li className="py-3 text-sm text-neutral-500">Carregando…</li>}
          </ul>
          {!!connections.data?.data.length && <>
            <h3 className="mt-6 font-semibold">Lojas que usam esta conta</h3>
            <p className="text-sm text-neutral-600">Desconectar impede novas entradas por aqui. A conta e os pedidos que já existem lá continuam lá.</p>
            <ul className="mt-2 divide-y divide-black/5">
              {connections.data.data.map((c) => (
                <li key={c.client} className="flex items-center gap-3 py-2.5 text-sm">
                  <span className="min-w-0 flex-1"><span className="block font-semibold">{c.name}</span><span className="text-xs text-neutral-500">Autorizado em {new Date(c.consented_at).toLocaleDateString('pt-BR')}</span></span>
                  <button type="button" className="rounded-full border border-line px-3 py-1.5 text-xs font-semibold hover:border-ink/30" onClick={() => disconnect.mutate(c.client)} disabled={disconnect.isPending}>Desconectar</button>
                </li>
              ))}
            </ul>
          </>}
        </div>
        <div className="soft-card p-7">
          <h2 className="flex items-center gap-2 text-xl font-semibold"><ShieldAlert className="h-5 w-5 text-alert" aria-hidden />Sair de tudo</h2>
          <p className="mt-1 text-sm text-neutral-600">Encerra o login em <b>todos</b> os sites e aparelhos da Daquebrada. Use se perdeu o celular ou acha que alguém entrou na sua conta.</p>
          <button type="button" className="mt-5 w-full rounded-full border border-alert/40 px-5 py-3 font-semibold text-alert transition hover:bg-alert hover:text-white disabled:opacity-50" disabled={out.isPending}
            onClick={() => { if (confirm('Sair de todos os serviços e aparelhos? Você vai precisar entrar de novo em cada um.')) out.mutate(true) }}>Sair de todos os serviços</button>
        </div>
      </div>
    </section>
  )
}

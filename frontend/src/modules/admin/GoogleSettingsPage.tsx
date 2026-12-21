import { useState, type FormEvent } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Copy, KeyRound } from 'lucide-react'
import { api, ApiError } from '@/services/api'
import { ErrorState, Loading, PageHeader } from '@/components/States'

type KeyName = 'google_client_id' | 'google_client_secret' | 'google_maps_server_key' | 'google_maps_browser_key' | 'google_maps_map_id'
interface KeyInfo { key: KeyName; label: string; env: string; secret: boolean; source: 'panel' | 'env' | 'none'; configured: boolean; value: string | null; hint: string | null; updated_at: string | null }
interface Settings { keys: KeyInfo[]; redirect_uri: string; configured_redirect: string | null; test_login_active: boolean }

const HELP: Record<KeyName, string> = {
  google_client_id: 'Google Cloud → APIs e serviços → Credenciais → ID do cliente OAuth (aplicativo da Web).',
  google_client_secret: 'Na mesma tela do cliente OAuth. Fica criptografada e nunca volta inteira ao navegador.',
  google_maps_server_key: 'Usada só pelo servidor (rotas, endereços e preços do Motorista). Restrinja pelo IP da VPS. Fica criptografada.',
  google_maps_browser_key: 'Mapa na tela do site do Motorista. É enviada aos navegadores: restrinja ao domínio motorista.daquebrada.app.br e à Maps JavaScript API.',
  google_maps_map_id: 'Opcional: estilo do mapa criado no Google Cloud (Map Management).',
}
const SOURCE: Record<KeyInfo['source'], [string, string]> = { panel: ['Salva no painel', 'bg-live/15 text-live'], env: ['Vem do .env do servidor', 'bg-mist'], none: ['Não configurada', 'bg-alert/15 text-alert'] }
const LOGIN: KeyName[] = ['google_client_id', 'google_client_secret']
const MAPS: KeyName[] = ['google_maps_server_key', 'google_maps_browser_key', 'google_maps_map_id']

/** Chaves do Google (login e mapas) — só superadmin. Valor salvo aqui vale por cima do .env. */
export function GoogleSettingsPage() {
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['admin-google'], queryFn: () => api<{ data: Settings }>('/admin/google') })
  const [f, setF] = useState<Partial<Record<KeyName, string>>>({})
  const [copied, setCopied] = useState(false)
  const save = useMutation({
    mutationFn: (body: { values?: Partial<Record<KeyName, string>>; clear?: KeyName[] }) => api<{ data: Settings }>('/admin/google', { method: 'PUT', body }),
    onSuccess: (r) => { qc.setQueryData(['admin-google'], r); setF({}) },
  })
  if (q.isLoading) return <Loading />
  if (q.error) return <ErrorState error={q.error} />
  const d = q.data!.data
  const byKey = Object.fromEntries(d.keys.map((k) => [k.key, k])) as Record<KeyName, KeyInfo>
  const dirty = Object.values(f).some((v) => v && v.trim() !== '')
  const submit = (e: FormEvent) => { e.preventDefault(); if (dirty) save.mutate({ values: f }) }

  const field = (name: KeyName) => {
    const k = byKey[name]
    const [srcLabel, srcColor] = SOURCE[k.source]
    const current = k.secret ? (k.hint ? `Salva (${k.hint}) — deixe em branco para manter` : 'Cole a chave aqui') : (k.value ?? 'Cole aqui')
    return (
      <div key={name} className="space-y-1">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <label htmlFor={name} className="text-sm font-bold">{k.label}</label>
          <span className={`rounded-full px-2 py-0.5 text-xs font-bold ${srcColor}`}>{srcLabel}</span>
        </div>
        <input id={name} className="field" type={k.secret ? 'password' : 'text'} autoComplete="off" spellCheck={false}
          placeholder={current} value={f[name] ?? ''} onChange={(e) => setF({ ...f, [name]: e.target.value })} />
        <p className="text-xs text-neutral-500">{HELP[name]} <span className="font-mono">({k.env})</span></p>
        {k.source === 'panel' && (
          <button type="button" className="text-xs font-bold underline" disabled={save.isPending}
            onClick={() => { if (window.confirm(`Apagar "${k.label}" do painel? O servidor volta a usar o valor do .env, se houver.`)) save.mutate({ clear: [name] }) }}>
            Apagar do painel
          </button>
        )}
      </div>
    )
  }

  return (
    <div className="space-y-4">
      <PageHeader title="Chaves do Google" subtitle="O que for salvo aqui vale na hora, por cima do .env do servidor. Só o superadministrador vê esta tela; cada alteração fica na auditoria, sem o valor das chaves." />
      <form onSubmit={submit} className="grid gap-4 lg:grid-cols-2">
        <section className="surface space-y-4 p-4">
          <h2 className="flex items-center gap-2 font-bold"><KeyRound size={18} /> Login com Google</h2>
          <div className="rounded-xl bg-mist p-3 text-sm dark:bg-neutral-800">
            <p className="font-bold">URI de redirecionamento autorizado</p>
            <p className="text-xs text-neutral-500">Cadastre exatamente este endereço no cliente OAuth do Google Cloud.</p>
            <div className="mt-1 flex items-center gap-2">
              <code className="min-w-0 flex-1 break-all text-xs">{d.redirect_uri}</code>
              <button type="button" className="btn min-h-9 bg-white px-2 text-xs dark:bg-neutral-700" onClick={() => { void navigator.clipboard?.writeText(d.redirect_uri); setCopied(true) }}>
                <Copy size={14} /> {copied ? 'Copiado' : 'Copiar'}
              </button>
            </div>
            {d.configured_redirect && d.configured_redirect !== d.redirect_uri && (
              <p className="mt-2 text-xs text-alert">Atenção: o servidor está usando {d.configured_redirect} (GOOGLE_REDIRECT_URI no .env). Os dois precisam ser iguais.</p>
            )}
          </div>
          {LOGIN.map(field)}
          <p className={`rounded-xl p-2 text-xs ${d.test_login_active ? 'bg-amber-50 text-amber-900' : 'bg-live/15'}`}>
            {d.test_login_active
              ? 'Sem ID do cliente: o login Google está desligado e o acesso de teste por senha (só e-mails liberados) continua ativo.'
              : 'Login Google ligado. O acesso de teste por senha foi desligado automaticamente.'}
          </p>
        </section>
        <section className="surface space-y-4 p-4">
          <h2 className="flex items-center gap-2 font-bold"><KeyRound size={18} /> Mapas e geolocalização (Motorista)</h2>
          {MAPS.map(field)}
          <p className="text-xs text-neutral-500">Sem a chave de servidor, a busca de endereço fica desligada e as rotas/preços usam estimativa. Sem a chave de navegador, o site do Motorista usa o mapa MapLibre.</p>
        </section>
        <div className="space-y-2 lg:col-span-2">
          <button className="btn-primary w-full lg:w-auto lg:px-8" disabled={!dirty || save.isPending}>{save.isPending ? 'Salvando…' : 'Salvar chaves'}</button>
          {save.isSuccess && !dirty && <p className="text-sm text-live">Salvo.</p>}
          {save.error && <p role="alert" className="text-sm text-alert">{(save.error as ApiError).message}</p>}
        </div>
      </form>
    </div>
  )
}

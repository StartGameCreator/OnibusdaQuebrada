import { useState, type FormEvent } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { BarChart3, ExternalLink, Globe, Megaphone, PauseCircle, PlugZap, ShieldCheck } from 'lucide-react'
import { api, ApiError } from '@/services/api'
import { ErrorState, Loading, PageHeader } from '@/components/States'
import { useTab } from '@/modules/admin/useTab'

interface Field {
  key: string; label: string; env: string; secret: boolean; source: 'panel' | 'env' | 'none'; configured: boolean
  value: string | null; hint: string | null; updated_at: string | null; help: string; public: boolean
  category: 'analytics' | 'marketing' | null; valid: boolean
}
interface Provider { key: string; name: string; links: { label: string; url: string }[]; testable: boolean; fields: Field[] }
interface Settings {
  providers: Provider[]; sites: { key: string; label: string; enabled: boolean }[]; paused: boolean
  dns: { name: string; how: string }[]; verification_urls: string[]
}
type Body = { values?: Record<string, string>; clear?: string[]; sites?: string[]; paused?: boolean }

const SOURCE: Record<Field['source'], [string, string]> = { panel: ['Salvo no painel', 'bg-live/15 text-live'], env: ['Vem do .env', 'bg-mist'], none: ['Vazio', 'bg-neutral-100 text-neutral-500 dark:bg-neutral-800'] }
const CATEGORY: Record<'analytics' | 'marketing', string> = { analytics: 'Carrega com consentimento de medição', marketing: 'Carrega com consentimento de publicidade' }

/**
 * Integrações de marketing (ADR-089) — só superadmin. IDs de tag vão aos sites, mas cada tag só carrega depois do
 * consentimento de cookies da pessoa e nunca nas telas operacionais. Tokens de servidor nunca voltam inteiros.
 */
export function MarketingSettingsPage() {
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['admin-marketing'], queryFn: () => api<{ data: Settings }>('/admin/marketing') })
  const [f, setF] = useState<Record<string, string>>({})
  const [tab, setTab] = useTab<string>('google')
  const [sites, setSites] = useState<string[] | null>(null)
  const [tests, setTests] = useState<Record<string, { ok: boolean; message: string }>>({})
  const save = useMutation({
    mutationFn: (body: Body) => api<{ data: Settings }>('/admin/marketing', { method: 'PUT', body }),
    onSuccess: (r) => { qc.setQueryData(['admin-marketing'], r); setF({}); setSites(null) },
  })
  const test = useMutation({
    mutationFn: (provider: string) => api<{ data: { ok: boolean; message: string } }>(`/admin/marketing/test/${provider}`, { method: 'POST' }),
    onSuccess: (r, provider) => setTests((t) => ({ ...t, [provider]: r.data })),
  })
  if (q.isLoading) return <Loading />
  if (q.error) return <ErrorState error={q.error} />
  const d = q.data!.data
  const provider = d.providers.find((p) => p.key === tab) ?? d.providers[0]
  const chosen = sites ?? d.sites.filter((s) => s.enabled).map((s) => s.key)
  const values = Object.fromEntries(Object.entries(f).filter(([, v]) => v.trim() !== ''))
  const dirty = Object.keys(values).length > 0 || sites !== null
  const submit = (e: FormEvent) => {
    e.preventDefault()
    if (!dirty) return
    save.mutate({ ...(Object.keys(values).length ? { values } : {}), ...(sites !== null ? { sites } : {}) })
  }
  const configuredCount = (p: Provider) => p.fields.filter((x) => x.configured).length

  const field = (k: Field) => {
    const [srcLabel, srcColor] = SOURCE[k.source]
    const placeholder = k.secret ? (k.hint ? `Salvo (${k.hint}) — deixe em branco para manter` : 'Cole aqui') : (k.value ?? 'Cole aqui')
    return (
      <div key={k.key} className="space-y-1">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <label htmlFor={k.key} className="text-sm font-bold">{k.label}</label>
          <span className="flex flex-wrap gap-1">
            {k.secret && <span className="rounded-full bg-ink/10 px-2 py-0.5 text-xs font-bold dark:bg-white/10">Só no servidor</span>}
            <span className={`rounded-full px-2 py-0.5 text-xs font-bold ${srcColor}`}>{srcLabel}</span>
          </span>
        </div>
        <input id={k.key} className="field font-mono" type={k.secret ? 'password' : 'text'} autoComplete="off" spellCheck={false}
          placeholder={placeholder} value={f[k.key] ?? ''} onChange={(e) => setF({ ...f, [k.key]: e.target.value })} />
        {!k.valid && <p className="text-xs font-bold text-alert">O valor atual está fora do formato esperado e não está sendo usado.</p>}
        <p className="text-xs text-neutral-500">{k.help}{k.category && <> · <b>{CATEGORY[k.category]}</b></>} <span className="font-mono">({k.env})</span></p>
        {k.source === 'panel' && (
          <button type="button" className="text-xs font-bold underline" disabled={save.isPending}
            onClick={() => { if (window.confirm(`Apagar "${k.label}" do painel? O servidor volta a usar o valor do .env, se houver.`)) save.mutate({ clear: [k.key] }) }}>
            Apagar do painel
          </button>
        )}
      </div>
    )
  }

  return (
    <div className="space-y-4">
      <PageHeader title="Integrações de marketing" subtitle="Google, Microsoft, Meta, TikTok e outras redes. O que for salvo aqui vale na hora em todos os sites escolhidos, por cima do .env. Cada alteração fica na auditoria, sem os valores." />

      <section className="surface flex flex-wrap items-center gap-3 p-4 text-sm">
        <ShieldCheck size={20} className="shrink-0 text-live" />
        <p className="min-w-0 flex-1">
          Nenhuma tag carrega sem o <b>consentimento de cookies</b> da pessoa (medição e publicidade são escolhas separadas, e a escolha vale para todos os sites). As tags nunca carregam nas telas operacionais, no painel administrativo nem nas áreas logadas de trabalho.
        </p>
        <button type="button" className={`btn min-h-9 px-3 text-xs ${d.paused ? 'bg-alert text-white' : 'bg-mist dark:bg-neutral-800'}`} disabled={save.isPending}
          onClick={() => { if (d.paused || window.confirm('Pausar todas as tags em todos os sites? Os valores continuam salvos.')) save.mutate({ paused: !d.paused }) }}>
          <PauseCircle size={14} /> {d.paused ? 'Tags pausadas — religar' : 'Pausar todas as tags'}
        </button>
      </section>

      <div role="tablist" className="flex flex-wrap gap-2">
        {d.providers.map((p) => (
          <button key={p.key} role="tab" type="button" aria-selected={p.key === provider.key} onClick={() => setTab(p.key)}
            className={`btn min-h-9 px-3 text-sm ${p.key === provider.key ? 'bg-ink text-paper dark:bg-white dark:text-ink' : 'bg-mist dark:bg-neutral-800'}`}>
            {p.name} <span className="rounded-full bg-white/20 px-1.5 text-xs">{configuredCount(p)}/{p.fields.length}</span>
          </button>
        ))}
        <button role="tab" type="button" aria-selected={tab === 'sites'} onClick={() => setTab('sites')}
          className={`btn min-h-9 px-3 text-sm ${tab === 'sites' ? 'bg-ink text-paper dark:bg-white dark:text-ink' : 'bg-mist dark:bg-neutral-800'}`}>
          <Globe size={14} /> Sites e verificação
        </button>
      </div>

      <form onSubmit={submit} className="space-y-4">
        {tab !== 'sites' ? (
          <div className="grid gap-4 lg:grid-cols-[2fr_1fr]">
            <section className="surface space-y-4 p-4">
              <h2 className="flex items-center gap-2 font-bold"><Megaphone size={18} /> {provider.name}</h2>
              {provider.fields.map(field)}
            </section>
            <aside className="space-y-4">
              <section className="surface space-y-2 p-4">
                <h3 className="flex items-center gap-2 text-sm font-bold"><ExternalLink size={16} /> Atalhos</h3>
                <ul className="space-y-1 text-sm">
                  {provider.links.map((l) => (
                    <li key={l.url}><a className="underline" href={l.url} target="_blank" rel="noopener noreferrer">{l.label}</a></li>
                  ))}
                </ul>
              </section>
              {provider.testable && (
                <section className="surface space-y-2 p-4">
                  <h3 className="flex items-center gap-2 text-sm font-bold"><PlugZap size={16} /> Testar conexão do servidor</h3>
                  <p className="text-xs text-neutral-500">
                    {provider.key === 'google'
                      ? 'Manda um page_view de teste ao endpoint de validação do GA4 (Measurement Protocol).'
                      : 'Manda um único evento com o código de teste: aparece em "Eventos de teste" e não entra nos relatórios. Nenhum dado de pessoa é enviado.'}
                  </p>
                  <button type="button" className="btn min-h-9 bg-mist px-3 text-xs dark:bg-neutral-800" disabled={test.isPending || dirty}
                    onClick={() => test.mutate(provider.key)}>
                    {test.isPending && test.variables === provider.key ? 'Testando…' : 'Testar agora'}
                  </button>
                  {dirty && <p className="text-xs text-neutral-500">Salve antes de testar.</p>}
                  {tests[provider.key] && (
                    <p role="status" className={`rounded-xl p-2 text-xs ${tests[provider.key].ok ? 'bg-live/15' : 'bg-alert/15 text-alert'}`}>{tests[provider.key].message}</p>
                  )}
                  {test.error && <p role="alert" className="text-xs text-alert">{(test.error as ApiError).message}</p>}
                </section>
              )}
              <section className="surface space-y-1 p-4 text-xs text-neutral-500">
                <h3 className="flex items-center gap-2 text-sm font-bold text-current"><BarChart3 size={16} /> Como os eventos chegam</h3>
                <p>Cada página aberta vira um page view em todas as tags ligadas. Os tokens de servidor (API de Conversões, Events API, Measurement Protocol) ficam guardados para os eventos enviados pelo backend, que serão ligados um a um depois do teste com as contas reais.</p>
              </section>
            </aside>
          </div>
        ) : (
          <div className="grid gap-4 lg:grid-cols-2">
            <section className="surface space-y-3 p-4">
              <h2 className="flex items-center gap-2 font-bold"><Globe size={18} /> Sites que recebem as tags</h2>
              <p className="text-xs text-neutral-500">Um mesmo ID mede todos os sites marcados. O Lojas da Quebrada é outro projeto e não entra aqui.</p>
              <div className="grid gap-1 sm:grid-cols-2">
                {d.sites.map((s) => (
                  <label key={s.key} className="flex items-center gap-2 rounded-lg p-1 text-sm">
                    <input type="checkbox" checked={chosen.includes(s.key)}
                      onChange={(e) => setSites(e.target.checked ? [...chosen, s.key] : chosen.filter((x) => x !== s.key))} />
                    {s.label}
                  </label>
                ))}
              </div>
              {chosen.length === 0 && <p className="text-xs text-alert">Escolha ao menos um site. Para desligar tudo, use "Pausar todas as tags".</p>}
            </section>
            <section className="surface space-y-3 p-4">
              <h2 className="flex items-center gap-2 font-bold"><ShieldCheck size={18} /> Verificar a propriedade dos sites</h2>
              <p className="text-xs text-neutral-500">Os sites são montados no navegador, e os robôs de verificação não leem metatag colocada por JavaScript. Use o DNS (vale para todos os subdomínios de uma vez) ou os arquivos de verificação desta tela.</p>
              <ul className="space-y-2 text-sm">
                {d.dns.map((x) => <li key={x.name}><b>{x.name}:</b> {x.how}</li>)}
              </ul>
              {d.verification_urls.length > 0 && (
                <div className="rounded-xl bg-mist p-3 text-xs dark:bg-neutral-800">
                  <p className="font-bold">Arquivos publicados em todos os sites</p>
                  {d.verification_urls.map((u) => <code key={u} className="block break-all">{u}</code>)}
                </div>
              )}
            </section>
          </div>
        )}
        <div className="space-y-2">
          <button className="btn-primary w-full lg:w-auto lg:px-8" disabled={!dirty || save.isPending || (sites !== null && sites.length === 0)}>{save.isPending ? 'Salvando…' : 'Salvar'}</button>
          {save.isSuccess && !dirty && <p className="text-sm text-live">Salvo.</p>}
          {save.error && <p role="alert" className="text-sm text-alert">{(save.error as ApiError).message}</p>}
        </div>
      </form>
    </div>
  )
}

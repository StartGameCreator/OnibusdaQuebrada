import { useQuery } from '@tanstack/react-query'
import { ExternalLink } from 'lucide-react'
import { wa } from '@/services/wacrm'
import { dayLabel, money, when, type WaEco } from './common'

const REASON: Record<string, string> = {
  no_phone: 'Aparece quando o cliente escrever pelo WhatsApp e o número dele estiver visível.',
  not_configured: 'Falta ligar o CRM aos sites: configure o ECOSYSTEM_INTERNAL_TOKEN no servidor.',
  unavailable: 'Não deu para consultar os sites agora. Tente abrir a ficha de novo daqui a pouco.',
}
const Tag = ({ t }: { t: string }) => <span className="shrink-0 rounded-full bg-neutral-200 px-2 py-0.5 text-xs font-semibold dark:bg-neutral-700">{t}</span>

/** Pedidos e anúncios que o cliente tem nos sites. Consultado na hora pelo telefone; o CRM não guarda cópia. */
export function EcoPanel({ id }: { id: number }) {
  const r = useQuery({ queryKey: ['wa-eco', id], queryFn: () => wa<{ data: WaEco | null; reason: string | null }>(`/contacts/${id}/ecosystem`), staleTime: 300000 })
  const muted = (t: string) => <p className="text-xs text-neutral-500">{t}</p>
  if (r.isLoading) return muted('Consultando os sites…')
  if (r.error) return muted(REASON.unavailable)
  const d = r.data!.data
  if (!d) return muted(REASON[r.data!.reason ?? ''] ?? REASON.unavailable)
  if (!d.accounts.length && !d.orders.length) return muted('Nenhuma conta nos sites com este telefone.')
  const item = 'rounded-lg p-2.5 ring-1 ring-black/10 dark:ring-white/15'
  return (
    <div className="space-y-2">
      {d.accounts.length > 0 && muted(`Conta${d.accounts.length > 1 ? 's' : ''} com este telefone: ${d.accounts.map((a) => `${a.first_name}${a.since ? `, desde ${new Date(a.since).getFullYear()}` : ''}`).join('; ')}.`)}
      <ul className="space-y-2">
        {d.orders.map((o) => <li key={o.code} className={item}><div className="flex items-start gap-2"><b className="min-w-0 flex-1 break-words">Pedido {o.code}</b><Tag t={o.status_label} /></div>
          <p className="text-xs text-neutral-500">{o.workshop ?? 'Marceneiros'}{o.updated_at ? ` · atualizado ${when(o.updated_at)}` : ''}</p></li>)}
        {d.campaigns.map((c, i) => <li key={`c${i}`} className={item}><div className="flex items-start gap-2"><b className="min-w-0 flex-1 break-words">{c.name}</b><Tag t={c.status_label} /></div>
          <p className="text-xs text-neutral-500">Publicidade{c.plan ? `, plano ${c.plan}` : ''} · {dayLabel(c.starts_on)} a {dayLabel(c.ends_on)}</p></li>)}
        {d.listings.map((l, i) => <li key={`l${i}`} className={item}><div className="flex items-start gap-2">
          {l.url ? <a href={l.url} target="_blank" rel="noreferrer" className="min-w-0 flex-1 break-words font-bold underline">{l.title} <ExternalLink className="inline h-3 w-3" aria-label="abre em outra aba" /></a> : <b className="min-w-0 flex-1 break-words">{l.title}</b>}<Tag t={l.status_label} /></div>
          <p className="text-xs text-neutral-500">{l.site}{l.price_cents != null ? ` · ${money(l.price_cents)}` : ''}{l.expires_at ? ` · vale até ${dayLabel(l.expires_at.slice(0, 10))}` : ''}</p></li>)}
      </ul>
      {!d.orders.length && !d.campaigns.length && !d.listings.length && muted('Tem conta, mas nenhum pedido ou anúncio.')}
      {muted('O telefone foi informado pela própria pessoa no cadastro. Confirme quem é antes de passar informação.')}
    </div>
  )
}

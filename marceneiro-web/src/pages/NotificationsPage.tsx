import { useEffect, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { HelpCircle, MessageCircle } from 'lucide-react'
import { resetTours } from '@/tour/Tour'
import { api } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { dateTime } from '@/lib'
import { Box, ErrorNote, Field, LoginHint, Page } from '@/components/Bits'

type Prefs = { available: boolean; opt_in: boolean; opt_in_at: string | null; phone_masked: string | null; events: string[] | null; options: Record<string, string> }

/** Avisos por WhatsApp (ADR-069): consentimento explícito, escolha dos assuntos e saída a qualquer momento. */
export function NotificationsPage() {
  const token = useAuthStore((s) => s.token)
  const qc = useQueryClient()
  const r = useQuery({ queryKey: ['mcq-notif'], queryFn: () => api<{ data: Prefs }>('/marceneiro/notificacoes'), enabled: !!token })
  const p = r.data?.data
  const [phone, setPhone] = useState('')
  const [events, setEvents] = useState<string[]>([])
  const [agree, setAgree] = useState(false)
  const [tipsReset, setTipsReset] = useState(false)
  useEffect(() => { if (p) setEvents(p.events ?? Object.keys(p.options)) }, [p])
  const save = useMutation({ mutationFn: (optIn: boolean) => api<{ data: Prefs }>('/marceneiro/notificacoes', { method: 'PUT', body: { whatsapp_opt_in: optIn, phone: phone || null, events: optIn ? events : null } }),
    onSuccess: (x) => { qc.setQueryData(['mcq-notif'], x); setPhone(''); setAgree(false) } })
  if (!token) return <Page title="Avisos"><LoginHint /></Page>
  if (!p) return <Page title="Avisos"><ErrorNote error={r.error} />{r.isLoading && <p className="muted">Carregando…</p>}</Page>
  return (
    <Page title="Avisos" lead="Os avisos aparecem no site em tempo real. Por WhatsApp, só se você quiser.">
      <Box>
        <h2 className="flex items-center gap-2 font-black"><MessageCircle size={18} /> WhatsApp</h2>
        {!p.available && <p className="mt-2 rounded-xl bg-amber-100 p-3 text-sm text-amber-900 dark:bg-amber-900/30 dark:text-amber-200">O envio por WhatsApp ainda não está ligado na plataforma. Você pode deixar seu consentimento registrado; nada é enviado até a integração oficial estar pronta.</p>}
        {p.opt_in ? <>
          <p className="mt-2 text-sm">Você aceitou receber avisos no número {p.phone_masked} em {dateTime(p.opt_in_at)}.</p>
          <button onClick={() => save.mutate(false)} disabled={save.isPending} className="btn-ghost mt-3">Não quero mais (apaga meu número)</button>
        </> : <form onSubmit={(e) => { e.preventDefault(); save.mutate(true) }} className="mt-3 space-y-3">
          <Field label="Celular com DDD"><input required inputMode="tel" maxLength={20} value={phone} onChange={(e) => setPhone(e.target.value)} className="field" placeholder="(11) 99999-0000" /></Field>
          <fieldset><legend className="mb-1 text-sm font-semibold">Sobre o quê</legend>
            {Object.entries(p.options).map(([k, l]) => <label key={k} className="flex items-center gap-2 text-sm"><input type="checkbox" checked={events.includes(k)} onChange={() => setEvents(events.includes(k) ? events.filter((x) => x !== k) : [...events, k])} /> {l}</label>)}</fieldset>
          <label className="flex items-start gap-2 text-sm"><input type="checkbox" required checked={agree} onChange={(e) => setAgree(e.target.checked)} className="mt-1" />
            Aceito receber esses avisos por WhatsApp. As mensagens só dizem o assunto; os detalhes ficam no site. Posso sair quando quiser.</label>
          <button className="btn-primary" disabled={save.isPending || !agree || !events.length}>Quero receber</button>
        </form>}
        <ErrorNote error={save.error} />
      </Box>
      <Box>
        <h2 className="flex items-center gap-2 font-black"><HelpCircle size={18} /> Dicas do site</h2>
        <p className="mt-1 text-sm">As dicas em balões aparecem na primeira vez em cada tela. Em qualquer tela, o botão “?” no canto reabre as dicas dela.</p>
        <button onClick={() => { void resetTours(token).then(() => { void qc.invalidateQueries({ queryKey: ['mcq-tours'] }); setTipsReset(true) }) }} className="btn-ghost mt-3">Mostrar todas as dicas de novo</button>
        {tipsReset && <p className="mt-2 text-sm text-ok">Pronto! As dicas voltam a aparecer quando você abrir cada tela.</p>}
      </Box>
    </Page>
  )
}

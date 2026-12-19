import { useState } from 'react'
import { Link, useNavigate } from 'react-router'
import { useMutation, useQuery } from '@tanstack/react-query'
import { BadgePercent, CalendarDays, Coins, Megaphone, Store, Users } from 'lucide-react'
import { api, googleLoginUrl } from '@/services/api'
import { useMe } from '@/services/session'
import { ErrorNote } from '@/components/Ui'

const FEATURES = [
  { icon: Store, t: 'Vitrine no marketplace', d: 'Fotos, barbeiros, serviços com preço, horário de funcionamento e avaliações verificadas.' },
  { icon: CalendarDays, t: 'Agenda online', d: 'Cada barbeiro com os próprios horários, folgas e bloqueios. Encaixe pela recepção.' },
  { icon: Users, t: 'Fila de quem chegou', d: 'Senha pelo celular, estimativa de espera e chamada do próximo com um toque.' },
  { icon: Coins, t: 'Caixa e comissão', d: 'Serviços e produtos por barbeiro, forma de pagamento, fechamento do dia e comissão calculada.' },
  { icon: Megaphone, t: 'Clientes e campanhas', d: 'Lista de clientes com visitas e gasto, e ofertas com cupom para quem aceitou receber.' },
  { icon: BadgePercent, t: 'Sinal online (opcional)', d: 'Com a sua conta do Mercado Pago, o sinal do horário cai direto para você.' },
]

export function ForBarbersPage() {
  const { logged } = useMe()
  const nav = useNavigate()
  const [name, setName] = useState('')
  const [barber, setBarber] = useState(true)
  const mine = useQuery({ queryKey: ['bb-panel-mine'], queryFn: () => api<{ data: { shops: { id: number; name: string }[] } }>('/barbeiros/painel'), enabled: logged })
  const create = useMutation({ mutationFn: () => api<{ data: { id: number } }>('/barbeiros/painel', { method: 'POST', body: { name, owner_is_barber: barber } }), onSuccess: (r) => nav(`/painel/${r.data.id}/vitrine`) })
  return (
    <>
      <section className="grain relative overflow-hidden bg-ink text-cream">
        <div className="mx-auto grid max-w-7xl gap-10 px-4 py-16 md:py-24 lg:grid-cols-[1.2fr_1fr] lg:items-center">
          <div className="rise">
            <p className="kicker text-brand">Para barbearias</p>
            <h1 className="display mt-3 text-6xl font-bold leading-[0.92] md:text-7xl">A barbearia inteira<br />num painel só.</h1>
            <p className="mt-6 max-w-lg text-lg text-cream/75">Vitrine no marketplace da quebrada, agenda dos barbeiros, fila, caixa com comissão e campanhas para os seus clientes. Cadastro sem custo.</p>
          </div>
          <div className="rise border border-white/10 bg-coal p-6 md:p-8" style={{ animationDelay: '100ms' }}>
            {!logged ? (
              <><p className="display text-2xl font-semibold">Comece em 2 minutos</p><p className="mt-2 text-sm text-cream/70">Entre com a conta Google da Daquebrada. A mesma que vale para todos os serviços.</p>
                <a href={googleLoginUrl()} className="btn-brass mt-6 w-full">Entrar com Google</a></>
            ) : (
              <form onSubmit={(e) => { e.preventDefault(); create.mutate() }}>
                <p className="display text-2xl font-semibold">Cadastrar barbearia</p>
                {(mine.data?.data.shops.length ?? 0) > 0 && <p className="mt-2 text-sm text-cream/70">Você já tem barbearia: <Link to="/painel" className="text-brand underline">abrir o painel</Link>.</p>}
                <label className="mt-5 block text-sm">Nome da barbearia<input value={name} onChange={(e) => setName(e.target.value)} required minLength={3} maxLength={120} className="mt-1 min-h-11 w-full border border-white/15 bg-white/5 px-3 text-cream outline-none focus:border-brand" /></label>
                <label className="mt-3 flex items-center gap-2 text-sm"><input type="checkbox" checked={barber} onChange={(e) => setBarber(e.target.checked)} />Eu também corto (aparecer na agenda)</label>
                {create.error && <div className="mt-3"><ErrorNote error={create.error} /></div>}
                <button type="submit" className="btn-brass mt-5 w-full" disabled={create.isPending || name.trim().length < 3}>Criar e montar a vitrine</button>
                <p className="mt-3 text-xs text-cream/50">A vitrine só aparece no marketplace quando você publicar, com endereço, serviços e horários preenchidos.</p>
              </form>
            )}
          </div>
        </div>
        <div className="h-2 pole" aria-hidden />
      </section>
      <section className="mx-auto max-w-7xl px-4 py-16">
        <div className="grid gap-px bg-line sm:grid-cols-2 lg:grid-cols-3">
          {FEATURES.map((f) => { const Icon = f.icon; return (
            <div key={f.t} className="bg-bone p-7"><Icon className="h-6 w-6 text-brand-strong" aria-hidden /><p className="display mt-4 text-xl font-semibold">{f.t}</p><p className="mt-2 text-sm text-neutral-600">{f.d}</p></div>) })}
        </div>
        <p className="mt-6 text-sm text-neutral-500">Papéis da equipe: dono, gerente, barbeiro e recepção. Cada pessoa entra com a própria conta e vê só o que o papel permite.</p>
      </section>
    </>
  )
}

import { useState } from 'react'
import { useNavigate } from 'react-router'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { api, googleLoginUrl } from '@/services/api'
import { useMe } from '@/services/session'
import { ErrorNote, Field } from '@/components/Ui'
import { useSeo } from '@/components/useSeo'

export function RegisterPage() {
  const { logged } = useMe()
  const nav = useNavigate(); const qc = useQueryClient()
  const [name, setName] = useState('')
  const create = useMutation({ mutationFn: () => api<{ data: { id: number } }>('/mecanicos/painel', { method: 'POST', body: { name } }), onSuccess: (r) => { void qc.invalidateQueries({ queryKey: ['mine'] }); void nav(`/painel/${r.data.id}?aba=dados`) } })
  useSeo({ title: 'Cadastre sua oficina mecânica | Mecânicos da Quebrada', description: 'Página própria com fotos, vídeos, avaliações, WhatsApp e agenda online ligada ao Google Agenda.', path: '/cadastrar' })
  return (
    <>
      <section className="bg-ink text-paper"><div className="wrap grid gap-10 py-10 lg:grid-cols-[1.1fr_1fr] lg:items-center lg:py-14">
        <div><h1 className="display text-5xl md:text-6xl">Sua oficina no mapa de quem precisa</h1><p className="mt-5 max-w-lg text-lg text-paper/85">Mostre a estrutura, os serviços e o trabalho feito. O cliente chama no WhatsApp ou marca um horário que está mesmo livre.</p></div>
        <div className="rounded-3xl bg-paper p-6 text-ink sm:p-8">{!logged ? <><h2 className="display text-2xl">Entre para começar</h2><p className="mt-2 text-sm text-muted">Usamos a sua conta Google só para saber quem você é. Ligar o Google Agenda é outro passo, opcional, dentro do painel.</p><a href={googleLoginUrl()} className="btn-dark mt-5 w-full">Entrar com Google</a></>
          : <form onSubmit={(e) => { e.preventDefault(); create.mutate() }} className="space-y-4"><h2 className="display text-2xl">Como a oficina se chama?</h2><Field label="Nome fantasia"><input required minLength={2} maxLength={120} value={name} onChange={(e) => setName(e.target.value)} autoComplete="organization" className="field" /></Field>{create.error && <ErrorNote error={create.error} />}<button disabled={create.isPending} className="btn-dark w-full">Continuar o cadastro</button><p className="text-xs text-muted">Fica salvo como rascunho. Nada aparece no site antes de você enviar e a equipe conferir.</p></form>}</div>
      </div></section>
      <section className="wrap py-14"><h2 className="display text-3xl md:text-4xl">Como funciona</h2>
        <ol className="mt-6 grid gap-6 md:grid-cols-3">{[['Preencha', 'Endereço, horário, especialidades e serviços. Dá para parar e continuar depois.'], ['A equipe confere', 'Olhamos se está tudo certo e publicamos. Se faltar algo, o aviso aparece no seu painel.'], ['Ligue a agenda', 'Diga quantos carros atende por vez e, se quiser, conecte o Google Agenda. Os pedidos chegam só nos horários livres.']].map(([t, d], i) => <li key={t} className="flex gap-4"><span className="display grid size-12 shrink-0 place-items-center rounded-full bg-brand text-xl" aria-hidden>{i + 1}</span><div><h3 className="display text-xl">{t}</h3><p className="mt-1 text-muted">{d}</p></div></li>)}</ol>
      </section>
    </>
  )
}

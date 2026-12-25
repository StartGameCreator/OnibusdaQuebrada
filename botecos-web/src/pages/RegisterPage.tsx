import { useState } from 'react'
import { useNavigate } from 'react-router'
import { useMutation } from '@tanstack/react-query'
import { api, googleLoginUrl } from '@/services/api'
import { useMe } from '@/services/session'
import { brl } from '@/services/format'
import { ErrorNote, Field } from '@/components/Ui'
import { useSeo } from '@/components/useSeo'
import { useCatalog } from '@/pages/SearchPage'

export function RegisterPage() {
  const { logged } = useMe()
  const nav = useNavigate()
  const cat = useCatalog()
  const [name, setName] = useState(''); const [category, setCategory] = useState('')
  const create = useMutation({ mutationFn: () => api<{ data: { id: number } }>('/botecos/painel', { method: 'POST', body: { name, category_id: Number(category) } }), onSuccess: (r) => nav(`/painel/${r.data.id}`) })
  useSeo({ title: 'Cadastre seu bar ou restaurante de graça | Botecos da Quebrada', description: 'Página própria com cardápio, WhatsApp, mapa e fotos. O cadastro básico é grátis e pode entrar no concurso de comida de boteco.', path: '/cadastrar' })
  return (
    <>
      <section className="bg-ink text-paper"><div className="wrap grid gap-10 py-10 lg:grid-cols-[1.1fr_1fr] lg:items-center lg:py-14">
        <div><h1 className="display text-5xl md:text-6xl">Seu boteco no celular de quem está com fome</h1><p className="mt-5 max-w-lg text-lg text-paper/85">Uma página só sua, com cardápio, fotos, horário, rota no mapa e um botão que abre o seu WhatsApp. O cadastro básico é grátis.</p>{!!cat?.cities.length && <p className="mt-4 max-w-lg font-semibold text-brand">Cadastros abertos em {cat.cities.map((c) => c.full_name).join(', ').replace(/, ([^,]*)$/, ' e $1')}.</p>}</div>
        <div className="rounded-3xl bg-paper p-6 text-ink sm:p-8">{!logged ? <><h2 className="display text-2xl">Entre para começar</h2><p className="mt-2 text-sm text-muted">Usamos a sua conta Google só para saber quem você é. O portal não acessa nem altera o Perfil da Empresa do seu estabelecimento no Google.</p><a href={googleLoginUrl()} className="btn-dark mt-5 w-full">Entrar com Google</a></>
          : <form onSubmit={(e) => { e.preventDefault(); create.mutate() }} className="space-y-4"><h2 className="display text-2xl">Vamos lá: como se chama?</h2>
            <Field label="Nome do estabelecimento"><input required minLength={2} maxLength={120} value={name} onChange={(e) => setName(e.target.value)} autoComplete="organization" className="field" /></Field>
            <Field label="Tipo"><select required value={category} onChange={(e) => setCategory(e.target.value)} className="field"><option value="">Escolha</option>{cat?.categories.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</select></Field>
            {create.error && <ErrorNote error={create.error} />}<button disabled={create.isPending} className="btn-dark w-full">Continuar o cadastro</button><p className="text-xs text-muted">Nada aparece no site antes de você enviar e a equipe conferir.</p></form>}</div>
      </div></section>
      <section className="wrap py-14"><h2 className="display text-3xl md:text-4xl">Como funciona</h2>
        <ol className="mt-6 grid gap-6 md:grid-cols-3">{[['Preencha', 'Endereço, horário, WhatsApp e cardápio. Dá para parar e voltar depois.'], ['A equipe confere', 'A gente olha se está tudo certo e publica. Se faltar algo, avisamos no seu painel.'], ['Acompanhe', 'Veja quantas pessoas abriram sua página, chamaram no WhatsApp e pediram a rota.']].map(([t, d], i) => <li key={t} className="flex gap-4"><span className="display grid size-12 shrink-0 place-items-center rounded-full bg-brand text-xl" aria-hidden>{i + 1}</span><div><h3 className="display text-xl">{t}</h3><p className="mt-1 text-muted">{d}</p></div></li>)}</ol>
        {!!cat?.plans.length && <><h2 className="display mt-14 text-3xl">Planos</h2><ul className="mt-5 grid gap-4 md:grid-cols-3">{cat.plans.map((p) => <li key={p.id} className="surface p-6"><h3 className="display text-2xl">{p.name}</h3><p className="mt-1 text-xl font-bold">{p.price_cents ? `${brl(p.price_cents)} por mês` : 'Grátis'}</p>{p.description && <p className="mt-2 text-sm text-muted">{p.description}</p>}</li>)}</ul></>}
      </section>
    </>
  )
}

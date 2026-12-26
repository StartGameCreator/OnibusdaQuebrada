import { useState } from 'react'
import { Link, useNavigate } from 'react-router'
import { useMutation } from '@tanstack/react-query'
import { api, googleLoginUrl } from '@/services/api'
import { useMe } from '@/services/session'
import { ErrorNote, Field } from '@/components/Ui'
import { useSeo } from '@/components/useSeo'

const STEPS = ['Conte o básico: nome, endereço, categoria e horário.', 'Monte o cardápio com fotos, tamanhos, sabores e adicionais.', 'Escolha como recebe: Mercado Pago da sua loja, dinheiro, maquininha ou Pix na porta.', 'Envie para análise. Aprovada, a loja entra no ar.']

export function RegisterPage() {
  const { logged } = useMe()
  const nav = useNavigate()
  const [name, setName] = useState('')
  const save = useMutation({ mutationFn: () => api<{ data: { id: number } }>('/delivery/painel', { method: 'POST', body: { name } }), onSuccess: ({ data }) => void nav(`/painel/${data.id}?aba=dados`) })
  useSeo({ title: 'Cadastre sua loja | Delivery Food da Quebrada', path: '/cadastrar', description: 'Restaurante, lanchonete, mercado, farmácia ou loja: cadastre o seu cardápio e receba pedidos do bairro.' })
  return (
    <div className="wrap grid max-w-5xl gap-10 pb-16 pt-10 lg:grid-cols-[1.2fr_1fr] lg:items-start">
      <div><h1 className="display text-4xl md:text-5xl">Venda para o seu bairro</h1><p className="mt-3 text-lg text-muted">Pedidos, cardápio, entrega e promoções num painel que funciona no celular.</p>
        <ol className="mt-6 space-y-4">{STEPS.map((s, i) => <li key={s} className="flex gap-4"><span className="grid size-9 shrink-0 place-items-center rounded-full bg-ink font-black text-brand">{i + 1}</span><span className="pt-1.5">{s}</span></li>)}</ol>
        <p className="mt-6 text-sm text-muted">Farmácia precisa mostrar a licença antes de entrar no ar. Dúvidas sobre os seus dados? Veja a <Link to="/privacidade" className="underline">privacidade</Link>.</p></div>
      <section className="surface p-6"><h2 className="display text-2xl">Começar</h2>{logged ? <form onSubmit={(e) => { e.preventDefault(); save.mutate() }} className="mt-4 space-y-4"><Field label="Nome da loja"><input required minLength={2} maxLength={120} value={name} onChange={(e) => setName(e.target.value)} className="field" /></Field>{save.error && <ErrorNote error={save.error} />}<button disabled={save.isPending} className="btn-primary w-full">Criar cadastro</button><p className="text-sm text-muted">Fica como rascunho até você enviar.</p></form>
        : <><p className="mt-3">Use a sua conta Google. É a mesma de todos os sites da Daquebrada.</p><a href={googleLoginUrl()} className="btn-dark mt-5 w-full">Entrar com Google</a></>}</section>
    </div>
  )
}

import { Link } from 'react-router'
import { ArrowRight, KeyRound, LogOut, MonitorSmartphone, MousePointerClick, ShieldCheck } from 'lucide-react'
import { CtaBand, PageIntro } from '@/components/Blocks'
import { googleLoginUrl } from '@/services/api'
import { useMe } from '@/services/session'

const STEPS = [
  { icon: KeyRound, title: 'Entre uma vez', text: 'Use a sua conta Google. Não precisa criar senha nem preencher um cadastro em cada site.' },
  { icon: MousePointerClick, title: 'Abra o que precisar', text: 'Em Serviços ou em Minha conta, toque em “Entrar conectado”: o site abre já com o seu login.' },
  { icon: MonitorSmartphone, title: 'Veja onde está conectado', text: 'Minha conta mostra cada site e aparelho onde a sua conta está aberta.' },
  { icon: LogOut, title: 'Saia de tudo quando quiser', text: 'Um botão encerra o login em todos os sites e aparelhos de uma vez.' },
]

export function OneAccountPage() {
  const { logged } = useMe()
  return (
    <>
      <PageIntro eyebrow="Uma conta para tudo" title="Entre uma vez. Use todos os serviços.">
        A mesma conta vale no Ônibus, nas Notícias, no Marceneiros, no Profissionais e em todos os outros sites da Daquebrada.
      </PageIntro>
      <section className="mx-auto max-w-6xl px-5 pb-16">
        <ol className="grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
          {STEPS.map((s, i) => { const Icon = s.icon; return (
            <li key={s.title} className="soft-card p-7">
              <div className="flex items-center justify-between"><span className="grid h-11 w-11 place-items-center rounded-2xl bg-brand"><Icon className="h-5 w-5" aria-hidden /></span><span className="text-sm font-semibold text-neutral-400">0{i + 1}</span></div>
              <h2 className="mt-6 text-lg font-semibold">{s.title}</h2>
              <p className="mt-2 leading-relaxed text-neutral-600">{s.text}</p>
            </li>) })}
        </ol>
      </section>
      <section className="border-y border-line bg-white">
        <div className="mx-auto grid max-w-6xl gap-10 px-5 py-20 md:grid-cols-[auto_1fr]">
          <ShieldCheck className="h-12 w-12 text-ink" aria-hidden />
          <div>
            <h2 className="text-3xl font-semibold tracking-tight md:text-4xl">Segurança sem complicação</h2>
            <ul className="mt-6 grid gap-4 text-lg leading-relaxed text-neutral-600 md:grid-cols-2">
              <li>Não existe senha da Daquebrada para vazar: quem confirma que é você é o Google.</li>
              <li>A passagem de um site para outro usa um código que vale uma vez só e expira em pouco tempo.</li>
              <li>O login só pode ir para os sites da própria Daquebrada, nunca para endereços de fora.</li>
              <li>Cada entrada fica registrada, e você pode encerrar qualquer uma em Minha conta.</li>
            </ul>
          </div>
        </div>
      </section>
      <CtaBand title={logged ? 'Sua conta já está pronta.' : 'Pronto para começar?'} text={logged ? 'Abra os seus serviços já conectado.' : 'Leva poucos segundos e serve para todos os serviços.'}>
        {logged
          ? <Link to="/conta" className="inline-flex items-center gap-2 rounded-full bg-ink px-6 py-3.5 font-semibold text-paper hover:bg-neutral-800">Minha conta <ArrowRight className="h-4 w-4" aria-hidden /></Link>
          : <a href={googleLoginUrl()} className="inline-flex items-center gap-2 rounded-full bg-ink px-6 py-3.5 font-semibold text-paper hover:bg-neutral-800">Entrar com Google <ArrowRight className="h-4 w-4" aria-hidden /></a>}
      </CtaBand>
    </>
  )
}

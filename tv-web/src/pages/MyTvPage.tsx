import { Link } from 'react-router'
import { Trash2, X } from 'lucide-react'
import { ContinueCard, ProgramCard } from '@/components/Row'
import { Empty, ErrorNote, Spinner } from '@/components/Ui'
import { useSeo } from '@/components/useSeo'
import { googleLoginUrl } from '@/services/api'
import { useMyTv, useMyTvActions } from '@/services/myTv'
import { GRID } from './ChannelPage'

export function MyTvPage() {
  useSeo({ title: 'Minha TV | TV da Quebrada', noindex: true })
  const { history, list, loading, error, logged } = useMyTv()
  const { forget } = useMyTvActions()
  return (
    <div className="wrap space-y-12 pb-8 pt-8">
      <header><h1 className="display text-4xl sm:text-5xl">Minha TV</h1>
        {!logged && <div className="mt-4 flex flex-wrap items-center gap-4 rounded-xl bg-panel p-4"><p className="min-w-0 flex-1 basis-72 text-white/85">O que você assiste e guarda fica só neste aparelho. Entre com a sua conta para continuar de onde parou em qualquer tela.</p><a href={googleLoginUrl()} className="btn-primary">Entrar com Google</a></div>}
      </header>
      {loading ? <Spinner /> : error && !history.length ? <ErrorNote error={error} /> : (
        <>
          <section><div className="mb-4 flex flex-wrap items-center justify-between gap-3"><h2 className="display text-2xl">Assistidos</h2>{history.length > 0 && <button type="button" onClick={() => forget.mutate(undefined)} disabled={forget.isPending} className="btn-soft btn-sm"><Trash2 size={16} /> Limpar histórico</button>}</div>
            {history.length ? <ul className={GRID}>{history.map((e) => <ContinueCard key={e.id} e={e} spot="visto" grid action={<button type="button" onClick={() => forget.mutate(e.id)} className="mt-1 inline-flex min-h-11 items-center gap-1 text-sm text-muted hover:text-paper"><X size={16} aria-hidden /> Tirar<span className="sr-only"> {e.title} do histórico</span></button>} />)}</ul>
              : <Empty title="Você ainda não assistiu a nada"><p>O que você começar a ver aparece aqui, no ponto em que parou.</p><Link to="/" data-first className="btn-primary mt-5">Ver os programas</Link></Empty>}
          </section>
          <section><h2 className="display mb-4 text-2xl">Minha lista</h2>
            {list.length ? <ul className={GRID}>{list.map((p) => <ProgramCard key={p.id} p={p} spot="lista" grid />)}</ul> : <Empty title="Sua lista está vazia"><p>Toque em “Minha lista” em um programa para guardar e ver depois.</p></Empty>}
          </section>
        </>
      )}
    </div>
  )
}

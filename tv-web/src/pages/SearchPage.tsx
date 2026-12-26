import { useEffect, useState } from 'react'
import { Link, useSearchParams } from 'react-router'
import { Search } from 'lucide-react'
import { ProgramCard } from '@/components/Row'
import { Empty, ErrorNote } from '@/components/Ui'
import { useSeo } from '@/components/useSeo'
import { plural } from '@/services/format'
import { useCatalog, useSearch } from '@/services/queries'
import { GRID } from './ChannelPage'

/** Busca por programa, episódio, canal, apresentador ou convidado. Responde enquanto a pessoa digita. */
export function SearchPage() {
  useSeo({ title: 'Pesquisar | TV da Quebrada', noindex: true })
  const [params, setParams] = useSearchParams()
  const [text, setText] = useState(params.get('q') ?? '')
  const term = (params.get('q') ?? '').trim()
  useEffect(() => { const t = window.setTimeout(() => setParams(text.trim() ? { q: text.trim() } : {}, { replace: true }), 350); return () => window.clearTimeout(t) }, [text])   // eslint-disable-line react-hooks/exhaustive-deps
  const q = useSearch(term)
  const channels = useCatalog()?.channels ?? []
  return (
    <div className="wrap pb-8 pt-8">
      <h1 className="display text-4xl sm:text-5xl">Pesquisar</h1>
      <form role="search" onSubmit={(e) => { e.preventDefault(); setParams(text.trim() ? { q: text.trim() } : {}, { replace: true }) }} className="relative mt-5 max-w-3xl"><Search className="pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 text-muted" aria-hidden /><input type="search" autoFocus value={text} onChange={(e) => setText(e.target.value)} maxLength={80} aria-label="Programa, episódio, canal ou pessoa" placeholder="Programa, episódio, canal ou pessoa" className="field h-14 pl-13 text-lg" /></form>
      <div className="mt-8" aria-live="polite">
        {term.length < 2 ? <div data-row className="flex flex-wrap gap-2">{channels.map((c) => <Link key={c.slug} to={`/${c.slug}`} className="chip">{c.name}</Link>)}</div>
          : q.error ? <ErrorNote error={q.error} retry={() => void q.refetch()} />
            : !q.data ? <p className="text-muted">Procurando…</p>
              : q.data.length ? <><p className="mb-4 text-sm text-muted">{plural(q.data.length, 'resultado', 'resultados')} para “{term}”</p><ul className={GRID}>{q.data.map((p) => <ProgramCard key={p.id} p={p} spot="busca" grid />)}</ul></>
                : <Empty title={`Nada encontrado para “${term}”`}><p>Confira a escrita ou procure pelo nome do canal, do programa ou de quem apresenta.</p></Empty>}
      </div>
    </div>
  )
}

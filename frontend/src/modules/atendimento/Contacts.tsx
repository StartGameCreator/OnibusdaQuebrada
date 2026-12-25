import { useState } from 'react'
import { useMutation, useQuery } from '@tanstack/react-query'
import { Download, Megaphone, Search, UserPlus } from 'lucide-react'
import { ErrorState, Loading } from '@/components/States'
import { wa, waBlobUrl } from '@/services/wacrm'
import { ContactForm, filterSelect } from './forms'
import { NewsSheet } from './News'
import { btnDark, btnLine, chip, inp, money, phoneFmt, plural, when, type WaContact, type WaMe } from './common'
import type { useWaNav } from './nav'

type Row = WaContact & { last_message_at: string | null; open_deals: number; open_cents: number }

export function Contacts({ me, nav }: { me: WaMe; nav: ReturnType<typeof useWaNav> }) {
  const [f, setF] = useState({ q: '', tag: '', topic: '', source: '', news: '' })
  const [page, setPage] = useState(1)
  const [adding, setAdding] = useState(false)
  const [news, setNews] = useState(false)
  const set = (k: keyof typeof f, v: string) => { setF({ ...f, [k]: v }); setPage(1) }
  const qs = new URLSearchParams({ ...Object.fromEntries(Object.entries(f).filter(([, v]) => v.trim())), page: String(page) }).toString()
  const r = useQuery({ queryKey: ['wa-contacts', qs], queryFn: () => wa<{ data: Row[]; meta: { total: number; per_page: number; tags: [string, number][] } }>(`/contacts?${qs}`), placeholderData: (p) => p })
  const exp = useMutation({
    mutationFn: () => waBlobUrl('/contacts-export', 'Não foi possível gerar a planilha.'),
    onSuccess: (url) => { const a = document.createElement('a'); a.href = url; a.download = 'contatos-crm.csv'; a.click(); setTimeout(() => URL.revokeObjectURL(url), 10000) },
  })
  const m = r.data?.meta
  const pages = m ? Math.ceil(m.total / m.per_page) : 1
  return (
    <div className="mx-auto max-w-5xl space-y-3">
      <div className="flex items-center gap-2">
        <p className="whitespace-nowrap text-lg font-black">{m ? plural(m.total, 'contato', 'contatos') : 'Contatos'}</p>
        {me.is_admin && <button type="button" className={`${btnLine} ml-auto min-h-11 px-3`} disabled={exp.isPending} onClick={() => exp.mutate()}><Download className="h-4 w-4" /> Planilha</button>}
        <button type="button" className={`${btnDark} min-h-11 px-4 text-sm ${me.is_admin ? '' : 'ml-auto'}`} onClick={() => setAdding(true)}><UserPlus className="h-4 w-4" /> Cliente</button>
      </div>
      <div className="flex flex-wrap gap-2">
        <button type="button" className={`${btnLine} min-h-10 px-3`} onClick={() => setNews(true)}><Megaphone className="h-4 w-4" /> Lista de novidades</button>
        <button type="button" aria-pressed={!!f.news} className={chip(!!f.news)} onClick={() => set('news', f.news ? '' : 'true')}>Só quem aceitou novidades</button></div>
      <div className="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap">
        <label className="relative col-span-2 sm:w-72"><Search className="absolute left-2 top-2.5 h-4 w-4 text-neutral-400" aria-hidden /><input value={f.q} onChange={(e) => set('q', e.target.value)} placeholder="Nome, empresa ou telefone" className={`${inp} pl-8`} aria-label="Buscar contato" /></label>
        <select value={f.topic} onChange={(e) => set('topic', e.target.value)} className={filterSelect} aria-label="Assunto"><option value="">Todos os assuntos</option>{Object.entries(me.topics).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select>
        <select value={f.source} onChange={(e) => set('source', e.target.value)} className={filterSelect} aria-label="Origem"><option value="">Todas as origens</option>{Object.entries(me.sources).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select>
        {!!m?.tags.length && <select value={f.tag} onChange={(e) => set('tag', e.target.value)} className={filterSelect} aria-label="Etiqueta"><option value="">Todas as etiquetas</option>{m.tags.map(([t, n]) => <option key={t} value={t}>{t} ({n})</option>)}</select>}
      </div>
      {(r.error || exp.error) && <ErrorState error={r.error ?? exp.error} />}
      {r.isLoading && <Loading />}
      {r.data && (r.data.data.length ? (
        <ul className="divide-y divide-black/5 overflow-hidden rounded-xl bg-white ring-1 ring-black/5 dark:divide-white/10 dark:bg-neutral-900">
          {r.data.data.map((c) => (
            <li key={c.id}><button type="button" onClick={() => nav.go({ contato: c.id })} className="flex w-full items-center gap-3 px-3 py-2.5 text-left text-sm hover:bg-neutral-50 dark:hover:bg-neutral-800">
              <span className="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-emerald-100 font-black text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-200">{c.name.slice(0, 1).toUpperCase()}</span>
              <span className="min-w-0 flex-1"><b className="block truncate">{c.name}{c.company && <span className="font-normal text-neutral-500"> · {c.company}</span>}</b>
                <span className="block truncate text-xs text-neutral-500">{phoneFmt(c.phone)}{c.city ? ` · ${c.city}` : ''}{c.news ? ' · novidades' : ''}{c.tags.length ? ` · ${c.tags.join(', ')}` : ''}</span></span>
              <span className="shrink-0 text-right text-xs text-neutral-500">{c.open_deals > 0 && <b className="block tabular-nums text-neutral-900 dark:text-neutral-100">{money(c.open_cents)}</b>}{when(c.last_message_at) || 'não escreveu'}</span>
            </button></li>))}
        </ul>
      ) : <p className="py-10 text-center text-sm text-neutral-500">{Object.values(f).some(Boolean) ? 'Nenhum contato com esse filtro.' : 'Quem escrever para o atendimento entra aqui sozinho. Você também pode cadastrar um cliente à mão.'}</p>)}
      {pages > 1 && <div className="flex items-center justify-center gap-3 text-sm"><button type="button" className={btnLine} disabled={page <= 1} onClick={() => setPage(page - 1)}>Anterior</button>{page} de {pages}<button type="button" className={btnLine} disabled={page >= pages} onClick={() => setPage(page + 1)}>Próxima</button></div>}
      {news && <NewsSheet me={me} onClose={() => setNews(false)} onList={() => { set('news', 'true'); setNews(false) }} />}
      {adding && <ContactForm onClose={() => setAdding(false)} onSaved={(c) => { setAdding(false); nav.go({ contato: c.id }) }} />}
    </div>
  )
}

import { useEffect, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Copy, Download } from 'lucide-react'
import { ErrorState, Loading } from '@/components/States'
import { wa, waBlobUrl } from '@/services/wacrm'
import { Sheet } from './Sheet'
import { btnDark, btnLine, inp, plural, type WaMe } from './common'

interface NewsData { total: number; origins: { origin: string; total: number }[]; channel_url: string; origin: string; text: string; link: string | null }
const label = 'block text-xs font-semibold [&>input]:mt-1.5'

/** Link e QR code de entrada. A pessoa manda a primeira mensagem; a equipe não inclui ninguém e o CRM não envia para a lista. */
export function NewsSheet({ me, onList, onClose }: { me: WaMe; onList: () => void; onClose: () => void }) {
  const [origin, setOrigin] = useState('')
  const [asked, setAsked] = useState('')
  const [img, setImg] = useState<string | null>(null)
  const [copied, setCopied] = useState(false)
  useEffect(() => { const t = setTimeout(() => setAsked(origin.trim()), 400); return () => clearTimeout(t) }, [origin])
  const r = useQuery({ queryKey: ['wa-news', asked], queryFn: () => wa<{ data: NewsData }>(`/news?origin=${encodeURIComponent(asked)}`), placeholderData: (p) => p })
  const d = r.data?.data
  const link = d?.link
  const slug = d?.origin ?? ''
  useEffect(() => {
    if (!link) { setImg(null); return }
    let url: string | null = null
    let off = false
    void waBlobUrl(`/news/qr.png?origin=${encodeURIComponent(slug)}`).then((u) => { if (off) URL.revokeObjectURL(u); else { url = u; setImg(u) } }).catch(() => setImg(null))
    setCopied(false)
    return () => { off = true; if (url) URL.revokeObjectURL(url) }
  }, [link, slug])
  return (
    <Sheet title="Lista de novidades" onClose={onClose}>
      {r.isLoading ? <Loading /> : r.error ? <ErrorState error={r.error} /> : d && (
        <div className="space-y-4 text-sm">
          <p>Poste o link no grupo ou nos sites. Quem tocar manda uma mensagem pronta e entra na lista. Para sair, a pessoa responde SAIR.</p>
          <label className={label}>Onde você vai postar (opcional)<input value={origin} onChange={(e) => setOrigin(e.target.value)} maxLength={40} placeholder="Ex.: grupo do bairro" className={inp} />
            <span className="mt-1 block font-normal text-neutral-500">Serve para saber de onde cada pessoa veio.</span></label>
          {link ? <>
            <p className="break-all rounded-lg bg-neutral-100 p-2 text-xs dark:bg-neutral-800">{link}</p>
            <div className="flex flex-wrap gap-2">
              <button type="button" className={`${btnDark} min-h-11 px-4 text-sm`} onClick={() => void navigator.clipboard.writeText(link).then(() => setCopied(true))}><Copy className="h-4 w-4" /> {copied ? 'Copiado ✓' : 'Copiar link'}</button>
              {img && <a href={img} download={`novidades${slug ? `-${slug}` : ''}.png`} className={`${btnLine} min-h-11 px-4 text-sm`}><Download className="h-4 w-4" /> Baixar QR code</a>}</div>
            {img && <img src={img} alt="QR code para entrar na lista de novidades" className="h-44 w-44 rounded-lg bg-white" />}
          </> : <p className="rounded-lg bg-amber-50 p-3 dark:bg-amber-900/20">Conecte o WhatsApp em Ajustes › Conexão para gerar o link.</p>}
          <div className="border-t border-black/10 pt-3 dark:border-white/10">
            <div className="flex items-center"><h3 className="font-black">{plural(d.total, 'pessoa na lista', 'pessoas na lista')}</h3>
              {d.total > 0 && <button type="button" className={`${btnLine} ml-auto`} onClick={onList}>Ver pessoas</button>}</div>
            <ul className="mt-1">{d.origins.map((o) => <li key={o.origin} className="flex py-0.5"><span className="truncate">{o.origin || 'Sem origem'}</span><b className="ml-auto tabular-nums">{o.total}</b></li>)}</ul>
          </div>
          {me.is_admin && <Channel key={d.channel_url} value={d.channel_url} />}
          <p className="text-xs text-neutral-500">O CRM não envia mensagem para a lista: disparo em massa por esta conexão pode bloquear o número.</p>
        </div>)}
    </Sheet>
  )
}

function Channel({ value }: { value: string }) {
  const qc = useQueryClient()
  const [url, setUrl] = useState(value)
  const save = useMutation({ mutationFn: () => wa('/news', { method: 'PUT', body: { channel_url: url } }), onSuccess: () => qc.invalidateQueries({ queryKey: ['wa-news'] }) })
  return (
    <form className="grid gap-2" onSubmit={(e) => { e.preventDefault(); save.mutate() }}>
      <label className={label}>Link do seu canal do WhatsApp (opcional)<input value={url} onChange={(e) => setUrl(e.target.value)} type="url" maxLength={120} placeholder="https://whatsapp.com/channel/…" className={inp} />
        <span className="mt-1 block font-normal text-neutral-500">Vai junto na confirmação de quem entra.</span></label>
      {save.error && <ErrorState error={save.error} />}
      {url.trim() !== value && <button type="submit" disabled={save.isPending} className={`${btnDark} min-h-11 text-sm`}>Salvar canal</button>}
    </form>
  )
}

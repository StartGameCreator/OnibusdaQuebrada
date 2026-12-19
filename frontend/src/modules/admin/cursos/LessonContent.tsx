import { useEffect, useState, type ReactNode } from 'react'
import { Play } from 'lucide-react'

/**
 * Conteúdo das aulas dos Cursos e das reportagens do Eventos (ADR-055/056). Mantenha este arquivo
 * idêntico em cursos-web/src/components/, eventos-web/src/components/ e frontend/src/modules/admin/cursos/.
 *
 * Texto escrito no projeto, em Markdown restrito, renderizado como elementos React (nunca HTML bruto):
 * ## e ### títulos, parágrafos, > citação, > **Dica:** destaque, listas (- e 1.), --- separador,
 * ``` bloco de código ```, ![legenda](https://imagem), **negrito**, *itálico*, `código` e [texto](https://link).
 * Um link de vídeo sozinho num parágrafo vira player, mas só se o servidor o reconheceu (embeds):
 * o endereço do iframe vem sempre da API (YouTube, Facebook, Instagram, TikTok, Vimeo, Dailymotion, Drive).
 */
export interface EmbedVideo { provider: string; label: string; aspect: 'landscape' | 'vertical'; embed_url: string; watch_url: string; thumbnail_url: string | null }

const safeUrl = (u: string) => /^https:\/\/[^\s"'<>]+$/i.test(u)

function inline(text: string, key = ''): ReactNode[] {
  const out: ReactNode[] = []
  const re = /(\*\*([^*]+)\*\*|\*([^*]+)\*|`([^`]+)`|\[([^\]]+)\]\(([^)\s]+)\))/g
  let last = 0
  let m: RegExpExecArray | null
  let i = 0
  while ((m = re.exec(text))) {
    if (m.index > last) out.push(text.slice(last, m.index))
    const k = `${key}-${i++}`
    if (m[2]) out.push(<strong key={k}>{m[2]}</strong>)
    else if (m[3]) out.push(<em key={k}>{m[3]}</em>)
    else if (m[4]) out.push(<code key={k} className="rounded bg-black/10 px-1 py-0.5 font-mono text-[0.92em] dark:bg-white/15">{m[4]}</code>)
    else if (m[5]) out.push(safeUrl(m[6]) ? <a key={k} href={m[6]} target="_blank" rel="noopener noreferrer nofollow" className="font-semibold underline decoration-2 underline-offset-2">{m[5]}</a> : m[5])
    last = re.lastIndex
  }
  if (last < text.length) out.push(text.slice(last))
  return out
}

function lines(text: string, key: string): ReactNode[] {
  return text.split('\n').flatMap((l, i, arr) => [...inline(l, `${key}-${i}`), ...(i < arr.length - 1 ? [<br key={`${key}-br${i}`} />] : [])])
}

/**
 * Player de vídeo externo. Só carrega o iframe quando a pessoa toca em "Assistir" (página leve e sem
 * cookies de terceiros antes do play). Vídeos verticais (Shorts, Reels, TikTok) ficam em pé.
 */
export function VideoFrame({ video, title, autoLoad = false, cta = 'Assistir' }: { video: EmbedVideo; title: string; autoLoad?: boolean; cta?: string }) {
  const [on, setOn] = useState(autoLoad)
  useEffect(() => { setOn(autoLoad) }, [video.embed_url, autoLoad])
  const vertical = video.aspect === 'vertical'
  const box = vertical ? 'mx-auto aspect-[9/16] w-full max-w-[360px] max-h-[80vh]' : 'aspect-video w-full'
  const yt = video.provider.startsWith('youtube')
  return (
    <div className={`overflow-hidden rounded-2xl bg-black ${box}`}>
      {on ? (
        <iframe src={`${video.embed_url}${yt ? '&autoplay=1' : ''}`} title={title} className="size-full" allow="autoplay; encrypted-media; picture-in-picture; fullscreen; clipboard-write" allowFullScreen referrerPolicy="strict-origin-when-cross-origin" />
      ) : (
        <button type="button" onClick={() => setOn(true)} className="group relative block size-full" aria-label={`${cta}: ${title}`}>
          {video.thumbnail_url ? <img src={video.thumbnail_url} alt="" loading="lazy" className="size-full object-cover opacity-80" /> : <span className="block size-full bg-gradient-to-br from-neutral-700 to-black" />}
          <span className="absolute inset-0 grid place-items-center">
            <span className="flex items-center gap-2 rounded-full bg-brand px-5 py-3 font-black text-ink shadow-lg transition group-hover:scale-105"><Play size={22} className="fill-ink" /> {cta}</span>
          </span>
          <span className="absolute bottom-2 left-2 rounded bg-black/70 px-2 py-0.5 text-xs text-white">{video.label}: ao tocar, o player é carregado</span>
        </button>
      )}
    </div>
  )
}

export function LessonContent({ source, embeds = {}, className = '' }: { source: string; embeds?: Record<string, EmbedVideo>; className?: string }) {
  // Separa blocos de código (```) antes de quebrar em parágrafos
  const parts = source.replace(/\r\n/g, '\n').split(/^```[^\n]*\n([\s\S]*?)^```\s*$/m)
  const blocks: { code?: string; text?: string }[] = []
  parts.forEach((p, i) => {
    if (i % 2 === 1) blocks.push({ code: p.replace(/\n$/, '') })
    else p.split(/\n{2,}/).map((b) => b.trim()).filter(Boolean).forEach((t) => blocks.push({ text: t }))
  })
  return (
    <div className={`space-y-5 text-[1.05rem] leading-relaxed ${className}`}>
      {blocks.map((blk, i) => {
        const k = `b${i}`
        if (blk.code !== undefined) return <pre key={k} className="overflow-x-auto rounded-xl bg-ink p-4 font-mono text-sm text-paper dark:bg-black"><code>{blk.code}</code></pre>
        const b = blk.text!
        if (b.startsWith('### ')) return <h3 key={k} className="pt-2 text-xl font-bold">{inline(b.slice(4), k)}</h3>
        if (b.startsWith('## ')) return <h2 key={k} className="pt-3 text-2xl font-extrabold tracking-tight">{inline(b.slice(3), k)}</h2>
        if (/^-{3,}$/.test(b)) return <hr key={k} className="border-black/10 dark:border-white/15" />
        if (embeds[b]) return <figure key={k}><VideoFrame video={embeds[b]} title={`Vídeo ${i + 1} da aula`} /></figure>
        const img = b.match(/^!\[([^\]]*)\]\(([^)\s]+)\)$/)
        if (img) {
          return safeUrl(img[2]) ? (
            <figure key={k}>
              <img src={img[2]} alt={img[1]} loading="lazy" className="w-full rounded-xl" />
              {img[1] && <figcaption className="mt-1 text-sm text-neutral-500">{img[1]}</figcaption>}
            </figure>
          ) : null
        }
        if (b.split('\n').every((l) => l.startsWith('>'))) {
          const body = b.split('\n').map((l) => l.replace(/^>\s?/, '')).join('\n')
          const tip = body.match(/^\*\*(Dica|Atenção|Importante|Cuidado|Exercício|Resumo):?\*\*:?\s*/i)
          if (tip) {
            const danger = /atenção|cuidado|importante/i.test(tip[1])
            return (
              <aside key={k} className={`rounded-xl border-l-4 p-4 ${danger ? 'border-red-600 bg-red-50 dark:bg-red-950/40' : 'border-brand bg-brand/15'}`}>
                <p className="mb-1 text-sm font-black uppercase tracking-wide">{tip[1]}</p>
                <div>{lines(body.slice(tip[0].length), k)}</div>
              </aside>
            )
          }
          return <blockquote key={k} className="border-l-4 border-brand pl-4 text-lg italic">{lines(body, k)}</blockquote>
        }
        const ls = b.split('\n')
        if (ls.every((l) => /^[-*] /.test(l))) return <ul key={k} className="ml-6 list-disc space-y-1">{ls.map((l, j) => <li key={j}>{inline(l.slice(2), `${k}-${j}`)}</li>)}</ul>
        if (ls.every((l) => /^\d+\. /.test(l))) return <ol key={k} className="ml-6 list-decimal space-y-1">{ls.map((l, j) => <li key={j}>{inline(l.replace(/^\d+\. /, ''), `${k}-${j}`)}</li>)}</ol>
        return <p key={k}>{lines(b, k)}</p>
      })}
    </div>
  )
}

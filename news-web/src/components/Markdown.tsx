import type { ReactNode } from 'react'
import { parseVideo, videoInfo } from './videoEmbed'
import { VideoPlayer } from './VideoPlayer'

/**
 * Markdown restrito das matérias, renderizado como elementos React (nunca HTML bruto):
 * ## e ### títulos, parágrafos, > citação, listas (- e 1.), ![legenda](https://imagem),
 * **negrito**, *itálico* e [texto](https://link). Links e imagens só com https.
 * Um link do YouTube ou do Facebook sozinho num parágrafo vira o vídeo incorporado.
 * Mantenha este arquivo idêntico em frontend/ e news-web/.
 */
const safeUrl = (u: string) => /^https:\/\/[^\s"'<>]+$/i.test(u)

function inline(text: string, key = ''): ReactNode[] {
  const out: ReactNode[] = []
  const re = /(\*\*([^*]+)\*\*|\*([^*]+)\*|\[([^\]]+)\]\(([^)\s]+)\))/g
  let last = 0
  let m: RegExpExecArray | null
  let i = 0
  while ((m = re.exec(text))) {
    if (m.index > last) out.push(text.slice(last, m.index))
    const k = `${key}-${i++}`
    if (m[2]) out.push(<strong key={k}>{m[2]}</strong>)
    else if (m[3]) out.push(<em key={k}>{m[3]}</em>)
    else if (m[4]) out.push(safeUrl(m[5]) ? <a key={k} href={m[5]} target="_blank" rel="noopener noreferrer nofollow" className="underline decoration-2 underline-offset-2">{m[4]}</a> : m[4])
    last = re.lastIndex
  }
  if (last < text.length) out.push(text.slice(last))
  return out
}

function lines(text: string, key: string): ReactNode[] {
  return text.split('\n').flatMap((l, i, arr) => [...inline(l, `${key}-${i}`), ...(i < arr.length - 1 ? [<br key={`${key}-br${i}`} />] : [])])
}

export function Markdown({ source, className = '' }: { source: string; className?: string }) {
  const blocks = source.replace(/\r\n/g, '\n').split(/\n{2,}/).map((b) => b.trim()).filter(Boolean)
  return (
    <div className={`space-y-5 text-[1.075rem] leading-relaxed ${className}`}>
      {blocks.map((b, i) => {
        const k = `b${i}`
        if (b.startsWith('### ')) return <h3 key={k} className="pt-2 text-xl font-bold">{inline(b.slice(4), k)}</h3>
        if (b.startsWith('## ')) return <h2 key={k} className="pt-3 text-2xl font-extrabold tracking-tight">{inline(b.slice(3), k)}</h2>
        const vid = /^https?:\/\/\S+$/.test(b) ? parseVideo(b) : null
        if (vid) return <VideoPlayer key={k} video={videoInfo(vid)} title="Vídeo da matéria" />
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
          return <blockquote key={k} className="border-l-4 border-brand pl-4 text-lg italic">{lines(b.split('\n').map((l) => l.replace(/^>\s?/, '')).join('\n'), k)}</blockquote>
        }
        const ls = b.split('\n')
        if (ls.every((l) => /^[-*] /.test(l))) return <ul key={k} className="ml-6 list-disc space-y-1">{ls.map((l, j) => <li key={j}>{inline(l.slice(2), `${k}-${j}`)}</li>)}</ul>
        if (ls.every((l) => /^\d+\. /.test(l))) return <ol key={k} className="ml-6 list-decimal space-y-1">{ls.map((l, j) => <li key={j}>{inline(l.replace(/^\d+\. /, ''), `${k}-${j}`)}</li>)}</ol>
        return <p key={k}>{lines(b, k)}</p>
      })}
    </div>
  )
}

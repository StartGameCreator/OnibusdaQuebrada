// Monta o pacote do app da TV para Roku. Uso: npm run build   (sai em dist/tv-da-quebrada.zip)
// TV_API_URL=http://IP:8000/api/v1 npm run build   gera um pacote de teste apontando para outra API.
import { mkdirSync, readFileSync, readdirSync, statSync, writeFileSync } from 'node:fs'
import { dirname, join, relative, sep } from 'node:path'
import { fileURLToPath } from 'node:url'
import JSZip from 'jszip'

const ROOT = join(dirname(fileURLToPath(import.meta.url)), '..')
const API = 'https://api.daquebrada.app.br/api/v1'
const LIMIT = 4 * 1024 * 1024 // tamanho máximo aceito pela Roku
const KEEP = /\.(brs|xml|png|otf)$/

const walk = (dir) => readdirSync(dir).flatMap((n) => { const p = join(dir, n); return statSync(p).isDirectory() ? walk(p) : [p] })
const zip = new JSZip()
const files = [join(ROOT, 'manifest'), ...['source', 'components', 'images', 'fonts'].flatMap((d) => walk(join(ROOT, d))).filter((f) => KEEP.test(f))]
for (const f of files) {
  const name = relative(ROOT, f).split(sep).join('/')
  let data = readFileSync(f)
  if (name === 'components/lib/config.brs') {
    const text = data.toString()
    if (!text.includes(API)) throw new Error('Endereço da API não encontrado em config.brs')
    data = text.replace(API, process.env.TV_API_URL ?? API)
  }
  zip.file(name, data, { date: new Date('2026-01-01T00:00:00Z') })
}
const out = await zip.generateAsync({ type: 'nodebuffer', compression: 'DEFLATE', compressionOptions: { level: 9 } })
if (out.length > LIMIT) throw new Error(`Pacote com ${out.length} bytes passa do limite de 4 MB da Roku`)
const dest = process.env.TV_OUT ?? join(ROOT, 'dist', 'tv-da-quebrada.zip')
mkdirSync(dirname(dest), { recursive: true })
writeFileSync(dest, out)
const version = ['major', 'minor', 'build'].map((k) => readFileSync(join(ROOT, 'manifest'), 'utf8').match(new RegExp(`^${k}_version=(\\d+)`, 'm'))[1]).join('.')
console.log(`${relative(process.cwd(), dest)}: versão ${version}, ${files.length} arquivos, ${Math.round(out.length / 1024)} KB${process.env.TV_API_URL ? `, API de teste ${process.env.TV_API_URL}` : ''}`)

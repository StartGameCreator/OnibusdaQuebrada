import { defineConfig, type Plugin } from 'vite'
import react from '@vitejs/plugin-react'
import tailwindcss from '@tailwindcss/vite'
import { fileURLToPath, URL } from 'node:url'

/**
 * Gera conheca.html: o mesmo site, com título, descrição e endereço da apresentação no HTML, para a
 * prévia do link no WhatsApp e nas redes, que não executam JavaScript (ADR-106). O nginx serve em /conheca.
 */
function presentationHtml(): Plugin {
  const title = 'Conheça a Daquebrada: a quebrada inteira num lugar só'
  const description = 'Ônibus, notícia, trabalho, compra e venda, cultura e lazer no DF e Entorno. Veja como funciona e crie sua conta grátis.'
  const url = 'https://daquebrada.app.br/conheca'
  const swaps: [RegExp, string][] = [
    [/<title>[^<]*/, `<title>${title}`],
    [/(<meta name="description" content=")[^"]*/, `$1${description}`],
    [/(<link rel="canonical" href=")[^"]*/, `$1${url}`],
    [/(<meta property="og:title" content=")[^"]*/, `$1${title}`],
    [/(<meta property="og:description" content=")[^"]*/, `$1${description}`],
    [/(<meta property="og:url" content=")[^"]*/, `$1${url}`],
  ]
  return {
    name: 'presentation-html', apply: 'build', enforce: 'post',
    generateBundle(_, bundle) {
      const index = bundle['index.html']
      if (index?.type !== 'asset') return this.error('index.html não encontrado para gerar conheca.html')
      let html = String(index.source)
      for (const [from, to] of swaps) {
        if (!from.test(html)) this.error(`conheca.html: index.html mudou e não tem mais ${from}`)
        html = html.replace(from, to)
      }
      this.emitFile({ type: 'asset', fileName: 'conheca.html', source: html })
    },
  }
}

export default defineConfig({
  plugins: [react(), tailwindcss(), presentationHtml()],
  resolve: { alias: { '@': fileURLToPath(new URL('./src', import.meta.url)) } },
  server: { port: 5190 },
  build: { sourcemap: true },
})

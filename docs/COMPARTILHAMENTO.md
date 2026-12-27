# Compartilhamento (Open Graph e X/Twitter)

Os três sites usam **o mesmo bloco de tags, na mesma ordem**, e imagens de prévia no mesmo modelo.

| Site | Imagem padrão (1200×630) | Tags |
|---|---|---|
| onibus.daquebrada.app.br | `frontend/public/og-image.png` | fixas no `frontend/index.html` |
| radio.daquebrada.app.br | `radio-web/public/og-image.png` | fixas no `radio-web/index.html` + dinâmicas por página e por sala |
| noticias.daquebrada.app.br | `news-web/public/og-image.png` | fixas no `news-web/index.html` + dinâmicas por matéria, editoria e demais páginas |
| politica.daquebrada.app.br | `politica-web/public/og-image.png` | as mesmas do portal de notícias, com `?portal=politica` |
| botecos.daquebrada.app.br | `botecos-web/public/og-image.png` | fixas no `botecos-web/index.html` + dinâmicas por estabelecimento e por edição do concurso |
| mecanicos.daquebrada.app.br | `mecanicos-web/public/og-image.png` | fixas no `mecanicos-web/index.html` + dinâmicas por oficina, cidade e especialidade |
| deliveryfood.daquebrada.app.br | `delivery-web/public/og-image.png` | fixas no `delivery-web/index.html` + dinâmicas por loja, cidade e categoria |
| tv.daquebrada.app.br | `tv-web/public/og-image.png` | fixas no `tv-web/index.html` + dinâmicas por programa, episódio e canal |

As imagens são geradas por `python3 scripts/generate-og-images.py`: fundo escuro, marca à esquerda, nome em duas linhas, frase e faixa amarela com o endereço. Para mudar uma frase, edite a lista `SITES` e rode de novo.

## Bloco padrão (nesta ordem)

`title`, `description`, `canonical`, `og:locale` (pt_BR), `og:type`, `og:site_name`, `og:title`, `og:description`, `og:url`, `og:image`, `og:image:type`, `og:image:width`, `og:image:height`, `og:image:alt`, `twitter:card` (summary_large_image), `twitter:title`, `twitter:description`, `twitter:image`, `twitter:image:alt`.

## Matérias e editorias (dinâmico)

Os sites são montados no navegador e os robôs de prévia não executam JavaScript. Por isso o Nginx do portal reconhece os robôs (WhatsApp, Facebook, X, Telegram, LinkedIn, Slack, Discord, Google, Bing, Pinterest) e entrega a eles a página `GET /api/v1/news/og/{slug}` (ou `/og/editoria/{slug}`), com o mesmo bloco e mais:

- `og:type` = `article`; imagem = capa da matéria com tamanho e tipo reais (se o armazenamento for local) e legenda como texto alternativo; sem capa, a imagem padrão do portal;
- `article:published_time`, `article:modified_time`, `article:section` (editoria), um `article:tag` por tag e `author` (assinatura).

A capa da matéria vai para as redes como **JPEG 1200×630** (recorte central, abaixo de 300 KB, sem metadados), gerado na primeira prévia em `news/og/` no disco `public` (`App\Support\Og\OgCoverImage`). Motivo: a redação aceita capa em WebP e PNG grandes, e o WhatsApp e outros robôs não mostram WebP nem imagem pesada. O nome do arquivo vem do caminho da capa: trocou a capa, a prévia antiga é apagada e a URL muda, então as redes buscam a nova. Se o servidor não conseguir gerar (sem GD com JPEG/WebP), vai a capa original.

As demais páginas do portal também têm prévia própria, por `GET /api/v1/news/og/pagina/{página}`: `videos`, `ultimas`, `estados`, `nacional`, `busca`, `expediente`, `envie-sua-pauta`, `privacidade` e `estado/{UF}` ou `estado/{UF}/{id do município}` (nome do estado ou "Município - UF" só da lista do IBGE; fora dela, a prévia padrão). O Política da Quebrada usa as mesmas rotas com `?portal=politica`.

## Rádio (dinâmico)

O Nginx da rádio (`infrastructure/azuracast/nginx-radio.conf`, mapa próprio `$radio_preview_bot` com a mesma lista de robôs) entrega aos robôs `GET /api/v1/radio-web/og/{página}`:

- início: título padrão e a descrição da estação cadastrada no painel;
- `programacao` (com até 4 nomes de programas da grade), `pedidos`, `salas`, `regras` e `privacidade`;
- `salas/{slug}` → `/og/sala/{slug}`: nome e descrição da sala ativa. Nunca leva mensagens, apelidos ou quem está na sala.

A prévia nunca mostra "tocando agora": as redes guardam a prévia em cache e a música já teria mudado. Imagem: a padrão da rádio (1200×630).

O código das páginas mínimas é um só (`App\Support\Og\OgHtml`), usado pelo portal e pela rádio, para o bloco sair igual e na mesma ordem.

## Como testar depois do DNS

1. Depurador de compartilhamento do Facebook: cole o link e clique em "Buscar novamente" (também atualiza a prévia do WhatsApp com o tempo).
2. Mande o link para você mesmo no WhatsApp e no Telegram.
3. `curl -A "WhatsApp/2.23" https://noticias.daquebrada.app.br/materia/<slug>` deve devolver as tags. O mesmo vale para `https://noticias.daquebrada.app.br/videos`, `https://radio.daquebrada.app.br/programacao` e `https://radio.daquebrada.app.br/salas/<slug>`.

Prévias ficam em cache nas redes: depois de trocar a capa ou o título, use "Buscar novamente" no depurador.

# Compartilhamento (Open Graph e X/Twitter)

Os três sites usam **o mesmo bloco de tags, na mesma ordem**, e imagens de prévia no mesmo modelo.

| Site | Imagem padrão (1200×630) | Tags |
|---|---|---|
| onibus.daquebrada.app.br | `frontend/public/og-image.png` | fixas no `frontend/index.html` |
| radio.daquebrada.app.br | `radio-web/public/og-image.png` | fixas no `radio-web/index.html` |
| noticias.daquebrada.app.br | `news-web/public/og-image.png` | fixas no `news-web/index.html` + dinâmicas por matéria e editoria |

As imagens são geradas por `python3 scripts/generate-og-images.py`: fundo escuro, marca à esquerda, nome em duas linhas, frase e faixa amarela com o endereço. Para mudar uma frase, edite a lista `SITES` e rode de novo.

## Bloco padrão (nesta ordem)

`title`, `description`, `canonical`, `og:locale` (pt_BR), `og:type`, `og:site_name`, `og:title`, `og:description`, `og:url`, `og:image`, `og:image:type`, `og:image:width`, `og:image:height`, `og:image:alt`, `twitter:card` (summary_large_image), `twitter:title`, `twitter:description`, `twitter:image`, `twitter:image:alt`.

## Matérias e editorias (dinâmico)

Os sites são montados no navegador e os robôs de prévia não executam JavaScript. Por isso o Nginx do portal reconhece os robôs (WhatsApp, Facebook, X, Telegram, LinkedIn, Slack, Discord, Google, Bing, Pinterest) e entrega a eles a página `GET /api/v1/news/og/{slug}` (ou `/og/editoria/{slug}`), com o mesmo bloco e mais:

- `og:type` = `article`; imagem = capa da matéria com tamanho e tipo reais (se o armazenamento for local) e legenda como texto alternativo; sem capa, a imagem padrão do portal;
- `article:published_time`, `article:modified_time`, `article:section` (editoria), um `article:tag` por tag e `author` (assinatura).

## Como testar depois do DNS

1. Depurador de compartilhamento do Facebook: cole o link e clique em "Buscar novamente" (também atualiza a prévia do WhatsApp com o tempo).
2. Mande o link para você mesmo no WhatsApp e no Telegram.
3. `curl -A "WhatsApp/2.23" https://noticias.daquebrada.app.br/materia/<slug>` deve devolver as tags.

Prévias ficam em cache nas redes: depois de trocar a capa ou o título, use "Buscar novamente" no depurador.

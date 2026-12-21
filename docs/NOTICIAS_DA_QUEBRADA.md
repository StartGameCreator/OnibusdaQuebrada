# Notícias da Quebrada (noticias.daquebrada.app.br)

Portal de jornalismo local do DF e Entorno. Usa a **mesma API e o mesmo login** do Ônibus e da Rádio da Quebrada e o mesmo design, em tema claro para leitura longa.

| Parte | Onde |
|---|---|
| Site público | `news-web/` (React + Vite + Tailwind, porta 5175 em desenvolvimento) |
| Redação | Painel administrativo → **Notícias: redação** |
| Backend | `app/Domains/News`, `Http/Controllers/Api/V1/News`, `Admin/NewsAdminController` |

## Site

- **Capa:** faixa "Urgente" (plantão), **carrossel de destaques** logo abaixo do menu, **faixa de vídeos** (assiste ali mesmo; tocar em outro vídeo da lista troca o player), últimas, um bloco por editoria, mais lidas (últimos 2 dias), "Trânsito agora" (ocorrências do Ônibus da Quebrada) e "No ar" da Rádio da Quebrada.
- **Matéria:** editoria, região, assinatura, data de publicação e de atualização, tempo de leitura, capa com legenda e crédito, fonte, tags, **errata pública com data**, "Leia também" e compartilhamento (WhatsApp, copiar link e compartilhar do celular).
- **Editorias, busca, tags e página de vídeos** (`/videos`) com paginação.

## Layout do portal (motor de capa inspirado nos grandes portais)

Identidade própria (amarelo #FFD500, preto e branco da Daquebrada); só a organização da capa segue o modelo dos grandes portais de notícias. Nenhum elemento visual, marca ou texto de terceiros é usado.

- **Cabeçalho**: faixa amarela com botão MENU à esquerda, logo ao centro, "Sua quebrada" e busca à direita; abaixo, abas de editorias roláveis (Capa, Últimas, Vídeos e editorias ativas).
- **Menu lateral** (abre da esquerda para a direita): busca, Capa, Últimas, Vídeos, Envie sua pauta, editorias com a cor de cada uma, "Sua quebrada" (escolha da cidade) e o ecossistema Daquebrada (Ônibus da Quebrada, Rádio da Quebrada, Lojas da Quebrada, Anuncie). Endereços em `news-web/src/ecosystem.ts`.
- **Capa**: Urgente → bloco de destaques (carrossel + 2 manchetes laterais com **chamadas relacionadas**, ou a linha do tempo "Agora" quando há poucos destaques) → Sua quebrada → banner → **feed** de posts (chapéu, título, resumo, foto à direita, "Há X h — Em cidade") com botão **Veja mais** e blocos intercalados: vídeos depois do 4º post e uma editoria a cada 5 posts a partir do 9º (as editorias ainda não alcançadas aparecem logo abaixo do feed) → coluna com Mais lidas, Rádio, Trânsito e pauta.
- **Chamadas relacionadas**: `GET /news/home` → `featured[].related` (até 2 matérias da mesma editoria dos últimos 10 dias, sem repetir destaques).
- **Sua quebrada**: cidade guardada só no navegador (`ndq-region`); página `/regiao/:id` usa `GET /news/articles?municipality_id=`.
- **Novas rotas**: `/ultimas`, `/regiao/:id`. Editoria, vídeos e busca também viraram feed com "Veja mais".
- **Matéria**: título grande, linha fina, assinatura e "Atualizado há", barra de progresso de leitura, texto em coluna de leitura, "Veja também" e feed de últimas no fim.
- **Publicidade**: espaços `news_banner` (banner) e `news_feed` (card patrocinado a cada 6 posts), só anúncios próprios, sempre identificados; o portal não carrega AdSense. Em bancos existentes rode `php artisan db:seed --class=AdvertisingSeeder` e inclua os espaços nos planos.

## Vídeos (YouTube e Facebook)

- Na redação, escolha o formato **Vídeo** e cole o **link** ou o **código `<iframe>`** do YouTube ou do Facebook. Aceita: `youtube.com/watch`, `youtu.be`, `/shorts/`, `/live/`, `/embed/`; Facebook `/{página}/videos/{id}`, `/watch/?v=`, `/reel/` e `/share/v/`. A prévia aparece na hora.
- Para colocar vídeos **no meio do texto**, use o botão de vídeo da barra: o link fica sozinho num parágrafo e o site mostra o player ali.
- O sistema **nunca guarda nem publica o HTML colado**: extrai só o ID (YouTube) ou o endereço do vídeo (Facebook) e monta o player a partir de domínios fixos (`youtube-nocookie.com` e o plugin oficial do Facebook). Domínios fora da lista são recusados.
- O player só carrega o YouTube/Facebook quando o leitor toca no play (página mais leve e sem cookies de terceiros antes disso).
- Vídeo do YouTube sem capa usa a miniatura do próprio vídeo (na capa, no carrossel e na prévia das redes). O Facebook não fornece miniatura: envie uma capa. Vídeos do Facebook precisam ser **públicos** para tocar fora do Facebook.
- Marque **"Transmissão ao vivo"** para o selo "Ao vivo" (lives do YouTube usam o mesmo link).

## Carrossel de destaques

- Mostra as matérias marcadas como **Destaque** (texto ou vídeo), na ordem da **posição no carrossel** definida pelo editor e depois pela data; se houver menos de 3, completa com as mais recentes que têm imagem. Até 8 slides.
- Troca sozinho a cada 6,5 s e pausa ao passar o mouse, focar com o teclado ou trocar de aba; tem botão de pausa, setas, indicadores, teclado (← →) e deslizar com o dedo. Quem pede "menos movimento" no aparelho não tem troca automática.
- Formato 4:5 no celular, 16:9 no tablet e 21:9 no computador.
- **Envie sua pauta:** exige login; só a redação vê. O e-mail do leitor só aparece para os jornalistas se ele autorizar contato.
- **Expediente e política editorial** e **Privacidade** (textos para revisão jurídica).
- **RSS** em `https://api.daquebrada.app.br/api/v1/news/feed.xml` (também em `/rss` no portal).
- **Prévia no WhatsApp e redes sociais:** o Nginx encaminha robôs de prévia de `/materia/{slug}`, `/editoria/{slug}` e das demais páginas (vídeos, últimas, estados/cidades, nacional, busca, expediente, pauta, privacidade) para uma página da API com as tags Open Graph e X/Twitter. Leitores recebem o site normal. A capa vai como JPEG 1200×630 (WebP não aparece no WhatsApp); matéria sem capa usa a imagem padrão do portal. Veja `docs/COMPARTILHAMENTO.md`.

## Redação (fluxo editorial)

| Papel | Pode |
|---|---|
| **Repórter** (`news_reporter`) | Escrever rascunhos, enviar capa e imagens, mandar para revisão, ver as próprias matérias e as publicadas, ver pautas |
| **Editor** (`news_editor`) | Tudo do repórter + editar qualquer matéria, publicar agora ou agendar, devolver com observação, arquivar, marcar destaque, plantão e patrocinado, registrar errata, gerenciar editorias |

Rascunho → Em revisão → Publicada (ou Agendada) → Arquivada. Matéria publicada só é alterada por editor, e o endereço (`/materia/...`) não muda depois da primeira publicação, para não quebrar links compartilhados. Publicada não pode ser excluída, só arquivada. O plantão sai sozinho após 12 horas. Tudo fica no registro de auditoria.

O texto usa Markdown simples (barra de formatação com prévia): intertítulos, negrito, itálico, citação, listas, links e imagens. Não aceita HTML: o site monta o texto sem executar nada que venha da matéria.

Editorias iniciais (editáveis): Quebrada, Mobilidade, Cidade e serviços, Segurança, Trabalho e renda, Cultura, Esporte, Opinião. **Nenhuma matéria vem pronta.**

## Endpoints

Públicos: `GET /news/home`, `/news/categories`, `/news/articles`, `/news/articles/{slug}`, `POST /news/articles/{slug}/view`, `GET /news/feed.xml`, `/news/og/{slug}`, `/news/og/editoria/{slug}`, `/news/og/pagina/{página}/{uf?}/{id?}`.
Com login: `POST /news/tips`.
Redação: `/admin/news/articles` (+ `submit`, `publish`, `unpublish`, `cover`), `/admin/news/images`, `/admin/news/categories`, `/admin/news/tips`.

## Instalação

```bash
cd news-web && npm install && npm run build   # VITE_API_URL=https://api.daquebrada.app.br/api/v1
```
O Nginx (`infrastructure/nginx/production.conf`) serve `news-web/dist` em `noticias.daquebrada.app.br`.

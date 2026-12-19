# Eventos da Quebrada

**eventos.daquebrada.app.br** (`eventos-web/`, porta de desenvolvimento 5182). Portal de notícias só de eventos: coberturas das festas com fotos e vídeos, e a agenda dos próximos eventos. Visual noturno, na identidade amarelo e preto da Daquebrada.

## Quem publica

| Quem | O que faz | Vai ao ar |
|---|---|---|
| Superadministrador e Editor do portal | Coberturas e eventos pelo painel do site (`/painel`) | Na hora |
| Repórter do portal | Coberturas e eventos | Depois da revisão |
| Fotógrafo/filmmaker parceiro | Coberturas, com crédito e perfil (`/parceiro/nome`) | Depois da revisão |
| Produtor/casa de eventos parceiro | Agenda (e coberturas) | Depois da revisão |

Parceiro pede cadastro em `/painel`; a equipe aprova em **Painel → Eventos (coberturas e agenda)**.

## Cobertura

Título, linha fina, data, local, cidade (IBGE), reportagem (títulos, listas, dicas, imagens, links), vídeo (YouTube, Instagram, TikTok, Facebook, Vimeo, Dailymotion, Google Drive) e galeria.

**Fotos em WebP:** selecione centenas de uma vez; o site reduz no aparelho (até 2560 px) e envia 3 por vez. O servidor gera 480/960/1600/2400 px em WebP (qualidade 84), apaga EXIF/GPS, corrige a rotação, cria a miniatura borrada e apaga o original. O painel mostra quanto foi economizado. Até 800 fotos por cobertura; capa, legenda, ordem e exclusão no painel.

## Público

- Galeria em mosaico, foto em tela cheia (deslizar, setas do teclado), link direto para a foto (`?foto=ID`).
- **Curtir** cobertura e foto; **comentar** (sem links, filtro de palavras, 3 por minuto, oculta com 5 denúncias).
- **Me achei!**: a pessoa se marca e vê tudo em `/minhas-fotos` (só ela vê).
- **Baixar**: JPEG 2400 px com marca d'água `eventos.daquebrada.app.br` (gerado uma vez e guardado; limite por hora).
- **Remover foto** (`/remocao`): sem login, nome + contato + motivo; a foto sai do ar na hora; a equipe apaga de vez ou devolve.

## Agenda

Flyer (WebP), data e hora, local, endereço, cidade, estilos, classificação, preço, link de ingresso (só Sympla, Ingresse, Eventim, Shotgun, Blueticket, Bilheteria Digital, Ticket360 e outras da lista), **Como chegar** (Google Maps), **Pôr na agenda** (Google Agenda), cancelamento e a cobertura do evento quando sair.

## Para pôr no ar

1. `php artisan migrate` (000043) e o worker da fila `media` rodando (Horizon).
2. DNS de `eventos.daquebrada.app.br`, nome no certificado (linha do `certbot` no topo do nginx) e recarregar o nginx.
3. `EVENTOS_FRONTEND_URL=https://eventos.daquebrada.app.br` no `.env` da API; `eventos-web/.env` a partir do `.env.example`; `npm install` e build (o `deploy-producao.sh` já inclui).
4. PHP com GD + WebP + FreeType (já usados pelos outros portais) e `upload_max_filesize`/`post_max_size` ≥ 25M.

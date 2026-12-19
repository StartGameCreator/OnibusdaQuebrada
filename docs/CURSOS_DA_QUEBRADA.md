# Cursos da Quebrada

Site próprio: **cursos.daquebrada.app.br** (`cursos-web/`, porta de desenvolvimento 5181). Endereços antigos `profissionais.daquebrada.app.br/cursos…` redirecionam para cá. Os vídeos continuam hospedados no YouTube ou no Facebook; o site organiza em cursos e aulas e incorpora o player.

## Como cadastrar (painel → Cursos)

1. **Novo curso:** título, subtítulo, área (as mesmas do Profissionais), nível, professor/canal, descrição, destaque e ordem na vitrine.
2. **Nova aula:** cole o link do vídeo **ou** o código `<iframe>` de incorporar. Aceitos:
   - YouTube: `watch?v=`, `youtu.be/`, Shorts, live, `embed/` e **playlist inteira** (`playlist?list=` ou iframe `videoseries`).
   - Facebook: `facebook.com/pagina/videos/123…`, `watch/?v=`, `reel/…`, `share/v/…` e o iframe `plugins/video.php`. O link curto `fb.watch` não serve (abra o vídeo e copie o endereço completo). O vídeo precisa estar **público** e com incorporação permitida.
   - Ao sair do campo, o painel confere o link e mostra a prévia.
3. Título da aula, módulo (agrupa as aulas: "Módulo 1…"), minutos e descrição/material. Ordem com as setas.
4. **Publicar** (precisa de pelo menos uma aula). Rascunho e arquivado não aparecem no site.

## No site

- Vitrine com busca, filtro por área e nível, destaques primeiro, "Continuar assistindo" para quem está logado.
- Página do curso: player (o iframe só carrega ao tocar em "Assistir aula"), lista de aulas por módulo, "Marcar como assistida", "Próxima aula" (marca a atual), barra de progresso, compartilhar, cursos relacionados.
- Capa: miniatura do primeiro vídeo do YouTube; cursos só com Facebook ganham capa desenhada com o título (o Facebook não dá miniatura pública).

## Limites e cuidados

- Até 300 aulas por curso. Quem pode editar: Superadministrador e Editor do portal (auditado: criação, publicação, arquivamento, exclusão).
- Nada de certificado automático: não dá para comprovar que alguém assistiu a um vídeo incorporado. O aluno pode cadastrar o curso no próprio currículo (Profissionais → Currículo).
- nginx de `cursos.`: `frame-src https://www.youtube-nocookie.com https://www.facebook.com` e prévia de link para WhatsApp/Facebook em `/curso/{slug}` (API `GET /cursos/og/{slug}`).

## Páginas do site

- `/` vitrine (busca, áreas, nível, "Continuar assistindo")
- `/curso/{slug}` curso com aulas (`?aula=ID` abre uma aula específica)
- `/meus-cursos` em andamento e concluídos (logado)
- `/sobre`, `/privacidade`, `/entrar`

## Para pôr no ar

1. DNS de `cursos.daquebrada.app.br` apontando para a VPS e o nome no certificado (linha do `certbot` no topo do `infrastructure/nginx/production.conf`).
2. `CURSOS_FRONTEND_URL=https://cursos.daquebrada.app.br` no `.env` da API (CORS e volta do login Google).
3. `cursos-web/.env` a partir do `.env.example` (`VITE_API_URL`, chaves do Reverb) e `scripts/deploy-producao.sh` (já inclui `cursos-web`).
4. Recarregar o nginx.

## Conteúdo escrito + vídeos de várias plataformas (ADR-055)

Cada aula tem:

- **Conteúdo da aula, escrito no painel** (fica no projeto): títulos, listas, passo a passo, caixas de **Dica**, **Atenção**, **Exercício**, imagens, links e blocos de código. O editor tem botões de atalho e aba **Prévia**.
- **Vídeo principal (opcional)**: link ou código de incorporar de YouTube (vídeo, Shorts, live, playlist), Facebook, Instagram (post, reel), TikTok, Vimeo (também não listado), Dailymotion ou Google Drive (arquivo compartilhado "qualquer pessoa com o link"). Sem vídeo, a aula é de leitura.
- **Vídeos no meio do texto**: cole o link do vídeo sozinho numa linha, com linha em branco antes e depois. Vira player no site.
- Vídeos de celular (Shorts, Reels, TikTok) aparecem em pé.
- Links curtos (fb.watch, vm.tiktok.com) não funcionam: abra o vídeo e copie o endereço completo.

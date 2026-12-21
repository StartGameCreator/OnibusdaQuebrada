# Rádio da Quebrada (radio.daquebrada.app.br)

Rádio web com foco no público jovem, usando o **mesmo backend** do Ônibus da Quebrada e o **mesmo design** (tokens, superfícies e botões), em tema escuro com acento rosa.

| Parte | Onde |
|---|---|
| Motor de rádio (playlists, AutoDJ, locutores ao vivo, streaming) | AzuraCast em containers — `infrastructure/azuracast/` |
| Integração e administração | `backend/app/Integrations/AzuraCast`, `Domains/Radio`, painel **Rádio: AzuraCast e salas** |
| Salas de bate-papo | `backend/app/Domains/RadioChat`, canais Reverb públicos `radio.chat.{sala}` |
| Site público | `radio-web/` (React + Vite + Tailwind, porta 5174 em desenvolvimento) |

## Site (radio-web)

- **Início:** player, música e capa no ar, "ao vivo com…", ouvintes, próxima música, tocadas há pouco, salas mais agitadas.
- **Player fixo** em todas as páginas, com reconexão automática e controles na tela de bloqueio (Media Session). Sem autoplay.
- **Programação:** agenda do AzuraCast (playlists e locutores) + grade editorial cadastrada no painel.
- **Pedidos:** busca na biblioteca liberada para pedidos; exige login; 4 pedidos por hora por pessoa.
- **Salas:** leitura livre; para escrever, login Google + apelido + aceite das regras + declaração de idade mínima.
- **Moderação** (`/moderacao` e ações direto na sala) para os perfis *Moderador* e *Administrador da rádio*.
- Login Google pelo mesmo backend (`/auth/google/redirect?app=radio` volta para o site da rádio).
- **Prévia de links (Open Graph):** robôs do WhatsApp, Facebook, X e outros recebem do Nginx uma página da API com título, descrição e imagem de cada página (início, programação, pedidos, salas, regras, privacidade) e de cada sala. Sem "tocando agora" e sem mensagens. Veja `docs/COMPARTILHAMENTO.md`.

## Layout do site e ecossistema Daquebrada

- **Menu lateral** (botão ☰, abre da esquerda para a direita): ouvir ao vivo, Início, Salas de bate-papo, Pedidos, Programação, Reportagens, Promoções, Lojistas, Perfil, Moderação (só moderadores) e os sites do ecossistema: Ônibus da Quebrada, Notícias da Quebrada, Lojas da Quebrada (lojasdaquebrada.com.br) e Anuncie. Acessível: foco preso no menu, Esc fecha, respeita "reduzir movimento". Os endereços ficam em `radio-web/src/ecosystem.ts`.
- **Início** (responsivo, 2 colunas no desktop): player "No ar" + atalhos → banner patrocinado → **Reportagens** (`/news/articles`, links para noticias.daquebrada.app.br) → **Promoções** (`/marketplace`: cupons de anunciantes locais + ofertas do Lojas da Quebrada) → Salas agitadas → **Lojistas da quebrada** (`/ads/list?placement=radio_site_stores` + lojas do Lojas da Quebrada + "Sua loja aqui") → Tocou há pouco + atalhos do ecossistema. Seções sem conteúdo não aparecem. Âncoras: `/#reportagens`, `/#promocoes`, `/#lojistas`.
- **Novos espaços publicitários**: `radio_site_banner` (banner) e `radio_site_stores` (card/oferta/banner). Só anúncios próprios, sempre marcados "Patrocinado"; o site da rádio não carrega AdSense. Em bancos já existentes rode `php artisan db:seed --class=AdvertisingSeeder` e inclua os espaços nos planos comerciais.
- Rodapé com links da rádio, do ecossistema e "Anuncie aqui"; oculto dentro de uma sala de bate-papo.

## Audiência: onde estão os ouvintes

Painel: **Administração → Rádio: audiência** (`/admin/radio/audiencia`; rádio, comercial e superadmin).

- **Onde ouvem**: cada player do ecossistema se identifica — app do Ônibus da Quebrada (web, PWA ou app Android/iOS), site da rádio e portal de notícias (que ganhou player "ouvir enquanto lê"). Mostra também quantos tinham conta logada (só a contagem; quem é não é guardado).
- **Como chegaram**: `utm_source` do link ou o site anterior, reduzido a uma lista (Ônibus, portal, Lojas, Google, WhatsApp, Instagram, Facebook, YouTube, TikTok, X, outros). Use `?utm_source=whatsapp&utm_campaign=nome` nos links divulgados.
- **Ouvindo agora** (atualiza a cada 15 s), audições, horas, tempo médio, pico simultâneo, linha do tempo por hora/dia, aparelho, programa no ar e exportação CSV.
- **Regiões**: só de quem tocou "Pode usar" no aviso da rádio e liberou a localização no navegador. A posição é arredondada no aparelho (~1 km); o servidor guarda só a célula (geohash 6) e o município / região administrativa mais próximos. Áreas com menos de 3 audições não aparecem. A pessoa muda a escolha na página de Privacidade de qualquer um dos três sites.
- **Retenção**: audições detalhadas por 30 dias (`RADIO_AUDIENCE_RAW_RETENTION_DAYS`); agregados ficam. Agendador: `radio-audience:rollup-hours` (hora em hora), `radio-audience:daily` (04:10) e `radio-audience:close-idle` (10 min).
- **Limites honestos**: conta só quem deu play nos nossos players. Quem ouve o stream direto (VLC, apps de rádio, caixas inteligentes) aparece apenas no total de ouvintes do AzuraCast. Regiões administrativas do DF só aparecem depois que o centro (lat/lng) de cada RA for cadastrado; o seed só tem o centro de Brasília e nenhuma coordenada oficial foi inventada.

## Segurança das salas (público jovem)

- Só salas públicas: **não existe mensagem privada**.
- Aparece só o **apelido**; nome, e-mail e foto do Google nunca são enviados ao chat.
- Bloqueio automático de **links, e-mails, telefones/documentos** e convites para outros apps (WhatsApp, Telegram, Instagram, Discord…), além da lista de palavras definida em `RADIO_CHAT_BLOCKED_WORDS`.
- Modo lento por sala, limite de 20 mensagens/min por pessoa e bloqueio de mensagem repetida.
- Denúncia com 8 motivos; 3 denúncias ocultam a mensagem; **"criança/adolescente em risco" oculta na hora** e vai para o topo da fila.
- Moderação: ocultar/restaurar, silenciar (10 min a 7 dias), banir; tudo no registro de auditoria.
- Idade mínima configurável (`RADIO_CHAT_MIN_AGE`, padrão 16). Guardamos só a confirmação, não a data de nascimento.
- Mensagens apagadas após 90 dias.

## Painel administrativo

**Rádio web** (já existia): nome, logo, descrição e grade editorial.

**Rádio: AzuraCast e salas**:

| Aba | O que faz |
|---|---|
| AzuraCast e saúde | Endereço, estação e chave (criptografada); teste de conexão; situação no ar/fora do ar; tocando agora, ouvintes e fila; pular música, iniciar, parar, derrubar locutor, reiniciar estação; histórico de quedas e reinícios |
| Playlists e agenda | Criar/editar playlists (rotação, 1 a cada X músicas/minutos, 1 por hora), ordem, peso, vinheta, liberar para pedidos e **janelas de horário por dia da semana** |
| Locutores ao vivo | Contas de DJ (usuário/senha para BUTT, Mixxx, OBS), horários e "só no horário" |
| Músicas | Navegar pastas, buscar e enviar arquivos (até 50 MB) |
| Salas de bate-papo | Criar, editar, fechar (só moderadores) e desativar salas; modo lento |

## Endpoints

Públicos: `GET /radio-web/now`, `/radio-web/schedule`, `/radio-web/requests`, `/radio-web/chat/rooms`, `/radio-web/chat/rooms/{sala}/messages`, `/radio-web/og/{página?}` e `/radio-web/og/sala/{sala}` (prévia para robôs, HTML).
Com login: `POST /radio-web/requests/{id}`, `GET|PUT /radio-web/chat/me`, `POST /radio-web/chat/rooms/{sala}/messages`, `POST /radio-web/chat/messages/{id}/report`, moderação em `/radio-web/chat/moderation/*`.
Administração: `/admin/radio/azuracast/*` e `/admin/radio/chat-rooms`. Detalhes em `docs/openapi.yaml`.

## Variáveis

Backend: `RADIO_FRONTEND_URL`, `RADIO_RECOVER_AFTER_MINUTES`, `RADIO_RECOVER_COOLDOWN_MINUTES`, `RADIO_UPLOAD_MAX_MB`, `RADIO_CHAT_MIN_AGE`, `RADIO_CHAT_AUTO_HIDE_REPORTS`, `RADIO_CHAT_BLOCKED_WORDS`.
Site: `VITE_API_URL`, `VITE_REVERB_*` (sem Reverb, as salas atualizam a cada 5 s).

## Instalação do site

```bash
cd radio-web && npm install && npm run build   # gera radio-web/dist, servido pelo Nginx (infrastructure/azuracast/nginx-radio.conf)
```

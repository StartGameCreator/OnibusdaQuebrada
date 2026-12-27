# Daquebrada — site central (daquebrada.app.br, ADR-087)

O endereço principal do ecossistema mostra todos os serviços da Daquebrada num lugar só e cuida do **login central**.

- **Código:** pasta `hub-web/` (React, Vite e Tailwind, como os outros sites). Porta de desenvolvimento: 5190.
- **Identidade:** a mesma dos outros sites. Amarelo `#FFD500`, preto `#171717`, superfícies no estilo Fluent e a fonte do sistema. A logo, por enquanto, é a da Lojas da Quebrada (`hub-web/public/logo-lojas-da-quebrada.webp`), e o superadmin troca em **Admin → Logo do site** sem publicar de novo.

## Páginas

O visual é institucional: fundo creme, bastante espaço, letras grandes e o amarelo só como destaque. Cada página mostra pouca coisa e leva à próxima.

| Endereço | O que mostra |
|---|---|
| `/` | Apresentação da empresa com a ilustração das 6 áreas em volta da marca, um resumo de **Quem somos** (link para Sobre), as **6 áreas** (cada uma leva à sua página) e o convite para a conta única. |
| `/conheca` | Apresentação do ecossistema (ADR-106): vídeo de abertura, um dia na quebrada, as 6 áreas em abas com vídeo, por onde começar, como criar a conta, histórias de quem usa, compromissos e perguntas. |
| `/sobre` | Missão, como a Daquebrada chegou aqui (começou pelo ônibus e cresceu ouvindo a comunidade) e os valores: feito para a quebrada, informação de verdade, dados da pessoa protegidos, economia local primeiro. Os textos não trazem números nem datas, porque nada disso foi informado. |
| `/servicos` | As 6 áreas em cartões, cada uma com um título, um texto e os serviços que tem, mais o Lojas da Quebrada (marketplace oficial). |
| `/servicos/:area` | Os serviços da área: o que é cada um, o que dá para fazer e o botão **Acessar**, que vira **Entrar conectado** para quem fez login. Na área Informação aparecem também as últimas matérias e o que está tocando na rádio. No fim, links para as outras áreas. |
| `/conta-unica` | Como funciona o login central, em 4 passos, e a parte de segurança. |
| `/conta` | Minha conta: abrir cada serviço já conectado, ver os aparelhos e sites conectados e sair de tudo. |

O cadastro de serviços fica em `hub-web/src/services/catalog.ts`, com os mesmos endereços do `ecosystem.ts` dos outros sites. O rodapé mostra todos os sites com ícone, a partir do mesmo cadastro. Serviço novo no ecossistema: acrescente aqui e na lista fechada do backend (`GoogleAuthController::FRONTS`).

## Vídeos da apresentação (ADR-106)

Em **Admin → Sistema e ajustes → Vídeos da apresentação** (`/admin/apresentacao`, só superadministrador) há 11 espaços: abertura, as 6 áreas, a conta e 3 histórias. Cole o link do YouTube e salve; a página muda na hora. Vídeo "não listado" funciona; "privado" ou com a incorporação desligada, não. O espaço sem vídeo não aparece para o público, e a parte de histórias só existe quando há pelo menos uma.

Regras do texto e dos vídeos: nada de número de usuários sem fonte, promessa de ganho ou depoimento encenado. História só com pessoa real e autorização dela.

O build gera também `dist/conheca.html`, com título e descrição próprios para a prévia do link; o Nginx serve esse arquivo em `/conheca`.

## Login central — como funciona

1. **Entrar no site central.** A pessoa entra com o Google no site central. O pedido vai para `GET /api/v1/auth/google/redirect?app=hub`, o Google devolve para `daquebrada.app.br/auth/retorno` e o código é trocado por um token deste site.
2. **Abrir um serviço já conectado.** Ao tocar em **Entrar conectado**, o site central chama `POST /api/v1/auth/handoff {app}`. O backend:
   - confere o `app` numa **lista fechada** de sites (não aceita URL vinda do navegador; ficam de fora `hub` e o app nativo);
   - gera o mesmo **código de uso único e curta duração** do login Google (`exchange_code_ttl`);
   - registra `identity.handoff` na auditoria;
   - devolve o endereço `https://<site>/auth/retorno?code=…`.
3. **O site de destino troca o código.** Todos os sites já têm a página `/auth/retorno`. Ela troca o código por um token do próprio site, sem nenhuma mudança neles.
4. **Sair de tudo.** `POST /api/v1/auth/logout-all` apaga todos os tokens da pessoa, ou seja, todos os sites e aparelhos, e registra `identity.logout_all`. Cada aparelho também pode ser encerrado em **Minha conta**.

Cada site continua com o próprio token, e o login direto em cada site continua funcionando como antes.

**O que não foi feito:** os sites não leem o login do site central sozinhos, sem clique. O login é guardado separadamente em cada endereço, e fazer isso sem clique exigiria mudar todos os sites. O caminho é o site central: entrar uma vez e abrir os serviços por ele.

## Entrar com Daquebrada em outros sistemas (ADR-090)

Vale para a Lojas da Quebrada (`lojas`), a Loja na Rua (`lojanarua`) e o Academias da Quebrada (`academias`, repositório próprio, ADR-108). Cada sistema só funciona depois de ter o segredo e o endereço de retorno no `.env`.

O Academias usa `CONNECT_ACADEMIAS_REDIRECT_URI=https://academias.daquebrada.app.br/api/v1/auth/callback`.

1. O sistema cria `state` e `code_verifier` aleatórios, guarda os dois na sessão da pessoa e abre:
   `https://daquebrada.app.br/auth/conectar?client=lojas&state=…&code_challenge=…&code_challenge_method=S256`
2. A pessoa entra com o Google, se preciso, e na primeira vez confirma o envio do nome e do e-mail.
3. Ela volta ao endereço configurado com `?code=…&state=…`. O sistema precisa conferir se o `state` é o mesmo que guardou.
4. O servidor do sistema chama `POST /api/v1/auth/connect/lojas/token` com `client_secret`, `code` e `code_verifier`. O código vale 60 segundos e uma única vez.
5. A resposta é `{ sub, name, email, email_verified }`. O sistema procura a conta por `sub`. Se não achar e já existir conta com o mesmo e-mail, pede a senha antiga antes de ligar.

Para ligar, no `backend/.env`: `CONNECT_ENABLED=true`, o segredo (`openssl rand -hex 32`, igual no outro sistema) e o endereço de retorno. Depois, `php artisan migrate` e `php artisan config:cache`. Para desligar, `CONNECT_ENABLED=false`. A pessoa desconecta um sistema em **Minha conta**.

## Implantação

1. **DNS:** registro A de `daquebrada.app.br` e de `www.daquebrada.app.br` para a VPS. O certificado TLS precisa incluir os dois (veja `docs/CHECKLIST_VPS.md`).
2. **Backend, no `.env`:** `HUB_FRONTEND_URL=https://daquebrada.app.br`. Isso também libera o CORS. Depois, rode `php artisan config:cache`.
3. **Build do site:**
   ```bash
   cd hub-web
   npm ci
   VITE_API_URL=https://api.daquebrada.app.br/api/v1 npm run build
   ```
4. **Nginx:** os blocos já estão em `infrastructure/nginx/production.conf`. O `www` redireciona para a raiz, e há uma CSP restrita à API.
5. **Testes:**
   ```bash
   php artisan test --filter=HubLogin
   ```

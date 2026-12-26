# Produção — como a VPS está montada de verdade

Atualizado em 26/12/2026. Este documento descreve o servidor **como ele está**, não como o `production.conf` imagina. O `docs/CHECKLIST_VPS.md` continua sendo a lista de credenciais e passos; aqui ficam a montagem real, o jeito de publicar e o que já está no ar. Nenhum segredo aparece aqui: só nomes de variáveis e caminhos.

## 1. A máquina divide espaço com outros sistemas

A VPS (Debian 13, IP 189.24.31.219, disco de 99 GB) **não é só do Daquebrada**. Ela já rodava, antes do projeto, dois sistemas que não podem cair:

| Sistema | Onde | Como roda |
|---|---|---|
| ERP Loja na Rua (`lojanarua.com.br`) | `/srv/erp` | Docker: `erp-app-1`, `erp-queue-1`, `erp-scheduler-1`, `erp-postgres-1`, `erp-redis-1`, `erp-docker-proxy-1` e **`erp-caddy-1`** |
| Marketplace Lojas da Quebrada (`lojasdaquebrada.com.br`) | `/srv/lojasdaquebrada` | Docker: `lojasdaquebrada-web-1` (imagem `lojasdaquebrada:release`, porta 127.0.0.1:8092), `-queue-1`, `-scheduler-1` |

Regras de convivência:
- **Quem atende as portas 80 e 443 é o Caddy do ERP** (`erp-caddy-1`), e é ele que emite e renova os certificados (Let's Encrypt automático). O Nginx do host **nunca** escuta 80/443 e o certbot não é usado.
- O banco do ERP (`erp-postgres-1`) não é tocado. O Daquebrada tem o próprio PostgreSQL no host.
- A Lojas da Quebrada só muda com o OK do Jones (regra 10 do `CLAUDE.md`); ver a seção 6.

## 2. Caminho de uma visita

```
navegador ──443──▶ erp-caddy-1 (TLS) ──▶ 172.18.0.1:8095 ──▶ Nginx do host ──▶ dist/ de cada site
                                                                         └──▶ PHP-FPM 8.4 (API Laravel)
                                                                         └──▶ 127.0.0.1:8085 Reverb · 127.0.0.1:8090 WhatsApp CRM
```

- **Caddy**: o arquivo é `/srv/erp/infrastructure/docker/production/Caddyfile`, montado dentro do container. O bloco "Ônibus da Quebrada" lista todos os domínios `*.daquebrada.app.br` numa linha só e encaminha para `172.18.0.1:8095`; a rádio (`azuracast.daquebrada.app.br`) tem bloco próprio. **Cópia do bloco** em `/etc/daquebrada/caddy-daquebrada.snippet`: se uma atualização do ERP apagar o bloco, é só colar de novo. Cópias antigas do Caddyfile em `/etc/daquebrada/caddy-backup/`.
- **Nginx do host**: `/etc/nginx/sites-enabled/daquebrada.app.br`, um `server` por domínio, todos com `listen 8095;` e `if ($odq_internal = 0) { return 403; }`. A variável vem de `/etc/nginx/conf.d/00-daquebrada-guard.conf` e só aceita pedidos que vieram pelo Caddy. Os `proxy_pass` internos (prévias de link, sitemap, verificação de marketing) usam `http://127.0.0.1:8095/api/v1/...` com `Host: api.daquebrada.app.br` — e **não** `https://127.0.0.1/...` como está no `production.conf` do repositório.
- Ao levar um bloco novo do `production.conf` para o servidor, trocar `listen 443 ssl` + `ssl_certificate*` por `listen 8095;` + a linha do `$odq_internal`, e os `proxy_pass https://127.0.0.1/` por `http://127.0.0.1:8095/` (sem as linhas `proxy_ssl_*`).

## 3. Serviços do Daquebrada no host

| Peça | Versão / endereço |
|---|---|
| Código | `/var/www/onibus-da-quebrada` (sem `.git`; o arquivo `REVISION` diz o commit publicado) |
| PHP | 8.4 (FPM), dono dos arquivos `daquebrada` |
| PostgreSQL | 17, base `onibus_da_quebrada` |
| Redis | 8 |
| Nginx | 1.26, porta 8095 |
| Supervisor | `onibus-horizon`, `onibus-reverb` (127.0.0.1:8085), `onibus-scheduler` (`schedule:work`), `onibus-whatsapp-crm` (uvicorn em 127.0.0.1:8090) |
| AzuraCast | container `azuracast` (externo, só pela API) |
| Servidor de vídeo | container `daquebrada-video` (MediaMTX, RTMP 1935) |

Arquivos de configuração e chaves ficam em `/etc/daquebrada/` (somente root). Saúde do WhatsApp CRM: `curl 127.0.0.1:8090/api/health`.

## 4. Sites no ar (26/12/2026)

Commit publicado: `cc6d1fe` (PR 63). Todos atrás do Caddy, com certificado válido:

`daquebrada.app.br` e `www` (hub-web) · `api` · `onibus` (frontend e painéis) · `radio` · `noticias` · `imoveis` · `gambiras` · `carangos` · `cultura` · `profissionais` · `cursos` · `eventos` · `politica` · `motorista` · `marceneiro` · `barbeiros` · `botecos` · `mecanicos` · `azuracast`

Publicações recentes:

| Data | O quê | Commit | Migração |
|---|---|---|---|
| 25/12 | WhatsApp CRM: lista de novidades (ADR-099) | `6a58c04` (PR 59) | colunas `news_at`/`news_origin` |
| 25/12 | Botecos da Quebrada (ADR-100), domínio novo no Caddy e no Nginx | `769428b` (PR 60) | 000083 |
| 25/12 | Botecos, páginas das cidades (ADR-101) | `ab5dd94` (PR 61) | 000084 |
| 25/12 | Botecos no mosaico de Barbeiros, Marceneiros, Motorista e site central | `373133c` (PR 62) | — |
| 26/12 | Mecânicos da Quebrada (ADR-102), domínio novo no Caddy e no Nginx; todos os sites com o Mecânicos no mosaico | `cc6d1fe` (PR 63) | 000085 |

Variáveis já colocadas no `backend/.env` nessas publicações: `BOTECOS_FRONTEND_URL`, `MECANICOS_FRONTEND_URL`. As chaves do Google Maps/Places/Agenda do Mecânicos **ainda não** estão configuradas (o site funciona sem elas, com o mapa padrão).

## 5. Como publicar uma versão da `main`

Feito do computador do Jones (WSL), por SSH com a chave `daquebrada_vps`. Sempre com o OK do Jones.

1. **Conferir o que entra**: `git log <último publicado>..<commit novo>` só pode ter os PRs pedidos. Se `composer.json/lock` ou `whatsapp-crm/requirements*` mudaram, parar e instalar as dependências antes.
2. **Backup e código**: o script de deploy faz `pg_dump` em `/var/backups/onibus-da-quebrada/db-AAAAMMDD-HHMMSS.dump`, guarda a mídia do WhatsApp CRM (`wacrm-media-*.tgz`), envia o código do commit e confere o `/api/health`.
3. **Backend**, como usuário `daquebrada`: variáveis novas no `.env`; `php artisan migrate --force`; `db:seed --class=RolesAndPermissionsSeeder --force` quando há papel novo; `config:cache` e `route:cache`; `systemctl reload php8.4-fpm`; `supervisorctl restart onibus-horizon onibus-scheduler onibus-whatsapp-crm`.
4. **Domínio novo**: cópia do Nginx em `/etc/daquebrada/nginx-daquebrada.bak-*`, bloco novo antes de `# ── Rádio da Quebrada` (adaptado como na seção 2), `nginx -t` e `reload` (se falhar, a cópia volta); depois o domínio entra na linha do Caddyfile **escrevendo no mesmo arquivo** (o container monta o arquivo; trocar o arquivo quebra a montagem), também no `caddy-daquebrada.snippet`, e `docker exec erp-caddy-1 caddy validate` + `caddy reload` (se falhar, a cópia volta). O certificado sai sozinho em segundos.
5. **Sites**: o build é feito no computador local (`vite build --mode production` com `VITE_API_URL=https://api.daquebrada.app.br/api/v1` e as `VITE_REVERB_*`), conferindo que nenhum endereço local (`127.0.0.1:8000/8090`) ficou no resultado. Cada site vai por `tar` para `dist.new` e troca de lugar com `dist`; a versão anterior fica em `dist.old` para voltar na hora. Site novo vai **antes** dos outros, porque o link dele já aparece no mosaico.
6. **Conferir por fora**: código 200 nos sites, na API e no sitemap; `noindex` nas áreas privadas; prévia de link (robô do WhatsApp) com 404 para página inexistente; e sempre `lojasdaquebrada.com.br` e `lojanarua.com.br` em 200.

Para voltar atrás: `dist.old` para os sites; `pg_restore` do dump do dia para o banco; a cópia do Nginx ou do Caddyfile para a configuração.

## 6. Lojas da Quebrada (mudanças autorizadas)

Mudanças no front da Lojas (repositório `KeyLojasdaQuebrada`) só com o OK do Jones. Em 25 e 26/12 entraram: o mosaico do ecossistema no menu (com o Mecânicos) e o botão "Cadastrar com Google" no padrão do Google. Procedimento usado:

1. Baixar da `main` só os arquivos que mudaram (`public/index.html` e os `public/assets/*` novos) e conferir o sha256 enviado por quem programou.
2. Backup em `/etc/daquebrada/lojas-<nome>-<data>/` (`container-public.tgz`, `bundle-public.tgz`, `index.container.html`) e marca da imagem atual como `lojasdaquebrada:antes-<nome>-<data>`.
3. Conferir que o `index.html` no ar aponta para os arquivos esperados; se não, parar.
4. `docker cp` dos assets novos e, por último, do `index.html`; os assets antigos ficam.
5. Copiar os mesmos arquivos para `/srv/lojasdaquebrada/bundle/public` e gravar na imagem (`FROM lojasdaquebrada:release` + `COPY`, marcada de novo como `release`), para a mudança sobreviver a um reinício do container.
6. Conferir: site 200, `/api/categories` 200, `/api/auth/google/options` com `google_available: true` e `lojanarua.com.br` 200.

Para voltar: copiar o `index.container.html` do backup para dentro do container e marcar a imagem `antes-…` como `release`.

## 7. Backups

- **A cada publicação**: dump do banco e mídia do WhatsApp CRM em `/var/backups/onibus-da-quebrada/` (cerca de 160 MB em 26/12). Não há limpeza automática dessa pasta.
- **Backup diário automático: ligado em 26/12/2026.** `daquebrada-backup.timer` às 03:40 UTC (00:40 em Brasília), guarda 14 dias em `/var/backups/daquebrada` (pasta 700, só root): `banco-*.dump` (com `.sha256` e conferido por `pg_restore --list`), `arquivos-*.tar.gz` (arquivos privados do Laravel) e `wacrm-*.tgz` (sessão e mídia criptografada do WhatsApp CRM, pelo complemento `/etc/systemd/system/daquebrada-backup.service.d/wacrm.conf`, cópia em `infrastructure/backup/wacrm.conf`).
- **Restauração testada em 26/12/2026**: o dump restaurado num banco separado trouxe as 416 tabelas, as 85 migrações e os usuários iguais aos de produção; o banco de teste foi apagado em seguida.
- O AzuraCast tem o backup próprio (`azuracast-backup.timer`).
- **Nenhuma cópia sai da VPS ainda.** Quando houver outro servidor (o Jones vai contratar um na Hostinger), configurar um remoto do rclone por SFTP e `BACKUP_RCLONE_REMOTE` em `/etc/daquebrada/backup.env`. Sem isso, a perda da VPS leva os backups junto.

# Saúde do Sistema

Painel do superadministrador em **Administração → Saúde do Sistema** (`/admin/saude`). Junta, numa tela só, o estado da VPS, dos serviços, dos containers (AzuraCast e outros), da aplicação, da rádio e das integrações, além dos logs, da fila e do histórico de mudanças.

## De onde vêm os dados

| Parte | Quem coleta | Como |
|---|---|---|
| CPU, memória, swap, discos, carga, rede, uptime, sistema | Agente da VPS | `/proc`, `statvfs` |
| Serviços do systemd (nginx, php-fpm, postgresql, redis, supervisor, docker, cron) | Agente | `systemctl show` |
| Programas do Supervisor (Horizon, Reverb, agendador) | Agente | `supervisorctl status` |
| Timers (vigia e backup do AzuraCast) | Agente | `systemctl show *.timer` |
| Containers (estado, health, reinícios, CPU, memória, últimas linhas de log dos que estão com problema) | Agente | `docker ps / stats / inspect / logs` |
| Certificados HTTPS dos subdomínios | Agente | conexão TLS na porta 443 |
| Atualizações de segurança e reinício pendente | Agente | `apt-check`, `/var/run/reboot-required` |
| Banco, Redis, fila, Horizon, agendador, Reverb, storage, erros no log, configuração, extensões do PHP | A própria aplicação | a cada minuto, pelo agendador, e ao abrir o painel |
| Transmissão da rádio | Vigia da rádio (`radio:health`) | já existente |
| Integrações | Configuração | só diz **configurada / não configurada** — não é teste com credenciais reais |

O agente fica em `infrastructure/health-agent/` (Python 3 da própria VPS, sem pacotes extras). Ele **só lê**: não reinicia nada. Quem recupera o AzuraCast continua sendo o `watchdog.sh`.

## Instalação do agente (na VPS, como root)

```bash
openssl rand -hex 32                     # gere o token
# no .env do backend: HEALTH_AGENT_TOKEN=<token>  e depois: php artisan optimize
cd /var/www/onibus-da-quebrada/infrastructure/health-agent
./install.sh                              # cria /etc/daquebrada/health-agent.env (chmod 600) e o timer
nano /etc/daquebrada/health-agent.env     # TOKEN=<o mesmo token>
python3 daquebrada-health-agent.py --print   # confere o que seria enviado, sem enviar
systemctl start daquebrada-health-agent.service && journalctl -u daquebrada-health-agent -n 20
```

## Agente como container (Docker local, inclusive Windows, ou servidor só com Docker)

O `docker-compose.yml` traz dois serviços:

- `docker-proxy` (`ghcr.io/tecnativa/docker-socket-proxy`): expõe a API do Docker **só para leitura** (`POST=0`), liberando só containers e `/system/df`. O agente nunca recebe o socket direto.
- `health-agent` (`python:3.13-alpine`): roda o mesmo script com `--loop 60`. No Docker Desktop ele mede a máquina virtual do Docker (CPU, memória e disco onde os containers rodam), não o Windows.

```bash
openssl rand -hex 32                      # gere o token (ou qualquer texto longo e aleatório)
# .env da raiz do projeto (lido pelo docker compose):  HEALTH_AGENT_TOKEN=<token>
# backend/.env (lido pelo Laravel):                    HEALTH_AGENT_TOKEN=<o mesmo token>
docker compose up -d docker-proxy health-agent
docker compose logs -f health-agent       # sem erro = chegando no painel
```

Se a API não estiver no serviço `nginx` do compose, ajuste `HEALTH_AGENT_API_URL` no `.env` da raiz (ex.: `http://host.docker.internal:8000/api/v1/internal/health/agent`). Sem token, o agente fica parado esperando, sem reiniciar sem parar.

O que ele manda, além de CPU, memória e disco: estado, health, CPU, memória e reinícios de cada container, as últimas 80 linhas de log de **todos** os containers (`CONTAINER_LOGS=all`) e quanto o Docker ocupa (imagens, containers, volumes, cache de build; atualizado a cada 10 min). Na VPS (systemd) ele também manda os avisos e erros da última hora do journal (`JOURNAL=1`).

Sem `HEALTH_AGENT_TOKEN`, o endpoint `POST /api/v1/internal/health/agent` responde 404 e o painel mostra só a parte da aplicação.

## Estados e limites

Saudável, Atenção, Crítico, Sem dados (e "Informação" para integrações, que não contam no estado geral). Limites em `config/onibus.php → system_health.thresholds`:

| Verificação | Atenção | Crítico |
|---|---|---|
| CPU | 80% | 95% |
| Memória | 85% | 95% |
| Swap | 50% | 80% |
| Disco / inodes | 80% | 90% |
| Carga por núcleo | 1,5 | 3,0 |
| Latência do banco | 100 ms | 500 ms |
| Latência do Redis | 20 ms | 100 ms |
| Tarefas na fila | 500 | 5000 |
| Tarefas com falha em 24 h | 1 | 50 |
| Certificado HTTPS | 21 dias | 7 dias |
| Agente sem enviar | — | 180 s |
| Agendador sem rodar | 150 s | 300 s |

Serviços listados em `HEALTH_EXPECTED_SERVICES` ficam **críticos** se pararem. `APP_DEBUG=true` em produção é crítico.

## Logs

- Lê o fim (2 MB) de `storage/logs/*.log` e dos arquivos em `HEALTH_EXTRA_LOGS` (Supervisor). O arquivo é escolhido por um id, nunca por caminho vindo do navegador.
- Também lista, agrupados, os logs enviados pelo agente: um por container (`container/<nome>`, últimas linhas, nível deduzido do texto ou do cabeçalho do Laravel) e o journal do sistema (`sistema/journal`). A aba Containers tem um botão "Ver log" por container, e a aba Logs tem o modo "Ao vivo" (15 s).
- Filtro por nível mínimo e busca por texto; mensagem, contexto e rastro de pilha separados.
- **Mascaramento** antes de sair do servidor: tokens Bearer/Basic, senhas e chaves (`password=`, `"token":`, `api_key` …), JWT, chaves Google (`AIza…`), Asaas, GitHub, e-mails (`f***@dominio`), CPF e o último bloco de IPs. Os logs dos containers são mascarados de novo ao chegar.
- Cada consulta de log fica registrada na auditoria (`system_health.logs_viewed`). Reenviar ou apagar tarefas com falha também.
- Para os logs do Supervisor aparecerem, o usuário do PHP (www-data) precisa ter leitura em `/var/log/onibus/`.

## Histórico e eventos

- `system_health_snapshots`: uma linha por minuto (CPU, memória, disco, carga, containers, latência do banco, fila, rede), mantida por `HEALTH_HISTORY_DAYS` (14). Gráficos de 6 h a 7 dias.
- `system_health_events`: cada mudança de estado (ex.: CPU saudável → crítico), mantida por 90 dias. Mudanças para crítico também vão para o log do Laravel como `critical`, o que permite ligar um alerta externo (e-mail, Slack, Telegram) a partir do log.
- Agendador: `system-health:record` (cada minuto, inclui o batimento do agendador) e `system-health:purge` (04:20).

## Segurança

- Painel e API só para `super_admin`.
- No modo container, o agente fala com o Docker só pelo `docker-proxy` (só GET; containers e `/system/df`).
- Na VPS, o agente roda como root porque precisa do Docker; o serviço do systemd usa `ProtectHome=read-only`, `PrivateTmp` e `NoNewPrivileges`. O token fica em `/etc/daquebrada/health-agent.env` com `chmod 600`.
- O relatório do agente é saneado (só campos conhecidos, textos curtos, até 3 MB, no máximo 200 linhas de log por container) e o endpoint tem limite de 10 chamadas por minuto.

## Banco de dados (auditoria)

A aba **Banco de dados** confere o banco real contra o código (ADR-062). Ela roda sozinha todo dia às 04:45 (`php artisan db:audit`), também no deploy, e pelo botão "Rodar agora". O resultado aparece na aba e na verificação "Auditoria do banco" da Visão geral, e vai para o log (aba Logs): `info` quando está tudo certo, `warning` para pontos de atenção e `error` para críticos.

| Verificação | O que confere | Estado |
|---|---|---|
| Banco padrão | Driver PostgreSQL, versão 16 ou maior | atenção se for outro banco ou versão antiga |
| Migrações | Migrações pendentes | atenção com a lista |
| Extensões | `unaccent` (busca sem acento) | crítico se faltar |
| Models × tabelas | Tabela, colunas de `$fillable`, casts, timestamps e soft delete existem | crítico com a lista |
| Tipos × casts | Criptografado em texto, booleano em boolean, json em json/texto | crítico com a lista |
| Índices únicos dos contadores | Índices exigidos pelos `upsert` (visualizações e cliques) | crítico se faltar |
| Chaves estrangeiras com índice | Toda chave estrangeira tem índice (o PostgreSQL não cria sozinho; migração 000047) | atenção com a lista |
| Colunas pequenas | Colunas `smallint` com valor acima de 30000 (limite 32767) | atenção |
| Autovacuum | Tabelas com muitas linhas mortas | atenção |
| Consultas demoradas | Consultas rodando há mais de 1 minuto | atenção, com o pid |
| Conexões | Conexões em uso × `max_connections` | atenção a partir de 70%, crítico a partir de 90% |
| Leituras da memória | Taxa de cache do PostgreSQL | atenção abaixo de 95% |
| Maiores tabelas | Top 10 por tamanho | informação |

A Visão geral marca a auditoria como atrasada se ela não rodar há mais de 48 h (sinal de agendador parado). A versão estática para desenvolvimento, sem banco, é `python3 scripts/audit-db.py`.


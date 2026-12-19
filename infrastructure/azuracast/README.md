# AzuraCast — motor da Rádio da Quebrada

O AzuraCast roda em **containers próprios** (imagem oficial `ghcr.io/azuracast/azuracast`), separado do Ônibus da Quebrada. A nossa API só conversa com ele pela API REST (cabeçalho `X-API-Key`). Nada aqui foi executado: é o roteiro de instalação.

```
Ouvinte ──HTTPS──▶ Nginx ──▶ radio-web/dist            (radio.daquebrada.app.br)
                     │
                     └─────▶ 127.0.0.1:8580 AzuraCast   (azuracast.daquebrada.app.br: painel, /api, /listen)
Locutor (BUTT/OBS) ──▶ porta 8005 (DJ ao vivo) do AzuraCast
Laravel ──X-API-Key──▶ https://azuracast.daquebrada.app.br/api  (programação, locutores, músicas, saúde)
```

## Instalação (VPS Debian/Ubuntu, como root)

```bash
cd /opt/onibus-da-quebrada/infrastructure/azuracast
./install.sh                     # baixa o docker.sh oficial, instala Docker se preciso, sobe o AzuraCast nas portas 8580/8543
cp nginx-radio.conf /etc/nginx/sites-available/radio && ln -s ../sites-available/radio /etc/nginx/sites-enabled/
# certificado único de todos os subdomínios (se ainda não foi emitido com a API e o app de ônibus)
certbot certonly --nginx --cert-name daquebrada.app.br -d api.daquebrada.app.br -d onibus.daquebrada.app.br -d radio.daquebrada.app.br -d azuracast.daquebrada.app.br -d noticias.daquebrada.app.br
nginx -t && systemctl reload nginx
```

Confira os requisitos mínimos de CPU, memória e disco na documentação oficial do AzuraCast antes de dimensionar a VPS; o AzuraCast e o Ônibus da Quebrada podem ficar na mesma máquina ou em máquinas separadas.

### Configuração no AzuraCast (primeiro acesso)

1. Abra `https://azuracast.daquebrada.app.br` e crie o superadministrador.
2. **Administração → Configurações do sistema**: "URL base do site" = `https://azuracast.daquebrada.app.br`; ative **"Usar proxy web para a rádio"** (o streaming passa a sair em `https://azuracast.daquebrada.app.br/listen/...`, sem conteúdo misto no site).
3. Crie a estação (ex.: nome curto `radio_da_quebrada`, fuso `America/Sao_Paulo`). Ative **pedidos de música** e **DJs ao vivo** se for usar.
4. Em **Pedidos**: como todos os pedidos do site saem do IP do nosso servidor, deixe o limite de pedidos por IP do AzuraCast alto ou desativado — o limite por pessoa (4 por hora) é aplicado pela nossa API.
5. **Minha conta → Chaves de API**: gere uma chave para um usuário com permissão de administrar a estação.
6. No painel do Ônibus da Quebrada: **Rádio: AzuraCast e salas → AzuraCast e saúde**, preencha endereço, estação e chave e clique em **Salvar e testar**.

## Mantendo a rádio no ar

| Camada | Quem cuida | Como |
|---|---|---|
| Containers | Docker | `restart: unless-stopped` do arquivo oficial |
| Containers travados | `watchdog.sh` (systemd, a cada minuto) | Sobe os serviços se o container parar; reinicia tudo após 3 falhas seguidas em `/api/status` |
| Estação (Liquidsoap/Icecast) | Laravel `radio:health` (agendador, a cada minuto) | Se `is_online` ficar falso por 2 min, pede `POST /station/{id}/restart` (no máximo a cada 10 min) e registra no painel |
| Dados | `backup.sh` (systemd, diário às 04:30) | `./docker.sh backup`, mantém 7 cópias em `/var/backups/azuracast` |

```bash
cp systemd/* /etc/systemd/system/
systemctl daemon-reload
systemctl enable --now azuracast-watchdog.timer azuracast-backup.timer
journalctl -t azuracast-watchdog -f      # acompanhar o vigia
```

Copie os backups para fora da VPS (outro servidor ou armazenamento de objetos). Atualizações: `cd /var/azuracast && ./docker.sh update` (faça backup antes).

## Portas

- `8580`/`8543`: interface web do AzuraCast, só em `127.0.0.1` (atrás do Nginx).
- `8000`, `8005`, `8006`: primeira estação (ouvintes Icecast diretos, DJ ao vivo, …). Abra no firewall só a porta de DJ se os locutores transmitirem de fora.
- `2022`: SFTP para enviar lotes de músicas.

`docker-compose.override.yml` usa `!override` (Docker Compose 2.24+). Cada estação nova precisa de mais três portas no arquivo.

## Direitos autorais

Rádio web no Brasil precisa de licença do **ECAD** para execução pública de músicas. Envie à biblioteca apenas músicas licenciadas ou com autorização dos artistas.

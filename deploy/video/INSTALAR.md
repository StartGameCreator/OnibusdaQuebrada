# Instalar o servidor de vídeo da câmera do locutor (ADR-092)

Pré-requisito: OK do Jones para cada passo na VPS. Nada aqui mexe no AzuraCast, no ERP ou na Lojas da Quebrada.

1. Gerar o segredo e guardar no `.env` da API (nunca no repositório):
   - `RADIO_VIDEO_AUTH_TOKEN=<64 caracteres aleatórios>`
   - `RADIO_VIDEO_RTMP_URL=rtmp://radio.daquebrada.app.br:1935/live`
   - `RADIO_VIDEO_HLS_BASE=https://radio.daquebrada.app.br/video/live`
   - `php artisan config:cache`
2. Copiar `mediamtx.yml` para `/etc/daquebrada/mediamtx.yml`.
3. Subir o container (versão fixa, só a porta RTMP aberta para fora; HLS só em 127.0.0.1):

   ```
   docker run -d --name daquebrada-video --restart unless-stopped \
     -p 1935:1935 -p 127.0.0.1:8888:8888 \
     -v /etc/daquebrada/mediamtx.yml:/mediamtx.yml:ro \
     -e MTX_AUTHHTTPADDRESS="https://api.daquebrada.app.br/api/v1/radio-web/video-auth?token=$RADIO_VIDEO_AUTH_TOKEN" \
     --memory 512m --cpus 1 \
     bluenviron/mediamtx:1
   ```
4. No nginx do host (servidor de `radio.daquebrada.app.br`, porta 8095), antes do `location /`:

   ```
   location /video/ {
       proxy_pass http://127.0.0.1:8888/;
       # O MediaMTX redireciona para ?cookieCheck=1 com caminho sem /video: corrigir o endereço
       proxy_redirect / https://radio.daquebrada.app.br/video/;
       proxy_http_version 1.1;
       proxy_buffering off;
       add_header Cache-Control "no-cache" always;
   }
   ```
   `nginx -t && systemctl reload nginx`.
5. No painel: Rádios por cidade → Câmera própria → Gerar chave → Mostrar esta câmera no site.
6. Teste: OBS com o servidor e a chave do painel; conferir o vídeo no site e que uma chave errada é recusada.

Desfazer: `docker rm -f daquebrada-video`, tirar o `location /video/` e as três variáveis do `.env`.

Instalado em 23/12/2026: MediaMTX v1.23.0 (imagem `bluenviron/mediamtx:1`), container `daquebrada-video`. Cópias de antes em `/etc/daquebrada/env.bak-*` e `/etc/daquebrada/nginx-daquebrada.app.br.bak-*`.

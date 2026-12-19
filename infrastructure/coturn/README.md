# TURN (coturn) para as chamadas — ADR-071

Sem TURN, chamadas entre redes com NAT restrito (4G, redes corporativas) não conectam.

1. DNS: `turn.daquebrada.app.br` → IP da VPS; incluir no certbot.
2. `sudo apt install coturn` e, em `/etc/default/coturn`, `TURNSERVER_ENABLED=1`.
3. `openssl rand -hex 32` → segredo. Coloque em `/etc/turnserver.conf` (`static-auth-secret`, a partir de `turnserver.conf` desta pasta) e em `backend/.env` (`WEBRTC_TURN_SECRET`).
4. `backend/.env`:
   ```
   WEBRTC_ENABLED=true
   WEBRTC_TURN_URL=turn:turn.daquebrada.app.br:3478,turns:turn.daquebrada.app.br:5349
   WEBRTC_TURN_SECRET=<segredo>
   ```
5. Firewall: 3478 udp/tcp, 5349 tcp, 49160–49200 udp. `sudo systemctl enable --now coturn`.
6. Teste: abra uma conversa do Marceneiros em dois aparelhos em redes diferentes (um no 4G) e faça uma chamada de voz e uma de vídeo.

O backend entrega a cada pessoa uma credencial que vence em `WEBRTC_TURN_TTL` segundos (padrão 1 h); não existe senha fixa no navegador.

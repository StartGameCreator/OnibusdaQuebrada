# Antivírus de anexos (ClamAV) — ADR-071

Verifica anexos da conversa do Marceneiros, arquivos de projeto digital e mídias da rede de mensagens antes de gravar.

1. `sudo apt install clamav-daemon clamav-freshclam`
2. `sudo systemctl enable --now clamav-freshclam clamav-daemon` (o freshclam atualiza as assinaturas)
3. Em `/etc/clamav/clamd.conf` confira `LocalSocket /run/clamav/clamd.ctl` e `StreamMaxLength 60M` (maior que o maior anexo aceito: 50 MB)
4. Dê ao usuário do PHP acesso ao socket: `sudo usermod -aG clamav www-data` (ou o usuário do deploy) e reinicie o PHP-FPM
5. `backend/.env`: `CLAMAV_ADDRESS=unix:///run/clamav/clamd.ctl`
6. Teste: envie na conversa um arquivo de texto com a assinatura de teste EICAR → deve aparecer "O arquivo foi bloqueado pelo antivírus".

Ligado e fora do ar = upload recusado ("Não foi possível verificar o arquivo agora"), para nada passar sem verificação. Memória: o clamd usa cerca de 1 GB de RAM.

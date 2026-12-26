# Backup automático (PostgreSQL + arquivos privados)

Diário às 03:40, mantém 14 dias em `/var/backups/daquebrada` (pasta 700) e confere cada arquivo com `pg_restore --list` e SHA-256.

```bash
sudo cp infrastructure/backup/daquebrada-backup.{service,timer} /etc/systemd/system/
sudo systemctl daemon-reload && sudo systemctl enable --now daquebrada-backup.timer
sudo systemctl start daquebrada-backup.service && journalctl -u daquebrada-backup -n 20   # teste
```

Opcional — `/etc/daquebrada/backup.env`: `BACKUP_DIR`, `BACKUP_KEEP_DAYS`, `BACKUP_RCLONE_REMOTE` (cópia fora da VPS com rclone; **recomendado**: backup só na mesma máquina não protege contra perda do servidor).

Restaurar: `pg_restore --clean --no-owner -d onibus_da_quebrada banco-AAAAMMDD-HHMMSS.dump` (teste a restauração em outro banco antes de precisar dela).

WhatsApp CRM (sessão e mídia criptografada em `/var/lib/wacrm`): instale o complemento `wacrm.conf` desta pasta, que acrescenta um `wacrm-*.tgz` a cada backup:

```bash
sudo mkdir -p /etc/systemd/system/daquebrada-backup.service.d
sudo cp infrastructure/backup/wacrm.conf /etc/systemd/system/daquebrada-backup.service.d/
sudo systemctl daemon-reload
```

A chave da mídia (`WACRM_DATA_KEY`) não vai no backup: guarde uma cópia dela fora do servidor, senão a mídia restaurada não abre.

O health agent pode vigiar o timer: inclua `daquebrada-backup` na variável `TIMERS` de `health-agent.env`.

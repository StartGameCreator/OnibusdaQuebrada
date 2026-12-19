# WhatsApp CRM da Quebrada

Atendimento por WhatsApp com até 4 atendentes num número, robô com IA opcional e funil de contatos, integrado ao ecossistema "da Quebrada".

Documentação completa: [`docs/WHATSAPP_CRM.md`](../docs/WHATSAPP_CRM.md) (ADR-086).

⚠️ O conector `whatsapp_web` (QR code) **não é oficial**: o número pode ser bloqueado pelo WhatsApp.

```bash
python3 -m venv .venv && .venv/bin/pip install -r requirements-dev.txt
.venv/bin/python -m pytest -q
cp .env.example .env   # preencha WACRM_DATA_KEY com: .venv/bin/python -m wacrm.keygen
.venv/bin/uvicorn wacrm.main:app --port 8090 --workers 1
```

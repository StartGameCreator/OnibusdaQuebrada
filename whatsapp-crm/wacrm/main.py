"""Ponto de entrada: uvicorn wacrm.main:app --host 127.0.0.1 --port 8090 --workers 1 (a sessão do WhatsApp vive neste processo)."""

import logging
import os
from pathlib import Path

from wacrm.app import create_app


def load_env(path: Path) -> None:
    """Lê o .env do serviço (CHAVE=valor). Variáveis já definidas no ambiente têm prioridade."""
    if not path.exists():
        return
    for raw in path.read_text(encoding="utf-8").splitlines():
        line = raw.strip()
        if not line or line.startswith("#") or "=" not in line:
            continue
        k, v = line.split("=", 1)
        os.environ.setdefault(k.strip(), v.strip().strip('"').strip("'"))


load_env(Path(__file__).resolve().parent.parent / ".env")
logging.basicConfig(level=logging.INFO, format="%(asctime)s %(levelname)s %(name)s %(message)s")
app = create_app()

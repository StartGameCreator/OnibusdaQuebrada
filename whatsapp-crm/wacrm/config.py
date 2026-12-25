"""Configuração por variáveis de ambiente (nunca segredos no repositório; ver .env.example)."""

from __future__ import annotations

import os
from dataclasses import dataclass, field


def _bool(v: str | None, default: bool = False) -> bool:
    if v is None or v == "":
        return default
    return v.strip().lower() in {"1", "true", "yes", "on", "sim"}


def _int(v: str | None, default: int) -> int:
    try:
        return int(v) if v not in (None, "") else default
    except ValueError:
        return default


@dataclass
class Settings:
    # Banco do serviço (PostgreSQL em produção; SQLite só em teste/desenvolvimento)
    database_url: str = "sqlite:///./wacrm-dev.sqlite3"
    # Chave para criptografar telefones e mensagens (Fernet, 32 bytes base64) e para o HMAC de busca
    data_key: str = ""
    # Ecossistema (Laravel)
    ecosystem_api_url: str = "http://127.0.0.1:8000/api/v1"
    ecosystem_internal_token: str = ""
    news_site_url: str = "https://noticias.daquebrada.app.br"
    bus_site_url: str = "https://onibus.daquebrada.app.br"
    # Quem administra o CRM (papéis do ecossistema)
    admin_roles: tuple[str, ...] = ("super_admin",)
    max_agents: int = 4
    # Conector: simulator (desenvolvimento/testes) | whatsapp_web (QR code, não oficial)
    connector: str = "simulator"
    session_path: str = "./data/whatsapp-session.sqlite3"
    # Fotos, áudios e documentos das conversas (criptografados); vazio = pasta "media" ao lado da sessão
    media_path: str = ""
    # IA (opcional): Gemini só classifica a mensagem; o texto da resposta sai de dados reais
    gemini_api_key: str = ""
    gemini_model: str = "gemini-3.7-flash"
    # Proteção do número (o WhatsApp Web não oficial bloqueia números que parecem robô)
    max_outgoing_per_minute: int = 20
    min_seconds_between_messages_same_chat: float = 1.5
    typing_simulation: bool = True
    # Origem do painel (CORS)
    allowed_origins: tuple[str, ...] = field(default_factory=lambda: ("http://localhost:5173",))
    timezone: str = "America/Sao_Paulo"

    @classmethod
    def from_env(cls) -> "Settings":
        e = os.environ.get
        s = cls()
        s.database_url = e("WACRM_DATABASE_URL") or s.database_url
        s.data_key = e("WACRM_DATA_KEY", "")
        s.ecosystem_api_url = (e("ECOSYSTEM_API_URL") or s.ecosystem_api_url).rstrip("/")
        s.ecosystem_internal_token = e("ECOSYSTEM_INTERNAL_TOKEN", "")
        s.news_site_url = (e("NEWS_SITE_URL") or s.news_site_url).rstrip("/")
        s.bus_site_url = (e("BUS_SITE_URL") or s.bus_site_url).rstrip("/")
        roles = e("WACRM_ADMIN_ROLES")
        if roles:
            s.admin_roles = tuple(r.strip() for r in roles.split(",") if r.strip())
        s.max_agents = max(1, min(4, _int(e("WACRM_MAX_AGENTS"), 4)))
        s.connector = e("WACRM_CONNECTOR") or s.connector
        s.session_path = e("WACRM_SESSION_PATH") or s.session_path
        s.media_path = e("WACRM_MEDIA_PATH", "")
        s.gemini_api_key = e("GEMINI_API_KEY", "")
        s.gemini_model = e("GEMINI_MODEL") or s.gemini_model
        s.max_outgoing_per_minute = max(1, _int(e("WACRM_MAX_OUT_PER_MINUTE"), s.max_outgoing_per_minute))
        s.typing_simulation = _bool(e("WACRM_TYPING_SIMULATION"), True)
        origins = e("WACRM_ALLOWED_ORIGINS")
        if origins:
            s.allowed_origins = tuple(o.strip() for o in origins.split(",") if o.strip())
        s.timezone = e("WACRM_TIMEZONE") or s.timezone
        return s

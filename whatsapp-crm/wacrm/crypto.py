"""Criptografia de dados pessoais (telefone, mensagens) e hash para busca exata."""

from __future__ import annotations

import base64
import hashlib
import hmac

from cryptography.fernet import Fernet, InvalidToken


class Crypto:
    def __init__(self, key: str):
        if not key:
            raise RuntimeError("WACRM_DATA_KEY não configurada. Gere com: python -m wacrm.keygen")
        self._fernet = Fernet(key.encode())
        self._mac = hashlib.sha256(b"wacrm-lookup:" + base64.urlsafe_b64decode(key.encode())).digest()

    def enc(self, text: str | None) -> str | None:
        if text is None:
            return None
        return self._fernet.encrypt(text.encode()).decode()

    def dec(self, token: str | None) -> str | None:
        if token is None:
            return None
        try:
            return self._fernet.decrypt(token.encode()).decode()
        except InvalidToken:
            return None

    def enc_bytes(self, data: bytes) -> bytes:
        return self._fernet.encrypt(data)

    def dec_bytes(self, token: bytes) -> bytes | None:
        try:
            return self._fernet.decrypt(token)
        except InvalidToken:
            return None

    def lookup(self, value: str) -> str:
        return hmac.new(self._mac, value.encode(), hashlib.sha256).hexdigest()


def new_key() -> str:
    return Fernet.generate_key().decode()

"""Telefones: formato único (só dígitos, com o 55) e variações com e sem o nono dígito."""

from __future__ import annotations

import re


def normalize(raw: str) -> str | None:
    """Só dígitos, com DDI. Número brasileiro sem o 55 ganha o 55. None = não parece telefone."""
    d = re.sub(r"\D", "", raw or "").lstrip("0")
    if len(d) in (10, 11):
        d = "55" + d
    return d if 12 <= len(d) <= 15 else None


def variants(phone: str) -> list[str]:
    """O WhatsApp às vezes informa o celular brasileiro sem o 9: as duas formas são a mesma pessoa."""
    if phone.startswith("55") and len(phone) == 13 and phone[4] == "9":
        return [phone, phone[:4] + phone[5:]]
    if phone.startswith("55") and len(phone) == 12 and phone[4] in "6789":
        return [phone, phone[:4] + "9" + phone[4:]]
    return [phone]

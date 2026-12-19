"""Gera uma WACRM_DATA_KEY nova: python -m wacrm.keygen (guarde no .env do servidor; perder a chave = perder o histórico)."""

from wacrm.crypto import new_key

if __name__ == "__main__":
    print(new_key())

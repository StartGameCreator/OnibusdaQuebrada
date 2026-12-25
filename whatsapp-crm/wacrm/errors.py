"""Erro de regra do CRM: vira resposta JSON com código e mensagem em português."""


class CrmError(Exception):
    def __init__(self, code: str, message: str, status: int = 422):
        super().__init__(message)
        self.code, self.message, self.status = code, message, status

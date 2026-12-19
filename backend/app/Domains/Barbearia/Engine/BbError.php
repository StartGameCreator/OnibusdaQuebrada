<?php

namespace App\Domains\Barbearia\Engine;

use RuntimeException;

/** Erro de regra dos motores (PHP puro). O serviço converte em resposta 422 com a mensagem. */
final class BbError extends RuntimeException
{
    public function __construct(public readonly string $key, string $message)
    {
        parent::__construct($message);
    }
}

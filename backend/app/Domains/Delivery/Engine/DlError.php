<?php

namespace App\Domains\Delivery\Engine;

use RuntimeException;

/** Erro dos motores do Delivery (PHP puro); o serviço transforma em resposta da API. */
final class DlError extends RuntimeException
{
    public function __construct(public readonly string $key, string $message)
    {
        parent::__construct($message);
    }
}

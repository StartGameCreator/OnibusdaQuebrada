<?php

namespace App\Domains\Botecos\Engine;

use RuntimeException;

/** Erro de regra dos motores do Botecos (PHP puro). */
final class BtError extends RuntimeException
{
    public function __construct(public readonly string $key, string $message)
    {
        parent::__construct($message);
    }
}

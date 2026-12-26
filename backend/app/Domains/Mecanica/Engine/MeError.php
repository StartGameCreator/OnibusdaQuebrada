<?php

namespace App\Domains\Mecanica\Engine;

use RuntimeException;

/** Erro de regra dos motores do Mecânicos (PHP puro). */
final class MeError extends RuntimeException
{
    public function __construct(public readonly string $key, string $message)
    {
        parent::__construct($message);
    }
}

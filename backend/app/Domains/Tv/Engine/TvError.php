<?php

namespace App\Domains\Tv\Engine;

use RuntimeException;

/** Erro de regra dos motores da TV (PHP puro). */
final class TvError extends RuntimeException
{
    public function __construct(public readonly string $key, string $message)
    {
        parent::__construct($message);
    }
}

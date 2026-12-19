<?php

namespace App\Domains\Marcenaria\Engine;

use RuntimeException;

/** Erro de entrada do motor (parâmetro ou regra inválida). Erros de projeto viram itens em "errors" do resultado. */
final class EngineError extends RuntimeException
{
    public function __construct(public readonly string $key, string $message)
    {
        parent::__construct($message);
    }
}

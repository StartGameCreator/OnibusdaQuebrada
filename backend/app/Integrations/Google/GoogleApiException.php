<?php

namespace App\Integrations\Google;

use RuntimeException;

/** Falha ao falar com o Google. reconnect = a autorização caiu; o resto é temporário ou de configuração. */
class GoogleApiException extends RuntimeException
{
    public function __construct(string $message, public readonly int $httpStatus = 0, public readonly bool $reconnect = false)
    {
        parent::__construct($message);
    }
}

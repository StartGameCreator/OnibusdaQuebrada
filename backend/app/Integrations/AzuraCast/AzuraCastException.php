<?php

namespace App\Integrations\AzuraCast;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/** Falha de comunicação ou erro devolvido pelo AzuraCast, com mensagem em português. */
class AzuraCastException extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 502, public readonly string $errorCode = 'azuracast_error')
    {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return response()->json(['error' => $this->errorCode, 'message' => $this->getMessage()], $this->status);
    }
}

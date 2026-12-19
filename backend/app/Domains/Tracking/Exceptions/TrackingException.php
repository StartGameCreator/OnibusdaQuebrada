<?php

namespace App\Domains\Tracking\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/** Erro de regra de negócio do rastreamento, renderizado como JSON com código estável. */
class TrackingException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status = 422,
    ) {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return response()->json(['error' => $this->errorCode, 'message' => $this->getMessage()], $this->status);
    }
}

<?php

namespace App\Integrations\Gemini;

use Illuminate\Http\JsonResponse;
use RuntimeException;

class GeminiException extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 502, public readonly string $errorCode = 'gemini_error')
    {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return response()->json(['error' => $this->errorCode, 'message' => $this->getMessage()], $this->status);
    }
}

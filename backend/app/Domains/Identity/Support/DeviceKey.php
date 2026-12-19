<?php

namespace App\Domains\Identity\Support;

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Identificador anônimo do aparelho (gerado aleatoriamente no app). O servidor só guarda o HMAC.
 * Para alertas e notificações ele vem no cabeçalho `X-Device-Id`, fora da URL e dos logs de acesso.
 */
final class DeviceKey
{
    public static function hash(string $deviceId): string
    {
        return hash_hmac('sha256', $deviceId, (string) config('app.key'));
    }

    public static function fromRequest(Request $request): string
    {
        $id = (string) $request->header('X-Device-Id', '');
        if (strlen($id) < 16 || strlen($id) > 64 || ! ctype_alnum($id)) {
            throw ValidationException::withMessages(['device_id' => 'Identificador do aparelho ausente ou inválido.']);
        }

        return self::hash($id);
    }
}

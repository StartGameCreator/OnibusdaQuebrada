<?php

namespace App\Domains\Marcenaria\Payments;

/**
 * Validação do header x-signature das notificações do Mercado Pago (documentação "Webhooks › Validar origem"):
 * manifesto "id:[data.id];request-id:[x-request-id];ts:[ts];" assinado com HMAC-SHA256 e a assinatura secreta da
 * aplicação; data.id alfanumérico vai em minúsculas; parte ausente sai do manifesto. Comparação em tempo constante.
 * PHP puro (testado sem Laravel).
 */
final class MpSignature
{
    public static function parse(string $header): array
    {
        $out = [];
        foreach (explode(',', $header) as $part) {
            [$k, $v] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($k !== '') {
                $out[trim($k)] = trim($v);
            }
        }

        return $out;
    }

    public static function manifest(?string $dataId, ?string $requestId, string $ts): string
    {
        $m = '';
        if ($dataId !== null && $dataId !== '') {
            $m .= 'id:'.(ctype_digit($dataId) ? $dataId : strtolower($dataId)).';';
        }
        if ($requestId !== null && $requestId !== '') {
            $m .= 'request-id:'.$requestId.';';
        }

        return $m.'ts:'.$ts.';';
    }

    public static function verify(?string $header, ?string $requestId, ?string $dataId, string $secret): bool
    {
        if (! $header || $secret === '') {
            return false;
        }
        $p = self::parse($header);
        if (empty($p['ts']) || empty($p['v1'])) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', self::manifest($dataId, $requestId, $p['ts']), $secret), strtolower($p['v1']));
    }
}

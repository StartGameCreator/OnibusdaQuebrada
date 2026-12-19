<?php

namespace App\Domains\SystemHealth\Support;

/**
 * Esconde segredos e dados pessoais em linhas de log antes de mostrar no painel:
 * tokens, senhas, chaves de API, JWT, e-mails e o último bloco de IPs.
 */
final class SecretMasker
{
    private const KEYS = 'password|passwd|pwd|secret|token|api[_-]?key|apikey|authorization|client_secret|access_token|refresh_token|private_key|credential|x-api-key|cookie';

    public static function mask(string $text): string
    {
        $k = self::KEYS;
        $rules = [
            '/(Bearer|Basic)\s+[A-Za-z0-9._~+\/=\-]{8,}/i' => '$1 ***',
            '/("(?:'.$k.')"\s*:\s*")[^"]*(")/i' => '$1***$2',                                    // JSON
            '/(\b(?:'.$k.')\b\s*[=:]\s*)(["\']?)[^"\'\s,;&}\]]+\2/i' => '$1$2***$2',             // chave=valor
            '/\beyJ[A-Za-z0-9_\-]{8,}\.[A-Za-z0-9_\-]{8,}\.[A-Za-z0-9_\-]{8,}/' => '[jwt]',
            '/\bAIza[0-9A-Za-z_\-]{30,}/' => 'AIza***',
            '/\b(sk|pk|rk)[-_](?:live|test)?[-_]?[A-Za-z0-9]{16,}/' => '$1-***',
            '/\b(ghp|gho|ghs|xox[abp])[-_][A-Za-z0-9\-]{10,}/' => '$1-***',
            '/\$aact_[A-Za-z0-9_\-]{10,}/' => '$aact_***',                                          // Asaas
            '/\b([A-Za-z0-9._%+\-])[A-Za-z0-9._%+\-]*@([A-Za-z0-9.\-]+\.[A-Za-z]{2,})\b/' => '$1***@$2',
            '/\b(\d{1,3}\.\d{1,3}\.\d{1,3})\.\d{1,3}\b/' => '$1.*',
            '/\b\d{3}\.?\d{3}\.?\d{3}-?\d{2}\b/' => '[cpf]',
        ];

        return (string) preg_replace(array_keys($rules), array_values($rules), $text);
    }
}

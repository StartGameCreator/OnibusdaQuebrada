<?php

namespace App\Support\Security;

/**
 * Credenciais temporárias de TURN no padrão "TURN REST API" usado pelo coturn com `use-auth-secret` (ADR-071):
 * usuário = "<expira_em_unix>:<id>", senha = base64(HMAC-SHA1(segredo, usuário)). Nada de senha fixa no navegador.
 */
final class TurnCredentials
{
    public static function make(string $secret, string $id, int $ttl, int $now): array
    {
        $username = ($now + $ttl).':'.preg_replace('/[^A-Za-z0-9_-]/', '', $id);

        return ['username' => $username, 'credential' => base64_encode(hash_hmac('sha1', $username, $secret, true)), 'expires_at' => $now + $ttl];
    }

    /** Lista de servidores ICE (STUN + TURN, se houver). @param array<string,mixed> $cfg config('services.webrtc') */
    public static function iceServers(array $cfg, string $userId, int $now): array
    {
        $servers = [['urls' => $cfg['stun'] ?? 'stun:stun.l.google.com:19302']];
        $urls = array_values(array_filter(array_map('trim', explode(',', (string) ($cfg['turn_url'] ?? '')))));
        if (! $urls) {
            return $servers;
        }
        if (! empty($cfg['turn_secret'])) {
            $c = self::make((string) $cfg['turn_secret'], $userId, (int) ($cfg['turn_ttl'] ?? 3600), $now);
            $servers[] = ['urls' => $urls, 'username' => $c['username'], 'credential' => $c['credential']];
        } elseif (! empty($cfg['turn_username'])) {
            $servers[] = ['urls' => $urls, 'username' => $cfg['turn_username'], 'credential' => $cfg['turn_credential']];
        }

        return $servers;
    }
}

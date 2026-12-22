<?php

namespace App\Domains\Barbearia\Support;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Link do Google Meu Negócio / Google Maps da barbearia.
 *
 * - Só aceita https em hosts do Google (lista fechada abaixo); qualquer outro endereço é recusado.
 * - Links curtos (maps.app.goo.gl, g.page, g.co/kgs, share.google) são abertos pelo servidor só para
 *   seguir o redirecionamento, sem baixar a página, e cada salto precisa continuar em host do Google.
 * - A localização sai do próprio endereço (!3d…!4d…, @lat,lng ou q=lat,lng); se não houver, fica sem.
 */
final class GoogleMapsLink
{
    /** Hosts de link curto: precisam ser seguidos para achar o endereço completo. */
    private const SHORT = ['maps.app.goo.gl', 'goo.gl', 'g.page', 'g.co', 'share.google'];

    /** Hosts do Google Maps com endereço completo. */
    private const FULL = ['google.com', 'www.google.com', 'maps.google.com', 'google.com.br', 'www.google.com.br', 'maps.google.com.br', 'consent.google.com'];

    /** Endereço limpo e aceito, ou null se não for link do Google Maps / Meu Negócio. */
    public static function normalize(string $url): ?string
    {
        $url = trim($url);
        if (mb_strlen($url) > 300 || ! preg_match('#^https://#i', $url)) {
            return null;
        }

        return self::allowed($url) ? $url : null;
    }

    private static function allowed(string $url): bool
    {
        $p = parse_url($url);
        if (! $p || ($p['scheme'] ?? '') !== 'https' || isset($p['user']) || isset($p['pass']) || isset($p['port'])) {
            return false;
        }
        $host = strtolower($p['host'] ?? '');
        $path = $p['path'] ?? '/';
        if ($host === 'goo.gl') {
            return str_starts_with($path, '/maps/');
        }
        if ($host === 'g.co') {
            return str_starts_with($path, '/kgs/');
        }
        if (in_array($host, self::SHORT, true)) {
            return strlen($path) > 1;
        }
        if ($host === 'consent.google.com') {
            return true;
        }
        if (in_array($host, self::FULL, true)) {
            return str_starts_with($path, '/maps');
        }

        return false;
    }

    /** [lat, lng] lido do endereço completo, ou null. */
    public static function coords(string $url): ?array
    {
        $u = rawurldecode($url);
        $found = null;
        if (preg_match('/!3d(-?\d{1,2}\.\d+)!4d(-?\d{1,3}\.\d+)/', $u, $m)) {
            $found = [(float) $m[1], (float) $m[2]];
        } elseif (preg_match('/@(-?\d{1,2}\.\d+),(-?\d{1,3}\.\d+)/', $u, $m)) {
            $found = [(float) $m[1], (float) $m[2]];
        } else {
            parse_str((string) parse_url($u, PHP_URL_QUERY), $q);
            foreach (['q', 'query', 'll', 'destination', 'center'] as $k) {
                if (is_string($q[$k] ?? null) && preg_match('/^\s*(-?\d{1,2}\.\d+)\s*,\s*(-?\d{1,3}\.\d+)\s*$/', $q[$k], $m)) {
                    $found = [(float) $m[1], (float) $m[2]];
                    break;
                }
            }
        }
        if (! $found || abs($found[0]) > 90 || abs($found[1]) > 180 || ($found[0] == 0.0 && $found[1] == 0.0)) {
            return null;
        }

        return [round($found[0], 7), round($found[1], 7)];
    }

    /** Segue links curtos (até 5 saltos, só em hosts do Google) e devolve a localização, se houver. */
    public static function locate(string $url): ?array
    {
        $current = $url;
        for ($i = 0; $i < 6; $i++) {
            if ($c = self::coords($current)) {
                return $c;
            }
            $host = strtolower((string) parse_url($current, PHP_URL_HOST));
            if ($host === 'consent.google.com') {
                parse_str((string) parse_url($current, PHP_URL_QUERY), $q);
                $next = is_string($q['continue'] ?? null) ? $q['continue'] : null;
            } elseif (in_array($host, self::SHORT, true) && $i < 5) {
                try {
                    $res = Http::withoutRedirecting()->timeout(6)->connectTimeout(4)
                        ->withHeaders(['Accept-Language' => 'pt-BR'])->head($current);
                    $next = $res->header('Location') ?: null;
                } catch (Throwable) {
                    return null;
                }
            } else {
                return null;
            }
            if (! $next || ! self::allowed($next)) {
                return null;
            }
            $current = $next;
        }

        return null;
    }
}

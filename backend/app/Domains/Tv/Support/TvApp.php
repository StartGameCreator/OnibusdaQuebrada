<?php

namespace App\Domains\Tv\Support;

/**
 * Aplicativo de televisão (ADR-104). O pedido vem com ?aparelho=roku. A Roku não tem o player do YouTube para outros apps e
 * proíbe abrir outro app por link; então, para ele, só entra na lista o que toca de verdade: arquivo MP4 e HLS.
 */
final class TvApp
{
    public const DEVICES = ['roku'];

    public const PROVIDERS = ['mp4', 'hls'];

    public static function active(): bool
    {
        return request()->is('api/v1/tv/*') && in_array(request()->query('aparelho'), self::DEVICES, true);
    }

    public static function plays(string $provider): bool
    {
        return ! self::active() || in_array($provider, self::PROVIDERS, true);
    }

    /** O que muda conforme o aparelho fica guardado separado. */
    public static function cacheKey(string $key): string
    {
        return "tv:{$key}".(self::active() ? ':app' : '');
    }
}

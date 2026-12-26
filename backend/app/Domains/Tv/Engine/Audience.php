<?php

namespace App\Domains\Tv\Engine;

/** Critérios de audiência (PHP puro): o que vale como tempo assistido, visualização e reprodução concluída. */
final class Audience
{
    /** Tempo assistido para valer uma visualização. Vídeo curto vale com metade. */
    public const VIEW_SECONDS = 30;

    /** Intervalo máximo entre dois avisos do player; depois disso o tempo não é contado. */
    public const MAX_GAP = 60;

    /** Segundos aceitos desde o último aviso: nunca mais que o tempo que passou de verdade no relógio do servidor. */
    public static function credit(int $reported, int $elapsed): int
    {
        return max(0, min($reported, $elapsed + 2, self::MAX_GAP));
    }

    public static function isView(int $watched, ?int $duration): bool
    {
        $need = $duration ? min(self::VIEW_SECONDS, max(1, intdiv($duration, 2))) : self::VIEW_SECONDS;

        return $watched >= $need;
    }

    /** Chegou a 95% e assistiu pelo menos metade: pular para o fim não conclui. Ao vivo não tem conclusão. */
    public static function isComplete(int $watched, int $position, ?int $duration): bool
    {
        return $duration > 0 && $position * 100 >= $duration * 95 && $watched * 2 >= $duration;
    }

    /** Média de segundos por reprodução; sem reprodução não existe média. */
    public static function average(int $seconds, int $plays): ?int
    {
        return $plays > 0 ? intdiv($seconds, $plays) : null;
    }

    /** Tipo de aparelho pelo navegador. Só o tipo é guardado. */
    public static function device(string $agent): string
    {
        return match (true) {
            (bool) preg_match('/smart-?tv|tizen|web0s|webos|hbbtv|netcast|googletv|google tv|android tv|appletv|bravia|crkey|aft[a-z]|roku|viera/i', $agent) => 'tv',
            (bool) preg_match('/ipad|tablet|android(?!.*mobile)/i', $agent) => 'tablet',
            (bool) preg_match('/mobi|iphone|ipod|android/i', $agent) => 'phone',
            default => 'desktop',
        };
    }

    public static function isBot(string $agent): bool
    {
        return $agent === '' || preg_match('/^whatsapp|bot\b|bot\/|crawl|spider|facebookexternalhit|headless|curl|wget/i', $agent) === 1;
    }
}

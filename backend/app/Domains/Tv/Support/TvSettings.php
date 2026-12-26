<?php

namespace App\Domains\Tv\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Configurações da TV editadas pelo superadministrador (tv_settings) e as contas de fuso da emissora. */
final class TvSettings
{
    private const KEY = 'tv:settings';

    public const DEFAULTS = [
        'slogan' => 'A televisão da nossa comunidade.',
        'timezone' => 'America/Sao_Paulo',
        'require_approval' => true,      // conteúdo de colaborador espera aprovação
        'editors_publish' => true,       // editor publica o que cadastra
        'editors_approve' => false,      // editor também aprova o que o colaborador envia
        'media_hosts' => [],             // domínios liberados para MP4 e HLS
        'contributors_upload' => false,  // colaborador envia arquivo ao serviço de vídeo (gera custo)
        'upload_max_gb' => 10,           // tamanho máximo por arquivo
    ];

    public static function all(): array
    {
        $rows = Cache::remember(self::KEY, 300, fn () => DB::table('tv_settings')->pluck('value', 'key')->map(fn ($v) => json_decode((string) $v, true))->all());

        return array_replace(self::DEFAULTS, array_intersect_key($rows, self::DEFAULTS));
    }

    public static function get(string $key): mixed
    {
        return self::all()[$key];
    }

    public static function save(array $values): void
    {
        $rows = [];
        foreach (array_intersect_key($values, self::DEFAULTS) as $k => $v) {
            $rows[] = ['key' => $k, 'value' => json_encode($v, JSON_UNESCAPED_UNICODE), 'created_at' => now(), 'updated_at' => now()];
        }
        $rows && DB::table('tv_settings')->upsert($rows, ['key'], ['value', 'updated_at']);
        Cache::forget(self::KEY);
    }

    public static function tz(): string
    {
        return (string) self::get('timezone');
    }

    public static function today(): string
    {
        return Carbon::now(self::tz())->format('Y-m-d');
    }

    /** Horário escrito no painel (hora da emissora) → UTC. */
    public static function toUtc(?string $local): ?Carbon
    {
        return $local ? Carbon::parse($local, self::tz())->utc() : null;
    }

    /** UTC → valor do campo datetime-local do painel. */
    public static function toLocal(?Carbon $at): ?string
    {
        return $at?->copy()->tz(self::tz())->format('Y-m-d\TH:i');
    }

    /** Início do dia da emissora em UTC. */
    public static function dayStart(string $ymd): Carbon
    {
        return Carbon::createFromFormat('Y-m-d', $ymd, self::tz())->startOfDay()->utc();
    }
}

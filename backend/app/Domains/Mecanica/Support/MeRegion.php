<?php

namespace App\Domains\Mecanica\Support;

use Illuminate\Support\Facades\DB;

/** Cidades em destaque. Outras cidades e estados entram sozinhos quando têm oficina aprovada, ou pelo painel. */
final class MeRegion
{
    private const INITIAL = ['luziania-go', 'cidade-ocidental-go', 'valparaiso-de-goias-go', 'novo-gama-go'];

    /** Fuso horário pelo estado (sem horário de verão). O padrão vale para os estados no horário de Brasília. */
    private const TIMEZONES = ['AC' => 'America/Rio_Branco', 'AM' => 'America/Manaus', 'RR' => 'America/Boa_Vista', 'RO' => 'America/Porto_Velho', 'MT' => 'America/Cuiaba', 'MS' => 'America/Campo_Grande'];

    /** Liga as cidades iniciais. Não mexe no que a equipe já alterou. */
    public static function install(): void
    {
        $ids = DB::table('municipalities')->whereIn('slug', self::INITIAL)->pluck('id', 'slug');
        foreach (self::INITIAL as $i => $slug) {
            if (isset($ids[$slug])) {
                DB::table('me_cities')->insertOrIgnore(['municipality_id' => $ids[$slug], 'active' => true, 'position' => $i + 1, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public static function timezone(?string $uf): string
    {
        return self::TIMEZONES[$uf] ?? 'America/Sao_Paulo';
    }
}

<?php

namespace App\Domains\Delivery\Support;

use App\Domains\Mecanica\Support\MeRegion;
use Illuminate\Support\Facades\DB;

/** Cidades iniciais. Depois da instalação, cidade nova entra só pelo painel. */
final class DlRegion
{
    private const INITIAL = ['luziania-go', 'cidade-ocidental-go', 'valparaiso-de-goias-go', 'novo-gama-go'];

    /** Não mexe no que a equipe já alterou. */
    public static function install(): void
    {
        $ids = DB::table('municipalities')->whereIn('slug', self::INITIAL)->pluck('id', 'slug');
        foreach (self::INITIAL as $i => $slug) {
            if (isset($ids[$slug])) {
                DB::table('dl_cities')->insertOrIgnore(['municipality_id' => $ids[$slug], 'active' => true, 'courier_network' => false, 'position' => $i + 1, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public static function timezone(?string $uf): string
    {
        return MeRegion::timezone($uf);
    }
}

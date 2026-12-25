<?php

namespace App\Domains\Botecos\Support;

use App\Domains\Botecos\Models\City;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Região atendida (ADR-101): Estado → Município → Bairro → Estabelecimento. Cidade nova entra pelo painel. */
final class BtRegion
{
    /** Editoria do portal de notícias usada pelas páginas das cidades. */
    public const NEWS_CATEGORY = 'gastronomia';

    /** Primeiras cidades: município => [endereço da página, nome curto]. */
    private const INITIAL = ['luziania-go' => ['luziania', 'Luziânia'], 'cidade-ocidental-go' => ['cidade-ocidental', 'Cidade Ocidental'],
        'valparaiso-de-goias-go' => ['valparaiso-de-goias', 'Valparaíso'], 'novo-gama-go' => ['novo-gama', 'Novo Gama']];

    /** Endereços que o site já usa e uma cidade não pode ocupar (o Nginx repete esta lista). */
    public const RESERVED = ['estabelecimentos', 'estabelecimento', 'categoria', 'mapa', 'concurso', 'certificado', 'cadastrar', 'auth', 'painel', 'jurado', 'assets'];

    /** Liga as quatro cidades iniciais. Não mexe no que a equipe já alterou. */
    public static function install(): void
    {
        $ids = DB::table('municipalities')->whereIn('slug', array_keys(self::INITIAL))->pluck('id', 'slug');
        $i = 0;
        foreach (self::INITIAL as $key => [$slug, $name]) {
            $i++;
            if (isset($ids[$key])) {
                DB::table('bt_cities')->insertOrIgnore(['municipality_id' => $ids[$key], 'slug' => $slug, 'name' => $name, 'active' => true, 'position' => $i, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    /** @return Collection<int, City> */
    public static function active(): Collection
    {
        return City::with('municipality:id,name,uf,center_lat,center_lng')->where('active', true)->orderBy('position')->orderBy('id')->get();
    }

    /** @return int[] municípios que aceitam cadastro */
    public static function ids(): array
    {
        return City::where('active', true)->orderBy('position')->pluck('municipality_id')->all();
    }

    public static function card(City $c): array
    {
        return ['id' => $c->municipality_id, 'slug' => $c->slug, 'name' => $c->name, 'full_name' => $c->municipality?->name, 'uf' => $c->municipality?->uf,
            'center' => $c->municipality?->center_lat !== null ? [(float) $c->municipality->center_lat, (float) $c->municipality->center_lng] : null];
    }
}

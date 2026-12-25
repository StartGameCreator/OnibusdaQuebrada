<?php

namespace App\Domains\Carangos\Support;

use Illuminate\Support\Str;

/**
 * A FIPE lista versões ("COMPASS LIMITED 2.0 4x2 Flex 16V Aut."), não modelos. Aqui elas viram
 * modelo ("Compass") + versão ("LIMITED 2.0 4x2 Flex 16V Aut."). Só separa e arruma o texto da
 * FIPE: nenhum modelo é criado aqui.
 */
final class VehicleModels
{
    /** Nome da marca no portal => nomes na FIPE, quando são diferentes (tudo em slug). */
    private const BRANDS = [
        'chevrolet' => ['gm-chevrolet', 'chevrolet'], 'volkswagen' => ['vw-volkswagen', 'volkswagen'], 'kia' => ['kia-motors'],
        'caoa-chery' => ['caoa-chery', 'caoa-cherychery'],
    ];

    /** Abreviações da FIPE no começo do nome. */
    private const REWRITE = [
        '/^(New )?Range(\.R\.|[\/ ]Range Rover| Rover| R\.) ?/iu' => 'Range Rover ',
        '/^Range Rover EVO(que|q\.|\.)?(?=[ .]|$)/iu' => 'Range Rover Evoque', '/^Range Rover (Sport|Sp\.) ?/iu' => 'Range Rover Sport ', '/^Range Rover (Velar|VE\.) ?/iu' => 'Range Rover Velar ',
        '/^Defe?\. /u' => 'Defender ', '/^Disc(ov)?\. ?/u' => 'Discovery ', '/^Discovery Sp\. /u' => 'Discovery Sport ', '/^Discovery(\d)/u' => 'Discovery $1',
        '/^Band\.(Jipe|Picape)?/u' => 'Bandeirante $1', '/^Ka\+/u' => 'Ka Sedan', '/^ONIX (SED\w*\.?) Plus/iu' => 'Onix Plus',
    ];

    /** Modelos de duas ou mais palavras. "*" = a palavra seguinte faz parte do nome. */
    private const PHRASES = [
        'range rover evoque', 'range rover sport', 'range rover velar', 'range rover', 'discovery sport', 'discovery 3', 'discovery 4', 'grand c4 picasso', 'grand santa *', 'grand *', 'santa *', 'land cruiser', 'new *', 'space *', 'crown *', 'club *', 'del *',
        'song *', 'yuan *', 'haval *', 'ora *', 'poer *', 'tank *', 'wey *', 'sealion *', 'atto *', 'classe *', 'xc *', 'super *', 'dolphin mini', 'dolphin plus',
        'corolla cross', 'yaris cross', 'eclipse cross', 'bronco sport', 'onix plus', 'hilux sw4', 'palio weekend', 'uno mille', 'sandero stepway', 'xsara picasso', 'logan stepway',
        'pajero sport', 'pajero tr4', 'pajero full', 'pajero dakar', 'pajero io', 'c4 cactus', 'c4 lounge', 'c4 pallas', 'c4 picasso', 'ioniq 5', 'ka sedan', 'rs q3', 'rs q8', 'rs e-tron',
        'gold wing', 'continental gt', 'speed triple', 'speed twin', 'street twin', 'street cup', 'street triple', 'street scrambler', 'street glide', 'street bob', 'fat boy', 'fat bob', 'road king', 'road glide',
        'low rider', 'electra glide', 'night rod', 'night train', 'pan america', 'wide glide', 'desert x', 'master ride', 'chopper road', 'maxi *', 'lets *',
    ];

    /** Apelido que faz parte do nome da moto: "NXR 160 Bros", "CB 300F Twister", "R 1250 GS". */
    private const MOTO_NAMES = ['bros', 'biz', 'dream', 'tornado', 'twister', 'lander', 'tenere', 'crosser', 'fazer', 'hornet', 'sahara', 'falcon', 'virago', 'shadow', 'transalp', 'burgman', 'v-strom', 'hayabusa', 'africa', 'gs', 'rr', 'xr', 'rt'];

    /** Siglas com 4 letras ou mais, e nomes curtos que não são sigla. */
    private const KEEP = ['NMAX', 'XMAX', 'TMAX', 'ADXTG', 'TTRS'];

    private const SHORT = ['BIZ', 'POP', 'TAN', 'UNO', 'FIT', 'GOL', 'FOX', 'JOY', 'ROD', 'CUP', 'JET', 'SUN', 'NEO', 'KA', 'FAT', 'BOY', 'BOB', 'LOW', 'NEW', 'DEL', 'REY', 'PAN', 'FE', 'ORA', 'RIO'];

    private static function key(string $s): string
    {
        return mb_strtolower(Str::ascii($s));
    }

    /**
     * Códigos da marca na FIPE (vazio se a FIPE não tiver a marca).
     *
     * @param  list<array{code: string, name: string}>  $fipeBrands
     * @return list<string>
     */
    public static function brandCodes(string $slug, array $fipeBrands): array
    {
        $names = self::BRANDS[$slug] ?? [$slug];

        return array_values(array_column(array_filter($fipeBrands, fn ($b) => in_array(Str::slug($b['name']), $names, true)), 'code'));
    }

    /**
     * @param  list<array{code: string, name: string, brand: string}>  $rows
     * @return list<array{name: string, versions: list<array{code: string, brand: string, name: string}>}>
     */
    public static function group(string $type, array $rows): array
    {
        $groups = [];
        foreach ($rows as $r) {
            [$model, $version] = self::split($type, $r['name']);
            if ($model === '') {
                continue;
            }
            $k = self::key($model);
            // "UNO" e "Uno" são o mesmo modelo: fica a grafia com minúsculas
            if (! isset($groups[$k]) || ($groups[$k]['name'] === mb_strtoupper($groups[$k]['name']) && $model !== mb_strtoupper($model))) {
                $groups[$k]['name'] = $model;
            }
            $groups[$k]['versions'][] = ['code' => $r['code'], 'brand' => $r['brand'], 'name' => $version ?: trim($r['name']), 'full' => trim(preg_replace('/\s+/u', ' ', $r['name']))];
        }
        foreach ($groups as &$g) {
            $times = array_count_values(array_map(fn ($v) => self::key($v['name']), $g['versions']));
            // O anúncio guarda o texto da versão: dois iguais no mesmo modelo levam o nome inteiro da FIPE
            $g['versions'] = array_map(fn ($v) => ['code' => $v['code'], 'brand' => $v['brand'], 'name' => $times[self::key($v['name'])] > 1 ? $v['full'] : $v['name']], $g['versions']);
            usort($g['versions'], fn ($a, $b) => strnatcasecmp($a['name'], $b['name']));
        }
        unset($g);
        $groups = array_values($groups);
        usort($groups, fn ($a, $b) => strnatcasecmp(Str::ascii($a['name']), Str::ascii($b['name'])));

        return $groups;
    }

    /** @return array{0: string, 1: string} modelo e versão */
    public static function split(string $type, string $name): array
    {
        $name = preg_replace(array_keys(self::REWRITE), array_values(self::REWRITE), trim($name));
        $words = preg_split('/\s+/u', trim($name));
        $n = self::length($type, $words);
        $model = array_slice($words, 0, $n);
        // "318i/iA" e "320iA" são o 318i e o 320i; "150/DLX" é o 150
        $model = array_map(fn ($w) => rtrim(preg_replace('~(?<=.)/.*$~u', '', $w), '.,'), $model);
        $model[0] = preg_replace('/^(\d{3}\w*?i)(L?)A$/u', '$1$2', $model[0]);
        if ($type === 'motorcycle' && $n > 1) {
            $model[1] = preg_replace('/^(\d+)cc$/iu', '$1', $model[1]);
        }

        return [implode(' ', array_map(self::word(...), $model)), implode(' ', array_slice($words, $n))];
    }

    /** Quantas palavras do começo são o nome do modelo. */
    private static function length(string $type, array $words): int
    {
        $keys = array_map(self::key(...), $words);
        foreach (self::PHRASES as $phrase) {
            $p = explode(' ', $phrase);
            if (count($words) < count($p)) {
                continue;
            }
            foreach ($p as $i => $w) {
                if ($w !== '*' && rtrim($keys[$i], './') !== $w) {
                    continue 2;
                }
            }
            if ($type !== 'motorcycle' || end($p) !== '*' || ! isset($keys[2]) || ! preg_match('/^\d+$/', $keys[2])) {
                return count($p);
            }

            return 3;   // "Super Meteor 650"
        }
        $second = $keys[1] ?? '';
        if (in_array($keys[0], ['tiggo', 'arrizo'], true) && preg_match('/^\d\w?$/', $second)) {
            return 2;
        }
        $number = $type === 'motorcycle' ? preg_match('/^\d{2,4}[a-z]{0,3}\d?([\/-].*)?$/', $second) && ! preg_match('/\d/', $keys[0])
            : $type === 'truck' && preg_match('/^\d{3,5}[a-z]?$/', $second) && ! preg_match('/\d/', $keys[0]);
        if (! $number) {
            return 1;
        }

        return $type === 'motorcycle' && in_array(preg_replace('~/.*$~', '', $keys[2] ?? ''), self::MOTO_NAMES, true) ? 3 : 2;
    }

    /** "COMPASS" => "Compass"; siglas ("ASX", "HB20S", "CR-V") ficam como estão. */
    private static function word(string $w): string
    {
        return implode('-', array_map(fn ($p) => in_array($p, self::SHORT, true) || (preg_match('/^\p{Lu}{4,}!?$/u', $p) && ! in_array($p, self::KEEP, true))
            ? mb_convert_case($p, MB_CASE_TITLE) : $p, explode('-', $w)));
    }
}

<?php

namespace App\Domains\Marcenaria\Engine;

/**
 * Interpretação da narrativa do cliente por REGRAS (sem IA, sem custo, determinística).
 * Só extrai o que está escrito: toda medida guarda o trecho de origem ("evidence"); número sem unidade não vira
 * medida — vira pergunta. A IA (GeminiInterpreter) só complementa e passa pela mesma trava (numberAppearsIn).
 */
final class NarrativeInterpreter
{
    /** palavra-chave (sem acento) => [categoria, modelo do motor] */
    private const TYPES = [
        'guarda-roupa' => ['guarda_roupa', 'wardrobe'], 'guarda roupa' => ['guarda_roupa', 'wardrobe'], 'guarda-roupas' => ['guarda_roupa', 'wardrobe'], 'roupeiro' => ['guarda_roupa', 'wardrobe'],
        'closet' => ['closet', 'wardrobe'], 'armario aereo' => ['aereo', 'wall_cabinet'], 'aereo' => ['aereo', 'wall_cabinet'], 'armario de parede' => ['aereo', 'wall_cabinet'],
        'balcao' => ['balcao', 'base_cabinet'], 'gabinete' => ['gabinete_banheiro', 'base_cabinet'], 'gaveteiro' => ['balcao', 'base_cabinet'], 'armario de pia' => ['balcao', 'base_cabinet'],
        'cozinha' => ['cozinha', 'base_cabinet'], 'estante' => ['estante', 'bookcase'], 'nicho' => ['nicho', 'bookcase'], 'livros' => ['estante', 'bookcase'], 'prateleiras' => ['estante', 'bookcase'],
        'painel de tv' => ['painel_tv', null], 'painel' => ['painel_tv', null], 'rack' => ['rack', null], 'escrivaninha' => ['escrivaninha', null], 'mesa' => ['mesa', null],
        'comoda' => ['comoda', null], 'sapateira' => ['sapateira', null], 'criado-mudo' => ['criado_mudo', null], 'criado mudo' => ['criado_mudo', null], 'bancada' => ['bancada', null],
    ];

    private const ROOMS = ['cozinha', 'quarto', 'suite', 'sala', 'banheiro', 'lavabo', 'escritorio', 'home office', 'lavanderia', 'area de servico', 'varanda', 'loja', 'closet'];

    private const COUNT_WORDS = ['um' => 1, 'uma' => 1, 'dois' => 2, 'duas' => 2, 'tres' => 3, 'quatro' => 4, 'cinco' => 5, 'seis' => 6, 'sete' => 7, 'oito' => 8];

    private const COUNTED = ['porta' => 'doors', 'gaveta' => 'drawers', 'prateleira' => 'shelves', 'vao' => 'bays', 'vaos' => 'bays', 'divisao' => 'bays', 'divisoes' => 'bays', 'coluna' => 'columns', 'nicho' => 'niches'];

    private const FINISHES = ['branco', 'preto', 'cinza', 'grafite', 'off white', 'off-white', 'fendi', 'bege', 'freijo', 'carvalho', 'nogueira', 'amadeirado', 'louro', 'tauari', 'verde', 'azul', 'rosa', 'fosco', 'brilho', 'laca'];

    private const MATERIALS = ['mdf' => 'mdf', 'mdp' => 'mdp', 'compensado' => 'compensado', 'madeira macica' => 'macica', 'osb' => 'osb', 'vidro' => 'vidro', 'espelho' => 'espelho'];

    private const FEATURES = ['cabideiro', 'maleiro', 'espelho', 'puxador cava', 'puxador perfil', 'sem puxador', 'corredica oculta', 'amortecedor', 'fechamento suave', 'led', 'iluminacao', 'porta de correr', 'portas de correr', 'sapateira', 'gaveta interna', 'pes', 'rodape', 'tampo de granito', 'cooktop', 'forno', 'micro-ondas', 'geladeira', 'pia'];

    /** Rótulos de medida (sem acento) => chave */
    private const DIM_LABELS = ['largura' => 'width', 'comprimento' => 'width', 'altura' => 'height', 'alto' => 'height', 'profundidade' => 'depth', 'fundo' => 'depth', 'parede' => 'wall_width', 'pe-direito' => 'ceiling_height', 'pe direito' => 'ceiling_height'];

    public function interpret(string $text): array
    {
        $text = mb_substr(trim($text), 0, 6000);
        $plain = self::fold($text);
        $req = [];
        $questions = [];
        $add = function (string $key, $value, ?string $unit, float $conf, string $evidence, ?string $notes = null) use (&$req) {
            foreach ($req as $r) {
                if ($r['key'] === $key && $r['value'] === $value) {
                    return;
                }
            }
            $req[] = ['key' => $key, 'value' => $value, 'unit' => $unit, 'origin' => 'customer_text', 'confidence' => $conf, 'evidence' => mb_substr($evidence, 0, 120), 'validation' => 'pending', 'notes' => $notes];
        };

        // Tipo de móvel (o termo mais específico vence: chaves maiores primeiro)
        $types = self::TYPES;
        uksort($types, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));
        $foundTypes = [];
        foreach ($types as $kw => [$cat, $tpl]) {
            if (preg_match('/\b'.preg_quote($kw, '/').'\b/u', $plain, $m, PREG_OFFSET_CAPTURE) && ! isset($foundTypes[$cat])) {
                $overlap = false;
                foreach ($foundTypes as $f) {
                    if ($m[0][1] >= $f['pos'] && $m[0][1] < $f['pos'] + $f['len']) {
                        $overlap = true;
                    }
                }
                if (! $overlap) {
                    $foundTypes[$cat] = ['pos' => $m[0][1], 'len' => strlen($kw), 'template' => $tpl, 'kw' => $kw];
                }
            }
        }
        uasort($foundTypes, fn ($a, $b) => $a['pos'] <=> $b['pos']);
        foreach ($foundTypes as $cat => $f) {
            $add('furniture_type', $cat, null, 0.9, $f['kw']);
        }

        foreach (self::ROOMS as $room) {
            if (preg_match('/\b'.preg_quote($room, '/').'\b/u', $plain)) {
                $add('environment', $room, null, 0.8, $room);
            }
        }

        // Medidas com rótulo: "largura de 1,80 m", "altura 240 cm", "parede de 3 metros"
        $num = '(\d+(?:[.,]\d+)?)';
        $unit = '(mm|milimetros?|cm|centimetros?|m|metros?)(?![a-z])';
        $unitOpt = "(?:{$unit})?";
        $labels = implode('|', array_map(fn ($l) => preg_quote($l, '/'), array_keys(self::DIM_LABELS)));
        $taken = [];
        if (preg_match_all("/\\b({$labels})\\b(?:\\s+(?:de|com|total|livre|do|da))*\\s*:?\\s*{$num}\\s*{$unitOpt}/u", $plain, $mm, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($mm as $m) {
                $key = self::DIM_LABELS[$m[1][0]];
                $raw = $m[2][0];
                $u = $m[3][0] ?? '';
                $taken[] = [$m[2][1], $m[2][1] + strlen($raw)];
                if ($u === '') {
                    $questions[] = "A medida \"{$m[0][0]}\" está em centímetros ou metros?";

                    continue;
                }
                $add($key, self::toMm($raw, $u), 'mm', 0.85, $m[0][0]);
            }
        }

        // Medidas no formato A x B (x C): assume largura × altura × profundidade (pede confirmação)
        if (preg_match_all("/{$num}\\s*{$unitOpt}\\s*[x×]\\s*{$num}\\s*{$unitOpt}(?:\\s*[x×]\\s*{$num}\\s*{$unitOpt})?/u", $plain, $mm, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($mm as $m) {
                $units = array_values(array_filter([$m[2][0] ?? '', $m[4][0] ?? '', $m[6][0] ?? '']));
                $u = end($units) ?: '';
                if ($u === '') {
                    $questions[] = "As medidas \"{$m[0][0]}\" estão em centímetros ou metros? E a ordem é largura × altura × profundidade?";

                    continue;
                }
                $vals = [$m[1][0], $m[3][0]];
                if (isset($m[5]) && $m[5][0] !== '') {
                    $vals[] = $m[5][0];
                }
                $keys = ['width', 'height', 'depth'];
                foreach ($vals as $i => $v) {
                    $add($keys[$i], self::toMm($v, $u), 'mm', 0.6, $m[0][0], 'Ordem assumida: largura × altura × profundidade. Confirme.');
                }
            }
        }

        // Números com unidade sem rótulo (ex.: "tenho 2,60 m") — viram pergunta, não medida
        if (preg_match_all("/{$num}\\s*{$unit}/u", $plain, $mm, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($mm as $m) {
                $used = false;
                foreach ($req as $r) {
                    if ($r['unit'] === 'mm' && str_contains(self::fold($r['evidence']), $m[0][0])) {
                        $used = true;
                    }
                }
                if (! $used) {
                    $questions[] = "A que se refere a medida \"{$m[0][0]}\" (largura, altura, profundidade ou parede)?";
                }
            }
        }

        // Quantidades: "3 portas", "duas gavetas"
        $words = implode('|', array_keys(self::COUNT_WORDS));
        $things = implode('|', array_map(fn ($t) => preg_quote($t, '/'), array_keys(self::COUNTED)));
        if (preg_match_all("/\\b(\\d{1,2}|{$words})\\s+({$things})s?\\b/u", $plain, $mm, PREG_SET_ORDER)) {
            foreach ($mm as $m) {
                $n = ctype_digit($m[1]) ? (int) $m[1] : self::COUNT_WORDS[$m[1]];
                $add(self::COUNTED[$m[2]], $n, null, 0.85, $m[0]);
            }
        }

        foreach (self::FINISHES as $f) {
            if (preg_match('/\b'.preg_quote($f, '/').'\b/u', $plain)) {
                $add('finish', $f, null, 0.75, $f);
            }
        }
        foreach (self::MATERIALS as $kw => $mat) {
            if (preg_match('/\b'.preg_quote($kw, '/').'\b/u', $plain)) {
                $add('material', $mat, null, 0.8, $kw);
            }
        }
        foreach (self::FEATURES as $f) {
            if (preg_match('/\b'.preg_quote($f, '/').'\b/u', $plain)) {
                $add('feature', $f, null, 0.75, $f);
            }
        }

        // Sugestão de módulo: só com o que foi extraído; o que faltar vira pergunta
        $suggest = [];
        $dims = [];
        foreach ($req as $r) {
            if (in_array($r['key'], ['width', 'height', 'depth'], true) && ! isset($dims[$r['key']])) {
                $dims[$r['key']] = $r['value'];
            }
        }
        $counts = [];
        foreach ($req as $r) {
            if (in_array($r['key'], ['doors', 'drawers', 'shelves', 'bays', 'columns'], true) && ! isset($counts[$r['key']])) {
                $counts[$r['key']] = $r['value'];
            }
        }
        $first = null;
        foreach ($foundTypes as $f) {
            if ($f['template']) {
                $first = $f['template'];
                break;
            }
        }
        if ($first) {
            $params = $dims;
            $map = ['base_cabinet' => ['doors', 'drawers', 'shelves'], 'wall_cabinet' => ['doors', 'shelves'], 'wardrobe' => ['bays'], 'bookcase' => ['columns']];
            foreach ($map[$first] as $k) {
                if (isset($counts[$k])) {
                    $params[$k] = $counts[$k];
                }
            }
            if ($first === 'wardrobe' && isset($counts['doors']) && ! isset($params['bays'])) {
                $params['bays'] = max(1, min(6, $counts['doors']));
                $params['doors_per_bay'] = 1;
            }
            $missing = array_values(array_diff(['width', 'height', 'depth'], array_keys($dims)));
            $labels = ['width' => 'largura', 'height' => 'altura', 'depth' => 'profundidade'];
            foreach ($missing as $k) {
                $questions[] = 'Qual a '.$labels[$k].' do móvel?';
            }
            $suggest[] = ['template' => $first, 'params' => $params, 'missing' => $missing];
        } elseif ($foundTypes) {
            $questions[] = 'Este tipo de móvel ainda não tem modelo paramétrico: o projetista monta com módulos genéricos.';
        } else {
            $questions[] = 'Que móvel você quer (guarda-roupa, cozinha, aéreo, estante…)?';
        }
        if (! array_filter($req, fn ($r) => $r['key'] === 'finish')) {
            $questions[] = 'Qual cor ou padrão de acabamento você prefere?';
        }

        return ['requirements' => $req, 'suggested_modules' => $suggest, 'questions' => array_values(array_unique($questions)), 'engine' => 'rules'];
    }

    /** Trava anti-invenção: a medida (mm) precisa sair de um número escrito no texto (em mm, cm ou m). */
    public static function numberAppearsIn(int $mm, string $text): bool
    {
        if (! preg_match_all('/\d+(?:[.,]\d+)?/', $text, $m)) {
            return false;
        }
        foreach ($m[0] as $raw) {
            $n = (float) str_replace(',', '.', $raw);
            foreach ([1, 10, 1000] as $f) {
                if ((int) round($n * $f) === $mm) {
                    return true;
                }
            }
        }

        return false;
    }

    public static function toMm(string $raw, string $unit): int
    {
        $n = (float) str_replace(',', '.', $raw);
        $f = match (true) {
            str_starts_with($unit, 'mm') || str_starts_with($unit, 'mil') => 1,
            str_starts_with($unit, 'c') => 10,
            default => 1000,
        };

        return (int) round($n * $f);
    }

    public static function fold(string $s): string
    {
        $s = mb_strtolower($s);
        $s = strtr($s, ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ü' => 'u', 'ç' => 'c']);

        return $s;
    }
}

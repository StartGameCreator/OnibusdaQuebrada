<?php

use App\Domains\Marcenaria\Services\MarcenariaAi;

/** Trava da resposta da IA: o que não está no texto do cliente não vira requisito. */
$text = 'Quero um guarda-roupa de 2,10 m de largura, com portas de correr, cor freijó. Não sei a altura.';

return [
    'ia_medida_inventada_descartada' => function () use ($text) {
        $g = MarcenariaAi::guard(['requirements' => [
            ['key' => 'width', 'value_text' => '2,10 m', 'value_mm' => 2100, 'confidence' => 0.95, 'evidence' => '2,10 m de largura'],
            ['key' => 'height', 'value_text' => '2,60 m', 'value_mm' => 2600, 'confidence' => 0.7, 'evidence' => 'Não sei a altura'],
            ['key' => 'depth', 'value_text' => '60 cm', 'value_mm' => 600, 'confidence' => 0.6, 'evidence' => 'profundidade padrão de 60 cm'],
            ['key' => 'finish', 'value_text' => 'freijó', 'confidence' => 0.9, 'evidence' => 'cor freijó'],
            ['key' => 'senha', 'value_text' => 'x', 'confidence' => 1, 'evidence' => 'guarda-roupa'],
        ], 'questions' => ['Qual a altura do teto?']], $text);
        $f = [];
        $keys = array_column($g['requirements'], 'key');
        $keys === ['width', 'finish'] || $f[] = 'aceitos: '.json_encode($keys);
        count($g['discarded']) === 3 || $f[] = 'descartados: '.json_encode($g['discarded']);
        $g['requirements'][0]['confidence'] <= 0.8 || $f[] = 'confiança acima de 0,8';
        $g['requirements'][0]['origin'] === 'ai_inferred' || $f[] = 'origem';
        $g['questions'] === ['Qual a altura do teto?'] || $f[] = 'perguntas';

        return $f;
    },
    'ia_numero_trocado_descartado' => function () use ($text) {
        $g = MarcenariaAi::guard(['requirements' => [
            ['key' => 'width', 'value_text' => '2,01 m', 'value_mm' => 2010, 'confidence' => 0.9, 'evidence' => '2,10 m de largura'],
        ], 'questions' => []], $text);

        return $g['requirements'] === [] ? [] : ['aceitou medida diferente do trecho'];
    },
];

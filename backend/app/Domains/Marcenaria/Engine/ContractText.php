<?php

namespace App\Domains\Marcenaria\Engine;

/**
 * Texto de contrato (ADR-079, seção 15): troca {{campo}} pelos dados do pedido. Campo sem valor NÃO some em silêncio:
 * fica marcado como [[campo — preencher]] e é listado para a marcenaria completar antes de enviar. PHP puro.
 */
final class ContractText
{
    /** @return array{text: string, missing: list<string>, used: list<string>} */
    public static function render(string $body, array $vars): array
    {
        $missing = [];
        $used = [];
        $text = preg_replace_callback('/\{\{\s*([a-z0-9_.]+)\s*\}\}/i', function ($m) use ($vars, &$missing, &$used) {
            $k = strtolower($m[1]);
            $v = $vars[$k] ?? null;
            if ($v === null || (is_string($v) && trim($v) === '')) {
                $missing[] = $k;

                return "[[{$k} — preencher]]";
            }
            $used[] = $k;

            return is_array($v) ? implode("\n", array_map(fn ($x) => '- '.$x, $v)) : (string) $v;
        }, $body);

        return ['text' => $text, 'missing' => array_values(array_unique($missing)), 'used' => array_values(array_unique($used))];
    }

    /** Campos usados num modelo (para a tela mostrar o que o modelo espera). @return list<string> */
    public static function fields(string $body): array
    {
        preg_match_all('/\{\{\s*([a-z0-9_.]+)\s*\}\}/i', $body, $m);

        return array_values(array_unique(array_map('strtolower', $m[1])));
    }
}

<?php

namespace App\Domains\Marcenaria\Engine;

/**
 * Códigos de barras do PDV (ADR-074): EAN-13/EAN-8 e etiqueta de balança (EAN-13 começando com 2).
 * Etiqueta de balança: 2 + código do produto (PLU, 4 a 6 dígitos) + [dígitos de preenchimento] + valor (5 últimos antes do verificador)
 * — valor em gramas (modo peso) ou centavos (modo preço), conforme configurado na marcenaria para a balança dela.
 */
final class Barcode
{
    public static function checkDigit(string $body): int
    {
        $sum = 0;
        $len = strlen($body);
        for ($i = 0; $i < $len; $i++) {
            // da direita para a esquerda, posições ímpares (a partir do último dígito do corpo) pesam 3
            $sum += (int) $body[$len - 1 - $i] * ($i % 2 === 0 ? 3 : 1);
        }

        return (10 - $sum % 10) % 10;
    }

    public static function valid(string $code): bool
    {
        if (! preg_match('/^(\d{8}|\d{12}|\d{13}|\d{14})$/', $code)) {
            return false;
        }

        return self::checkDigit(substr($code, 0, -1)) === (int) substr($code, -1);
    }

    /**
     * Lê etiqueta de balança. Devolve null se não for etiqueta de balança válida.
     * $cfg = ['plu_digits' => 4|5|6, 'mode' => 'weight'|'price']
     */
    public static function scaleLabel(string $code, array $cfg): ?array
    {
        if (! preg_match('/^2\d{12}$/', $code) || ! self::valid($code)) {
            return null;
        }
        $plu = (int) ($cfg['plu_digits'] ?? 5);
        if ($plu < 4 || $plu > 6) {
            throw new EngineError('invalid_scale_config', 'O código do produto na etiqueta deve ter de 4 a 6 dígitos.');
        }
        $value = (int) substr($code, 7, 5);
        $out = ['plu' => substr($code, 1, $plu)];
        if (($cfg['mode'] ?? 'weight') === 'price') {
            $out['price_cents'] = $value;
        } else {
            $out['weight_g'] = $value;
        }

        return $out;
    }
}

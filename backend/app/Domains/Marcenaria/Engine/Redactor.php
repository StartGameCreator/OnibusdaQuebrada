<?php

namespace App\Domains\Marcenaria\Engine;

/**
 * LGPD (ADR-067): tira dados pessoais do texto antes de enviá-lo a um provedor de IA — e-mail, telefone, CPF, CNPJ,
 * CEP e número da casa depois de logradouro. Medidas (“2,40 m”, “180 cm”, “3 portas”) ficam intactas. PHP puro.
 */
final class Redactor
{
    public static function redact(string $text): array
    {
        $found = [];
        $rules = [
            'email' => '/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/u',
            'cnpj' => '/\b\d{2}\.?\d{3}\.?\d{3}\/?\d{4}-?\d{2}\b/u',
            'cpf' => '/\b\d{3}\.\d{3}\.\d{3}-\d{2}\b|\b\d{11}\b/u',
            'telefone' => '/(?:\+?55\s?)?(?:\(?\d{2}\)?[\s.-]?)?9?\d{4}[\s.-]\d{4}\b/u',
            'cep' => '/\b\d{5}-\d{3}\b/u',
            'endereco' => '/\b(rua|r\.|avenida|av\.?|travessa|alameda|quadra|qd\.?|conjunto|conj\.?|lote|lt\.?|casa|apto\.?|apartamento|bloco|bl\.?|n[ºo°]\.?|número|numero)\s+[\w-]*\d+[\w-]*/iu',
        ];
        foreach ($rules as $kind => $re) {
            $text = preg_replace_callback($re, function ($m) use ($kind, &$found) {
                $found[$kind] = ($found[$kind] ?? 0) + 1;
                if ($kind === 'endereco') {
                    return preg_replace('/[\w-]*\d+[\w-]*$/u', '[número]', $m[0]);
                }

                return '['.$kind.']';
            }, $text);
        }

        return ['text' => $text, 'removed' => $found];
    }
}

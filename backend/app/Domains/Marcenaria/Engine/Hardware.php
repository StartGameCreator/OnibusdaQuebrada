<?php

namespace App\Domains\Marcenaria\Engine;

/**
 * Ferragens genéricas que o motor sabe aplicar. A marcenaria liga cada chave a um item real do seu catálogo
 * (mc_hardware); sem isso, o projeto usa o item genérico da biblioteca central, marcado como "a definir".
 */
final class Hardware
{
    public const CATALOG = [
        'dobradica_35' => ['Dobradiça de caneco 35 mm (sobreposição total)', 'dobradica'],
        'corredica_telescopica' => ['Corrediça telescópica (par)', 'corredica'],
        'minifix' => ['Minifix 15 mm com tambor', 'minifix'],
        'cavilha_8x30' => ['Cavilha 8 × 30 mm', 'cavilha'],
        'suporte_prateleira' => ['Suporte de prateleira (pino 5 mm)', 'suporte_prateleira'],
        'pe_nivelador' => ['Pé nivelador', 'pe_nivelador'],
        'suporte_aereo' => ['Suporte para armário aéreo (par por módulo)', 'acessorio'],
        'tubo_cabideiro' => ['Tubo de cabideiro oblongo', 'acessorio'],
        'suporte_cabideiro' => ['Suporte de tubo de cabideiro', 'acessorio'],
        'parafuso_35x14' => ['Parafuso 3,5 × 14 mm (fundo)', 'parafuso'],
        'parafuso_4x40' => ['Parafuso 4 × 40 mm (caixa de gaveta)', 'parafuso'],
        'puxador' => ['Puxador (modelo a definir)', 'puxador'],
    ];

    public static function name(string $key): string
    {
        return self::CATALOG[$key][0] ?? $key;
    }

    public static function category(string $key): string
    {
        return self::CATALOG[$key][1] ?? 'acessorio';
    }
}

<?php

namespace App\Domains\Rides\Support;

/** Listas fixas do Motorista da Quebrada (ADR-059). */
final class RideCatalog
{
    /** Categorias: [nome, descrição, tipos de veículo aceitos, passageiros] */
    public const CATEGORIES = [
        'car' => ['Carro', 'Até 4 passageiros', ['car'], 4],
        'moto' => ['Moto', '1 passageiro, com capacete', ['moto'], 1],
        'delivery' => ['Entrega', 'Pacotes e encomendas, de moto ou carro', ['moto', 'car', 'utility'], 0],
        'xl' => ['Carro grande', 'Até 6 passageiros ou mais bagagem', ['car', 'van'], 6],
        'freight' => ['Frete e mudança', 'Utilitário, van ou caminhão, com ajudante opcional', ['utility', 'van', 'truck'], 0],
    ];

    public const VEHICLE_KINDS = ['car' => 'Carro', 'moto' => 'Moto', 'van' => 'Van', 'utility' => 'Utilitário (Fiorino, Saveiro…)', 'truck' => 'Caminhão'];

    public const DOCS = [
        'cnh' => 'CNH com EAR (Exerce Atividade Remunerada)',
        'crlv' => 'Documento do veículo (CRLV)',
        'criminal' => 'Certidão de antecedentes criminais',
        'selfie' => 'Selfie segurando a CNH',
    ];

    public const PAYMENTS = ['cash' => 'Dinheiro', 'pix' => 'Pix', 'card' => 'Cartão na maquininha do motorista'];

    public const CANCEL_REASONS_PASSENGER = ['Demorou muito', 'Mudei de ideia', 'Pedi errado', 'O motorista pediu para cancelar', 'Outro motivo'];

    public const CANCEL_REASONS_DRIVER = ['Passageiro não apareceu', 'Local inseguro ou de difícil acesso', 'Problema no veículo', 'Passageiro pediu para cancelar', 'Outro motivo'];

    public const RATING_TAGS_DRIVER = ['Direção segura', 'Carro limpo', 'Pontual', 'Educado(a)', 'Conhece bem o caminho', 'Cuidou da entrega'];

    public const RATING_TAGS_PASSENGER = ['Educado(a)', 'Pontual', 'Respeitou o veículo', 'Endereço certo'];

    /** Limites de sanidade da tabela do motorista (centavos) — evita erro de digitação, não define preço. */
    public const TARIFF_LIMITS = ['base_cents' => 100000, 'per_km_cents' => 5000, 'per_min_cents' => 1000, 'min_cents' => 300000, 'helper_cents' => 100000];

    public static function plate(string $p): ?string
    {
        $p = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $p) ?? '');

        // Antiga (ABC1234) ou Mercosul (ABC1D23)
        return preg_match('/^[A-Z]{3}\d[A-Z0-9]\d{2}$/', $p) ? $p : null;
    }

    public static function km(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * $r * asin(min(1, sqrt($a)));
    }

    /** Preço pela tabela: bandeirada + km + minuto (+ ajudantes), nunca abaixo do mínimo. Em centavos. */
    public static function price(array $t, int $meters, int $seconds, int $helpers = 0): int
    {
        $v = (int) $t['base_cents'] + (int) round($t['per_km_cents'] * $meters / 1000) + (int) round(($t['per_min_cents'] ?? 0) * $seconds / 60)
            + $helpers * (int) ($t['helper_cents'] ?? 0);

        return max((int) $t['min_cents'], $v);
    }
}

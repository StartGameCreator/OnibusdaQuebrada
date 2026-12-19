<?php

namespace App\Domains\Barbearia\Support;

/** Listas fixas do Barbeiros da Quebrada (rótulos e regras sem valor comercial). */
final class BbCatalog
{
    public const ROLES = ['owner' => 'Dono', 'manager' => 'Gerente', 'barber' => 'Barbeiro', 'reception' => 'Recepção'];

    public const PERMS = [
        'shop.edit' => ['owner', 'manager'],
        'team.manage' => ['owner', 'manager'],
        'agenda.all' => ['owner', 'manager', 'reception'],
        'agenda.own' => ['owner', 'manager', 'barber', 'reception'],
        'queue.manage' => ['owner', 'manager', 'barber', 'reception'],
        'cash.sell' => ['owner', 'manager', 'barber', 'reception'],
        'cash.manage' => ['owner', 'manager'],
        'clients.view' => ['owner', 'manager', 'reception'],
        'campaigns.manage' => ['owner', 'manager'],
        'reviews.reply' => ['owner', 'manager'],
        'payments.connect' => ['owner'],
    ];

    public const SERVICE_CATEGORIES = ['corte' => 'Corte', 'barba' => 'Barba', 'combo' => 'Combo', 'quimica' => 'Química e coloração',
        'estetica' => 'Estética', 'outro' => 'Outro'];

    public const REPORT_REASONS = ['ofensivo' => 'Ofensivo ou desrespeitoso', 'spam' => 'Propaganda ou golpe', 'nao_e_corte' => 'Não é um corte',
        'outro' => 'Outro motivo'];

    public const STYLE_TAGS = ['degrade', 'navalhado', 'social', 'americano', 'low-fade', 'mid-fade', 'high-fade', 'moicano', 'black-power', 'tranca',
        'nevou', 'luzes', 'pigmentacao', 'desenho', 'barba', 'bigode', 'infantil'];

    /** Distância em km entre dois pontos (haversine). */
    public static function km(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return round($r * 2 * atan2(sqrt($a), sqrt(1 - $a)), 1);
    }

    public static function money(int $cents): string
    {
        return 'R$ '.number_format($cents / 100, 2, ',', '.');
    }

    /** Texto do usuário sem HTML e com espaços normais. */
    public static function clean(?string $s, int $max): ?string
    {
        if ($s === null) {
            return null;
        }
        $s = trim(preg_replace('/[ \t]+/u', ' ', strip_tags($s)));
        $s = preg_replace("/\n{3,}/", "\n\n", $s);

        return $s === '' ? null : mb_substr($s, 0, $max);
    }

    public static function slug(string $name): string
    {
        $s = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name) ?: $name;
        $s = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '-', $s), '-'));

        return mb_substr($s !== '' ? $s : 'barbearia', 0, 60);
    }
}

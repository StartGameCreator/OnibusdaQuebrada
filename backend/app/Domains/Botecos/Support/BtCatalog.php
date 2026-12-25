<?php

namespace App\Domains\Botecos\Support;

use Illuminate\Support\Str;

/** Listas fixas do Botecos da Quebrada (rótulos e regras sem valor comercial). */
final class BtCatalog
{
    /** Quem faz o quê no painel administrativo (além do superadministrador, que faz tudo). */
    public const PERMS = [
        'places' => ['boteco_admin', 'moderator', 'boteco_coordinator'],   // aprovar, suspender, editar, tirar foto do ar
        'catalog' => ['boteco_admin'],                                // categorias, bairros e regiões
        'sponsors' => ['boteco_admin', 'commercial_manager'],         // patrocinadores, planos e destaques
        'contest' => ['boteco_admin'],                                // edições, jurados, visitas, notas, resultado e prêmios
        'visits' => ['boteco_admin', 'boteco_coordinator'],           // inscritos e agenda dos jurados, sem ver notas
        'region' => ['boteco_admin', 'commercial_manager', 'boteco_coordinator'],   // indicadores por município
        'team' => ['boteco_admin'],                                   // cidades atendidas e coordenadores
        'reports' => ['boteco_admin', 'commercial_manager'],
    ];

    /** Páginas do portal com visitas contadas (além das cidades e dos estabelecimentos). */
    public const PAGES = ['inicio' => 'Início', 'busca' => 'Busca', 'mapa' => 'Mapa', 'concurso' => 'Concurso'];

    public const PAYMENTS = ['dinheiro' => 'Dinheiro', 'pix' => 'Pix', 'debito' => 'Cartão de débito', 'credito' => 'Cartão de crédito', 'vale' => 'Vale-refeição'];

    public const PHOTO_KINDS = ['facade' => 'Fachada', 'ambience' => 'Ambiente', 'dish' => 'Pratos'];

    public const ICONS = ['beer', 'utensils', 'sandwich', 'hamburger', 'pizza', 'flame', 'soup', 'package', 'croissant', 'ice-cream', 'coffee', 'store', 'fish', 'wine', 'cake'];

    public const TIERS = ['master' => 'Patrocinador master', 'ouro' => 'Ouro', 'prata' => 'Prata', 'apoio' => 'Apoio'];

    public const PRIZE_KINDS = ['trafego' => 'Gestão de tráfego', 'campanha' => 'Campanha publicitária', 'reportagem' => 'Reportagem especial', 'redes' => 'Divulgação nas redes',
        'video' => 'Vídeo institucional', 'entrevista' => 'Entrevista', 'destaque' => 'Destaque no portal', 'patrocinador' => 'Prêmio de patrocinador', 'outro' => 'Outro'];

    public const STATUS = ['draft' => 'Rascunho', 'pending' => 'Em análise', 'published' => 'Publicado', 'rejected' => 'Precisa de ajuste', 'paused' => 'Pausado', 'suspended' => 'Suspenso'];

    /** Distância em km entre dois pontos (haversine). */
    public static function km(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 6371.0 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /** Texto do usuário sem HTML e com espaços normais. */
    public static function clean(?string $s, int $max): ?string
    {
        if ($s === null) {
            return null;
        }
        $s = trim((string) preg_replace('/[ \t]+/u', ' ', strip_tags($s)));
        $s = (string) preg_replace("/\n{3,}/", "\n\n", $s);

        return $s === '' ? null : mb_substr($s, 0, $max);
    }

    public static function slug(string $name, string $fallback = 'boteco'): string
    {
        return trim(substr(Str::slug($name), 0, 60), '-') ?: $fallback;
    }

    /** Código curto sem letras que se confundem. */
    public static function code(string $prefix): string
    {
        $abc = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $s = '';
        for ($i = 0; $i < 8; $i++) {
            $s .= $abc[random_int(0, strlen($abc) - 1)];
        }

        return "{$prefix}-{$s}";
    }
}

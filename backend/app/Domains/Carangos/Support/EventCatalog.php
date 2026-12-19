<?php

namespace App\Domains\Carangos\Support;

/** Listas fechadas e regras da Agenda dos Antigos. */
final class EventCatalog
{
    public const KINDS = ['meetup' => 'Encontro', 'exhibition' => 'Exposição', 'ride' => 'Passeio / comboio', 'fair' => 'Feira de peças e antigos', 'contest' => 'Concurso de originalidade', 'other' => 'Outro'];

    public const THEMES = [
        'cars' => 'Carros antigos', 'motorcycles' => 'Motos antigas', 'vw_air' => 'VW a ar (Fusca, Kombi, Brasília)', 'opala' => 'Opala e Caravan',
        'american' => 'Americanos', 'pickups' => 'Picapes e utilitários', 'hot_rod' => 'Hot rods e customizados', 'rebaixados' => 'Rebaixados e fixa',
        'trucks' => 'Caminhões antigos', 'military' => 'Militares', 'national' => 'Nacionais anos 70/80/90',
    ];

    public const WHEN = ['upcoming' => 'Próximos', 'weekend' => 'Este fim de semana', 'month' => 'Próximos 30 dias', 'past' => 'Já aconteceram'];

    public const REPORT_REASONS = ['fake' => 'Evento falso ou golpe', 'wrong_info' => 'Data ou local errado', 'cancelled' => 'Foi cancelado', 'illegal' => 'Racha / ilegal', 'offensive' => 'Ofensivo', 'other' => 'Outro'];

    /** Racha e "pega" em via pública são crime (CTB, art. 308): não se divulga aqui. */
    private const ILLEGAL = ['racha', 'rachas', 'pega na rua', 'pega de rua', 'arrancada na rua', 'arrancada de rua', 'corrida de rua', 'cavalo de pau na rua', 'fechar a pista', 'fechar a via'];

    public static function block(string ...$texts): ?array
    {
        $t = mb_strtolower(implode(' ', $texts));
        foreach (self::ILLEGAL as $w) {
            if (preg_match('/(?<![\p{L}\p{N}])'.preg_quote($w, '/').'(?![\p{L}\p{N}])/u', $t)) {
                return ['code' => 'illegal_event', 'message' => 'Racha, "pega" e manobra em via pública são crime e não são divulgados. Arrancada em autódromo ou área fechada e autorizada pode.'];
            }
        }
        if (preg_match('~https?://|www\.|wa\.me|bit\.ly~i', $t)) {
            return ['code' => 'link_in_text', 'message' => 'Coloque o link oficial só no campo "Site ou perfil do organizador".'];
        }

        return null;
    }
}

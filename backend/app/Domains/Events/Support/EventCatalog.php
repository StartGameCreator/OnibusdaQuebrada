<?php

namespace App\Domains\Events\Support;

/** Listas fixas do Eventos da Quebrada (ADR-056). */
final class EventCatalog
{
    public const GENRES = [
        'funk' => 'Funk', 'pagode' => 'Pagode', 'samba' => 'Samba', 'forro' => 'Forró', 'piseiro' => 'Piseiro', 'sertanejo' => 'Sertanejo', 'rap' => 'Rap / Hip-hop',
        'trap' => 'Trap', 'eletronica' => 'Eletrônica', 'reggae' => 'Reggae', 'rock' => 'Rock', 'brega' => 'Brega / Arrocha', 'axe' => 'Axé', 'gospel' => 'Gospel',
        'mpb' => 'MPB', 'baile' => 'Baile / Flashback', 'open_bar' => 'Open bar', 'show' => 'Show ao vivo', 'cultural' => 'Evento cultural', 'outro' => 'Outro',
    ];

    public const AGE = ['L' => 'Livre', '14' => '14 anos', '16' => '16 anos', '18' => '18 anos'];

    public const REMOVAL_REASONS = [
        'me_appears' => 'Eu apareço e não quero a foto publicada',
        'minor' => 'Aparece um menor de idade',
        'intimate' => 'Foto íntima ou constrangedora',
        'offensive' => 'Conteúdo ofensivo',
        'copyright' => 'A foto é minha (direito autoral)',
        'other' => 'Outro motivo',
    ];

    /** Venda de ingresso: só plataformas conhecidas (evita link de golpe no flyer). */
    public const TICKET_HOSTS = [
        'sympla.com.br', 'ingresse.com', 'eventim.com.br', 'ticket360.com.br', 'bilheteriadigital.com', 'shotgun.live', 'blueticket.com.br', 'ingressorapido.com.br',
        'ticketmaster.com.br', 'outgo.com.br', 'zigtickets.com.br', 'q2ingressos.com.br', 'furando.com.br', 'meaple.com.br', 'guicheweb.com.br', 'ingressonacional.com.br',
        'pensanoevento.com.br', 'eventbrite.com.br', 'eventbrite.com', 'totalacesso.com', 'clubedoingresso.com', 'ingressodigital.com', 'baladapp.com.br',
    ];

    public static function ticketUrl(?string $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return null;
        }
        $p = parse_url($url);
        if (! $p || strtolower($p['scheme'] ?? '') !== 'https' || empty($p['host']) || isset($p['user'])) {
            return null;
        }
        $host = strtolower(preg_replace('/^www\./', '', $p['host']) ?? '');
        foreach (self::TICKET_HOSTS as $h) {
            if ($host === $h || str_ends_with($host, '.'.$h)) {
                return $url;
            }
        }

        return null;
    }

    public static function instagram(?string $v): ?string
    {
        $v = trim((string) $v);
        if ($v === '') {
            return null;
        }
        if (preg_match('#instagram\.com/([A-Za-z0-9._]{1,30})#i', $v, $m)) {
            $v = $m[1];
        }
        $v = ltrim($v, '@');

        return preg_match('/^[A-Za-z0-9._]{1,30}$/', $v) ? $v : null;
    }
}

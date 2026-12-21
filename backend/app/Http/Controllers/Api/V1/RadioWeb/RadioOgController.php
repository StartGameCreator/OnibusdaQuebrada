<?php

namespace App\Http\Controllers\Api\V1\RadioWeb;

use App\Domains\Radio\Models\RadioStation;
use App\Domains\RadioChat\Models\RadioChatRoom;
use App\Http\Controllers\Controller;
use App\Support\Og\OgHtml;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * Prévia de compartilhamento do site radio.daquebrada.app.br (Open Graph e X/Twitter).
 * O site é montado no navegador e os robôs não executam JavaScript; o Nginx da rádio entrega a eles estas
 * páginas. Nunca leva "tocando agora" (a prévia fica em cache nas redes e ficaria velha) nem nada das
 * conversas das salas: só nome e descrição públicos da sala e a grade cadastrada no painel.
 */
class RadioOgController extends Controller
{
    private const NAME = 'Rádio da Quebrada';

    private const TAGLINE = 'Rádio da Quebrada — a voz da quebrada no ar';

    private const DESC = 'Rádio web da quebrada: música, salves, pedidos e salas de bate-papo ao vivo.';

    private const PAGES = [
        'programacao' => ['Programação', 'Confira a grade da Rádio da Quebrada, em horário de Brasília.'],
        'pedidos' => ['Peça sua música', 'Escolha a música e ela entra na fila da programação da Rádio da Quebrada.'],
        'salas' => ['Salas de bate-papo', 'Todo mundo conversa junto, sem mensagens privadas, com moderação. Chega mais na resenha da Rádio da Quebrada.'],
        'regras' => ['Regras das salas', 'Resenha boa é resenha segura: as regras das salas de bate-papo da Rádio da Quebrada.'],
        'privacidade' => ['Privacidade', 'Como a Rádio da Quebrada trata os seus dados.'],
    ];

    private function site(): string
    {
        return rtrim((string) config('onibus.radio_frontend_url'), '/');
    }

    /** GET /api/v1/radio-web/og/{page?} — início, programação, pedidos, salas, regras e privacidade. */
    public function page(?string $page = null): Response
    {
        if ($page === null || $page === '') {
            $station = RadioStation::where('is_active', true)->first(['name', 'description']);

            return $this->render([
                'type' => 'website',
                'title' => self::TAGLINE,
                'description' => $station?->description ? Str::limit(trim($station->description), 200) : null,
                'url' => $this->site().'/',
            ]);
        }
        if (! isset(self::PAGES[$page])) {
            return $this->render(['type' => 'website', 'title' => self::TAGLINE, 'url' => $this->site().'/'], 404);
        }
        [$title, $desc] = self::PAGES[$page];
        if ($page === 'programacao') {
            $names = RadioStation::where('is_active', true)->first()?->programs()
                ->pluck('name')->map(fn ($n) => trim((string) $n))->filter()->unique()->take(4)->values();
            if ($names && $names->isNotEmpty()) {
                $desc = 'Confira a grade da Rádio da Quebrada, em horário de Brasília: '.$names->implode(', ').'.';
            }
        }

        return $this->render([
            'type' => 'website',
            'title' => $title.' | '.self::NAME,
            'description' => Str::limit($desc, 200),
            'url' => $this->site().'/'.$page,
        ]);
    }

    /** GET /api/v1/radio-web/og/sala/{slug} — sala ativa: nome e descrição públicos (nunca mensagens nem apelidos). */
    public function room(string $slug): Response
    {
        $room = RadioChatRoom::where('slug', $slug)->where('is_active', true)->first(['slug', 'name', 'description']);
        if (! $room) {
            return $this->render(['type' => 'website', 'title' => 'Salas de bate-papo | '.self::NAME, 'url' => $this->site().'/salas'], 404);
        }

        return $this->render([
            'type' => 'website',
            'title' => 'Sala '.$room->name.' | '.self::NAME,
            'description' => $room->description
                ? Str::limit(trim($room->description), 160).' Bate-papo ao vivo da Rádio da Quebrada.'
                : 'Bate-papo ao vivo da Rádio da Quebrada: todo mundo conversa junto, sem mensagens privadas, com moderação.',
            'url' => $this->site().'/salas/'.$room->slug,
        ]);
    }

    private function render(array $m, int $status = 200): Response
    {
        return OgHtml::render(['name' => self::NAME, 'tagline' => self::TAGLINE, 'desc' => self::DESC, 'url' => $this->site()], $m, $status);
    }
}

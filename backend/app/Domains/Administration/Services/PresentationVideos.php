<?php

namespace App\Domains\Administration\Services;

use App\Domains\Administration\Models\SystemSetting;
use App\Domains\Learning\Services\CourseVideo;
use Illuminate\Support\Facades\DB;

/**
 * Vídeos da página de apresentação do site central (daquebrada.app.br/conheca, ADR-106).
 * Lista fechada de espaços; guarda só o código do vídeo no YouTube e a legenda dos depoimentos.
 */
final class PresentationVideos
{
    public const KEY = 'presentation_videos';

    /** espaço => [nome, onde aparece, duração sugerida, o que mostrar]. Só `historia-*` tem legenda. */
    public const SLOTS = [
        'abertura' => ['Conheça a Daquebrada', 'Topo da página', '1 min 30 s', 'O que é a Daquebrada, para quem é e o convite para criar a conta.'],
        'mobilidade' => ['Mobilidade', 'Seis áreas › Mobilidade', '1 min', 'Ônibus e Motorista na tela do celular.'],
        'informacao' => ['Informação', 'Seis áreas › Informação', '1 min', 'Notícias, Política e Rádio.'],
        'compra' => ['Compra e venda', 'Seis áreas › Compra e venda', '1 min', 'Lojas, Gambiras, Carangos e Imóveis.'],
        'trabalho' => ['Trabalho e serviços', 'Seis áreas › Trabalho e serviços', '1 min 15 s', 'Profissionais, Marceneiros, Barbeiros, Mecânicos e Cursos.'],
        'cultura' => ['Cultura e lazer', 'Seis áreas › Cultura e lazer', '1 min', 'TV, Cultura, Eventos e Botecos.'],
        'negocios' => ['Para o seu negócio', 'Seis áreas › Para o seu negócio', '1 min 30 s', 'Como o comerciante e o profissional aparecem e anunciam.'],
        'conta' => ['Uma conta para tudo', 'Como começar', '45 s', 'Gravação da tela: entrar com o Google e abrir um serviço já conectado.'],
        'historia-1' => ['História 1', 'Quem já usa', '1 min', 'Uma pessoa de verdade contando como usa, com autorização dela.'],
        'historia-2' => ['História 2', 'Quem já usa', '1 min', 'Uma pessoa de verdade contando como usa, com autorização dela.'],
        'historia-3' => ['História 3', 'Quem já usa', '1 min', 'Uma pessoa de verdade contando como usa, com autorização dela.'],
    ];

    public static function hasCaption(string $slot): bool
    {
        return str_starts_with($slot, 'historia-');
    }

    /** Código do YouTube a partir do link colado; null se não for um vídeo do YouTube. */
    public static function refFrom(string $url): ?string
    {
        $v = CourseVideo::parse($url);

        return $v && in_array($v['provider'], ['youtube', 'youtube_short'], true) ? $v['ref'] : null;
    }

    /** Só os espaços preenchidos: a página não mostra lugar vazio. */
    public function published(): array
    {
        $out = [];
        foreach (array_intersect_key($this->stored(), self::SLOTS) as $slot => $v) {
            $video = CourseVideo::toArray('youtube', $v['ref']);
            $out[$slot] = ['embed_url' => $video['embed_url'], 'watch_url' => $video['watch_url'], 'thumbnail_url' => $video['thumbnail_url'], 'caption' => $v['caption'] ?? null];
        }

        return $out;
    }

    public function describe(): array
    {
        $videos = $this->published();
        $out = [];
        foreach (self::SLOTS as $slot => [$label, $where, $length, $hint]) {
            $out[] = ['slot' => $slot, 'label' => $label, 'where' => $where, 'length' => $length, 'hint' => $hint, 'has_caption' => self::hasCaption($slot), 'video' => $videos[$slot] ?? null];
        }

        return $out;
    }

    /** Grava ou, com $ref nulo, tira o vídeo do espaço. */
    public function set(string $slot, ?string $ref, ?string $caption, int $userId): void
    {
        DB::transaction(function () use ($slot, $ref, $caption, $userId): void {
            $row = SystemSetting::query()->where('key', self::KEY)->lockForUpdate()->first() ?? new SystemSetting(['key' => self::KEY, 'is_public' => false]);
            $all = (array) ($row->value ?? []);
            if ($ref === null) {
                unset($all[$slot]);
            } else {
                $all[$slot] = array_filter(['ref' => $ref, 'caption' => self::hasCaption($slot) ? $caption : null]);
            }
            $row->fill(['value' => $all, 'updated_by' => $userId])->save();
        });
    }

    /** @return array<string, array{ref: string, caption?: string}> */
    private function stored(): array
    {
        return (array) SystemSetting::getValue(self::KEY, []);
    }
}

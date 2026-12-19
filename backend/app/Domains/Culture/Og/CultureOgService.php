<?php

namespace App\Domains\Culture\Og;

use App\Domains\Culture\Models\CultureMedia;
use App\Domains\Culture\Models\CultureProfile;
use App\Domains\Culture\Services\CultureResumeService;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Prévia de compartilhamento (Open Graph) da Cultura da Quebrada, pensada para Facebook e WhatsApp:
 * - imagem JPEG 1200×630 (WebP não é lido por todos os robôs), bem abaixo de 300 KB (limite prático do WhatsApp);
 * - og:image com largura, altura, tipo e texto alternativo; URL https absoluta e canônica;
 * - título até ~60 e descrição até ~155 caracteres (o que Facebook e WhatsApp mostram);
 * - o nome do arquivo muda quando o perfil muda, então a rede busca a imagem nova.
 */
class CultureOgService
{
    public function __construct(private readonly CultureResumeService $resume) {}

    private function disk()
    {
        return Storage::disk(config('onibus.realestate.photo_disk'));
    }

    public function site(): string
    {
        return rtrim((string) config('onibus.cultura_frontend_url'), '/');
    }

    public function fallbackImage(): array
    {
        return ['url' => $this->site().'/og-image.png', 'type' => 'image/png', 'width' => 1200, 'height' => 630, 'alt' => 'Cultura da Quebrada: rede da cultura independente'];
    }

    /** Dados que aparecem no cartão do perfil. */
    public function profileCard(CultureProfile $p): array
    {
        $c = $p->card();
        $n = $this->resume->counts($p->id);
        $plural = fn (int $q, string $one, string $many) => $q.' '.($q === 1 ? $one : $many);
        $chips = array_values(array_filter([
            $n['awards'] ? $plural($n['awards'], 'prêmio', 'prêmios') : null,
            $n['grants'] ? $plural($n['grants'], 'edital', 'editais') : null,
            $n['diplomas'] ? $plural($n['diplomas'], 'diploma', 'diplomas') : null,
            $n['certificates'] ? $plural($n['certificates'], 'certificado', 'certificados') : null,
            $n['activities'] ? $plural($n['activities'], 'atividade', 'atividades') : null,
        ]));
        $place = $p->region?->name && $p->municipality ? "{$p->region->name} · {$p->municipality->name} - {$p->municipality->uf}" : ($p->municipality ? "{$p->municipality->name} - {$p->municipality->uf}" : null);
        $tags = collect($c['tags'] ?? [])->pluck('label')->take(3)->implode(', ');

        return [
            'name' => $p->name, 'kicker' => $c['segment_label'], 'subtitle' => trim($c['kind_label'].($tags ? " · {$tags}" : '')), 'location' => $place,
            'chips' => $chips, 'highlight' => $p->hireable() ? 'Aceita show' : null, 'verified' => (bool) $p->verified_at,
            'host' => (string) parse_url($this->site(), PHP_URL_HOST), 'path' => "/@{$p->slug}", 'counts' => $n,
        ];
    }

    /** URL do cartão JPEG do perfil; gera na primeira vez e quando o perfil muda. */
    public function profileImage(CultureProfile $p): array
    {
        try {
            $d = $this->profileCard($p);
            $avatar = $p->avatar?->status === 'ready' ? $p->avatar : null;
            $key = substr(sha1(json_encode([$d, $avatar?->uuid, 'v1'])), 0, 12);
            $path = "cultura/og/profile-{$p->id}-{$key}.jpg";
            $disk = $this->disk();
            if (! $disk->exists($path)) {
                Cache::lock("cultura-og:{$p->id}", 20)->block(10, function () use ($disk, $path, $p, $d, $avatar) {
                    if ($disk->exists($path)) {
                        return;
                    }
                    $bytes = null;
                    if ($avatar) {
                        $w = collect($avatar->widths ?? [])->map(fn ($x) => (int) $x)->filter(fn ($x) => $x >= 400)->sort()->first() ?? collect($avatar->widths ?? [])->max();
                        $bytes = $w ? $disk->get($avatar->path((int) $w)) : null;
                    }
                    $jpg = (new OgCardRenderer((string) config('onibus.cultura.og_font_dir', resource_path('fonts'))))->profile($d, $bytes);
                    foreach ($disk->files('cultura/og') as $old) {            // apaga as versões antigas deste perfil
                        if (str_starts_with(basename($old), "profile-{$p->id}-")) {
                            $disk->delete($old);
                        }
                    }
                    $disk->put($path, $jpg, ['visibility' => 'public', 'ContentType' => 'image/jpeg', 'CacheControl' => 'public, max-age=31536000, immutable']);
                });
            }

            return ['url' => $disk->url($path), 'type' => 'image/jpeg', 'width' => OgCardRenderer::W, 'height' => OgCardRenderer::H, 'alt' => "Perfil de {$p->name} na Cultura da Quebrada"];
        } catch (Throwable $e) {
            Log::warning('cultura.og_image_failed', ['profile' => $p->id, 'error' => $e->getMessage()]);

            return $this->fallbackImage();
        }
    }

    /** Foto (WebP) convertida para JPEG, para posts e grupos. */
    public function mediaImage(?CultureMedia $m, string $alt): ?array
    {
        if (! $m || $m->status !== 'ready' || ! $m->widths) {
            return null;
        }
        try {
            $disk = $this->disk();
            $path = "cultura/og/media-{$m->uuid}.jpg";
            if (! $disk->exists($path)) {
                $w = (int) collect($m->widths)->max();
                $jpg = OgCardRenderer::toJpeg((string) $disk->get($m->path($w)));
                if (! $jpg) {
                    return null;
                }
                $disk->put($path, $jpg, ['visibility' => 'public', 'ContentType' => 'image/jpeg', 'CacheControl' => 'public, max-age=31536000, immutable']);
            }
            $size = @getimagesizefromstring((string) $disk->get($path)) ?: [null, null];

            return ['url' => $disk->url($path), 'type' => 'image/jpeg', 'width' => $size[0], 'height' => $size[1], 'alt' => Str::limit($alt, 120)];
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Página mínima com as metatags, servida só aos robôs (o Nginx manda as pessoas para o app).
     *
     * @param  array{title:string, description:string, url:string, type?:string, image:array, extra?:array<string,string>}  $m
     */
    public function html(array $m, int $status = 200): Response
    {
        $e = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $title = Str::limit(trim($m['title']), 70);
        $desc = Str::limit(trim(preg_replace('/\s+/u', ' ', $m['description']) ?? ''), 155);
        $img = $m['image'];
        $tags = [
            ['property', 'og:locale', 'pt_BR'], ['property', 'og:site_name', 'Cultura da Quebrada'], ['property', 'og:type', $m['type'] ?? 'website'],
            ['property', 'og:title', $title], ['property', 'og:description', $desc], ['property', 'og:url', $m['url']],
            ['property', 'og:image', $img['url']], ['property', 'og:image:secure_url', $img['url']], ['property', 'og:image:type', $img['type']],
            ['property', 'og:image:width', $img['width'] ?? null], ['property', 'og:image:height', $img['height'] ?? null], ['property', 'og:image:alt', $img['alt'] ?? $title],
            ['name', 'twitter:card', 'summary_large_image'], ['name', 'twitter:title', $title], ['name', 'twitter:description', $desc], ['name', 'twitter:image', $img['url']], ['name', 'twitter:image:alt', $img['alt'] ?? $title],
        ];
        if ($app = config('onibus.cultura.facebook_app_id')) {
            $tags[] = ['property', 'fb:app_id', $app];
        }
        foreach ($m['extra'] ?? [] as $k => $v) {
            $tags[] = ['property', $k, $v];
        }
        $meta = collect($tags)->filter(fn ($t) => $t[2] !== null && $t[2] !== '')->map(fn ($t) => "<meta {$t[0]}=\"{$e($t[1])}\" content=\"{$e($t[2])}\">")->implode("\n");
        $html = "<!doctype html>\n<html lang=\"pt-BR\" prefix=\"og: https://ogp.me/ns#\"><head><meta charset=\"utf-8\">\n<title>{$e($title)}</title>\n<meta name=\"description\" content=\"{$e($desc)}\">\n<link rel=\"canonical\" href=\"{$e($m['url'])}\">\n{$meta}\n</head><body><h1>{$e($title)}</h1><p>{$e($desc)}</p><p><a href=\"{$e($m['url'])}\">Abrir na Cultura da Quebrada</a></p></body></html>";

        return response($html, $status)->header('Content-Type', 'text/html; charset=utf-8')->header('Cache-Control', 'public, max-age=600');
    }
}

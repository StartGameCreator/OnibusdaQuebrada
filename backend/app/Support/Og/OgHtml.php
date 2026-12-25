<?php

namespace App\Support\Og;

use Illuminate\Http\Response;

/**
 * Página mínima com metadados Open Graph e X/Twitter, servida só aos robôs de prévia
 * (o Nginx de cada site encaminha os robôs; pessoas recebem o app normal).
 * Mesmo bloco, na mesma ordem, do index.html dos sites (docs/COMPARTILHAMENTO.md).
 */
class OgHtml
{
    /**
     * @param  array{name: string, tagline: string, desc: string, url: string}  $site  nome, título padrão, descrição padrão e endereço do site
     * @param  array{type: string, title: string, page_title?: string, description?: ?string, url: string, image?: ?string, image_type?: ?string, image_width?: ?int, image_height?: ?int, image_alt?: ?string, video?: ?string, article?: array, jsonld?: array, body?: string}  $m  body = conteúdo da página em HTML já escapado (sem ele, a página só redireciona)
     */
    public static function render(array $site, array $m, int $status = 200): Response
    {
        $e = fn (?string $v) => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $desc = ($m['description'] ?? '') ?: $site['desc'];
        if (empty($m['image'])) {
            // Imagem padrão do site (1200×630), a mesma do index.html
            $m['image'] = rtrim($site['url'], '/').'/og-image.png';
            $m['image_type'] = 'image/png';
            $m['image_width'] = 1200;
            $m['image_height'] = 630;
            $m['image_alt'] = $site['tagline'];
        }
        $alt = $m['image_alt'] ?? $m['title'];

        $tags = [
            ['name', 'description', $desc],
            ['property', 'og:locale', 'pt_BR'],
            ['property', 'og:type', $m['type']],
            ['property', 'og:site_name', $site['name']],
            ['property', 'og:title', $m['title']],
            ['property', 'og:description', $desc],
            ['property', 'og:url', $m['url']],
            ['property', 'og:image', $m['image']],
            ['property', 'og:image:type', $m['image_type'] ?? null],
            ['property', 'og:image:width', isset($m['image_width']) ? (string) $m['image_width'] : null],
            ['property', 'og:image:height', isset($m['image_height']) ? (string) $m['image_height'] : null],
            ['property', 'og:image:alt', $alt],
            ['name', 'twitter:card', 'summary_large_image'],
            ['name', 'twitter:title', $m['title']],
            ['name', 'twitter:description', $desc],
            ['name', 'twitter:image', $m['image']],
            ['name', 'twitter:image:alt', $alt],
        ];
        if (! empty($m['video'])) {
            // Player incorporável (YouTube) para redes que tocam o vídeo na própria prévia
            array_push($tags,
                ['property', 'og:video', $m['video']],
                ['property', 'og:video:secure_url', $m['video']],
                ['property', 'og:video:type', 'text/html'],
                ['property', 'og:video:width', '1280'],
                ['property', 'og:video:height', '720'],
            );
        }
        if (! empty($m['article'])) {
            $ar = $m['article'];
            $tags[] = ['property', 'article:published_time', $ar['published_time'] ?? null];
            $tags[] = ['property', 'article:modified_time', $ar['modified_time'] ?? null];
            $tags[] = ['property', 'article:section', $ar['section'] ?? null];
            foreach ($ar['tags'] ?? [] as $t) {
                $tags[] = ['property', 'article:tag', $t];
            }
            $tags[] = ['name', 'author', $ar['author'] ?? null];
        }

        $head = '';
        foreach ($tags as [$attr, $key, $value]) {
            if ($value !== null && $value !== '') {
                $head .= '<meta '.$attr.'="'.$e($key).'" content="'.$e($value).'">';
            }
        }
        if (! empty($m['jsonld'])) {
            $head .= '<script type="application/ld+json">'.json_encode($m['jsonld'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP).'</script>';
        }
        $title = $m['page_title'] ?? $m['title'];
        $html = '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><title>'.$e($title).'</title>'
            .'<link rel="canonical" href="'.$e($m['url']).'">'.$head
            .(isset($m['body']) ? '' : '<meta http-equiv="refresh" content="0;url='.$e($m['url']).'">').'</head>'
            .'<body>'.($m['body'] ?? '').'<a href="'.$e($m['url']).'">'.$e($title).'</a></body></html>';

        return response($html, $status, ['Content-Type' => 'text/html; charset=UTF-8', 'Cache-Control' => 'public, max-age=300']);
    }
}

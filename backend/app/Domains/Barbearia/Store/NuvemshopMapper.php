<?php

namespace App\Domains\Barbearia\Store;

/**
 * Converte o produto da API da Nuvemshop (2025-03) na linha da vitrine (PHP puro, testado sem Laravel).
 * Campos conforme a documentação oficial (Product resource): name/description/handle multilíngues, published,
 * canonical_url, images[{src, position}], variants[{price, promotional_price, stock, stock_management}], categories, tags, brand.
 * Produto fora do ar (published=false) ou sem canonical_url não entra: o checkout é sempre na Nuvemshop.
 */
final class NuvemshopMapper
{
    public static function text(mixed $v, string $lang = 'pt'): ?string
    {
        if (is_array($v)) {
            $v = $v[$lang] ?? $v['pt'] ?? $v['es'] ?? reset($v);
        }
        $v = is_string($v) ? trim($v) : null;

        return $v === '' ? null : $v;
    }

    public static function cents(mixed $price): ?int
    {
        if ($price === null || $price === '') {
            return null;
        }
        $n = (float) str_replace(',', '.', (string) $price);

        return $n > 0 ? (int) round($n * 100) : null;
    }

    public static function summary(?string $html, int $max = 380): ?string
    {
        if (! $html) {
            return null;
        }
        $t = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>'], ' ', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8')));

        return $t === '' ? null : (mb_strlen($t) > $max ? rtrim(mb_substr($t, 0, $max - 1)).'…' : $t);
    }

    /** @return array<string,mixed>|null */
    public static function product(array $p): ?array
    {
        if (empty($p['id']) || ($p['published'] ?? false) !== true || empty($p['canonical_url'])) {
            return null;
        }
        $name = self::text($p['name'] ?? null);
        if (! $name) {
            return null;
        }
        $variants = array_values(array_filter((array) ($p['variants'] ?? []), 'is_array'));
        $prices = [];
        $inStock = false;
        foreach ($variants as $v) {
            $price = self::cents($v['price'] ?? null);
            $promo = self::cents($v['promotional_price'] ?? null);
            if ($price !== null) {
                $prices[] = [$promo !== null && $promo < $price ? $promo : null, $price];
            }
            $managed = (bool) ($v['stock_management'] ?? false);
            if (! $managed || (int) ($v['stock'] ?? 0) > 0) {
                $inStock = true;
            }
        }
        usort($prices, fn ($a, $b) => ($a[0] ?? $a[1]) <=> ($b[0] ?? $b[1]));
        $images = array_values(array_filter((array) ($p['images'] ?? []), fn ($i) => is_array($i) && ! empty($i['src'])));
        usort($images, fn ($a, $b) => (int) ($a['position'] ?? 0) <=> (int) ($b['position'] ?? 0));
        $image = $images[0]['src'] ?? null;
        $url = (string) $p['canonical_url'];
        if (! preg_match('#^https://#', $url)) {
            return null;
        }

        return [
            'remote_id' => (int) $p['id'],
            'name' => mb_substr($name, 0, 200),
            'summary' => self::summary(self::text($p['description'] ?? null)),
            'brand' => isset($p['brand']) && is_string($p['brand']) && $p['brand'] !== '' ? mb_substr($p['brand'], 0, 80) : null,
            'url' => mb_substr($url, 0, 500),
            'image_url' => $image && preg_match('#^https://#', $image) ? mb_substr($image, 0, 500) : null,
            'price_cents' => $prices[0][1] ?? null,
            'promo_cents' => $prices[0][0] ?? null,
            'in_stock' => $inStock,
            'category_ids' => array_values(array_map(fn ($c) => (int) ($c['id'] ?? $c), array_filter((array) ($p['categories'] ?? []), fn ($c) => is_array($c) ? ! empty($c['id']) : is_numeric($c)))),
            'tags' => isset($p['tags']) && is_string($p['tags']) ? mb_substr($p['tags'], 0, 400) : null,
            'remote_updated_at' => $p['updated_at'] ?? null,
        ];
    }

    /** Próxima página pelo header Link (a documentação pede usar as URLs do Link). */
    public static function nextLink(?string $link): ?string
    {
        if (! $link) {
            return null;
        }
        foreach (explode(',', $link) as $part) {
            if (preg_match('/<([^>]+)>\s*;\s*rel="?next"?/', trim($part), $m)) {
                return $m[1];
            }
        }

        return null;
    }
}

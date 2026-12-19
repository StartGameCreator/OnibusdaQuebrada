<?php

namespace App\Domains\Culture\Support;

use DateTimeImmutable;
use RuntimeException;
use SimpleXMLElement;
use Throwable;

/**
 * Lê RSS 2.0, RSS 1.0 (RDF) e Atom e devolve itens normalizados.
 * Segurança: recusa documento com DOCTYPE/ENTITY (XXE e "bilhão de risos") e nunca acessa rede (LIBXML_NONET).
 * Guarda só texto puro: título e resumo sem HTML, resumo curto (o leitor vai à fonte para a íntegra).
 */
class FeedParser
{
    public const SUMMARY_MAX = 400;

    /** @return array{title: ?string, link: ?string, items: list<array{guid:string,title:string,link:?string,summary:?string,published_at:?DateTimeImmutable,categories:list<string>}>} */
    public static function parse(string $xml, int $limit = 50): array
    {
        $xml = ltrim($xml, "\xEF\xBB\xBF \t\r\n");
        if ($xml === '' || ! str_starts_with($xml, '<')) {
            throw new RuntimeException('A resposta não é XML.');
        }
        if (preg_match('/<!(DOCTYPE|ENTITY)/i', substr($xml, 0, 4096)) || stripos($xml, '<!ENTITY') !== false) {
            throw new RuntimeException('Feed com DOCTYPE/ENTITY recusado por segurança.');
        }
        $prev = libxml_use_internal_errors(true);
        try {
            $doc = simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA | LIBXML_COMPACT);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prev);
        }
        if (! $doc) {
            throw new RuntimeException('XML inválido.');
        }
        $root = strtolower($doc->getName());
        $items = [];
        if ($root === 'rss') {
            $ch = $doc->channel;
            foreach ($ch->item as $it) {
                $items[] = self::rssItem($it);
            }
            $meta = ['title' => self::text((string) $ch->title), 'link' => self::url((string) $ch->link)];
        } elseif ($root === 'rdf') {
            foreach ($doc->children('http://purl.org/rss/1.0/')->item as $it) {
                $items[] = self::rssItem($it, true);
            }
            $ch = $doc->children('http://purl.org/rss/1.0/')->channel;
            $meta = ['title' => self::text((string) $ch->title), 'link' => self::url((string) $ch->link)];
        } elseif ($root === 'feed') {
            $atom = $doc->children('http://www.w3.org/2005/Atom');
            if (! count($atom)) {
                $atom = $doc->children();
            }
            foreach ($atom->entry as $e) {
                $items[] = self::atomEntry($e);
            }
            $meta = ['title' => self::text((string) $atom->title), 'link' => self::atomLink($atom)];
        } else {
            throw new RuntimeException('Formato desconhecido (esperado RSS ou Atom).');
        }
        $items = array_values(array_filter($items, fn ($i) => $i['title'] !== '' && $i['guid'] !== ''));

        return [...$meta, 'items' => array_slice($items, 0, $limit)];
    }

    private static function rssItem(SimpleXMLElement $it, bool $rdf = false): array
    {
        $dc = $it->children('http://purl.org/dc/elements/1.1/');
        $content = $it->children('http://purl.org/rss/1.0/modules/content/');
        $title = self::text((string) $it->title);
        $link = self::url((string) $it->link) ?? (($g = (string) $it->guid) && self::url($g) ? self::url($g) : null);
        $desc = (string) $it->description;
        if (trim(strip_tags($desc)) === '' && isset($content->encoded)) {
            $desc = (string) $content->encoded;
        }
        $date = (string) ($it->pubDate ?? '') ?: (string) ($dc->date ?? '');
        $cats = [];
        foreach ($it->category as $c) {
            $cats[] = self::text((string) $c);
        }
        foreach ($dc->subject as $c) {
            $cats[] = self::text((string) $c);
        }
        $guid = trim((string) $it->guid) ?: ($rdf ? (string) $it->attributes('http://www.w3.org/1999/02/22-rdf-syntax-ns#')['about'] : '') ?: ($link ?? $title.'|'.$date);

        return ['guid' => $guid, 'title' => self::limit($title, 300), 'link' => $link, 'summary' => self::summary($desc), 'published_at' => self::date($date), 'categories' => self::cats($cats)];
    }

    private static function atomEntry(SimpleXMLElement $e): array
    {
        $title = self::text((string) $e->title);
        $link = self::atomLink($e);
        $sum = (string) $e->summary;
        if (trim(strip_tags($sum)) === '') {
            $sum = (string) $e->content;
        }
        $cats = [];
        foreach ($e->category as $c) {
            $at = $c->attributes();
            $cats[] = self::text((string) ($at['label'] ?? $at['term'] ?? $c));
        }
        $date = (string) $e->published ?: (string) $e->updated;
        $guid = trim((string) $e->id) ?: ($link ?? $title.'|'.$date);

        return ['guid' => $guid, 'title' => self::limit($title, 300), 'link' => $link, 'summary' => self::summary($sum), 'published_at' => self::date($date), 'categories' => self::cats($cats)];
    }

    private static function atomLink(SimpleXMLElement $node): ?string
    {
        $first = null;
        foreach ($node->link as $l) {
            $at = $l->attributes();
            $href = self::url((string) ($at['href'] ?? ''));
            $rel = (string) ($at['rel'] ?? 'alternate');
            if ($href && $rel === 'alternate') {
                return $href;
            }
            $first ??= $href;
        }

        return $first;
    }

    /** Texto puro: tira HTML, decodifica entidades e junta espaços. */
    public static function text(string $s): string
    {
        $s = preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', ' ', $s) ?? $s;
        $s = html_entity_decode(strip_tags(str_ireplace(['<br>', '<br/>', '<br />', '</p>'], ' ', $s)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', $s) ?? '');
    }

    /** Resumo curto, cortado em palavra inteira. */
    public static function summary(string $html): ?string
    {
        $t = self::text($html);
        if ($t === '') {
            return null;
        }
        if (mb_strlen($t) <= self::SUMMARY_MAX) {
            return $t;
        }
        $cut = mb_substr($t, 0, self::SUMMARY_MAX);
        $sp = mb_strrpos($cut, ' ');

        return rtrim($sp > 200 ? mb_substr($cut, 0, $sp) : $cut, " ,.;:-").'…';
    }

    private static function limit(string $s, int $n): string
    {
        return mb_strlen($s) > $n ? rtrim(mb_substr($s, 0, $n - 1)).'…' : $s;
    }

    private static function url(string $u): ?string
    {
        $u = trim($u);

        return preg_match('#^https?://[^\s<>"]+$#i', $u) ? $u : null;
    }

    private static function date(string $d): ?DateTimeImmutable
    {
        $d = trim($d);
        if ($d === '') {
            return null;
        }
        try {
            return new DateTimeImmutable($d);
        } catch (Throwable) {
            return null;
        }
    }

    /** @return list<string> */
    private static function cats(array $c): array
    {
        return array_slice(array_values(array_unique(array_filter(array_map(fn ($x) => self::limit($x, 60), $c)))), 0, 8);
    }
}

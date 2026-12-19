<?php

namespace App\Domains\Culture\Services;

use App\Domains\Culture\Models\CultureNewsItem;
use App\Domains\Culture\Models\CultureNewsSource;
use App\Domains\Culture\Support\FeedParser;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Coleta das notícias da cultura por RSS/Atom de sites oficiais.
 *
 * Proteções: só https, só domínios da lista de governo (config `onibus.cultura.news.allowed_suffixes`),
 * sem IP literal nem porta própria, DNS conferido (nada de rede interna) e fixado na conexão,
 * redirecionamentos conferidos um a um, tamanho máximo, tempo máximo, XML sem DOCTYPE.
 * Guarda título, resumo curto e link; a íntegra fica no site da fonte.
 */
class CultureNewsService
{
    private function cfg(string $k, mixed $d = null): mixed
    {
        return config("onibus.cultura.news.{$k}", $d);
    }

    /** Normaliza e confere a URL (sem DNS). Devolve a URL limpa ou lança erro legível. */
    public function checkUrl(string $url): string
    {
        $url = trim($url);
        $p = parse_url($url);
        if (! $p || ($p['scheme'] ?? '') !== 'https' || empty($p['host'])) {
            throw new TrackingException('feed_https', 'Use o endereço completo do feed começando com https://.', 422);
        }
        if (isset($p['user']) || isset($p['pass']) || (isset($p['port']) && (int) $p['port'] !== 443)) {
            throw new TrackingException('feed_url', 'Endereço de feed não aceito (usuário, senha ou porta no link).', 422);
        }
        if (! $this->allowedHost($p['host'])) {
            throw new TrackingException('feed_domain', 'Só aceitamos feeds de sites oficiais ('.implode(', ', $this->suffixes()).'). Peça para incluir outro domínio público na configuração.', 422);
        }

        return $url;
    }

    /** @return list<string> */
    public function suffixes(): array
    {
        $s = $this->cfg('allowed_suffixes', []);
        $s = is_string($s) ? explode(',', $s) : (array) $s;

        return array_values(array_filter(array_map(fn ($x) => strtolower(trim($x, " .\t")), $s)));
    }

    public function allowedHost(string $host): bool
    {
        $host = strtolower(rtrim($host, '.'));
        if (filter_var($host, FILTER_VALIDATE_IP) || str_starts_with($host, '[')) {
            return false;
        }
        foreach ($this->suffixes() as $suf) {
            if ($host === $suf || str_ends_with($host, '.'.$suf)) {
                return true;
            }
        }

        return false;
    }

    /** Resolve o host e exige que todos os IPs sejam públicos. @return list<string> */
    private function publicIps(string $host): array
    {
        $ips = gethostbynamel($host) ?: [];
        foreach ((@dns_get_record($host, DNS_AAAA) ?: []) as $r) {
            if (! empty($r['ipv6'])) {
                $ips[] = $r['ipv6'];
            }
        }
        if (! $ips) {
            throw new RuntimeException("Não foi possível encontrar o endereço {$host}.");
        }
        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                throw new RuntimeException("O endereço {$host} aponta para rede interna; recusado.");
            }
        }

        return $ips;
    }

    /**
     * Baixa o feed com as proteções. @return array{status:int, body:string, etag:?string, last_modified:?string, url:string}
     */
    public function download(string $url, ?string $etag = null, ?string $lastModified = null): array
    {
        $max = (int) $this->cfg('max_bytes', 3_145_728);
        for ($hop = 0; $hop <= 3; $hop++) {
            $url = $this->checkUrl($url);
            $host = (string) parse_url($url, PHP_URL_HOST);
            $opts = ['allow_redirects' => false, 'on_headers' => function ($res) use ($max) {
                if ((int) $res->getHeaderLine('Content-Length') > $max) {
                    throw new RuntimeException('Feed grande demais.');
                }
            }];
            if ($this->cfg('check_dns', true)) {
                $ips = $this->publicIps($host);
                if (defined('CURLOPT_RESOLVE')) {
                    $opts['curl'] = [CURLOPT_RESOLVE => ["{$host}:443:".(str_contains($ips[0], ':') ? "[{$ips[0]}]" : $ips[0])]];   // fixa o IP conferido
                }
            }
            $headers = ['Accept' => 'application/rss+xml, application/atom+xml, application/xml;q=0.9, text/xml;q=0.8', 'User-Agent' => 'DaquebradaCultura/1.0 (+'.rtrim((string) config('onibus.cultura_frontend_url'), '/').'/noticias)'];
            if ($etag) {
                $headers['If-None-Match'] = $etag;
            }
            if ($lastModified) {
                $headers['If-Modified-Since'] = $lastModified;
            }
            $res = Http::withHeaders($headers)->withOptions($opts)->timeout((int) $this->cfg('timeout', 20))->connectTimeout(8)->get($url);
            if (in_array($res->status(), [301, 302, 303, 307, 308], true)) {
                $loc = $res->header('Location');
                if (! $loc) {
                    throw new RuntimeException('Redirecionamento sem destino.');
                }
                $url = str_starts_with($loc, 'http') ? $loc : 'https://'.$host.'/'.ltrim($loc, '/');

                continue;
            }
            if ($res->status() === 304) {
                return ['status' => 304, 'body' => '', 'etag' => $etag, 'last_modified' => $lastModified, 'url' => $url];
            }
            if (! $res->successful()) {
                throw new RuntimeException("O site respondeu {$res->status()}.");
            }
            $body = $res->body();
            if (strlen($body) > $max) {
                throw new RuntimeException('Feed grande demais.');
            }

            return ['status' => $res->status(), 'body' => $body, 'etag' => $res->header('ETag') ?: null, 'last_modified' => $res->header('Last-Modified') ?: null, 'url' => $url];
        }
        throw new RuntimeException('Redirecionamentos demais.');
    }

    /** Testa um feed sem gravar: o que viria e o que os filtros deixariam passar. */
    public function preview(string $url, array $include = [], array $exclude = []): array
    {
        try {
            $raw = $this->download($url);
            $feed = FeedParser::parse($raw['body'], 30);
        } catch (TrackingException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new TrackingException('feed_unreadable', 'Não deu para ler esse feed: '.Str::limit($e->getMessage(), 200), 422);
        }

        return ['title' => $feed['title'], 'site_url' => $feed['link'], 'final_url' => $raw['url'], 'count' => count($feed['items']),
            'items' => array_map(fn ($i) => ['title' => $i['title'], 'summary' => $i['summary'], 'url' => $i['link'], 'published_at' => $i['published_at']?->format(DATE_ATOM),
                'categories' => $i['categories'], 'kept' => $this->keep($i, $include, $exclude) && $i['link'] && $this->linkOk($i['link'])], $feed['items'])];
    }

    private function fold(string $s): string
    {
        return mb_strtolower(Str::ascii($s));
    }

    /** Filtro por palavras: inclui se casar alguma de `include` (ou se a lista for vazia) e não casar `exclude`. */
    public function keep(array $item, array $include, array $exclude): bool
    {
        $hay = ' '.$this->fold($item['title'].' '.($item['summary'] ?? '').' '.implode(' ', $item['categories'] ?? [])).' ';
        $has = fn (string $w) => ($w = trim($this->fold($w))) !== '' && preg_match('/(?<![a-z0-9])'.preg_quote($w, '/').'/u', $hay);
        foreach ($exclude as $w) {
            if ($has($w)) {
                return false;
            }
        }
        if (! $include) {
            return true;
        }
        foreach ($include as $w) {
            if ($has($w)) {
                return true;
            }
        }

        return false;
    }

    private function linkOk(string $link): bool
    {
        $p = parse_url($link);

        return in_array($p['scheme'] ?? '', ['https', 'http'], true) && ! empty($p['host']) && $this->allowedHost($p['host']);
    }

    /** Lê uma fonte e grava os itens novos. @return array{new:int, kept:int, read:int, status:string} */
    public function run(CultureNewsSource $s): array
    {
        $s->last_fetched_at = now();
        try {
            $raw = $this->download($s->feed_url, $s->etag, $s->last_modified);
            $new = $kept = $read = 0;
            if ($raw['status'] !== 304) {
                $feed = FeedParser::parse($raw['body'], (int) $this->cfg('max_items_per_fetch', 50));
                $oldest = now()->subDays((int) $this->cfg('keep_days', 365));
                foreach ($feed['items'] as $i) {
                    $read++;
                    if (! $i['link'] || ! $this->linkOk($i['link']) || ! $this->keep($i, $s->include_keywords ?? [], $s->exclude_keywords ?? [])) {
                        continue;
                    }
                    $at = $i['published_at'] ? Carbon::instance($i['published_at'])->utc() : now();
                    if ($at->gt(now()->addHour())) {
                        $at = now();
                    }
                    if ($at->lt($oldest)) {
                        continue;
                    }
                    $kept++;
                    $row = CultureNewsItem::firstOrNew(['culture_news_source_id' => $s->id, 'guid_hash' => hash('sha256', $i['guid'])]);
                    if (! $row->exists) {
                        $new++;
                        $row->published_at = $at;
                    }
                    $row->fill(['title' => $i['title'], 'summary' => $i['summary'], 'url' => Str::limit($i['link'], 690, ''), 'categories' => $i['categories']])->save();
                }
                $s->etag = $raw['etag'] ? Str::limit($raw['etag'], 190, '') : null;
                $s->last_modified = $raw['last_modified'] ? Str::limit($raw['last_modified'], 90, '') : null;
            }
            $s->fill(['status' => 'ok', 'last_error' => null, 'consecutive_failures' => 0, 'last_success_at' => now(),
                'next_fetch_at' => now()->addMinutes(max((int) $this->cfg('min_interval', 30), $s->fetch_every_minutes)),
                'items_count' => $s->items()->count()])->save();
            if ($new) {
                Cache::forget('cultura:home');
            }

            return ['new' => $new, 'kept' => $kept, 'read' => $read, 'status' => $raw['status'] === 304 ? 'sem novidade' : 'ok'];
        } catch (Throwable $e) {
            $fails = $s->consecutive_failures + 1;
            $pause = $fails >= (int) $this->cfg('pause_after_failures', 20);
            $s->fill(['status' => $pause ? 'paused' : 'error', 'is_active' => $pause ? false : $s->is_active, 'consecutive_failures' => $fails,
                'last_error' => Str::limit($e instanceof TrackingException ? $e->getMessage() : $e->getMessage(), 290),
                'next_fetch_at' => now()->addMinutes(min(1440, max(30, $s->fetch_every_minutes) * min(2 ** ($fails - 1), 12)))])->save();

            return ['new' => 0, 'kept' => 0, 'read' => 0, 'status' => 'erro: '.$s->last_error];
        }
    }

    /** Fontes ativas na hora de ler. */
    public function runDue(?callable $log = null): int
    {
        $n = 0;
        CultureNewsSource::where('is_active', true)->where(fn ($q) => $q->whereNull('next_fetch_at')->orWhere('next_fetch_at', '<=', now()))
            ->orderBy('next_fetch_at')->limit(100)->get()->each(function ($s) use (&$n, $log) {
                $r = $this->run($s);
                $n += $r['new'];
                $log && $log("{$s->name}: {$r['status']} ({$r['new']} nova(s))");
            });

        return $n;
    }

    /** Apaga itens mais velhos que o prazo de guarda. */
    public function prune(): int
    {
        return CultureNewsItem::where('published_at', '<', now()->subDays((int) $this->cfg('keep_days', 365)))->delete();
    }

    public static function feedHash(string $url): string
    {
        return hash('sha256', strtolower(rtrim(trim($url), '/')));
    }
}

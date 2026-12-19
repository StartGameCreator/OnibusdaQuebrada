<?php

namespace App\Domains\SystemHealth\Services;

use App\Domains\SystemHealth\Support\SecretMasker;

/**
 * Lê o fim dos arquivos de log (Laravel em storage/logs e os logs extras configurados),
 * separa as entradas e esconde segredos antes de devolver. Só abre arquivos da lista
 * permitida, identificados por um id — nunca por caminho vindo da requisição.
 */
class LogReader
{
    public const LEVELS = ['debug' => 0, 'info' => 1, 'notice' => 2, 'warning' => 3, 'error' => 4, 'critical' => 5, 'alert' => 6, 'emergency' => 7];

    private const HEADER = '/^\[(\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:[+\-]\d{2}:?\d{2}|Z)?)\]\s+([\w.\-]+)\.(\w+):\s?(.*)$/';

    /** Arquivos disponíveis: [id => [name, path, size, modified_at, readable]] */
    public function files(): array
    {
        $paths = glob(storage_path('logs').'/*.log') ?: [];
        usort($paths, fn ($a, $b) => filemtime($b) <=> filemtime($a));
        $paths = array_slice($paths, 0, 20);
        foreach (config('onibus.system_health.extra_logs', []) as $extra) {
            if (is_file($extra)) {
                $paths[] = $extra;
            }
        }
        $out = [];
        foreach ($paths as $p) {
            $id = substr(hash('sha256', $p), 0, 16);
            $out[$id] = [
                'id' => $id,
                'name' => str_starts_with($p, storage_path('logs')) ? 'laravel/'.basename($p) : $p,
                'size' => @filesize($p) ?: 0,
                'modified_at' => @filemtime($p) ? date(DATE_ATOM, filemtime($p)) : null,
                'readable' => is_readable($p),
                'path' => $p,
            ];
        }

        return $out;
    }

    /**
     * Entradas mais recentes primeiro.
     *
     * @return array{entries: array, counts: array<string,int>, truncated: bool}
     */
    public function read(string $fileId, ?string $minLevel = null, ?string $search = null, int $limit = 200): array
    {
        $file = $this->files()[$fileId] ?? null;
        if (! $file || ! $file['readable']) {
            return ['entries' => [], 'counts' => [], 'truncated' => false];
        }
        [$text, $truncated] = $this->tail($file['path'], (int) config('onibus.system_health.log_max_bytes'));
        $entries = $this->parse($text);
        $counts = array_count_values(array_column($entries, 'level'));
        $min = self::LEVELS[$minLevel ?? 'debug'] ?? 0;
        $needle = $search !== null && $search !== '' ? mb_strtolower($search) : null;

        $result = [];
        foreach (array_reverse($entries) as $e) {
            if ((self::LEVELS[$e['level']] ?? 1) < $min) {
                continue;
            }
            if ($needle !== null && ! str_contains(mb_strtolower($e['message'].' '.$e['context']), $needle)) {
                continue;
            }
            $result[] = $e;
            if (count($result) >= $limit) {
                break;
            }
        }

        return ['entries' => $result, 'counts' => $counts, 'truncated' => $truncated];
    }

    /** Quantos erros (error ou pior) nas últimas $hours horas no log mais recente do Laravel. */
    public function recentErrors(int $hours = 24): ?int
    {
        $latest = collect($this->files())->first(fn ($f) => str_starts_with($f['name'], 'laravel/') && $f['readable']);
        if (! $latest) {
            return null;
        }
        $since = now()->subHours($hours);
        $n = 0;
        foreach ($this->parse($this->tail($latest['path'], (int) config('onibus.system_health.log_max_bytes'))[0]) as $e) {
            if ((self::LEVELS[$e['level']] ?? 0) >= self::LEVELS['error'] && $e['time'] && strtotime($e['time']) >= $since->getTimestamp()) {
                $n++;
            }
        }

        return $n;
    }

    private function tail(string $path, int $maxBytes): array
    {
        $size = filesize($path) ?: 0;
        $fh = @fopen($path, 'rb');
        if (! $fh) {
            return ['', false];
        }
        $start = max(0, $size - $maxBytes);
        fseek($fh, $start);
        $text = (string) stream_get_contents($fh);
        fclose($fh);
        if ($start > 0) {
            $text = substr($text, (int) strpos($text, "\n") + 1);   // descarta a linha cortada
        }

        return [$text, $start > 0];
    }

    private function parse(string $text): array
    {
        $entries = [];
        $cur = null;
        foreach (preg_split('/\r?\n/', $text) as $line) {
            if (preg_match(self::HEADER, $line, $m)) {
                if ($cur) {
                    $entries[] = $this->finish($cur);
                }
                $cur = ['time' => $m[1], 'channel' => $m[2], 'level' => strtolower($m[3]), 'first' => $m[4], 'rest' => []];
            } elseif ($cur) {
                if (count($cur['rest']) < 80) {
                    $cur['rest'][] = $line;
                }
            } elseif (trim($line) !== '') {
                // Logs sem cabeçalho do Laravel (Supervisor, Reverb): cada linha vira uma entrada "info"
                $entries[] = $this->finish(['time' => null, 'channel' => 'stdout', 'level' => preg_match('/error|fail|exception|fatal/i', $line) ? 'error' : 'info', 'first' => $line, 'rest' => []]);
            }
        }
        if ($cur) {
            $entries[] = $this->finish($cur);
        }

        return $entries;
    }

    private function finish(array $e): array
    {
        // Separa a mensagem do contexto JSON no fim da primeira linha
        $message = $e['first'];
        $context = '';
        if (preg_match('/^(.*?)\s(\{.*\}|\[.*\])\s*(\[\])?\s*$/', $message, $m)) {
            $message = $m[1];
            $context = $m[2];
        }
        $trace = trim(implode("\n", $e['rest']));
        $message = SecretMasker::mask(mb_substr($message, 0, 2000));

        return [
            'id' => substr(sha1(($e['time'] ?? '').$e['first']), 0, 12),
            'time' => $e['time'],
            'channel' => $e['channel'],
            'level' => array_key_exists($e['level'], self::LEVELS) ? $e['level'] : 'info',
            'message' => $message,
            'context' => SecretMasker::mask(mb_substr($context, 0, 4000)),
            'trace' => SecretMasker::mask(mb_substr($trace, 0, 8000)),
        ];
    }
}

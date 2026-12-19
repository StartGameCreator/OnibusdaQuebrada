<?php

namespace App\Support\Security;

use RuntimeException;

/**
 * Antivírus de anexos pelo daemon do ClamAV (clamd), protocolo INSTREAM (ADR-071). PHP puro.
 * Endereço vazio = desligado (scan devolve "skipped"). Ligado e fora do ar = erro: o upload é recusado (falha fechada).
 *   unix:///run/clamav/clamd.ctl   ou   tcp://127.0.0.1:3310
 */
final class VirusScanner
{
    public function __construct(private readonly string $address = '', private readonly float $timeout = 15.0, private readonly int $chunk = 65536) {}

    public function enabled(): bool
    {
        return $this->address !== '';
    }

    /** @return array{status: 'clean'|'infected'|'skipped', signature: ?string} */
    public function scanFile(string $path): array
    {
        if (! $this->enabled()) {
            return ['status' => 'skipped', 'signature' => null];
        }
        $in = @fopen($path, 'rb');
        if (! $in) {
            throw new RuntimeException('Não foi possível ler o arquivo para o antivírus.');
        }
        try {
            return $this->scanStream($in);
        } finally {
            fclose($in);
        }
    }

    /** @param resource $in */
    public function scanStream($in): array
    {
        $sock = $this->connect();
        try {
            fwrite($sock, "zINSTREAM\0");
            while (! feof($in)) {
                $data = fread($in, $this->chunk);
                if ($data === false || $data === '') {
                    break;
                }
                fwrite($sock, pack('N', strlen($data)).$data);
            }
            fwrite($sock, pack('N', 0));
            $reply = $this->readReply($sock);
        } finally {
            fclose($sock);
        }

        return self::parse($reply);
    }

    public function ping(): bool
    {
        if (! $this->enabled()) {
            return false;
        }
        try {
            $s = $this->connect();
            fwrite($s, "zPING\0");
            $r = $this->readReply($s);
            fclose($s);

            return $r === 'PONG';
        } catch (\Throwable) {
            return false;
        }
    }

    /** Resposta do clamd → resultado. Pública e pura para teste. */
    public static function parse(string $reply): array
    {
        $r = trim($reply, "\0 \n");
        if (str_ends_with($r, ': OK')) {
            return ['status' => 'clean', 'signature' => null];
        }
        if (preg_match('/:\s*(.+)\s+FOUND$/', $r, $m)) {
            return ['status' => 'infected', 'signature' => mb_substr($m[1], 0, 120)];
        }
        throw new RuntimeException('Antivírus respondeu com erro: '.mb_substr($r, 0, 160));
    }

    /** @return resource */
    private function connect()
    {
        $s = @stream_socket_client($this->address, $errno, $err, $this->timeout);
        if (! $s) {
            throw new RuntimeException("Antivírus indisponível ({$err}).");
        }
        stream_set_timeout($s, (int) ceil($this->timeout * 4));

        return $s;
    }

    /** @param resource $s */
    private function readReply($s): string
    {
        $buf = '';
        while (! feof($s)) {
            $c = fread($s, 4096);
            if ($c === false || $c === '') {
                $meta = stream_get_meta_data($s);
                if ($meta['timed_out']) {
                    throw new RuntimeException('Antivírus não respondeu a tempo.');
                }
                break;
            }
            $buf .= $c;
            if (str_contains($buf, "\0")) {
                break;
            }
        }

        return rtrim($buf, "\0");
    }
}

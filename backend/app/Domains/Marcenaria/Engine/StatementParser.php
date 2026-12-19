<?php

namespace App\Domains\Marcenaria\Engine;

/**
 * Extratos bancários (ADR-078, seção 25): OFX (1.x SGML e 2.x XML, lidos por texto — sem parser XML, sem entidades),
 * CSV com colunas escolhidas e o "relatório de dinheiro liberado" do Mercado Pago (colunas conforme a documentação oficial
 * consultada em 18/12/2026: DATE/DATE_SHORT, SOURCE_ID, EXTERNAL_REFERENCE, RECORD_TYPE, DESCRIPTION, NET_CREDIT_AMOUNT,
 * NET_DEBIT_AMOUNT, GROSS_AMOUNT, MP_FEE_AMOUNT; só linhas RECORD_TYPE = release). PHP puro; valores em centavos com sinal.
 *
 * @phpstan-type Line array{fitid: string, posted_on: string, amount_cents: int, fee_cents: int, description: string, reference: ?string}
 */
final class StatementParser
{
    /** "1.234,56", "1,234.56", "1234.56", "-12,5", "R$ 10,00", "(10,00)" → centavos. */
    public static function money(string $v): int
    {
        $v = trim(str_replace(["\u{a0}", 'R$', ' '], '', $v));
        $neg = str_starts_with($v, '-') || (str_starts_with($v, '(') && str_ends_with($v, ')'));
        $v = trim($v, '-+()');
        if ($v === '' || ! preg_match('/^[\d.,]+$/', $v)) {
            throw new EngineError('bad_amount', "Valor inválido: {$v}");
        }
        $lastComma = strrpos($v, ',');
        $lastDot = strrpos($v, '.');
        $decSep = $lastComma !== false && ($lastDot === false || $lastComma > $lastDot) ? ',' : '.';
        $parts = explode($decSep, $v);
        $dec = count($parts) > 1 ? array_pop($parts) : '';
        $int = str_replace([',', '.'], '', implode('', $parts));
        if ($decSep === '.' && $lastComma === false && strlen($dec) === 3) {
            $int .= $dec; // "1.234" e "1.234.567": ponto de milhar (padrão brasileiro), sem centavos
            $dec = '';
        }
        $cents = (int) $int * 100 + (int) str_pad(substr($dec, 0, 2), 2, '0');
        if (strlen($dec) > 2 && (int) $dec[2] >= 5) {
            $cents++;
        }

        return $neg ? -$cents : $cents;
    }

    /** "31/12/2026", "2026-12-31", "20261231", "2026-12-31T10:00:00-03:00" → AAAA-MM-DD. */
    public static function date(string $v): string
    {
        $v = trim($v);
        if (preg_match('/^(\d{4})-?(\d{2})-?(\d{2})/', $v, $m) || preg_match('/^(\d{2})\/(\d{2})\/(\d{4})/', $v, $m)) {
            [$y, $mo, $d] = strlen($m[1]) === 4 ? [$m[1], $m[2], $m[3]] : [$m[3], $m[2], $m[1]];
            if (checkdate((int) $mo, (int) $d, (int) $y)) {
                return "{$y}-{$mo}-{$d}";
            }
        }
        throw new EngineError('bad_date', "Data inválida: {$v}");
    }

    /** @return list<Line> */
    public static function ofx(string $text): array
    {
        if (! preg_match('/<OFX>/i', $text)) {
            throw new EngineError('not_ofx', 'O arquivo não parece um extrato OFX.');
        }
        $tag = function (string $block, string $name): ?string {
            return preg_match('/<'.$name.'>\s*([^<\r\n]*)/i', $block, $m) ? trim(html_entity_decode($m[1], ENT_QUOTES | ENT_XML1, 'UTF-8')) : null;
        };
        preg_match_all('/<STMTTRN>(.*?)(?=<\/STMTTRN>|<STMTTRN>|<\/BANKTRANLIST>)/is', $text, $blocks);
        $out = [];
        foreach ($blocks[1] as $b) {
            $amt = $tag($b, 'TRNAMT');
            $dt = $tag($b, 'DTPOSTED');
            if ($amt === null || $dt === null) {
                continue;
            }
            $date = self::date(substr($dt, 0, 8));
            $cents = self::money($amt);
            $desc = trim(implode(' — ', array_filter([$tag($b, 'NAME'), $tag($b, 'MEMO')])));
            $fit = $tag($b, 'FITID') ?: hash('sha1', $date.'|'.$cents.'|'.$desc.'|'.$tag($b, 'CHECKNUM'));
            $out[] = ['fitid' => mb_substr($fit, 0, 120), 'posted_on' => $date, 'amount_cents' => $cents, 'fee_cents' => 0, 'description' => mb_substr($desc ?: 'Lançamento', 0, 200), 'reference' => null];
        }
        if (! $out) {
            throw new EngineError('empty_statement', 'Nenhum lançamento encontrado no OFX.');
        }

        return $out;
    }

    /** @return list<list<string>> */
    public static function rows(string $text): array
    {
        $text = preg_replace('/^\xEF\xBB\xBF/', '', str_replace(["\r\n", "\r"], "\n", $text));
        $lines = array_values(array_filter(explode("\n", $text), fn ($l) => trim($l) !== ''));
        if (! $lines) {
            throw new EngineError('empty_statement', 'Arquivo vazio.');
        }
        $seps = [';', ',', "\t"];
        usort($seps, fn ($a, $b) => substr_count($lines[0], $b) <=> substr_count($lines[0], $a));
        $sep = $seps[0];

        return array_map(fn ($l) => array_map('trim', str_getcsv($l, $sep, '"', '')), $lines);
    }

    /**
     * CSV com cabeçalho; $map diz o índice (0…) das colunas date, description e amount — ou credit/debit separados.
     *
     * @param  array{date: int, description: int, amount?: ?int, credit?: ?int, debit?: ?int, document?: ?int}  $map
     * @return list<Line>
     */
    public static function csv(string $text, array $map): array
    {
        $rows = self::rows($text);
        array_shift($rows);
        $seen = [];
        $out = [];
        foreach ($rows as $r) {
            if (! isset($r[$map['date']]) || trim($r[$map['date']]) === '') {
                continue;
            }
            $date = self::date($r[$map['date']]);
            if (isset($map['amount'])) {
                $cents = self::money($r[$map['amount']] ?? '');
            } else {
                $c = trim($r[$map['credit']] ?? '');
                $d = trim($r[$map['debit']] ?? '');
                $cents = ($c !== '' ? abs(self::money($c)) : 0) - ($d !== '' ? abs(self::money($d)) : 0);
            }
            $desc = mb_substr(trim($r[$map['description']] ?? '') ?: 'Lançamento', 0, 200);
            $doc = isset($map['document']) ? trim($r[$map['document']] ?? '') : '';
            $key = $date.'|'.$cents.'|'.$desc.'|'.$doc;
            $seen[$key] = ($seen[$key] ?? 0) + 1;
            $out[] = ['fitid' => 'csv:'.hash('sha1', $key.'|'.$seen[$key]), 'posted_on' => $date, 'amount_cents' => $cents, 'fee_cents' => 0, 'description' => $desc, 'reference' => $doc ?: null];
        }
        if (! $out) {
            throw new EngineError('empty_statement', 'Nenhuma linha com data no CSV.');
        }

        return $out;
    }

    /** Relatório de dinheiro liberado do Mercado Pago (CSV). @return list<Line> */
    public static function mercadoPago(string $text): array
    {
        $rows = self::rows($text);
        $head = array_map(fn ($h) => strtoupper(trim($h, " \"'")), array_shift($rows));
        $col = fn (string $n) => array_search($n, $head, true);
        foreach (['SOURCE_ID', 'RECORD_TYPE', 'NET_CREDIT_AMOUNT', 'NET_DEBIT_AMOUNT'] as $need) {
            if ($col($need) === false) {
                throw new EngineError('not_mp_report', "Coluna {$need} não encontrada: use o relatório de dinheiro liberado do Mercado Pago.");
            }
        }
        $dateCol = $col('DATE_SHORT') !== false ? $col('DATE_SHORT') : $col('DATE');
        if ($dateCol === false) {
            throw new EngineError('not_mp_report', 'Coluna DATE não encontrada.');
        }
        $get = fn (array $r, string $n) => ($i = $col($n)) !== false ? trim($r[$i] ?? '') : '';
        $num = fn (string $v) => $v === '' ? 0 : self::money($v);
        $out = [];
        $seen = [];
        foreach ($rows as $r) {
            if (strtolower($get($r, 'RECORD_TYPE')) !== 'release') {
                continue; // saldo inicial, totais e saldo disponível não são lançamentos
            }
            $date = self::date($r[$dateCol] ?? '');
            $src = $get($r, 'SOURCE_ID');
            $desc = $get($r, 'DESCRIPTION') ?: 'mercadopago';
            $net = $num($get($r, 'NET_CREDIT_AMOUNT')) - $num($get($r, 'NET_DEBIT_AMOUNT'));
            $key = "mp:{$src}:{$desc}:{$date}:{$net}";
            $seen[$key] = ($seen[$key] ?? 0) + 1;
            $out[] = ['fitid' => mb_substr($key.($seen[$key] > 1 ? ':'.$seen[$key] : ''), 0, 120), 'posted_on' => $date, 'amount_cents' => $net, 'fee_cents' => abs($num($get($r, 'MP_FEE_AMOUNT'))),
                'description' => mb_substr('Mercado Pago — '.$desc.($src !== '' ? " #{$src}" : ''), 0, 200), 'reference' => mb_substr($src !== '' ? $src : $get($r, 'EXTERNAL_REFERENCE'), 0, 120) ?: null];
        }
        if (! $out) {
            throw new EngineError('empty_statement', 'Nenhuma liberação (RECORD_TYPE = release) no relatório.');
        }

        return $out;
    }
}

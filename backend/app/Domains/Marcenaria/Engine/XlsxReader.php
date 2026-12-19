<?php

namespace App\Domains\Marcenaria\Engine;

use ZipArchive;

/**
 * Lê a primeira aba de uma planilha Excel (.xlsx) sem biblioteca externa (ADR-085): textos compartilhados, texto
 * em linha, números, booleanos e datas (célula com formato de data vira AAAA-MM-DD). Fórmulas entram pelo último
 * valor calculado salvo no arquivo. Limites contra arquivo malicioso: tamanho descompactado e número de linhas.
 * Devolve as linhas como listas de texto, prontas para virar CSV no importador existente.
 */
final class XlsxReader
{
    private const MAX_XML_BYTES = 40_000_000;

    /** @return list<list<string>> */
    public static function rows(string $path, int $maxRows = 5001): array
    {
        $z = new ZipArchive();
        if ($z->open($path) !== true) {
            throw new EngineError('xlsx_invalid', 'Arquivo não é uma planilha .xlsx válida.');
        }
        try {
            $sheetPath = self::firstSheet($z);
            $sst = self::sharedStrings($z);
            $dateStyles = self::dateStyles($z);
            $xml = self::read($z, $sheetPath);
        } finally {
            $z->close();
        }
        $doc = self::xml($xml);
        $doc->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $out = [];
        foreach ($doc->xpath('//m:sheetData/m:row') ?: [] as $row) {
            if (count($out) >= $maxRows) {
                throw new EngineError('xlsx_too_big', "Planilha com mais de {$maxRows} linhas.");
            }
            $cells = [];
            foreach ($row->c as $c) {
                $ref = (string) $c['r'];
                $col = $ref !== '' ? self::colIndex($ref) : count($cells);
                $t = (string) $c['t'];
                $v = isset($c->v) ? (string) $c->v : '';
                $val = match ($t) {
                    's' => $sst[(int) $v] ?? '',
                    'inlineStr' => self::text($c->is),
                    'b' => $v === '1' ? 'VERDADEIRO' : 'FALSO',
                    'str', 'e' => $v,
                    default => ($v !== '' && isset($dateStyles[(int) $c['s']]) && is_numeric($v)) ? self::date((float) $v) : $v,
                };
                $cells[$col] = $val;
            }
            if ($cells) {
                $line = array_fill(0, max(array_keys($cells)) + 1, '');
                foreach ($cells as $i => $v) {
                    $line[$i] = $v;
                }
                if (implode('', $line) !== '') {
                    $out[] = $line;
                }
            }
        }

        return $out;
    }

    /** Linhas → CSV com ";" (o formato que os importadores já leem). */
    public static function toCsv(array $rows): string
    {
        return implode("\n", array_map(fn ($r) => implode(';', array_map(fn ($v) => preg_match('/[;"\n\r]/', (string) $v) ? '"'.str_replace('"', '""', (string) $v).'"' : (string) $v, $r)), $rows));
    }

    /** "C12" → 2. */
    public static function colIndex(string $ref): int
    {
        preg_match('/^([A-Z]+)/', strtoupper($ref), $m);
        $n = 0;
        foreach (str_split($m[1] ?? 'A') as $ch) {
            $n = $n * 26 + (ord($ch) - 64);
        }

        return $n - 1;
    }

    /** Série do Excel (sistema 1900) → AAAA-MM-DD. */
    public static function date(float $serial): string
    {
        return (new \DateTimeImmutable('1899-12-30'))->modify('+'.(int) floor($serial).' days')->format('Y-m-d');
    }

    private static function read(ZipArchive $z, string $name): string
    {
        $st = $z->statName($name);
        if (! $st) {
            throw new EngineError('xlsx_invalid', "Planilha sem a parte {$name}.");
        }
        if ($st['size'] > self::MAX_XML_BYTES) {
            throw new EngineError('xlsx_too_big', 'Planilha grande demais.');
        }

        return (string) $z->getFromName($name);
    }

    private static function xml(string $s): \SimpleXMLElement
    {
        if (preg_match('/<!DOCTYPE|<!ENTITY/i', $s)) { // sem DTD/entidades (XXE e "billion laughs")
            throw new EngineError('xlsx_invalid', 'Planilha com conteúdo não permitido.');
        }
        $x = simplexml_load_string($s, \SimpleXMLElement::class, LIBXML_NONET | LIBXML_COMPACT);
        if ($x === false) {
            throw new EngineError('xlsx_invalid', 'Planilha corrompida.');
        }

        return $x;
    }

    private static function text(?\SimpleXMLElement $is): string
    {
        if (! $is) {
            return '';
        }
        if (isset($is->t)) {
            return (string) $is->t;
        }
        $s = '';
        foreach ($is->r as $r) {
            $s .= (string) $r->t;
        }

        return $s;
    }

    private static function firstSheet(ZipArchive $z): string
    {
        $wb = self::xml(self::read($z, 'xl/workbook.xml'));
        $wb->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $first = ($wb->xpath('//m:sheets/m:sheet') ?: [])[0] ?? null;
        $rid = $first ? (string) $first->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'] : '';
        if ($rid && $z->statName('xl/_rels/workbook.xml.rels')) {
            $rels = self::xml(self::read($z, 'xl/_rels/workbook.xml.rels'));
            foreach ($rels->Relationship as $r) {
                if ((string) $r['Id'] === $rid) {
                    $t = ltrim((string) $r['Target'], '/');

                    return str_starts_with($t, 'xl/') ? $t : 'xl/'.$t;
                }
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    private static function sharedStrings(ZipArchive $z): array
    {
        if (! $z->statName('xl/sharedStrings.xml')) {
            return [];
        }
        $x = self::xml(self::read($z, 'xl/sharedStrings.xml'));
        $out = [];
        foreach ($x->si as $si) {
            $out[] = self::text($si);
        }

        return $out;
    }

    /** Índices de estilo (cellXfs) cujo formato é de data. */
    private static function dateStyles(ZipArchive $z): array
    {
        if (! $z->statName('xl/styles.xml')) {
            return [];
        }
        $x = self::xml(self::read($z, 'xl/styles.xml'));
        $custom = [];
        foreach ($x->numFmts->numFmt ?? [] as $f) {
            $code = strtolower(preg_replace('/"[^"]*"|\[[^\]]*\]/', '', (string) $f['formatCode']));
            $custom[(int) $f['numFmtId']] = (bool) preg_match('/[dy]/', $code) || (str_contains($code, 'm') && ! str_contains($code, '0'));
        }
        $out = [];
        $i = 0;
        foreach ($x->cellXfs->xf ?? [] as $xf) {
            $id = (int) $xf['numFmtId'];
            if (($id >= 14 && $id <= 22) || ($id >= 45 && $id <= 47) || ($custom[$id] ?? false)) {
                $out[$i] = true;
            }
            $i++;
        }

        return $out;
    }
}

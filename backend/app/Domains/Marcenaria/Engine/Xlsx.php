<?php

namespace App\Domains\Marcenaria\Engine;

use RuntimeException;
use ZipArchive;

/**
 * Planilha Excel (.xlsx, Office Open XML) sem biblioteca externa (ADR-083): uma aba com título, cabeçalho em negrito,
 * números como números (dinheiro em reais com 2 casas, percentual com 1), datas como datas e linha de total.
 * Precisa só da extensão zip do PHP (já exigida no servidor).
 */
final class Xlsx
{
    /** @param array<int, array{key:string,label:string,type:string}> $cols */
    public static function build(string $title, array $cols, array $rows, ?array $totals, string $sheetName = 'Relatório'): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('Extensão zip do PHP ausente.');
        }
        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        $z = new ZipArchive();
        if ($z->open($tmp, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Não foi possível montar a planilha.');
        }
        $sheetName = mb_substr(preg_replace('/[\[\]\*\?\/\\\\:]/', ' ', $sheetName), 0, 31);
        $z->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
        $z->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $z->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="'.self::esc($sheetName).'" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $z->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
        // estilos: 0 normal, 1 negrito, 2 dinheiro, 3 percentual (valor já em %), 4 data, 5 decimal, 6 inteiro, 7 dinheiro negrito, 8 título
        $z->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<numFmts count="3"><numFmt numFmtId="164" formatCode="#,##0.00"/><numFmt numFmtId="165" formatCode="0.0&quot;%&quot;"/><numFmt numFmtId="166" formatCode="dd/mm/yyyy"/></numFmts>'
            .'<fonts count="3"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="14"/><name val="Calibri"/></font></fonts>'
            .'<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="9"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            .'<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/><xf numFmtId="165" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            .'<xf numFmtId="166" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/><xf numFmtId="4" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            .'<xf numFmtId="3" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/><xf numFmtId="164" fontId="1" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1"/>'
            .'<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>');

        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0">'
            .'<pane ySplit="2" topLeftCell="A3" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols>';
        foreach ($cols as $i => $c) {
            $w = mb_strlen($c['label']) + 4;
            foreach (array_slice($rows, 0, 200) as $r) {
                $w = max($w, mb_strlen(Report::text($r[$c['key']] ?? '', $c['type'])) + 2);
            }
            $w = max(10, min(48, $w));
            $xml .= '<col min="'.($i + 1).'" max="'.($i + 1).'" width="'.$w.'" customWidth="1"/>';
        }
        $xml .= '</cols><sheetData>';
        $xml .= '<row r="1">'.self::str('A1', $title, 8).'</row><row r="2">';
        foreach ($cols as $i => $c) {
            $xml .= self::str(self::ref($i, 2), $c['label'].($c['type'] === 'money' ? ' (R$)' : ''), 1);
        }
        $xml .= '</row>';
        $n = 3;
        foreach ($rows as $r) {
            $xml .= '<row r="'.$n.'">';
            foreach ($cols as $i => $c) {
                $xml .= self::cell(self::ref($i, $n), $r[$c['key']] ?? null, $c['type'], false);
            }
            $xml .= '</row>';
            $n++;
        }
        if ($totals) {
            $xml .= '<row r="'.$n.'">';
            foreach ($cols as $i => $c) {
                $xml .= $i === 0 ? self::str(self::ref(0, $n), 'Total', 1) : (array_key_exists($c['key'], $totals) ? self::cell(self::ref($i, $n), $totals[$c['key']], $c['type'], true) : '');
            }
            $xml .= '</row>';
        }
        $xml .= '</sheetData></worksheet>';
        $z->addFromString('xl/worksheets/sheet1.xml', $xml);
        $z->close();
        $bytes = (string) file_get_contents($tmp);
        @unlink($tmp);

        return $bytes;
    }

    /** Referência A1 (coluna 0 = A, 26 = AA). */
    public static function ref(int $col, int $row): string
    {
        $s = '';
        for ($c = $col; $c >= 0; $c = intdiv($c, 26) - 1) {
            $s = chr(65 + $c % 26).$s;
        }

        return $s.$row;
    }

    private static function esc(string $s): string
    {
        // remove caracteres de controle proibidos no XML
        return htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $s), ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private static function str(string $ref, string $v, int $style = 0): string
    {
        return '<c r="'.$ref.'" t="inlineStr"'.($style ? ' s="'.$style.'"' : '').'><is><t xml:space="preserve">'.self::esc($v).'</t></is></c>';
    }

    private static function cell(string $ref, mixed $v, string $type, bool $bold): string
    {
        if ($v === null || $v === '') {
            return '';
        }

        return match ($type) {
            'money' => '<c r="'.$ref.'" s="'.($bold ? 7 : 2).'"><v>'.round(((int) $v) / 100, 2).'</v></c>',
            'pct' => '<c r="'.$ref.'" s="3"><v>'.round((float) $v, 2).'</v></c>',
            'num' => '<c r="'.$ref.'" s="5"><v>'.round((float) $v, 3).'</v></c>',
            'int' => '<c r="'.$ref.'" s="6"><v>'.(int) $v.'</v></c>',
            'date' => preg_match('/^(\d{4})-(\d{2})-(\d{2})/', (string) $v, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])
                ? '<c r="'.$ref.'" s="4"><v>'.self::serial((int) $m[1], (int) $m[2], (int) $m[3]).'</v></c>' : self::str($ref, (string) $v),
            default => self::str($ref, (string) $v),
        };
    }

    /** Número de série de data do Excel (sistema 1900: 1900-01-01 = 1, com o 29/02/1900 fictício). */
    public static function serial(int $y, int $m, int $d): int
    {
        return (int) (new \DateTimeImmutable(sprintf('%04d-%02d-%02d', $y, $m, $d)))->diff(new \DateTimeImmutable('1899-12-30'))->days;
    }
}

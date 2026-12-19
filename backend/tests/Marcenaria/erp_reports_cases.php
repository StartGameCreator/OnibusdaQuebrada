<?php

use App\Domains\Marcenaria\Engine\EngineError;
use App\Domains\Marcenaria\Engine\Report;
use App\Domains\Marcenaria\Engine\Xlsx;
use App\Domains\Marcenaria\Engine\XlsxReader;

/** Relatórios (ADR-083) — contas à mão. */
return [
    'curva_abc' => function () {
        $f = [];
        // total 1000: 500 (50%), 300 (80%), 120 (92%), 50 (97%), 30 (100%)
        $r = Report::abc([['key' => 'c', 'label' => 'C', 'value' => 120], ['key' => 'a', 'label' => 'A', 'value' => 500], ['key' => 'e', 'label' => 'E', 'value' => 30],
            ['key' => 'b', 'label' => 'B', 'value' => 300], ['key' => 'd', 'label' => 'D', 'value' => 50], ['key' => 'z', 'label' => 'Z', 'value' => 0]]);
        array_column($r, 'key') === ['a', 'b', 'c', 'd', 'e'] || $f[] = 'ordem por valor e zero fora: '.json_encode(array_column($r, 'key'));
        array_column($r, 'class') === ['A', 'A', 'B', 'B', 'C'] || $f[] = 'classes: '.json_encode(array_column($r, 'class'));
        // classe pelo acumulado ANTES do item: b (50→80) começa em 50 → A; d (92→97) começa em 92 → B; e começa em 97 → C
        $r2 = Report::abc([['key' => 1, 'label' => 'x', 'value' => 70], ['key' => 2, 'label' => 'y', 'value' => 20], ['key' => 3, 'label' => 'z', 'value' => 10]]);
        array_column($r2, 'class') === ['A', 'A', 'B'] || $f[] = 'cruza 80% fica em A: '.json_encode(array_column($r2, 'class'));
        array_column($r2, 'cumulative_pct') === [70.0, 90.0, 100.0] || $f[] = 'acumulado';
        Report::abc([]) === [] || $f[] = 'vazio';

        return $f;
    },
    'giro_totais_texto' => function () {
        $f = [];
        Report::turnover(120, 40, 30, 90) === ['turnover' => 3.0, 'coverage_days' => 22] || $f[] = 'giro 3, cobertura 30÷(120/90)=22,5→22: '.json_encode(Report::turnover(120, 40, 30, 90));
        Report::turnover(0, 10, 10, 30) === ['turnover' => 0.0, 'coverage_days' => null] || $f[] = 'parado';
        Report::turnover(5, 0, 0, 30)['turnover'] === null || $f[] = 'sem estoque médio';
        $cols = [['key' => 'n', 'label' => 'Nome', 'type' => 'text'], ['key' => 'v', 'label' => 'Valor', 'type' => 'money'], ['key' => 'q', 'label' => 'Qtd', 'type' => 'num'], ['key' => 'p', 'label' => '%', 'type' => 'pct']];
        Report::totals($cols, [['v' => 150, 'q' => 1.5, 'p' => 10], ['v' => 50, 'q' => 0.25, 'p' => 20]]) === ['v' => 200, 'q' => 1.75] || $f[] = 'totais só de money/int/num';
        Report::text(123456, 'money') === '1.234,56' || $f[] = 'money';
        Report::text(12.345, 'pct') === '12,3%' || $f[] = 'pct';
        Report::text(2.5, 'num') === '2,5' || $f[] = 'num';
        Report::text(3.0, 'num') === '3' || $f[] = 'num inteiro';
        Report::text('2026-12-18', 'date') === '18/12/2026' || $f[] = 'data';
        $csv = Report::csv('Teste', $cols, [['n' => '=SOMA(A1)', 'v' => 123456, 'q' => 1234.5, 'p' => 5]], ['v' => 123456, 'q' => 1234.5]);
        $l = explode("\r\n", trim($csv, "\u{FEFF}\r\n"));
        $l[1] === 'Nome;Valor (R$);Qtd;%' || $f[] = 'cabeçalho: '.$l[1];
        $l[2] === "'=SOMA(A1);1234,56;1234,5;5,0%" || $f[] = 'linha: '.$l[2];
        $l[3] === 'Total;1234,56;1234,5;' || $f[] = 'total: '.$l[3];

        return $f;
    },
    'planilha_xlsx' => function () {
        $f = [];
        Xlsx::ref(0, 1) === 'A1' || $f[] = 'A1';
        Xlsx::ref(25, 3) === 'Z3' || $f[] = 'Z3';
        Xlsx::ref(26, 3) === 'AA3' || $f[] = 'AA3';
        Xlsx::ref(701, 1) === 'ZZ1' || $f[] = 'ZZ1';
        Xlsx::ref(702, 1) === 'AAA1' || $f[] = 'AAA1';
        Xlsx::serial(1900, 3, 1) === 61 || $f[] = 'serial 1900-03-01 = 61';
        Xlsx::serial(2026, 12, 18) === 46374 || $f[] = 'serial 2026-12-18 = 46374: '.Xlsx::serial(2026, 12, 18);
        if (class_exists(ZipArchive::class)) {
            $bin = Xlsx::build('Vendas & <teste>', [['key' => 'n', 'label' => 'Cliente', 'type' => 'text'], ['key' => 'v', 'label' => 'Total', 'type' => 'money'], ['key' => 'd', 'label' => 'Data', 'type' => 'date']],
                [['n' => 'Ana "A"', 'v' => 123456, 'd' => '2026-12-18']], ['v' => 123456]);
            $tmp = tempnam(sys_get_temp_dir(), 'x');
            file_put_contents($tmp, $bin);
            $z = new ZipArchive;
            $z->open($tmp) === true || $f[] = 'zip não abre';
            $sheet = (string) $z->getFromName('xl/worksheets/sheet1.xml');
            str_contains($sheet, 'Vendas &amp; &lt;teste&gt;') || $f[] = 'título escapado';
            str_contains($sheet, '<c r="B3" s="2"><v>1234.56</v></c>') || $f[] = 'dinheiro como número';
            str_contains($sheet, '<c r="C3" s="4"><v>46374</v></c>') || $f[] = 'data como data';
            str_contains($sheet, '<c r="B4" s="7"><v>1234.56</v></c>') || $f[] = 'total em negrito';
            $z->close();
            @unlink($tmp);
        }

        return $f;
    },
    'leitura_xlsx' => function () {
        $f = [];
        XlsxReader::colIndex('A1') === 0 || $f[] = 'A';
        XlsxReader::colIndex('AA7') === 26 || $f[] = 'AA';
        XlsxReader::date(46374) === '2026-12-18' || $f[] = 'serial → data';
        if (! class_exists(ZipArchive::class)) {
            return $f;
        }
        // o que o próprio sistema exporta volta igual na leitura (ida e volta)
        $tmp = tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($tmp, Xlsx::build('Produtos', [['key' => 'sku', 'label' => 'sku', 'type' => 'text'], ['key' => 'nome', 'label' => 'nome', 'type' => 'text'], ['key' => 'preco', 'label' => 'preco', 'type' => 'money'],
            ['key' => 'd', 'label' => 'data', 'type' => 'date']], [['sku' => 'P1', 'nome' => 'Dobradiça; "35"', 'preco' => 1890, 'd' => '2026-12-18']], null));
        $rows = XlsxReader::rows($tmp);
        @unlink($tmp);
        ($rows[1] ?? null) === ['sku', 'nome', 'preco (R$)', 'data'] || $f[] = 'cabeçalho: '.json_encode($rows[1] ?? null);
        ($rows[2] ?? null) === ['P1', 'Dobradiça; "35"', '18.9', '2026-12-18'] || $f[] = 'linha: '.json_encode($rows[2] ?? null, JSON_UNESCAPED_UNICODE);
        XlsxReader::toCsv([['a', 'b;c', 'd"e']]) === 'a;"b;c";"d""e"' || $f[] = 'csv';
        // entidade externa é recusada (XXE)
        $z = new ZipArchive;
        $evil = tempnam(sys_get_temp_dir(), 'x');
        $z->open($evil, ZipArchive::OVERWRITE);
        $z->addFromString('xl/workbook.xml', '<?xml version="1.0"?><!DOCTYPE x [<!ENTITY e SYSTEM "file:///etc/passwd">]><workbook>&e;</workbook>');
        $z->close();
        try {
            XlsxReader::rows($evil);
            $f[] = 'XXE deveria ser recusado';
        } catch (EngineError $e) {
            $e->key === 'xlsx_invalid' || $f[] = 'XXE: '.$e->key;
        }
        @unlink($evil);

        return $f;
    },
];

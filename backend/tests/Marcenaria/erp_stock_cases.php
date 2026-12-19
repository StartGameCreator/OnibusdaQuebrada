<?php

use App\Domains\Marcenaria\Engine\EngineError;
use App\Domains\Marcenaria\Engine\NfeParser;
use App\Domains\Marcenaria\Engine\PurchaseNeeds;
use App\Domains\Marcenaria\Engine\SheetCosting;

/** Estoque e compras (ADR-076) — contas à mão; chave de NF-e montada a partir do leiaute (cUF 53, 12/2026, CNPJ 11.222.333/0001-81, mod 55, série 1, nº 1234). */
$throws = function (callable $fn, string $key): bool {
    try {
        $fn();
    } catch (EngineError $e) {
        return $e->key === $key;
    }

    return false;
};
$key = '53261211222333000181550010000012341123456782';
$xml = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<nfeProc xmlns="http://www.portalfiscal.inf.br/nfe" versao="4.00"><NFe><infNFe Id="NFe{$key}" versao="4.00">
<ide><serie>1</serie><nNF>1234</nNF><dhEmi>2026-12-10T10:00:00-03:00</dhEmi></ide>
<emit><CNPJ>11222333000181</CNPJ><xNome>Madeireira Exemplo Ltda</xNome><xFant>Madeireira Exemplo</xFant></emit>
<dest><CNPJ>12345678000195</CNPJ></dest>
<det nItem="1"><prod><cProd>MDF18BR</cProd><cEAN>SEM GTIN</cEAN><xProd>MDF BRANCO TX 18MM 2750X1850</xProd><NCM>44111292</NCM><CFOP>5102</CFOP><uCom>CH</uCom><qCom>10.0000</qCom><vUnCom>289.9000000000</vUnCom><vProd>2899.00</vProd></prod></det>
<det nItem="2"><prod><cProd>DOB35</cProd><cEAN>7891234567895</cEAN><xProd>DOBRADICA 35MM AMORTECEDOR</xProd><NCM>83021000</NCM><CFOP>5102</CFOP><uCom>UN</uCom><qCom>50.0000</qCom><vUnCom>12.345</vUnCom><vProd>617.25</vProd><vDesc>17.25</vDesc></prod></det>
<total><ICMSTot><vProd>3516.25</vProd><vFrete>50.00</vFrete><vDesc>17.25</vDesc><vNF>3549.00</vNF></ICMSTot></total>
<cobr><dup><nDup>001</nDup><dVenc>2027-01-10</dVenc><vDup>1774.50</vDup></dup><dup><nDup>002</nDup><dVenc>2027-02-10</dVenc><vDup>1774.50</vDup></dup></cobr>
</infNFe></NFe></nfeProc>
XML;

return [
    'chapa_custo_sem_dobrar' => function () use ($throws) {
        $f = [];
        // chapa de 100,00 em 5 m²; sobras de 1 m² e 0,5 m² → 20,00 e 10,00; o projeto fica com 70,00
        SheetCosting::split(10000, 5_000_000, [1_000_000, 500_000]) === ['offcuts' => [2000, 1000], 'consumed' => 7000] || $f[] = 'rateio 20/10/70';
        // 10,01 em 3 partes iguais de área: sobras 3,33 + 3,33 (para baixo), projeto 3,35 — soma 10,01
        SheetCosting::split(1001, 3, [1, 1]) === ['offcuts' => [333, 333], 'consumed' => 335] || $f[] = 'centavos ficam com o projeto';
        $throws(fn () => SheetCosting::split(100, 10, [6, 5]), 'invalid_split') || $f[] = 'sobra maior que a chapa';
        // 10 a 10,00 + 5 a 13,00 = 165,00 / 15 = 11,00
        SheetCosting::weightedAverage(10, 1000, 5, 1300) === 1100 || $f[] = 'custo médio';
        SheetCosting::weightedAverage(-2, 1000, 5, 1300) === 1300 || $f[] = 'saldo negativo: custo da entrada';
        SheetCosting::savings(1_000_000, 4500, 2000) === ['avoided_cents' => 4500, 'net_cents' => 2500] || $f[] = 'economia de 1 m² a 45,00 com sobra de 20,00';

        return $f;
    },
    'sugestao_de_compra' => function () {
        $f = [];
        PurchaseNeeds::suggest(3, 5, 20, 0, true) === 17.0 || $f[] = 'abaixo do mínimo: completa até o máximo';
        PurchaseNeeds::suggest(3, 5, 20, 10, true) === 0.0 || $f[] = 'pedido em aberto cobre';
        PurchaseNeeds::suggest(-4, null, null, 0, true) === 4.0 || $f[] = 'sem mínimo: cobre o comprometido';
        PurchaseNeeds::suggest(2, null, null, 0, true) === 0.0 || $f[] = 'sem mínimo e saldo positivo';
        PurchaseNeeds::suggest(1.2, 2, null, 0, false) === 0.8 || $f[] = 'fracionado até o mínimo';
        PurchaseNeeds::suggest(1.2, 2, null, 0, true) === 1.0 || $f[] = 'inteiro arredonda para cima';
        PurchaseNeeds::receiptStatus([10, 5], [0, 0]) === 'open' || $f[] = 'nada recebido';
        PurchaseNeeds::receiptStatus([10, 5], [10, 2]) === 'partial' || $f[] = 'parcial';
        PurchaseNeeds::receiptStatus([10, 5], [10, 5]) === 'received' || $f[] = 'integral';

        return $f;
    },
    'nfe_leitura_segura' => function () use ($throws, $xml, $key) {
        $f = [];
        NfeParser::keyValid($key) || $f[] = 'chave válida';
        ! NfeParser::keyValid(substr($key, 0, 43).'3') || $f[] = 'dígito errado';
        $n = NfeParser::parse($xml);
        ($n['key'] === $key && $n['number'] === '1234' && $n['emitter']['document'] === '11222333000181') || $f[] = 'cabeçalho';
        count($n['items']) === 2 || $f[] = '2 itens';
        ($n['items'][0]['ean'] === null && $n['items'][0]['quantity'] === 10.0 && $n['items'][0]['unit_cents'] === 28990 && $n['items'][0]['total_cents'] === 289900) || $f[] = 'item 1 (SEM GTIN vira nulo)';
        ($n['items'][1]['ean'] === '7891234567895' && $n['items'][1]['unit_cents'] === 1235 && $n['items'][1]['discount_cents'] === 1725) || $f[] = 'item 2 (12,345 → 12,35)';
        $n['totals']['total_cents'] === 354900 || $f[] = 'total da nota';
        array_column($n['duplicates'], 'cents') === [177450, 177450] || $f[] = 'duplicatas';
        $throws(fn () => NfeParser::parse('<?xml version="1.0"?><!DOCTYPE x [<!ENTITY e SYSTEM "file:///etc/passwd">]><x>&e;</x>'), 'nfe_invalid') || $f[] = 'XXE recusado';
        $throws(fn () => NfeParser::parse(str_replace($key, substr($key, 0, 43).'3', $xml)), 'nfe_key') || $f[] = 'chave inválida recusada';
        $throws(fn () => NfeParser::parse('<a>'), 'nfe_invalid') || $f[] = 'XML quebrado';

        return $f;
    },
];

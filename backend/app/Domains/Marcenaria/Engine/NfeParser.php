<?php

namespace App\Domains\Marcenaria\Engine;

use DOMDocument;
use DOMXPath;

/**
 * Leitura do XML da NF-e (modelo 55, leiaute 4.00) para dar entrada no estoque (ADR-076, seção 19). PHP puro (ext-dom).
 * Segurança: recusa DOCTYPE (sem entidades externas — XXE), não acessa rede (LIBXML_NONET), limita tamanho.
 * Confere a chave de acesso (44 dígitos, dígito verificador módulo 11). Não valida assinatura digital nem consulta a
 * SEFAZ: a nota é tratada como documento enviado pelo fornecedor, conferido pelo recebedor na tela.
 */
final class NfeParser
{
    private const NS = 'http://www.portalfiscal.inf.br/nfe';

    public static function keyValid(string $key): bool
    {
        if (! preg_match('/^\d{44}$/', $key)) {
            return false;
        }
        $sum = 0;
        $w = 2;
        for ($i = 42; $i >= 0; $i--) {
            $sum += (int) $key[$i] * $w;
            $w = $w === 9 ? 2 : $w + 1;
        }
        $dv = 11 - ($sum % 11);

        return ($dv >= 10 ? 0 : $dv) === (int) $key[43];
    }

    /** Valor decimal do XML ("123.4500") em centavos, meio para cima. */
    public static function cents(string $v): int
    {
        return (int) round(((float) $v) * 100);
    }

    public static function parse(string $xml): array
    {
        if (strlen($xml) > 5_000_000) {
            throw new EngineError('nfe_too_big', 'Arquivo grande demais para uma NF-e.');
        }
        if (stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false) {
            throw new EngineError('nfe_invalid', 'XML com DOCTYPE não é aceito.');
        }
        $doc = new DOMDocument;
        $prev = libxml_use_internal_errors(true);
        $ok = $doc->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        if (! $ok) {
            throw new EngineError('nfe_invalid', 'Não é um XML válido.');
        }
        $x = new DOMXPath($doc);
        $x->registerNamespace('n', self::NS);
        $inf = $x->query('//n:infNFe')->item(0);
        if (! $inf) {
            throw new EngineError('nfe_invalid', 'Não é o XML de uma NF-e (falta infNFe).');
        }
        $v = fn (string $path, $ctx = null) => ($n = $x->query($path, $ctx ?? $inf)->item(0)) ? trim($n->textContent) : null;
        $key = preg_replace('/^NFe/', '', (string) $inf->getAttribute('Id')) ?? '';
        if (! self::keyValid($key)) {
            throw new EngineError('nfe_key', 'Chave de acesso da NF-e inválida.');
        }
        $items = [];
        foreach ($x->query('n:det', $inf) as $det) {
            $p = $x->query('n:prod', $det)->item(0);
            if (! $p) {
                continue;
            }
            $ean = $v('n:cEAN', $p);
            $items[] = ['n' => (int) $det->getAttribute('nItem'), 'code' => (string) $v('n:cProd', $p), 'ean' => $ean && preg_match('/^\d{8,14}$/', $ean) ? $ean : null,
                'description' => (string) $v('n:xProd', $p), 'ncm' => $v('n:NCM', $p), 'cfop' => $v('n:CFOP', $p), 'unit' => (string) $v('n:uCom', $p),
                'quantity' => round((float) $v('n:qCom', $p), 4), 'unit_cents' => self::cents((string) $v('n:vUnCom', $p)), 'total_cents' => self::cents((string) $v('n:vProd', $p)),
                'discount_cents' => self::cents((string) ($v('n:vDesc', $p) ?? '0'))];
        }
        if (! $items) {
            throw new EngineError('nfe_empty', 'A nota não tem itens.');
        }
        $dups = [];
        foreach ($x->query('n:cobr/n:dup', $inf) as $d) {
            $dups[] = ['number' => $v('n:nDup', $d), 'due_on' => $v('n:dVenc', $d), 'cents' => self::cents((string) $v('n:vDup', $d))];
        }

        return ['key' => $key, 'number' => $v('n:ide/n:nNF'), 'series' => $v('n:ide/n:serie'), 'issued_at' => $v('n:ide/n:dhEmi'),
            'emitter' => ['document' => $v('n:emit/n:CNPJ') ?? $v('n:emit/n:CPF'), 'name' => $v('n:emit/n:xNome'), 'trade_name' => $v('n:emit/n:xFant')],
            'recipient' => ['document' => $v('n:dest/n:CNPJ') ?? $v('n:dest/n:CPF')], 'items' => $items, 'duplicates' => $dups,
            'totals' => ['products_cents' => self::cents((string) ($v('n:total/n:ICMSTot/n:vProd') ?? '0')), 'freight_cents' => self::cents((string) ($v('n:total/n:ICMSTot/n:vFrete') ?? '0')),
                'discount_cents' => self::cents((string) ($v('n:total/n:ICMSTot/n:vDesc') ?? '0')), 'total_cents' => self::cents((string) ($v('n:total/n:ICMSTot/n:vNF') ?? '0'))]];
    }
}

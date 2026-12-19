<?php

use App\Domains\Marcenaria\Engine\ContractText;
use App\Domains\Marcenaria\Engine\EngineError;
use App\Domains\Marcenaria\Engine\FiscalCheck;
use App\Domains\Marcenaria\Engine\Proposal;

/** Proposta, contrato e conferência fiscal (ADR-079) — contas à mão. Valores de alíquota nos testes são entradas fictícias, não regras. */
$throws = function (callable $fn, string $key): bool {
    try {
        $fn();
    } catch (EngineError $e) {
        return $e->key === $key;
    }

    return false;
};

return [
    'proposta_hash_e_cronograma' => function () use ($throws) {
        $f = [];
        Proposal::hash(['b' => 1, 'a' => [2, 1]]) === Proposal::hash(['a' => [2, 1], 'b' => 1]) || $f[] = 'ordem das chaves não muda o hash';
        Proposal::hash(['a' => [2, 1]]) !== Proposal::hash(['a' => [1, 2]]) || $f[] = 'ordem dos itens muda o hash';
        Proposal::hash(['t' => 100]) !== Proposal::hash(['t' => 101]) || $f[] = 'valor muda o hash';
        array_column(Proposal::schedule(100000, [['label' => 'Sinal', 'bp' => 3000, 'trigger' => 'approval'], ['label' => 'Produção', 'bp' => 4000, 'trigger' => 'production'], ['label' => 'Entrega', 'bp' => 3000, 'trigger' => 'delivery', 'due_days' => 5]]), 'amount_cents') === [30000, 40000, 30000] || $f[] = '30/40/30';
        $s = Proposal::schedule(100001, [['label' => 'A', 'bp' => 3333, 'trigger' => 'approval'], ['label' => 'B', 'bp' => 3333, 'trigger' => 'production'], ['label' => 'C', 'bp' => 3334, 'trigger' => 'completion']]);
        (array_column($s, 'amount_cents') === [33331, 33330, 33340] && array_sum(array_column($s, 'amount_cents')) === 100001) || $f[] = 'sobra de centavo na 1ª: '.json_encode(array_column($s, 'amount_cents'));
        $throws(fn () => Proposal::schedule(1000, [['label' => 'A', 'bp' => 5000, 'trigger' => 'approval']]), 'schedule_not_100') || $f[] = 'precisa somar 100%';
        $throws(fn () => Proposal::schedule(1000, [['label' => 'A', 'bp' => 10000, 'trigger' => 'date']]), 'bad_stage') || $f[] = 'data combinada sem data';
        Proposal::maskDocument('123.456.789-09') === '***.456.789-**' || $f[] = 'máscara CPF';
        Proposal::maskDocument('11222333000181') === '11.***.***/0001-**' || $f[] = 'máscara CNPJ';

        return $f;
    },
    'contrato_campos_faltando_ficam_marcados' => function () {
        $f = [];
        $r = ContractText::render("Contratante: {{cliente}}. Prazo: {{ prazo_entrega }}. Foro: {{foro}}.\n{{itens}}", ['cliente' => 'Carla', 'prazo_entrega' => '30 dias', 'itens' => ['Armário', 'Painel']]);
        $r['text'] === "Contratante: Carla. Prazo: 30 dias. Foro: [[foro — preencher]].\n- Armário\n- Painel" || $f[] = 'texto: '.$r['text'];
        $r['missing'] === ['foro'] || $f[] = 'foro faltando';
        ContractText::fields('{{a}} {{B}} {{a}}') === ['a', 'b'] || $f[] = 'campos do modelo';

        return $f;
    },
    'fiscal_conferencia_sem_aliquota_fixa' => function () {
        $f = [];
        $cfg = ['regime' => 'simples', 'environment' => 'homologacao', 'certificate_valid_until' => '2027-06-01', 'series' => 1, 'next_number' => 10];
        $rule = ['document_model' => '55', 'cfop' => '5101', 'icms_cst' => null, 'icms_csosn' => '102', 'taxes' => [], 'service_code' => null, 'valid_from' => '2026-01-01', 'valid_until' => null];
        $items = [['description' => 'Armário', 'ncm' => '94036000', 'gtin' => '7891234567895', 'cents' => 100000]];
        FiscalCheck::issues('55', $cfg, $rule, $items, '2026-12-18') === [] || $f[] = 'pré-nota completa: '.json_encode(FiscalCheck::issues('55', $cfg, $rule, $items, '2026-12-18'));
        in_array('Regime normal: a regra precisa do CST do ICMS.', FiscalCheck::issues('55', ['regime' => 'presumido'] + $cfg, $rule, $items, '2026-12-18'), true) || $f[] = 'regime normal pede CST';
        count(FiscalCheck::issues('55', $cfg, $rule, [['description' => 'X', 'ncm' => '9403', 'gtin' => '7891234567890', 'cents' => 0]], '2026-12-18')) === 3 || $f[] = 'NCM curto, GTIN errado e valor zerado';
        str_contains(implode(' ', FiscalCheck::issues('55', ['certificate_valid_until' => '2026-12-01'] + $cfg, $rule, $items, '2026-12-18')), 'venceu em 01/12/2026') || $f[] = 'certificado vencido';
        str_contains(implode(' ', FiscalCheck::issues('55', $cfg, null, $items, '2026-12-18')), 'contador precisa cadastrar') || $f[] = 'sem regra';
        count(FiscalCheck::issues('nfse', $cfg, ['document_model' => 'nfse', 'service_code' => null, 'taxes' => []] + $rule, $items, '2026-12-18')) === 2 || $f[] = 'NFS-e pede código do serviço e ISS';
        FiscalCheck::amounts(100000, ['icms_bp' => 1234, 'nota' => 'x']) === ['icms' => 12340] || $f[] = 'imposto só pela alíquota cadastrada';

        return $f;
    },
];

<?php

namespace App\Domains\Marcenaria\Engine;

/**
 * Conferência da pré-nota fiscal (ADR-079, seção 27) — o que falta para um documento poder ser emitido. Não traz alíquota
 * nem classificação fixa: impostos só pelos percentuais da regra cadastrada e aprovada pelo contador. PHP puro.
 * A emissão (assinatura, envio à SEFAZ/prefeitura, DANFE) fica para a biblioteca oficial quando o módulo for ligado.
 */
final class FiscalCheck
{
    public const SIMPLE_REGIMES = ['mei', 'simples'];

    /**
     * @param  array{regime: ?string, environment: string, certificate_valid_until: ?string, series: ?int, next_number: ?int}  $cfg
     * @param  ?array{document_model: string, cfop: ?string, icms_cst: ?string, icms_csosn: ?string, taxes: array, service_code: ?string, valid_from: string, valid_until: ?string}  $rule
     * @param  list<array{description: string, ncm: ?string, gtin: ?string, cents: int}>  $items
     * @return list<string>
     */
    public static function issues(string $model, array $cfg, ?array $rule, array $items, string $today): array
    {
        $out = [];
        if (! $cfg['regime']) {
            $out[] = 'Informe o regime tributário da empresa (com o contador).';
        }
        if (! $cfg['certificate_valid_until']) {
            $out[] = 'Envie o certificado digital A1.';
        } elseif (substr($cfg['certificate_valid_until'], 0, 10) < $today) {
            $out[] = 'O certificado digital venceu em '.implode('/', array_reverse(explode('-', substr($cfg['certificate_valid_until'], 0, 10)))).'.';
        }
        if ($model !== 'nfse' && ($cfg['series'] === null || $cfg['next_number'] === null)) {
            $out[] = 'Informe série e próximo número do modelo '.$model.'.';
        }
        if (! $rule) {
            $out[] = 'Nenhuma regra fiscal ativa e vigente para esta operação: o contador precisa cadastrar.';
        } else {
            if ($rule['document_model'] !== $model) {
                $out[] = 'A regra escolhida é para outro modelo de documento.';
            }
            if ($rule['valid_from'] > $today || ($rule['valid_until'] && $rule['valid_until'] < $today)) {
                $out[] = 'A regra fiscal está fora da vigência.';
            }
            if ($model === 'nfse') {
                if (! $rule['service_code']) {
                    $out[] = 'Regra sem código do serviço (lista de serviços do município).';
                }
                if (! isset($rule['taxes']['iss_bp'])) {
                    $out[] = 'Regra sem alíquota de ISS informada pelo contador.';
                }
            } else {
                if (! $rule['cfop'] || ! preg_match('/^[1-7]\d{3}$/', $rule['cfop'])) {
                    $out[] = 'Regra sem CFOP válido (4 dígitos).';
                }
                $simple = in_array($cfg['regime'], self::SIMPLE_REGIMES, true);
                if ($simple && ! preg_match('/^\d{3}$/', (string) $rule['icms_csosn'])) {
                    $out[] = 'Regime do Simples: a regra precisa do CSOSN.';
                }
                if (! $simple && $cfg['regime'] && ! preg_match('/^\d{2,3}$/', (string) $rule['icms_cst'])) {
                    $out[] = 'Regime normal: a regra precisa do CST do ICMS.';
                }
            }
        }
        if (! $items) {
            $out[] = 'Documento sem itens.';
        }
        foreach ($items as $i => $it) {
            $n = $i + 1;
            if ($model !== 'nfse' && ! preg_match('/^\d{8}$/', (string) $it['ncm'])) {
                $out[] = "Item {$n} ({$it['description']}): NCM ausente ou inválido (8 dígitos).";
            }
            if ($it['gtin'] && ! Barcode::valid($it['gtin'])) {
                $out[] = "Item {$n} ({$it['description']}): código de barras (GTIN) inválido.";
            }
            if ($it['cents'] <= 0) {
                $out[] = "Item {$n}: valor zerado.";
            }
        }

        return $out;
    }

    /**
     * Valores dos tributos pelas alíquotas da regra (pontos-base informados pelo contador; nada fixo aqui).
     *
     * @param  array<string, int>  $taxes  ex.: ['icms_bp' => …, 'iss_bp' => …] — só o que o contador cadastrou
     * @return array<string, int> nome do tributo => centavos
     */
    public static function amounts(int $baseCents, array $taxes): array
    {
        $out = [];
        foreach ($taxes as $k => $bp) {
            if (str_ends_with($k, '_bp') && is_numeric($bp)) {
                $out[substr($k, 0, -3)] = intdiv($baseCents * (int) $bp + 5000, 10000);
            }
        }

        return $out;
    }
}

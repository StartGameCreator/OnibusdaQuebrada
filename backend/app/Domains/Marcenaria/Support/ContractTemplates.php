<?php

namespace App\Domains\Marcenaria\Support;

/**
 * Modelos iniciais de contrato (ADR-079, seção 15). São RASCUNHOS de partida, sem valor de orientação jurídica: a marcenaria
 * edita e registra a revisão do advogado antes de usar. Campos {{…}} vêm do pedido; o que faltar fica marcado para preencher.
 */
final class ContractTemplates
{
    public const KINDS = ['manufacture' => 'Fabricação de móveis planejados', 'furniture_sale' => 'Venda de móveis', 'services' => 'Prestação de serviços',
        'assembly' => 'Montagem', 'installation' => 'Instalação', 'digital' => 'Venda de projeto digital', 'kit' => 'Fornecimento de kit para montagem'];

    /** Campos que o sistema sabe preencher a partir do pedido e da proposta. */
    public const FIELDS = ['empresa', 'empresa_documento', 'empresa_endereco', 'cliente', 'cliente_documento', 'cliente_endereco', 'numero_orcamento', 'versao_orcamento',
        'projeto', 'itens', 'especificacoes', 'valor_total', 'condicoes_pagamento', 'cronograma_pagamento', 'prazo_entrega', 'garantia', 'condicoes_comerciais', 'data'];

    private const SCOPE = [
        'manufacture' => 'fabricação sob medida e montagem dos móveis descritos no orçamento {{numero_orcamento}} (versão {{versao_orcamento}}), conforme o projeto "{{projeto}}" validado tecnicamente',
        'furniture_sale' => 'venda dos móveis descritos no orçamento {{numero_orcamento}} (versão {{versao_orcamento}})',
        'services' => 'prestação dos serviços descritos no orçamento {{numero_orcamento}} (versão {{versao_orcamento}})',
        'assembly' => 'montagem dos móveis descritos no orçamento {{numero_orcamento}} (versão {{versao_orcamento}}) no endereço do CONTRATANTE',
        'installation' => 'instalação e fixação dos móveis descritos no orçamento {{numero_orcamento}} (versão {{versao_orcamento}}) no endereço do CONTRATANTE',
        'digital' => 'licença de uso do projeto digital "{{projeto}}", para uso pessoal do CONTRATANTE, sem direito de revenda',
        'kit' => 'fornecimento do kit de peças cortadas e fitadas do projeto "{{projeto}}", com ferragens e manual de montagem, para montagem pelo CONTRATANTE',
    ];

    public static function body(string $kind): string
    {
        $scope = self::SCOPE[$kind] ?? self::SCOPE['services'];
        $title = mb_strtoupper(self::KINDS[$kind] ?? 'Prestação de serviços');
        $site = in_array($kind, ['manufacture', 'assembly', 'installation'], true);

        return <<<TXT
MODELO SUJEITO À REVISÃO JURÍDICA — ajuste este texto com seu advogado antes de usar.

CONTRATO — {$title}

CONTRATADA: {{empresa}}, {{empresa_documento}}, {{empresa_endereco}}.
CONTRATANTE: {{cliente}}, {{cliente_documento}}, {{cliente_endereco}}.

1. OBJETO
{$scope}.

2. ESCOPO E ESPECIFICAÇÕES
{{itens}}
{{especificacoes}}

3. VALOR E PAGAMENTO
Valor total: {{valor_total}}.
Condições: {{condicoes_pagamento}}
Cronograma: 
{{cronograma_pagamento}}

4. PRAZO E ENTREGA
{{prazo_entrega}}
TXT
            .($site ? "\n\n4.1 CONDIÇÕES DO AMBIENTE\nO CONTRATANTE garante acesso ao local, energia elétrica e paredes/pisos em condições de receber a fixação conforme a validação técnica. Mudanças no ambiente depois da medição podem exigir novo projeto e novo prazo." : '')
            ."\n\n5. ALTERAÇÕES\nQualquer alteração de medidas, materiais ou acabamentos depois da aprovação gera nova versão do orçamento e só vale depois de aprovada pelas duas partes.\n\n6. RESPONSABILIDADES\nA CONTRATADA executa conforme o projeto aprovado. O CONTRATANTE fornece as informações e o acesso necessários e confere o resultado na entrega.\n\n7. GARANTIA\n{{garantia}}\n\n8. CONDIÇÕES COMERCIAIS\n{{condicoes_comerciais}}\n\n9. ACEITE\nO aceite eletrônico registra nome, documento, data, hora, endereço IP e o código de verificação deste texto.\n\n{{data}}";
    }
}

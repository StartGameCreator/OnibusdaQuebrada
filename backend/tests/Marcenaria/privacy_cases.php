<?php

use App\Domains\Marcenaria\Engine\NarrativeInterpreter;
use App\Domains\Marcenaria\Engine\Redactor;

/** LGPD: dados pessoais saem do texto enviado à IA; medidas continuam. */
return [
    'lgpd_remove_dados_pessoais_e_mantem_medidas' => function () {
        $t = 'Sou a Ana, e-mail ana.silva@exemplo.com, cel (61) 99876-5432, CPF 529.982.247-25, CEP 72015-030, moro na Rua 12 casa 45. '
            .'Quero um guarda-roupa com largura de 1,80 m, altura 2,40 m e profundidade de 58 cm, 3 portas.';
        $r = Redactor::redact($t);
        $f = [];
        foreach (['ana.silva@exemplo.com', '99876-5432', '529.982.247-25', '72015-030', 'casa 45'] as $pii) {
            str_contains($r['text'], $pii) && $f[] = "vazou: {$pii}";
        }
        foreach (['1,80 m', '2,40 m', '58 cm', '3 portas'] as $keep) {
            str_contains($r['text'], $keep) || $f[] = "apagou medida: {$keep}";
        }
        $i = (new NarrativeInterpreter)->interpret($r['text']);
        $w = array_values(array_filter($i['requirements'], fn ($x) => $x['key'] === 'width'));
        ($w[0]['value'] ?? null) === 1800 || $f[] = 'interpretação perdeu a largura depois da anonimização';

        return $f;
    },
    'whatsapp_texto_curto_e_sem_dado_pessoal' => function () {
        $f = [];
        $t = \App\Domains\Marcenaria\Services\WhatsAppNotifier::text('mc.order', ['order_id' => 7, 'status' => 'ready', 'status_label' => 'Pronto', 'customer' => 'Maria', 'phone' => '11999990000']);
        $t === 'Pedido atualizado: Pronto' || $f[] = 'texto do pedido: '.$t;
        str_contains($t, 'Maria') || str_contains($t, '9999') ? $f[] = 'vazou dado pessoal' : null;
        mb_strlen(\App\Domains\Marcenaria\Services\WhatsAppNotifier::text('mc.rfq', ['title' => str_repeat('x', 300)])) <= 120 || $f[] = 'texto longo';
        \App\Domains\Marcenaria\Services\WhatsAppNotifier::text('mc.desconhecido', []) === 'Novidade' || $f[] = 'evento desconhecido';

        return $f;
    },
    'whatsapp_corpo_da_cloud_api' => function () {
        $f = [];
        $b = \App\Integrations\WhatsApp\MetaCloudWhatsApp::payload('+5511988887777', 'pedido_atualizado', 'pt_BR', ['Pedido atualizado: Pronto']);
        $b['messaging_product'] === 'whatsapp' && $b['type'] === 'template' && $b['to'] === '5511988887777' || $f[] = 'cabeçalho';
        $b['template']['language'] === ['code' => 'pt_BR', 'policy' => 'deterministic'] || $f[] = 'idioma';
        ($b['template']['components'][0]['parameters'][0] ?? null) === ['type' => 'text', 'text' => 'Pedido atualizado: Pronto'] || $f[] = 'variável';
        ! isset(\App\Integrations\WhatsApp\MetaCloudWhatsApp::payload('+55', 't', 'pt_BR', [])['template']['components']) || $f[] = 'sem variável não manda components';
        (new \App\Integrations\WhatsApp\MetaCloudWhatsApp(['token' => '', 'phone_number_id' => '1']))->configured() && $f[] = 'sem token não está configurado';

        return $f;
    },
];

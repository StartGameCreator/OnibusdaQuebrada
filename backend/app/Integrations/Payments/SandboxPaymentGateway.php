<?php

namespace App\Integrations\Payments;

use App\Domains\Advertising\Models\Advertiser;
use App\Domains\Billing\Models\Invoice;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Provedor de TESTE para desenvolvimento/homologação. Não movimenta dinheiro: os códigos gerados
 * são inválidos de propósito e marcados como TESTE. Bloqueado em produção (ver AppServiceProvider).
 */
final class SandboxPaymentGateway implements PaymentGateway
{
    public function name(): string
    {
        return 'sandbox';
    }

    public function createCharge(Invoice $invoice, Advertiser $advertiser, string $method): array
    {
        $ref = 'sbx_'.Str::lower(Str::random(16));

        return [
            'provider_ref' => $ref,
            'status' => 'pending',
            'pix_copy_paste' => $method === 'pix' ? "TESTE-PIX-NAO-PAGAVEL-{$ref}" : null,
            'boleto_url' => null,
            'boleto_barcode' => $method === 'boleto' ? '00000.00000 00000.000000 00000.000000 0 TESTE' : null,
            'checkout_url' => null,
            'raw' => ['sandbox' => true, 'method' => $method],
        ];
    }

    public function parseWebhook(Request $request): ?array
    {
        return null; // confirmação no sandbox é feita pelo painel ("simular pagamento")
    }
}

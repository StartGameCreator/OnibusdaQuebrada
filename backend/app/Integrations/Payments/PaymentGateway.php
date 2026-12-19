<?php

namespace App\Integrations\Payments;

use App\Domains\Advertising\Models\Advertiser;
use App\Domains\Billing\Models\Invoice;
use Illuminate\Http\Request;

/**
 * Provedor de pagamento desacoplado (Pix, boleto, cartão). O app nunca recebe dados de cartão:
 * cartão é pago na página segura do provedor (checkout_url).
 */
interface PaymentGateway
{
    public function name(): string;

    /**
     * @param  'pix'|'boleto'|'card'  $method
     * @return array{provider_ref: string, status: string, pix_copy_paste?: ?string, pix_qr_base64?: ?string, boleto_url?: ?string, boleto_barcode?: ?string, checkout_url?: ?string, raw?: array}
     */
    public function createCharge(Invoice $invoice, Advertiser $advertiser, string $method): array;

    /**
     * Valida e interpreta o webhook do provedor.
     *
     * @return array{provider_ref: string, status: 'confirmed'|'failed'|'refunded'|'pending'|'canceled'}|null null se inválido/ignorado
     */
    public function parseWebhook(Request $request): ?array;
}

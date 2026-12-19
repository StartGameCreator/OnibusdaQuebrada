<?php

namespace App\Integrations\Payments;

use App\Domains\Advertising\Models\Advertiser;
use App\Domains\Billing\Models\Invoice;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Integração com o Asaas (API v3) para Pix, boleto e cartão (checkout hospedado pelo Asaas).
 * PENDENTE DE TESTE com credenciais reais (sandbox: https://sandbox.asaas.com/api/v3).
 * Webhook: o Asaas envia o cabeçalho `asaas-access-token`, comparado com ASAAS_WEBHOOK_TOKEN.
 */
final class AsaasPaymentGateway implements PaymentGateway
{
    public function __construct(private readonly array $config) {}

    public function name(): string
    {
        return 'asaas';
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl(rtrim($this->config['base_url'], '/'))
            ->withHeaders(['access_token' => $this->config['api_key'], 'User-Agent' => 'OnibusDaQuebrada/1.0'])
            ->acceptJson()->asJson()->timeout(20)->retry(2, 500, throw: false);
    }

    private function customer(Advertiser $a): string
    {
        if ($a->payment_customer_ref) {
            return $a->payment_customer_ref;
        }
        $res = $this->http()->post('/customers', [
            'name' => $a->business_name,
            'cpfCnpj' => $a->document,
            'email' => $a->email,
            'mobilePhone' => $a->phone ? preg_replace('/\D/', '', $a->phone) : null,
            'externalReference' => 'advertiser:'.$a->id,
        ]);
        $id = $res->json('id') ?? throw new RuntimeException('Asaas: falha ao criar cliente — '.$res->body());
        $a->update(['payment_customer_ref' => $id]);

        return $id;
    }

    public function createCharge(Invoice $invoice, Advertiser $advertiser, string $method): array
    {
        $billingType = ['pix' => 'PIX', 'boleto' => 'BOLETO', 'card' => 'CREDIT_CARD'][$method] ?? throw new RuntimeException('Método inválido');

        $res = $this->http()->post('/payments', [
            'customer' => $this->customer($advertiser),
            'billingType' => $billingType,
            'value' => round($invoice->amount_cents / 100, 2),
            'dueDate' => $invoice->due_on->toDateString(),
            'description' => mb_substr($invoice->description, 0, 500),
            'externalReference' => 'invoice:'.$invoice->id,
        ]);
        $id = $res->json('id') ?? throw new RuntimeException('Asaas: falha ao criar cobrança — '.$res->body());

        $out = ['provider_ref' => $id, 'status' => 'pending', 'checkout_url' => $res->json('invoiceUrl'), 'boleto_url' => $res->json('bankSlipUrl'), 'raw' => ['payment' => $res->json()]];

        if ($method === 'pix') {
            $qr = $this->http()->get("/payments/{$id}/pixQrCode");
            $out['pix_copy_paste'] = $qr->json('payload');
            $out['pix_qr_base64'] = $qr->json('encodedImage');
        }
        if ($method === 'boleto') {
            $out['boleto_barcode'] = $this->http()->get("/payments/{$id}/identificationField")->json('identificationField');
        }

        return $out;
    }

    public function parseWebhook(Request $request): ?array
    {
        $expected = (string) ($this->config['webhook_token'] ?? '');
        if ($expected === '' || ! hash_equals($expected, (string) $request->header('asaas-access-token'))) {
            return null;
        }

        $ref = $request->input('payment.id');
        $status = match ($request->input('event')) {
            'PAYMENT_CONFIRMED', 'PAYMENT_RECEIVED' => 'confirmed',
            'PAYMENT_REFUNDED' => 'refunded',
            'PAYMENT_DELETED' => 'canceled',
            'PAYMENT_OVERDUE', 'PAYMENT_CREDIT_CARD_CAPTURE_REFUSED' => 'failed',
            default => null,
        };

        return $ref && $status ? ['provider_ref' => (string) $ref, 'status' => $status] : null;
    }
}

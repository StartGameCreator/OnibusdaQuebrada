<?php

namespace App\Domains\Marcenaria\Services;

use App\Domains\Advertising\Models\AdvertisingPlacement;
use App\Domains\Advertising\Models\AdvertisingPlan;
use App\Domains\Marcenaria\Models\ChargeRule;
use App\Domains\Marcenaria\Models\Plan;
use App\Domains\Marcenaria\Payments\MercadoPagoMarketplace;
use App\Domains\Marcenaria\Payments\PlatformCheckout;
use App\Integrations\WhatsApp\WhatsAppGateway;
use App\Support\Security\VirusScanner;

/**
 * "Prontidão" do Marceneiros no superadmin (ADR-071): confere ao vivo configurações e credenciais, sem mostrar segredo
 * (só "preenchido / vazio"). Cada item diz o que fazer. Nível: required (bloqueia abrir), recommended, optional.
 */
class ReadinessService
{
    public function __construct(private readonly PlatformSettings $settings) {}

    private static function item(string $group, string $label, bool $ok, string $level, string $hint, ?string $detail = null): array
    {
        return compact('group', 'label', 'ok', 'level', 'hint', 'detail');
    }

    private static function filled(string $key): bool
    {
        return trim((string) config($key)) !== '';
    }

    public function check(): array
    {
        $s = collect($this->settings->describe())->keyBy('key');
        $set = fn (string $k) => ($s[$k]['value'] ?? null) !== null;
        $items = [];

        // ---- servidor e acesso
        $items[] = self::item('Servidor', 'Endereço da API com https (APP_URL)', str_starts_with((string) config('app.url'), 'https://'), 'required', 'Links assinados de download e retornos de pagamento dependem dele.', (string) config('app.url'));
        $items[] = self::item('Servidor', 'Modo produção sem depuração', app()->isProduction() && ! config('app.debug'), 'required', 'APP_ENV=production e APP_DEBUG=false no .env.');
        $items[] = self::item('Servidor', 'Login com Google (cliente OAuth)', self::filled('services.google.client_id') && self::filled('services.google.client_secret'), 'required', 'Google Cloud → Credenciais → cliente OAuth Web; URIs de retorno no docs/CHECKLIST_VPS.md.');
        $items[] = self::item('Servidor', 'Tempo real (Reverb)', self::filled('broadcasting.connections.reverb.key'), 'required', 'REVERB_APP_ID/KEY/SECRET no backend e VITE_REVERB_APP_KEY nos sites.');
        $items[] = self::item('Servidor', 'Avisos push (VAPID)', self::filled('services.webpush.public_key') && self::filled('services.webpush.private_key'), 'recommended', 'npx web-push generate-vapid-keys');
        $disk = (string) config('onibus.media.disk', 'local');
        $items[] = self::item('Servidor', 'Arquivos privados', $disk === 'local' || (self::filled("filesystems.disks.{$disk}.key") && self::filled("filesystems.disks.{$disk}.bucket")), 'recommended',
            $disk === 'local' ? 'Disco local da VPS (coberto pelo backup diário). Para S3: ONIBUS_MEDIA_DISK=s3 + AWS_*.' : 'Confira AWS_ACCESS_KEY_ID, AWS_SECRET_ACCESS_KEY e AWS_BUCKET.', "disco: {$disk}");
        $av = app(VirusScanner::class);
        $items[] = self::item('Servidor', 'Antivírus de anexos (ClamAV)', $av->enabled() && $av->ping(), 'recommended', $av->enabled() ? 'CLAMAV_ADDRESS preenchido mas o clamd não respondeu: veja infrastructure/clamav/README.md.' : 'Instale o clamd e preencha CLAMAV_ADDRESS (infrastructure/clamav/README.md).');

        // ---- regras comerciais (painel)
        foreach (['commission_bp' => 'Comissão por venda', 'commission_min_cents' => 'Comissão mínima', 'digital_product_commission_bp' => 'Comissão de projetos digitais', 'quote_validity_days' => 'Validade do orçamento',
            'quote_requests_per_day' => 'Pedidos de orçamento por cliente por dia'] as $k => $label) {
            $items[] = self::item('Regras comerciais', $label, $set($k), $k === 'commission_bp' ? 'required' : 'recommended', 'Admin → Marceneiros → Regras comerciais. Vazio = 0 / padrão.', $set($k) ? (string) $s[$k]['value'] : null);
        }
        $items[] = self::item('Regras comerciais', 'Aprovação de novas vitrines decidida', $set('workshop_review_required'), 'recommended', 'Ligue para revisar cada vitrine antes de publicar.');
        $items[] = self::item('Regras comerciais', 'Plano pago ativo', Plan::where('active', true)->where('price_cents', '>', 0)->exists(), 'optional', 'Admin → Marceneiros → Planos (o Profissional vem inativo).');
        $on = ChargeRule::where('enabled', true)->where('price_cents', '>', 0)->count();
        $items[] = self::item('Regras comerciais', 'Cobranças de segundo nível', true, 'optional', 'Admin → Marceneiros → Cobranças.', $on ? "{$on} serviço(s) cobrando" : 'tudo liberado');

        // ---- pagamentos
        $mp = app(MercadoPagoMarketplace::class);
        $items[] = self::item('Pagamentos', 'Mercado Pago — aplicação (Client ID/Secret e retorno)', $mp->configured(), 'recommended', 'MERCADOPAGO_CLIENT_ID, MERCADOPAGO_CLIENT_SECRET, MARCENARIA_MP_REDIRECT_URI.');
        $items[] = self::item('Pagamentos', 'Mercado Pago — assinatura do webhook', self::filled('services.mercadopago.webhook_secret'), 'recommended', 'Painel do Mercado Pago → Webhooks → assinatura secreta → MERCADOPAGO_WEBHOOK_SECRET.');
        $items[] = self::item('Pagamentos', 'Pagamento de pedidos pelo site (split)', $mp->checkoutEnabled(), 'optional', 'Teste no sandbox e então MARCENARIA_CHECKOUT_ENABLED=true. Sem isso, o pagamento é combinado direto.');
        $items[] = self::item('Pagamentos', 'PDV: Pix e maquininha Point do Mercado Pago', $mp->posEnabled(), 'optional', 'Webhook com o tópico Order (Mercado Pago) ligado, teste com usuário de teste e maquininha em modo PDV, então MARCENARIA_POS_MP_ENABLED=true.');
        $items[] = self::item('Pagamentos', 'Cupom do PDV por e-mail (SMTP)', ! in_array((string) config('mail.default'), ['log', 'array', ''], true), 'optional', 'MAIL_MAILER=smtp, MAIL_HOST, MAIL_PORT, MAIL_USERNAME, MAIL_PASSWORD, MAIL_FROM_ADDRESS no .env. Sem isso o e-mail só vai para o log.');
        $items[] = self::item('Pagamentos', 'Recarga e planos pelo site (conta da plataforma)', app(PlatformCheckout::class)->enabled(), 'optional', 'MERCADOPAGO_PLATFORM_ACCESS_TOKEN (+ USER_ID) e MARCENARIA_PLATFORM_CHECKOUT_ENABLED=true após o sandbox.');

        // ---- publicidade
        $keys = ['marceneiro_banner', 'marceneiro_fornecedores'];
        $placed = AdvertisingPlacement::whereIn('key', $keys)->where('is_enabled', true)->pluck('key')->all();
        $sold = AdvertisingPlan::where('is_active', true)->get()->contains(fn ($p) => array_intersect($keys, $p->placements ?? []));
        $items[] = self::item('Publicidade', 'Espaços do Marceneiros criados e ligados', count($placed) === 2, 'optional', 'Rodar a migração 000054 / AdvertisingSeeder; ligar em Admin → Comercial.', implode(', ', $placed) ?: null);
        $items[] = self::item('Publicidade', 'Espaços incluídos em algum plano de anúncio', $sold, 'optional', 'Admin → Comercial → Planos: marque “Marceneiros: banner” e/ou “fornecedor patrocinado”.');
        $items[] = self::item('Publicidade', 'Publicidade de fornecedores ligada', (bool) $this->settings->bool('supplier_ads_enabled', false), 'optional', 'Admin → Marceneiros → Regras comerciais.');
        $items[] = self::item('Publicidade', 'Google AdSense', self::filled('services.adsense.client_id'), 'optional', 'Após aprovação do site: ADSENSE_CLIENT_ID; depois ligue “programático” e o slot no espaço marceneiro_banner.');

        // ---- comunicação
        $wa = app(WhatsAppGateway::class);
        $tpl = count(array_filter((array) config('services.whatsapp.templates')));
        $items[] = self::item('Comunicação', 'WhatsApp (Cloud API)', $wa->configured() && $tpl > 0, 'optional', 'WHATSAPP_PROVIDER=meta_cloud, WHATSAPP_META_TOKEN, WHATSAPP_META_PHONE_NUMBER_ID e os modelos WHATSAPP_TPL_*.', "{$tpl} modelo(s)");
        $rtc = (array) config('services.webrtc');
        $items[] = self::item('Comunicação', 'Chamadas de voz e vídeo', ! empty($rtc['enabled']), 'optional', 'WEBRTC_ENABLED=true (infrastructure/coturn/README.md).');
        $items[] = self::item('Comunicação', 'Servidor TURN com credencial temporária', ! empty($rtc['turn_url']) && ! empty($rtc['turn_secret']), ! empty($rtc['enabled']) ? 'recommended' : 'optional', 'coturn com use-auth-secret; WEBRTC_TURN_URL e WEBRTC_TURN_SECRET.');

        $required = array_filter($items, fn ($i) => $i['level'] === 'required');

        return ['ready' => ! array_filter($required, fn ($i) => ! $i['ok']), 'items' => $items, 'checked_at' => now()->toIso8601String()];
    }
}

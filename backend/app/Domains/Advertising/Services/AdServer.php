<?php

namespace App\Domains\Advertising\Services;

use App\Domains\Advertising\Models\AdvertisingCampaign;
use App\Domains\Advertising\Models\AdvertisingCreative;
use App\Domains\Advertising\Models\AdvertisingPlacement;
use Illuminate\Support\Facades\DB;

/**
 * Escolhe o anúncio de um espaço: campanhas próprias ativas (região, linha, período, formato),
 * ponderadas pela prioridade do plano; sem campanha, AdSense se o espaço permitir.
 * Nunca há espaço publicitário na tela de condução.
 */
final class AdServer
{
    /** Formatos de peça aceitos por espaço. */
    private const FORMATS = [
        'home_banner' => ['banner'],
        'schedule_banner' => ['banner'],
        'sponsored_card' => ['card', 'offer'],
        'line_context' => ['card', 'banner'],
        'offers' => ['offer', 'coupon'],
        'radio' => ['radio_spot', 'banner'],
        // Site da Rádio da Quebrada (radio.daquebrada.app.br)
        'radio_site_banner' => ['banner'],
        'radio_site_stores' => ['card', 'offer', 'banner'],
        // Portal Notícias da Quebrada (noticias.daquebrada.app.br)
        'news_banner' => ['banner'],
        'news_feed' => ['card', 'offer'],
        // Marceneiros da Quebrada (marceneiro.daquebrada.app.br, ADR-069)
        'marceneiro_banner' => ['banner', 'card'],
        'marceneiro_fornecedores' => ['card', 'offer'],
        // Botecos da Quebrada (botecos.daquebrada.app.br, ADR-100)
        'botecos_banner' => ['banner', 'card', 'offer'],
        // Mecânicos da Quebrada (mecanicos.daquebrada.app.br, ADR-102)
        'mecanicos_banner' => ['banner', 'card', 'offer'],
        // Delivery Food da Quebrada (deliveryfood.daquebrada.app.br, ADR-107)
        'delivery_banner' => ['banner', 'card', 'offer'],
        // TV da Quebrada (tv.daquebrada.app.br, ADR-103)
        'tv_banner' => ['banner', 'card', 'offer'],
    ];

    /** @return array|null {type: 'own', ...} | {type: 'adsense', ...} | null */
    public function pick(string $placementKey, ?int $municipalityId = null, ?int $lineId = null): ?array
    {
        $placement = AdvertisingPlacement::where('key', $placementKey)->first();
        if (! $placement || ! $placement->is_enabled) {
            return null;
        }

        $candidates = $this->eligible($placementKey, $municipalityId, $lineId);
        if ($candidates->isNotEmpty()) {
            $creative = $this->weightedRandom($candidates);

            return [
                'type' => 'own',
                'placement' => $placementKey,
                'creative_id' => $creative->id,
                'format' => $creative->format,
                'title' => $creative->title,
                'body' => $creative->body,
                'image_url' => $creative->imageUrl(),
                'coupon_code' => $creative->coupon_code,
                'advertiser' => $creative->campaign->advertiser->business_name,
                'click_url' => route('api.v1.ads.click', ['creative' => $creative->id, 'placement' => $placementKey]),
                'label' => 'Patrocinado',
                'frequency_cap_per_hour' => $placement->frequency_cap_per_hour,
            ];
        }

        if ($placement->programmatic_enabled && $placement->adsense_slot_id && config('services.adsense.client_id')) {
            return [
                'type' => 'adsense',
                'placement' => $placementKey,
                'client' => config('services.adsense.client_id'),
                'slot' => $placement->adsense_slot_id,
                'label' => 'Publicidade',
                'frequency_cap_per_hour' => $placement->frequency_cap_per_hour,
            ];
        }

        return null;
    }

    /** Lista de peças de um espaço (para a vitrine de ofertas e cupons). */
    public function list(string $placementKey, ?int $municipalityId = null, int $limit = 12): array
    {
        return $this->eligible($placementKey, $municipalityId, null)->shuffle()->take($limit)->map(fn (AdvertisingCreative $c) => [
            'creative_id' => $c->id,
            'format' => $c->format,
            'title' => $c->title,
            'body' => $c->body,
            'image_url' => $c->imageUrl(),
            'coupon_code' => $c->coupon_code,
            'advertiser' => $c->campaign->advertiser->business_name,
            'click_url' => route('api.v1.ads.click', ['creative' => $c->id, 'placement' => $placementKey]),
            'label' => 'Patrocinado',
        ])->values()->all();
    }

    private function eligible(string $placementKey, ?int $municipalityId, ?int $lineId)
    {
        $today = now()->toDateString();

        return AdvertisingCreative::query()
            ->where('review_status', 'approved')
            ->whereIn('format', self::FORMATS[$placementKey] ?? ['banner'])
            ->whereHas('campaign', fn ($q) => $q->where('status', 'active')->whereDate('starts_on', '<=', $today)->whereDate('ends_on', '>=', $today))
            ->with(['campaign.plan', 'campaign.advertiser'])
            ->get()
            ->filter(function (AdvertisingCreative $c) use ($placementKey, $municipalityId, $lineId) {
                $camp = $c->campaign;
                if (! in_array($placementKey, $camp->placements ?? [], true) || ! in_array($placementKey, $camp->plan->placements ?? [], true)) {
                    return false;
                }
                // Campanha regional só aparece para quem está na região (cidade informada no perfil/app)
                if ($camp->municipality_ids && (! $municipalityId || ! in_array($municipalityId, $camp->municipality_ids, true))) {
                    return false;
                }
                if ($placementKey === 'line_context' && $camp->line_ids && (! $lineId || ! in_array($lineId, $camp->line_ids, true))) {
                    return false;
                }

                return true;
            })->values();
    }

    private function weightedRandom($creatives): AdvertisingCreative
    {
        $total = $creatives->sum(fn ($c) => max(1, $c->campaign->plan->priority));
        $r = random_int(1, $total);
        foreach ($creatives as $c) {
            $r -= max(1, $c->campaign->plan->priority);
            if ($r <= 0) {
                return $c;
            }
        }

        return $creatives->first();
    }

    /** Contadores diários agregados (sem dados pessoais). */
    public function track(string $table, AdvertisingCreative $creative, string $placement): void
    {
        DB::table($table)->upsert(
            [['advertising_creative_id' => $creative->id, 'advertising_campaign_id' => $creative->advertising_campaign_id, 'placement' => $placement, 'day' => now()->toDateString(), 'total' => 1]],
            ['advertising_creative_id', 'placement', 'day'],
            ['total' => DB::raw($table.'.total + 1')], // qualificado: no PostgreSQL "total" sozinho é ambíguo no ON CONFLICT
        );
    }

    /** Ativa campanhas agendadas e encerra as vencidas (scheduler). */
    public function lifecycle(): array
    {
        $today = now()->toDateString();
        $activated = AdvertisingCampaign::where('status', 'scheduled')->whereDate('starts_on', '<=', $today)->update(['status' => 'active']);
        $ended = AdvertisingCampaign::whereIn('status', ['active', 'scheduled', 'paused'])->whereDate('ends_on', '<', $today)->update(['status' => 'ended']);
        DB::table('subscriptions')->where('status', 'active')->whereDate('ends_on', '<', $today)->update(['status' => 'expired']);

        return ['activated' => $activated, 'ended' => $ended];
    }
}

<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Administration\Services\IntegrationSettings;
use App\Domains\Identity\Enums\RoleSlug;
use App\Domains\Marketing\Services\MarketingTags;
use App\Domains\Marketing\Support\MarketingCatalog;
use App\Http\Controllers\Controller;
use App\Integrations\Marketing\ServerEventsClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Integrações de marketing (ADR-089): Google, Microsoft, Meta, TikTok e outras redes. Só o superadmin.
 * IDs de tag são públicos; tokens de servidor entram, mas nunca voltam inteiros. Toda mudança vai para a auditoria
 * (nomes das chaves, nunca valores).
 */
class MarketingSettingsController extends Controller
{
    public function __construct(
        private readonly IntegrationSettings $settings,
        private readonly MarketingTags $tags,
        private readonly AuditLogger $audit,
    ) {}

    private function guard(Request $r): void
    {
        abort_unless($r->user()->hasRole(RoleSlug::SuperAdmin), 403, 'Só o superadministrador mexe nas integrações de marketing.');
    }

    /** GET /admin/marketing */
    public function show(Request $r): JsonResponse
    {
        $this->guard($r);
        $rows = collect($this->settings->describe('marketing'))->keyBy('key');
        $sites = $this->tags->sites();

        $providers = collect(MarketingCatalog::PROVIDERS)->map(fn ($p, $key) => [
            'key' => $key, 'name' => $p[0],
            'links' => collect($p[2])->map(fn ($l) => ['label' => $l[0], 'url' => $l[1]])->all(),
            'testable' => in_array($key, ['google', 'meta', 'tiktok'], true),
            'fields' => collect($p[1])->map(function ($field) use ($rows) {
                [$help, $public, $category] = MarketingCatalog::FIELDS[$field];
                $row = $rows[$field];

                return $row + [
                    'help' => $help, 'public' => $public, 'category' => $category,
                    // valor fora do formato (ex.: .env antigo) não é usado: avisa na tela
                    'valid' => ! $row['configured'] || $this->tags->value($field) !== null,
                ];
            })->all(),
        ])->values();

        return response()->json(['data' => [
            'providers' => $providers,
            'sites' => collect(MarketingCatalog::SITES)->map(fn ($label, $key) => ['key' => $key, 'label' => $label, 'enabled' => in_array($key, $sites, true)])->values(),
            'paused' => $this->tags->paused(),
            'dns' => collect(MarketingCatalog::DNS_VERIFICATION)->map(fn ($d) => ['name' => $d[0], 'how' => $d[1]])->all(),
            'verification_urls' => array_values(array_filter([
                $this->tags->value('mkt_google_verification_file') ? '/'.$this->tags->value('mkt_google_verification_file') : null,
                $this->tags->value('mkt_bing_site_auth') ? '/BingSiteAuth.xml' : null,
            ])),
        ]]);
    }

    /** PUT /admin/marketing {values: {chave: texto}, clear: [chave], sites: [site], paused: bool} */
    public function update(Request $r): JsonResponse
    {
        $this->guard($r);
        $keys = array_keys(MarketingCatalog::FIELDS);
        $rules = [
            'values' => ['sometimes', 'array:'.implode(',', $keys)],
            'clear' => ['sometimes', 'array'], 'clear.*' => ['string', Rule::in($keys)],
            'sites' => ['sometimes', 'array', 'min:1'], 'sites.*' => ['string', Rule::in(array_keys(MarketingCatalog::SITES))],
            'paused' => ['sometimes', 'boolean'],
        ];
        foreach ($keys as $key) {
            $rules["values.$key"] = ['nullable', 'string', 'max:500', 'regex:'.IntegrationSettings::KEYS[$key][4]];
        }
        $data = $r->validate($rules, [
            'values.*.regex' => 'Formato inválido: copie de novo na plataforma, sem espaços.',
            'sites.min' => 'Escolha ao menos um site. Para desligar tudo, use "Pausar todas as tags".',
        ]);

        $values = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $data['values'] ?? []);
        $clear = $data['clear'] ?? [];
        if (array_key_exists('sites', $data)) {
            $chosen = array_values(array_intersect(array_keys(MarketingCatalog::SITES), $data['sites']));
            if (count($chosen) === count(MarketingCatalog::SITES)) {
                $clear[] = 'mkt_sites'; // todos = padrão
            } else {
                $values['mkt_sites'] = implode(',', $chosen);
            }
        }
        if (array_key_exists('paused', $data)) {
            $values['mkt_paused'] = $data['paused'] ? '1' : '0';
        }

        $changed = $this->settings->save($values, $clear, $r->user()->id);
        if ($changed) {
            $this->audit->log('integrations.marketing.updated', null, ['keys' => $changed, 'cleared' => array_values($data['clear'] ?? [])]);
        }

        return $this->show($r);
    }

    /** POST /admin/marketing/test/{provider} — evento de teste pela API do servidor (Meta, TikTok, GA4). */
    public function test(Request $r, string $provider, ServerEventsClient $client): JsonResponse
    {
        $this->guard($r);
        abort_unless(in_array($provider, ['google', 'meta', 'tiktok'], true), 404);
        $result = $client->test($provider);
        $this->audit->log('integrations.marketing.tested', null, ['provider' => $provider, 'ok' => $result['ok']]);

        return response()->json(['data' => $result]);
    }
}

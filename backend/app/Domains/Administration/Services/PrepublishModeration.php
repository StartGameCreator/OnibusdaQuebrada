<?php

namespace App\Domains\Administration\Services;

use App\Domains\Administration\Models\SystemSetting;
use App\Domains\Botecos\Models\Place as BotecoPlace;
use App\Domains\Carangos\Models\CarEvent;
use App\Domains\Carangos\Models\CarListing;
use App\Domains\Delivery\Models\Store as DeliveryStore;
use App\Domains\Gambiras\Models\GambiraListing;
use App\Domains\Mecanica\Models\Workshop as MechanicWorkshop;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Chave da análise antes de ir ao ar, por setor (pedido do Jones em 25/12/2026).
 * Desligada, o conteúdo do setor vai direto ao ar. Só a análise prévia é desligada:
 * denúncias, filtros de texto, limites e regras de idade continuam valendo.
 * Rádio, Messenger, publicidade e notícias não entram aqui (regras 12, 13 e 14).
 */
class PrepublishModeration
{
    public const KEY = 'moderation.prepublish';

    /** setor => [rótulo, explicação] */
    public const SECTORS = [
        'carangos' => ['Anúncios do Carangos', 'Primeiro anúncio da conta, preço muito abaixo do normal, placa repetida e palavras de risco.'],
        'carangos_events' => ['Encontros de antigos (Carangos)', 'Eventos divulgados por quem não é da equipe.'],
        'gambiras' => ['Anúncios do Gambiras', 'Conta nova, preço suspeito e palavras de risco.'],
        'botecos_places' => ['Cadastros do Botecos', 'Todo estabelecimento novo, antes de aparecer no guia.'],
        'delivery_stores' => ['Cadastros do Delivery Food', 'Toda loja nova, antes de vender. Farmácia e outras categorias com licença sempre passam pela equipe.'],
        'mecanicos_workshops' => ['Cadastros do Mecânicos', 'Toda oficina nova, antes de aparecer no mapa e na busca.'],
    ];

    public function on(string $sector): bool
    {
        $all = Cache::remember(self::KEY, 60, fn () => (array) SystemSetting::getValue(self::KEY, []));

        return (bool) ($all[$sector] ?? true);
    }

    /** @return array<int, array{key: string, label: string, help: string, enabled: bool, waiting: int}> */
    public function describe(): array
    {
        return collect(self::SECTORS)->map(fn ($m, $k) => ['key' => $k, 'label' => $m[0], 'help' => $m[1], 'enabled' => $this->on($k), 'waiting' => $this->waiting($k)->count()])->values()->all();
    }

    /** Liga ou desliga um setor. Ao desligar, o que estava esperando vai ao ar. Devolve quantos foram liberados. */
    public function set(string $sector, bool $enabled, int $userId): int
    {
        return DB::transaction(function () use ($sector, $enabled, $userId) {
            $row = SystemSetting::firstOrNew(['key' => self::KEY]);
            $row->fill(['value' => array_merge((array) ($row->value ?? []), [$sector => $enabled]), 'is_public' => false, 'updated_by' => $userId])->save();
            Cache::forget(self::KEY);

            return $enabled ? 0 : $this->release($sector);
        });
    }

    /** Categoria regulada (farmácia) nunca é liberada pela chave: depende de licença conferida. */
    private static function deliveryWaiting()
    {
        return DeliveryStore::whereIn('status', ['pending', 'reviewing'])->where(fn ($q) => $q->whereNotNull('license_verified_at')->orWhereDoesntHave('categories', fn ($c) => $c->where('regulated', true)));
    }

    private function waiting(string $sector)
    {
        return match ($sector) {
            'carangos' => CarListing::where('status', 'review'),
            'carangos_events' => CarEvent::where('status', 'pending'),
            'gambiras' => GambiraListing::where('status', 'review'),
            'botecos_places' => BotecoPlace::where('status', 'pending'),
            'delivery_stores' => self::deliveryWaiting(),
            'mecanicos_workshops' => MechanicWorkshop::whereIn('status', ['pending', 'reviewing']),
        };
    }

    private function release(string $sector): int
    {
        $now = now();

        return match ($sector) {
            'carangos' => CarListing::where('status', 'review')->update(['status' => 'published', 'review_reasons' => null, 'published_at' => DB::raw('COALESCE(published_at, '.DB::getPdo()->quote($now->toDateTimeString()).')'),
                'expires_at' => DB::raw('COALESCE(expires_at, '.DB::getPdo()->quote($now->copy()->addDays((int) config('onibus.carangos.listing_days'))->toDateTimeString()).')')]),
            'carangos_events' => CarEvent::where('status', 'pending')->update(['status' => 'published', 'published_at' => DB::raw('COALESCE(published_at, '.DB::getPdo()->quote($now->toDateTimeString()).')')]),
            'gambiras' => GambiraListing::where('status', 'review')->update(['status' => 'active', 'review_reasons' => null]),
            'delivery_stores' => self::deliveryWaiting()->update(['status' => 'approved', 'review_note' => null, 'approved_at' => DB::raw('COALESCE(approved_at, '.DB::getPdo()->quote($now->toDateTimeString()).')')]),
            'mecanicos_workshops' => MechanicWorkshop::whereIn('status', ['pending', 'reviewing'])->update(['status' => 'approved', 'review_note' => null, 'approved_at' => DB::raw('COALESCE(approved_at, '.DB::getPdo()->quote($now->toDateTimeString()).')')]),
            'botecos_places' => BotecoPlace::where('status', 'pending')->update(['status' => 'published', 'review_note' => null, 'published_at' => DB::raw('COALESCE(published_at, '.DB::getPdo()->quote($now->toDateTimeString()).')')]),
        };
    }
}

<?php

namespace App\Domains\Delivery\Services;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Administration\Services\PrepublishModeration;
use App\Domains\Botecos\Engine\BtError;
use App\Domains\Botecos\Engine\Hours;
use App\Domains\Botecos\Services\BtMedia;
use App\Domains\Delivery\Engine\DlError;
use App\Domains\Delivery\Engine\Freight;
use App\Domains\Delivery\Engine\OrderFlow;
use App\Domains\Delivery\Models\Category;
use App\Domains\Delivery\Models\City;
use App\Domains\Delivery\Models\Member;
use App\Domains\Delivery\Models\PaymentAccount;
use App\Domains\Delivery\Models\Store;
use App\Domains\Delivery\Models\Zone;
use App\Domains\Delivery\Support\DlCatalog;
use App\Domains\Delivery\Support\DlRegion;
use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Cadastro da loja: dados, funcionamento, entrega, equipe, envio para análise e decisão. */
class StoreService
{
    public function __construct(private readonly BtMedia $media, private readonly AuditLogger $audit, private readonly PrepublishModeration $moderation) {}

    public static function forgetCache(): void
    {
        foreach (['dl:sitemap', 'dl:cities'] as $k) {
            Cache::forget($k);
        }
    }

    public function create(User $u, array $d): Store
    {
        $max = (int) config('onibus.delivery.max_stores_per_owner');
        if (! DlAccess::staff($u, 'stores') && Store::where('owner_user_id', $u->id)->count() >= $max) {
            throw new TrackingException('too_many_stores', "Cada conta pode ter até {$max} lojas. Fale com a equipe para liberar mais.", 422);
        }

        return DB::transaction(function () use ($u, $d) {
            $s = Store::create(['owner_user_id' => $u->id, 'name' => DlCatalog::clean($d['name'], 120) ?? 'Loja', 'slug' => $this->freeSlug($d['name'], null, null), 'hours' => Hours::normalizeWeek([]), 'door_payments' => []]);
            Member::create(['store_id' => $s->id, 'user_id' => $u->id, 'invited_email' => mb_strtolower((string) $u->email), 'role' => 'owner', 'status' => 'active']);
            $this->audit->log('delivery.store_created', $s, [], $u->id);

            return $this->update($s, array_diff_key($d, ['name' => 1]), $u->id);
        });
    }

    private function freeSlug(string $name, ?string $city, ?int $except): string
    {
        $base = trim(substr(Str::slug($name) ?: 'loja', 0, 60), '-').($city ? "-{$city}" : '');
        for ($slug = $base, $i = 2; Store::withTrashed()->where('slug', $slug)->when($except, fn ($q) => $q->where('id', '!=', $except))->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }

    public function update(Store $s, array $d, int $by): Store
    {
        $f = [];
        foreach (['name' => 120, 'legal_name' => 160, 'responsible_name' => 120, 'about' => 1500, 'address' => 200, 'address_number' => 20, 'complement' => 100, 'neighborhood' => 120] as $k => $max) {
            if (array_key_exists($k, $d)) {
                $f[$k] = DlCatalog::clean($d[$k], $max);
            }
        }
        if (array_key_exists('name', $f) && ! $f['name']) {
            throw new TrackingException('invalid_name', 'Informe o nome da loja.', 422);
        }
        if (array_key_exists('email', $d)) {
            $f['email'] = $d['email'] ? mb_strtolower(trim($d['email'])) : null;
        }
        foreach (['phone' => 'Telefone', 'whatsapp' => 'WhatsApp'] as $k => $label) {
            if (array_key_exists($k, $d)) {
                $f[$k] = trim((string) $d[$k]) === '' ? null : (DlCatalog::phone($d[$k]) ?? throw new TrackingException('invalid_phone', "{$label} inválido. Informe com DDD, por exemplo (61) 99999-9999.", 422));
            }
        }
        if (array_key_exists('document', $d)) {
            $doc = trim((string) $d['document']) === '' ? null : (DlCatalog::document($d['document']) ?? throw new TrackingException('invalid_document', 'CPF ou CNPJ inválido. Confira os números.', 422));
            $f['document'] = $doc;
            $f['document_hash'] = $doc ? DlCatalog::hash('document', $doc) : null;
        }
        if (array_key_exists('zip', $d)) {
            $zip = (string) preg_replace('/\D/', '', (string) $d['zip']);
            if ($zip !== '' && strlen($zip) !== 8) {
                throw new TrackingException('invalid_zip', 'O CEP precisa ter 8 números.', 422);
            }
            $f['zip'] = $zip ?: null;
        }
        if (array_key_exists('municipality_id', $d)) {
            $city = $d['municipality_id'] ? Municipality::findOrFail($d['municipality_id']) : null;
            if ($city && $s->municipality_id !== $city->id && ! City::where('municipality_id', $city->id)->where('active', true)->exists()) {
                throw new TrackingException('city_not_served', "O Delivery Food ainda não atende {$city->name}. Fale com a equipe para abrir a cidade.", 422);
            }
            $f['municipality_id'] = $city?->id;
            $f['timezone'] = DlRegion::timezone($city?->uf);
        }
        if (array_key_exists('lat', $d) || array_key_exists('lng', $d)) {
            $ok = isset($d['lat'], $d['lng']);
            $f['lat'] = $ok ? round((float) $d['lat'], 7) : null;
            $f['lng'] = $ok ? round((float) $d['lng'], 7) : null;
        }
        // Endereço da página acompanha nome e cidade até a primeira aprovação; depois não muda (links e QR Code)
        if (! $s->approved_at && (isset($f['name']) || array_key_exists('municipality_id', $f))) {
            $cityId = array_key_exists('municipality_id', $f) ? $f['municipality_id'] : $s->municipality_id;
            $f['slug'] = $this->freeSlug($f['name'] ?? $s->name, $cityId ? Municipality::whereKey($cityId)->value('slug') : null, $s->id);
        }
        $s->fill($f);
        $this->assertUnique($s);
        DB::transaction(function () use ($s, $d) {
            $s->save();
            if (array_key_exists('category_ids', $d)) {
                $before = $s->categories()->where('regulated', true)->pluck('dl_categories.id')->all();
                $ids = Category::where('active', true)->whereIn('id', (array) $d['category_ids'])->pluck('id')->all();
                $s->categories()->sync($ids);
                $main = (int) ($d['main_category_id'] ?? $s->main_category_id);
                $s->update(['main_category_id' => in_array($main, $ids, true) ? $main : ($ids[0] ?? null)]);
                // Entrou em categoria regulada depois de aprovada: volta para a equipe conferir a licença
                $new = Category::where('regulated', true)->whereIn('id', array_diff($ids, $before))->exists();
                if ($new && ! $s->license_verified_at && $s->status === 'approved') {
                    $s->update(['status' => 'pending', 'review_note' => 'Categoria que exige licença: a equipe precisa conferir.']);
                }
            }
        });
        $this->audit->log('delivery.store_updated', $s, ['fields' => array_keys($d)], $by);
        self::forgetCache();

        return $s->refresh();
    }

    private function assertUnique(Store $s): void
    {
        if ($s->document_hash && $s->zip && $s->address_number
            && Store::where('document_hash', $s->document_hash)->where('zip', $s->zip)->where('address_number', $s->address_number)->where('id', '!=', $s->id)->exists()) {
            throw new TrackingException('duplicate_store', 'Já existe uma loja com este CPF/CNPJ neste endereço. Se ela é sua, peça acesso ao responsável ou fale com a equipe.', 409);
        }
    }

    // ------------------------------------------------------------------ funcionamento e entrega

    /** Horários, preparo, entrega, formas de pagamento na porta e fidelidade. */
    public function operation(Store $s, array $d, int $by): Store
    {
        $f = array_intersect_key($d, array_flip(['pickup', 'delivers', 'delivery_mode', 'min_order_cents', 'prep_min', 'prep_max', 'max_open_orders', 'auto_accept', 'online_payment']));
        try {
            if (array_key_exists('hours', $d)) {
                $f['hours'] = Hours::normalizeWeek((array) $d['hours']);
            }
            if (array_key_exists('freight', $d)) {
                $f['freight'] = Freight::normalize((array) $d['freight']);
            }
        } catch (BtError|DlError $e) {
            throw new TrackingException($e->key, $e->getMessage(), 422);
        }
        if (array_key_exists('door_payments', $d)) {
            $f['door_payments'] = array_values(array_intersect(['cash', 'card', 'pix'], (array) $d['door_payments']));
        }
        if (array_key_exists('loyalty', $d)) {
            $l = (array) $d['loyalty'];
            $f['loyalty'] = ['enabled' => ! empty($l['enabled']), 'points_per_real' => max(1, min(100, (int) ($l['points_per_real'] ?? 1))), 'reward_points' => max(1, min(1000000, (int) ($l['reward_points'] ?? 100))), 'reward_cents' => max(0, min(100000, (int) ($l['reward_cents'] ?? 0)))];
            if ($f['loyalty']['enabled'] && ! $f['loyalty']['reward_cents']) {
                throw new TrackingException('invalid_loyalty', 'Informe quanto vale o prêmio em reais.', 422);
            }
        }
        $s->fill($f);
        if ($s->prep_max < $s->prep_min) {
            throw new TrackingException('invalid_prep', 'O tempo máximo de preparo precisa ser maior que o mínimo.', 422);
        }
        if (! $s->pickup && ! $s->delivers) {
            throw new TrackingException('no_mode', 'Ligue a entrega, a retirada ou as duas.', 422);
        }
        if ($s->delivers && ! $s->freight) {
            throw new TrackingException('no_freight', 'Para entregar, configure a taxa e o raio de entrega.', 422);
        }
        if ($s->delivers && $s->delivery_mode === 'network' && ! $this->networkReady($s)) {
            throw new TrackingException('network_off', 'Os entregadores do Delivery Food ainda não atendem a sua cidade. Use a entrega da loja.', 422);
        }
        if ($s->online_payment && ! PaymentAccount::where('store_id', $s->id)->where('status', 'connected')->exists()) {
            throw new TrackingException('mp_not_connected', 'Conecte primeiro a conta do Mercado Pago da loja.', 422);
        }
        $s->save();
        $this->audit->log('delivery.store_operation', $s, ['fields' => array_keys($d)], $by);
        self::forgetCache();

        return $s;
    }

    public function networkReady(Store $s): bool
    {
        $c = City::where('municipality_id', $s->municipality_id)->first();

        return $c && $c->courier_network && Freight::courierPay($c->courier_rule, 1000) !== null;
    }

    /** @param list<array{municipality_id:int, neighborhood:string, fee_cents:int, blocked:bool}> $zones */
    public function zones(Store $s, array $zones, int $by): void
    {
        $rows = [];
        foreach ($zones as $z) {
            $name = DlCatalog::clean($z['neighborhood'], 120);
            if (! $name) {
                continue;
            }
            $key = DlCatalog::key($name);
            $rows["{$z['municipality_id']}:{$key}"] = ['store_id' => $s->id, 'municipality_id' => $z['municipality_id'], 'neighborhood' => $name, 'neighborhood_key' => $key, 'fee_cents' => (int) $z['fee_cents'], 'blocked' => ! empty($z['blocked'])];
        }
        DB::transaction(function () use ($s, $rows) {
            Zone::where('store_id', $s->id)->delete();
            foreach ($rows as $r) {
                Zone::create($r);
            }
        });
        $this->audit->log('delivery.store_zones', $s, ['count' => count($rows)], $by);
    }

    /** Parar ou voltar a receber pedidos. Com minutos, volta sozinha. */
    public function pause(Store $s, bool $on, ?int $minutes, int $by): void
    {
        $s->update(['paused' => $on, 'paused_until' => $on && $minutes ? now()->addMinutes($minutes) : null]);
        $this->audit->log($on ? 'delivery.store_paused' : 'delivery.store_resumed', $s, ['minutes' => $minutes], $by);
    }

    /**
     * A loja aceita pedido agora? Fonte única: cartão, página, cotação e criação do pedido usam esta resposta.
     *
     * @return array{ok:bool, reason:?string, label:string, until:?string, next_day:?string, next_at:?string}
     */
    public static function openNow(Store $s, ?int $openOrders = null): array
    {
        $n = Carbon::now($s->timezone);
        $h = Hours::status($s->hours ?? [], strtolower($n->format('D')), $n->hour * 60 + $n->minute);
        $out = fn (bool $ok, ?string $reason, string $label) => ['ok' => $ok, 'reason' => $reason, 'label' => $label, 'until' => $h['until'], 'next_day' => $h['next_day'], 'next_at' => $h['next_at']];
        if ($s->status !== 'approved') {
            return $out(false, 'offline', 'Fora do ar');
        }
        if (! $h['open']) {
            return $out(false, 'closed', 'Fechada agora');
        }
        if ($s->isPaused()) {
            return $out(false, 'paused', 'Não está aceitando pedidos agora');
        }
        if ($s->max_open_orders !== null && ($openOrders ?? self::openOrders($s->id)) >= $s->max_open_orders) {
            return $out(false, 'full', 'Cozinha cheia: tente de novo em alguns minutos');
        }

        return $out(true, null, $h['until'] === '24:00' ? 'Aberta agora' : "Aberta até {$h['until']}");
    }

    public static function openOrders(int $storeId): int
    {
        return DB::table('dl_orders')->where('store_id', $storeId)->whereIn('status', array_diff(OrderFlow::OPEN, ['on_the_way']))->count();
    }

    // ------------------------------------------------------------------ análise

    public function missing(Store $s): array
    {
        $out = [];
        foreach (['responsible_name' => 'Nome do responsável', 'document' => 'CPF ou CNPJ', 'municipality_id' => 'Cidade', 'neighborhood' => 'Bairro', 'address' => 'Endereço', 'zip' => 'CEP', 'about' => 'Descrição'] as $k => $label) {
            $s->{$k} || $out[] = $label;
        }
        ($s->whatsapp || $s->phone) || $out[] = 'WhatsApp ou telefone';
        $s->lat !== null || $out[] = 'Ponto no mapa';
        $s->categories()->exists() || $out[] = 'Categoria';
        collect($s->hours ?? [])->flatten()->isNotEmpty() || $out[] = 'Horário de funcionamento';
        $s->products()->where('active', true)->exists() || $out[] = 'Pelo menos um produto';
        ($s->online_payment || $s->door_payments) || $out[] = 'Forma de pagamento';

        return $out;
    }

    public function needsLicense(Store $s): bool
    {
        return ! $s->license_verified_at && $s->categories()->where('regulated', true)->exists();
    }

    public function submit(Store $s, int $by): Store
    {
        if (! in_array($s->status, ['draft', 'rejected'], true)) {
            throw new TrackingException('invalid_status', 'Este cadastro já foi enviado.', 409);
        }
        if ($missing = $this->missing($s)) {
            throw new TrackingException('not_ready', 'Antes de enviar, complete: '.implode(', ', $missing).'.', 422);
        }
        $direct = ! $this->moderation->on('delivery_stores') && ! $this->needsLicense($s);
        $s->update(['status' => $direct ? 'approved' : 'pending', 'submitted_at' => now(), 'review_note' => null] + ($direct ? ['approved_at' => $s->approved_at ?? now()] : []));
        $this->audit->log($direct ? 'delivery.store_approved' : 'delivery.store_submitted', $s, [], $by);
        self::forgetCache();

        return $s;
    }

    public function decide(Store $s, string $decision, ?string $note, int $by): Store
    {
        $from = ['review' => ['pending'], 'approve' => ['pending', 'reviewing', 'rejected', 'suspended', 'draft'], 'reject' => ['pending', 'reviewing'], 'suspend' => ['approved', 'pending', 'reviewing']][$decision];
        if (! in_array($s->status, $from, true)) {
            throw new TrackingException('invalid_status', 'Essa decisão não vale para a situação atual do cadastro.', 409);
        }
        $note = DlCatalog::clean($note, 400);
        if (in_array($decision, ['reject', 'suspend'], true) && ! $note) {
            throw new TrackingException('reason_required', 'Escreva o motivo: a loja vê este texto.', 422);
        }
        if ($decision === 'approve') {
            if ($missing = $this->missing($s)) {
                throw new TrackingException('not_ready', 'Cadastro incompleto: '.implode(', ', $missing).'.', 422);
            }
            if ($this->needsLicense($s)) {
                throw new TrackingException('license_required', 'Esta categoria exige licença. Registre o que foi conferido antes de aprovar.', 422);
            }
        }
        $s->update(match ($decision) {
            'review' => ['status' => 'reviewing'],
            'approve' => ['status' => 'approved', 'approved_at' => $s->approved_at ?? now(), 'review_note' => null],
            'reject' => ['status' => 'rejected', 'review_note' => $note],
            'suspend' => ['status' => 'suspended', 'review_note' => $note],
        });
        $this->audit->log("delivery.store_{$decision}", $s, ['note' => $note], $by);
        self::forgetCache();

        return $s;
    }

    /** Sai do ar e guarda o histórico de pedidos (dados fiscais e de acerto). */
    public function delete(Store $s, int $by): void
    {
        if ($s->orders()->whereIn('status', [...OrderFlow::OPEN, ...OrderFlow::UNPAID, 'payment_approved', 'refund_requested'])->exists()) {
            throw new TrackingException('has_orders', 'Há pedidos em andamento. Conclua ou cancele antes de apagar a loja.', 409);
        }
        DB::transaction(function () use ($s, $by) {
            PaymentAccount::where('store_id', $s->id)->delete();
            $s->update(['paused' => true, 'online_payment' => false]);
            $s->delete();
            $this->audit->log('delivery.store_deleted', $s, ['name' => $s->name], $by);
        });
        self::forgetCache();
    }

    // ------------------------------------------------------------------ imagens e equipe

    public function logo(Store $s, UploadedFile $file): void
    {
        $path = $this->media->single($file, "delivery/{$s->id}", 320, 160);
        BtMedia::delete($s->logo_path);
        $s->update(['logo_path' => $path]);
    }

    public function cover(Store $s, UploadedFile $file): void
    {
        $r = $this->media->gallery($file, "delivery/{$s->id}/capa");
        BtMedia::delete($s->cover_path, $s->cover_widths);
        $s->update(['cover_path' => $r['path'], 'cover_widths' => $r['widths']]);
    }

    public function invite(Store $s, string $email, string $role, int $by): void
    {
        $email = mb_strtolower(trim($email));
        if ($s->members()->count() >= (int) config('onibus.delivery.max_team')) {
            throw new TrackingException('team_full', 'Limite de pessoas na equipe atingido.', 422);
        }
        $m = Member::where('store_id', $s->id)->where('invited_email', $email)->first();
        if ($m?->role === 'owner') {
            throw new TrackingException('is_owner', 'Esta pessoa já é a responsável pela loja.', 422);
        }
        Member::updateOrCreate(['store_id' => $s->id, 'invited_email' => $email], ['role' => $role] + ($m ? [] : ['status' => 'invited']));
        $this->audit->log('delivery.member_invited', $s, ['role' => $role], $by);
    }

    public function removeMember(Store $s, int $id, int $by): void
    {
        $m = Member::where('store_id', $s->id)->findOrFail($id);
        if ($m->role === 'owner') {
            throw new TrackingException('is_owner', 'O responsável não pode sair da equipe.', 422);
        }
        $m->delete();
        $this->audit->log('delivery.member_removed', $s, ['member' => $id], $by);
    }

    public function answerInvite(User $u, int $id, bool $accept): void
    {
        $m = Member::where('status', 'invited')->where('invited_email', mb_strtolower((string) $u->email))->findOrFail($id);
        $accept ? $m->update(['status' => 'active', 'user_id' => $u->id]) : $m->delete();
        $this->audit->log($accept ? 'delivery.member_joined' : 'delivery.member_declined', $m, [], $u->id);
    }
}

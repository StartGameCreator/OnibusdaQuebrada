<?php

namespace App\Domains\Rides\Services;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Identity\Models\User;
use App\Domains\Messenger\Events\MessengerEvent;
use App\Domains\Rides\Models\Ride;
use App\Domains\Rides\Models\RideDriver;
use App\Domains\Rides\Models\RideDriverDoc;
use App\Domains\Rides\Models\RideTariff;
use App\Domains\Rides\Models\RideVehicle;
use App\Domains\Rides\Support\RideCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Cadastro e rotina do motorista (ADR-059). Regras:
 * - Entra pela conta Google. Só fica "disponível" (radar) depois de aprovado pela equipe, com veículo aprovado,
 *   tabela de preço preenchida e a localização sendo enviada com o app aberto (sem rastreio em segundo plano, regra 6).
 * - Documentos (CNH com EAR, CRLV, antecedentes, selfie) ficam em disco privado; só a equipe vê (auditado).
 * - Preço: cada motorista define a própria tabela por categoria (regra 11: valores vêm do banco, nada fixo no código).
 */
class DriverService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function forUser(User $u): ?RideDriver
    {
        return RideDriver::where('user_id', $u->id)->first();
    }

    public function mustBe(User $u): RideDriver
    {
        return $this->forUser($u) ?? throw new TrackingException('not_driver', 'Faça seu cadastro de motorista primeiro.', 404);
    }

    public function saveProfile(User $u, array $d): RideDriver
    {
        $phone = preg_replace('/\D/', '', $d['phone']) ?? '';
        if (strlen($phone) < 10 || strlen($phone) > 13) {
            throw new TrackingException('invalid_phone', 'Informe um celular com DDD.', 422);
        }
        $driver = $this->forUser($u);
        $data = ['display_name' => trim($d['display_name']), 'phone' => $phone, 'municipality_id' => $d['municipality_id']];
        if (! $driver) {
            return RideDriver::create($data + ['user_id' => $u->id, 'status' => 'draft']);
        }
        $driver->update($data);

        return $driver;
    }

    public function savePayments(RideDriver $d, array $p): RideDriver
    {
        $pix = isset($p['pix_key']) ? trim((string) $p['pix_key']) : null;
        if (! empty($p['accepts_pix']) && ! $pix && ! $d->pix_key) {
            throw new TrackingException('pix_key_required', 'Informe sua chave Pix para aceitar Pix.', 422);
        }
        if ($pix) {
            $this->validatePix($pix, $p['pix_key_type'] ?? '');
        }
        if (empty($p['accepts_cash']) && empty($p['accepts_pix']) && empty($p['accepts_card'])) {
            throw new TrackingException('no_payment', 'Escolha pelo menos uma forma de pagamento.', 422);
        }
        $d->update(array_filter([
            'accepts_cash' => (bool) ($p['accepts_cash'] ?? false), 'accepts_pix' => (bool) ($p['accepts_pix'] ?? false), 'accepts_card' => (bool) ($p['accepts_card'] ?? false),
            'pix_key' => $pix ?: null, 'pix_key_type' => $pix ? $p['pix_key_type'] : null, 'pix_name' => isset($p['pix_name']) ? mb_substr(trim($p['pix_name']), 0, 80) : null,
        ], fn ($v) => $v !== null));

        return $d;
    }

    private function validatePix(string $k, string $type): void
    {
        $digits = preg_replace('/\D/', '', $k) ?? '';
        $ok = match ($type) {
            'cpf' => strlen($digits) === 11,
            'cnpj' => strlen($digits) === 14,
            'phone' => strlen($digits) >= 10 && strlen($digits) <= 13,
            'email' => filter_var($k, FILTER_VALIDATE_EMAIL) !== false,
            'random' => (bool) preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $k),
            default => false,
        };
        if (! $ok) {
            throw new TrackingException('invalid_pix', 'Chave Pix não confere com o tipo escolhido.', 422);
        }
    }

    public function saveVehicle(RideDriver $d, array $v, ?RideVehicle $vehicle = null): RideVehicle
    {
        $plate = RideCatalog::plate($v['plate']) ?? throw new TrackingException('invalid_plate', 'Placa inválida (ABC1234 ou ABC1D23).', 422);
        $cats = array_values(array_unique(array_filter($v['categories'], fn ($c) => isset(RideCatalog::CATEGORIES[$c]) && in_array($v['kind'], RideCatalog::CATEGORIES[$c][2], true))));
        if (! $cats) {
            throw new TrackingException('invalid_categories', 'Escolha categorias que combinam com o tipo do veículo.', 422);
        }
        if (in_array('xl', $cats, true) && (int) $v['seats'] < 6) {
            throw new TrackingException('xl_seats', 'Carro grande precisa de pelo menos 6 lugares.', 422);
        }
        $taken = RideVehicle::where('plate', $plate)->where('ride_driver_id', '!=', $d->id)->where('status', '!=', 'rejected')->exists();
        if ($taken) {
            throw new TrackingException('plate_in_use', 'Esta placa já está com outro motorista. Fale com a equipe se for engano.', 422);
        }
        $data = ['kind' => $v['kind'], 'plate' => $plate, 'make' => trim($v['make']), 'model' => trim($v['model']), 'color' => trim($v['color']), 'year' => (int) $v['year'],
            'seats' => $v['kind'] === 'moto' ? 1 : (int) $v['seats'], 'cargo_note' => $v['cargo_note'] ?? null, 'categories' => $cats];
        if ($vehicle) {
            // Trocar placa ou tipo volta para conferência
            $recheck = $vehicle->plate !== $plate || $vehicle->kind !== $v['kind'];
            $vehicle->update($data + ($recheck ? ['status' => 'pending', 'review_note' => null] : []));

            return $vehicle;
        }

        return $d->vehicles()->create($data + ['status' => 'pending']);
    }

    public function removeVehicle(RideDriver $d, RideVehicle $v): void
    {
        if ($d->online_vehicle_id === $v->id && $d->is_online) {
            throw new TrackingException('vehicle_in_use', 'Fique indisponível antes de remover este veículo.', 422);
        }
        RideDriverDoc::where('ride_vehicle_id', $v->id)->get()->each(fn ($doc) => $this->dropDoc($doc));
        $v->update(['active' => false]);
    }

    public function uploadDoc(RideDriver $d, string $kind, UploadedFile $file, ?int $vehicleId, ?string $validUntil): RideDriverDoc
    {
        if (! isset(RideCatalog::DOCS[$kind])) {
            throw new TrackingException('invalid_doc', 'Tipo de documento inválido.', 422);
        }
        if ($kind === 'crlv' && ! $vehicleId) {
            throw new TrackingException('crlv_vehicle', 'Escolha o veículo do CRLV.', 422);
        }
        if ($vehicleId && ! $d->vehicles()->whereKey($vehicleId)->exists()) {
            throw new TrackingException('invalid_vehicle', 'Veículo não encontrado.', 404);
        }
        $vehicleId = $kind === 'crlv' ? $vehicleId : null;
        RideDriverDoc::where('ride_driver_id', $d->id)->where('kind', $kind)->where('ride_vehicle_id', $vehicleId)->get()->each(fn ($doc) => $this->dropDoc($doc));
        $path = $file->storeAs("rides-private/{$d->id}", Str::uuid().'.'.($file->guessExtension() ?: 'bin'), 'local');
        $doc = RideDriverDoc::create(['ride_driver_id' => $d->id, 'ride_vehicle_id' => $vehicleId, 'kind' => $kind, 'path' => $path,
            'mime' => $file->getMimeType() ?: 'application/octet-stream', 'valid_until' => $validUntil, 'status' => 'pending']);
        // Documento novo de motorista aprovado volta para conferência, mas não derruba o cadastro
        $this->audit->log('rides.doc_uploaded', $d, ['kind' => $kind, 'doc_id' => $doc->id], $d->user_id);

        return $doc;
    }

    public function dropDoc(RideDriverDoc $doc): void
    {
        if ($doc->path !== '') {
            Storage::disk('local')->delete($doc->path);
        }
        $doc->delete();
    }

    public function saveTariff(RideDriver $d, string $category, array $t): RideTariff
    {
        if (! isset(RideCatalog::CATEGORIES[$category])) {
            throw new TrackingException('invalid_category', 'Categoria inválida.', 422);
        }
        foreach (RideCatalog::TARIFF_LIMITS as $k => $max) {
            if (isset($t[$k]) && ((int) $t[$k] < 0 || (int) $t[$k] > $max)) {
                throw new TrackingException('tariff_limit', 'Confira os valores da tabela: algum está fora do normal.', 422);
            }
        }
        if ((int) $t['min_cents'] < 100) {
            throw new TrackingException('tariff_min', 'A corrida mínima precisa ser de pelo menos R$ 1,00.', 422);
        }

        return RideTariff::updateOrCreate(['ride_driver_id' => $d->id, 'category' => $category], [
            'base_cents' => (int) $t['base_cents'], 'per_km_cents' => (int) $t['per_km_cents'], 'per_min_cents' => (int) ($t['per_min_cents'] ?? 0),
            'min_cents' => (int) $t['min_cents'], 'helper_cents' => $category === 'freight' ? (int) ($t['helper_cents'] ?? 0) : null, 'active' => (bool) ($t['active'] ?? true),
        ]);
    }

    /** Muda só o valor do km de uma tabela já preenchida. Corridas já pedidas mantêm o preço combinado. */
    public function saveKmPrice(RideDriver $d, string $category, int $cents): RideTariff
    {
        $t = $d->tariffs()->where('category', $category)->where('active', true)->first()
            ?? throw new TrackingException('no_tariff', 'Preencha primeiro a tabela de preço desta categoria.', 422);
        if ($cents < 1 || $cents > RideCatalog::TARIFF_LIMITS['per_km_cents']) {
            throw new TrackingException('tariff_limit', 'Confira o valor do km: está fora do normal.', 422);
        }
        $t->update(['per_km_cents' => $cents]);

        return $t;
    }

    /** O que falta para mandar para a equipe / ficar disponível. */
    public function checklist(RideDriver $d): array
    {
        $docs = $d->docs()->get();
        $vehicles = $d->vehicles()->where('active', true)->get();
        $has = fn (string $k) => $docs->where('kind', $k)->whereIn('status', ['pending', 'approved'])->isNotEmpty();
        $crlvOk = $vehicles->isNotEmpty() && $vehicles->every(fn ($v) => $docs->where('kind', 'crlv')->where('ride_vehicle_id', $v->id)->whereIn('status', ['pending', 'approved'])->isNotEmpty());
        $tariffs = $d->tariffs()->where('active', true)->pluck('category')->all();
        $vehicleCats = $vehicles->pluck('categories')->flatten()->unique()->values()->all();

        return [
            'profile' => true,
            'vehicle' => $vehicles->isNotEmpty(),
            'cnh' => $has('cnh'), 'crlv' => $crlvOk, 'criminal' => $has('criminal'), 'selfie' => $has('selfie'),
            'tariff' => count(array_intersect($tariffs, $vehicleCats)) > 0,
            'payment' => $d->payments() !== [],
        ];
    }

    public function submit(RideDriver $d): RideDriver
    {
        $missing = array_keys(array_filter($this->checklist($d), fn ($ok) => ! $ok));
        if ($missing) {
            throw new TrackingException('incomplete', 'Ainda falta: '.implode(', ', $missing).'.', 422);
        }
        if (! in_array($d->status, ['draft', 'rejected'], true)) {
            throw new TrackingException('already_submitted', 'Seu cadastro já está com a equipe.', 422);
        }
        $d->update(['status' => 'pending', 'review_note' => null]);
        $this->audit->log('rides.driver_submitted', $d, [], $d->user_id);

        return $d;
    }

    /** Ficar disponível: aparece no radar dos passageiros. */
    public function goOnline(RideDriver $d, int $vehicleId, float $lat, float $lng): RideDriver
    {
        if (! $d->approved()) {
            throw new TrackingException('not_approved', 'Seu cadastro ainda não foi aprovado pela equipe.', 403);
        }
        $v = $d->vehicles()->whereKey($vehicleId)->where('active', true)->first();
        if (! $v || $v->status !== 'approved') {
            throw new TrackingException('vehicle_not_approved', 'Escolha um veículo aprovado.', 422);
        }
        $cats = $d->tariffs()->where('active', true)->whereIn('category', $v->categories ?? [])->exists();
        if (! $cats) {
            throw new TrackingException('no_tariff', 'Preencha sua tabela de preço para as categorias deste veículo.', 422);
        }
        $this->validPoint($lat, $lng);
        $d->update(['is_online' => true, 'online_since' => $d->is_online ? $d->online_since : now(), 'online_vehicle_id' => $v->id,
            'live_lat' => $lat, 'live_lng' => $lng, 'live_at' => now()]);

        return $d;
    }

    public function goOffline(RideDriver $d): RideDriver
    {
        if ($d->current_ride_id && Ride::whereKey($d->current_ride_id)->whereIn('status', ['accepted', 'arrived', 'in_progress'])->exists()) {
            throw new TrackingException('ride_in_progress', 'Termine ou cancele a corrida atual antes de sair.', 422);
        }
        // Posição apagada ao sair (regra 3: localização só durante a sessão de trabalho)
        $d->update(['is_online' => false, 'online_since' => null, 'live_lat' => null, 'live_lng' => null, 'live_heading' => null, 'live_accuracy_m' => null, 'live_at' => null]);

        return $d;
    }

    /** Posição com o app aberto. Se houver corrida, o passageiro recebe em tempo real. */
    public function ping(RideDriver $d, float $lat, float $lng, ?int $heading, ?int $accuracy): void
    {
        if (! $d->is_online) {
            throw new TrackingException('offline', 'Você está indisponível.', 422);
        }
        $this->validPoint($lat, $lng);
        $d->update(['live_lat' => $lat, 'live_lng' => $lng, 'live_heading' => $heading, 'live_accuracy_m' => $accuracy, 'live_at' => now()]);
        if ($d->current_ride_id) {
            $ride = Ride::find($d->current_ride_id);
            if ($ride && in_array($ride->status, ['accepted', 'arrived', 'in_progress'], true)) {
                event(new MessengerEvent('ride.driver_location', ['ride_id' => $ride->id, 'lat' => round($lat, 5), 'lng' => round($lng, 5), 'heading' => $heading], [$ride->passenger_id]));
            }
        }
    }

    private function validPoint(float $lat, float $lng): void
    {
        // Brasil (caixa larga)
        if ($lat < -34.5 || $lat > 5.6 || $lng < -74.5 || $lng > -28.0) {
            throw new TrackingException('invalid_point', 'Localização fora do Brasil.', 422);
        }
    }

    /** Desliga quem parou de mandar sinal ou passou do limite de horas. Chamado pela agenda. */
    public function sweep(): int
    {
        $stale = now()->subSeconds((int) config('onibus.rides.driver_stale_seconds') * 5);
        $long = now()->subHours((int) config('onibus.rides.max_online_hours'));
        $n = 0;
        RideDriver::where('is_online', true)->whereNull('current_ride_id')
            ->where(fn ($q) => $q->where('live_at', '<', $stale)->orWhereNull('live_at')->orWhere('online_since', '<', $long))
            ->get()->each(function (RideDriver $d) use (&$n) {
                $d->update(['is_online' => false, 'online_since' => null, 'live_lat' => null, 'live_lng' => null, 'live_heading' => null, 'live_at' => null]);
                $n++;
            });

        return $n;
    }

    public function view(RideDriver $d): array
    {
        $d->loadMissing(['municipality', 'vehicles' => fn ($q) => $q->where('active', true), 'tariffs', 'docs']);

        return [
            'id' => $d->id, 'display_name' => $d->display_name, 'phone' => $d->phone, 'status' => $d->status, 'review_note' => $d->review_note,
            'municipality' => $d->municipality ? ['id' => $d->municipality->id, 'name' => $d->municipality->name, 'uf' => $d->municipality->uf] : null,
            'accepts_cash' => $d->accepts_cash, 'accepts_pix' => $d->accepts_pix, 'accepts_card' => $d->accepts_card,
            'pix_key_masked' => $d->pix_key ? Str::mask($d->pix_key, '•', 3, max(0, mb_strlen($d->pix_key) - 6)) : null, 'pix_key_type' => $d->pix_key_type, 'pix_name' => $d->pix_name,
            'is_online' => $d->is_online, 'online_since' => $d->online_since?->toIso8601String(), 'online_vehicle_id' => $d->online_vehicle_id, 'current_ride_id' => $d->current_ride_id,
            'rating' => $d->rating_avg, 'ratings' => $d->rating_count, 'rides_done' => $d->rides_done, 'rides_cancelled' => $d->rides_cancelled,
            'vehicles' => $d->vehicles->map->card()->values(),
            'tariffs' => $d->tariffs->map(fn ($t) => $t->only(['category', 'base_cents', 'per_km_cents', 'per_min_cents', 'min_cents', 'helper_cents', 'active']))->values(),
            'docs' => $d->docs->map(fn ($x) => ['id' => $x->id, 'kind' => $x->kind, 'vehicle_id' => $x->ride_vehicle_id, 'status' => $x->status, 'note' => $x->review_note,
                'valid_until' => $x->valid_until?->toDateString(), 'sent_at' => $x->created_at?->toIso8601String()])->values(),
            'checklist' => $this->checklist($d),
        ];
    }

    /** Ganhos do motorista (o app não recebe nada: soma do que foi pago direto a ele). */
    public function earnings(RideDriver $d, int $days): array
    {
        $rows = Ride::where('ride_driver_id', $d->id)->where('status', 'completed')->where('completed_at', '>=', now()->subDays($days)->startOfDay())
            ->select(DB::raw('DATE(completed_at) as day'), 'payment_method', DB::raw('COUNT(*) as n'), DB::raw('SUM(COALESCE(final_cents, price_cents - discount_cents)) as cents'))
            ->groupBy('day', 'payment_method')->orderBy('day')->get();

        return ['days' => $days, 'total_cents' => (int) $rows->sum('cents'), 'rides' => (int) $rows->sum('n'),
            'by_method' => $rows->groupBy('payment_method')->map(fn ($g) => (int) $g->sum('cents')),
            'by_day' => $rows->groupBy('day')->map(fn ($g, $day) => ['day' => $day, 'cents' => (int) $g->sum('cents'), 'rides' => (int) $g->sum('n')])->values()];
    }
}

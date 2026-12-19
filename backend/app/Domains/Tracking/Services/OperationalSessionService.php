<?php

namespace App\Domains\Tracking\Services;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Company\Enums\MemberPosition;
use App\Domains\Fleet\Models\Vehicle;
use App\Domains\Fleet\Models\VehicleAssignment;
use App\Domains\Identity\Models\User;
use App\Domains\Tracking\Contracts\LivePositionStore;
use App\Domains\Tracking\Events\VehicleWentOffline;
use App\Domains\Tracking\Exceptions\TrackingException;
use App\Domains\Tracking\Models\OperationalSession;
use App\Domains\Transit\Models\LineVariant;
use App\Domains\Trip\Services\TerminalVisitTracker;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class OperationalSessionService
{
    public function __construct(
        private readonly LivePositionStore $live,
        private readonly AuditLogger $audit,
        private readonly TerminalVisitTracker $terminals,
    ) {}

    public function start(
        User $user,
        int $vehicleId,
        int $variantId,
        string $shift,
        string $source = 'pwa',
        ?string $deviceLabel = null,
        bool $replaceOwnSession = false,
    ): OperationalSession {
        if (! in_array($shift, VehicleAssignment::SHIFTS, true)) {
            throw new TrackingException('invalid_shift', 'Turno inválido.');
        }

        $vehicle = Vehicle::with('company')->find($vehicleId)
            ?? throw new TrackingException('vehicle_not_found', 'Veículo não encontrado.', 404);

        if (! $user->belongsToCompany($vehicle->company_id, MemberPosition::operators())) {
            throw new TrackingException('not_verified_operator', 'Seu vínculo com esta empresa ainda não foi aprovado.', 403);
        }

        if ($vehicle->status !== Vehicle::STATUS_ACTIVE) {
            throw new TrackingException('vehicle_not_operable', 'Este veículo ainda não está liberado para operação.');
        }

        if ($vehicle->company->operational_status !== 'active') {
            throw new TrackingException('company_inactive', 'A empresa está com a operação suspensa.');
        }

        $variant = LineVariant::with('line')->find($variantId)
            ?? throw new TrackingException('variant_not_found', 'Linha/sentido não encontrado.', 404);

        $line = $variant->line;
        if (! $line || ! $line->is_active || ($line->company_id !== null && $line->company_id !== $vehicle->company_id)) {
            throw new TrackingException('line_not_operated', 'Esta linha não é operada pela empresa do veículo.');
        }

        if ($line->is_demo !== $vehicle->is_demo) {
            throw new TrackingException('demo_mismatch', 'Não é permitido misturar veículos ou linhas de demonstração com dados reais.');
        }

        if ($source === 'simulator' && ! $vehicle->is_demo) {
            throw new TrackingException('simulator_requires_demo', 'O simulador só opera veículos de demonstração.');
        }

        return DB::transaction(function () use ($user, $vehicle, $variant, $shift, $source, $deviceLabel, $replaceOwnSession) {
            $own = OperationalSession::active()->where('user_id', $user->id)->lockForUpdate()->first();
            if ($own) {
                if (! $replaceOwnSession) {
                    throw new TrackingException('user_has_active_session', 'Você já tem uma operação ativa. Encerre-a antes de iniciar outra.', 409);
                }
                $this->end($own, 'replaced');
            }

            $busy = OperationalSession::active()->where('vehicle_id', $vehicle->id)->lockForUpdate()->exists();
            if ($busy) {
                throw new TrackingException('vehicle_in_use', 'Este veículo já está em operação com outro profissional.', 409);
            }

            try {
                $session = OperationalSession::create([
                    'public_id' => (string) Str::uuid(),
                    'user_id' => $user->id,
                    'company_id' => $vehicle->company_id,
                    'vehicle_id' => $vehicle->id,
                    'line_variant_id' => $variant->id,
                    'shift' => $shift,
                    'source' => $source,
                    'status' => OperationalSession::STATUS_ACTIVE,
                    'started_at' => now(),
                    'device_label' => $deviceLabel ? Str::limit($deviceLabel, 115, '') : null,
                    'is_demo' => $vehicle->is_demo,
                    'active_vehicle_key' => $vehicle->id,
                    'active_user_key' => $user->id,
                ]);
            } catch (QueryException) {
                // Corrida entre duas requisições: o índice único é a última barreira.
                throw new TrackingException('vehicle_in_use', 'Este veículo já está em operação.', 409);
            }

            $this->audit->log('tracking.session.started', $session, ['vehicle_id' => $vehicle->id, 'variant_id' => $variant->id], $user->id);

            return $session;
        });
    }

    public function end(OperationalSession $session, string $reason = 'user'): OperationalSession
    {
        if (! $session->isActive()) {
            return $session;
        }

        $session->forceFill([
            'status' => $reason === 'idle_timeout' ? OperationalSession::STATUS_EXPIRED : OperationalSession::STATUS_ENDED,
            'ended_at' => now(),
            'end_reason' => $reason,
            'active_vehicle_key' => null,
            'active_user_key' => null,
        ])->save();

        $this->terminals->closeOpen($session);

        $live = $this->live->get($session->vehicle_id);
        if ($live && $live->sessionId === $session->public_id) {
            $this->live->forget($session->vehicle_id);
        }

        $lineId = (int) $session->variant()->value('transit_line_id');
        VehicleWentOffline::dispatch($session->vehicle_id, $lineId, $reason);

        $this->audit->log('tracking.session.ended', $session, ['reason' => $reason], $session->user_id);

        return $session;
    }

    /** Encerra sessões sem sinal há muito tempo. Retorna quantas foram expiradas. */
    public function expireIdle(): int
    {
        $limit = now()->subMinutes(config('onibus.tracking.session_idle_timeout_min'));
        $count = 0;

        OperationalSession::active()
            ->where(fn ($q) => $q->where('last_position_at', '<', $limit)
                ->orWhere(fn ($q) => $q->whereNull('last_position_at')->where('started_at', '<', $limit)))
            ->get()
            ->each(function (OperationalSession $s) use (&$count) {
                $this->end($s, 'idle_timeout');
                $count++;
            });

        return $count;
    }
}

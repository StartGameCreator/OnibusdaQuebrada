<?php

namespace App\Domains\Occurrence\Services;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Geolocation\Support\Geo;
use App\Domains\Identity\Models\User;
use App\Domains\Occurrence\Enums\OccurrenceCategory;
use App\Domains\Occurrence\Events\OccurrenceChanged;
use App\Domains\Occurrence\Models\Occurrence;
use App\Domains\Occurrence\Models\OccurrenceVote;
use App\Domains\Tracking\Exceptions\TrackingException;
use App\Domains\Tracking\Models\OperationalSession;
use App\Domains\Tracking\Support\StoppedGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class OccurrenceService
{
    public function __construct(
        private readonly StoppedGuard $stopped,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Registra uma ocorrência. Se já existir relato igual por perto e recente, conta como confirmação.
     *
     * @return array{occurrence: Occurrence, merged: bool}
     */
    public function report(User $user, OccurrenceCategory $category, float $lat, float $lng, ?string $description, ?float $clientSpeedKmh): array
    {
        $session = OperationalSession::active()->where('user_id', $user->id)->with('variant')->first();
        $this->assertStopped($session, $clientSpeedKmh);

        if (! Geo::insideBox($lat, $lng, config('onibus.tracking.operation_bbox'))) {
            throw new TrackingException('outside_operation_area', 'Local fora da área atendida.');
        }

        $duplicate = $this->findDuplicate($category, $lat, $lng);
        if ($duplicate) {
            if ($duplicate->reported_by !== $user->id) {
                $this->vote($user, $duplicate, 'confirm', $clientSpeedKmh);
            }

            return ['occurrence' => $duplicate->refresh(), 'merged' => true];
        }

        $occurrence = Occurrence::create([
            'public_id' => (string) Str::uuid(),
            'category' => $category,
            'lat' => $lat,
            'lng' => $lng,
            'description' => $description ? Str::limit(strip_tags($description), 500, '') : null,
            'reported_by' => $user->id,
            'company_id' => $session?->company_id,
            'transit_line_id' => $session?->variant?->transit_line_id,
            'operational_session_id' => $session?->id,
            'status' => Occurrence::STATUS_PENDING,
            'expires_at' => now()->addMinutes($category->ttlMinutes()),
            'is_demo' => (bool) $session?->is_demo,
        ]);

        $this->audit->log('occurrence.reported', $occurrence, ['category' => $category->value], $user->id);
        OccurrenceChanged::dispatch($occurrence, 'reported');

        return ['occurrence' => $occurrence, 'merged' => false];
    }

    /** Confirmação ("ainda está lá") ou descarte ("não está mais") por outro profissional. */
    public function vote(User $user, Occurrence $occurrence, string $vote, ?float $clientSpeedKmh): Occurrence
    {
        if (! in_array($occurrence->status, Occurrence::VISIBLE, true) || $occurrence->expires_at->isPast()) {
            throw new TrackingException('occurrence_closed', 'Esta ocorrência já foi encerrada.', 409);
        }
        if ($occurrence->reported_by === $user->id) {
            throw new TrackingException('own_occurrence', 'Você não pode confirmar o próprio relato.');
        }

        $session = OperationalSession::active()->where('user_id', $user->id)->first();
        $this->assertStopped($session, $clientSpeedKmh);

        DB::transaction(function () use ($user, $occurrence, $vote) {
            OccurrenceVote::updateOrCreate(['occurrence_id' => $occurrence->id, 'user_id' => $user->id], ['vote' => $vote]);

            $confirm = OccurrenceVote::where('occurrence_id', $occurrence->id)->where('vote', 'confirm')->count();
            $dismiss = OccurrenceVote::where('occurrence_id', $occurrence->id)->where('vote', 'dismiss')->count();
            $occurrence->confirmations = $confirm;
            $occurrence->dismissals = $dismiss;

            if ($occurrence->status !== Occurrence::STATUS_OFFICIAL) {
                if ($dismiss >= config('onibus.occurrences.dismiss_threshold') && $dismiss > $confirm) {
                    $occurrence->status = Occurrence::STATUS_DISMISSED;
                } elseif ($confirm >= config('onibus.occurrences.confirm_threshold')) {
                    $occurrence->status = Occurrence::STATUS_CONFIRMED;
                }
            }

            // Confirmação recente renova a validade do alerta
            if ($vote === 'confirm') {
                $occurrence->expires_at = now()->addMinutes($occurrence->category->ttlMinutes());
            }
            $occurrence->save();
        });

        OccurrenceChanged::dispatch($occurrence, $occurrence->status === Occurrence::STATUS_DISMISSED ? 'removed' : 'updated');

        return $occurrence;
    }

    /** Fiscal/moderador/admin: oficializa, descarta ou marca como resolvida. */
    public function moderate(User $user, Occurrence $occurrence, string $status): Occurrence
    {
        $occurrence->forceFill([
            'status' => $status,
            'moderated_by' => $user->id,
            'moderated_at' => now(),
            'expires_at' => $status === Occurrence::STATUS_OFFICIAL
                ? now()->addMinutes($occurrence->category->ttlMinutes())
                : $occurrence->expires_at,
        ])->save();

        $this->audit->log('occurrence.moderated', $occurrence, ['status' => $status], $user->id);
        OccurrenceChanged::dispatch($occurrence, $status === Occurrence::STATUS_OFFICIAL ? 'updated' : 'removed');

        return $occurrence;
    }

    public function expire(): int
    {
        $expired = Occurrence::whereIn('status', Occurrence::VISIBLE)->where('expires_at', '<=', now())->get();
        foreach ($expired as $o) {
            $o->update(['status' => Occurrence::STATUS_EXPIRED]);
            OccurrenceChanged::dispatch($o, 'removed');
        }

        return $expired->count();
    }

    private function assertStopped(?OperationalSession $session, ?float $clientSpeedKmh): void
    {
        $this->stopped->assert($session, $clientSpeedKmh, 'registre ou confirme ocorrências');
    }

    private function findDuplicate(OccurrenceCategory $category, float $lat, float $lng): ?Occurrence
    {
        $radius = (float) config('onibus.occurrences.dedupe_radius_m');

        return Occurrence::active()
            ->where('category', $category->value)
            ->where('created_at', '>=', now()->subMinutes(config('onibus.occurrences.dedupe_window_min')))
            ->near($lat, $lng, $radius)
            ->get()
            ->first(fn (Occurrence $o) => Geo::distanceMeters($lat, $lng, $o->lat, $o->lng) <= $radius);
    }
}

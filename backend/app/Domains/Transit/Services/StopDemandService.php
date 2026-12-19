<?php

namespace App\Domains\Transit\Services;

use App\Domains\Transit\Models\StopWait;

/**
 * Demanda nos pontos: passageiros avisam "Estou no ponto" e o motorista vê só a contagem agregada.
 * Privacidade: o aparelho é guardado como hash com chave secreta; contagens pequenas viram faixa.
 */
final class StopDemandService
{
    public function checkIn(int $stopId, ?int $lineId, string $deviceId): StopWait
    {
        return StopWait::updateOrCreate(
            ['device_hash' => $this->hash($deviceId)],
            [
                'bus_stop_id' => $stopId,
                'transit_line_id' => $lineId,
                'expires_at' => now()->addMinutes((int) config('onibus.stops.wait_ttl_min')),
            ],
        );
    }

    public function cancel(string $deviceId): void
    {
        StopWait::where('device_hash', $this->hash($deviceId))->delete();
    }

    /**
     * Contagem ativa por ponto. Com $lineId, conta quem espera essa linha ou não informou linha.
     *
     * @param  list<int>  $stopIds
     * @return array<int, int>
     */
    public function counts(array $stopIds, ?int $lineId = null): array
    {
        if (! $stopIds) {
            return [];
        }

        return StopWait::query()
            ->whereIn('bus_stop_id', $stopIds)
            ->where('expires_at', '>', now())
            ->when($lineId, fn ($q) => $q->where(fn ($w) => $w->whereNull('transit_line_id')->orWhere('transit_line_id', $lineId)))
            ->selectRaw('bus_stop_id, COUNT(*) as total')
            ->groupBy('bus_stop_id')
            ->pluck('total', 'bus_stop_id')
            ->map(fn ($n) => (int) $n)
            ->all();
    }

    /** @return array{label: string, min: int} */
    public static function present(int $count): array
    {
        $exactFrom = (int) config('onibus.stops.exact_count_from', 3);

        return match (true) {
            $count === 0 => ['label' => '0', 'min' => 0],
            $count < $exactFrom => ['label' => '1–'.($exactFrom - 1), 'min' => 1],
            default => ['label' => (string) $count, 'min' => $count],
        };
    }

    public function purgeExpired(): int
    {
        return StopWait::where('expires_at', '<=', now())->delete();
    }

    private function hash(string $deviceId): string
    {
        return hash_hmac('sha256', $deviceId, (string) config('app.key'));
    }
}

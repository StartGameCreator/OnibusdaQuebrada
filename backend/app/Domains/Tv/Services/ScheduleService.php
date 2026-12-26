<?php

namespace App\Domains\Tv\Services;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Identity\Models\User;
use App\Domains\Tracking\Exceptions\TrackingException;
use App\Domains\Tv\Engine\Guide;
use App\Domains\Tv\Models\TvEpisode;
use App\Domains\Tv\Models\TvProgram;
use App\Domains\Tv\Models\TvSlot;
use App\Domains\Tv\Models\TvStream;
use App\Domains\Tv\Support\TvCatalog;
use App\Domains\Tv\Support\TvSettings;
use App\Integrations\Tv\StreamProbe;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/** Grade de programação e transmissões ao vivo. */
class ScheduleService
{
    /** Falhas seguidas (uma conferência por minuto) para considerar a transmissão sem sinal. */
    private const MAX_FAILS = 3;

    /** Sem horário de término e sem conferência automática, a transmissão sai do ar sozinha depois disto. */
    private const MAX_HOURS = 6;

    public function __construct(private readonly StreamProbe $probe, private readonly AuditLogger $audit) {}

    /** Dias da emissora, do início do primeiro ao fim do último. */
    public static function between(string $from, int $days): array
    {
        return [TvSettings::dayStart($from), TvSettings::dayStart(Carbon::parse($from)->addDays($days)->format('Y-m-d'))];
    }

    /** @param array{starts_at: string, minutes: int, program_id?: ?int, episode_id?: ?int, category_id?: ?int, title?: ?string, description?: ?string, cancelled?: bool} $d */
    public function saveSlot(User $u, ?TvSlot $x, array $d): TvSlot
    {
        $start = TvSettings::toUtc($d['starts_at']);
        $end = $start->copy()->addMinutes($d['minutes']);
        $program = ! empty($d['program_id']) ? TvProgram::find($d['program_id']) : null;
        if (! $program && empty($d['title'])) {
            throw new TrackingException('empty_slot', 'Escolha um programa ou escreva o nome da atração.', 422);
        }
        if (! empty($d['episode_id']) && (! $program || ! TvEpisode::where('program_id', $program->id)->whereKey($d['episode_id'])->exists())) {
            throw new TrackingException('invalid_episode', 'Este episódio não é do programa escolhido.', 422);
        }

        return Cache::lock('tv:grade', 10)->block(5, function () use ($u, $x, $d, $start, $end, $program) {
            if (empty($d['cancelled'])) {
                $this->assertFree($start, $end, $x?->id);
            }
            $x ??= new TvSlot(['created_by' => $u->id]);
            $x->fill(['starts_at' => $start, 'ends_at' => $end, 'program_id' => $program?->id, 'episode_id' => $program ? ($d['episode_id'] ?? null) : null, 'category_id' => $d['category_id'] ?? null,
                'title' => TvCatalog::clean($d['title'] ?? null, 120), 'description' => TvCatalog::clean($d['description'] ?? null, 400), 'cancelled' => (bool) ($d['cancelled'] ?? false)])->save();
            ProgramService::forgetCache();

            return $x;
        });
    }

    private function taken(Carbon $start, Carbon $end, ?int $except): ?TvSlot
    {
        $rows = TvSlot::with('program:id,title')->where('cancelled', false)->where('starts_at', '<', $end)->where('ends_at', '>', $start)->when($except, fn ($q) => $q->whereKeyNot($except))->get()->keyBy('id');
        $id = Guide::conflict($rows->map(fn ($r) => [$r->starts_at->timestamp, $r->ends_at->timestamp])->all(), $start->timestamp, $end->timestamp);

        return $id === null ? null : $rows[$id];
    }

    private function assertFree(Carbon $start, Carbon $end, ?int $except): void
    {
        if ($t = $this->taken($start, $end, $except)) {
            $tz = TvSettings::tz();
            throw new TrackingException('slot_taken', 'Horário ocupado por “'.($t->title ?: $t->program?->title).'”, das '.$t->starts_at->copy()->tz($tz)->format('H:i').' às '.$t->ends_at->copy()->tz($tz)->format('H:i').'.', 409);
        }
    }

    /**
     * Repete a grade de um dia em outros dias. O que bater com algo já marcado fica de fora.
     *
     * @param  string[]  $days
     * @return array{created: int, skipped: int}
     */
    public function copyDay(User $u, string $from, array $days): array
    {
        [$a, $b] = self::between($from, 1);
        $tz = TvSettings::tz();
        $rows = TvSlot::where('starts_at', '>=', $a)->where('starts_at', '<', $b)->where('cancelled', false)->orderBy('starts_at')->get();
        if ($rows->isEmpty()) {
            throw new TrackingException('empty_day', 'Não há nada na grade desse dia para copiar.', 422);
        }
        $out = ['created' => 0, 'skipped' => 0];
        Cache::lock('tv:grade', 30)->block(5, function () use ($u, $rows, $days, $from, $tz, &$out) {
            foreach (array_unique($days) as $day) {
                if ($day === $from) {
                    continue;
                }
                foreach ($rows as $r) {
                    $start = Carbon::parse($day.' '.$r->starts_at->copy()->tz($tz)->format('H:i'), $tz)->utc();
                    $end = $start->copy()->addSeconds($r->ends_at->timestamp - $r->starts_at->timestamp);
                    if ($this->taken($start, $end, null)) {
                        $out['skipped']++;

                        continue;
                    }
                    $r->replicate()->fill(['starts_at' => $start, 'ends_at' => $end, 'created_by' => $u->id])->save();
                    $out['created']++;
                }
            }
        });
        ProgramService::forgetCache();

        return $out;
    }

    /** @return Collection<int, TvSlot> */
    public function slots(Carbon $from, Carbon $to): Collection
    {
        return TvSlot::with(TvView::slotWith())->where('starts_at', '<', $to)->where('ends_at', '>', $from)->orderBy('starts_at')->orderBy('id')->get();
    }

    // ------------------------------------------------------------------ transmissões

    public function supports(string $provider): bool
    {
        return $this->probe->supports($provider);
    }

    public function saveStream(User $u, ?TvStream $s, array $d): TvStream
    {
        if ($s && in_array($s->status, ['ended', 'cancelled'], true)) {
            throw new TrackingException('stream_closed', 'Esta transmissão já foi encerrada. Cadastre outra.', 422);
        }
        $src = ProgramService::source($d['url'], true);
        $start = TvSettings::toUtc($d['starts_at']);
        $end = TvSettings::toUtc($d['ends_at'] ?? null);
        if ($end && $end <= $start) {
            throw new TrackingException('invalid_end', 'O término precisa ser depois do início.', 422);
        }
        if ($s && $s->status === 'live' && $src['ref'] !== $s->ref) {
            throw new TrackingException('stream_live', 'Encerre a transmissão antes de trocar a fonte.', 422);
        }
        $s ??= new TvStream(['created_by' => $u->id, 'status' => 'scheduled']);
        $s->fill(['title' => TvCatalog::clean($d['title'], 120), 'description' => TvCatalog::clean($d['description'] ?? null, 600), 'category_id' => $d['category_id'] ?? null, 'program_id' => $d['program_id'] ?? null, 'rating' => $d['rating'],
            'owner_name' => TvCatalog::clean($d['owner_name'], 160), 'rights' => $d['rights'], 'rights_note' => TvCatalog::clean($d['rights_note'] ?? null, 500), 'starts_at' => $start, 'ends_at' => $end] + $src)->save();
        ProgramService::forgetCache();

        return $s;
    }

    /** Põe no ar só com sinal conferido; quando não dá para conferir, a pessoa confirma que está transmitindo. */
    public function start(TvStream $s, bool $confirmed): TvStream
    {
        if ($s->status !== 'scheduled') {
            throw new TrackingException('invalid_state', 'Só uma transmissão programada pode entrar no ar.', 422);
        }
        $r = $this->probe->check($s->provider, $s->ref);
        if ($r === 'none' || $r === 'ended') {
            throw new TrackingException('no_signal', $r === 'ended' ? 'A fonte informa que esta transmissão já terminou.' : 'A fonte ainda não está transmitindo. Comece a transmissão e tente de novo.', 422);
        }
        if ($r === 'unchecked' && ! $confirmed) {
            throw new TrackingException('needs_confirmation', 'Não foi possível conferir o sinal automaticamente. Abra o vídeo, veja se está ao vivo e confirme.', 409);
        }
        $s->update(['status' => 'live', 'signal' => $r, 'fails' => 0, 'live_at' => now(), 'checked_at' => now()]);
        ProgramService::forgetCache();

        return $s;
    }

    public function stop(TvStream $s, string $to = 'ended'): TvStream
    {
        $s->update(['status' => $to, 'signal' => null, 'ended_at' => now()]);
        ProgramService::forgetCache();

        return $s;
    }

    /** Todo minuto: confere o sinal do que está no ar, encerra o que acabou e o que passou da hora sem conferência. */
    public function watch(): void
    {
        foreach (TvStream::where('status', 'live')->get() as $s) {
            $r = $this->probe->check($s->provider, $s->ref);
            $over = $r === 'unchecked' && now()->greaterThan($s->ends_at ?? $s->live_at->copy()->addHours(self::MAX_HOURS));
            if ($r === 'ended' || $over) {
                $this->stop($s);
                $this->audit->log('tv.stream_auto_ended', $s, ['reason' => $over ? 'horario' : 'fonte']);

                continue;
            }
            $fails = $r === 'none' ? $s->fails + 1 : 0;
            $signal = $r === 'none' ? ($fails >= self::MAX_FAILS ? 'none' : $s->signal) : $r;
            if ($signal !== $s->signal) {
                ProgramService::forgetCache();
            }
            $s->update(['fails' => min($fails, 1000), 'signal' => $signal, 'checked_at' => now()]);
        }
        // Programada que nunca começou deixa de aparecer como próxima
        TvStream::where('status', 'scheduled')->where('starts_at', '<', now()->subHours(self::MAX_HOURS))->update(['status' => 'cancelled']);
    }
}

<?php

namespace App\Domains\Botecos\Services;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Botecos\Engine\BtError;
use App\Domains\Botecos\Engine\Scoring;
use App\Domains\Botecos\Models\Edition;
use App\Domains\Botecos\Models\Evaluation;
use App\Domains\Botecos\Models\Juror;
use App\Domains\Botecos\Models\Visit;
use App\Domains\Botecos\Support\BtCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Fichas dos jurados. Cada ficha guarda um HMAC do próprio conteúdo e do HMAC da ficha anterior da edição:
 * mudar uma nota direto no banco, ou apagar uma ficha do meio, aparece em verify().
 */
class EvaluationService
{
    public function __construct(private readonly BtMedia $media, private readonly AuditLogger $audit) {}

    /** @param  UploadedFile[]  $photos */
    public function submit(Juror $j, int $visitId, array $d, array $photos): Evaluation
    {
        try {
            $scores = Scoring::normalize((array) $d['scores']);
        } catch (BtError $e) {
            throw new TrackingException($e->key, $e->getMessage(), 422);
        }
        if (empty($d['presence_confirmed'])) {
            throw new TrackingException('presence_required', 'Confirme que a visita foi feita pessoalmente.', 422);
        }
        $tz = (string) config('onibus.botecos.timezone', 'America/Sao_Paulo');
        $at = Carbon::parse($d['visited_at'], $tz)->utc()->startOfSecond();
        if ($at->gt(now()->addMinutes(5))) {
            throw new TrackingException('future_visit', 'A data da visita está no futuro.', 422);
        }
        $stored = [];
        try {
            return DB::transaction(function () use ($j, $visitId, $d, $photos, $scores, $at, $tz, &$stored) {
                // A trava na edição põe as fichas em fila: é o que mantém o encadeamento certo
                $e = Edition::lockForUpdate()->findOrFail($j->edition_id);
                if ($e->phase() !== 'visits') {
                    throw new TrackingException('visits_closed', 'O período de visitas desta edição não está aberto.', 422);
                }
                $day = $at->copy()->tz($tz)->format('Y-m-d');
                if ($day < $e->visits_from->format('Y-m-d') || $day > $e->visits_until->format('Y-m-d')) {
                    throw new TrackingException('invalid_date', 'A visita precisa ter sido feita dentro do período de visitas da edição.', 422);
                }
                $v = Visit::with('entry.place')->where('juror_id', $j->id)->find($visitId);
                if (! $v || $v->entry->status !== 'approved') {
                    throw new TrackingException('not_found', 'Visita não encontrada na sua lista.', 404);
                }
                if (Evaluation::where('visit_id', $v->id)->whereNull('voided_at')->exists()) {
                    throw new TrackingException('already_evaluated', 'Você já enviou a ficha desta visita. Ela não pode ser alterada.', 409);
                }
                if ($v->entry->place->owner_user_id === $j->user_id) {
                    throw new TrackingException('conflict', 'Você não pode avaliar o próprio estabelecimento.', 403);
                }
                foreach ($photos as $f) {
                    $stored[] = $this->media->evidence($f, $e->id);
                }
                $p = $v->entry->place;
                $distance = isset($d['lat'], $d['lng']) && $p->lat !== null
                    ? (int) round(BtCatalog::km((float) $d['lat'], (float) $d['lng'], $p->lat, $p->lng) * 1000) : null;
                $ev = new Evaluation(['edition_id' => $e->id, 'entry_id' => $v->entry_id, 'visit_id' => $v->id, 'juror_id' => $j->id, 'visited_at' => $at, 'presence_confirmed' => true,
                    'distance_m' => $distance, 'scores' => $scores, 'score' => Scoring::average([$scores], $e->weights)['total'], 'comment' => BtCatalog::clean($d['comment'] ?? null, 2000),
                    'photos' => $stored, 'prev_hash' => Evaluation::where('edition_id', $e->id)->orderByDesc('id')->value('hash'), 'submitted_at' => now()->startOfSecond()]);
                $ev->hash = self::sign($ev);
                $ev->save();
                $v->update(['status' => 'done']);
                $this->audit->log('botecos.evaluation_submitted', $ev, ['entry_id' => $v->entry_id, 'hash' => $ev->hash], $j->user_id);

                return $ev;
            });
        } catch (Throwable $x) {
            Storage::disk(BtMedia::PRIVATE_DISK)->delete(array_column($stored, 'path'));
            throw $x;
        }
    }

    public static function sign(Evaluation $e): string
    {
        $scores = (array) $e->scores;
        ksort($scores);
        $body = json_encode([(int) $e->edition_id, (int) $e->entry_id, (int) $e->visit_id, (int) $e->juror_id, $e->visited_at->utc()->format('Y-m-d H:i:s'), (bool) $e->presence_confirmed,
            $e->distance_m === null ? null : (int) $e->distance_m, array_map('intval', $scores), (int) $e->score, $e->comment, array_column((array) $e->photos, 'sha256'), $e->prev_hash,
            $e->submitted_at->utc()->format('Y-m-d H:i:s')], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        return hash_hmac('sha256', $body, 'botecos-ficha|'.config('app.key'));
    }

    /** Confere a corrente de fichas da edição (anuladas também). Devolve os números das que não batem. */
    public function verify(Edition $e): array
    {
        $bad = [];
        $prev = null;
        foreach (Evaluation::where('edition_id', $e->id)->orderBy('id')->get() as $ev) {
            try {
                $ok = $ev->prev_hash === $prev && hash_equals(self::sign($ev), $ev->hash);
            } catch (Throwable) {
                $ok = false;    // conteúdo adulterado a ponto de nem abrir
            }
            $ok || $bad[] = $ev->id;
            $prev = $ev->hash;
        }

        return $bad;
    }

    /** Anula uma ficha com motivo (fica no histórico) e devolve a visita para o jurado refazer. */
    public function void(Evaluation $ev, string $reason, int $by): Evaluation
    {
        return DB::transaction(function () use ($ev, $reason, $by) {
            $e = Edition::lockForUpdate()->findOrFail($ev->edition_id);
            $ev = Evaluation::lockForUpdate()->findOrFail($ev->id);
            if ($e->status === 'finished') {
                throw new TrackingException('edition_finished', 'O resultado já foi publicado.', 409);
            }
            if ($ev->voided_at) {
                throw new TrackingException('already_voided', 'Esta ficha já foi anulada.', 409);
            }
            $ev->update(['voided_at' => now(), 'voided_by' => $by, 'void_reason' => BtCatalog::clean($reason, 400)]);
            Visit::where('id', $ev->visit_id)->update(['status' => 'assigned']);
            $this->audit->log('botecos.evaluation_voided', $ev, ['reason' => $reason], $by);

            return $ev;
        });
    }
}

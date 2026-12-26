<?php

namespace App\Http\Controllers\Api\V1\Tv;

use App\Domains\Tracking\Exceptions\TrackingException;
use App\Domains\Tv\Models\TvEpisode;
use App\Domains\Tv\Models\TvHistory;
use App\Domains\Tv\Models\TvProgram;
use App\Domains\Tv\Services\TvView;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/** Minha TV de quem entrou com a conta: onde parou, histórico e lista. Só a própria pessoa vê. */
class TvAccountController extends Controller
{
    private const MAX_HISTORY = 200;

    /** Cartões de episódios que continuam no ar, na ordem pedida. */
    public static function episodeCards(array $ids): array
    {
        $programs = TvView::programs()->whereHas('episodes', fn ($q) => $q->whereIn('id', $ids))->get();
        $out = [];
        foreach ($programs as $p) {
            foreach ($p->episodes->whereIn('id', $ids) as $e) {
                $out[$e->id] = ['program' => TvView::card($p)] + TvView::episode($e);
            }
        }

        return array_values(array_filter(array_map(fn ($id) => $out[$id] ?? null, $ids)));
    }

    /** GET /tv/minha-tv */
    public function show(Request $r): JsonResponse
    {
        $h = TvHistory::where('user_id', $r->user()->id)->orderByDesc('watched_at')->limit(50)->get()->keyBy('episode_id');
        $cards = array_map(fn ($c) => $c + ['position' => $h[$c['id']]->position_seconds, 'length' => $h[$c['id']]->duration_seconds, 'watched_at' => $h[$c['id']]->watched_at->toIso8601String()], self::episodeCards($h->keys()->all()));
        $saved = DB::table('tv_watchlist')->where('user_id', $r->user()->id)->orderByDesc('id')->limit(100)->pluck('program_id')->all();

        return response()->json(['data' => ['history' => $cards, 'list' => TvView::programs()->whereIn('id', $saved)->get()->sortBy(fn ($p) => array_search($p->id, $saved, true))->map(fn ($p) => TvView::card($p))->values()]]);
    }

    /** PUT /tv/minha-tv/historico */
    public function saveHistory(Request $r): Response
    {
        $d = $r->validate(['episode' => ['required', 'integer'], 'position' => ['required', 'integer', 'between:0,86400'], 'duration' => ['nullable', 'integer', 'between:1,86400']]);
        if (! TvEpisode::playable()->whereKey($d['episode'])->exists()) {
            throw new TrackingException('unavailable', 'Este vídeo não está mais no ar.', 404);
        }
        $uid = $r->user()->id;
        TvHistory::updateOrCreate(['user_id' => $uid, 'episode_id' => $d['episode']], ['position_seconds' => $d['position'], 'duration_seconds' => $d['duration'] ?? null, 'watched_at' => now()]);
        $old = TvHistory::where('user_id', $uid)->orderByDesc('watched_at')->orderByDesc('id')->skip(self::MAX_HISTORY)->limit(50)->pluck('id');
        $old->isNotEmpty() && TvHistory::whereIn('id', $old)->delete();

        return response()->noContent();
    }

    /** DELETE /tv/minha-tv/historico/{episode?} — um vídeo ou tudo. */
    public function clearHistory(Request $r, ?int $episode = null): Response
    {
        TvHistory::where('user_id', $r->user()->id)->when($episode, fn ($q) => $q->where('episode_id', $episode))->delete();

        return response()->noContent();
    }

    /** PUT e DELETE /tv/minha-tv/lista/{slug} */
    public function saveList(Request $r, string $slug): Response
    {
        $p = TvProgram::where('slug', $slug)->when($r->isMethod('PUT'), fn ($q) => $q->live())->firstOrFail();
        $key = ['user_id' => $r->user()->id, 'program_id' => $p->id];
        $r->isMethod('PUT') ? DB::table('tv_watchlist')->insertOrIgnore($key + ['created_at' => now()]) : DB::table('tv_watchlist')->where($key)->delete();

        return response()->noContent();
    }
}

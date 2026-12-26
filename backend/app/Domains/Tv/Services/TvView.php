<?php

namespace App\Domains\Tv\Services;

use App\Domains\Tv\Engine\Guide;
use App\Domains\Tv\Models\TvCategory;
use App\Domains\Tv\Models\TvEpisode;
use App\Domains\Tv\Models\TvProgram;
use App\Domains\Tv\Models\TvSlot;
use App\Domains\Tv\Models\TvStream;
use App\Domains\Tv\Support\TvApp;
use App\Domains\Tv\Support\TvCatalog;
use App\Domains\Tv\Support\TvSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/** O que a API pública mostra. Endereço do vídeo, direitos e quem cadastrou ficam de fora. */
final class TvView
{
    /** Só o que tem vídeo no ar, com o necessário para o cartão. */
    public static function programs(): Builder
    {
        return TvProgram::query()->live()->playable()->whereHas('category', fn ($q) => $q->where('active', true))
            ->with(['category:id,slug,name,icon', 'subcategory:id,slug,name', 'episodes' => fn ($q) => $q->playable()->with('media:id,provider,ref,duration_seconds', 'season:id,number')->orderBy('position')->orderBy('id')]);
    }

    /** Estreia mais nova primeiro (o episódio novo traz a série de volta para o começo). */
    public static function newest(Builder $q): Builder
    {
        return $q->orderByDesc(TvEpisode::selectRaw('max(publish_at)')->whereColumn('tv_episodes.program_id', 'tv_programs.id')->where('tv_episodes.status', 'published')->where('publish_at', '<=', now()))->orderByDesc('tv_programs.id');
    }

    public static function site(string $path = ''): string
    {
        return rtrim(explode(',', (string) config('onibus.tv_frontend_url'))[0], '/').$path;
    }

    public static function episodeImage(?TvEpisode $e): ?string
    {
        if (! $e) {
            return null;
        }

        return TvImages::url($e->cover_path) ?? ($e->media?->provider === 'youtube' ? 'https://i.ytimg.com/vi/'.rawurlencode($e->media->ref).'/hqdefault.jpg' : null);
    }

    public static function category(?TvCategory $c): ?array
    {
        return $c?->only('slug', 'name');
    }

    public static function card(TvProgram $p): array
    {
        $eps = $p->episodes;
        $first = $eps->first();

        return ['id' => $p->id, 'slug' => $p->slug, 'title' => $p->title, 'subtitle' => $p->subtitle, 'kind' => $p->kind, 'rating' => $p->rating, 'category' => self::category($p->category), 'subcategory' => self::category($p->subcategory),
            'cover' => TvImages::url($p->cover_path) ?? self::episodeImage($first) ?? TvImages::url($p->banner_path), 'banner' => TvImages::url($p->banner_path), 'sponsor' => $p->sponsor_name,
            'duration' => $p->kind === 'single' ? $first?->media?->duration_seconds : null, 'episodes' => $p->kind === 'series' ? $eps->count() : null, 'published_at' => $p->publish_at?->toIso8601String()];
    }

    public static function episode(TvEpisode $e): array
    {
        return ['id' => $e->id, 'slug' => $e->slug, 'title' => $e->title, 'description' => $e->description, 'number' => $e->number, 'season' => $e->season?->number, 'cover' => self::episodeImage($e), 'duration' => $e->media?->duration_seconds, 'published_at' => $e->publish_at?->toIso8601String()];
    }

    /** Hora no fuso da emissora: a televisão pode estar com outro relógio. */
    private static function time(Carbon $d): string
    {
        return $d->copy()->setTimezone(TvSettings::tz())->format('H:i');
    }

    public static function stream(TvStream $s): array
    {
        $on = $s->isOnAir();
        // Marcado como ao vivo, mas sem sinal: o público vê que está sem sinal, nunca "ao vivo"
        $status = $s->status === 'live' && ! $on ? 'no_signal' : $s->status;

        return ['id' => $s->id, 'title' => $s->title, 'description' => $s->description, 'status' => $status, 'status_label' => $status === 'no_signal' ? 'Sem sinal no momento' : TvCatalog::STREAM_STATUS[$status], 'live' => $on, 'playable' => $on && TvApp::plays($s->provider), 'time' => self::time($s->starts_at), 'rating' => $s->rating,
            'category' => self::category($s->category), 'program' => $s->program?->isLive() ? $s->program->only('slug', 'title') : null, 'starts_at' => $s->starts_at->toIso8601String(), 'ends_at' => $s->ends_at?->toIso8601String(),
            'cover' => TvImages::url($s->cover_path) ?? ($s->provider === 'youtube' ? 'https://i.ytimg.com/vi/'.rawurlencode($s->ref).'/hqdefault.jpg' : null)];
    }

    public static function slot(TvSlot $x): array
    {
        $now = now()->timestamp;
        $p = $x->program?->isLive() && $x->program->category?->active ? $x->program : null;
        $eps = $p ? $p->episodes : collect();
        $e = $x->episode_id ? $eps->firstWhere('id', $x->episode_id) : ($p?->kind === 'single' ? $eps->first() : null);
        $status = Guide::status($now, $x->starts_at->timestamp, $x->ends_at->timestamp, $x->cancelled);
        $cat = $x->category ?? $x->program?->category;

        return ['id' => $x->id, 'starts_at' => $x->starts_at->toIso8601String(), 'ends_at' => $x->ends_at->toIso8601String(), 'time' => self::time($x->starts_at), 'title' => $x->title ?: ($x->program?->title ?? 'Programação'), 'episode' => $e?->title !== $x->program?->title ? $e?->title : null,
            'description' => $x->description ?: ($x->program?->subtitle ?? mb_substr((string) $x->program?->description, 0, 200)), 'category' => self::category($cat), 'rating' => $x->program?->rating, 'status' => $status,
            'cover' => $x->program ? (TvImages::url($x->program->cover_path) ?? self::episodeImage($e ?? $eps->first())) : null, 'program' => $eps->isNotEmpty() ? $p->slug : null, 'episode_slug' => $e?->slug,
            // Acompanhar junto com a grade: só quando há vídeo e ele ainda não terminou
            'offset' => $status === 'on_air' && $e ? Guide::offset($now, $x->starts_at->timestamp, $x->ends_at->timestamp, $e->media?->duration_seconds) : null];
    }

    public static function slotWith(): array
    {
        return ['category:id,slug,name', 'program' => fn ($q) => $q->with(['category:id,slug,name,active', 'episodes' => fn ($e) => $e->playable()->with('media:id,provider,ref,duration_seconds')->orderBy('position')->orderBy('id')])];
    }
}

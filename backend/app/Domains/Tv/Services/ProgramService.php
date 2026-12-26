<?php

namespace App\Domains\Tv\Services;

use App\Domains\Identity\Models\User;
use App\Domains\News\Services\VideoEmbed;
use App\Domains\Tracking\Exceptions\TrackingException;
use App\Domains\Tv\Engine\Source;
use App\Domains\Tv\Engine\TvError;
use App\Domains\Tv\Models\TvCategory;
use App\Domains\Tv\Models\TvEpisode;
use App\Domains\Tv\Models\TvMedia;
use App\Domains\Tv\Models\TvPerson;
use App\Domains\Tv\Models\TvProgram;
use App\Domains\Tv\Models\TvSeason;
use App\Domains\Tv\Support\TvCatalog;
use App\Domains\Tv\Support\TvSettings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Cadastro de programas, episódios e vídeos, e o caminho até a publicação. */
class ProgramService
{
    /** Campos do vídeo que chegam junto com o programa avulso ou com o episódio. */
    public const VIDEO_FIELDS = ['video_url', 'duration', 'owner_name', 'rights', 'origin', 'rights_note', 'rights_until'];

    public static function forgetCache(): void
    {
        foreach (['home', 'catalog', 'sitemap', 'now'] as $k) {
            Cache::forget("tv:{$k}");
            Cache::forget("tv:{$k}:app");
        }
    }

    /** Programa que a pessoa pode abrir no painel; o colaborador só acha os próprios. */
    public function find(User $u, int $id): TvProgram
    {
        return TvProgram::with('creator.roles')->when(! TvAccess::seesAll($u), fn ($q) => $q->where('created_by', $u->id))->find($id)
            ?? throw new TrackingException('not_found', 'Programa não encontrado.', 404);
    }

    /** Conteúdo no ar ou em análise só muda por quem publica: o que foi aprovado é o que aparece. */
    public function assertEditable(User $u, TvProgram $p): void
    {
        if (in_array($p->status, ['published', 'unpublished'], true) && ! TvAccess::canPublishThis($u, $p)) {
            throw new TrackingException('locked', 'Este programa já foi aprovado. Peça a alteração para quem publica.', 403);
        }
    }

    public function save(User $u, ?TvProgram $p, array $d): TvProgram
    {
        $channel = TvCategory::whereNull('parent_id')->find($d['category_id']) ?? throw new TrackingException('invalid_category', 'Escolha um canal.', 422);
        if (! empty($d['subcategory_id']) && ! TvCategory::where('parent_id', $channel->id)->whereKey($d['subcategory_id'])->exists()) {
            throw new TrackingException('invalid_category', 'Esta categoria não é do canal escolhido.', 422);
        }
        if ($p && $d['kind'] === 'single' && $p->kind === 'series' && $p->episodes()->count() > 1) {
            throw new TrackingException('has_episodes', 'Este programa tem mais de um episódio. Apague os outros antes de mudar para programa avulso.', 422);
        }

        $p = DB::transaction(function () use ($u, $p, $d) {
            $p ??= new TvProgram(['created_by' => $u->id, 'status' => 'draft', 'position' => (int) TvProgram::max('position') + 1]);
            $p->fill(['category_id' => $d['category_id'], 'subcategory_id' => $d['subcategory_id'] ?? null, 'title' => TvCatalog::clean($d['title'], 120), 'subtitle' => TvCatalog::clean($d['subtitle'] ?? null, 160),
                'description' => TvCatalog::clean($d['description'] ?? null, 5000), 'kind' => $d['kind'], 'rating' => $d['rating'], 'suggested_at' => TvSettings::toUtc($d['suggested_at'] ?? null), 'suggestion_note' => TvCatalog::clean($d['suggestion_note'] ?? null, 300)]);
            // Patrocínio e destaque são decisão da equipe
            if (TvAccess::seesAll($u)) {
                $p->fill(['sponsor_name' => TvCatalog::clean($d['sponsor_name'] ?? null, 120), 'featured' => (bool) ($d['featured'] ?? false)]);
            }
            if (array_key_exists('publish_at', $d) && $p->status === 'published' && $d['publish_at']) {
                $p->publish_at = TvSettings::toUtc($d['publish_at']);
            }
            $p->slug ??= TvCatalog::slug($p->title, fn ($s) => TvProgram::withTrashed()->where('slug', $s)->exists());
            $p->save();
            $this->people($p, $d['hosts'] ?? [], $d['guests'] ?? []);
            if ($p->kind === 'single') {
                $e = $p->episodes()->first() ?? new TvEpisode(['program_id' => $p->id, 'slug' => 'assistir', 'created_by' => $u->id]);
                $e->fill(['title' => $p->title, 'status' => 'published', 'publish_at' => $p->publish_at ?? $e->publish_at])->save();
                $this->video($u, $e, $d);
            }

            return $p;
        });
        self::forgetCache();

        return $p;
    }

    private function people(TvProgram $p, array $hosts, array $guests): void
    {
        DB::table('tv_program_people')->where('program_id', $p->id)->delete();
        foreach (['host' => $hosts, 'guest' => $guests] as $role => $ids) {
            $known = TvPerson::whereIn('id', $ids)->pluck('id')->all();
            foreach (array_values(array_unique(array_intersect(array_map('intval', $ids), $known))) as $i => $id) {
                DB::table('tv_program_people')->insert(['program_id' => $p->id, 'person_id' => $id, 'role' => $role, 'position' => $i]);
            }
        }
    }

    /** @return array{provider: string, ref: string} */
    public static function source(string $url, bool $live = false): array
    {
        if (($y = VideoEmbed::parse($url)) && $y['provider'] === 'youtube') {
            return $y;
        }
        if (! $live && ($s = app(UploadService::class)->source($url))) {
            return $s;
        }
        try {
            $s = Source::file($url, TvSettings::get('media_hosts'));
        } catch (TvError $e) {
            throw new TrackingException($e->key, $e->getMessage(), 422);
        }
        if ($live && $s['provider'] !== 'hls') {
            throw new TrackingException('unsupported_source', 'Transmissão ao vivo aceita link do YouTube ou lista HLS (.m3u8).', 422);
        }

        return $s;
    }

    private function video(User $u, TvEpisode $e, array $d): void
    {
        $url = trim((string) ($d['video_url'] ?? ''));
        $old = $e->media;
        if ($url === '') {
            $e->update(['media_id' => null]);
            $this->dropOrphan($old);

            return;
        }
        ['provider' => $provider, 'ref' => $ref] = self::source($url);
        $hash = hash('sha256', "{$provider}:{$ref}");
        $m = TvMedia::where('ref_hash', $hash)->first() ?? new TvMedia(['provider' => $provider, 'ref' => $ref, 'ref_hash' => $hash, 'created_by' => $u->id]);
        $other = $m->exists ? TvEpisode::with('program:id,title')->whereHas('program')->where('media_id', $m->id)->whereKeyNot($e->id)->first() : null;
        if ($other) {
            throw new TrackingException('duplicate_video', "Este vídeo já está cadastrado em “{$other->program->title}”.", 422);
        }
        try {
            $duration = Source::duration($d['duration'] ?? null);
        } catch (TvError $x) {
            throw new TrackingException($x->key, $x->getMessage(), 422);
        }
        $m->fill(['duration_seconds' => $duration, 'owner_name' => TvCatalog::clean($d['owner_name'] ?? null, 160), 'rights' => $d['rights'] ?? null, 'origin' => TvCatalog::clean($d['origin'] ?? null, 200),
            'rights_note' => TvCatalog::clean($d['rights_note'] ?? null, 500), 'rights_until' => $d['rights_until'] ?? null])->save();
        $e->update(['media_id' => $m->id]);
        if ($old && $old->id !== $m->id) {
            $this->dropOrphan($old);
        }
    }

    private function dropOrphan(?TvMedia $m): void
    {
        if ($m && ! TvEpisode::withTrashed()->where('media_id', $m->id)->exists()) {
            $m->delete();
        }
    }

    // ------------------------------------------------------------------ episódios

    public function saveEpisode(User $u, TvProgram $p, ?TvEpisode $e, array $d): TvEpisode
    {
        if ($p->kind !== 'series') {
            throw new TrackingException('not_series', 'Mude o programa para série antes de criar episódios.', 422);
        }
        $publisher = TvAccess::canPublishThis($u, $p);
        // No ar, o colaborador acrescenta episódio novo (que vai para aprovação), mas não mexe no que já foi aprovado
        if (! $publisher && $e && in_array($e->status, ['published', 'unpublished'], true)) {
            throw new TrackingException('locked', 'Este episódio já foi aprovado. Peça a alteração para quem publica.', 403);
        }

        $e = DB::transaction(function () use ($u, $p, $e, $d) {
            $season = ($d['season'] ?? null) ? TvSeason::firstOrCreate(['program_id' => $p->id, 'number' => $d['season']]) : null;
            $e ??= new TvEpisode(['program_id' => $p->id, 'status' => 'draft', 'created_by' => $u->id, 'position' => (int) $p->episodes()->max('position') + 1]);
            $e->fill(['title' => TvCatalog::clean($d['title'], 120), 'description' => TvCatalog::clean($d['description'] ?? null, 3000), 'number' => $d['number'] ?? null, 'season_id' => $season?->id]);
            $e->slug ??= TvCatalog::slug($e->title, fn ($s) => TvEpisode::withTrashed()->where('program_id', $p->id)->where('slug', $s)->exists(), 'episodio');
            $e->save();
            $this->video($u, $e, $d);
            TvSeason::where('program_id', $p->id)->whereNotIn('id', TvEpisode::withTrashed()->where('program_id', $p->id)->whereNotNull('season_id')->select('season_id'))->delete();

            return $e;
        });
        self::forgetCache();

        return $e;
    }

    public function actEpisode(User $u, TvProgram $p, TvEpisode $e, string $action, ?string $publishAt): void
    {
        if ($action === 'submit') {
            $this->requireReady($this->missingEpisode($e));
            $e->update(['status' => 'review']);
        } else {
            if (! TvAccess::canPublishThis($u, $p) || ($e->status === 'review' && ! TvAccess::canApprove($u))) {
                throw new TrackingException('forbidden', 'Seu acesso não permite publicar este episódio.', 403);
            }
            if ($action === 'publish') {
                $this->requireReady($this->missingEpisode($e));
                $e->update(['status' => 'published', 'publish_at' => TvSettings::toUtc($publishAt) ?? ($e->publish_at?->isPast() ? $e->publish_at : now())]);
            } else {
                $e->update(['status' => $action === 'reject' ? 'draft' : 'unpublished']);
            }
        }
        self::forgetCache();
    }

    public function deleteEpisode(User $u, TvProgram $p, TvEpisode $e): void
    {
        if (! TvAccess::canPublishThis($u, $p) && in_array($e->status, ['published', 'unpublished'], true)) {
            throw new TrackingException('locked', 'Este episódio já foi aprovado. Peça a exclusão para quem publica.', 403);
        }
        $this->assertOffGrid($e->program->slots()->where('episode_id', $e->id));
        $e->delete();
        self::forgetCache();
    }

    // ------------------------------------------------------------------ publicação

    /** @return string[] o que falta para o vídeo poder ir ao ar */
    public function missingEpisode(TvEpisode $e): array
    {
        $m = $e->media;

        return array_values(array_filter([! $m ? 'o vídeo' : null, $m && ! $m->owner_name ? 'o responsável pelo conteúdo' : null, $m && ! $m->rights ? 'a autorização de exibição' : null,
            $m ? app(UploadService::class)->pending($m) : null, $m && $m->provider !== 'youtube' && ! $e->cover_path && ! $e->program->cover_path ? 'a capa' : null, $m?->rights_until && $m->rights_until->format('Y-m-d') < TvSettings::today() ? 'um direito de exibição que não esteja vencido' : null]));
    }

    /** @return string[] */
    public function missing(TvProgram $p): array
    {
        $out = $p->description ? [] : ['a descrição'];
        $eps = $p->episodes()->with('media', 'program')->get();
        if ($eps->isEmpty()) {
            return [...$out, $p->kind === 'series' ? 'ao menos um episódio' : 'o vídeo'];
        }
        // Série pode ir ao ar com os episódios prontos; os incompletos continuam em rascunho
        $lists = $eps->map(fn ($e) => $this->missingEpisode($e));
        $best = $lists->sortBy(fn ($l) => count($l))->first();

        return [...$out, ...$best];
    }

    private function requireReady(array $missing): void
    {
        if ($missing) {
            throw new TrackingException('incomplete', 'Falta '.implode(', ', $missing).'.', 422);
        }
    }

    public function act(User $u, TvProgram $p, string $action, ?string $note = null, ?string $publishAt = null): TvProgram
    {
        if ($action === 'submit') {
            $this->requireReady($this->missing($p));
            $p->update(['status' => 'review', 'submitted_at' => now(), 'review_note' => null]);
            $this->eachReady($p, ['draft'], fn ($e) => $e->update(['status' => 'review']));
        } elseif ($action === 'reject') {
            if (! TvAccess::canApprove($u) || $p->status !== 'review') {
                throw new TrackingException('forbidden', 'Só quem aprova pode devolver um programa em análise.', 403);
            }
            $p->update(['status' => 'rejected', 'review_note' => TvCatalog::clean($note, 400), 'reviewed_by' => $u->id]);
            $p->kind === 'series' && $p->episodes()->where('status', 'review')->update(['status' => 'draft']);
        } else {
            if (! TvAccess::canPublishThis($u, $p)) {
                throw new TrackingException('forbidden', 'Este programa precisa da aprovação de quem publica.', 403);
            }
            if ($action === 'unpublish') {
                $p->update(['status' => 'unpublished']);
            } else {
                $this->requireReady($this->missing($p));
                $at = TvSettings::toUtc($publishAt) ?? ($p->publish_at?->isPast() ? $p->publish_at : now());
                $p->update(['status' => 'published', 'publish_at' => $at, 'review_note' => null, 'reviewed_by' => $u->id]);
                // Estreia: os episódios prontos entram junto. Depois, cada episódio novo é publicado por si.
                $this->eachReady($p, $p->kind === 'single' ? ['published'] : ($p->episodes()->where('status', 'published')->exists() ? ['review'] : ['draft', 'review']), fn ($e) => $e->update(['status' => 'published', 'publish_at' => $at]));
            }
        }
        self::forgetCache();

        return $p;
    }

    private function eachReady(TvProgram $p, array $status, callable $fn): void
    {
        $p->episodes()->with('media', 'program')->whereIn('status', $status)->get()->filter(fn ($e) => ! $this->missingEpisode($e))->each($fn);
    }

    /** Cópia em rascunho, com pessoas e imagens. O vídeo não vai junto: o mesmo vídeo não entra duas vezes. */
    public function duplicate(User $u, TvProgram $p): TvProgram
    {
        $n = DB::transaction(function () use ($u, $p) {
            $n = $p->replicate(['slug', 'status', 'publish_at', 'featured', 'position', 'review_note', 'submitted_at', 'reviewed_by', 'suggested_at', 'suggestion_note', 'cover_path', 'banner_path']);
            $n->unsetRelations();
            $n->title = mb_substr($p->title, 0, 110).' (cópia)';
            $n->fill(['slug' => TvCatalog::slug($n->title, fn ($s) => TvProgram::withTrashed()->where('slug', $s)->exists()), 'status' => 'draft', 'featured' => false, 'position' => (int) TvProgram::max('position') + 1, 'created_by' => $u->id,
                'cover_path' => TvImages::copy($p->cover_path), 'banner_path' => TvImages::copy($p->banner_path)])->save();
            foreach (DB::table('tv_program_people')->where('program_id', $p->id)->get() as $x) {
                DB::table('tv_program_people')->insert(['program_id' => $n->id, 'person_id' => $x->person_id, 'role' => $x->role, 'position' => $x->position]);
            }
            $n->kind === 'single' && TvEpisode::create(['program_id' => $n->id, 'slug' => 'assistir', 'title' => $n->title, 'status' => 'published', 'created_by' => $u->id]);

            return $n;
        });

        return $n;
    }

    public function delete(User $u, TvProgram $p): void
    {
        $this->assertEditable($u, $p);
        $this->assertOffGrid($p->slots());
        $p->update(['status' => 'unpublished', 'featured' => false]);
        $p->delete();
        self::forgetCache();
    }

    private function assertOffGrid($slots): void
    {
        $next = $slots->where('ends_at', '>', now())->where('cancelled', false)->orderBy('starts_at')->first();
        if ($next) {
            throw new TrackingException('on_grid', 'Está na grade em '.$next->starts_at->copy()->tz(TvSettings::tz())->format('d/m \à\s H:i').'. Tire da grade antes de excluir.', 409);
        }
    }
}

<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domains\Administration\Models\AuditLog;
use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Identity\Enums\RoleSlug;
use App\Domains\Identity\Models\Role;
use App\Domains\Identity\Models\User;
use App\Domains\Tv\Engine\Source;
use App\Domains\Tv\Models\TvBanner;
use App\Domains\Tv\Models\TvBlock;
use App\Domains\Tv\Models\TvCategory;
use App\Domains\Tv\Models\TvEpisode;
use App\Domains\Tv\Models\TvProgram;
use App\Domains\Tv\Models\TvReport;
use App\Domains\Tv\Models\TvSlot;
use App\Domains\Tv\Models\TvStream;
use App\Domains\Tv\Services\AudienceService;
use App\Domains\Tv\Services\ProgramService;
use App\Domains\Tv\Services\ScheduleService;
use App\Domains\Tv\Services\TvAccess;
use App\Domains\Tv\Services\TvImages;
use App\Domains\Tv\Support\TvCatalog;
use App\Domains\Tv\Support\TvSettings;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Painel da TV (ADR-103): canais e categorias, banners, blocos do início, audiência, denúncias, equipe, configurações e auditoria. */
class TvSetupController extends Controller
{
    private const TEAM = [RoleSlug::TvEditor, RoleSlug::TvContributor];

    public function __construct(private readonly AuditLogger $audit) {}

    private function guard(Request $r, string $perm): void
    {
        abort_unless(TvAccess::can($r->user(), $perm), 403);
    }

    private function log(Request $r, string $action, $subject = null, array $ctx = []): void
    {
        $this->audit->log("tv.{$action}", $subject, $ctx, $r->user()->id);
        ProgramService::forgetCache();
    }

    /** Grava a ordem recebida; quem não veio na lista fica depois, na ordem em que estava. @param class-string<Model> $model */
    private function reorder(Request $r, string $model): void
    {
        $ids = $r->validate(['ids' => ['required', 'array', 'max:300'], 'ids.*' => ['integer']])['ids'];
        $rest = $model::whereNotIn('id', $ids)->orderBy('position')->orderBy('id')->pluck('id')->all();
        foreach ([...array_values(array_unique($ids)), ...$rest] as $i => $id) {
            $model::whereKey($id)->update(['position' => $i + 1]);
        }
    }

    // ------------------------------------------------------------------ canais e categorias

    public function categories(Request $r): JsonResponse
    {
        $this->guard($r, 'layout');
        $a = TvProgram::selectRaw('category_id, count(*) as n')->groupBy('category_id')->pluck('n', 'category_id');
        $b = TvProgram::whereNotNull('subcategory_id')->selectRaw('subcategory_id, count(*) as n')->groupBy('subcategory_id')->pluck('n', 'subcategory_id');

        return response()->json(['data' => TvCategory::orderBy('position')->orderBy('id')->get()->map(fn ($c) => $c->only('id', 'parent_id', 'slug', 'name', 'description', 'icon', 'in_menu', 'active') + ['image' => TvImages::url($c->image_path), 'programs' => (int) (($c->parent_id ? $b : $a)[$c->id] ?? 0)])]);
    }

    public function saveCategory(Request $r, ?int $id = null): JsonResponse
    {
        $this->guard($r, 'layout');
        $d = $r->validate(['name' => ['required', 'string', 'min:2', 'max:60'], 'description' => ['nullable', 'string', 'max:300'], 'icon' => ['nullable', Rule::in(TvCatalog::ICONS)], 'parent_id' => [$id ? 'prohibited' : 'nullable', 'integer', Rule::exists('tv_categories', 'id')->whereNull('parent_id')],
            'in_menu' => ['nullable', 'boolean'], 'active' => ['nullable', 'boolean']]);
        $c = $id ? TvCategory::findOrFail($id) : new TvCategory(['parent_id' => $d['parent_id'] ?? null, 'position' => (int) TvCategory::where('parent_id', $d['parent_id'] ?? null)->max('position') + 1]);
        $parent = $c->parent_id ? TvCategory::find($c->parent_id) : null;
        $c->fill(['name' => TvCatalog::clean($d['name'], 60), 'description' => TvCatalog::clean($d['description'] ?? null, 300), 'icon' => $d['icon'] ?? $c->icon ?? $parent?->icon ?? 'tv', 'in_menu' => $d['in_menu'] ?? true, 'active' => $d['active'] ?? true]);
        $c->slug ??= TvCatalog::slug(($parent ? "{$parent->slug} " : '').$c->name, TvCatalog::channelSlugTaken(...), 'canal');
        $c->save();
        $this->log($r, 'category_saved', $c, ['name' => $c->name]);

        return $this->categories($r)->setStatusCode($id ? 200 : 201);
    }

    public function orderCategories(Request $r): JsonResponse
    {
        $this->guard($r, 'layout');
        $this->reorder($r, TvCategory::class);
        $this->log($r, 'categories_ordered');

        return $this->categories($r);
    }

    /** DELETE /admin/tv/canais/{id} {move_to?} — com programas dentro, só depois de dizer para onde eles vão. */
    public function deleteCategory(Request $r, int $id): JsonResponse
    {
        $this->guard($r, 'layout');
        $to = $r->validate(['move_to' => ['nullable', 'integer']])['move_to'] ?? null;
        $c = TvCategory::findOrFail($id);
        $col = $c->parent_id ? 'subcategory_id' : 'category_id';
        $n = TvProgram::where($col, $c->id)->count();
        $target = $to ? TvCategory::where('parent_id', $c->parent_id)->whereKeyNot($c->id)->find($to) : null;
        abort_if($to && ! $target, 422, 'Escolha outro item do mesmo nível para receber os programas.');
        // Programas já excluídos também apontam para o canal; eles não impedem, mas precisam de um destino
        $trashed = ! $c->parent_id && TvProgram::onlyTrashed()->where($col, $c->id)->exists();
        abort_if($n > 0 && ! $target, 409, "Há {$n} programa(s) aqui. Escolha para onde eles vão antes de excluir.");
        $target ??= $trashed ? TvCategory::whereNull('parent_id')->whereKeyNot($c->id)->orderBy('position')->first() : null;
        abort_if($trashed && ! $target, 409, 'Crie outro canal antes de excluir este: há programas excluídos ligados a ele.');
        DB::transaction(function () use ($c, $col, $target) {
            if ($target) {
                TvProgram::withTrashed()->where($col, $c->id)->update([$col => $target->id] + ($col === 'category_id' ? ['subcategory_id' => null] : []));
                TvSlot::where('category_id', $c->id)->update(['category_id' => $target->id]);
                TvStream::where('category_id', $c->id)->update(['category_id' => $target->id]);
            }
            $c->delete();
        });
        TvImages::erase($c->image_path);
        $this->log($r, 'category_deleted', $c, ['name' => $c->name, 'programs' => $n, 'moved_to' => $target?->name]);

        return $this->categories($r);
    }

    // ------------------------------------------------------------------ banners e blocos

    public function banners(Request $r): JsonResponse
    {
        $this->guard($r, 'layout');

        return response()->json(['data' => TvBanner::with('program:id,title,slug,status')->orderBy('position')->orderBy('id')->get()->map(fn ($b) => $b->only('id', 'title', 'subtitle', 'program_id', 'active') + ['image' => TvImages::url($b->image_path), 'program' => $b->program?->title,
            'starts_at' => TvSettings::toLocal($b->starts_at), 'ends_at' => TvSettings::toLocal($b->ends_at), 'showing' => $b->active && $b->image_path && (! $b->starts_at || $b->starts_at->isPast()) && (! $b->ends_at || $b->ends_at->isFuture())])]);
    }

    public function saveBanner(Request $r, ?int $id = null): JsonResponse
    {
        $this->guard($r, 'layout');
        $d = $r->validate(['title' => ['required', 'string', 'min:2', 'max:120'], 'subtitle' => ['nullable', 'string', 'max:240'], 'program_id' => ['nullable', 'integer', 'exists:tv_programs,id'], 'starts_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'ends_at' => ['nullable', 'date_format:Y-m-d\TH:i', 'after:starts_at'], 'active' => ['nullable', 'boolean']], ['ends_at.after' => 'O fim precisa ser depois do início.']);
        $b = $id ? TvBanner::findOrFail($id) : new TvBanner(['position' => (int) TvBanner::max('position') + 1]);
        $b->fill(['title' => TvCatalog::clean($d['title'], 120), 'subtitle' => TvCatalog::clean($d['subtitle'] ?? null, 240), 'program_id' => $d['program_id'] ?? null, 'starts_at' => TvSettings::toUtc($d['starts_at'] ?? null), 'ends_at' => TvSettings::toUtc($d['ends_at'] ?? null), 'active' => $d['active'] ?? true])->save();
        $this->log($r, 'banner_saved', $b, ['title' => $b->title]);

        return response()->json(['data' => ['id' => $b->id]], $id ? 200 : 201);
    }

    public function orderBanners(Request $r): JsonResponse
    {
        $this->guard($r, 'layout');
        $this->reorder($r, TvBanner::class);
        $this->log($r, 'banners_ordered');

        return $this->banners($r);
    }

    public function deleteBanner(Request $r, int $id): JsonResponse
    {
        $this->guard($r, 'layout');
        $b = TvBanner::findOrFail($id);
        TvImages::erase($b->image_path);
        $b->delete();
        $this->log($r, 'banner_deleted', $b, ['title' => $b->title]);

        return $this->banners($r);
    }

    public function blocks(Request $r): JsonResponse
    {
        $this->guard($r, 'layout');

        return response()->json(['data' => TvBlock::with('category:id,name')->orderBy('position')->orderBy('id')->get()->map(fn ($b) => $b->only('id', 'type', 'title', 'category_id', 'items', 'active') + ['type_label' => TvCatalog::BLOCKS[$b->type], 'category' => $b->category?->name])]);
    }

    public function saveBlock(Request $r, ?int $id = null): JsonResponse
    {
        $this->guard($r, 'layout');
        $d = $r->validate(['type' => [$id ? 'prohibited' : 'required', Rule::in(array_keys(TvCatalog::BLOCKS))], 'title' => ['required', 'string', 'min:2', 'max:80'], 'category_id' => ['nullable', 'integer', 'exists:tv_categories,id'], 'items' => ['nullable', 'integer', 'between:3,30'], 'active' => ['nullable', 'boolean']]);
        $b = $id ? TvBlock::findOrFail($id) : new TvBlock(['type' => $d['type'], 'position' => (int) TvBlock::max('position') + 1]);
        abort_if($b->type === 'category' && empty($d['category_id']), 422, 'Escolha o canal ou a categoria desta fileira.');
        abort_if(! $id && in_array($b->type, ['hero', 'live'], true) && TvBlock::where('type', $b->type)->exists(), 422, 'Este bloco já existe no início.');
        $b->fill(['title' => TvCatalog::clean($d['title'], 80), 'category_id' => $b->type === 'category' ? $d['category_id'] : null, 'items' => $d['items'] ?? $b->items ?? 12, 'active' => $d['active'] ?? true])->save();
        $this->log($r, 'block_saved', $b, ['title' => $b->title]);

        return $this->blocks($r)->setStatusCode($id ? 200 : 201);
    }

    public function orderBlocks(Request $r): JsonResponse
    {
        $this->guard($r, 'layout');
        $this->reorder($r, TvBlock::class);
        $this->log($r, 'blocks_ordered');

        return $this->blocks($r);
    }

    public function deleteBlock(Request $r, int $id): JsonResponse
    {
        $this->guard($r, 'layout');
        $b = TvBlock::findOrFail($id);
        $b->delete();
        $this->log($r, 'block_deleted', $b, ['title' => $b->title]);

        return $this->blocks($r);
    }

    // ------------------------------------------------------------------ audiência

    public function stats(Request $r, AudienceService $a): JsonResponse
    {
        $this->guard($r, 'stats');

        return response()->json(['data' => $a->report((int) ($r->validate(['dias' => ['nullable', 'in:7,30,90,365']])['dias'] ?? 30))]);
    }

    public function statsCsv(Request $r, AudienceService $a): Response
    {
        $this->guard($r, 'stats');
        $rep = $a->report((int) ($r->validate(['dias' => ['nullable', 'in:7,30,90,365']])['dias'] ?? 30));
        // Célula que começa com sinal de fórmula é neutralizada
        $cell = fn ($v) => '"'.str_replace('"', '""', preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'{$v}" : (string) $v).'"';
        $lines = [implode(';', array_map($cell, ['Programa', 'Canal', 'Reproduções iniciadas', 'Visualizações', 'Concluídas', 'Tempo médio (s)']))];
        foreach ($rep['programs'] as $p) {
            $lines[] = implode(';', array_map($cell, [$p['title'], $p['channel'], $p['plays'], $p['views'], $p['completes'], $p['average_seconds'] ?? '']));
        }
        $this->audit->log('tv.report_exported', null, ['dias' => $rep['days']], $r->user()->id);

        return response("\u{FEFF}".implode("\r\n", $lines), 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="tv-audiencia.csv"']);
    }

    // ------------------------------------------------------------------ denúncias

    public function reports(Request $r): JsonResponse
    {
        $this->guard($r, 'reports');
        $s = $r->validate(['status' => ['nullable', 'in:open,accepted,dismissed']])['status'] ?? 'open';
        $p = TvReport::with('program:id,slug,title,status', 'episode.media', 'program.episodes.media', 'stream')->where('status', $s)->orderByRaw("CASE kind WHEN 'removal' THEN 0 ELSE 1 END")->orderBy('id')->paginate(30);

        return response()->json(['data' => collect($p->items())->map(function (TvReport $x) {
            $m = $x->episode?->media ?? ($x->program?->episodes->count() === 1 ? $x->program->episodes->first()->media : null);

            return $x->only('id', 'kind', 'note', 'contact', 'snapshot', 'status', 'decision_note') + ['reason' => TvCatalog::REPORT_REASONS[$x->reason] ?? $x->reason, 'program' => $x->program?->only('slug', 'title', 'status'), 'stream_id' => $x->stream_id, 'created_at' => $x->created_at?->toIso8601String(),
                // Para decidir: o que foi declarado no cadastro
                'rights' => $m ? ['owner' => $m->owner_name, 'basis' => TvCatalog::RIGHTS[$m->rights] ?? null, 'origin' => $m->origin, 'note' => $m->rights_note] : ($x->stream ? ['owner' => $x->stream->owner_name, 'basis' => TvCatalog::RIGHTS[$x->stream->rights] ?? null, 'origin' => null, 'note' => $x->stream->rights_note] : null)];
        }), 'meta' => ['total' => $p->total(), 'page' => $p->currentPage(), 'last' => $p->lastPage()]]);
    }

    /** POST /admin/tv/denuncias/{id} {accept, note?} — aceitar tira do ar na hora o vídeo denunciado. */
    public function decideReport(Request $r, int $id, ScheduleService $schedule): JsonResponse
    {
        $this->guard($r, 'reports');
        $d = $r->validate(['accept' => ['required', 'boolean'], 'note' => ['nullable', 'string', 'max:400']]);
        $x = TvReport::where('status', 'open')->findOrFail($id);
        DB::transaction(function () use ($r, $x, $d, $schedule) {
            if ($d['accept']) {
                $e = $x->episode_id ? TvEpisode::with('program')->find($x->episode_id) : null;
                if ($e && $e->program?->kind === 'series') {
                    $e->update(['status' => 'unpublished']);
                } elseif ($x->program_id) {
                    TvProgram::whereKey($x->program_id)->where('status', 'published')->update(['status' => 'unpublished']);
                }
                $s = $x->stream_id ? TvStream::find($x->stream_id) : null;
                $s && in_array($s->status, ['live', 'scheduled'], true) && $schedule->stop($s, $s->status === 'live' ? 'ended' : 'cancelled');
            }
            $x->update(['status' => $d['accept'] ? 'accepted' : 'dismissed', 'decision_note' => TvCatalog::clean($d['note'] ?? null, 400), 'decided_by' => $r->user()->id, 'decided_at' => now()]);
        });
        $this->log($r, $d['accept'] ? 'report_accepted' : 'report_dismissed', $x, ['kind' => $x->kind, 'content' => $x->snapshot]);

        return response()->json(['ok' => true]);
    }

    // ------------------------------------------------------------------ equipe, configurações e auditoria

    public function team(Request $r): JsonResponse
    {
        $this->guard($r, 'team');
        $slugs = array_map(fn ($x) => $x->value, self::TEAM);
        $rows = User::with('roles')->whereHas('roles', fn ($q) => $q->whereIn('slug', $slugs))->orderBy('name')->get();
        $n = TvProgram::whereIn('created_by', $rows->pluck('id'))->selectRaw('created_by, count(*) as n')->groupBy('created_by')->pluck('n', 'created_by');

        return response()->json(['data' => $rows->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'roles' => $u->roles->pluck('slug')->intersect($slugs)->values(), 'programs' => (int) ($n[$u->id] ?? 0)])]);
    }

    public function addMember(Request $r): JsonResponse
    {
        $this->guard($r, 'team');
        $d = $r->validate(['email' => ['required', 'email', 'max:190'], 'role' => ['required', Rule::in(array_map(fn ($x) => $x->value, self::TEAM))]]);
        $u = User::whereRaw('lower(email) = ?', [mb_strtolower($d['email'])])->first();
        abort_unless((bool) $u, 422, 'Esta pessoa precisa entrar uma vez na Daquebrada com este e-mail.');
        // Um papel da TV por pessoa: o novo substitui o anterior
        $u->roles()->detach(Role::whereIn('slug', array_map(fn ($x) => $x->value, self::TEAM))->pluck('id'));
        $u->roles()->attach(Role::where('slug', $d['role'])->firstOrFail()->id);
        $this->log($r, 'member_added', $u, ['role' => $d['role']]);

        return $this->team($r)->setStatusCode(201);
    }

    public function removeMember(Request $r, int $id): JsonResponse
    {
        $this->guard($r, 'team');
        $u = User::findOrFail($id);
        $u->roles()->detach(Role::whereIn('slug', array_map(fn ($x) => $x->value, self::TEAM))->pluck('id'));
        $this->log($r, 'member_removed', $u);

        return $this->team($r);
    }

    public function settings(Request $r, ScheduleService $schedule): JsonResponse
    {
        $this->guard($r, 'settings');

        return response()->json(['data' => TvSettings::all() + ['youtube_check' => $schedule->supports('youtube')]]);
    }

    public function saveSettings(Request $r, ScheduleService $schedule): JsonResponse
    {
        $this->guard($r, 'settings');
        $d = $r->validate(['slogan' => ['required', 'string', 'min:2', 'max:120'], 'timezone' => ['required', Rule::in(timezone_identifiers_list(\DateTimeZone::PER_COUNTRY, 'BR'))], 'require_approval' => ['required', 'boolean'], 'editors_publish' => ['required', 'boolean'], 'editors_approve' => ['required', 'boolean'],
            'contributors_upload' => ['sometimes', 'boolean'], 'upload_max_gb' => ['sometimes', 'integer', 'min:1', 'max:100'], 'media_hosts' => ['present', 'array', 'max:30'], 'media_hosts.*' => ['string', 'max:200']]);
        $hosts = [];
        foreach ($d['media_hosts'] as $h) {
            if (trim($h) === '') {
                continue;
            }
            $hosts[] = Source::host($h) ?? abort(422, "“{$h}” não é um domínio válido. Exemplo: videos.exemplo.com.br");
        }
        TvSettings::save(['slogan' => TvCatalog::clean($d['slogan'], 120), 'media_hosts' => array_values(array_unique($hosts))] + $d);
        $this->log($r, 'settings_saved', null, array_diff_key(TvSettings::all(), ['slogan' => 1]));

        return $this->settings($r, $schedule);
    }

    public function audit(Request $r): JsonResponse
    {
        $this->guard($r, 'audit');
        $p = AuditLog::where('action', 'like', 'tv.%')->orderByDesc('id')->paginate(40);
        $names = User::withTrashed()->whereIn('id', collect($p->items())->pluck('user_id')->filter())->pluck('name', 'id');

        return response()->json(['data' => collect($p->items())->map(fn ($x) => ['id' => $x->id, 'action' => substr($x->action, 3), 'user' => $names[$x->user_id] ?? 'Sistema', 'subject_id' => $x->auditable_id, 'context' => $x->context, 'at' => $x->created_at?->toIso8601String()]), 'meta' => ['total' => $p->total(), 'page' => $p->currentPage(), 'last' => $p->lastPage()]]);
    }
}

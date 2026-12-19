<?php

namespace App\Domains\Culture\Services;

use App\Domains\Culture\Models\CultureComment;
use App\Domains\Culture\Models\CultureGroup;
use App\Domains\Culture\Models\CulturePost;
use App\Domains\Culture\Models\CultureProfile;
use App\Domains\Culture\Models\CultureReport;
use App\Domains\Culture\Models\CultureShow;
use App\Domains\Culture\Support\CultureCatalog;
use App\Domains\Identity\Models\User;
use App\Domains\Messenger\Events\MessengerEvent;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Rede social da Cultura: posts (do artista ou em grupo), curtidas, comentários, seguir,
 * feed, grupos (abertos ou fechados) e denúncias. Bloqueios do ecossistema (user_blocks)
 * valem aqui: quem bloqueou não vê comentários de quem foi bloqueado e vice-versa.
 */
class CultureSocialService
{
    public const POST_WITH = ['profile.avatar', 'group', 'author', 'media', 'show.profile.avatar', 'show.municipality:id,name,uf', 'show.region:id,name'];

    public function __construct(private readonly CultureProfileService $profiles) {}

    private function fail(string $code, string $msg, int $status = 422): never
    {
        throw new TrackingException($code, $msg, $status);
    }

    private function notify(string $name, array $payload, array $userIds): void
    {
        $ids = array_values(array_unique(array_filter($userIds)));
        if ($ids) {
            rescue(fn () => event(new MessengerEvent($name, $payload, $ids)), report: false);
        }
    }

    /** Ids bloqueados nos dois sentidos (tabela do ecossistema). */
    public function blockedIds(?int $userId): array
    {
        if (! $userId) {
            return [];
        }

        return DB::table('user_blocks')->where('blocker_id', $userId)->pluck('blocked_id')
            ->merge(DB::table('user_blocks')->where('blocked_id', $userId)->pluck('blocker_id'))->unique()->values()->all();
    }

    // Grupos: quem pode ver/postar

    public function membership(CultureGroup $g, ?int $userId): ?object
    {
        return $userId ? DB::table('culture_group_members')->where('culture_group_id', $g->id)->where('user_id', $userId)->first() : null;
    }

    public function canSeeGroup(CultureGroup $g, ?int $userId): bool
    {
        if ($g->status !== 'active') {
            return false;
        }

        return $g->visibility === 'public' || ($this->membership($g, $userId)?->status === 'active');
    }

    /** Posts visíveis para quem vê: sem ocultos, sem grupo fechado de que não participa, sem suspensos, sem bloqueados. */
    public function visiblePosts(?int $viewer): Builder
    {
        $myGroups = $viewer ? DB::table('culture_group_members')->where('user_id', $viewer)->where('status', 'active')->pluck('culture_group_id')->all() : [];
        $blocked = $this->blockedIds($viewer);

        return CulturePost::query()->where('status', 'visible')
            ->where(fn ($w) => $w->whereNull('culture_group_id')
                ->orWhereIn('culture_group_id', CultureGroup::where('status', 'active')->where('visibility', 'public')->select('id'))
                ->orWhereIn('culture_group_id', $myGroups))
            ->where(fn ($w) => $w->whereNull('culture_profile_id')->orWhereIn('culture_profile_id', CultureProfile::where('status', 'active')->select('id')))
            ->whereNotIn('user_id', DB::table('culture_members')->whereNotNull('banned_at')->select('user_id'))
            ->when($blocked, fn ($q) => $q->whereNotIn('user_id', $blocked));
    }

    public function serialize(Collection $posts, ?int $viewer): array
    {
        $liked = $viewer ? DB::table('culture_likes')->where('user_id', $viewer)->whereIn('culture_post_id', $posts->pluck('id'))->pluck('culture_post_id')->all() : [];

        return $posts->map(fn ($p) => $p->toApiArray($liked, $viewer))->values()->all();
    }

    /** Feed de quem segue artistas e participa de grupos; sem nada seguido, cai no "descobrir". */
    public function feed(User $u, ?int $before = null, int $limit = 20): array
    {
        $follows = DB::table('culture_follows')->where('user_id', $u->id)->pluck('culture_profile_id')->all();
        $groups = DB::table('culture_group_members')->where('user_id', $u->id)->where('status', 'active')->pluck('culture_group_id')->all();
        $q = $this->visiblePosts($u->id)->with(self::POST_WITH)
            ->where(fn ($w) => $w->whereIn('culture_profile_id', $follows ?: [0])->orWhereIn('culture_group_id', $groups ?: [0])->orWhere('user_id', $u->id))
            ->when($before, fn ($q) => $q->where('id', '<', $before))->orderByDesc('id')->limit($limit);
        $rows = $q->get();

        return ['data' => $this->serialize($rows, $u->id), 'following' => count($follows) + count($groups)];
    }

    public function discover(?int $viewer, array $f, ?int $before = null, int $limit = 20): array
    {
        $rows = $this->visiblePosts($viewer)->with(self::POST_WITH)
            ->when($f['kind'] ?? null, fn ($q, $v) => $q->where('kind', $v))
            ->when($f['profile_id'] ?? null, fn ($q, $v) => $q->where('culture_profile_id', $v))
            ->when($f['group_id'] ?? null, fn ($q, $v) => $q->where('culture_group_id', $v), fn ($q) => empty($f['profile_id']) ? $q->whereNull('culture_group_id') : $q)
            ->when($before, fn ($q) => $q->where('id', '<', $before))->orderByDesc('id')->limit($limit)->get();

        return $this->serialize($rows, $viewer);
    }

    // Posts

    public function createPost(User $u, array $d): CulturePost
    {
        $member = $this->profiles->requireMember($u);
        $key = "culture-post:{$u->id}";
        if (RateLimiter::tooManyAttempts($key, (int) config('onibus.cultura.posts_per_hour'))) {
            $this->fail('slow_down', 'Muitas publicações em pouco tempo. Espere um pouco.', 429);
        }
        $profile = null;
        $group = null;
        if (! empty($d['group_id'])) {
            $group = CultureGroup::findOrFail($d['group_id']);
            if ($this->membership($group, $u->id)?->status !== 'active' || $group->status !== 'active') {
                $this->fail('not_member', 'Entre no grupo para publicar nele.', 403);
            }
            if (! empty($d['as_profile'])) {
                $profile = CultureProfile::where('user_id', $u->id)->where('status', 'active')->first();
            }
        } else {
            $profile = CultureProfile::where('user_id', $u->id)->first();
            if (! $profile) {
                $this->fail('profile_required', 'Crie seu perfil de artista para publicar no seu mural (ou publique num grupo).', 409);
            }
            if ($profile->status !== 'active') {
                $this->fail('suspended', 'Este perfil foi suspenso pela moderação.', 403);
            }
        }
        $body = trim(strip_tags((string) $d['body']));
        if (! CultureCatalog::textLinksOk($body)) {
            $this->fail('link_not_allowed', 'No texto só valem links das plataformas da lista (redes e música). Use o campo de link para o seu trabalho.');
        }
        $link = null;
        $platform = null;
        if (! empty($d['link_url'])) {
            $platform = CultureCatalog::detect($d['link_url']);
            $link = $platform ? CultureCatalog::normalizeUrl($platform, $d['link_url']) : null;
            if (! $link) {
                $this->fail('invalid_link', 'Esse link não é de uma plataforma aceita (YouTube, Spotify, SoundCloud, Deezer, Instagram, TikTok…).');
            }
        }
        $show = null;
        if (! empty($d['show_id'])) {
            $show = CultureShow::where('id', $d['show_id'])->where('culture_profile_id', $profile?->id ?? 0)->first();
        }
        $post = CulturePost::create([
            'user_id' => $u->id, 'culture_profile_id' => $profile?->id, 'culture_group_id' => $group?->id,
            'kind' => $show ? 'show' : ($d['kind'] ?? 'post'), 'body' => Str::limit($body, 3000, ''),
            'work_title' => isset($d['work_title']) ? Str::limit(strip_tags($d['work_title']), 120, '') : null,
            'link_url' => $link, 'link_platform' => $platform, 'show_id' => $show?->id,
            'comments_closed' => (bool) ($d['comments_closed'] ?? false),
        ]);
        RateLimiter::hit($key, 3600);
        $profile?->increment('posts_count');
        $group?->increment('posts_count');
        if ($profile && ! $group) {
            // Avisa seguidores (em lotes)
            DB::table('culture_follows')->where('culture_profile_id', $profile->id)->orderBy('user_id')->chunk(500, fn ($rows) => $this->notify('cultura.post', ['post_id' => $post->id, 'name' => $profile->name, 'kind' => $post->kind], $rows->pluck('user_id')->all()));
        }

        return $post;
    }

    public function deletePost(User $u, CulturePost $p, bool $moderator = false): void
    {
        if ($p->user_id !== $u->id && ! $moderator && ! $this->isGroupMod($p->culture_group_id, $u->id)) {
            $this->fail('not_found', 'Publicação não encontrada.', 404);
        }
        app(CultureMediaService::class)->deleteAllOf('post', $p->id);
        if ($p->culture_profile_id) {
            CultureProfile::whereKey($p->culture_profile_id)->where('posts_count', '>', 0)->decrement('posts_count');
        }
        if ($p->culture_group_id) {
            CultureGroup::whereKey($p->culture_group_id)->where('posts_count', '>', 0)->decrement('posts_count');
        }
        $p->delete();
    }

    public function isGroupMod(?int $groupId, int $userId): bool
    {
        return $groupId && DB::table('culture_group_members')->where('culture_group_id', $groupId)->where('user_id', $userId)->where('status', 'active')->whereIn('role', ['owner', 'moderator'])->exists();
    }

    private function viewablePost(int $postId, User $u): CulturePost
    {
        $p = $this->visiblePosts($u->id)->find($postId);
        if (! $p) {
            $this->fail('not_found', 'Publicação não encontrada.', 404);
        }

        return $p;
    }

    public function toggleLike(User $u, int $postId): array
    {
        $this->profiles->requireMember($u);
        $p = $this->viewablePost($postId, $u);
        $q = DB::table('culture_likes')->where('user_id', $u->id)->where('culture_post_id', $p->id);
        $on = ! $q->exists();
        $on ? DB::table('culture_likes')->insert(['user_id' => $u->id, 'culture_post_id' => $p->id, 'created_at' => now()]) : $q->delete();
        $count = DB::table('culture_likes')->where('culture_post_id', $p->id)->count();
        $p->update(['likes_count' => $count]);

        return ['liked' => $on, 'likes_count' => $count];
    }

    public function comments(int $postId, ?int $viewer): array
    {
        $blocked = $this->blockedIds($viewer);
        $rows = CultureComment::where('culture_post_id', $postId)->where('status', 'visible')->when($blocked, fn ($q) => $q->whereNotIn('user_id', $blocked))
            ->whereNotIn('user_id', DB::table('culture_members')->whereNotNull('banned_at')->select('user_id'))->with('author')->orderBy('id')->limit(300)->get();
        $profiles = CultureProfile::where('status', 'active')->whereIn('user_id', $rows->pluck('user_id'))->get()->mapWithKeys(fn ($p) => [$p->user_id => ['name' => $p->name, 'url_path' => "/@{$p->slug}", 'verified' => (bool) $p->verified_at]])->all();

        return $rows->map(fn ($c) => $c->toApiArray($viewer, $profiles))->all();
    }

    public function comment(User $u, int $postId, string $body): CultureComment
    {
        $this->profiles->requireMember($u);
        $p = $this->viewablePost($postId, $u);
        if ($p->comments_closed) {
            $this->fail('comments_closed', 'Os comentários desta publicação estão fechados.', 403);
        }
        $key = "culture-comment:{$u->id}";
        if (RateLimiter::tooManyAttempts($key, (int) config('onibus.cultura.comments_per_minute'))) {
            $this->fail('slow_down', 'Calma: muitos comentários seguidos.', 429);
        }
        $body = Str::limit(trim(strip_tags($body)), 1000, '');
        if (! CultureCatalog::textLinksOk($body)) {
            $this->fail('link_not_allowed', 'Comentário não pode ter link fora das plataformas da lista.');
        }
        RateLimiter::hit($key, 60);
        $c = CultureComment::create(['culture_post_id' => $p->id, 'user_id' => $u->id, 'body' => $body]);
        $p->increment('comments_count');
        if ($p->user_id !== $u->id) {
            $this->notify('cultura.comment', ['post_id' => $p->id], [$p->user_id]);
        }

        return $c;
    }

    public function deleteComment(User $u, CultureComment $c, bool $moderator = false): void
    {
        $post = CulturePost::find($c->culture_post_id);
        // Apaga: autor do comentário, dono da publicação, moderador do grupo ou da plataforma
        if ($c->user_id !== $u->id && $post?->user_id !== $u->id && ! $moderator && ! $this->isGroupMod($post?->culture_group_id, $u->id)) {
            $this->fail('not_found', 'Comentário não encontrado.', 404);
        }
        $c->delete();
        $post?->update(['comments_count' => CultureComment::where('culture_post_id', $post->id)->where('status', 'visible')->count()]);
    }

    public function toggleFollow(User $u, CultureProfile $p): array
    {
        $this->profiles->requireMember($u);
        if ($p->user_id === $u->id) {
            $this->fail('own_profile', 'Esse perfil é seu.');
        }
        $q = DB::table('culture_follows')->where('user_id', $u->id)->where('culture_profile_id', $p->id);
        $on = ! $q->exists();
        $on ? DB::table('culture_follows')->insert(['user_id' => $u->id, 'culture_profile_id' => $p->id, 'created_at' => now()]) : $q->delete();
        $count = DB::table('culture_follows')->where('culture_profile_id', $p->id)->count();
        $p->update(['followers_count' => $count]);
        if ($on) {
            $this->notify('cultura.follow', ['profile_id' => $p->id], [$p->user_id]);
        }

        return ['following' => $on, 'followers_count' => $count];
    }

    // Grupos

    public function createGroup(User $u, array $d): CultureGroup
    {
        $this->profiles->requireMember($u);
        $key = "culture-group:{$u->id}";
        if (RateLimiter::tooManyAttempts($key, (int) config('onibus.cultura.groups_per_day'))) {
            $this->fail('slow_down', 'Você já criou grupos hoje. Tente amanhã.', 429);
        }
        $base = CultureCatalog::slug($d['name']);
        $slug = $base;
        for ($i = 2; CultureGroup::where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }
        $g = DB::transaction(function () use ($u, $d, $slug) {
            $g = CultureGroup::create([
                'slug' => $slug, 'name' => Str::limit(strip_tags($d['name']), 80, ''), 'description' => Str::limit(strip_tags($d['description']), 500, ''),
                'rules' => isset($d['rules']) ? Str::limit(strip_tags($d['rules']), 3000, '') : null,
                'tags' => array_values(array_intersect($d['tags'] ?? [], array_keys(CultureCatalog::TAGS))), 'visibility' => $d['visibility'] ?? 'public', 'owner_id' => $u->id,
            ]);
            DB::table('culture_group_members')->insert(['culture_group_id' => $g->id, 'user_id' => $u->id, 'role' => 'owner', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);

            return $g;
        });
        RateLimiter::hit($key, 86400);

        return $g;
    }

    public function updateGroup(User $u, CultureGroup $g, array $d): CultureGroup
    {
        if (! $this->isGroupMod($g->id, $u->id)) {
            $this->fail('forbidden', 'Só a moderação do grupo pode editar.', 403);
        }
        $g->update(array_filter([
            'name' => isset($d['name']) ? Str::limit(strip_tags($d['name']), 80, '') : null,
            'description' => isset($d['description']) ? Str::limit(strip_tags($d['description']), 500, '') : null,
            'rules' => array_key_exists('rules', $d) ? Str::limit(strip_tags((string) $d['rules']), 3000, '') : null,
            'tags' => isset($d['tags']) ? array_values(array_intersect($d['tags'], array_keys(CultureCatalog::TAGS))) : null,
            'visibility' => $d['visibility'] ?? null,
        ], fn ($v) => $v !== null));

        return $g;
    }

    public function join(User $u, CultureGroup $g): string
    {
        $this->profiles->requireMember($u);
        if ($g->status !== 'active') {
            $this->fail('unavailable', 'Grupo indisponível.', 410);
        }
        $m = $this->membership($g, $u->id);
        if ($m?->status === 'banned') {
            $this->fail('banned_from_group', 'Você foi removido deste grupo pela moderação dele.', 403);
        }
        if ($m) {
            return $m->status;
        }
        $status = $g->visibility === 'closed' ? 'pending' : 'active';
        DB::table('culture_group_members')->insert(['culture_group_id' => $g->id, 'user_id' => $u->id, 'role' => 'member', 'status' => $status, 'created_at' => now(), 'updated_at' => now()]);
        $this->recount($g);
        if ($status === 'pending') {
            $mods = DB::table('culture_group_members')->where('culture_group_id', $g->id)->whereIn('role', ['owner', 'moderator'])->pluck('user_id')->all();
            $this->notify('cultura.group_request', ['group_id' => $g->id, 'name' => $g->name], $mods);
        }

        return $status;
    }

    public function leave(User $u, CultureGroup $g): void
    {
        $m = $this->membership($g, $u->id);
        if ($m?->role === 'owner') {
            $this->fail('owner_cannot_leave', 'Quem criou o grupo passa a coordenação para outra pessoa antes de sair.');
        }
        if ($m && $m->status !== 'banned') {
            DB::table('culture_group_members')->where('culture_group_id', $g->id)->where('user_id', $u->id)->delete();
            $this->recount($g);
        }
    }

    /** approve | reject | ban | unban | promote | demote | transfer */
    public function manageMember(User $u, CultureGroup $g, int $userId, string $action): void
    {
        if (! $this->isGroupMod($g->id, $u->id)) {
            $this->fail('forbidden', 'Só a moderação do grupo pode fazer isso.', 403);
        }
        $m = $this->membership($g, $userId);
        if (! $m || $userId === $u->id) {
            $this->fail('not_found', 'Participante não encontrado.', 404);
        }
        $iAmOwner = $this->membership($g, $u->id)?->role === 'owner';
        if ($m->role === 'owner' || (! $iAmOwner && in_array($action, ['promote', 'demote', 'transfer'], true)) || (! $iAmOwner && $m->role === 'moderator')) {
            $this->fail('forbidden', 'Só quem criou o grupo pode mexer na moderação dele.', 403);
        }
        $q = DB::table('culture_group_members')->where('culture_group_id', $g->id)->where('user_id', $userId);
        match ($action) {
            'approve' => $q->update(['status' => 'active', 'updated_at' => now()]),
            'reject' => $q->delete(),
            'ban' => $q->update(['status' => 'banned', 'role' => 'member', 'updated_at' => now()]),
            'unban' => $q->delete(),
            'promote' => $q->update(['role' => 'moderator', 'updated_at' => now()]),
            'demote' => $q->update(['role' => 'member', 'updated_at' => now()]),
            'transfer' => DB::transaction(function () use ($q, $g, $u) {
                $q->update(['role' => 'owner', 'status' => 'active']);
                DB::table('culture_group_members')->where('culture_group_id', $g->id)->where('user_id', $u->id)->update(['role' => 'moderator']);
                $g->update(['owner_id' => $q->value('user_id')]);
            }),
        };
        if ($action === 'approve') {
            $this->notify('cultura.group_approved', ['group_id' => $g->id, 'name' => $g->name], [$userId]);
        }
        $this->recount($g);
    }

    private function recount(CultureGroup $g): void
    {
        $g->update(['members_count' => DB::table('culture_group_members')->where('culture_group_id', $g->id)->where('status', 'active')->count()]);
    }

    // Denúncias (com cópia do conteúdo no momento)

    public function report(?User $u, string $type, int $id, string $reason, ?string $details): CultureReport
    {
        $key = 'culture-report:'.($u?->id ?? request()->ip());
        if (RateLimiter::tooManyAttempts($key, (int) config('onibus.cultura.reports_per_hour'))) {
            $this->fail('slow_down', 'Muitas denúncias seguidas.', 429);
        }
        $snap = match ($type) {
            'post' => ($x = CulturePost::find($id)) ? ['body' => $x->body, 'link' => $x->link_url, 'user_id' => $x->user_id] : null,
            'comment' => ($x = CultureComment::find($id)) ? ['body' => $x->body, 'user_id' => $x->user_id, 'post_id' => $x->culture_post_id] : null,
            'profile' => ($x = CultureProfile::find($id)) ? ['name' => $x->name, 'bio' => $x->bio, 'user_id' => $x->user_id] : null,
            'group' => ($x = CultureGroup::find($id)) ? ['name' => $x->name, 'description' => $x->description, 'user_id' => $x->owner_id] : null,
            'show' => ($x = CultureShow::with('profile')->find($id)) ? ['title' => $x->title, 'venue' => $x->venue, 'user_id' => $x->profile?->user_id] : null,
            default => null,
        };
        if (! $snap) {
            $this->fail('not_found', 'Conteúdo não encontrado.', 404);
        }
        RateLimiter::hit($key, 3600);

        return CultureReport::create(['user_id' => $u?->id, 'target_type' => $type, 'target_id' => $id, 'reason' => $reason, 'details' => $details ? Str::limit(strip_tags($details), 500, '') : null, 'snapshot' => $snap]);
    }
}

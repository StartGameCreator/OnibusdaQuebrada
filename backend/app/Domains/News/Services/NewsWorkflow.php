<?php

namespace App\Domains\News\Services;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Enums\RoleSlug;
use App\Domains\Identity\Models\User;
use App\Domains\News\Models\NewsArticle;
use App\Domains\News\Models\NewsCategory;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Fluxo editorial: o repórter escreve e envia para revisão; o editor revisa, publica
 * (na hora ou agendado), devolve com observação, arquiva e registra erratas.
 * Matéria publicada só é alterada por editor, e a alteração fica no registro de auditoria.
 */
class NewsWorkflow
{
    public function __construct(private readonly AuditLogger $audit) {}

    public static function canWrite(?User $u): bool
    {
        return (bool) $u?->hasPermission('news.write');
    }

    /** Equipe da redação: pautas dos leitores (têm contato) e reuniões. Quem só escreve de fora, como o coordenador do Botecos, não entra. */
    public static function isNewsroom(?User $u): bool
    {
        return (bool) $u?->hasRole(RoleSlug::SuperAdmin, RoleSlug::NewsEditor, RoleSlug::NewsReporter);
    }

    public static function canPublish(?User $u): bool
    {
        return (bool) $u?->hasPermission('news.publish');
    }

    private function fail(string $code, string $message, int $status = 422): never
    {
        throw new TrackingException($code, $message, $status);
    }

    public function assertCanEdit(User $user, NewsArticle $a): void
    {
        if (self::canPublish($user)) {
            return;
        }
        if ($a->author_id !== $user->id) {
            $this->fail('not_author', 'Só o autor ou um editor pode alterar esta matéria.', 403);
        }
        if (! in_array($a->status, ['draft', 'review'], true)) {
            $this->fail('locked', 'Matéria publicada ou agendada só pode ser alterada por um editor.', 403);
        }
    }

    /** Limpa campos de texto: nada de HTML bruto no corpo (o site renderiza Markdown restrito). */
    public static function forgetHome(): void
    {
        foreach (NewsArticle::PORTALS as $p) {
            Cache::forget("news:home:{$p}");
        }
        Cache::forget('news:home');
    }

    /**
     * Portal pela editoria e geografia pelo IBGE: com município, a UF vem dele e a esfera é municipal;
     * só com UF, estadual; sem nada, nacional. No portal de política nada é marcado como patrocinado.
     */
    public function geo(array $data, ?NewsArticle $a = null): array
    {
        $catId = $data['news_category_id'] ?? $a?->news_category_id;
        if ($catId) {
            $data['portal'] = NewsCategory::whereKey($catId)->value('portal') ?? 'noticias';
        }
        $touched = array_key_exists('municipality_id', $data) || array_key_exists('state_uf', $data) || array_key_exists('geo_scope', $data);
        if ($touched) {
            $mid = array_key_exists('municipality_id', $data) ? $data['municipality_id'] : $a?->municipality_id;
            $uf = array_key_exists('state_uf', $data) ? $data['state_uf'] : $a?->state_uf;
            if ($mid) {
                $uf = Municipality::whereKey($mid)->value('uf') ?? $uf;
            }
            $data['state_uf'] = $uf ? strtoupper($uf) : null;
            $scope = $data['geo_scope'] ?? null;
            $data['geo_scope'] = $mid ? 'municipal' : ($data['state_uf'] ? ($scope === 'nacional' ? 'nacional' : 'estadual') : 'nacional');
        }
        if (($data['portal'] ?? $a?->portal) === 'politica') {
            $data['is_sponsored'] = false;
        }

        return $data;
    }

    public function clean(array $data): array
    {
        foreach (['title', 'subtitle', 'body', 'byline', 'cover_caption', 'cover_credit', 'source_name', 'correction_note'] as $k) {
            if (array_key_exists($k, $data) && $data[$k] !== null) {
                $data[$k] = trim(strip_tags((string) $data[$k]));
            }
        }
        if (isset($data['tags'])) {
            $data['tags'] = array_values(array_unique(array_filter(array_map(fn ($t) => mb_strtolower(trim(strip_tags((string) $t))), $data['tags']))));
        }

        return $data;
    }

    public function create(User $author, array $data): NewsArticle
    {
        $data = $this->clean($data);
        if (! self::canPublish($author)) {
            unset($data['is_featured'], $data['is_breaking'], $data['is_sponsored'], $data['carousel_order']);
        }
        $data = $this->geo($data + ['geo_scope' => $data['geo_scope'] ?? null]);
        $article = NewsArticle::create([
            ...$data,
            'slug' => NewsArticle::uniqueSlug($data['title']),
            'author_id' => $author->id,
            'status' => 'draft',
        ]);
        $this->audit->log('news.article.created', $article);

        return $article;
    }

    public function update(User $user, NewsArticle $a, array $data): NewsArticle
    {
        $this->assertCanEdit($user, $a);
        $data = $this->clean($data);
        if (! self::canPublish($user)) {
            unset($data['is_featured'], $data['is_breaking'], $data['is_sponsored'], $data['carousel_order'], $data['correction_note']);
            // Repórter pode declarar uso de IA, mas só o editor retira a marcação
            if (($data['ai_assisted'] ?? null) === false) {
                unset($data['ai_assisted']);
            }
        }
        $data = $this->geo($data, $a);
        if (array_key_exists('correction_note', $data) && $data['correction_note'] !== $a->correction_note) {
            $data['corrected_at'] = $data['correction_note'] ? now() : null;
        }
        // O endereço (slug) não muda depois de publicado, para não quebrar links compartilhados
        if (isset($data['title']) && $a->status === 'draft' && $a->published_at === null) {
            $data['slug'] = NewsArticle::uniqueSlug($data['title'], $a->id);
        }
        $a->update($data);
        $this->audit->log('news.article.updated', $a, ['status' => $a->status]);
        self::forgetHome();

        return $a;
    }

    public function submit(User $user, NewsArticle $a): NewsArticle
    {
        $this->assertCanEdit($user, $a);
        if ($a->status !== 'draft') {
            $this->fail('invalid_status', 'Só rascunhos podem ser enviados para revisão.');
        }
        $a->update(['status' => 'review', 'review_note' => null]);
        $this->audit->log('news.article.submitted', $a);

        return $a;
    }

    public function publish(User $editor, NewsArticle $a, ?Carbon $at = null): NewsArticle
    {
        if (! self::canPublish($editor)) {
            $this->fail('forbidden', 'Só editores publicam.', 403);
        }
        if ($a->is_featured && ! $a->displayImageUrl()) {
            $this->fail('cover_required', 'Matéria em destaque precisa de imagem de capa (vídeos do Facebook também: o Facebook não fornece miniatura).');
        }
        if ($a->format === 'video' && ! $a->video_ref) {
            $this->fail('video_required', 'Matéria em vídeo precisa do link do YouTube ou do Facebook.');
        }
        $at ??= now();
        $a->update([
            'status' => $at->isFuture() ? 'scheduled' : 'published',
            'published_at' => $a->status === 'published' && $a->published_at ? $a->published_at : $at,
            'editor_id' => $editor->id,
            'review_note' => null,
        ]);
        $this->audit->log('news.article.published', $a, ['at' => $a->published_at?->toIso8601String()]);
        self::forgetHome();

        return $a;
    }

    /** Devolve ao repórter (rascunho com observação) ou arquiva (sai do site). */
    public function unpublish(User $editor, NewsArticle $a, string $to, ?string $note = null): NewsArticle
    {
        if (! self::canPublish($editor)) {
            $this->fail('forbidden', 'Só editores podem despublicar.', 403);
        }
        $a->update(['status' => $to === 'archived' ? 'archived' : 'draft', 'review_note' => $note ? mb_substr(strip_tags($note), 0, 500) : null, 'is_featured' => false, 'is_breaking' => false]);
        $this->audit->log('news.article.'.($to === 'archived' ? 'archived' : 'returned'), $a);
        self::forgetHome();

        return $a;
    }

    /** Agendador: publica matérias agendadas cuja hora chegou e encerra o "plantão" após 12 h. */
    public function tick(): array
    {
        $published = NewsArticle::where('status', 'scheduled')->where('published_at', '<=', now())->update(['status' => 'published']);
        $breaking = NewsArticle::where('is_breaking', true)->where('published_at', '<', now()->subHours(12))->update(['is_breaking' => false]);

        if ($published || $breaking) {
            self::forgetHome();
        }

        return ['published' => $published, 'breaking_cleared' => $breaking];
    }
}

<?php

namespace App\Domains\Pros\Models;

use App\Domains\Geolocation\Models\AdministrativeRegion;
use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use App\Domains\Pros\Support\ProCatalog;
use App\Domains\Pros\Support\ProGeo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProProfile extends Model
{
    protected $fillable = ['user_id', 'slug', 'kind', 'name', 'headline', 'bio', 'main_category_id', 'municipality_id', 'administrative_region_id', 'neighborhood', 'lat', 'lng', 'geo_source', 'geo_updated_at', 'is_available', 'available_since', 'live_lat', 'live_lng', 'live_accuracy_m', 'live_at', 'busy_since', 'busy_order_id', 'service_radius_km', 'serves_remote', 'years_experience',
        'whatsapp', 'show_whatsapp', 'socials', 'whatsapp_clicks', 'document_type', 'document_hash', 'document_last', 'document_status', 'document_note', 'document_verified_at', 'document_verified_by', 'avatar_media_id', 'cover_media_id',
        'status', 'suspended_reason', 'rating_avg', 'rating_count', 'jobs_done', 'response_minutes', 'response_rate', 'plan_id', 'plan_expires_at', 'credits', 'views', 'last_active_at'];

    protected $hidden = ['whatsapp', 'document_hash', 'lat', 'lng', 'live_lat', 'live_lng', 'live_accuracy_m'];

    protected function casts(): array
    {
        return ['whatsapp' => 'encrypted', 'show_whatsapp' => 'boolean', 'socials' => 'array', 'serves_remote' => 'boolean', 'document_verified_at' => 'datetime', 'plan_expires_at' => 'datetime',
            'last_active_at' => 'datetime', 'rating_avg' => 'float', 'lat' => 'float', 'lng' => 'float', 'geo_updated_at' => 'datetime', 'is_available' => 'boolean', 'available_since' => 'datetime', 'live_lat' => 'float', 'live_lng' => 'float', 'live_at' => 'datetime', 'busy_since' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(ProCategory::class, 'pro_profile_category');
    }

    public function mainCategory(): BelongsTo
    {
        return $this->belongsTo(ProCategory::class, 'main_category_id');
    }

    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(AdministrativeRegion::class, 'administrative_region_id');
    }

    public function avatar(): BelongsTo
    {
        return $this->belongsTo(ProMedia::class, 'avatar_media_id');
    }

    public function cover(): BelongsTo
    {
        return $this->belongsTo(ProMedia::class, 'cover_media_id');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(ProPlan::class);
    }

    public function services(): HasMany
    {
        return $this->hasMany(ProService::class)->orderBy('sort')->orderBy('id');
    }

    public function credentials(): HasMany
    {
        return $this->hasMany(ProCredential::class);
    }

    public function experiences(): HasMany
    {
        return $this->hasMany(ProExperience::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(ProOrder::class);
    }

    public function licenses(): HasMany
    {
        return $this->hasMany(ProLicense::class);
    }

    /** Disponível agora, com posição recente do aparelho. */
    public function availableNow(): bool
    {
        return $this->is_available && $this->live_lat !== null && $this->live_at?->gt(now()->subMinutes((int) config('onibus.pros.available_stale_minutes')));
    }

    /**
     * Situação para o público: online (verde, livre e com sinal), busy (amarelo, online mas em atendimento:
     * marcou "Em atendimento" ou tem serviço aceito acontecendo agora) e offline (vermelho).
     * Com withPresence() vem do SQL (inclui a agenda); sem ele, usa só os campos do perfil.
     */
    public function presence(): string
    {
        if ($this->getAttribute('presence_rank') !== null) {
            return ['online', 'busy', 'offline'][(int) $this->getAttribute('presence_rank')] ?? 'offline';
        }
        if (! $this->availableNow()) {
            return 'offline';
        }

        return $this->busy_since ? 'busy' : 'online';
    }

    /**
     * Expressão SQL de presence_rank (0 online, 1 em atendimento, 2 off-line) e seus parâmetros.
     * Portável (PostgreSQL, MySQL e SQLite): booleano comparado com TRUE, sem HAVING em apelido.
     *
     * @return array{0: string, 1: array<int, mixed>}
     */
    public static function presenceSql(): array
    {
        $now = now();

        return [
            '(CASE WHEN pro_profiles.is_available = TRUE AND pro_profiles.live_lat IS NOT NULL AND pro_profiles.live_at > ? THEN '
            .'(CASE WHEN pro_profiles.busy_since IS NOT NULL OR EXISTS (SELECT 1 FROM pro_orders o WHERE o.pro_profile_id = pro_profiles.id AND o.status = ? '
            .'AND o.starts_at <= ? AND (o.ends_at >= ? OR (o.ends_at IS NULL AND o.starts_at >= ?))) THEN 1 ELSE 0 END) ELSE 2 END)',
            [$now->copy()->subMinutes((int) config('onibus.pros.available_stale_minutes')), 'accepted', $now, $now, $now->copy()->subHours(2)],
        ];
    }

    /** Acrescenta presence_rank à consulta. */
    public function scopeWithPresence($q)
    {
        [$sql, $bindings] = self::presenceSql();
        $q->selectRaw("{$sql} AS presence_rank", $bindings);
    }

    /** Filtra pela presença (no PostgreSQL não dá para usar HAVING com o apelido sem GROUP BY). */
    public function scopeWherePresence($q, int $rank)
    {
        [$sql, $bindings] = self::presenceSql();
        $q->whereRaw("{$sql} = ?", [...$bindings, $rank]);
    }

    /** Ponto para distância: posição ao vivo (disponível agora), GPS do cadastro ou centro do município (IBGE). */
    public function geoPoint(): ?array
    {
        if ($this->availableNow()) {
            return [$this->live_lat, $this->live_lng];
        }

        return ProGeo::point($this->lat, $this->lng, $this->municipality);
    }

    /** Redes para exibir: [{platform, label, url}] */
    public function socialLinks(): array
    {
        return collect($this->socials ?? [])->map(fn ($url, $k) => ['platform' => $k, 'label' => ProCatalog::SOCIALS[$k][0] ?? $k, 'url' => $url])
            ->filter(fn ($x) => isset(ProCatalog::SOCIALS[$x['platform']]))->values()->all();
    }

    public function scopeActive($q)
    {
        return $q->where('status', 'active');
    }

    public function verified(): bool
    {
        return $this->document_status === 'verified';
    }

    /** Plano em vigor (vencido volta para o plano padrão). */
    public function currentPlan(): ?ProPlan
    {
        if ($this->plan_id && (! $this->plan_expires_at || $this->plan_expires_at->isFuture())) {
            return $this->plan;
        }

        return ProPlan::default();
    }

    public function card(): array
    {
        $plan = $this->relationLoaded('plan') ? $this->currentPlan() : null;

        return [
            'id' => $this->id, 'slug' => $this->slug, 'name' => $this->name, 'kind' => $this->kind, 'headline' => $this->headline,
            'avatar' => $this->avatar?->status === 'ready' ? $this->avatar->toApiArray() : null,
            'category' => $this->mainCategory?->name, 'category_slug' => $this->mainCategory?->slug,
            'municipality' => $this->municipality?->name, 'uf' => $this->municipality?->uf, 'region' => $this->region?->name, 'neighborhood' => $this->neighborhood,
            'rating' => round((float) $this->rating_avg, 1), 'reviews' => $this->rating_count, 'jobs_done' => $this->jobs_done,
            'verified' => $this->verified(), 'licensed' => $this->relationLoaded('licenses') ? $this->licenses->where('status', 'verified')->pluck('council')->unique()->values() : [],
            'response_minutes' => $this->response_minutes, 'years_experience' => $this->years_experience, 'serves_remote' => $this->serves_remote,
            'badge' => $plan && $plan->badge && $plan->price_cents > 0 ? $plan->badge : null,
            'available_now' => $this->availableNow(), 'presence' => $this->presence(),
            'url_path' => "/p/{$this->slug}",
        ];
    }
}

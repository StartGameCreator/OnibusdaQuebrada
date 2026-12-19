<?php

namespace App\Domains\Occurrence\Models;

use App\Domains\Communication\Models\MessageAttachment;
use App\Domains\Company\Models\Company;
use App\Domains\Identity\Models\User;
use App\Domains\Occurrence\Enums\OccurrenceCategory;
use App\Domains\Transit\Models\TransitLine;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Occurrence extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_CONFIRMED = 'confirmed';

    public const STATUS_OFFICIAL = 'official';

    public const STATUS_DISMISSED = 'dismissed';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_RESOLVED = 'resolved';

    public const VISIBLE = [self::STATUS_PENDING, self::STATUS_CONFIRMED, self::STATUS_OFFICIAL];

    protected $fillable = [
        'public_id', 'category', 'lat', 'lng', 'description', 'reported_by', 'company_id', 'transit_line_id',
        'operational_session_id', 'status', 'confirmations', 'dismissals', 'moderated_by', 'moderated_at',
        'expires_at', 'is_demo',
    ];

    protected function casts(): array
    {
        return [
            'category' => OccurrenceCategory::class,
            'lat' => 'float',
            'lng' => 'float',
            'expires_at' => 'datetime',
            'moderated_at' => 'datetime',
            'is_demo' => 'boolean',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->whereIn('status', self::VISIBLE)->where('expires_at', '>', now())
            ->when(app()->isProduction(), fn ($q) => $q->where('is_demo', false));
    }

    /** Filtro grosseiro por caixa; refinar com Geo::distanceMeters. */
    public function scopeNear(Builder $q, float $lat, float $lng, float $radiusM): Builder
    {
        $dLat = $radiusM / 111_320;
        $dLng = $radiusM / (111_320 * max(0.2, cos(deg2rad($lat))));

        return $q->whereBetween('lat', [$lat - $dLat, $lat + $dLat])->whereBetween('lng', [$lng - $dLng, $lng + $dLng]);
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function line(): BelongsTo
    {
        return $this->belongsTo(TransitLine::class, 'transit_line_id');
    }

    /** Fotos (privadas): visíveis a profissionais e moderação, nunca no app público. */
    public function photos(): BelongsToMany
    {
        return $this->belongsToMany(MessageAttachment::class, 'occurrence_attachments')->withTimestamps();
    }

    public function votes(): HasMany
    {
        return $this->hasMany(OccurrenceVote::class);
    }

    /** Representação pública: sem identidade de quem relatou. */
    public function toPublicArray(): array
    {
        return [
            'id' => $this->public_id,
            'category' => $this->category->value,
            'category_label' => $this->category->label(),
            'lat' => round($this->lat, 6),
            'lng' => round($this->lng, 6),
            'description' => $this->description,
            'status' => $this->status,
            'is_official' => $this->status === self::STATUS_OFFICIAL,
            'source_label' => match ($this->status) {
                self::STATUS_OFFICIAL => 'Oficial',
                self::STATUS_CONFIRMED => 'Confirmado por motoristas',
                default => 'Relato colaborativo',
            },
            'confirmations' => $this->confirmations,
            'line_code' => $this->line?->code,
            'road_alert' => $this->category->isRoadAlert(),
            'created_at' => $this->created_at?->toIso8601ZuluString(),
            'expires_at' => $this->expires_at?->toIso8601ZuluString(),
            'is_demo' => $this->is_demo,
        ];
    }
}

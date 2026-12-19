<?php

namespace App\Domains\Transit\Models;

use App\Domains\Company\Models\Company;
use App\Domains\Geolocation\Models\Municipality;
use Database\Factories\TransitLineFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class TransitLine extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'company_id', 'municipality_id', 'code', 'name', 'service_type', 'color', 'fare_info',
        'accessibility_info', 'notice', 'is_active', 'source', 'source_reference', 'source_updated_at',
        'validation_status', 'is_demo',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'is_demo' => 'boolean', 'source_updated_at' => 'datetime'];
    }

    protected static function newFactory(): TransitLineFactory
    {
        return TransitLineFactory::new();
    }

    /** Em produção, dados de demonstração nunca aparecem ao público. */
    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->when(app()->isProduction(), fn ($q) => $q->where('is_demo', false));
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }

    public function variants(): HasMany
    {
        return $this->hasMany(LineVariant::class);
    }
}

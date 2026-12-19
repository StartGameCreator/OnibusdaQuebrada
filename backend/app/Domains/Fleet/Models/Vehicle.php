<?php

namespace App\Domains\Fleet\Models;

use App\Domains\Company\Models\Company;
use App\Domains\Transit\Models\TransitLine;
use Database\Factories\VehicleFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Vehicle extends Model
{
    use HasFactory, SoftDeletes;

    public const STATUS_PENDING = 'pending_approval';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_MAINTENANCE = 'maintenance';

    public const STATUS_INACTIVE = 'inactive';

    protected $fillable = [
        'company_id', 'prefix', 'fleet_number', 'plate', 'model', 'manufacturer', 'year', 'capacity',
        'is_accessible', 'photo_path', 'default_line_id', 'status', 'requested_by', 'is_demo',
    ];

    protected function casts(): array
    {
        return ['is_accessible' => 'boolean', 'is_demo' => 'boolean', 'year' => 'integer', 'capacity' => 'integer'];
    }

    protected static function newFactory(): VehicleFactory
    {
        return VehicleFactory::new();
    }

    /** Placa normalizada (ABC1D23 / ABC1234), evitando duplicidade por formatação. */
    public static function normalizePlate(string $plate): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $plate));
    }

    public function setPlateAttribute(string $value): void
    {
        $this->attributes['plate'] = self::normalizePlate($value);
    }

    public function scopeOperable(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function defaultLine(): BelongsTo
    {
        return $this->belongsTo(TransitLine::class, 'default_line_id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(VehicleAssignment::class);
    }
}

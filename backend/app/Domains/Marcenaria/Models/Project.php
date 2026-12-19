<?php

namespace App\Domains\Marcenaria\Models;

use App\Domains\Identity\Models\User;
use App\Domains\Marcenaria\Support\McCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Projeto de móvel (ADR-064). Sempre "preliminar" até a validação técnica; nova geometria derruba a validação. */
class Project extends Model
{
    use SoftDeletes;

    protected $table = 'mc_projects';

    protected $fillable = ['code', 'customer_user_id', 'workshop_id', 'template_id', 'title', 'category', 'status', 'current_version_id', 'narrative', 'environment',
        'is_preliminary', 'technical_validated_at', 'validated_by_user_id', 'validation_checklist', 'commercial_mode', 'material_choices'];

    protected function casts(): array
    {
        return ['environment' => 'array', 'is_preliminary' => 'boolean', 'technical_validated_at' => 'datetime', 'validation_checklist' => 'array', 'material_choices' => 'array'];
    }

    public function workshop(): BelongsTo
    {
        return $this->belongsTo(Workshop::class, 'workshop_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_user_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(ProjectVersion::class, 'project_id')->orderByDesc('number');
    }

    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(ProjectVersion::class, 'current_version_id');
    }

    public function card(): array
    {
        return [
            'id' => $this->id, 'code' => $this->code, 'title' => $this->title, 'category' => $this->category, 'category_label' => McCatalog::FURNITURE[$this->category] ?? null,
            'status' => $this->status, 'status_label' => McCatalog::PROJECT_STATUS[$this->status] ?? $this->status, 'is_preliminary' => $this->is_preliminary,
            'validated_at' => $this->technical_validated_at?->toIso8601String(), 'updated_at' => $this->updated_at?->toIso8601String(),
            'workshop' => $this->workshop ? ['id' => $this->workshop->id, 'slug' => $this->workshop->slug, 'trade_name' => $this->workshop->trade_name] : null,
            'customer' => $this->customer ? ['id' => $this->customer->id, 'name' => $this->customer->name] : null,
        ];
    }
}

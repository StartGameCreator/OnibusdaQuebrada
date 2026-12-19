<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Versão imutável do projeto: entrada do motor (módulos + regras) e o resultado calculado. */
class ProjectVersion extends Model
{
    protected $table = 'mc_project_versions';

    public const UPDATED_AT = null;

    protected $fillable = ['project_id', 'number', 'created_by_user_id', 'source', 'snapshot', 'engine_version', 'geometry_hash', 'notes'];

    protected function casts(): array
    {
        return ['snapshot' => 'array'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function requirements(): HasMany
    {
        return $this->hasMany(ProjectRequirement::class, 'project_version_id');
    }

    public function summary(): array
    {
        $r = $this->snapshot['result'] ?? null;

        return ['id' => $this->id, 'number' => $this->number, 'source' => $this->source, 'notes' => $this->notes, 'hash' => $this->geometry_hash,
            'ok' => $r['ok'] ?? null, 'pieces' => $r['totals']['pieces'] ?? 0, 'created_at' => $this->created_at?->toIso8601String()];
    }
}

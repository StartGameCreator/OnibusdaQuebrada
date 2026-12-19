<?php

namespace App\Domains\Culture\Models;

use App\Domains\Culture\Support\CultureCatalog;
use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CultureAdvisory extends Model
{
    protected $fillable = ['culture_project_id', 'user_id', 'culture_service_plan_id', 'assigned_to', 'status', 'quote_cents', 'stage', 'request_message'];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(CultureServicePlan::class, 'culture_service_plan_id');
    }

    public function advisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function toApiArray(): array
    {
        return [
            'id' => $this->id, 'status' => $this->status, 'stage' => $this->stage, 'stage_label' => CultureCatalog::ADVISORY_STAGES[$this->stage] ?? null,
            'quote_cents' => $this->quote_cents, 'plan' => $this->plan?->only(['id', 'name', 'price_cents']), 'advisor' => $this->advisor?->name,
            'request_message' => $this->request_message, 'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}

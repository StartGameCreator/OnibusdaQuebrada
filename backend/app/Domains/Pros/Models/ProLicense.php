<?php

namespace App\Domains\Pros\Models;

use App\Domains\Pros\Support\ProCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProLicense extends Model
{
    protected $fillable = ['pro_profile_id', 'council', 'number', 'uf', 'status', 'note', 'verified_at', 'verified_by'];

    protected function casts(): array
    {
        return ['verified_at' => 'datetime'];
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(ProProfile::class, 'pro_profile_id');
    }

    public function card(): array
    {
        return ['id' => $this->id, 'council' => $this->council, 'council_label' => ProCatalog::COUNCILS[$this->council] ?? $this->council, 'number' => $this->number, 'uf' => $this->uf,
            'status' => $this->status, 'verified' => $this->status === 'verified', 'note' => $this->status === 'rejected' ? $this->note : null];
    }
}

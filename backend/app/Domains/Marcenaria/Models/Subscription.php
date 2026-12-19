<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Assinatura de plano da marcenaria. Ativada pela equipe depois de receber (sem cobrança online por enquanto). */
class Subscription extends Model
{
    protected $table = 'mc_subscriptions';

    protected $fillable = ['workshop_id', 'plan_id', 'status', 'price_cents', 'started_at', 'ends_at', 'provider_ref', 'source', 'note', 'created_by_user_id'];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    public function plan()
    {
        return $this->belongsTo(Plan::class, 'plan_id');
    }
}

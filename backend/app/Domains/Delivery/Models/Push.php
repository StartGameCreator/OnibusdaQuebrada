<?php

namespace App\Domains\Delivery\Models;

use App\Domains\Notification\Models\PushSubscription;

/** Aviso no aparelho (Web Push) ligado à conta, só para o Delivery. O navegador renova a cada visita. */
class Push extends PushSubscription
{
    protected $table = 'dl_push';

    protected $fillable = ['user_id', 'endpoint', 'endpoint_hash', 'public_key', 'auth_token'];

    /** dl_push não tem last_used_at (a renovação usa updated_at): não herdar o cast da classe-mãe. */
    protected function casts(): array
    {
        return [];
    }
}

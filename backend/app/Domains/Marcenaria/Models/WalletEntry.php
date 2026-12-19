<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

class WalletEntry extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'mc_wallet_entries';

    protected $fillable = ['wallet_id', 'delta_cents', 'balance_after_cents', 'reason', 'usage_event_id', 'note', 'created_by_user_id'];
}
